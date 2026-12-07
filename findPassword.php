<?php
/**
 * ============================================================================
 * [파일 개요] findPassword.php - 에디토리얼 50:50 스플릿 비밀번호 찾기/재설정 페이지
 * ============================================================================
 * 1. 역할:
 *    - 단방향 Bcrypt 해시 환경에서 기존 비밀번호를 복호화해 알려주는 대신,
 *      2단계 본인 확인(1단계: 아이디+성명+이메일/전화번호 검증 -> 2단계: 새 비밀번호 재설정)을
 *      안전하게 수행할 수 있는 UI를 제공합니다.
 * ============================================================================
 */
require_once "./dbconn.php";

if (isset($_SESSION["sessionId"])) {
    header("Location: ./welcome.php");
    exit;
}

$step = isset($_GET["step"]) ? trim($_GET["step"]) : "";
$error = isset($_GET["error"]) ? trim($_GET["error"]) : "";
$locked = isset($_GET["locked"]) ? trim($_GET["locked"]) : "";

$verified = $_SESSION["pw_reset_verified"] ?? null;
$isResetStep = (
    $step === "reset"
    && is_array($verified)
    && !empty($verified["id"])
    && !empty($verified["token"])
    && (int)($verified["expires_at"] ?? 0) > time()
);

if ($step === "reset" && !$isResetStep) {
    unset($_SESSION["pw_reset_verified"]);
    if ($error === "") {
        $error = "expired";
    }
}

$csrfToken = getCsrfToken();
$failCount = (int)($_SESSION["pw_reset_fail_count"] ?? 0);

// 아이디 일부 마스킹 표시 (예: hong12 -> ho****)
$verifiedId = $isResetStep ? (string)$verified["id"] : "";
$maskedId = $verifiedId;
if (mb_strlen($verifiedId, "UTF-8") > 2) {
    $maskedId = mb_substr($verifiedId, 0, 2, "UTF-8") . str_repeat("*", mb_strlen($verifiedId, "UTF-8") - 2);
}

$editorialQuotes = [
    ['좋은 책 한 권이 하루의 결을 바꿉니다.', 'BOOKMARKET ACCOUNT RECOVERY · 01'],
    ['페이지마다 다른 세계가 조용히 열립니다.', 'BOOKMARKET ACCOUNT RECOVERY · 02'],
    ['오늘 고른 문장이 내일의 생각이 됩니다.', 'BOOKMARKET ACCOUNT RECOVERY · 03'],
];
$pickedQuote = $editorialQuotes[array_rand($editorialQuotes)];
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>비밀번호 찾기 — BookMarket</title>
    <link href="./css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex flex-column h-100">
    <?php require "./menu.php"; ?>

    <main class="flex-grow-1" style="padding-top: 58px;">
        <div class="bm-login-split">
            <!-- 좌측 비주얼 패널 -->
            <section class="bm-login-visual">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="bm-serif fw-bold" style="letter-spacing: 0.1em; color: #F6F3EC;">BOOKMARKET</span>
                    <span class="small font-monospace" style="color: rgba(246,243,236,0.6);">ACCOUNT SECURITY</span>
                </div>

                <div class="my-auto py-4 text-center" aria-hidden="true">
                    <svg width="220" height="150" viewBox="0 0 220 150" fill="none" xmlns="http://www.w3.org/2000/svg" style="opacity: 0.85;">
                        <rect x="65" y="62" width="90" height="64" stroke="#DDD7CC" stroke-width="1.4"/>
                        <path d="M84 62 V46 C84 31.6406 95.6406 20 110 20 C124.359 20 136 31.6406 136 46 V62" stroke="#D94E28" stroke-width="1.6"/>
                        <circle cx="110" cy="90" r="7" stroke="#DDD7CC" stroke-width="1.4"/>
                        <line x1="110" y1="97" x2="110" y2="110" stroke="#DDD7CC" stroke-width="1.4"/>
                    </svg>
                </div>

                <div class="bm-login-quote-card">
                    <div class="small font-monospace mb-2" style="color: #D94E28; letter-spacing: 0.12em;">
                        <?php echo htmlspecialchars($pickedQuote[1], ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                    <p class="bm-login-quote-text">
                        “<?php echo htmlspecialchars($pickedQuote[0], ENT_QUOTES, 'UTF-8'); ?>”
                    </p>
                </div>
            </section>

            <!-- 우측 비밀번호 찾기/재설정 폼 패널 -->
            <section class="bm-login-form-pane">
                <div class="bm-login-form-inner">
                    <p class="bm-eyebrow mb-2">
                        <?php echo $isResetStep ? "STEP 02 · NEW PASSWORD" : "STEP 01 · IDENTITY CHECK"; ?>
                    </p>
                    <h1 class="bm-serif display-6 fw-bold mb-2 pb-3 bm-hairline-bottom">
                        <?php echo $isResetStep ? "새 비밀번호 설정" : "비밀번호 찾기"; ?>
                    </h1>
                    <p class="small text-muted mb-4">
                        <?php if ($isResetStep): ?>
                            본인 확인이 완료되었습니다(<strong><?php echo htmlspecialchars($maskedId, ENT_QUOTES, 'UTF-8'); ?></strong>). 새 비밀번호를 입력해 주세요.
                        <?php else: ?>
                            가입 시 등록한 아이디, 성명, 이메일 또는 전화번호로 본인 확인 후 새 비밀번호를 바로 설정할 수 있습니다.
                        <?php endif; ?>
                    </p>

                    <?php if ($locked === "1"): ?>
                        <div class="alert alert-warning border rounded-0 small" role="alert">
                            <strong>⚠️ 보안 잠금 활성화</strong><br>
                            본인 확인 5회 연속 실패로 인해 보안상 <strong>5분간 이용이 제한</strong>되었습니다. 잠시 후 다시 시도해주세요.
                        </div>
                    <?php elseif ($error === "mismatch"): ?>
                        <div class="alert alert-danger border rounded-0 small" role="alert">
                            <div>입력하신 정보와 일치하는 회원 계정을 찾을 수 없습니다.</div>
                            <?php if ($failCount > 0): ?>
                                <div class="mt-1">(연속 실패: <strong><?php echo $failCount; ?></strong>/5회 - 5회 실패 시 5분간 제한됩니다)</div>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($error === "admin"): ?>
                        <div class="alert alert-warning border rounded-0 small" role="alert">
                            관리자(<code>admin</code>) 계정은 보안을 위해 웹 비밀번호 찾기를 지원하지 않습니다. 서버 <code>.env</code> 설정을 확인해주세요.
                        </div>
                    <?php elseif ($error === "expired"): ?>
                        <div class="alert alert-warning border rounded-0 small" role="alert">
                            본인 확인 유효 시간(10분)이 만료되었거나 유효하지 않은 요청입니다. 다시 본인 확인을 진행해주세요.
                        </div>
                    <?php elseif ($error === "csrf"): ?>
                        <div class="alert alert-danger border rounded-0 small" role="alert">
                            유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.
                        </div>
                    <?php elseif ($error === "pw_mismatch"): ?>
                        <div class="alert alert-danger border rounded-0 small" role="alert">
                            새 비밀번호와 비밀번호 확인 값이 일치하지 않습니다.
                        </div>
                    <?php elseif ($error === "pw_rule"): ?>
                        <div class="alert alert-danger border rounded-0 small" role="alert">
                            새 비밀번호는 <strong>영문자와 숫자를 조합하여 최소 8자 이상</strong>이어야 합니다.
                        </div>
                    <?php elseif ($error === "empty"): ?>
                        <div class="alert alert-danger border rounded-0 small" role="alert">
                            모든 필수 항목을 입력해주세요.
                        </div>
                    <?php endif; ?>

                    <?php if (!$isResetStep): ?>
                        <!-- 1단계: 본인 확인 폼 -->
                        <form name="verifyForm" action="./processFindPassword.php" method="post">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="action" value="verify">

                            <div class="mb-3">
                                <label for="id" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">아이디</label>
                                <input type="text" id="id" name="id" class="form-control py-2" placeholder="가입한 아이디를 입력하세요" required autofocus>
                            </div>

                            <div class="mb-3">
                                <label for="name" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">성명</label>
                                <input type="text" id="name" name="name" class="form-control py-2" placeholder="가입 시 등록한 성명" required>
                            </div>

                            <div class="mb-4">
                                <label for="contact" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">이메일 또는 전화번호</label>
                                <input type="text" id="contact" name="contact" class="form-control py-2" placeholder="예: user@example.com 또는 010-1234-5678" required>
                            </div>

                            <button type="submit" class="btn btn-dark w-100 py-2 mb-3 fw-semibold">본인 확인 후 다음 단계</button>
                        </form>
                    <?php else: ?>
                        <!-- 2단계: 새 비밀번호 재설정 폼 -->
                        <form name="resetForm" action="./processFindPassword.php" method="post" onsubmit="return validateResetPassword()">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="action" value="reset">
                            <input type="hidden" name="reset_token" value="<?php echo htmlspecialchars((string)$verified["token"], ENT_QUOTES, 'UTF-8'); ?>">

                            <div class="mb-3">
                                <label for="new_password" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">새 비밀번호</label>
                                <input type="password" id="new_password" name="new_password" class="form-control py-2" placeholder="영문자+숫자 조합 8자 이상" required autofocus>
                                <div class="form-text">영문자와 숫자를 조합하여 최소 8자 이상 입력하세요.</div>
                            </div>

                            <div class="mb-4">
                                <label for="new_password_confirm" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">새 비밀번호 확인</label>
                                <input type="password" id="new_password_confirm" name="new_password_confirm" class="form-control py-2" placeholder="새 비밀번호를 한 번 더 입력하세요" required>
                            </div>

                            <button type="submit" class="btn btn-dark w-100 py-2 mb-3 fw-semibold">비밀번호 변경 완료</button>
                        </form>
                        <script>
                        function validateResetPassword() {
                            const pw = document.getElementById('new_password').value.trim();
                            const pw2 = document.getElementById('new_password_confirm').value.trim();
                            if (!/^(?=.*[A-Za-z])(?=.*\d).{8,}$/.test(pw)) {
                                alert('비밀번호는 영문자와 숫자를 조합하여 최소 8자 이상이어야 합니다.');
                                return false;
                            }
                            if (pw !== pw2) {
                                alert('새 비밀번호와 비밀번호 확인이 일치하지 않습니다.');
                                return false;
                            }
                            return true;
                        }
                        </script>
                    <?php endif; ?>

                    <div class="d-flex justify-content-between align-items-center pt-3 bm-hairline-top small">
                        <a href="./login.php" class="fw-bold text-decoration-none" style="color: #D94E28;">&larr; 로그인으로 돌아가기</a>
                        <a href="./addMember.php" class="text-muted text-decoration-none">회원가입</a>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <?php require "./footer.php"; ?>
</body>
</html>
