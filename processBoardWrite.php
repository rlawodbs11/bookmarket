<?php
/**
 * ============================================================================
 * [파일 개요] processBoardWrite.php - 신규 게시글 DB 저장 처리기 (Backend)
 * ============================================================================
 * 1. 역할:
 *    - `boardWrite.php`에서 POST로 전송된 제목과 내용을 검증한 뒤 `board` 테이블에 INSERT합니다.
 *
 * 2. 동작 흐름:
 *    - 세션 로그인 여부 및 HTTP 요청 메서드(POST) 확인
 *    - 작성자 ID/이름은 세션에서 추출하고, 제목/내용은 `$_POST`에서 추출하여 빈 값 검사
 *    - 작성일시(`date("Y/m/d H:i:s")`) 및 작성자 IP(`$_SERVER["REMOTE_ADDR"]`) 수집
 *    - Prepared Statement(`mysqli_prepare`)를 사용하여 안전하게 DB에 저장 후 목록(`boardList.php`)으로 리다이렉트
 *
 * 3. 핵심 기술 및 교수님 시연 질문 포인트:
 *    - Prepared Statement (`mysqli_prepare` + `mysqli_stmt_bind_param`):
 *      SQL 쿼리 구조와 데이터를 분리하여 SQL Injection 공격을 원천 차단합니다.
 *    - 세션 기반 작성자 바인딩: 클라이언트에서 조작 가능한 hidden input 대신 `$_SESSION` 값을 직접 사용하여 명의 도용 방지
 * ============================================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require "./dbconn.php";

// [1단계: 권한 검증] 로그인하지 않은 사용자의 비정상적인 접근 차단
if (!isset($_SESSION["sessionId"])) {
    echo "<script>alert('로그인이 필요합니다.'); location.href = './login.php';</script>";
    exit;
}

// [2단계: 요청 방식 검증] URL 직접 호출(GET 등)을 막고 POST 요청만 허용합니다.
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ./boardList.php");
    exit;
}

if (!verifyCsrfToken($_POST["csrf_token"] ?? "")) {
    http_response_code(403);
    echo "<script>alert('유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.'); history.back();</script>";
    exit;
}

// [3단계: 입력 데이터 수집 및 정제]
// 작성자 ID와 이름은 보안을 위해 서버 세션에서 직접 가져옵니다.
$id = $_SESSION["sessionId"];
$name = $_SESSION["sessionName"] ?? $id;
$subject = isset($_POST["subject"]) ? trim($_POST["subject"]) : "";
$content = isset($_POST["content"]) ? trim($_POST["content"]) : "";

// 서버 측 필수값 재검증 (자바스크립트 우회 대비)
if (empty($subject) || empty($content)) {
    echo "<script>alert('제목과 내용을 모두 입력해주세요.'); history.back();</script>";
    exit;
}

// 작성 시각 및 클라이언트 IP 주소 기록 (조회수 hit 초기값은 SQL에서 0으로 설정)
$regist_day = date("Y/m/d H:i:s");
$ip = $_SERVER["REMOTE_ADDR"] ?? "127.0.0.1";

// [4단계: Prepared Statement를 이용한 DB INSERT]
// "ssssss"는 바인딩할 6개의 파라미터(id, name, subject, content, regist_day, ip)가 모두 문자열(string) 타입임을 의미합니다.
$stmt = mysqli_prepare($conn, "INSERT INTO board (id, name, subject, content, regist_day, hit, ip) VALUES (?, ?, ?, ?, ?, 0, ?)");
mysqli_stmt_bind_param($stmt, "ssssss", $id, $name, $subject, $content, $regist_day, $ip);
$execResult = mysqli_stmt_execute($stmt);
mysqli_stmt_close($stmt);

// [5단계: 결과 처리 및 페이지 이동]
if ($execResult) {
    header("Location: ./boardList.php");
} else {
    echo "<script>alert('게시글 등록 중 오류가 발생했습니다.'); history.back();</script>";
}
exit;
?>


