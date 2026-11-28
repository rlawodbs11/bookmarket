<?php
/**
 * ============================================================================
 * [파일 개요] boardDelete.php - 게시글 삭제 처리기 (Backend)
 * ============================================================================
 * 1. 역할:
 *    - 게시글 상세 보기(`boardView.php`) 또는 관리자 게시판(`adminBoard.php`)에서 요청된
 *      게시글 삭제를 수행합니다.
 *
 * 2. 동작 흐름:
 *    - 세션 로그인 여부 확인 및 CSRF 보안 토큰(`verifyCsrfToken`) 검증
 *    - GET 파라미터 `num`을 수신하여 DB에서 해당 게시글의 실제 작성자(`id`) 조회
 *    - 현재 로그인한 사용자가 작성자 본인이거나 관리자(`admin`)인지 권한 검증
 *    - Prepared Statement로 `DELETE FROM board WHERE num = ?` 쿼리 실행
 *    - 요청 출처(`$_SERVER["HTTP_REFERER"]`)를 분석하여 관리자 페이지에서 왔으면 `adminBoard.php`로,
 *      일반 게시판에서 왔으면 `boardList.php`로 스마트 리다이렉트 수행
 *
 * 3. 핵심 기술 및 교수님 시연 질문 포인트:
 *    - CSRF(Cross-Site Request Forgery) 방어:
 *      GET 방식 삭제 요청은 외부 이미지 태그나 링크로 악용되기 쉬우므로 `verifyCsrfToken($_GET["token"])`으로
 *      정상적인 화면에서 클릭한 요청인지 엄격히 검증합니다.
 *    - 이중 권한 검증(작성자 본인 또는 admin) 및 Prepared Statement 기반 안전한 삭제
 *    - `HTTP_REFERER` 기반 동적 복귀 경로 결정
 * ============================================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require "./dbconn.php";

// [1단계: 로그인 여부 확인]
$sessionId = $_SESSION["sessionId"] ?? "";
if (empty($sessionId)) {
    echo "<script>alert('로그인이 필요합니다.'); location.href = './login.php';</script>";
    exit;
}

// [2단계: CSRF 토큰 검증]
// URL 파라미터로 전달된 토큰이 서버 세션에 발급된 토큰과 일치하는지 확인하여 위조된 삭제 요청을 차단합니다.
if (!verifyCsrfToken($_GET["token"] ?? "")) {
    echo "<script>alert('잘못된 요청입니다(CSRF 토큰 오류).'); history.back();</script>";
    exit;
}

// [3단계: 삭제할 게시글 번호(num) 유효성 검사]
$num = isset($_GET["num"]) ? (int)$_GET["num"] : 0;
if ($num <= 0) {
    header("Location: ./boardList.php");
    exit;
}

// [4단계: 게시글 존재 여부 및 실제 작성자 ID 조회 (Prepared Statement)]
$checkStmt = mysqli_prepare($conn, "SELECT id FROM board WHERE num = ?");
mysqli_stmt_bind_param($checkStmt, "i", $num);
mysqli_stmt_execute($checkStmt);
$checkRes = mysqli_stmt_get_result($checkStmt);
$row = $checkRes ? mysqli_fetch_assoc($checkRes) : null;
mysqli_stmt_close($checkStmt);

// [5단계: 작성자 본인 또는 관리자(admin) 권한 검증]
// 게시글이 없거나, 현재 사용자가 글 작성자도 아니고 관리자(admin)도 아니면 삭제를 차단합니다.
if (!$row || ($row["id"] !== $sessionId && $sessionId !== "admin")) {
    echo "<script>alert('게시글을 삭제할 권한이 없습니다.'); location.href = './boardList.php';</script>";
    exit;
}

// [6단계: Prepared Statement를 이용한 게시글 삭제]
$delStmt = mysqli_prepare($conn, "DELETE FROM board WHERE num = ?");
mysqli_stmt_bind_param($delStmt, "i", $num);
$execResult = mysqli_stmt_execute($delStmt);
mysqli_stmt_close($delStmt);

// [7단계: 이전 페이지(Referer)에 따른 복귀 경로 분기 처리]
// 관리자 페이지(adminBoard.php)에서 삭제를 누른 경우 관리자 페이지로, 일반 게시판에서 누른 경우 boardList.php로 이동합니다.
$referer = $_SERVER["HTTP_REFERER"] ?? "";
$redirectUrl = (strpos($referer, "adminBoard.php") !== false) ? "./adminBoard.php" : "./boardList.php";

if ($execResult) {
    echo "<script>alert('게시글이 삭제되었습니다.'); location.href = '{$redirectUrl}';</script>";
} else {
    echo "<script>alert('게시글 삭제 중 오류가 발생했습니다.'); history.back();</script>";
}
exit;
?>


