<?php
/**
 * ============================================================================
 * [파일 개요] processLogin.php - 로그인 인증 처리 및 보안 세션 발급 컨트롤러
 * ============================================================================
 * 1. 파일의 역할:
 *    - `login.php`에서 POST로 전송된 아이디와 비밀번호를 받아 DB(`member` 테이블)와 대조하고,
 *      인증 성공 시 로그인 세션(`sessionId`, `sessionName`)과 CSRF 토큰을 발급합니다.
 *
 * 2. 호출 흐름:
 *    - `login.php`의 로그인 폼 Submit -> `processLogin.php` 검증 수행
 *      -> (성공 시) `./welcome.php`로 리다이렉트
 *      -> (실패 시) `./login.php?error=1`로 리다이렉트하여 에러 메시지 출력
 *
 * 3. 사용된 주요 기술 및 교수님 시연 핵심 포인트 (질문 최다 빈출 파일!):
 *    - [Prepared Statement]: 로그인 아이디 조회 시 `' OR '1'='1` 같은 고전적인 SQL Injection 우회 공격을 원천 차단합니다.
 *    - [password_verify() & 자동 해시 마이그레이션]: Bcrypt 해시 비밀번호를 검증하며, 만약 구버전 평문 비밀번호가
 *      저장되어 있다면 로그인 성공과 동시에 자동으로 Bcrypt 해시로 암호화하여 DB를 업데이트합니다.
 *    - [session_regenerate_id(true)]: 로그인 성공 직후 세션 ID를 새로 발급하여 **세션 고정(Session Fixation) 공격**을 방어합니다.
 * ============================================================================
 */

// DB 연결 객체($conn) 및 CSRF 헬퍼 함수 로드
require "./dbconn.php";

// [보안 검증 1] POST 요청이 아닌 경우(예: 주소창에 직접 URL 입력) 로그인 페이지로 돌려보냄
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ./login.php");
    exit;
}

// [보안 검증 1-0] CSRF 토큰 검증 (로그인 CSRF 방어)
if (!verifyCsrfToken($_POST["csrf_token"] ?? "")) {
    header("Location: ./login.php?error=csrf");
    exit;
}

// 사용자가 입력한 아이디와 비밀번호의 앞뒤 공백(trim) 제거
$id = isset($_POST["id"]) ? trim($_POST["id"]) : "";
$password = isset($_POST["password"]) ? trim($_POST["password"]) : "";

// [보안 검증 1-1] 무차별 대입 공격(Brute Force) 방어 - DB/IP+계정 기반 잠금 시간 검증 (쿠키 삭제 우회 차단)
$dbLockUntil = checkRateLimit($conn, 'login', $id);
$sessLockUntil = (int)($_SESSION['login_lock_until'] ?? 0);
$lockUntil = max($dbLockUntil, $sessLockUntil);
if (time() < $lockUntil) {
    $remainMinutes = ceil(($lockUntil - time()) / 60);
    echo "<script>alert('로그인 5회 연속 실패로 보안 잠금 중입니다.\\n약 {$remainMinutes}분 후에 다시 시도해주세요.'); location.href='./login.php?locked=1';</script>";
    exit;
}

// 아이디나 비밀번호 중 하나라도 비어 있으면 DB 조회 없이 즉시 에러 반환
if (empty($id) || empty($password)) {
    header("Location: ./login.php?error=1");
    exit;
}

// ----------------------------------------------------------------------------
// [보안 검증 2] Prepared Statement를 이용한 회원 정보 조회 (SQL Injection 방어)
// ----------------------------------------------------------------------------
// ※ 교수님 단골 질문: 왜 SELECT 문에서 비밀번호(password = ?)를 함께 비교하지 않고 아이디(id = ?)로만 먼저 조회하나요?
// -> Bcrypt(`password_hash`)는 암호화할 때마다 매번 다른 랜덤 솔트(Salt)가 적용되어 해시값이 달라집니다.
//    따라서 SQL 쿼리문 안에서 단순 문자열 비교(`password = ?`)를 할 수 없으며, 먼저 `id`로 DB에 저장된 해시값(`$storedPw`)을
//    가져온 뒤 PHP의 `password_verify()` 함수로 검증해야 합니다!
$stmt = mysqli_prepare($conn, "SELECT id, password, name FROM member WHERE id = ?");
mysqli_stmt_bind_param($stmt, "s", $id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$row = $res ? mysqli_fetch_assoc($res) : null;
mysqli_stmt_close($stmt);

// 인증 성공 여부를 저장할 플래그 변수
$isAuthenticated = false;

if ($row) {
    $storedPw = $row["password"];
    // 1. 해시된 비밀번호 검증 (입력한 평문 비밀번호와 DB의 Bcrypt 해시값을 비교)
    if (password_verify($password, $storedPw)) {
        $isAuthenticated = true;
    } elseif ($storedPw === $password) {
        // 2. 기존 평문 비밀번호 계정 호환 및 자동 해시 마이그레이션
        // ※ 왜 필요한가? 과거에 암호화 없이 평문으로 가입된 테스트 계정이더라도 로그인할 수 있게 지원하면서,
        //    로그인에 성공하는 즉시 `password_hash()`로 암호화하여 DB를 자동 업그레이드(Migration)합니다.
        $isAuthenticated = true;
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $upStmt = mysqli_prepare($conn, "UPDATE member SET password = ? WHERE id = ?");
        mysqli_stmt_bind_param($upStmt, "ss", $newHash, $row["id"]);
        mysqli_stmt_execute($upStmt);
        mysqli_stmt_close($upStmt);
    }
}

// ----------------------------------------------------------------------------
// [보안 검증 3] 인증 결과에 따른 세션 발급 및 페이지 이동
// ----------------------------------------------------------------------------
if ($isAuthenticated) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    // ※ 교수님 단골 질문: session_regenerate_id(true)는 왜 호출하나요?
    // -> 해커가 미리 알고 있는 세션 ID를 피해자에게 심어둔 뒤, 피해자가 로그인하면 같은 세션 ID로 권한을 가로채는
    //    '세션 고정(Session Fixation) 공격'을 막기 위해서입니다. 로그인 성공 순간 기존 세션 파일을 삭제(true)하고
    //    완전히 새로운 세션 ID를 재발급합니다.
    session_regenerate_id(true);

    // 로그인된 사용자의 아이디와 이름을 서버 세션에 저장 (이후 menu.php, 게시판 등에서 로그인 상태 식별에 사용)
    $_SESSION["sessionId"] = $row["id"];
    $_SESSION["sessionName"] = $row["name"];
    // 로그인과 동시에 CSRF 방어용 토큰을 세션에 미리 생성
    getCsrfToken();

    // 로그인 성공 시 DB 및 세션 실패 카운트/잠금 해제
    clearRateLimit($conn, 'login', $row["id"]);
    unset($_SESSION['login_fail_count']);
    unset($_SESSION['login_lock_until']);

    // 로그인 성공 후 복귀 경로가 안전한 내부 PHP 경로라면 해당 페이지로, 아니면 메인(welcome.php)으로 이동
    header("Location: " . sanitizeInternalRedirect($_POST["redirect"] ?? "", "./welcome.php"));
    exit;
} else {
    // [보안 핵심] DB/IP+계정 기반 실패 카운트 증가 및 지연(sleep) 적용
    sleep(1); // 1초 지연으로 초당 수백 회 무차별 대입 공격 무력화
    $rl = recordRateLimitFailure($conn, 'login', $id, 5, 300);
    $_SESSION['login_fail_count'] = $rl['fail_count'];

    if ($rl['lock_until'] > time()) {
        $_SESSION['login_lock_until'] = $rl['lock_until'];
        echo "<script>alert('로그인 5회 연속 실패하여 보안상 5분간 로그인이 일시 제한됩니다.'); location.href='./login.php?locked=1';</script>";
        exit;
    }

    // 인증 실패 시 에러 코드(error=1)를 붙여 로그인 페이지로 다시 이동
    header("Location: ./login.php?error=1");
    exit;
}
?>
