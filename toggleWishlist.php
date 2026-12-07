<?php
/**
 * ============================================================================
 * [파일 개요] toggleWishlist.php - 회원 도서 찜하기(위시리스트) 토글 API
 * ============================================================================
 * - POST + CSRF 토큰 검증 + 로그인 필수
 * - Prepared Statement로 book 존재 여부 확인 후 wishlist 테이블에 추가/삭제 토글
 * ============================================================================
 */
header('Content-Type: application/json; charset=utf-8');
require_once "./dbconn.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => '허용되지 않은 요청 방식입니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$csrfToken = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if (!verifyCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => '유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$memberId = trim((string)($_SESSION['sessionId'] ?? ''));
if ($memberId === '') {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'need_login' => true,
        'login_url' => './login.php',
        'message' => '찜하기 기능은 로그인 후 이용하실 수 있습니다.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$bookId = trim((string)($_POST['b_id'] ?? ''));
if ($bookId === '' || !$conn) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => '도서 정보가 올바르지 않습니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// 실제 존재하는 도서인지 검증
$bookStmt = mysqli_prepare($conn, "SELECT b_id FROM book WHERE b_id = ? LIMIT 1");
$bookExists = false;
if ($bookStmt) {
    mysqli_stmt_bind_param($bookStmt, "s", $bookId);
    mysqli_stmt_execute($bookStmt);
    $res = mysqli_stmt_get_result($bookStmt);
    $bookExists = ($res && mysqli_fetch_assoc($res)) ? true : false;
    mysqli_stmt_close($bookStmt);
}

if (!$bookExists) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => '존재하지 않는 도서입니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

ensureWishlistTable($conn);

// 현재 찜 여부 확인 후 토글
$chkStmt = mysqli_prepare($conn, "SELECT w_id FROM wishlist WHERE member_id = ? AND b_id = ? LIMIT 1");
$exists = false;
if ($chkStmt) {
    mysqli_stmt_bind_param($chkStmt, "ss", $memberId, $bookId);
    mysqli_stmt_execute($chkStmt);
    $res = mysqli_stmt_get_result($chkStmt);
    $exists = ($res && mysqli_fetch_assoc($res)) ? true : false;
    mysqli_stmt_close($chkStmt);
}

$wishlisted = false;
if ($exists) {
    $delStmt = mysqli_prepare($conn, "DELETE FROM wishlist WHERE member_id = ? AND b_id = ?");
    if ($delStmt) {
        mysqli_stmt_bind_param($delStmt, "ss", $memberId, $bookId);
        mysqli_stmt_execute($delStmt);
        mysqli_stmt_close($delStmt);
    }
    $wishlisted = false;
} else {
    $insStmt = mysqli_prepare($conn, "INSERT IGNORE INTO wishlist (member_id, b_id) VALUES (?, ?)");
    if ($insStmt) {
        mysqli_stmt_bind_param($insStmt, "ss", $memberId, $bookId);
        mysqli_stmt_execute($insStmt);
        mysqli_stmt_close($insStmt);
    }
    $wishlisted = true;
}

$totalCount = 0;
$cntStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM wishlist WHERE member_id = ?");
if ($cntStmt) {
    mysqli_stmt_bind_param($cntStmt, "s", $memberId);
    mysqli_stmt_execute($cntStmt);
    $res = mysqli_stmt_get_result($cntStmt);
    if ($res && $row = mysqli_fetch_assoc($res)) {
        $totalCount = (int)$row['cnt'];
    }
    mysqli_stmt_close($cntStmt);
}

echo json_encode([
    'success' => true,
    'wishlisted' => $wishlisted,
    'count' => $totalCount,
    'book_id' => $bookId,
    'message' => $wishlisted ? '찜 목록에 담았습니다.' : '찜 목록에서 해제했습니다.'
], JSON_UNESCAPED_UNICODE);
?>
