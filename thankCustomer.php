<?php
/**
 * ============================================================================
 * [파일 개요] thankCustomer.php - 주문 확정, DB 영구 저장(orders/order_item), 재고 차감 및 세션 정리
 * ============================================================================
 * 1. 역할:
 *    - orderConfirmation.php에서 '주문 완료'를 클릭했을 때 실행되는 최종 주문 체결 스크립트입니다.
 *    - 고유한 표준 주문번호(`$orderId`, 예: BM20261104-A1B2C3)를 생성합니다.
 *    - 주문 마스터 정보(주문자, 주소, 연락처, 총금액, 주문일시)를 `orders` 테이블에 영구 INSERT합니다.
 *    - 장바구니의 개별 도서 품목(도서코드, 도서명 스냅샷, 단가, 수량, 소계)을 `order_item` 테이블에 INSERT합니다.
 *    - 주문된 수량만큼 `book` 테이블의 재고(`b_unitsInStock`)를 실제로 차감(UPDATE)합니다.
 *    - 주문 완료 후 장바구니(`$_SESSION["cartlist"]`)와 배송 정보(`$_SESSION["shipping"]`) 세션을 정리합니다.
 *    - 고객에게 최종 결제 영수증과 함께 [내 주문 내역] 바로가기를 제공합니다.
 *
 * 2. 연동 파일:
 *    - orderConfirmation.php : 주문 확인 후 본 페이지로 이동
 *    - dbconn.php            : 트랜잭션 및 DB INSERT/UPDATE 실행
 *    - myOrders.php          : 회원이 방금 완료된 주문을 확인할 수 있는 페이지
 *    - books.php, welcome.php: 쇼핑 계속하기 또는 홈으로 이동
 *
 * 3. 주요 PHP/DB/세션 개념 (교수님 질문 포인트 - ★매우 중요★):
 *    - [주문 마스터-디테일 테이블 릴레이션(1:N) 설계]:
 *      하나의 주문(`orders`)에 여러 권의 도서(`order_item`)가 포함될 수 있으므로,
 *      `orders.order_id`를 외래키 개념으로 참조하여 정규화된 구조로 저장했습니다.
 *    - [도서명 스냅샷 저장의 필요성]:
 *      도서명이 향후 수정되거나 도서가 삭제되더라도 과거의 주문 영수증에는 주문 당시의 책 이름과
 *      단가가 그대로 보존되어야 하므로 `order_item` 테이블에 당시 도서명(`b_name`)과 단가(`unit_price`)를
 *      독립적으로 저장합니다.
 *    - [동시성 레이스 컨디션 및 오버셀링(초과 판매) 원천 차단 (교수님 단골 질문!)]:
 *      여러 고객이 재고 1권 남은 책을 동시에 결제할 때 초과 판매되는 동시성 문제를 막기 위해,
 *      `UPDATE book SET b_unitsInStock = b_unitsInStock - ? WHERE b_id = ? AND b_unitsInStock >= ?`
 *      구문을 트랜잭션 내에서 실행하고, `affected_rows === 0`일 경우 즉시 `ROLLBACK`하여 재고 정합성을 100% 보장합니다.
 * ============================================================================
 */

require_once "./dbconn.php";
if (empty($_SESSION["sessionId"])) {
    header("Location: ./login.php?reason=order&redirect=" . urlencode("./shippingInfo.php"));
    exit;
}

// [보안] 주문 확정은 반드시 POST + CSRF 토큰 검증을 통과해야 실행
if ($_SERVER["REQUEST_METHOD"] !== "POST" || !verifyCsrfToken($_POST["csrf_token"] ?? "")) {
    header("Location: ./orderConfirmation.php");
    exit;
}

require_once "./deliveryTracker.php";
require_once "./siteSettings.php";
ensureDeliveryColumns($conn);

// 세션을 비우기 전에 장바구니 및 배송 정보를 지역 변수로 확보
$cartList = isset($_SESSION["cartlist"]) && is_array($_SESSION["cartlist"]) ? $_SESSION["cartlist"] : [];
$shipping = isset($_SESSION["shipping"]) && is_array($_SESSION["shipping"]) ? $_SESSION["shipping"] : null;
$memberId = !empty($_SESSION["sessionId"]) ? $_SESSION["sessionId"] : null;

// 장바구니가 이미 비어있다면(새로고침 등 비정상 접근 시) 내 주문 내역 또는 도서 목록으로 안전하게 이동
if (empty($cartList)) {
    if (!empty($memberId)) {
        header("Location: ./myOrders.php");
    } else {
        header("Location: ./books.php");
    }
    exit;
}

// 배송지 정보가 누락된 상태라면 배송 정보 입력 단계로 이동
if (empty($shipping) || empty(trim((string)($shipping["name"] ?? "")))) {
    header("Location: ./shippingInfo.php");
    exit;
}

// ----------------------------------------------------------------------------
// [1] 고유 주문번호 생성 및 주문 기본 정보 구성
// ----------------------------------------------------------------------------
$orderId = "BM" . date("Ymd") . "-" . strtoupper(substr(md5(uniqid(rand(), true)), 0, 6));
$customerName = trim($shipping["name"] ?? "고객");
$phone = trim($shipping["phone"] ?? "");
$country = trim($shipping["country"] ?? "대한민국");
$zipCode = trim($shipping["zipCode"] ?? "");
$address = trim($shipping["addressName"] ?? "");
$shippingDate = trim($shipping["shippingDate"] ?? date('Y-m-d', strtotime('+3 days')));
$orderDate = date("Y/m/d H:i:s");
$orderIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
$trackingInfo = generateVirtualTracking($orderId);
$courierName = $trackingInfo['courier_name'];
$trackingNumber = $trackingInfo['tracking_number'];

// 주문 총 결제 금액 계산
$totalPrice = 0;
foreach ($cartList as $item) {
    $qty = max(1, (int)($item["quantity"] ?? 1));
    $uPrice = (int)($item["unitPrice"] ?? 0);
    $totalPrice += ($uPrice * $qty);
}

// ----------------------------------------------------------------------------
// [2] 데이터베이스 영구 저장 (orders 마스터 + order_item 상세 품목)
// ----------------------------------------------------------------------------
$orderSavedSuccess = false;
if ($conn && !empty($cartList)) {
    // 트랜잭션 시작 (주문 마스터, 상세 품목, 재고 차감이 모두 원자적으로 실행되도록 보장)
    mysqli_begin_transaction($conn);

    try {
        // 1) orders 테이블에 주문 마스터 INSERT (가상 택배사/운송장 포함)
        $stmtOrder = mysqli_prepare($conn, "INSERT INTO orders 
            (order_id, member_id, customer_name, phone, country, zip_code, address, shipping_date, courier_name, tracking_number, total_price, status, order_date, order_ip) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '주문완료', ?, ?)");
        mysqli_stmt_bind_param(
            $stmtOrder,
            "ssssssssssiss",
            $orderId,
            $memberId,
            $customerName,
            $phone,
            $country,
            $zipCode,
            $address,
            $shippingDate,
            $courierName,
            $trackingNumber,
            $totalPrice,
            $orderDate,
            $orderIp
        );
        mysqli_stmt_execute($stmtOrder);
        mysqli_stmt_close($stmtOrder);

        // 2) order_item 테이블에 각 도서 품목 INSERT 및 book 테이블 최신 가격 조회 + 재고 원자적 차감
        $stmtBookPrice = mysqli_prepare($conn, "SELECT b_name, b_unitPrice FROM book WHERE b_id = ? LIMIT 1");
        $stmtItem = mysqli_prepare($conn, "INSERT INTO order_item 
            (order_id, b_id, b_name, unit_price, quantity, total_price) 
            VALUES (?, ?, ?, ?, ?, ?)");

        // [보안 패치: Medium-03] 동시성 레이스 컨디션 및 오버셀링(초과 판매) 원천 차단:
        // 재고 수량이 요청 수량($qty) 이상일 때만 원자적으로 차감하고, 재고가 부족하면 0개 행이 업데이트됩니다.
        $stmtStock = mysqli_prepare($conn, "UPDATE book 
            SET b_unitsInStock = b_unitsInStock - ? 
            WHERE b_id = ? AND b_unitsInStock >= ?");

        $verifiedTotalPrice = 0;
        foreach ($cartList as $bId => $item) {
            $qty = max(1, (int)($item["quantity"] ?? 1));
            $bName = $item["name"] ?? "";
            $uPrice = (int)($item["unitPrice"] ?? 0);

            // DB 최신 도서명/단가 재조회 (세션 변조/가격 변동 반영)
            mysqli_stmt_bind_param($stmtBookPrice, "s", $bId);
            mysqli_stmt_execute($stmtBookPrice);
            $resBk = mysqli_stmt_get_result($stmtBookPrice);
            $bkRow = $resBk ? mysqli_fetch_assoc($resBk) : null;
            if (!$bkRow) {
                throw new Exception("도서 [{$bId}] 정보를 찾을 수 없어 주문을 완료할 수 없습니다.");
            }
            $bName = (string)$bkRow["b_name"];
            $uPrice = (int)$bkRow["b_unitPrice"];
            $subTot = $uPrice * $qty;
            $verifiedTotalPrice += $subTot;

            // 품목 저장
            mysqli_stmt_bind_param($stmtItem, "sssiii", $orderId, $bId, $bName, $uPrice, $qty, $subTot);
            mysqli_stmt_execute($stmtItem);

            // 재고 원자적 차감
            mysqli_stmt_bind_param($stmtStock, "isi", $qty, $bId, $qty);
            mysqli_stmt_execute($stmtStock);

            // 차감된 행이 0개라면 동시 주문 등으로 인해 이미 재고가 부족한 상태임
            if (mysqli_stmt_affected_rows($stmtStock) === 0) {
                throw new Exception("도서 [{$bName}]의 재고가 부족하여 주문을 완료할 수 없습니다.");
            }
        }

        mysqli_stmt_close($stmtBookPrice);
        mysqli_stmt_close($stmtItem);
        mysqli_stmt_close($stmtStock);

        // DB 최신 단가 기준 총액 + 공통 배송비 정책(calculateShippingFee)으로 orders.total_price 확정
        $shipInfo = function_exists('calculateShippingFee') ? calculateShippingFee($conn, $verifiedTotalPrice) : ['fee' => 0, 'label' => '무료배송'];
        $totalPrice = $verifiedTotalPrice + (int)$shipInfo['fee'];
        $stmtUpTotal = mysqli_prepare($conn, "UPDATE orders SET total_price = ? WHERE order_id = ?");
        mysqli_stmt_bind_param($stmtUpTotal, "is", $totalPrice, $orderId);
        mysqli_stmt_execute($stmtUpTotal);
        mysqli_stmt_close($stmtUpTotal);

        // 모든 쿼리가 성공했으므로 커밋
        mysqli_commit($conn);
        $orderSavedSuccess = true;
    } catch (Exception $e) {
        // 오류 발생 시 전체 트랜잭션 롤백
        mysqli_rollback($conn);
        $orderErrorMessage = $e->getMessage();
        error_log("Order Save Failed: " . $e->getMessage());
    }
}

// 주문 실패(재고 부족 등) 시 장바구니 데이터를 보존하고 안내창 출력 후 장바구니로 복귀
if (!$orderSavedSuccess) {
    $msg = !empty($orderErrorMessage) ? $orderErrorMessage : "주문 처리 중 오류가 발생했습니다. 잠시 후 다시 시도해주세요.";
    echo "<script>alert('" . addslashes($msg) . "'); location.href='./cart.php';</script>";
    exit;
}

// 화면 렌더링용으로 현재 주문 품목 사본 보존
$orderedItems = $cartList;

// ----------------------------------------------------------------------------
// [3] 주문 완료 후 세션 데이터 정리
// ----------------------------------------------------------------------------
// 정상적으로 주문이 커밋된 경우에만 장바구니와 배송 세션을 안전하게 정리
unset($_SESSION["cartlist"]);
unset($_SESSION["shipping"]);
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>주문 완료 - BookMarket</title>
    <link href="./css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body class="d-flex flex-column h-100">
    <?php require "./menu.php"; ?>

    <br>

    <main>
        <div class="container py-5">
            <div class="p-5 mb-4 bg-body-tertiary rounded-3">
                <div class="container-fluid py-5">
                    <h1 class="display-5 fw-bold text-success">주문 완료</h1>
                    <p class="col-md-8 fs-4">Order Completed</p>
                </div>
            </div>

            <div class="row justify-content-center">
                <div class="col-md-9">
                    <!-- 주문 완료 감사 카드 -->
                    <div class="card p-5 text-center bg-light border shadow-sm mb-4">
                        <div class="mb-3">
                            <svg xmlns="http://www.w3.org/2000/svg" width="85" height="85" fill="#198754" class="bi bi-check-circle mb-3" viewBox="0 0 16 16">
                                <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14m0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16"/>
                                <path d="m10.97 4.97-.02.022-3.473 4.425-2.093-2.094a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-1.071-1.05"/>
                            </svg>
                            <h2 class="fw-bold mb-2 text-dark">도서 주문이 성공적으로 완료되었습니다!</h2>
                            <p class="text-secondary fs-5 mb-0">
                                <strong><?php echo htmlspecialchars($customerName); ?></strong>님, BookMarket을 이용해 주셔서 진심으로 감사드립니다.
                            </p>
                        </div>
                    </div>

                    <!-- 주문 마스터 요약 카드 -->
                    <div class="card shadow-sm border rounded-3 p-4 bg-white mb-4">
                        <h4 class="fw-bold mb-3 border-bottom pb-2 text-primary d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-receipt me-2"></i>주문 영수증 정보</span>
                            <span class="badge bg-success fs-6">주문완료</span>
                        </h4>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="text-muted small">주문번호</div>
                                <div class="fs-5 fw-bold font-monospace text-dark"><?php echo htmlspecialchars($orderId); ?></div>
                            </div>
                            <div class="col-md-6">
                                <div class="text-muted small">주문일시</div>
                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($orderDate); ?></div>
                            </div>
                            <div class="col-md-6">
                                <div class="text-muted small">받는 사람 / 연락처</div>
                                <div class="fw-medium text-dark"><?php echo htmlspecialchars($customerName); ?> (<?php echo htmlspecialchars($phone ?: '연락처 미기재'); ?>)</div>
                            </div>
                            <div class="col-md-6">
                                <div class="text-muted small">배송 예정일</div>
                                <div class="fw-bold text-success"><?php echo htmlspecialchars($shippingDate); ?></div>
                            </div>
                            <div class="col-md-6">
                                <div class="text-muted small">배송지 주소</div>
                                <div class="fw-medium text-dark">
                                    <?php if (!empty($zipCode)): ?>[<?php echo htmlspecialchars($zipCode); ?>]<?php endif; ?>
                                    <?php echo htmlspecialchars($address ?: '기본 배송 주소'); ?>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="text-muted small">택배사 / 가상 운송장 번호</div>
                                <div class="fw-medium font-monospace text-dark">
                                    <?php echo htmlspecialchars($courierName); ?> · <?php echo htmlspecialchars($trackingNumber); ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 주문 상품 상세 내역 테이블 -->
                    <div class="card shadow-sm border rounded-3 p-4 bg-white mb-4">
                        <h5 class="fw-bold mb-3 text-secondary border-bottom pb-2">
                            <i class="bi bi-box-seam me-2"></i>주문 도서 상세 품목 (총 <?php echo count($orderedItems); ?>종)
                        </h5>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle text-center mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 15%;">도서코드</th>
                                        <th style="width: 45%;" class="text-start">도서명</th>
                                        <th style="width: 15%;">단가</th>
                                        <th style="width: 10%;">수량</th>
                                        <th style="width: 15%;">소계</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($orderedItems as $bId => $it): 
                                        $sub = (int)$it["unitPrice"] * (int)$it["quantity"];
                                    ?>
                                    <tr>
                                        <td><span class="badge bg-secondary font-monospace"><?php echo htmlspecialchars($it["id"] ?? $bId); ?></span></td>
                                        <td class="text-start fw-bold text-dark"><?php echo htmlspecialchars($it["name"]); ?></td>
                                        <td><?php echo number_format($it["unitPrice"]); ?>원</td>
                                        <td><span class="badge bg-primary"><?php echo (int)$it["quantity"]; ?>권</span></td>
                                        <td class="fw-bold text-danger"><?php echo number_format($sub); ?>원</td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="table-light">
                                        <td colspan="4" class="text-end fw-bold fs-5 py-3">최종 결제 금액 :</td>
                                        <td class="fw-bold fs-4 text-danger py-3"><?php echo number_format($totalPrice); ?>원</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <!-- 하단 이동 버튼 -->
                    <div class="d-flex justify-content-center gap-2 flex-wrap">
                        <a href="./trackDelivery.php?order_id=<?php echo urlencode($orderId); ?>" class="btn btn-outline-primary px-4 py-2 fw-bold">
                            <i class="bi bi-truck me-1"></i> 실시간 배송 조회
                        </a>
                        <?php if (!empty($memberId)): ?>
                            <a href="./myOrders.php" class="btn btn-primary px-4 py-2 fw-bold">
                                <i class="bi bi-card-checklist me-1"></i> 내 주문 내역 확인 &raquo;
                            </a>
                        <?php endif; ?>
                        <a href="./books.php" class="btn btn-outline-secondary px-4 py-2">
                            <i class="bi bi-book me-1"></i> 도서 쇼핑 계속하기
                        </a>
                        <a href="./welcome.php" class="btn btn-outline-dark px-4 py-2">
                            <i class="bi bi-house me-1"></i> 홈으로 이동
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <?php require "./footer.php"; ?>
</body>
</html>
