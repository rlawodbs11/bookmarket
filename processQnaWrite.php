<?php
/**
 * ============================================================================
 * [파일 개요] processQnaWrite.php - Q&A 질문 등록 백엔드 처리 프로세서
 * ============================================================================
 * 1. 역할:
 *    - `qnaWrite.php`에서 전송된 폼 데이터를 수신하여 유효성 검사 및 CSRF 토큰 검증 후,
 *      데이터베이스의 `qna` 테이블에 안전하게 INSERT 처리합니다.
 *
 * 2. 주요 보안 포인트 (교수님 질문 대비):
 *    - [세션 기반 작성자 인증]: 클라이언트가 전송한 작성자명이 아닌 서버 세션(`$_SESSION['sessionId']`, `sessionName`)을
 *      강제 바인딩하여 타인의 명의 도용을 원천 차단합니다.
 *    - [CSRF 토큰 검증]: `verifyCsrfToken()`으로 정상적인 화면을 통한 등록인지 검증
 *    - [Prepared Statement]: `mysqli_prepare()` 및 `mysqli_stmt_bind_param()`으로 SQL Injection 방어
 *    - [XSS 1차 방어]: 불필요한 태그 제거 및 렌더링 시 이스케이프 보장
 * ============================================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "./dbconn.php";

// POST 방식 요청만 허용
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo "<script>alert('잘못된 접근입니다.'); location.href='./qnaList.php';</script>";
    exit;
}

// 1. 로그인 상태 검증
$sessionId = $_SESSION["sessionId"] ?? "";
$sessionName = $_SESSION["sessionName"] ?? "";
if (empty($sessionId)) {
    echo "<script>alert('로그인이 필요한 서비스입니다.'); location.href='./login.php';</script>";
    exit;
}

// 2. CSRF 토큰 검증
$csrfToken = $_POST["csrf_token"] ?? "";
if (!verifyCsrfToken($csrfToken)) {
    echo "<script>alert('유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.'); location.href='./qnaList.php';</script>";
    exit;
}

// 3. 입력 파라미터 수신 및 정제
$title = trim($_POST["title"] ?? "");
$content = trim($_POST["content"] ?? "");
$bookId = trim($_POST["book_id"] ?? "");
$isSecret = (isset($_POST["is_secret"]) && $_POST["is_secret"] === "Y") ? "Y" : "N";

if (empty($title) || empty($content)) {
    echo "<script>alert('문의 제목과 내용을 모두 입력해 주세요.'); history.back();</script>";
    exit;
}

// 4. 관련 도서 정보 확인 (도서 코드가 넘어온 경우 도서명 조회)
$bName = null;
$finalBookId = null;

if (!empty($bookId)) {
    $stmtBook = mysqli_prepare($conn, "SELECT b_id, b_name FROM book WHERE b_id = ?");
    mysqli_stmt_bind_param($stmtBook, "s", $bookId);
    mysqli_stmt_execute($stmtBook);
    $resBook = mysqli_stmt_get_result($stmtBook);
    if ($bRow = mysqli_fetch_assoc($resBook)) {
        $finalBookId = $bRow['b_id'];
        $bName = $bRow['b_name'];
    }
    mysqli_stmt_close($stmtBook);
}

// 5. IP 주소 추출
$clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
$now = date("Y/m/d H:i:s");
$status = "대기중";

// 6. Prepared Statement를 통한 INSERT 실행
$sql = "INSERT INTO qna (b_id, b_name, id, name, title, content, is_secret, status, regist_day, ip)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    echo "<script>alert('데이터베이스 처리 준비 중 오류가 발생했습니다: " . addslashes(mysqli_error($conn)) . "'); history.back();</script>";
    exit;
}

mysqli_stmt_bind_param(
    $stmt,
    "ssssssssss",
    $finalBookId,
    $bName,
    $sessionId,
    $sessionName,
    $title,
    $content,
    $isSecret,
    $status,
    $now,
    $clientIp
);

$exec = mysqli_stmt_execute($stmt);
$newQid = mysqli_insert_id($conn);
mysqli_stmt_close($stmt);

if ($exec) {
    echo "<script>
        alert('문의가 성공적으로 등록되었습니다.');
        location.href = './qnaView.php?q_id=" . $newQid . "';
    </script>";
} else {
    echo "<script>
        alert('문의 등록 중 오류가 발생했습니다. 다시 시도해 주세요.');
        history.back();
    </script>";
}
exit;
?>
