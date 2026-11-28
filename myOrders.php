<?php
/**
 * ============================================================================
 * [파일 개요] myOrders.php - 로그인 회원의 주문 내역 조회 및 주문 취소 페이지
 * ============================================================================
 * 1. 역할:
 *    - 로그인한 회원이 과거에 주문한 모든 내역(`orders` 및 `order_item`)을 최신순으로 조회합니다.
 *    - 각 주문별 주문번호, 결제금액, 주문일시, 배송 상태, 수령인 정보, 도서 품목 리스트를 영수증 카드 형태로 제공합니다.
 *    - 배송이 시작되기 전인 '주문완료' 상태일 때 고객이 직접 [주문 취소]를 신청할 수 있으며,
 *      취소 시 DB의 도서 재고(`b_unitsInStock`)가 자동으로 원복(증가)됩니다.
 *
 * 2. 연동 파일:
 *    - dbconn.php  : 주문 및 품목 조회, 취소 트랜잭션 처리
 *    - menu.php    : 상단 메뉴바에 '내 주문' 링크 연동
 *    - login.php   : 비로그인 상태일 때 로그인 유도
 *
 * 3. 주요 PHP/보안/DB 개념 (교수님 질문 포인트):
 *    - [Prepared Statement를 통한 내 주문 격리 조회]:
 *      `SELECT * FROM orders WHERE member_id = ?` 구문으로 현재 세션의 사용자 아이디만 바인딩하여,
 *      타인의 주문 정보가 노출되지 않도록 수평적 권한 상승(BOLA/IDOR) 취약점을 완벽 차단했습니다.
 *    - [주문 취소 시 트랜잭션 및 재고 원복]:
 *      주문 취소 시 `orders` 상태를 '주문취소'로 바꾸고, 소속된 `order_item`의 각 수량만큼
 *      `UPDATE book SET b_unitsInStock = b_unitsInStock + ?`를 실행하여 트랜잭션으로 안전하게 묶었습니다.
 * ============================================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once "./dbconn.php";
require_once "./deliveryTracker.php";
ensureDeliveryColumns($conn);

$memberId = $_SESSION["sessionId"] ?? "";
$memberName = $_SESSION["sessionName"] ?? "고객";

// [주문 취소 처리 로직]
$cancelMsg = "";
$cancelError = "";
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"]) && $_POST["action"] === "cancel_order") {
    // [보안 핵심] CSRF 토큰 검증: 피싱 링크나 외부 스크립트로 인한 악의적 강제 주문 취소 공격 방어
    if (!verifyCsrfToken($_POST["csrf_token"] ?? "")) {
        $cancelError = "잘못된 요청입니다(CSRF 토큰 오류). 다시 시도해주세요.";
    } else {
        $cancelOrderId = trim($_POST["order_id"] ?? "");

        if (!empty($memberId) && !empty($cancelOrderId) && $conn) {
        // 본인 주문이고 상태가 '주문완료'인지 확인
        $checkStmt = mysqli_prepare($conn, "SELECT status FROM orders WHERE order_id = ? AND member_id = ?");
        mysqli_stmt_bind_param($checkStmt, "ss", $cancelOrderId, $memberId);
        mysqli_stmt_execute($checkStmt);
        $checkRes = mysqli_stmt_get_result($checkStmt);
        $orderRow = mysqli_fetch_assoc($checkRes);
        mysqli_stmt_close($checkStmt);

        if (!$orderRow) {
            $cancelError = "존재하지 않거나 취소 권한이 없는 주문입니다.";
        } elseif ($orderRow["status"] !== "주문완료") {
            $cancelError = "이미 상품 배송이 준비 중이거나 완료된 주문은 직접 취소할 수 없습니다. 고객센터에 문의해주세요.";
        } else {
            // 트랜잭션 시작: 주문 상태 변경 + 재고 복구
            mysqli_begin_transaction($conn);
            try {
                // 1) 주문 상태를 '주문취소'로 변경
                $upStmt = mysqli_prepare($conn, "UPDATE orders SET status = '주문취소' WHERE order_id = ?");
                mysqli_stmt_bind_param($upStmt, "s", $cancelOrderId);
                mysqli_stmt_execute($upStmt);
                mysqli_stmt_close($upStmt);

                // 2) 주문 품목 조회 후 재고 원복
                $itemStmt = mysqli_prepare($conn, "SELECT b_id, quantity FROM order_item WHERE order_id = ?");
                mysqli_stmt_bind_param($itemStmt, "s", $cancelOrderId);
                mysqli_stmt_execute($itemStmt);
                $itemRes = mysqli_stmt_get_result($itemStmt);

                $stockStmt = mysqli_prepare($conn, "UPDATE book SET b_unitsInStock = b_unitsInStock + ? WHERE b_id = ?");
                while ($itRow = mysqli_fetch_assoc($itemRes)) {
                    $q = (int)$itRow["quantity"];
                    $b = $itRow["b_id"];
                    mysqli_stmt_bind_param($stockStmt, "is", $q, $b);
                    mysqli_stmt_execute($stockStmt);
                }
                mysqli_stmt_close($itemStmt);
                mysqli_stmt_close($stockStmt);

                mysqli_commit($conn);
                $cancelMsg = "주문번호 [{$cancelOrderId}]가 정상적으로 취소되었습니다. (도서 재고가 복구되었습니다)";
            } catch (Exception $e) {
                mysqli_rollback($conn);
                $cancelError = "주문 취소 처리 중 오류가 발생했습니다: " . $e->getMessage();
            }
        }
    }
}
}

// CSRF 토큰 발급 (주문 취소 폼 검증용)
$csrfToken = getCsrfToken();

// 회원의 전체 주문 목록 조회
$orders = [];
if (!empty($memberId) && $conn) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM orders WHERE member_id = ? ORDER BY order_date DESC");
    mysqli_stmt_bind_param($stmt, "s", $memberId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            // 각 주문의 품목 목록 조회
            $items = [];
            $iStmt = mysqli_prepare($conn, "SELECT * FROM order_item WHERE order_id = ?");
            mysqli_stmt_bind_param($iStmt, "s", $row["order_id"]);
            mysqli_stmt_execute($iStmt);
            $iRes = mysqli_stmt_get_result($iStmt);
            if ($iRes) {
                while ($iRow = mysqli_fetch_assoc($iRes)) {
                    $items[] = $iRow;
                }
            }
            mysqli_stmt_close($iStmt);
            $row["items"] = $items;
            $row = ensureOrderTrackingAssigned($conn, $row);
            $orders[] = $row;
        }
    }
    mysqli_stmt_close($stmt);
}
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>내 주문 내역 - BookMarket</title>
    <link href="https://getbootstrap.com/docs/5.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        .tabular-nums { font-variant-numeric: tabular-nums; }
    </style>
</head>
<body class="d-flex flex-column h-100">
    <?php require "./menu.php"; ?>

    <br>

    <main>
        <div class="container py-5">
            <!-- 상단 점보트론 -->
            <div class="p-5 mb-4 bg-body-tertiary rounded-3">
                <div class="container-fluid py-5">
                    <h1 class="display-5 fw-bold">내 주문 내역</h1>
                    <p class="col-md-8 fs-4">Order History &amp; Tracking</p>
                </div>
            </div>

            <?php if (!empty($cancelMsg)): ?>
                <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><?php echo htmlspecialchars($cancelMsg); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($cancelError)): ?>
                <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo htmlspecialchars($cancelError); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if (empty($memberId)): ?>
                <!-- 비로그인 상태 안내 -->
                <div class="card p-5 text-center bg-light border shadow-sm">
                    <div class="my-4">
                        <i class="bi bi-person-lock text-secondary display-3 mb-3"></i>
                        <h4 class="fw-bold text-dark">로그인이 필요한 서비스입니다</h4>
                        <p class="text-muted mb-4">내 주문 내역 및 배송 상태를 확인하시려면 회원 로그인이 필요합니다.</p>
                        <div class="d-flex justify-content-center gap-2">
                            <a href="./login.php" class="btn btn-primary px-4 py-2">
                                <i class="bi bi-box-arrow-in-right me-1"></i> 로그인하러 가기
                            </a>
                            <a href="./addMember.php" class="btn btn-outline-secondary px-4 py-2">
                                회원가입
                            </a>
                        </div>
                    </div>
                </div>
            <?php elseif (empty($orders)): ?>
                <!-- 주문 내역이 없을 때 -->
                <div class="card p-5 text-center bg-light border shadow-sm">
                    <div class="my-4">
                        <i class="bi bi-bag-x text-secondary display-3 mb-3"></i>
                        <h4 class="fw-bold text-dark">아직 주문하신 도서 내역이 없습니다</h4>
                        <p class="text-muted mb-4">원하시는 도서를 장바구니에 담아 간편하게 주문해 보세요!</p>
                        <a href="./books.php" class="btn btn-primary px-4 py-2">
                            <i class="bi bi-book me-1"></i> 도서 쇼핑하러 가기 &raquo;
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <!-- 주문 내역 카드 목록 -->
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="text-muted">
                        총 <strong class="text-primary"><?php echo count($orders); ?></strong>건의 주문 내역이 있습니다.
                    </span>
                    <a href="./books.php" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-plus-circle me-1"></i> 추가 도서 주문
                    </a>
                </div>

                <?php foreach ($orders as $ord): 
                    $st = $ord["status"];
                    $badgeClass = getOrderStatusBadgeClass($st);
                ?>
                    <div class="card shadow-sm border rounded-3 mb-4 bg-white">
                        <!-- 주문 카드 헤더 -->
                        <div class="card-header bg-light py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge <?php echo $badgeClass; ?> fs-6 px-3 py-2"><?php echo htmlspecialchars($st); ?></span>
                                <span class="font-monospace fw-bold fs-6 text-dark"><?php echo htmlspecialchars($ord["order_id"]); ?></span>
                                <span class="text-muted small">| 주문일시: <?php echo htmlspecialchars($ord["order_date"]); ?></span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <?php if ($st !== "주문취소"): ?>
                                    <span class="badge bg-light text-secondary border font-monospace"><?php echo htmlspecialchars($ord["tracking_number"] ?? ""); ?></span>
                                    <a href="./trackDelivery.php?order_id=<?php echo urlencode($ord["order_id"]); ?>" class="btn btn-outline-primary btn-sm">
                                        <i class="bi bi-truck me-1"></i> 배송 조회
                                    </a>
                                <?php endif; ?>
                                <?php if ($st === "주문완료"): ?>
                                    <form method="post" action="./myOrders.php" class="d-inline" onsubmit="return confirm('정말 이 주문을 취소하시겠습니까?\n취소 시 복구할 수 없습니다.');">
                                        <input type="hidden" name="action" value="cancel_order">
                                        <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($ord["order_id"]); ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm">
                                            <i class="bi bi-x-circle me-1"></i> 주문 취소
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- 주문 카드 본문 -->
                        <div class="card-body p-4">
                            <div class="row mb-3">
                                <div class="col-md-7 mb-3 mb-md-0">
                                    <div class="text-muted small mb-1">배송지 정보</div>
                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($ord["customer_name"]); ?> (<?php echo htmlspecialchars($ord["phone"]); ?>)</div>
                                    <div class="text-secondary small mt-1">
                                        <?php if (!empty($ord["zip_code"])): ?>[<?php echo htmlspecialchars($ord["zip_code"]); ?>]<?php endif; ?>
                                        <?php echo htmlspecialchars($ord["address"]); ?>
                                    </div>
                                    <div class="text-muted small mt-1">
                                        배송 예정일: <span class="text-success fw-bold"><?php echo htmlspecialchars($ord["shipping_date"]); ?></span>
                                    </div>
                                </div>
                                <div class="col-md-5 text-md-end">
                                    <div class="text-muted small mb-1">총 결제 금액</div>
                                    <div class="fs-4 fw-bold text-danger tabular-nums"><?php echo number_format($ord["total_price"]); ?>원</div>
                                </div>
                            </div>

                            <!-- 품목 테이블 -->
                            <div class="table-responsive border rounded-2">
                                <table class="table table-hover align-middle text-center mb-0">
                                    <thead class="table-light">
                                        <tr class="small text-muted">
                                            <th style="width: 15%;">도서코드</th>
                                            <th style="width: 50%;" class="text-start">도서명</th>
                                            <th style="width: 15%;">단가</th>
                                            <th style="width: 10%;">수량</th>
                                            <th style="width: 10%;">소계</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($ord["items"] as $it): ?>
                                            <tr>
                                                <td><span class="badge bg-secondary font-monospace"><?php echo htmlspecialchars($it["b_id"]); ?></span></td>
                                                <td class="text-start fw-bold">
                                                    <a href="./book.php?id=<?php echo urlencode($it["b_id"]); ?>" class="text-dark text-decoration-none">
                                                        <?php echo htmlspecialchars($it["b_name"]); ?>
                                                    </a>
                                                </td>
                                                <td class="tabular-nums small"><?php echo number_format($it["unit_price"]); ?>원</td>
                                                <td><span class="badge bg-light text-dark border"><?php echo (int)$it["quantity"]; ?>권</span></td>
                                                <td class="tabular-nums fw-bold text-danger small"><?php echo number_format($it["total_price"]); ?>원</td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>

    <?php require "./footer.php"; ?>
</body>
</html>
