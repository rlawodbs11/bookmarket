<?php
/**
 * ============================================================================
 * [파일 개요] updateMember.php - 회원 정보 조회 및 수정/탈퇴 화면(View) 페이지
 * ============================================================================
 * 1. 파일의 역할:
 *    - 현재 로그인한 회원의 기존 정보를 DB에서 불러와 입력 폼에 미리 채워 보여주고,
 *      사용자가 정보를 수정하거나 회원 탈퇴를 요청할 수 있는 페이지입니다.
 *
 * 2. 호출 흐름:
 *    - 상단 메뉴(`menu.php`)의 [회원정보 수정] 클릭 -> `updateMember.php` 진입
 *      -> [정보 수정 완료] 클릭 시 `checkUpdateForm()` 검증 후 `./processUpdateMember.php`로 POST 전송
 *      -> [회원 탈퇴] 클릭 시 `confirm()` 확인 후 `./deleteMember.php?token=...`으로 이동
 *
 * 3. 사용된 주요 기술 및 교수님 시연 핵심 포인트:
 *    - [세션 기반 본인 인증]: URL 파라미터로 아이디를 받지 않고 오직 서버 세션(`$_SESSION["sessionId"]`)으로만
 *      회원 정보를 조회하므로, 주소창을 조작해 타인의 정보를 열람하는 IDOR(부적절한 직접 객체 참조) 취약점을 원천 차단합니다.
 *    - [XSS 방어 출력(`htmlspecialchars`)]: DB에서 꺼낸 회원 이름, 이메일, 주소 등을 HTML `value="..."`에 출력할 때
 *      `htmlspecialchars()`로 특수문자를 치환하여 Stored XSS 공격을 방어합니다.
 *    - [CSRF 토큰 적용]: 수정 폼(`hidden input`)과 회원 탈퇴 링크(`?token=...`) 양쪽 모두에 CSRF 토큰을 포함시켜
 *      외부 사이트에서의 위조된 수정/탈퇴 요청을 차단합니다.
 *    - [관리자 탈퇴 방지 UI]: 관리자(`admin`) 계정으로 로그인한 경우에는 실수로 관리자 계정을 삭제하지 못하도록
 *      [회원 탈퇴] 버튼 자체를 렌더링하지 않습니다.
 * ============================================================================
 */

// 로그인 세션을 확인하기 위해 세션 시작
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// DB 연결 및 CSRF 헬퍼 함수 로드
require "./dbconn.php";

// [접근 권한 검증] 비로그인 사용자가 주소창으로 직접 접근한 경우 로그인 페이지로 이동
$sessionId = isset($_SESSION["sessionId"]) ? $_SESSION["sessionId"] : "";
if (empty($sessionId)) {
    echo "<script>alert('로그인이 필요한 서비스입니다.'); location.href = './login.php';</script>";
    exit;
}

// ----------------------------------------------------------------------------
// [1] 현재 로그인한 회원의 기존 정보 조회 (Prepared Statement)
// ----------------------------------------------------------------------------
$stmt = mysqli_prepare($conn, "SELECT * FROM member WHERE id = ?");
mysqli_stmt_bind_param($stmt, "s", $sessionId);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$member = $res ? mysqli_fetch_assoc($res) : null;
mysqli_stmt_close($stmt);

// 만약 세션은 남아있으나 DB에서 이미 삭제된 회원일 경우 메인으로 이동
if (!$member) {
    echo "<script>alert('회원 정보를 찾을 수 없습니다.'); location.href = './welcome.php';</script>";
    exit;
}

// 폼 수정 및 회원 탈퇴 요청 시 검증할 CSRF 보안 토큰 발급
$csrfToken = getCsrfToken();
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>회원 정보 수정 - BookMarket</title>
    <!-- Bootstrap 5.3 CSS 로드 -->
    <link href="https://getbootstrap.com/docs/5.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex flex-column h-100">
    <!-- 상단 공통 네비게이션 바 포함 -->
    <?php require "./menu.php"; ?>

    <br>

    <!-- 메인 회원정보 수정 폼 영역 -->
    <main>
        <div class="container py-5">
            <!-- 상단 타이틀 배너 -->
            <div class="p-5 mb-4 bg-body-tertiary rounded-3">
                <div class="container-fluid py-5">
                    <h1 class="display-5 fw-bold text-primary">회원 정보 수정</h1>
                    <p class="col-md-8 fs-4">Update Profile</p>
                </div>
            </div>

            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="card p-4 shadow-sm border rounded-3 bg-light">
                        <form name="updateMemberForm" action="./processUpdateMember.php" method="post" onsubmit="return checkUpdateForm()">
                            <!-- [보안] CSRF 공격 방지를 위한 숨겨진(hidden) 토큰 필드 -->
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">

                            <!-- 1. 아이디 (기본키이므로 변경 불가하도록 readonly 속성 부여) -->
                            <div class="mb-3 row">
                                <label for="id" class="col-sm-3 col-form-label fw-bold">아이디</label>
                                <div class="col-sm-9">
                                    <input type="text" id="id" name="id" class="form-control bg-light" value="<?php echo htmlspecialchars($member["id"]); ?>" readonly>
                                    <div class="form-text text-muted">아이디는 변경할 수 없습니다.</div>
                                </div>
                            </div>

                            <!-- 2. 새 비밀번호 (선택 입력: 비워두면 기존 비밀번호 유지) -->
                            <div class="mb-3 row">
                                <label for="password" class="col-sm-3 col-form-label fw-bold">새 비밀번호</label>
                                <div class="col-sm-9">
                                    <input type="password" id="password" name="password" class="form-control" placeholder="변경할 경우에만 입력 (영문+숫자 조합 8자 이상)">
                                    <div class="form-text text-muted">비밀번호를 변경하지 않으려면 비워두세요.</div>
                                </div>
                            </div>

                            <!-- 3. 새 비밀번호 확인 -->
                            <div class="mb-3 row">
                                <label for="password_confirm" class="col-sm-3 col-form-label fw-bold">새 비밀번호 확인</label>
                                <div class="col-sm-9">
                                    <input type="password" id="password_confirm" name="password_confirm" class="form-control" placeholder="새 비밀번호 다시 입력">
                                </div>
                            </div>

                            <!-- 4. 성명 (기존 값 바인딩 + XSS 방어 처리) -->
                            <div class="mb-3 row">
                                <label for="name" class="col-sm-3 col-form-label fw-bold">성명</label>
                                <div class="col-sm-9">
                                    <input type="text" id="name" name="name" class="form-control" value="<?php echo htmlspecialchars($member["name"]); ?>" required>
                                </div>
                            </div>

                            <!-- 5. 성별 (DB에 저장된 성별과 일치하는 라디오 버튼에 삼항 연산자로 checked 부여) -->
                            <div class="mb-3 row">
                                <label class="col-sm-3 col-form-label fw-bold">성별</label>
                                <div class="col-sm-9 d-flex align-items-center gap-4 pt-2">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="gender" id="genderM" value="남" <?php echo ($member["gender"] === "남") ? "checked" : ""; ?>>
                                        <label class="form-check-label" for="genderM">남성</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="gender" id="genderF" value="여" <?php echo ($member["gender"] === "여") ? "checked" : ""; ?>>
                                        <label class="form-check-label" for="genderF">여성</label>
                                    </div>
                                </div>
                            </div>

                            <!-- 6. 생년월일 -->
                            <div class="mb-3 row">
                                <label for="birth" class="col-sm-3 col-form-label fw-bold">생년월일</label>
                                <div class="col-sm-9">
                                    <input type="date" id="birth" name="birth" class="form-control" value="<?php echo htmlspecialchars($member["birth"]); ?>" required>
                                </div>
                            </div>

                            <!-- 7. 이메일 -->
                            <div class="mb-3 row">
                                <label for="mail" class="col-sm-3 col-form-label fw-bold">이메일</label>
                                <div class="col-sm-9">
                                    <input type="email" id="mail" name="mail" class="form-control" value="<?php echo htmlspecialchars($member["mail"]); ?>" required>
                                </div>
                            </div>

                            <!-- 8. 전화번호 -->
                            <div class="mb-3 row">
                                <label for="phone" class="col-sm-3 col-form-label fw-bold">전화번호</label>
                                <div class="col-sm-9">
                                    <input type="tel" id="phone" name="phone" class="form-control" value="<?php echo htmlspecialchars($member["phone"]); ?>" required>
                                </div>
                            </div>

                            <!-- 9. 주소 -->
                            <div class="mb-4 row">
                                <label for="address" class="col-sm-3 col-form-label fw-bold">주소</label>
                                <div class="col-sm-9">
                                    <input type="text" id="address" name="address" class="form-control" value="<?php echo htmlspecialchars($member["address"]); ?>" required>
                                </div>
                            </div>

                            <!-- 하단 액션 버튼 영역: 수정 완료 / 회원 탈퇴(일반 회원만) / 취소 -->
                            <div class="text-center pt-3 border-top d-flex justify-content-center gap-2">
                                <button type="submit" class="btn btn-primary px-4 py-2">정보 수정 완료</button>
                                <?php if ($sessionId !== "admin"): ?>
                                    <!-- 일반 회원일 때만 회원 탈퇴 버튼 표시 (CSRF 토큰 전달 및 confirm 재확인창 적용) -->
                                    <a href="./deleteMember.php?token=<?php echo urlencode($csrfToken); ?>" class="btn btn-danger px-4 py-2" onclick="return confirm('정말 회원 탈퇴를 진행하시겠습니까?');">회원 탈퇴</a>
                                <?php endif; ?>
                                <a href="./welcome.php" class="btn btn-secondary px-4 py-2">취소</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- 클라이언트 단 회원정보 수정 폼 검증 스크립트 -->
    <script>
        /**
         * [JavaScript 함수] checkUpdateForm()
         * - 왜 필요한가? 회원가입과 달리 회원정보 수정에서는 '새 비밀번호'를 비워두면 기존 비밀번호를 그대로 유지합니다.
         *   따라서 비밀번호 입력칸에 글자가 1글자라도 입력되었을 때만(`length > 0`) 4자 이상인지 검사하도록 조건이 설계되어 있습니다.
         */
        function checkUpdateForm() {
            const form = document.updateMemberForm;
            // 1. 새 비밀번호를 입력한 경우에만 복잡도(영문자 및 숫자를 모두 포함하여 최소 8자 이상) 검사
            const pwRegex = /^(?=.*[A-Za-z])(?=.*\d).{8,}$/;
            if (form.password.value.length > 0 && !pwRegex.test(form.password.value)) {
                alert("새 비밀번호는 영문자와 숫자를 조합하여 최소 8자 이상이어야 합니다.");
                form.password.focus();
                return false;
            }
            // 2. 새 비밀번호와 확인란 일치 여부 검사 (둘 다 비어 있으면 "" === "" 이므로 통과)
            if (form.password.value !== form.password_confirm.value) {
                alert("비밀번호가 일치하지 않습니다.");
                form.password_confirm.focus();
                return false;
            }
            // 3. 성명 필수 입력 검사
            if (form.name.value.trim() === "") {
                alert("성명을 입력하세요.");
                form.name.focus();
                return false;
            }
            return true;
        }
    </script>

    <!-- 하단 공통 푸터 포함 -->
    <?php require "./footer.php"; ?>
