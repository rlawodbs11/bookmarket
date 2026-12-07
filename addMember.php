<?php
/**
 * ============================================================================
 * [파일 개요] addMember.php - 에디토리얼 50:50 스플릿 신규 회원 가입 입력 폼(View) 및 클라이언트 유효성 검사
 * ============================================================================
 * 1. 파일의 역할:
 *    - 신규 사용자가 BookMarket의 회원이 되기 위해 개인정보(아이디, 비밀번호, 성명, 성별,
 *      생년월일, 이메일, 전화번호, 주소)를 입력하는 화면입니다.
 *
 * 2. 호출 흐름:
 *    - 상단 메뉴(`menu.php`)의 [회원가입] 버튼 또는 로그인 페이지(`login.php`)의 [회원가입] 링크 클릭 시 이동합니다.
 *    - [가입하기] 버튼 클릭 시 JavaScript `checkMemberForm()` 함수로 1차 검증을 거친 후,
 *      통과하면 `./processAddMember.php`로 POST 데이터를 전송합니다.
 *
 * 3. 사용된 주요 기술 및 교수님 시연 핵심 포인트:
 *    - [이중 유효성 검증(Double Validation)의 1단계]: 서버(`processAddMember.php`)로 요청을 보내기 전에
 *      클라이언트 브라우저 단에서 JavaScript(`onsubmit="return checkMemberForm()"`)와 HTML5 속성(`required`, `type="email"`, `type="date"`)을
 *      이용해 잘못된 입력을 즉시 안내함으로써 불필요한 서버 트래픽을 줄이고 사용자 경험(UX)을 높였습니다.
 * ============================================================================
 */
require_once "./dbconn.php";
if (isset($_SESSION["sessionId"])) {
    header("Location: ./welcome.php");
    exit;
}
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
    <title>회원가입 — BookMarket</title>
    <!-- Bootstrap 5.3 CSS 로드 -->
    <link href="./css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex flex-column h-100">
    <!-- 상단 공통 네비게이션 바 포함 -->
    <?php require "./menu.php"; ?>

    <!-- 메인 회원가입 50:50 에디토리얼 스플릿 영역 -->
    <main class="flex-grow-1" style="padding-top: 58px;">
        <div class="bm-login-split">
            <!-- 좌측 비주얼 패널 (접속 시마다 5가지 글귀 중 랜덤 표시) -->
            <section class="bm-login-visual">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="bm-serif fw-bold" style="letter-spacing: 0.1em; color: #F6F3EC;">BOOKMARKET</span>
                    <span class="small font-monospace" style="color: rgba(246,243,236,0.6);">MEMBERSHIP EDITION</span>
                </div>

                <!-- 미니멀 에디토리얼 오픈 북 & 서가 라인 일러스트 -->
                <div class="my-auto py-4 text-center" aria-hidden="true">
                    <svg width="240" height="160" viewBox="0 0 240 160" fill="none" xmlns="http://www.w3.org/2000/svg" style="opacity: 0.85;">
                        <path d="M28 36 L116 44 L116 130 L28 122 Z" stroke="#DDD7CC" stroke-width="1.2"/>
                        <path d="M212 36 L124 44 L124 130 L212 122 Z" stroke="#DDD7CC" stroke-width="1.2"/>
                        <line x1="120" y1="36" x2="120" y2="136" stroke="#D94E28" stroke-width="1.6"/>
                        <line x1="46" y1="62" x2="98" y2="66" stroke="#DDD7CC" stroke-width="1"/>
                        <line x1="46" y1="80" x2="98" y2="84" stroke="#DDD7CC" stroke-width="1"/>
                        <line x1="46" y1="98" x2="86" y2="101" stroke="#DDD7CC" stroke-width="1"/>
                        <line x1="142" y1="66" x2="194" y2="62" stroke="#DDD7CC" stroke-width="1"/>
                        <line x1="142" y1="84" x2="194" y2="80" stroke="#DDD7CC" stroke-width="1"/>
                        <rect x="142" y="96" width="38" height="14" stroke="#D94E28" stroke-width="1.2"/>
                    </svg>
                </div>

                <div class="bm-login-quote-card">
                    <div class="small font-monospace mb-2" style="color: #D94E28; letter-spacing: 0.12em;">
                        <?php echo htmlspecialchars($pickedQuote[1], ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                    <p id="bm-register-random-quote" class="bm-login-quote-text">
                        “<?php echo htmlspecialchars($pickedQuote[0], ENT_QUOTES, 'UTF-8'); ?>”
                    </p>
                </div>
            </section>

            <!-- 우측 회원가입 폼 패널 -->
            <section class="bm-login-form-pane">
                <div class="bm-login-form-inner" style="max-width: 560px;">
                    <p class="bm-eyebrow mb-2">NEW MEMBER</p>
                    <h1 class="bm-serif display-6 fw-bold mb-4 pb-3 bm-hairline-bottom">회원가입</h1>

                    <!-- 회원가입 폼: 제출(onsubmit) 시 checkMemberForm()이 true를 반환해야만 processAddMember.php로 전송됨 -->
                    <form name="newMember" action="./processAddMember.php" method="post" onsubmit="return checkMemberForm()">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="row g-3">
                            <!-- 1. 아이디 입력 (4~12자 제한) -->
                            <div class="col-12">
                                <label for="id" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">아이디</label>
                                <input type="text" id="id" name="id" class="form-control py-2" placeholder="아이디를 입력하세요 (4~12자 영문/숫자)" required autofocus>
                            </div>

                            <!-- 2. 비밀번호 입력 (영문+숫자 8자 이상) -->
                            <div class="col-md-6">
                                <label for="password" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">비밀번호</label>
                                <input type="password" id="password" name="password" class="form-control py-2" placeholder="영문+숫자 조합 8자 이상" required>
                            </div>

                            <!-- 3. 비밀번호 확인 입력 (오타 방지용 재입력) -->
                            <div class="col-md-6">
                                <label for="password_confirm" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">비밀번호 확인</label>
                                <input type="password" id="password_confirm" name="password_confirm" class="form-control py-2" placeholder="비밀번호 재입력" required>
                            </div>

                            <!-- 4. 성명 입력 -->
                            <div class="col-md-6">
                                <label for="name" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">성명</label>
                                <input type="text" id="name" name="name" class="form-control py-2" placeholder="이름을 입력하세요" required>
                            </div>

                            <!-- 5. 성별 선택 (라디오 버튼, 기본값: 남성 checked) -->
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-uppercase d-block" style="letter-spacing: 0.06em;">성별</label>
                                <div class="d-flex align-items-center gap-4 pt-2">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="gender" id="genderM" value="남" checked>
                                        <label class="form-check-label" for="genderM">남성</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="gender" id="genderF" value="여">
                                        <label class="form-check-label" for="genderF">여성</label>
                                    </div>
                                </div>
                            </div>

                            <!-- 6. 생년월일 선택 (HTML5 date 피커 활용) -->
                            <div class="col-md-6">
                                <label for="birth" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">생년월일</label>
                                <input type="date" id="birth" name="birth" class="form-control py-2" value="2000-01-01" required>
                            </div>

                            <!-- 7. 전화번호 입력 -->
                            <div class="col-md-6">
                                <label for="phone" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">전화번호</label>
                                <input type="tel" id="phone" name="phone" class="form-control py-2" placeholder="010-1234-5678" required>
                            </div>

                            <!-- 8. 이메일 입력 (HTML5 email 타입으로 @ 형식 자동 체크) -->
                            <div class="col-12">
                                <label for="mail" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">이메일</label>
                                <input type="email" id="mail" name="mail" class="form-control py-2" placeholder="example@domain.com" required>
                            </div>

                            <!-- 9. 상세 주소 입력 -->
                            <div class="col-12">
                                <label for="address" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">주소</label>
                                <input type="text" id="address" name="address" class="form-control py-2" placeholder="상세 주소를 입력하세요" required>
                            </div>
                        </div>

                        <!-- 하단 제출 및 취소 버튼 영역 -->
                        <div class="d-flex gap-2 mt-4 mb-3">
                            <button type="submit" class="btn btn-primary flex-grow-1 py-2 fw-semibold">가입하기</button>
                            <a href="./books.php" class="btn btn-outline-secondary px-4 py-2">취소</a>
                        </div>

                        <div class="d-flex justify-content-between align-items-center pt-3 bm-hairline-top small">
                            <div>
                                <span class="text-muted">이미 계정이 있으신가요?</span>
                                <a href="./login.php" class="fw-bold ms-1 text-decoration-none" style="color: #D94E28;">로그인 &rarr;</a>
                            </div>
                            <a href="./welcome.php" class="text-muted text-decoration-none">홈으로</a>
                        </div>
                    </form>
                </div>
            </section>
        </div>
    </main>

    <!-- 클라이언트 단 폼 유효성 검증 스크립트 -->
    <script>
        /**
         * [JavaScript 함수] checkMemberForm()
         * - 왜 필요한가? 사용자가 폼을 제출하기 전에 아이디 길이, 비밀번호 길이, 비밀번호 일치 여부를
         *   브라우저에서 즉시 검사하여 잘못된 입력 시 해당 입력칸으로 포커스(focus)를 이동시키고 폼 전송을 막습니다(return false).
         */
        function checkMemberForm() {
            const form = document.newMember;
            // 1. 아이디 길이 검사 (공백 제거 후 4자 이상 ~ 12자 이하)
            if (form.id.value.trim().length < 4 || form.id.value.trim().length > 12) {
                alert("아이디는 4~12자 이내로 입력하세요.");
                form.id.focus();
                return false;
            }
            // 2. 비밀번호 복잡도 검사 (영문자 및 숫자를 모두 포함하여 최소 8자 이상)
            const pwRegex = /^(?=.*[A-Za-z])(?=.*\d).{8,}$/;
            if (!pwRegex.test(form.password.value)) {
                alert("비밀번호는 영문자와 숫자를 조합하여 최소 8자 이상 입력하세요.");
                form.password.focus();
                return false;
            }
            // 3. 비밀번호와 비밀번호 확인란 일치 여부 검사
            if (form.password.value !== form.password_confirm.value) {
                alert("비밀번호와 비밀번호 확인이 일치하지 않습니다.");
                form.password_confirm.focus();
                return false;
            }
            // 4. 성명 공백 입력 방지 검사
            if (form.name.value.trim() === "") {
                alert("성명을 입력하세요.");
                form.name.focus();
                return false;
            }
            // 모든 검사를 통과하면 true를 반환하여 processAddMember.php로 POST 전송 실행
            return true;
        }
    </script>

    <!-- 하단 공통 푸터 포함 -->
    <?php require "./footer.php"; ?>
