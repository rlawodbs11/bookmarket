<?php
/**
 * ============================================================================
 * [파일 개요] welcome.php - BookMarket 에디토리얼 스플릿 메인 홈 (AI 검색 허브 + 큐레이션)
 * ============================================================================
 */
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>BookMarket — 당신의 다음 문장을 찾는 서점</title>
    <link href="./css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex flex-column h-100 bm-home-ai-hub">
    <?php
        require "./menu.php";
        require_once "./visitorLog.php";

        $heroSettings = getAllSiteSettings($conn ?? null);
        $greeting = $heroSettings['hero_greeting'];
        $tagline = $heroSettings['hero_tagline'];

        // 우측 에디터 픽 & 하단 미술관 카탈로그용 도서 조회
        $featuredBooks = [];
        if (isset($conn) && $conn) {
            $resFeat = @mysqli_query($conn, "SELECT b_id, b_name, b_author, b_unitPrice, b_category, b_fileName, b_description FROM book WHERE b_unitsInStock > 0 ORDER BY b_id ASC LIMIT 4");
            if ($resFeat) {
                while ($fb = mysqli_fetch_assoc($resFeat)) {
                    $featuredBooks[] = $fb;
                }
            }
        }
        $editorPick = $featuredBooks[0] ?? null;
        $recentBooks = (isset($conn) && $conn && function_exists('getRecentBooks')) ? getRecentBooks($conn, 5) : [];
    ?>

    <main class="flex-grow-1" style="padding-top: 84px;">
        <div class="container py-4 py-lg-5">
            <!-- 55:45 비대칭 에디토리얼 스플릿 히어로 -->
            <section class="bm-ed-split pb-5 bm-hairline-bottom">
                <div>
                    <p class="bm-eyebrow mb-2">EDITORIAL AI BOOKSTORE</p>
                    <h1 class="bm-ed-headline mb-3"><?php echo htmlspecialchars($greeting, ENT_QUOTES, 'UTF-8'); ?></h1>
                    <p class="bm-ed-sub mb-4"><?php echo htmlspecialchars($tagline, ENT_QUOTES, 'UTF-8'); ?></p>

                    <!-- 중앙 통합 AI 검색·주문 바 -->
                    <div id="hero-ai-bar-wrap" class="bm-ai-bar-wrap">
                        <form id="hero-ai-form" class="bm-ai-bar" onsubmit="return handleHeroAiSubmit(event);">
                            <span class="bm-ai-bar-icon" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" fill="currentColor" viewBox="0 0 16 16">
                                    <path d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398h-.001q.044.06.098.115l3.85 3.85a1 1 0 0 0 1.415-1.414l-3.85-3.85a1 1 0 0 0-.115-.1zM12 6.5a5.5 5.5 0 1 1-11 0 5.5 5.5 0 0 1 11 0"/>
                                </svg>
                            </span>
                            <input type="text"
                                   id="hero-ai-input"
                                   class="bm-ai-input"
                                   placeholder="책 제목, 저자, 예산별 조합, 학습 로드맵, 주문 조회 등을 입력해 보세요"
                                   autocomplete="off"
                                   autofocus>
                            <button type="submit" id="hero-ai-submit" class="bm-ai-submit">검색</button>
                        </form>
                    </div>

                    <div id="hero-ai-status" class="bm-ai-status" aria-live="polite">
                        입력하신 내용을 바탕으로 도서와 정보를 찾고 있습니다...
                    </div>

                    <!-- 추천 질의 태그 -->
                    <div class="bm-ai-chips mt-2 mb-3">
                        <button type="button" class="bm-ai-chip" onclick="heroQuickAsk('어떤 책들이 인기 있나요?')">인기 도서</button>
                        <button type="button" class="bm-ai-chip" onclick="heroQuickAsk('파이썬 입문 책 추천해줘')">파이썬 입문</button>
                        <button type="button" class="bm-ai-chip" onclick="heroQuickAsk('6만원 이내로 IT 책 조합 짜줘')">6만원 IT 조합</button>
                        <button type="button" class="bm-ai-chip" onclick="heroQuickAsk('웹 개발 공부 로드맵 짜줘')">웹 개발 로드맵</button>
                        <button type="button" class="bm-ai-chip" onclick="heroQuickAsk('오늘 서울 날씨에 어울리는 책 추천해줘')">날씨 추천</button>
                        <button type="button" class="bm-ai-chip" onclick="heroQuickAsk('내 장바구니 브리핑해줘')">내 장바구니</button>
                        <button type="button" class="bm-ai-chip" onclick="heroQuickAsk('결제 준비해줘')">바로 결제</button>
                        <button type="button" class="bm-ai-chip" onclick="heroQuickAsk('내 주문 배송 상태 조회해줘')">주문·배송 조회</button>
                        <button type="button" class="bm-ai-chip" onclick="heroQuickAsk('5만원 이내 책 조합')">5만원 도서 조합</button>
                    </div>

                    <!-- 인라인 검색/스트리밍 결과 영역 -->
                    <div id="hero-ai-stage" class="bm-ai-stage d-none mt-3">
                        <div class="bm-ai-stage-hdr">
                            <span class="fw-semibold text-dark bm-serif">북마켓 큐레이션 안내</span>
                            <div class="d-flex align-items-center gap-2">
                                <a href="./cart.php" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.78rem;">장바구니</a>
                                <button type="button" class="btn btn-primary btn-sm py-0 px-2" style="font-size: 0.78rem;" onclick="heroQuickAsk('결제 준비해줘')">바로 결제</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.78rem;" onclick="resetHeroAiStage()">지우기</button>
                            </div>
                        </div>
                        <div id="hero-ai-messages" class="bm-ai-stage-body"></div>
                    </div>

                    <div class="bm-home-links mt-4 pt-3 bm-hairline-top d-flex flex-wrap align-items-center gap-3">
                        <a href="./books.php">전체 도서 목록</a>
                        <span class="text-muted">·</span>
                        <a href="./cart.php">장바구니</a>
                        <span class="text-muted">·</span>
                        <a href="./myOrders.php">내 주문 조회</a>
                        <span class="text-muted">·</span>
                        <a href="./trackDelivery.php">배송 조회</a>
                        <span class="ms-lg-auto small text-muted tabular-nums">
                            <span id="current-time"><?php date_default_timezone_set("Asia/Seoul"); echo date("Y/m/d H:i:s A"); ?></span>
                        </span>
                    </div>
                </div>

                <!-- 우측 에디터 픽 쇼케이스 -->
                <aside class="bm-ed-showcase">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="bm-ed-showcase-badge">이번 주 에디터 픽</span>
                        <a href="./books.php" class="small text-muted text-decoration-none">CATALOG &rarr;</a>
                    </div>
                    <?php if ($editorPick): ?>
                        <div class="text-center py-3">
                            <?php if (!empty($editorPick['b_fileName']) && file_exists('./uploads/' . $editorPick['b_fileName'])): ?>
                                <img src="./uploads/<?php echo htmlspecialchars($editorPick['b_fileName']); ?>"
                                     alt="<?php echo htmlspecialchars($editorPick['b_name']); ?>"
                                     class="img-fluid mb-3"
                                     style="max-height: 230px; box-shadow: 0 14px 30px rgba(20,20,19,0.18);">
                            <?php endif; ?>
                            <div class="small text-muted mb-1"><?php echo htmlspecialchars($editorPick['b_category']); ?> · <?php echo htmlspecialchars($editorPick['b_author']); ?></div>
                            <h3 class="bm-serif fs-5 fw-bold mb-2">
                                <a href="./book.php?id=<?php echo urlencode($editorPick['b_id']); ?>" class="text-dark text-decoration-none">
                                    <?php echo htmlspecialchars($editorPick['b_name']); ?>
                                </a>
                            </h3>
                            <p class="small text-muted mb-3 px-lg-3"><?php echo htmlspecialchars(mb_substr((string)$editorPick['b_description'], 0, 72, 'UTF-8')); ?>...</p>
                            <div class="d-flex justify-content-center align-items-center gap-3">
                                <strong class="fs-5 tabular-nums"><?php echo number_format((int)$editorPick['b_unitPrice']); ?>원</strong>
                                <a href="./book.php?id=<?php echo urlencode($editorPick['b_id']); ?>" class="btn btn-dark btn-sm px-3">도서 살펴보기</a>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="py-5 text-center text-muted small">등록된 도서를 불러오는 중입니다.</div>
                    <?php endif; ?>
                </aside>
            </section>

            <!-- 하단 1px 헤어라인 미술관 카탈로그 스트립 -->
            <?php if (!empty($featuredBooks)): ?>
            <section class="pt-5">
                <div class="d-flex justify-content-between align-items-end mb-3">
                    <div>
                        <p class="bm-eyebrow mb-1">CURATED SELECTION</p>
                        <h2 class="bm-serif h4 fw-bold mb-0">지금 주목할 만한 서가</h2>
                    </div>
                    <a href="./books.php" class="small fw-semibold text-dark text-decoration-none">전체 도서 보기 &rarr;</a>
                </div>
                <div class="bm-ed-catalog-grid">
                    <?php foreach ($featuredBooks as $idx => $fb): ?>
                        <article class="bm-ed-catalog-cell">
                            <div class="d-flex justify-content-between small text-muted mb-2">
                                <span class="font-monospace">0<?php echo $idx + 1; ?></span>
                                <span><?php echo htmlspecialchars($fb['b_category']); ?></span>
                            </div>
                            <a href="./book.php?id=<?php echo urlencode($fb['b_id']); ?>" class="bm-ed-cover-frame text-decoration-none">
                                <?php if (!empty($fb['b_fileName']) && file_exists('./uploads/' . $fb['b_fileName'])): ?>
                                    <img src="./uploads/<?php echo htmlspecialchars($fb['b_fileName']); ?>" alt="<?php echo htmlspecialchars($fb['b_name']); ?>">
                                <?php else: ?>
                                    <span class="text-muted small">NO COVER</span>
                                <?php endif; ?>
                            </a>
                            <h3 class="bm-serif fs-6 fw-bold mb-1">
                                <a href="./book.php?id=<?php echo urlencode($fb['b_id']); ?>" class="text-dark text-decoration-none">
                                    <?php echo htmlspecialchars($fb['b_name']); ?>
                                </a>
                            </h3>
                            <div class="small text-muted mb-3"><?php echo htmlspecialchars($fb['b_author']); ?></div>
                            <div class="mt-auto d-flex justify-content-between align-items-center pt-2 bm-hairline-top">
                                <strong class="tabular-nums"><?php echo number_format((int)$fb['b_unitPrice']); ?>원</strong>
                                <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size: 0.78rem;" onclick="heroQuickAsk('__ADD_CART__:<?php echo htmlspecialchars($fb['b_id'], ENT_QUOTES); ?>')">담기</button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <!-- 최근 본 도서 스트립 -->
            <?php if (!empty($recentBooks)): ?>
            <section class="pt-5 mt-4 bm-hairline-top">
                <div class="d-flex justify-content-between align-items-end mb-3">
                    <div>
                        <p class="bm-eyebrow mb-1">RECENTLY VIEWED</p>
                        <h2 class="bm-serif h5 fw-bold mb-0">방금 살펴본 도서</h2>
                    </div>
                    <a href="./books.php" class="small fw-semibold text-dark text-decoration-none">더 많은 도서 찾기 &rarr;</a>
                </div>
                <div class="row g-3">
                    <?php foreach ($recentBooks as $rb): ?>
                        <div class="col-6 col-md-4 col-lg">
                            <a href="./book.php?id=<?php echo urlencode($rb['b_id']); ?>" class="card h-100 p-3 text-decoration-none book-card bm-frosted-bar">
                                <div class="text-center mb-2" style="height: 110px;">
                                    <?php if (!empty($rb['b_fileName']) && file_exists('./uploads/' . $rb['b_fileName'])): ?>
                                        <img src="./uploads/<?php echo htmlspecialchars($rb['b_fileName']); ?>" alt="<?php echo htmlspecialchars($rb['b_name']); ?>" class="img-fluid rounded" style="max-height: 105px; object-fit: contain;">
                                    <?php else: ?>
                                        <div class="h-100 d-flex align-items-center justify-content-center text-muted small">NO COVER</div>
                                    <?php endif; ?>
                                </div>
                                <div class="small fw-bold text-dark text-truncate"><?php echo htmlspecialchars($rb['b_name']); ?></div>
                                <div class="small text-muted text-truncate"><?php echo htmlspecialchars($rb['b_author']); ?></div>
                                <div class="small text-danger fw-semibold tabular-nums mt-auto pt-1"><?php echo number_format((int)$rb['b_unitPrice']); ?>원</div>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>
        </div>
    </main>

    <script>
        let heroAiHistory = [];
        let isHeroAiLoading = false;

        function setHeroAiWorking(working) {
            const wrap = document.getElementById('hero-ai-bar-wrap');
            const status = document.getElementById('hero-ai-status');
            const btn = document.getElementById('hero-ai-submit');
            if (wrap) wrap.classList.toggle('is-working', working);
            if (status) status.classList.toggle('visible', working);
            if (btn) {
                btn.disabled = working;
                btn.textContent = working ? '검색 중...' : '검색';
            }
        }

        async function sendHeroAiRequest(msg, displayMsg, extraPayload = null) {
            if (isHeroAiLoading || typeof window.bmRunChatExchange !== 'function') return;
            await window.bmRunChatExchange({
                msg,
                displayMsg,
                extraPayload,
                history: heroAiHistory,
                mode: 'ollama',
                messagesEl: document.getElementById('hero-ai-messages'),
                stageEl: document.getElementById('hero-ai-stage'),
                inputEl: document.getElementById('hero-ai-input'),
                onWorkingChange: (working) => {
                    isHeroAiLoading = working;
                    setHeroAiWorking(working);
                }
            });
        }

        function handleHeroAiSubmit(e) {
            if (e) e.preventDefault();
            const input = document.getElementById('hero-ai-input');
            const msg = input ? input.value.trim() : '';
            if (!msg) return false;
            input.value = '';
            sendHeroAiRequest(msg, msg);
            return false;
        }

        function heroQuickAsk(text) {
            sendHeroAiRequest(text, text);
        }

        function resetHeroAiStage() {
            heroAiHistory = [];
            const stage = document.getElementById('hero-ai-stage');
            const body = document.getElementById('hero-ai-messages');
            if (body) body.innerHTML = '';
            if (stage) stage.classList.add('d-none');
            const input = document.getElementById('hero-ai-input');
            if (input) input.focus();
        }

        window.bmInlineChatSubmit = sendHeroAiRequest;

        function updateClock() {
            const now = new Date();
            const year = now.getFullYear();
            const month = String(now.getMonth() + 1).padStart(2, '0');
            const day = String(now.getDate()).padStart(2, '0');
            let hours = now.getHours();
            const minutes = String(now.getMinutes()).padStart(2, '0');
            const seconds = String(now.getSeconds()).padStart(2, '0');
            const ampm = hours >= 12 ? 'PM' : 'AM';
            hours = hours % 12 || 12;
            const clockEl = document.getElementById('current-time');
            if (clockEl) {
                clockEl.textContent = `${year}/${month}/${day} ${String(hours).padStart(2, '0')}:${minutes}:${seconds} ${ampm}`;
            }
        }
        setInterval(updateClock, 1000);
    </script>

    <?php require "./footer.php"; ?>
