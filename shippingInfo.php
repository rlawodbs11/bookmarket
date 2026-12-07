<?php
/**
 * ============================================================================
 * [파일 개요] shippingInfo.php - 도서 주문 시 배송 정보 입력 폼 페이지
 * ============================================================================
 * 1. 역할:
 *    - 장바구니(cart.php)에서 '주문하기'를 눌렀을 때 주문자의 성명, 배송일, 국가명, 우편번호, 주소, 연락처를
 *      입력받는 페이지입니다.
 *    - 사용자 편의를 위해 이전에 입력했던 배송 정보(`$_SESSION["shipping"]`)가 있거나
 *      현재 로그인한 회원(`$_SESSION["sessionId"]`)인 경우 DB(member 테이블)에서 이름·전화번호·주소를 조회하여
 *      입력칸에 자동으로 채워줍니다(Auto-fill).
 *
 * 2. 연동 파일:
 *    - cart.php              : 장바구니가 비어있을 경우 다시 장바구니로 리다이렉트
 *    - dbconn.php            : 로그인 회원의 기본 배송지 정보를 member 테이블에서 조회하기 위해 DB 연결
 *    - orderConfirmation.php : 입력한 배송 정보를 POST로 전달받아 주문 영수증 화면을 출력하는 다음 단계 페이지
 *
 * 3. 주요 PHP/세션/쿠키 개념 (교수님 질문 포인트 - ★매우 중요★):
 *    - [배송 정보 유지 방식: 세션(`$_SESSION['shipping']`) vs 쿠키(`setcookie`)]
 *      1) 교재 기본 방식 (쿠키 `setcookie` 활용):
 *         `setcookie("Shipping_name", urlencode($_POST["name"]), time() + 24 * 60 * 60, "/");` 처럼
 *         만료 시간(`time() + 86400`, 24시간)을 설정해 브라우저 쿠키에 배송 정보를 저장하고 `$_COOKIE`로 읽어옵니다.
 *      2) 본 프로젝트의 개선 방식 (세션 `$_SESSION["shipping"]` + 회원 DB 연동):
 *         쿠키는 브라우저(클라이언트)에 평문으로 저장되어 개인정보(성명, 전화번호, 주소)가 노출될 수 있으므로,
 *         본 프로젝트에서는 보안성을 높이기 위해 서버 세션(`$_SESSION["shipping"]`)에 배송 정보를 저장합니다.
 *         또한 로그인한 회원은 `member` 테이블에서 기본 정보를 자동으로 불러와 입력 편의성을 높였습니다.
 *    - `strtotime('+3 days')`: 현재 날짜로부터 3일 뒤의 타임스탬프를 계산하여 기본 배송일로 자동 설정합니다.
 * ============================================================================
 */
    // 세션 시작
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    // 회원 로그인 필수: 주문 및 배송 조회의 지속성을 보장하기 위해 로그인 후 주문 허용
    if (empty($_SESSION["sessionId"])) {
        header("Location: ./login.php?reason=order&redirect=" . urlencode("./shippingInfo.php"));
        exit;
    }

    // 장바구니 세션 확인: 장바구니가 비어있는 상태에서는 배송 정보 페이지로 직접 접근할 수 없도록 차단
    $cartList = isset($_SESSION["cartlist"]) ? $_SESSION["cartlist"] : [];

    // 장바구니가 비어있으면 장바구니 페이지(cart.php)로 리다이렉트
    if (empty($cartList)) {
        header("Location: ./cart.php");
        exit;
    }

    require_once "./dbconn.php";
    $csrfToken = getCsrfToken();
    // 주문 확인 페이지에서 '정보 수정'을 눌러 돌아온 경우, 이전에 입력했던 배송 정보를 세션에서 복원
    $prevShipping = $_SESSION["shipping"] ?? [];
    $defaultName = $prevShipping["name"] ?? "";
    $defaultPhone = $prevShipping["phone"] ?? "";
    $defaultAddress = $prevShipping["addressName"] ?? "";
    $defaultZip = $prevShipping["zipCode"] ?? "";
    $defaultCountry = $prevShipping["country"] ?? "대한민국";
    // 기본 배송일은 주문일(오늘)로부터 3일 후로 자동 세팅
    $defaultDate = $prevShipping["shippingDate"] ?? date('Y-m-d', strtotime('+3 days'));

    // 세션에 이전 배송정보가 없고 로그인 상태라면 회원 DB(member 테이블)에서 회원의 성명, 연락처, 주소를 기본값으로 조회
    if (empty($defaultName) && !empty($_SESSION["sessionId"]) && $conn) {
        if ($mStmt = mysqli_prepare($conn, "SELECT name, phone, address FROM member WHERE id = ? LIMIT 1")) {
            mysqli_stmt_bind_param($mStmt, "s", $_SESSION["sessionId"]);
            mysqli_stmt_execute($mStmt);
            $mRes = mysqli_stmt_get_result($mStmt);
            if ($mRes && $mRow = mysqli_fetch_assoc($mRes)) {
                $defaultName = $mRow["name"] ?? "";
                $defaultPhone = $mRow["phone"] ?? "";
                $defaultAddress = $mRow["address"] ?? "";
            }
            mysqli_stmt_close($mStmt);
        }
    }
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>배송 정보 입력 - BookMarket</title>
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
                    <h1 class="display-5 fw-bold">배송 정보</h1>
                    <p class="col-md-8 fs-4">Shipping Information</p>
                </div>
            </div>

            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="card p-4 shadow-sm border rounded-3 bg-light">
                        <?php if (($_GET["error"] ?? "") === "csrf"): ?>
                            <div class="alert alert-danger border rounded-0 small mb-3" role="alert">
                                유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.
                            </div>
                        <?php endif; ?>
                        <!-- 배송 정보 입력 폼: 제출 시 orderConfirmation.php로 POST 전송 -->
                        <form name="shippingForm" action="./orderConfirmation.php" method="post">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                            <div class="mb-3 row">
                                <label for="name" class="col-sm-3 col-form-label fw-bold">성명</label>
                                <div class="col-sm-9">
                                    <input type="text" id="name" name="name" class="form-control" value="<?php echo htmlspecialchars($defaultName); ?>" placeholder="주문자 성명을 입력하세요" required>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="shippingDate" class="col-sm-3 col-form-label fw-bold">배송일</label>
                                <div class="col-sm-9">
                                    <input type="date" id="shippingDate" name="shippingDate" class="form-control" value="<?php echo htmlspecialchars($defaultDate); ?>" required>
                                    <div class="form-text text-muted">기본 배송일은 주문일로부터 3일 후입니다.</div>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="country" class="col-sm-3 col-form-label fw-bold">국가명</label>
                                <div class="col-sm-9">
                                    <input type="text" id="country" name="country" class="form-control" value="<?php echo htmlspecialchars($defaultCountry); ?>" required>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="zipCode" class="col-sm-3 col-form-label fw-bold">우편번호</label>
                                <div class="col-sm-9">
                                    <input type="text" id="zipCode" name="zipCode" class="form-control" value="<?php echo htmlspecialchars($defaultZip); ?>" placeholder="예: 06234" required>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="addressName" class="col-sm-3 col-form-label fw-bold">주소</label>
                                <div class="col-sm-9">
                                    <input type="text" id="addressName" name="addressName" class="form-control" value="<?php echo htmlspecialchars($defaultAddress); ?>" placeholder="상세 주소를 입력하세요" required>
                                </div>
                            </div>

                            <div class="mb-4 row">
                                <label for="phone" class="col-sm-3 col-form-label fw-bold">연락처</label>
                                <div class="col-sm-9">
                                    <input type="tel" id="phone" name="phone" class="form-control" value="<?php echo htmlspecialchars($defaultPhone); ?>" placeholder="예: 010-1234-5678" required>
                                </div>
                            </div>

                            <!-- 하단 이동 버튼: 이전(장바구니), 주문 확인(제출), 취소(도서 목록) -->
                            <div class="text-center pt-3 border-top d-flex justify-content-center gap-2">
                                <a href="./cart.php" class="btn btn-secondary px-4">이전 (장바구니)</a>
                                <button type="submit" class="btn btn-primary px-4">주문 확인 &raquo;</button>
                                <a href="./books.php" class="btn btn-outline-danger px-4">취소</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <?php
        require "./footer.php";
    ?>
