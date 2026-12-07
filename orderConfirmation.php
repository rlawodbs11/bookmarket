<?php
/**
 * ============================================================================
 * [파일 개요] orderConfirmation.php - 주문 정보 및 결제 금액 최종 확인(영수증) 페이지
 * ============================================================================
 * 1. 역할:
 *    - shippingInfo.php에서 POST로 전송된 배송지 정보를 세션(`$_SESSION["shipping"]`)에 저장합니다.
 *    - 사용자가 최종 결제(주문 완료)를 확정하기 전에 '배송 정보 요약'과
 *      장바구니(`$_SESSION["cartlist"]`)의 '주문 도서 내역 및 최종 결제 금액'을 영수증 형태로 보여줍니다.
 *
 * 2. 연동 파일:
 *    - shippingInfo.php  : 배송 정보를 입력받아 본 페이지로 전달 (또는 '정보 수정' 클릭 시 되돌아감)
 *    - thankCustomer.php : '주문 완료' 클릭 시 DB 재고 차감 및 주문 완료 처리를 수행하는 페이지
 *    - cart.php          : '주문 취소' 클릭 시 장바구니로 복귀
 *
 * 3. 주요 PHP/세션/쿠키 개념 (교수님 질문 포인트 - ★매우 중요★):
 *    - [교재의 쿠키(`setcookie`) 방식 vs 본 프로젝트의 세션(`$_SESSION`) 방식 비교]
 *      * 교재에서는 `processShippingInfo.php`에서 `setcookie("Shipping_name", urlencode($_POST["name"]), time()+86400)`로
 *        쿠키를 구운 뒤 `orderConfirmation.php`에서 `urldecode($_COOKIE["Shipping_name"])`로 읽어들입니다.
 *      * 본 프로젝트에서는 별도의 중간 파일 없이 `orderConfirmation.php` 상단에서 POST 데이터를 즉시 받아
 *        `$_SESSION["shipping"]` 연관 배열에 저장함으로써:
 *        1) 브라우저 쿠키 용량/개수 제한 및 개인정보 노출 문제를 해결하고,
 *        2) `setcookie()` 호출 후 다음 페이지 요청 전까지 `$_COOKIE` 배열에 즉시 반영되지 않는 지연 문제 없이
 *           현재 페이지에서 곧바로 배송 정보를 렌더링할 수 있습니다.
 * ============================================================================
 */
    require_once "./dbconn.php";
    require_once "./siteSettings.php";
    $csrfToken = getCsrfToken();

    // 회원 로그인 필수
    if (empty($_SESSION["sessionId"])) {
        header("Location: ./login.php?reason=order&redirect=" . urlencode("./shippingInfo.php"));
        exit;
    }

    // 장바구니 내역 조회 및 비어있는지 확인
    $cartList = isset($_SESSION["cartlist"]) ? $_SESSION["cartlist"] : [];

    if (empty($cartList)) {
        header("Location: ./cart.php");
        exit;
    }

    // [핵심 로직] shippingInfo.php에서 POST로 배송 정보가 넘어왔다면 세션($_SESSION["shipping"])에 연관 배열로 저장
    // (교재의 setcookie("Shipping_...", $value, time() + 86400) 역할을 서버 세션으로 안전하게 대체)
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        if (!verifyCsrfToken($_POST["csrf_token"] ?? "")) {
            header("Location: ./shippingInfo.php?error=csrf");
            exit;
        }
        $_SESSION["shipping"] = [
            "name" => trim($_POST["name"] ?? ""),
            "shippingDate" => trim($_POST["shippingDate"] ?? ""),
            "country" => trim($_POST["country"] ?? ""),
            "zipCode" => trim($_POST["zipCode"] ?? ""),
            "addressName" => trim($_POST["addressName"] ?? ""),
            "phone" => trim($_POST["phone"] ?? "")
        ];
    }

    // 세션에 저장된 배송 정보를 가져옴
    $shipping = isset($_SESSION["shipping"]) ? $_SESSION["shipping"] : null;

    // 배송 정보가 없거나 주문자 성명이 비어있다면 배송 정보 입력 페이지(shippingInfo.php)로 돌려보냄
    if (!$shipping || empty($shipping["name"])) {
        header("Location: ./shippingInfo.php");
        exit;
    }
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>주문 정보 확인 - BookMarket</title>
    <link href="./css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex flex-column h-100">
    <?php
        require "./menu.php";
    ?>

    <br>

    <main>
        <div class="container py-5">
            <div class="p-5 mb-4 bg-body-tertiary rounded-3">
                <div class="container-fluid py-5">
                    <h1 class="display-5 fw-bold">주문 정보 확인</h1>
                    <p class="col-md-8 fs-4">Order Confirmation</p>
                </div>
            </div>

            <div class="row justify-content-center">
                <div class="col-md-10">
                    <!-- 1. 배송 정보 요약 카드: 세션($_SESSION["shipping"])에 저장된 주문자 및 배송지 정보 출력 -->
                    <div class="card mb-4 shadow-sm border rounded-3 bg-light p-4">
                        <h4 class="fw-bold mb-3 border-bottom pb-2 text-primary">배송 정보</h4>
                        <div class="row">
                            <div class="col-md-6 mb-2">
                                <strong>성명 :</strong> <?php echo htmlspecialchars($shipping["name"]); ?>
                            </div>
                            <div class="col-md-6 mb-2">
                                <strong>연락처 :</strong> <?php echo htmlspecialchars($shipping["phone"]); ?>
                            </div>
                            <div class="col-md-6 mb-2">
                                <strong>배송일 :</strong> <?php echo htmlspecialchars($shipping["shippingDate"]); ?>
                            </div>
                            <div class="col-md-6 mb-2">
                                <strong>국가 :</strong> <?php echo htmlspecialchars($shipping["country"]); ?>
                            </div>
                            <div class="col-12 mb-2">
                                <strong>우편번호 :</strong> <?php echo htmlspecialchars($shipping["zipCode"]); ?>
                            </div>
                            <div class="col-12">
                                <strong>배송 주소 :</strong> <?php echo htmlspecialchars($shipping["addressName"]); ?>
                            </div>
                        </div>
                    </div>

                    <!-- 2. 주문 상품 영수증 테이블: 장바구니($_SESSION["cartlist"])의 도서별 소계와 최종 결제 금액 계산 -->
                    <div class="card mb-4 shadow-sm border rounded-3 p-4">
                        <h4 class="fw-bold mb-3 border-bottom pb-2 text-primary">주문 내역</h4>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle text-center mb-0">
                                <thead>
                                    <tr>
                                        <th style="width: 20%;">도서코드</th>
                                        <th style="width: 40%;">도서명</th>
                                        <th style="width: 15%;">가격</th>
                                        <th style="width: 10%;">수량</th>
                                        <th style="width: 15%;">소계</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                        // 최종 결제 금액 누적 변수
                                        $totalSum = 0;
                                        foreach ($cartList as $id => $item):
                                            $subTotal = $item["unitPrice"] * $item["quantity"];
                                            $totalSum += $subTotal;
                                    ?>
                                        <tr>
                                            <td><span class="badge bg-secondary"><?php echo htmlspecialchars($item["id"]); ?></span></td>
                                            <td class="text-start fw-bold"><?php echo htmlspecialchars($item["name"]); ?></td>
                                            <td><?php echo number_format($item["unitPrice"]); ?>원</td>
                                            <td><?php echo $item["quantity"]; ?></td>
                                            <td class="fw-bold text-danger"><?php echo number_format($subTotal); ?>원</td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <?php
                                    $shipInfo = calculateShippingFee($conn, $totalSum);
                                    $finalTotal = $totalSum + (int)$shipInfo["fee"];
                                ?>
                                <tfoot>
                                    <tr>
                                        <td colspan="4" class="text-end text-muted py-2">상품 합계:</td>
                                        <td class="fw-semibold py-2 tabular-nums"><?php echo number_format($totalSum); ?>원</td>
                                    </tr>
                                    <tr>
                                        <td colspan="4" class="text-end text-muted py-2">배송비:</td>
                                        <td class="fw-semibold py-2 tabular-nums"><?php echo htmlspecialchars($shipInfo["label"]); ?></td>
                                    </tr>
                                    <tr class="table-light">
                                        <td colspan="4" class="text-end fw-bold fs-5 py-3">최종 결제 금액:</td>
                                        <td class="fw-bold fs-4 text-danger py-3 tabular-nums"><?php echo number_format($finalTotal); ?>원</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <!-- 3. 하단 제어 버튼 (정보 수정 / 주문 완료 / 주문 취소) -->
                    <div class="text-center d-flex justify-content-center gap-3">
                        <a href="./shippingInfo.php" class="btn btn-secondary px-4 py-2">정보 수정</a>
                        <form action="./thankCustomer.php" method="post" class="d-inline m-0">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="submit" class="btn btn-primary px-4 py-2 fw-bold">주문 완료 &raquo;</button>
                        </form>
                        <a href="./cart.php" class="btn btn-outline-danger px-4 py-2">주문 취소</a>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <?php
        require "./footer.php";
    ?>
