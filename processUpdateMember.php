<?php
/**
 * ============================================================================
 * [파일 개요] processUpdateMember.php - 회원 정보 수정 DB 반영 컨트롤러
 * ============================================================================
 * 1. 파일의 역할:
 *    - `updateMember.php`에서 전송된 수정 데이터를 검증(로그인 여부, 본인 일치, CSRF 토큰, 비밀번호 확인)한 후,
 *      `member` 테이블의 회원 정보를 UPDATE하고 세션의 회원 이름(`sessionName`)도 최신화합니다.
 *
 * 2. 호출 흐름:
 *    - `updateMember.php`의 [정보 수정 완료] 클릭 -> `processUpdateMember.php`
 *      -> (성공 시) 세션 이름 갱신 후 `./welcome.php`로 이동
 *      -> (실패 또는 보안 검증 오류 시) 경고창 출력 후 이전 페이지 복귀
 *
 * 3. 사용된 주요 기술 및 교수님 시연 핵심 포인트:
 *    - [권한 상승/타인 정보 변조 방어(`$id !== $sessionId`)]: 사용자가 개발자 도구(F12)로 `readonly` 속성이 걸린
 *      아이디 입력값을 다른 사람 아이디로 변조하여 전송하더라도, 서버 세션의 `$sessionId`와 비교하여 즉시 차단합니다.
 *    - [CSRF 토큰 검증(`verifyCsrfToken`)]: 정상적인 회원정보 수정 폼에서 제출된 요청인지 검증합니다.
 *    - [조건부 비밀번호 업데이트]: 새 비밀번호가 입력된 경우에만 `password_hash()`로 암호화하여 `password` 컬럼을
 *      함께 UPDATE하고, 비어 있으면 기존 비밀번호를 그대로 유지합니다.
 *    - [세션 실시간 동기화]: 이름을 수정했을 때 재로그인하지 않아도 상단 메뉴바의 환영 문구(`OOO님 환영합니다`)가
 *      즉시 바뀌도록 `$_SESSION["sessionName"] = $name`으로 세션을 동기화합니다.
 * ============================================================================
 */

// 세션 시작 및 DB 연결 모듈 로드
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require "./dbconn.php";

// [보안 검증 1] 로그인 세션 확인
$sessionId = isset($_SESSION["sessionId"]) ? $_SESSION["sessionId"] : "";
if (empty($sessionId)) {
    echo "<script>alert('로그인이 필요합니다.'); location.href = './login.php';</script>";
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ./updateMember.php");
    exit;
}

// ----------------------------------------------------------------------------
// [1] POST 파라미터 수신 및 공백 제거
// ----------------------------------------------------------------------------
$id = isset($_POST["id"]) ? trim($_POST["id"]) : "";
$password = isset($_POST["password"]) ? trim($_POST["password"]) : "";
$password_confirm = isset($_POST["password_confirm"]) ? trim($_POST["password_confirm"]) : "";
$name = isset($_POST["name"]) ? trim($_POST["name"]) : "";
$gender = isset($_POST["gender"]) ? trim($_POST["gender"]) : "남";
$birth = isset($_POST["birth"]) ? trim($_POST["birth"]) : "";
$mail = isset($_POST["mail"]) ? trim($_POST["mail"]) : "";
$phone = isset($_POST["phone"]) ? trim($_POST["phone"]) : "";
$address = isset($_POST["address"]) ? trim($_POST["address"]) : "";

// [보안 검증 2] 본인 확인 (F12 개발자 도구로 input name="id" 값을 타인 ID로 조작한 공격 차단)
if ($id !== $sessionId) {
    echo "<script>alert('본인의 정보만 수정할 수 있습니다.'); location.href = './welcome.php';</script>";
    exit;
}

// [보안 검증 3] CSRF 토큰 검증 (외부 악성 사이트에서 유도된 위조 요청 차단)
if (!verifyCsrfToken($_POST["csrf_token"] ?? "")) {
    echo "<script>alert('유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.'); history.back();</script>";
    exit;
}

// [보안 검증 4] 새 비밀번호와 새 비밀번호 확인 일치 여부 검사
if ($password !== $password_confirm) {
    echo "<script>alert('비밀번호가 일치하지 않습니다.'); history.back();</script>";
    exit;
}

// [보안 검증 4-1: Medium-02] 새 비밀번호 입력 시 복잡도 검증 (영문자 및 숫자를 조합하여 최소 8자 이상)
if (!empty($password) && !preg_match('/^(?=.*[A-Za-z])(?=.*\d).{8,}$/', $password)) {
    echo "<script>alert('새 비밀번호는 영문자와 숫자를 조합하여 최소 8자 이상이어야 합니다.'); history.back();</script>";
    exit;
}

// ----------------------------------------------------------------------------
// [2] 조건부 Prepared Statement UPDATE 쿼리 실행
// ----------------------------------------------------------------------------
// ※ 교수님 질문 포인트: 왜 비밀번호 입력 여부에 따라 쿼리를 분기했나요?
// -> 사용자가 비밀번호 입력칸을 비워두었을 때 빈 문자열("")을 해시해서 덮어쓰면 기존 비밀번호가 망가지기 때문에,
//    `!empty($password)`일 때만 새 해시를 생성해 `password` 컬럼을 업데이트하고, 비어 있으면 나머지 6개 컬럼만 업데이트합니다.
if (!empty($password)) {
    // 분기 1: 새 비밀번호를 입력한 경우 -> Bcrypt 해시 암호화 후 password 컬럼 포함하여 UPDATE
    $hashedPw = password_hash($password, PASSWORD_DEFAULT);
    $stmt = mysqli_prepare($conn, "UPDATE member SET password = ?, name = ?, gender = ?, birth = ?, mail = ?, phone = ?, address = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "ssssssss", $hashedPw, $name, $gender, $birth, $mail, $phone, $address, $id);
} else {
    // 분기 2: 새 비밀번호를 비워둔 경우 -> 기존 비밀번호는 그대로 유지하고 나머지 정보만 UPDATE
    $stmt = mysqli_prepare($conn, "UPDATE member SET name = ?, gender = ?, birth = ?, mail = ?, phone = ?, address = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "sssssss", $name, $gender, $birth, $mail, $phone, $address, $id);
}

$execResult = mysqli_stmt_execute($stmt);
mysqli_stmt_close($stmt);

// ----------------------------------------------------------------------------
// [3] 수정 결과 반영 및 세션 이름 동기화
// ----------------------------------------------------------------------------
if ($execResult) {
    // 상단 네비게이션 바(menu.php)에 표시되는 회원 이름을 수정된 이름으로 즉시 업데이트
    $_SESSION["sessionName"] = $name;
    echo "<script>
        alert('회원 정보가 성공적으로 수정되었습니다.');
        location.href = './welcome.php';
    </script>";
} else {
    echo "<script>
        alert('회원 정보 수정 중 오류가 발생했습니다.');
        history.back();
    </script>";
}
exit;
?>
