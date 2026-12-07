<?php
/**
 * ============================================================================
 * [파일 개요] processAddMember.php - 신규 회원 가입 DB 저장 처리 컨트롤러
 * ============================================================================
 * 1. 파일의 역할:
 *    - `addMember.php`에서 POST로 전달된 회원 가입 폼 데이터를 서버 단에서 다시 한번 검증하고,
 *      아이디 중복 확인을 거친 뒤 비밀번호를 단방향 해시(Bcrypt)로 암호화하여 `member` 테이블에 저장합니다.
 *
 * 2. 호출 흐름:
 *    - `addMember.php` 폼 제출 -> `processAddMember.php`
 *      -> (아이디 중복 또는 유효성 오류 시) `history.back()`으로 이전 입력 화면 복귀
 *      -> (가입 성공 시) 알림창 출력 후 `./login.php`로 이동하여 로그인 유도
 *
 * 3. 사용된 주요 기술 및 교수님 시연 핵심 포인트:
 *    - [서버 단 이중 검증]: 클라이언트 JavaScript 검증은 개발자 도구 등으로 우회할 수 있으므로,
 *      서버에서도 필수값 존재 여부와 비밀번호 일치 여부를 반드시 재검증합니다.
 *    - [Prepared Statement 아이디 중복 체크]: `SELECT id FROM member WHERE id = ?`로 기본키(PK) 중복 에러를 사전 방지합니다.
 *    - [password_hash() 단방향 암호화]: 만약 DB가 해킹당하더라도 회원의 원래 비밀번호를 절대 알 수 없도록
 *      복호화가 불가능한 단방향 해시 알고리즘(Bcrypt)과 랜덤 솔트(Salt)를 적용해 저장합니다.
 * ============================================================================
 */

// DB 연결 객체($conn) 로드
require "./dbconn.php";

// [보안 검증 1] POST 방식이 아닌 비정상적인 직접 접근 차단
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ./addMember.php");
    exit;
}

// [보안 검증 1-0] CSRF 토큰 검증
if (!verifyCsrfToken($_POST["csrf_token"] ?? "")) {
    echo "<script>alert('유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.'); location.href = './addMember.php';</script>";
    exit;
}

// ----------------------------------------------------------------------------
// [1] POST 입력 데이터 수신 및 앞뒤 공백(trim) 제거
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

// [보안 검증 2] 필수 입력 항목(아이디, 비밀번호, 성명) 서버 단 재검증
if (empty($id) || empty($password) || empty($name)) {
    echo "<script>alert('아이디, 비밀번호, 성명은 필수 입력 항목입니다.'); history.back();</script>";
    exit;
}

// [보안 검증 3] 비밀번호와 비밀번호 확인 값 일치 여부 서버 단 재검증
if ($password !== $password_confirm) {
    echo "<script>alert('비밀번호가 일치하지 않습니다.'); history.back();</script>";
    exit;
}

// [보안 검증 3-1: Medium-02] 비밀번호 복잡도 검증 (영문자 및 숫자를 조합하여 최소 8자 이상)
if (!preg_match('/^(?=.*[A-Za-z])(?=.*\d).{8,}$/', $password)) {
    echo "<script>alert('비밀번호는 영문자와 숫자를 조합하여 최소 8자 이상이어야 합니다.'); history.back();</script>";
    exit;
}

// ----------------------------------------------------------------------------
// [2] 아이디 중복 체크 (Prepared Statement 사용)
// ----------------------------------------------------------------------------
// ※ 왜 필요한가? member 테이블의 id 컬럼은 PRIMARY KEY이므로 중복된 아이디로 INSERT를 시도하면
//   DB 에러(Duplicate entry)가 발생합니다. 이를 사전에 확인하여 친절한 안내 메시지를 띄웁니다.
$checkStmt = mysqli_prepare($conn, "SELECT id FROM member WHERE id = ?");
mysqli_stmt_bind_param($checkStmt, "s", $id);
mysqli_stmt_execute($checkStmt);
// 조회 결과를 버퍼에 저장하여 mysqli_stmt_num_rows()로 행 개수를 즉시 확인할 수 있게 함
mysqli_stmt_store_result($checkStmt);
if (mysqli_stmt_num_rows($checkStmt) > 0) {
    mysqli_stmt_close($checkStmt);
    echo "<script>alert('이미 사용 중인 아이디입니다. 다른 아이디를 입력해주세요.'); history.back();</script>";
    exit;
}
mysqli_stmt_close($checkStmt);

// ----------------------------------------------------------------------------
// [3] 비밀번호 단방향 해시 암호화 및 회원 정보 INSERT
// ----------------------------------------------------------------------------
// ※ 교수님 단골 질문: password_hash($password, PASSWORD_DEFAULT)는 어떻게 동작하나요?
// -> 평문 비밀번호에 22자리 무작위 솔트(Salt)를 섞어 강력한 Bcrypt 알고리즘으로 60자리 해시 문자열(예: $2y$10$...)을 생성합니다.
//    같은 '1234'를 입력해도 가입할 때마다 해시값이 매번 다르게 생성되므로 레인보우 테이블(사전 대입) 공격을 완벽히 방어합니다.
$hashedPw = password_hash($password, PASSWORD_DEFAULT);
// 가입 일시를 현재 시각(년/월/일 시:분:초)으로 기록
$regist_day = date("Y/m/d H:i:s");

// 9개 컬럼을 Prepared Statement("sssssssss" - 모두 문자열)로 안전하게 바인딩하여 INSERT 실행
$insertStmt = mysqli_prepare($conn, "INSERT INTO member (id, password, name, gender, birth, mail, phone, address, regist_day) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
mysqli_stmt_bind_param($insertStmt, "sssssssss", $id, $hashedPw, $name, $gender, $birth, $mail, $phone, $address, $regist_day);
$execResult = mysqli_stmt_execute($insertStmt);
mysqli_stmt_close($insertStmt);

// ----------------------------------------------------------------------------
// [4] 가입 처리 결과에 따른 안내 및 페이지 이동
// ----------------------------------------------------------------------------
if ($execResult) {
    echo "<script>
        alert('회원가입이 완료되었습니다! 로그인해주세요.');
        location.href = './login.php';
    </script>";
} else {
    echo "<script>
        alert('회원가입 처리 중 오류가 발생했습니다. 잠시 후 다시 시도해주세요.');
        history.back();
    </script>";
}
exit;
?>
