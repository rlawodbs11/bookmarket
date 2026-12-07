<?php
/**
 * ============================================================================
 * [파일 개요] menu.php - 상단 고정 에디토리얼 네비게이션 바(GNB) 공통 레이아웃
 * ============================================================================
 */
    date_default_timezone_set("Asia/Seoul");
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $cartTotalCount = 0;
    if (function_exists('getSessionCartTotalCount')) {
        $cartTotalCount = getSessionCartTotalCount();
    } elseif (isset($_SESSION["cartlist"]) && is_array($_SESSION["cartlist"])) {
        foreach ($_SESSION["cartlist"] as $cartItem) {
            $cartTotalCount += (int)($cartItem["quantity"] ?? 1);
        }
    }

    $sessionId = $_SESSION["sessionId"] ?? "";
    $sessionName = $_SESSION["sessionName"] ?? "";

    if (!isset($conn) || !$conn) {
        @include_once __DIR__ . "/dbconn.php";
    }
    require_once __DIR__ . "/siteSettings.php";
    $siteNoticeBanner = trim(getSiteSetting($conn ?? null, 'notice_banner', ''));
    $wishlistCount = 0;
    if (!empty($sessionId) && isset($conn) && $conn && function_exists('getUserWishlistIds')) {
        $wishlistCount = count(getUserWishlistIds($conn, (string)$sessionId));
    }
?>
<!-- BookMarket 공식 에디토리얼 디자인 (Noto Serif KR + Pretendard + Warm Ivory) -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Serif+KR:wght@600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/orioncactus/pretendard/dist/web/static/pretendard.css">
<link rel="stylesheet" href="./theme.css?v=<?php echo @filemtime(__DIR__ . '/theme.css') ?: '1'; ?>">
<header>
    <nav class="navbar navbar-expand-lg navbar-light fixed-top bm-editorial-nav">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center" href="./welcome.php">
                <span>BOOKMARKET</span>
            </a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarCollapse" aria-controls="navbarCollapse" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="navbarCollapse">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0 gap-lg-1">
                    <li class="nav-item"><a class="nav-link" href="./welcome.php">Home</a></li>
                    <li class="nav-item"><a class="nav-link" href="./books.php">도서 목록</a></li>
                    <?php if ($sessionId === 'admin'): ?>
                    <li class="nav-item"><a class="nav-link" href="./addBook.php">도서 등록</a></li>
                    <li class="nav-item"><a class="nav-link" href="./editBook.php">도서 관리</a></li>
                    <?php endif; ?>
                    <li class="nav-item"><a class="nav-link" href="./boardList.php">게시판</a></li>
                    <li class="nav-item"><a class="nav-link" href="./qnaList.php">Q&amp;A</a></li>
                    <?php if ($sessionId === 'admin'): ?>
                    <li class="nav-item">
                        <a class="nav-link fw-bold" style="color: #D94E28 !important;" href="./admin.php">관리자 콘솔</a>
                    </li>
                    <?php endif; ?>
                    <li class="nav-item">
                        <a class="nav-link position-relative" href="./cart.php">
                            장바구니<?php if ($cartTotalCount > 0): ?><span class="badge rounded-pill bg-danger ms-1"><?php echo $cartTotalCount; ?></span><?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-muted" href="https://www.yes24.com/Mall/Main/Book/001?CategoryNumber=001" target="_blank">YES24 &nearr;</a>
                    </li>
                </ul>

                <ul class="navbar-nav ms-auto mb-2 mb-lg-0 align-items-lg-center gap-lg-1">
                    <?php if (empty($sessionId)): ?>
                        <li class="nav-item"><a class="nav-link" href="./login.php">로그인</a></li>
                        <li class="nav-item ms-lg-1"><a class="nav-link bm-nav-signup" href="./addMember.php">회원가입</a></li>
                    <?php else: ?>
                        <li class="nav-item me-lg-2">
                            <span class="navbar-text small fw-semibold" style="color: #141413;">
                                <?php echo htmlspecialchars($sessionName); ?>님
                            </span>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="./wishlist.php">
                                찜 목록<span id="nav-wishlist-badge" class="badge rounded-pill bg-danger ms-1 <?php echo $wishlistCount > 0 ? '' : 'd-none'; ?>"><?php echo $wishlistCount; ?></span>
                            </a>
                        </li>
                        <li class="nav-item"><a class="nav-link fw-semibold" href="./myOrders.php">내 주문</a></li>
                        <li class="nav-item"><a class="nav-link" href="./trackDelivery.php">배송 조회</a></li>
                        <li class="nav-item"><a class="nav-link" href="./updateMember.php">회원정보</a></li>
                        <li class="nav-item"><a class="nav-link text-danger" href="./logout.php">로그아웃</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>
</header>
<?php if ($siteNoticeBanner !== ''): ?>
<div id="bm-site-notice-bar" class="text-center py-2 px-3 small fw-medium" style="margin-top: 58px; background: #141413; color: #F6F3EC; border-bottom: 1px solid #DDD7CC;">
    <span style="color: #D94E28;" class="me-1">●</span> <?php echo htmlspecialchars($siteNoticeBanner, ENT_QUOTES, 'UTF-8'); ?>
</div>
<?php endif; ?>
