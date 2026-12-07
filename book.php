<?php
/**
 * ============================================================================
 * [파일 개요] book.php - 단일 도서 상세 정보 조회 페이지
 * ============================================================================
 * 1. 역할:
 *    - URL 쿼리 스트링(?id=ISBN...)으로 전달받은 도서코드를 기반으로
 *      DB에서 해당 도서의 상세 정보를 조회하여 화면에 출력합니다.
 *    - 사용자는 '도서 주문(장바구니 담기)', '장바구니 확인', '도서 목록', 'YES24 구매'를 할 수 있으며,
 *      관리자(admin)로 로그인한 경우에는 '도서 수정' 및 '도서 삭제' 버튼이 추가로 활성화됩니다.
 *
 * 2. 연동 파일:
 *    - model.php             : getBookById($id)로 특정 도서의 상세 데이터를 조회
 *    - exceptionNoBookId.php : 존재하지 않는 도서코드로 접근 시 예외 안내 페이지로 리다이렉트
 *    - addCart.php           : '도서 주문' 클릭 시 해당 도서를 세션 장바구니에 추가
 *    - updateBook.php        : 관리자 전용 도서 수정 폼 페이지로 이동
 *    - deleteBook.php        : 관리자 전용 도서 삭제 처리 (CSRF 토큰 함께 전달)
 *
 * 3. 주요 PHP/보안 개념 (교수님 질문 포인트):
 *    - $_GET["id"] 수신 및 예외 처리: 잘못된 도서코드 요청 시 header("Location: ...")로 예외 페이지 이동
 *    - 관리자 권한 체크: $_SESSION["sessionId"] === "admin" 조건문으로 관리자 전용 UI(수정/삭제 버튼) 노출 제어
 *    - nl2br(): DB에 저장된 줄바꿈 문자(\n)를 HTML <br> 태그로 변환하여 줄바꿈 유지
 *    - CSRF(사이트 간 요청 위조) 방어: 삭제 요청 시 세션에 생성된 CSRF 토큰($csrfToken)을 함께 전송하여 검증
 * ============================================================================
 */
    require "./model.php";
    require_once "./visitorLog.php";

    // URL GET 파라미터(?id=...)로 전달된 도서코드 확인 및 양끝 공백 제거(trim)
    $id = isset($_GET["id"]) ? trim($_GET["id"]) : "";
    // model.php의 getBookById()를 호출하여 Prepared Statement로 안전하게 DB에서 도서 조회
    $book = getBookById($id);

    // 요청한 도서코드가 비어있거나 DB에 존재하지 않으면 전용 예외 처리 페이지(exceptionNoBookId.php)로 즉시 이동
    if (!$book) {
        header("Location: ./exceptionNoBookId.php?id=" . urlencode($id));
        exit;
    }
    // 관리자 도서 삭제 시 위조된 요청(CSRF)을 막기 위해 세션 기반 보안 토큰 발급
    $csrfToken = getCsrfToken();

    // 최근 본 도서 기록 (세션 + 쿠키) 및 현재 회원 찜 여부 확인
    if (function_exists('recordRecentBook')) {
        recordRecentBook($id);
    }
    $isWishlisted = (!empty($_SESSION["sessionId"]) && $conn && function_exists('getUserWishlistIds'))
        ? isset(getUserWishlistIds($conn, (string)$_SESSION["sessionId"])[$id])
        : false;

    // 해당 도서에 등록된 Q&A 문의 목록 조회 (최신순 10건)
    $bookQnas = [];
    if (!empty($id) && $conn) {
        $qnaStmt = mysqli_prepare($conn, "SELECT q_id, title, id, name, is_secret, status, answer, regist_day FROM qna WHERE b_id = ? ORDER BY q_id DESC LIMIT 10");
        mysqli_stmt_bind_param($qnaStmt, "s", $id);
        mysqli_stmt_execute($qnaStmt);
        $resQna = mysqli_stmt_get_result($qnaStmt);
        if ($resQna) {
            while ($qRow = mysqli_fetch_assoc($resQna)) {
                $bookQnas[] = $qRow;
            }
        }
        mysqli_stmt_close($qnaStmt);
    }

    // 해당 도서의 별점 리뷰 통계/목록 및 AI 3줄 요약 초기 생성
    $reviewStats = getBookReviewStatsAndList($id, $conn);
    $reviewSummary = generateLocalReviewSummary($book["name"], $reviewStats);
    $currentReviewUid = $_SESSION["sessionId"] ?? "";
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title><?php echo $book ? htmlspecialchars($book["name"]) : "도서 정보"; ?> - BookMarket</title>
    <link href="./css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        .star-picker-btn { background: transparent; border: none; padding: 0 2px; font-size: 1.45rem; color: #cbd5e1; cursor: pointer; transition: transform 0.12s ease, color 0.12s ease; }
        .star-picker-btn.active { color: #f59e0b; }
        .star-picker-btn:hover { transform: scale(1.15); }
        .review-bar-track { height: 8px; background-color: #e2e8f0; border-radius: 999px; overflow: hidden; }
        .review-bar-fill { height: 100%; background-color: #f59e0b; border-radius: 999px; transition: width 0.3s ease; }
        .ai-summary-box { background: var(--bm-paper, #FAF8F4); border: 1px solid var(--bm-border, #DDD7CC); border-left: 3px solid var(--bm-primary, #D94E28); border-radius: 12px; }
    </style>
</head>
<body class="d-flex flex-column h-100">
    <?php
        // 상단 네비게이션 메뉴 포함 (내부에서 session_start()가 수행됨)
        require "./menu.php";
    ?>

    <br>

    <main>
        <div class="container py-5">
            <!-- 상단 배너 영역 -->
            <div class="p-5 mb-4 bg-body-tertiary rounded-3">
                <div class="container-fluid py-5">
                    <h1 class="display-5 fw-bold">도서 정보</h1>
                    <p class="col-md-8 fs-4">Book Information</p>
                </div>
            </div>

            <?php if ($book): ?>
                <div class="row align-items-md-stretch">
                    <!-- 좌측: 도서 표지 이미지 / 기본 아이콘 영역 -->
                    <div class="col-md-5 mb-4 text-center">
                        <div class="p-4 bg-light border rounded-3 h-100 d-flex flex-column justify-content-center align-items-center shadow-sm">
                            <?php if (!empty($book["filename"]) && file_exists("./uploads/" . $book["filename"])): ?>
                                <!-- 업로드 폴더(./uploads/)에 실제 이미지 파일이 존재하면 화면에 표시 -->
                                <img src="./uploads/<?php echo htmlspecialchars($book["filename"]); ?>" class="img-fluid rounded mb-3 shadow-sm" style="max-height: 280px; object-fit: contain;" alt="<?php echo htmlspecialchars($book["name"]); ?>">
                            <?php else: ?>
                                <!-- 이미지가 없을 때 대체 SVG 아이콘 표시 -->
                                <svg xmlns="http://www.w3.org/2000/svg" width="130" height="130" fill="#6c757d" class="bi bi-book-half mb-4" viewBox="0 0 16 16">
                                    <path d="M8.5 2.687c.654-.689 1.782-.886 3.112-.752 1.234.124 2.503.523 3.388.893v9.923c-.918-.35-2.107-.692-3.287-.81-1.094-.111-2.278-.039-3.213.492zM8 1.783C7.015.936 5.587.81 4.287.94c-1.514.153-3.042.672-3.994 1.105A.5.5 0 0 0 0 2.5v11a.5.5 0 0 0 .707.455c.882-.4 2.303-.881 3.68-1.02 1.409-.142 2.59.087 3.223.877a.5.5 0 0 0 .78 0c.633-.79 1.814-1.019 3.222-.877 1.378.139 2.8.62 3.681 1.02A.5.5 0 0 1 16 13.5v-11a.5.5 0 0 0-.293-.455c-.952-.433-2.48-.952-3.994-1.105C10.413.809 8.985.936 8 1.783z"/>
                                </svg>
                            <?php endif; ?>
                            <h4 class="fw-bold mb-2"><?php echo htmlspecialchars($book["name"]); ?></h4>
                            <span class="badge bg-primary fs-6"><?php echo htmlspecialchars($book["category"]); ?></span>
                        </div>
                    </div>

                    <!-- 우측: 도서 상세 스펙 및 액션 버튼 영역 -->
                    <div class="col-md-7 mb-4">
                        <div class="h-100 p-4 border rounded-3 bg-light d-flex flex-column shadow-sm">
                            <h2 class="fw-bold mb-2"><?php echo htmlspecialchars($book["name"]); ?></h2>
                            <div class="mb-3">
                                <a href="#book-review-section" id="top-rating-badge" class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle text-decoration-none px-3 py-2" style="font-size: 0.85rem;">
                                    <?php if ((int)$reviewStats['total_count'] > 0): ?>
                                        ★ <?php echo number_format((float)$reviewStats['avg_rating'], 1); ?> (<?php echo (int)$reviewStats['total_count']; ?>개 리뷰) &middot; AI 요약 보기 &raquo;
                                    <?php else: ?>
                                        ☆ 아직 리뷰 없음 &middot; 첫 리뷰 남기기 &raquo;
                                    <?php endif; ?>
                                </a>
                            </div>
                            <!-- 상세 설명은 htmlspecialchars로 이스케이프 후 nl2br로 개행문자(\n)를 <br>로 변환 -->
                            <p class="text-secondary mb-4 leading-relaxed"><?php echo nl2br(htmlspecialchars($book["description"])); ?></p>

                            <ul class="list-group list-group-flush mb-4">
                                <li class="list-group-item bg-transparent"><strong>도서코드 :</strong> <span class="badge bg-danger fs-6"><?php echo htmlspecialchars($id); ?></span></li>
                                <li class="list-group-item bg-transparent"><strong>저자 :</strong> <?php echo htmlspecialchars($book["author"]); ?></li>
                                <li class="list-group-item bg-transparent"><strong>출판일 :</strong> <?php echo htmlspecialchars($book["releaseDate"]); ?></li>
                                <li class="list-group-item bg-transparent"><strong>분류 :</strong> <?php echo htmlspecialchars($book["category"]); ?></li>
                                <li class="list-group-item bg-transparent"><strong>재고 수 :</strong> <?php echo number_format($book["unitsInStock"]); ?>권</li>
                                <!-- 도서 상태 코드(N: 신규도서, E: E-Book, O: 중고도서)를 삼항 연산자로 한글 변환 -->
                                <li class="list-group-item bg-transparent"><strong>상태 :</strong> <?php echo ($book["condition"] === "N") ? "신규도서" : (($book["condition"] === "E") ? "E-Book" : "중고도서"); ?></li>
                            </ul>

                            <!-- 판매 가격 및 수량 선택 카드 -->
                            <div class="mb-4 p-3 bg-white border rounded-3">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="text-secondary">도서 판매가 (1권)</span>
                                    <h4 class="text-danger fw-bold mb-0" id="unit-price-display" data-unit-price="<?php echo (int)$book["unitPrice"]; ?>">
                                        <?php echo number_format($book["unitPrice"]); ?>원
                                    </h4>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span class="fw-bold">구매 수량 선택</span>
                                    <div class="input-group" style="width: 140px;">
                                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-qty-minus" onclick="changeQty(-1)">-</button>
                                        <input type="number" id="order-quantity" name="quantity" class="form-control form-control-sm text-center fw-bold" value="1" min="1" max="999" oninput="updateTotalPricePreview()">
                                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-qty-plus" onclick="changeQty(1)">+</button>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                    <span class="fw-bold fs-6">총 결제 예정 금액</span>
                                    <span class="text-danger fw-bold fs-4" id="total-price-preview"><?php echo number_format($book["unitPrice"]); ?>원</span>
                                </div>
                            </div>

                            <!-- 액션 버튼 영역 (바로 구매, 장바구니 담기, 목록 이동, 관리자 전용 수정/삭제 등) -->
                            <div class="mt-auto">
                                <div class="d-flex flex-wrap gap-2">
                                    <!-- [신규 UX] 바로 구매 버튼: 장바구니 페이지를 건너뛰고 곧바로 배송 정보 입력(shippingInfo.php)으로 다이렉트 직행 -->
                                    <button type="button" class="btn btn-danger fw-bold px-3 py-2 flex-grow-1" onclick="handleBuyNow('<?php echo htmlspecialchars($id, ENT_QUOTES); ?>', '<?php echo htmlspecialchars($book["name"], ENT_QUOTES); ?>')">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-lightning-charge-fill me-1" viewBox="0 0 16 16">
                                            <path d="M11.251.068a.5.5 0 0 1 .227.58L9.677 6.5H13a.5.5 0 0 1 .364.843l-8 8.5a.5.5 0 0 1-.842-.49L6.323 9.5H3a.5.5 0 0 1-.364-.843l8-8.5a.5.5 0 0 1 .615-.09z"/>
                                        </svg>
                                        바로 구매 &raquo;
                                    </button>

                                    <!-- 장바구니 담기 버튼: 선택된 수량을 세션에 추가한 뒤 안내 모달 또는 장바구니 이동 -->
                                    <button type="button" class="btn btn-info text-white fw-bold px-3 py-2" onclick="handleAddToCart('<?php echo htmlspecialchars($id, ENT_QUOTES); ?>', '<?php echo htmlspecialchars($book["name"], ENT_QUOTES); ?>')">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-cart-plus me-1" viewBox="0 0 16 16">
                                            <path d="M9 5.5a.5.5 0 0 0-1 0V7H6.5a.5.5 0 0 0 0 1H8v1.5a.5.5 0 0 0 1 0V8h1.5a.5.5 0 0 0 0-1H9z"/>
                                            <path d="M.5 1a.5.5 0 0 0 0 1h1.11l.401 1.607 1.498 7.985A.5.5 0 0 0 4 12h1a2 2 0 1 0 0 4 2 2 0 0 0 0-4h7a2 2 0 1 0 0 4 2 2 0 0 0 0-4h1a.5.5 0 0 0 .491-.408l1.5-8A.5.5 0 0 0 14.5 3H2.89l-.405-1.621A.5.5 0 0 0 2 1zm3.915 10L3.102 4h10.796l-1.313 7zM6 14a1 1 0 1 1-2 0 1 1 0 0 1 2 0m7 0a1 1 0 1 1-2 0 1 1 0 0 1 2 0"/>
                                        </svg>
                                        장바구니 담기
                                    </button>

                                    <button type="button"
                                            id="detail-wishlist-btn"
                                            class="btn <?php echo $isWishlisted ? 'btn-outline-primary' : 'btn-outline-secondary'; ?> px-3 py-2"
                                            onclick="toggleDetailWishlist('<?php echo htmlspecialchars($id, ENT_QUOTES); ?>', this)">
                                        <i class="bi <?php echo $isWishlisted ? 'bi-heart-fill text-danger' : 'bi-heart'; ?> me-1"></i>
                                        <span><?php echo $isWishlisted ? '찜한 도서' : '찜하기'; ?></span>
                                    </button>
                                    <a href="./cart.php" class="btn btn-warning px-3 py-2">
                                        장바구니 확인
                                    </a>
                                    <a href="./books.php" class="btn btn-secondary px-3 py-2">
                                        도서 목록
                                    </a>

                                    <!-- [핵심 권한 체크] 현재 로그인한 세션 아이디($_SESSION["sessionId"])가 'admin'(관리자)일 때만 수정/삭제 버튼을 렌더링 -->
                                    <?php if (isset($_SESSION["sessionId"]) && $_SESSION["sessionId"] === "admin"): ?>
                                        <a href="./updateBook.php?id=<?php echo urlencode($id); ?>" class="btn btn-success px-3 py-2">
                                            도서 수정
                                        </a>
                                        <button type="button" class="btn btn-danger px-3 py-2" onclick="deleteBookConfirm('<?php echo htmlspecialchars($id, ENT_QUOTES); ?>', '<?php echo htmlspecialchars($book["name"], ENT_QUOTES); ?>')">
                                            도서 삭제
                                        </button>
                                    <?php endif; ?>

                                    <!-- 외부 구매 링크(YES24 등)가 등록되어 있는 경우에만 새 창(target="_blank") 링크 버튼 표시 -->
                                    <?php if (!empty($book["link"])): ?>
                                        <a href="<?php echo htmlspecialchars($book["link"]); ?>" target="_blank" class="btn btn-outline-dark px-3 py-2">
                                            YES24 구매 &nearr;
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 도서 별점 리뷰 + AI 3줄 요약 & 키워드 섹션 -->
                <div class="card mt-4 border-0 shadow-sm" id="book-review-section">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2 border-bottom">
                        <div>
                            <h4 class="fw-bold mb-0 text-dark">
                                <i class="bi bi-star-fill text-warning me-2"></i>독자 별점 리뷰 &amp; AI 3줄 요약
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle ms-1 fs-6" id="review-total-badge"><?php echo (int)$reviewStats['total_count']; ?>건</span>
                            </h4>
                            <small class="text-muted">실제 독자들의 평점 분포와 AI가 핵심만 추린 3줄 요약을 한눈에 확인해 보세요.</small>
                        </div>
                        <button type="button" class="btn btn-outline-primary btn-sm" id="btn-ai-refresh" onclick="refreshAiSummary()">
                            <i class="bi bi-stars me-1"></i> AI 요약 새로고침
                        </button>
                    </div>

                    <div class="card-body p-4">
                        <div class="row g-4 mb-4">
                            <!-- 좌측: 평균 별점 & 5★~1★ 분포 막대 -->
                            <div class="col-lg-5">
                                <div class="p-3 bg-light border rounded-3 h-100 d-flex flex-column justify-content-center">
                                    <div class="d-flex align-items-center gap-3 mb-3">
                                        <div class="text-center px-2">
                                            <div class="display-5 fw-bold text-dark lh-1" id="review-avg-score"><?php echo number_format((float)$reviewStats['avg_rating'], 1); ?></div>
                                            <div class="text-muted small mt-1">/ 5.0</div>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="text-warning fs-5 mb-1" id="review-avg-stars">
                                                <?php
                                                    $roundedStars = (int)round((float)$reviewStats['avg_rating']);
                                                    for ($s = 1; $s <= 5; $s++) {
                                                        echo ($s <= $roundedStars) ? '★' : '<span class="text-secondary opacity-25">★</span>';
                                                    }
                                                ?>
                                            </div>
                                            <div class="small text-secondary" id="review-count-label">
                                                총 <strong><?php echo (int)$reviewStats['total_count']; ?></strong>명의 독자가 평가했습니다.
                                            </div>
                                        </div>
                                    </div>

                                    <?php for ($star = 5; $star >= 1; $star--):
                                        $cnt = (int)($reviewStats['distribution'][$star] ?? 0);
                                        $pct = ($reviewStats['total_count'] > 0) ? (int)round(($cnt / $reviewStats['total_count']) * 100) : 0;
                                    ?>
                                        <div class="d-flex align-items-center gap-2 mb-1 small">
                                            <span style="width: 34px;" class="fw-medium text-secondary"><?php echo $star; ?>점</span>
                                            <div class="review-bar-track flex-grow-1">
                                                <div class="review-bar-fill" id="dist-bar-<?php echo $star; ?>" style="width: <?php echo $pct; ?>%;"></div>
                                            </div>
                                            <span style="width: 44px;" class="text-end text-muted" id="dist-pct-<?php echo $star; ?>"><?php echo $cnt; ?>명</span>
                                        </div>
                                    <?php endfor; ?>
                                </div>
                            </div>

                            <!-- 우측: AI 리뷰 3줄 요약 & 핵심 해시태그 -->
                            <div class="col-lg-7">
                                <div class="ai-summary-box p-3 p-md-4 h-100 d-flex flex-column justify-content-between">
                                    <div>
                                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1" id="ai-summary-engine">
                                                <?php echo htmlspecialchars($reviewSummary['engine_label']); ?>
                                            </span>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1" id="ai-positive-rate">
                                                😊 긍정 리뷰 <?php echo (int)$reviewSummary['positive_rate']; ?>%
                                            </span>
                                        </div>
                                        <ul class="mb-3 ps-3 small text-dark" id="ai-summary-lines" style="line-height: 1.65;">
                                            <?php foreach ($reviewSummary['summary_lines'] as $sLine): ?>
                                                <li class="mb-1"><?php echo htmlspecialchars($sLine); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2 pt-2 border-top" id="ai-summary-keywords">
                                        <?php foreach ($reviewSummary['keywords'] as $kwTag): ?>
                                            <span class="badge rounded-pill bg-white text-primary border border-primary-subtle px-2 py-1"><?php echo htmlspecialchars($kwTag); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 리뷰 작성 폼 -->
                        <div class="p-3 bg-light border rounded-3 mb-4">
                            <?php if ($currentReviewUid !== ""): ?>
                                <form id="review-write-form" onsubmit="submitReview(event)">
                                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                        <span class="fw-bold text-dark"><i class="bi bi-pencil-square text-primary me-1"></i>내 별점 리뷰 남기기</span>
                                        <div class="d-flex align-items-center gap-1" id="star-picker-group" aria-label="별점 선택">
                                            <?php for ($p = 1; $p <= 5; $p++): ?>
                                                <button type="button" class="star-picker-btn active" data-star="<?php echo $p; ?>" onclick="selectReviewRating(<?php echo $p; ?>)">★</button>
                                            <?php endfor; ?>
                                            <span class="ms-2 fw-bold text-warning-emphasis small" id="picked-rating-text">5점 (최고예요!)</span>
                                        </div>
                                    </div>
                                    <input type="hidden" id="review-rating-input" value="5">
                                    <div class="mb-2">
                                        <textarea id="review-content-input" class="form-control" rows="2" maxlength="500" placeholder="이 책을 읽고 느낀 장점, 추천 대상, 난이도 등을 솔직하게 작성해 주세요 (5~500자)" oninput="updateReviewCharCount()" required></textarea>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <small class="text-muted"><span id="review-char-count">0</span> / 500자</small>
                                        <button type="submit" id="btn-submit-review" class="btn btn-primary btn-sm px-3 fw-semibold">
                                            <i class="bi bi-send me-1"></i> 리뷰 등록하기
                                        </button>
                                    </div>
                                </form>
                            <?php else: ?>
                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                    <span class="text-secondary small"><i class="bi bi-lock me-1"></i> 로그인하신 회원만 도서 별점 및 한줄평 리뷰를 작성할 수 있습니다.</span>
                                    <a href="./login.php" class="btn btn-outline-primary btn-sm">🔐 로그인하고 리뷰 작성하기</a>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- 리뷰 목록 -->
                        <div id="review-list-container">
                            <?php if (empty($reviewStats['reviews'])): ?>
                                <div class="text-center py-4 text-muted small">
                                    아직 등록된 독자 리뷰가 없습니다. 첫 번째 리뷰의 주인공이 되어보세요!
                                </div>
                            <?php else: ?>
                                <div class="list-group list-group-flush">
                                    <?php foreach ($reviewStats['reviews'] as $rv):
                                        $canDelete = ($currentReviewUid !== "" && ($currentReviewUid === "admin" || $currentReviewUid === $rv['member_id']));
                                    ?>
                                        <div class="list-group-item px-0 py-3">
                                            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-1">
                                                <div>
                                                    <span class="fw-bold text-dark me-2"><?php echo htmlspecialchars($rv['masked_name']); ?></span>
                                                    <span class="text-warning small me-2">
                                                        <?php echo str_repeat('★', (int)$rv['rating']) . str_repeat('☆', 5 - (int)$rv['rating']); ?>
                                                    </span>
                                                    <span class="text-muted small"><?php echo htmlspecialchars(substr($rv['regist_day'], 0, 10)); ?></span>
                                                </div>
                                                <div class="d-flex align-items-center gap-2">
                                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.78rem;" onclick="markReviewHelpful(<?php echo (int)$rv['r_id']; ?>, this)">
                                                        👍 도움돼요 (<span><?php echo (int)$rv['helpful_count']; ?></span>)
                                                    </button>
                                                    <?php if ($canDelete): ?>
                                                        <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" style="font-size: 0.78rem;" onclick="deleteReview(<?php echo (int)$rv['r_id']; ?>)">
                                                            삭제
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <p class="mb-0 text-secondary small" style="line-height: 1.55;"><?php echo nl2br(htmlspecialchars($rv['content'])); ?></p>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- 도서 전용 Q&A (상품 문의) 섹션 -->
                <div class="card mt-4 border-0 shadow-sm" id="book-qna-section">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2 border-bottom">
                        <div>
                            <h4 class="fw-bold mb-0 text-dark">
                                <i class="bi bi-chat-left-dots text-primary me-2"></i>이 도서에 대한 Q&amp;A
                                <span class="badge bg-secondary ms-1 fs-6"><?php echo count($bookQnas); ?>건</span>
                            </h4>
                            <small class="text-muted">배송 일정, 도서 부록/개정판 여부 등 궁금한 점을 질문해 보세요.</small>
                        </div>
                        <div>
                            <a href="./qnaWrite.php?book_id=<?php echo urlencode($id); ?>" class="btn btn-outline-primary btn-sm">
                                <i class="bi bi-pencil me-1"></i> 이 도서에 질문하기
                            </a>
                            <a href="./qnaList.php?tab=book" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-grid me-1"></i> 전체 Q&amp;A 보기
                            </a>
                        </div>
                    </div>

                    <div class="card-body p-0">
                        <?php if (empty($bookQnas)): ?>
                            <div class="text-center py-5 text-muted">
                                <i class="bi bi-chat-square-text fs-2 d-block mb-2 text-secondary"></i>
                                아직 이 도서에 등록된 Q&amp;A 문의가 없습니다.<br>
                                첫 번째 질문을 남겨보세요!
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="text-center" style="width: 80px;">번호</th>
                                            <th>문의 제목</th>
                                            <th class="text-center" style="width: 110px;">작성자</th>
                                            <th class="text-center" style="width: 100px;">답변상태</th>
                                            <th class="text-center" style="width: 110px;">등록일</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $currentUid = $_SESSION["sessionId"] ?? "";
                                        $isCurAdmin = ($currentUid === "admin");
                                        foreach ($bookQnas as $bq):
                                            $sec = ($bq['is_secret'] === 'Y');
                                            $canSee = (!$sec) || $isCurAdmin || (!empty($currentUid) && $currentUid === $bq['id']);
                                        ?>
                                        <tr>
                                            <td class="text-center text-muted small">#<?php echo (int)$bq['q_id']; ?></td>
                                            <td>
                                                <?php if ($canSee): ?>
                                                    <a href="./qnaView.php?q_id=<?php echo (int)$bq['q_id']; ?>" class="text-dark text-decoration-none fw-medium">
                                                        <?php if ($sec): ?>
                                                            <i class="bi bi-lock-fill text-warning me-1"></i>
                                                        <?php endif; ?>
                                                        <?php echo htmlspecialchars($bq['title']); ?>
                                                    </a>
                                                    <?php if (!empty($bq['answer'])): ?>
                                                        <span class="badge bg-success-subtle text-success border border-success-subtle ms-1" style="font-size: 0.7rem;">답변완료</span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted" style="cursor: not-allowed;" onclick="alert('비밀글은 작성자와 관리자만 확인할 수 있습니다.');">
                                                        <i class="bi bi-lock-fill text-warning me-1"></i> 비밀글로 보호된 문의입니다.
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center small text-muted">
                                                <?php
                                                $uN = $bq['name'];
                                                echo htmlspecialchars(mb_strlen($uN) > 1 ? mb_substr($uN, 0, 1) . '*' . mb_substr($uN, 2) : $uN);
                                                ?>
                                            </td>
                                            <td class="text-center">
                                                <?php if ($bq['status'] === '답변완료'): ?>
                                                    <span class="badge bg-success">답변완료</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning text-dark">대기중</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center text-muted small">
                                                <?php echo htmlspecialchars(substr($bq['regist_day'], 0, 10)); ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-warning text-center py-5" role="alert">
                    <h4 class="alert-heading fw-bold">도서를 찾을 수 없습니다.</h4>
                    <p class="mb-4">요청하신 도서 정보(ID: <?php echo htmlspecialchars($id); ?>)가 존재하지 않거나 잘못된 접근입니다.</p>
                    <a href="./books.php" class="btn btn-primary">도서목록으로 돌아가기</a>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script>
        // 단가 및 수량 기반 실시간 총금액 계산
        function getSelectedQuantity() {
            const input = document.getElementById('order-quantity');
            let q = parseInt(input.value, 10);
            if (isNaN(q) || q < 1) {
                q = 1;
                input.value = 1;
            }
            return q;
        }

        function changeQty(delta) {
            const input = document.getElementById('order-quantity');
            let cur = parseInt(input.value, 10) || 1;
            cur += delta;
            if (cur < 1) cur = 1;
            if (cur > 999) cur = 999;
            input.value = cur;
            updateTotalPricePreview();
        }

        function updateTotalPricePreview() {
            const q = getSelectedQuantity();
            const priceEl = document.getElementById('unit-price-display');
            const unitPrice = parseInt(priceEl.getAttribute('data-unit-price'), 10) || 0;
            const total = unitPrice * q;
            document.getElementById('total-price-preview').textContent = total.toLocaleString() + '원';
        }

        /**
         * [⚡ 바로 구매 처리 함수]
         * 장바구니 페이지를 거치지 않고, 선택한 수량으로 즉시 배송정보 입력창(shippingInfo.php)으로 다이렉트 이동!
         */
        function handleBuyNow(bookId, bookName) {
            const q = getSelectedQuantity();
            submitPostAction('./addCart.php', { id: bookId, quantity: q, buy_now: '1', csrf_token: csrfToken });
        }

        /**
         * [🛒 장바구니 담기 처리 함수]
         * 선택한 수량을 장바구니에 담은 후, 장바구니로 바로 갈지 쇼핑을 계속할지 사용자에게 선택지를 제공
         */
        function handleAddToCart(bookId, bookName) {
            const q = getSelectedQuantity();
            if (typeof Swal !== "undefined") {
                Swal.fire({
                    title: '장바구니 담기',
                    html: `<strong>${bookName}</strong> (${q}권)<br>장바구니에 담으시겠습니까?`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#141413',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: '장바구니로 이동',
                    cancelButtonText: '쇼핑 계속하기'
                }).then((result) => {
                    if (result.isConfirmed) {
                        submitPostAction('./addCart.php', { id: bookId, quantity: q, csrf_token: csrfToken });
                    } else if (result.dismiss === Swal.DismissReason.cancel) {
                        // 비동기로 장바구니에만 추가하고 상단 장바구니 배지를 즉시 동기화
                        const body = new URLSearchParams({ id: bookId, quantity: String(q), format: 'json', csrf_token: csrfToken });
                        fetch('./addCart.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                            body: body.toString()
                        })
                            .then((r) => r.json())
                            .then((res) => {
                                if (res && typeof res.cart_total_count === 'number' && typeof window.bmUpdateNavbarCartBadge === 'function') {
                                    window.bmUpdateNavbarCartBadge(res.cart_total_count);
                                }
                                Swal.fire({
                                    icon: 'success',
                                    title: '담기 완료',
                                    text: '도서가 장바구니에 안전하게 담겼습니다.',
                                    timer: 1500,
                                    showConfirmButton: false
                                });
                            });
                    }
                });
            } else {
                if (confirm(`'${bookName}' (${q}권)을 장바구니에 담으시겠습니까?`)) {
                    submitPostAction('./addCart.php', { id: bookId, quantity: q, csrf_token: csrfToken });
                }
            }
        }

        /**
         * [레거시 호환용 장바구니 담기 확인 함수]
         */
        function addToCartConfirm(bookId, bookName) {
            handleAddToCart(bookId, bookName);
        }

        async function toggleDetailWishlist(bookId, btn) {
            const fd = new FormData();
            fd.append('b_id', bookId);
            fd.append('csrf_token', csrfToken);
            try {
                const res = await fetch('./toggleWishlist.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: fd
                });
                const data = await res.json();
                if (data.need_login && data.login_url) {
                    if (confirm('찜하기 기능은 로그인 후 이용할 수 있습니다. 로그인 페이지로 이동할까요?')) {
                        window.location.href = data.login_url + '?redirect=' + encodeURIComponent('./book.php?id=' + bookId);
                    }
                    return;
                }
                if (!data.success) {
                    alert(data.message || '처리에 실패했습니다.');
                    return;
                }
                btn.classList.toggle('btn-outline-primary', data.wishlisted);
                btn.classList.toggle('btn-outline-secondary', !data.wishlisted);
                const icon = btn.querySelector('i');
                const label = btn.querySelector('span');
                if (icon) icon.className = data.wishlisted ? 'bi bi-heart-fill text-danger me-1' : 'bi bi-heart me-1';
                if (label) label.textContent = data.wishlisted ? '찜한 도서' : '찜하기';

                const navBadge = document.getElementById('nav-wishlist-badge');
                if (navBadge && typeof data.count === 'number') {
                    navBadge.textContent = String(data.count);
                    navBadge.classList.toggle('d-none', data.count <= 0);
                }
            } catch (e) {
                alert('네트워크 오류가 발생했습니다.');
            }
        }

        /**
         * [관리자 도서 삭제 확인 함수]
         * 삭제 시 실수를 방지하기 위해 재차 확인하며,
         * 서버 측 CSRF 검증을 통과하기 위해 발급받은 csrfToken을 URL 파라미터(&token=...)로 함께 전달합니다.
         */
        const csrfToken = '<?php echo htmlspecialchars($csrfToken, ENT_QUOTES); ?>';
        function deleteBookConfirm(bookId, bookName) {
            if (typeof Swal !== "undefined") {
                Swal.fire({
                    title: '도서 삭제',
                    text: `'${bookName}' 도서를 정말 삭제하시겠습니까?\n삭제된 데이터는 복구할 수 없습니다.`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc3545',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: '삭제하기',
                    cancelButtonText: '취소'
                }).then((result) => {
                    if (result.isConfirmed) {
                        submitPostAction('./deleteBook.php', { id: bookId, csrf_token: csrfToken });
                    }
                });
            } else {
                if (confirm(`'${bookName}' 도서를 정말 삭제하시겠습니까?`)) {
                    submitPostAction('./deleteBook.php', { id: bookId, csrf_token: csrfToken });
                }
            }
        }

        function submitPostAction(actionUrl, fields) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = actionUrl;
            Object.entries(fields).forEach(([k, v]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = k;
                input.value = v;
                form.appendChild(input);
            });
            document.body.appendChild(form);
            form.submit();
        }

        // =====================================================================
        // [도서 별점 리뷰 + AI 3줄 요약 AJAX 인터랙션]
        // =====================================================================
        const currentBookId = '<?php echo htmlspecialchars($id, ENT_QUOTES); ?>';
        const currentSessionUser = '<?php echo htmlspecialchars($currentReviewUid, ENT_QUOTES); ?>';
        const ratingCaptions = {
            1: '1점 (아쉬워요)',
            2: '2점 (조금 부족해요)',
            3: '3점 (보통이에요)',
            4: '4점 (좋아요!)',
            5: '5점 (최고예요!)'
        };

        function escapeReviewHtml(str) {
            return String(str || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function selectReviewRating(val) {
            const input = document.getElementById('review-rating-input');
            if (input) input.value = val;
            document.querySelectorAll('#star-picker-group .star-picker-btn').forEach((btn) => {
                const s = parseInt(btn.getAttribute('data-star'), 10);
                btn.classList.toggle('active', s <= val);
            });
            const label = document.getElementById('picked-rating-text');
            if (label) label.textContent = ratingCaptions[val] || `${val}점`;
        }

        function updateReviewCharCount() {
            const ta = document.getElementById('review-content-input');
            const counter = document.getElementById('review-char-count');
            if (ta && counter) counter.textContent = ta.value.length;
        }

        function renderReviewSectionState(stats, summary) {
            if (!stats) return;
            const total = parseInt(stats.total_count || 0, 10);
            const avg = parseFloat(stats.avg_rating || 0).toFixed(1);

            const totalBadge = document.getElementById('review-total-badge');
            if (totalBadge) totalBadge.textContent = `${total}건`;

            const topBadge = document.getElementById('top-rating-badge');
            if (topBadge) {
                topBadge.textContent = total > 0
                    ? `★ ${avg} (${total}개 리뷰) · AI 요약 보기 »`
                    : '☆ 아직 리뷰 없음 · 첫 리뷰 남기기 »';
            }

            const avgEl = document.getElementById('review-avg-score');
            if (avgEl) avgEl.textContent = avg;

            const starsEl = document.getElementById('review-avg-stars');
            if (starsEl) {
                const rounded = Math.round(parseFloat(avg));
                let starsHtml = '';
                for (let s = 1; s <= 5; s++) {
                    starsHtml += s <= rounded ? '★' : '<span class="text-secondary opacity-25">★</span>';
                }
                starsEl.innerHTML = starsHtml;
            }

            const cntLabel = document.getElementById('review-count-label');
            if (cntLabel) cntLabel.innerHTML = `총 <strong>${total}</strong>명의 독자가 평가했습니다.`;

            for (let star = 5; star >= 1; star--) {
                const cnt = parseInt((stats.distribution && stats.distribution[star]) || 0, 10);
                const pct = total > 0 ? Math.round((cnt / total) * 100) : 0;
                const barEl = document.getElementById(`dist-bar-${star}`);
                const pctEl = document.getElementById(`dist-pct-${star}`);
                if (barEl) barEl.style.width = `${pct}%`;
                if (pctEl) pctEl.textContent = `${cnt}명`;
            }

            if (summary) {
                const engEl = document.getElementById('ai-summary-engine');
                const posEl = document.getElementById('ai-positive-rate');
                const linesEl = document.getElementById('ai-summary-lines');
                const tagsEl = document.getElementById('ai-summary-keywords');
                if (engEl && summary.engine_label) engEl.textContent = summary.engine_label;
                if (posEl) posEl.textContent = `😊 긍정 리뷰 ${parseInt(summary.positive_rate || 0, 10)}%`;
                if (linesEl && Array.isArray(summary.summary_lines)) {
                    linesEl.innerHTML = summary.summary_lines
                        .map((ln) => `<li class="mb-1">${escapeReviewHtml(ln)}</li>`)
                        .join('');
                }
                if (tagsEl && Array.isArray(summary.keywords)) {
                    tagsEl.innerHTML = summary.keywords
                        .map((tg) => `<span class="badge rounded-pill bg-white text-primary border border-primary-subtle px-2 py-1">${escapeReviewHtml(tg)}</span>`)
                        .join('');
                }
            }

            const listEl = document.getElementById('review-list-container');
            if (listEl) {
                const rows = Array.isArray(stats.reviews) ? stats.reviews : [];
                if (rows.length === 0) {
                    listEl.innerHTML = '<div class="text-center py-4 text-muted small">아직 등록된 독자 리뷰가 없습니다. 첫 번째 리뷰의 주인공이 되어보세요!</div>';
                } else {
                    const htmlRows = rows.map((rv) => {
                        const rVal = Math.max(1, Math.min(5, parseInt(rv.rating || 5, 10)));
                        const stars = '★'.repeat(rVal) + '☆'.repeat(5 - rVal);
                        const canDel = currentSessionUser !== '' && (currentSessionUser === 'admin' || currentSessionUser === rv.member_id);
                        const delBtn = canDel
                            ? `<button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" style="font-size: 0.78rem;" onclick="deleteReview(${parseInt(rv.r_id, 10)})">삭제</button>`
                            : '';
                        const safeText = escapeReviewHtml(rv.content).replace(/\n/g, '<br>');
                        const safeDate = escapeReviewHtml(String(rv.regist_day || '').slice(0, 10));
                        return `
                            <div class="list-group-item px-0 py-3">
                                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-1">
                                    <div>
                                        <span class="fw-bold text-dark me-2">${escapeReviewHtml(rv.masked_name)}</span>
                                        <span class="text-warning small me-2">${stars}</span>
                                        <span class="text-muted small">${safeDate}</span>
                                    </div>
                                    <div class="d-flex align-items-center gap-2">
                                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.78rem;" onclick="markReviewHelpful(${parseInt(rv.r_id, 10)}, this)">
                                            👍 도움돼요 (<span>${parseInt(rv.helpful_count || 0, 10)}</span>)
                                        </button>
                                        ${delBtn}
                                    </div>
                                </div>
                                <p class="mb-0 text-secondary small" style="line-height: 1.55;">${safeText}</p>
                            </div>`;
                    }).join('');
                    listEl.innerHTML = `<div class="list-group list-group-flush">${htmlRows}</div>`;
                }
            }
        }

        async function postJson(url, payload) {
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            return res.json();
        }

        async function submitReview(e) {
            e.preventDefault();
            const rating = parseInt(document.getElementById('review-rating-input').value, 10) || 5;
            const contentInput = document.getElementById('review-content-input');
            const content = contentInput.value.trim();
            if (content.length < 5) return alert('리뷰 내용은 최소 5자 이상 입력해 주세요.');
            const btn = document.getElementById('btn-submit-review');
            btn.disabled = true;
            try {
                const data = await postJson('./processReview.php', { action: 'create', b_id: currentBookId, rating, content, csrf_token: csrfToken });
                if (!data.success) return alert(data.message || '리뷰 등록에 실패했습니다.');
                contentInput.value = '';
                selectReviewRating(5);
                updateReviewCharCount();
                renderReviewSectionState(data.stats, data.summary);
                if (typeof Swal !== 'undefined') Swal.fire({ icon: 'success', title: '등록 완료', text: data.message, timer: 1400, showConfirmButton: false });
            } catch (err) {
                alert('리뷰 등록 중 통신 오류가 발생했습니다.');
            } finally {
                btn.disabled = false;
            }
        }

        async function deleteReview(reviewId) {
            if (!confirm('작성하신 리뷰를 삭제하시겠습니까?')) return;
            try {
                const data = await postJson('./processReview.php', { action: 'delete', r_id: reviewId, csrf_token: csrfToken });
                if (!data.success) return alert(data.message || '리뷰 삭제에 실패했습니다.');
                renderReviewSectionState(data.stats, data.summary);
            } catch (err) {
                alert('리뷰 삭제 중 통신 오류가 발생했습니다.');
            }
        }

        async function markReviewHelpful(reviewId, btnEl) {
            try {
                const data = await postJson('./processReview.php', { action: 'helpful', r_id: reviewId, csrf_token: csrfToken });
                if (data.success && btnEl) {
                    const span = btnEl.querySelector('span');
                    if (span) span.textContent = data.helpful_count;
                    btnEl.classList.replace('btn-outline-secondary', 'btn-primary');
                } else if (data.duplicate) {
                    alert(data.message);
                }
            } catch (err) {
                alert('요청 처리 중 오류가 발생했습니다.');
            }
        }

        async function refreshAiSummary() {
            const btn = document.getElementById('btn-ai-refresh');
            const mode = localStorage.getItem('bookmarket_chatbot_mode') || 'auto';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> AI 분석 중...';
            }
            try {
                const data = await postJson('./aiReviewSummary.php', { b_id: currentBookId, mode });
                if (data.success) renderReviewSectionState(data.stats, data.summary);
            } catch (err) {
                alert('AI 요약 새로고침 중 오류가 발생했습니다.');
            } finally {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-stars me-1"></i> AI 요약 새로고침';
                }
            }
        }
    </script>

    <?php
        require "./footer.php";
    ?>
