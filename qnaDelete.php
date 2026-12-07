<?php
/**
 * ============================================================================
 * [파일 개요] qnaDelete.php - Q&A 질문 삭제 처리 백엔드 스크립트
 * ============================================================================
 * 1. 역할:
 *    - 작성자 본인 또는 최고 관리자(`admin`)의 요청을 받아 지정된 Q&A 문의 레코드를
 *      `qna` 테이블에서 안전하게 삭제합니다.
 *
 * 2. 주요 보안 포인트:
 *    - [작성자 본인/관리자 권한 검증]: 타인이 URL 쿼리 파라미터(`q_id`)를 임의로 조작하여
 *      남의 문의글을 삭제하는 행위(IDOR 취약점)를 원천 차단합니다.
 *    - [CSRF 토큰 검증]: 위조된 링크를 통한 무단 삭제 요청 방어
 *    - [Prepared Statement]: 안전한 정수형 파라미터 바인딩
 * ============================================================================
 */

require_once "./dbconn.php";

$sessionId = $_SESSION["sessionId"] ?? "";
if (empty($sessionId)) {
    echo "<script>alert('로그인이 필요한 서비스입니다.'); location.href='./login.php';</script>";
    exit;
}

// POST 요청 및 CSRF 토큰 검증
$token = $_POST["csrf_token"] ?? $_POST["token"] ?? "";
if ($_SERVER["REQUEST_METHOD"] !== "POST" || !verifyCsrfToken($token)) {
    echo "<script>alert('유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.'); location.href='./qnaList.php';</script>";
    exit;
}

$qId = isset($_POST["q_id"]) ? (int)$_POST["q_id"] : 0;
if ($qId <= 0) {
    echo "<script>alert('잘못된 요청입니다.'); location.href='./qnaList.php';</script>";
    exit;
}

// 삭제 전 해당 문의의 작성자 확인
$checkStmt = mysqli_prepare($conn, "SELECT id FROM qna WHERE q_id = ?");
mysqli_stmt_bind_param($checkStmt, "i", $qId);
mysqli_stmt_execute($checkStmt);
$res = mysqli_stmt_get_result($checkStmt);
$row = mysqli_fetch_assoc($res);
mysqli_stmt_close($checkStmt);

if (!$row) {
    echo "<script>alert('존재하지 않거나 이미 삭제된 문의입니다.'); location.href='./qnaList.php';</script>";
    exit;
}

// 작성자 본인이거나 관리자('admin')인지 권한 검증
if ($sessionId !== 'admin' && $sessionId !== $row['id']) {
    echo "<script>alert('삭제 권한이 없습니다. 본인이 작성한 문의만 삭제할 수 있습니다.'); location.href='./qnaList.php';</script>";
    exit;
}

// 레코드 삭제 (Prepared Statement)
$delStmt = mysqli_prepare($conn, "DELETE FROM qna WHERE q_id = ?");
mysqli_stmt_bind_param($delStmt, "i", $qId);
$result = mysqli_stmt_execute($delStmt);
mysqli_stmt_close($delStmt);

if ($result) {
    echo "<script>alert('문의글이 삭제되었습니다.'); location.href='./qnaList.php';</script>";
} else {
    echo "<script>alert('문의글 삭제 중 오류가 발생했습니다.'); history.back();</script>";
}
exit;
?>
