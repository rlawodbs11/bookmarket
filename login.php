<?php
/**
 * ============================================================================
 * [파일 개요] login.php - 에디토리얼 50:50 스플릿 로그인 페이지 (랜덤 1줄 글귀 5종)
 * ============================================================================
 */
require_once "./dbconn.php";

if (isset($_SESSION["sessionId"])) {
    header("Location: ./welcome.php");
    exit;
}

$error = isset($_GET["error"]) ? $_GET["error"] : "";
$locked = isset($_GET["locked"]) ? $_GET["locked"] : "";
$reset = isset($_GET["reset"]) ? $_GET["reset"] : "";
$reason = isset($_GET["reason"]) ? trim($_GET["reason"]) : "";
$safeRedirect = sanitizeInternalRedirect($_GET["redirect"] ?? "", "");
$failCount = $_SESSION['login_fail_count'] ?? 0;
$csrfToken = getCsrfToken();

$editorialQuotes = [
    ['좋은 책 한 권이 하루의 결을 바꿉니다.', 'BOOKMARKET CURATION · ISSUE 01'],
    ['페이지마다 다른 세계가 조용히 열립니다.', 'BOOKMARKET CURATION · ISSUE 02'],
    ['오늘 고른 문장이 내일의 생각이 됩니다.', 'BOOKMARKET CURATION · ISSUE 03'],
    ['천천히 읽는 시간 속에서 마음이 깊어집니다.', 'BOOKMARKET CURATION · ISSUE 04'],
    ['내 취향에 닿는 책 한 권, 여기서 시작됩니다.', 'BOOKMARKET CURATION · ISSUE 05'],
];
$pickedQuote = $editorialQuotes[array_rand($editorialQuotes)];
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>로그인 — BookMarket</title>
    <link href="./css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex flex-column h-100">
    <?php require "./menu.php"; ?>

    <main class="flex-grow-1" style="padding-top: 58px;">
        <div class="bm-login-split">
            <!-- 좌측 비주얼 패널 (접속 시마다 5가지 글귀 중 랜덤 표시) -->
            <section class="bm-login-visual">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="bm-serif fw-bold" style="letter-spacing: 0.1em; color: #F6F3EC;">BOOKMARKET</span>
                    <span class="small font-monospace" style="color: rgba(246,243,236,0.6);">EDITORIAL EDITION</span>
                </div>

                <!-- 미니멀 에디토리얼 서가 라인 일러스트 -->
                <div class="my-auto py-4 text-center" aria-hidden="true">
                    <svg width="240" height="160" viewBox="0 0 240 160" fill="none" xmlns="http://www.w3.org/2000/svg" style="opacity: 0.85;">
                        <rect x="28" y="28" width="42" height="104" stroke="#DDD7CC" stroke-width="1.2"/>
                        <rect x="76" y="18" width="36" height="114" stroke="#D94E28" stroke-width="1.4"/>
                        <rect x="118" y="38" width="44" height="94" stroke="#DDD7CC" stroke-width="1.2"/>
                        <path d="M168 34 L208 26 L220 128 L180 134 Z" stroke="#DDD7CC" stroke-width="1.2"/>
                        <line x1="14" y1="134" x2="228" y2="134" stroke="#DDD7CC" stroke-width="1.2"/>
                    </svg>
                </div>

                <div class="bm-login-quote-card">
                    <div class="small font-monospace mb-2" style="color: #D94E28; letter-spacing: 0.12em;">
                        <?php echo htmlspecialchars($pickedQuote[1], ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                    <p id="bm-login-random-quote" class="bm-login-quote-text">
                        “<?php echo htmlspecialchars($pickedQuote[0], ENT_QUOTES, 'UTF-8'); ?>”
                    </p>
                </div>
            </section>

            <!-- 우측 로그인 폼 패널 -->
            <section class="bm-login-form-pane">
                <div class="bm-login-form-inner">
                    <p class="bm-eyebrow mb-2">MEMBER SIGN IN</p>
                    <h1 class="bm-serif display-6 fw-bold mb-4 pb-3 bm-hairline-bottom">로그인</h1>

                    <?php if ($reset === "1"): ?>
                        <div class="alert alert-success border rounded-0 small" role="alert">
                            <strong>✅ 비밀번호가 성공적으로 변경되었습니다.</strong><br>
                            새로 설정하신 비밀번호로 로그인해 주세요.
                        </div>
                    <?php elseif ($locked === "1"): ?>
                        <div class="alert alert-warning border rounded-0 small" role="alert">
                            <strong>⚠️ 보안 잠금 활성화</strong><br>
                            비밀번호 5회 연속 오류로 인해 보안상 <strong>5분간 로그인이 일시 제한</strong>되었습니다. 잠시 후 다시 시도해주세요.
                        </div>
                    <?php elseif ($error === "csrf"): ?>
                        <div class="alert alert-danger border rounded-0 small" role="alert">
                            유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.
                        </div>
                    <?php elseif ($error === "1"): ?>
                        <div class="alert alert-danger border rounded-0 small" role="alert">
                            <div>아이디 또는 비밀번호가 일치하지 않습니다.</div>
                            <?php if ($failCount > 0): ?>
                                <div class="mt-1">(연속 실패: <strong><?php echo (int)$failCount; ?></strong>/5회 - 5회 실패 시 5분간 계정이 일시 잠금됩니다)</div>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($reason === "order"): ?>
                        <div class="alert alert-light border border-dark rounded-0 small" role="alert">
                            주문 및 결제는 로그인 후 이용하실 수 있습니다. 로그인하시면 바로 주문 단계로 이어집니다.
                        </div>
                    <?php elseif ($reason === "delivery"): ?>
                        <div class="alert alert-light border border-dark rounded-0 small" role="alert">
                            실시간 배송 조회는 로그인 후 본인 주문을 안전하게 확인하실 수 있습니다.
                        </div>
                    <?php endif; ?>

                    <form name="loginForm" action="./processLogin.php" method="post">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                        <?php if ($safeRedirect !== ""): ?>
                            <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($safeRedirect, ENT_QUOTES, 'UTF-8'); ?>">
                        <?php endif; ?>
                        <div class="mb-3">
                            <label for="id" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">아이디</label>
                            <input type="text" id="id" name="id" class="form-control py-2" placeholder="아이디를 입력하세요" required autofocus>
                        </div>

                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="password" class="form-label small fw-bold text-uppercase mb-0" style="letter-spacing: 0.06em;">비밀번호</label>
                                <a href="./findPassword.php" class="small text-decoration-none" style="color: #D94E28;">비밀번호 찾기 &rarr;</a>
                            </div>
                            <input type="password" id="password" name="password" class="form-control py-2" placeholder="비밀번호를 입력하세요" required>
                        </div>

                        <button type="submit" class="btn btn-dark w-100 py-2 mb-3 fw-semibold">로그인</button>

                        <div class="d-flex justify-content-between align-items-center pt-3 bm-hairline-top small">
                            <div>
                                <span class="text-muted">아직 계정이 없으신가요?</span>
                                <a href="./addMember.php" class="fw-bold ms-1 text-decoration-none" style="color: #D94E28;">회원가입 &rarr;</a>
                            </div>
                            <a href="./welcome.php" class="text-muted text-decoration-none">홈으로</a>
                        </div>
                    </form>

                    <div class="mt-4 p-3 small" style="background: #FAF8F4; border: 1px solid #DDD7CC;">
                        <strong>안내:</strong> 비밀번호를 잊으셨나요? <a href="./findPassword.php" class="fw-semibold text-decoration-none" style="color: #D94E28;">비밀번호 찾기</a>에서 본인 확인 후 즉시 재설정할 수 있습니다. <span class="text-muted">(관리자 계정은 <code>.env</code> 설정 참조)</span>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <?php require "./footer.php"; ?>
