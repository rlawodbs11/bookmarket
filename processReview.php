<?php
/**
 * ============================================================================
 * [파일 개요] processReview.php - 도서 별점 리뷰 등록 / 삭제 / 도움돼요 JSON API
 * ============================================================================
 * 1. 역할:
 *    - 도서 상세 페이지(`book.php`)에서 AJAX(`fetch`)로 요청하는 리뷰 CRUD를 처리합니다.
 *    - `create`: 로그인 회원 및 CSRF 토큰 검증 후 `book_review` 테이블에 별점(1~5)과 한줄평 저장
 *    - `delete`: 작성자 본인 또는 관리자(`admin`) 권한 검증 후 리뷰 삭제
 *    - `helpful`: 세션 중복 체크 후 특정 리뷰의 `helpful_count` 원자적 1 증가
 *    - 처리 완료 후 최신 평점 분포(`stats`) 및 실시간 AI 요약(`summary`)을 함께 반환해
 *      페이지 새로고침 없이 즉시 화면을 갱신할 수 있습니다.
 * ============================================================================
 */

header('Content-Type: application/json; charset=utf-8');
require_once "./model.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST 요청만 허용됩니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

$action = trim((string)($input['action'] ?? ''));
$csrfToken = (string)($input['csrf_token'] ?? '');
$sessionId = trim((string)($_SESSION['sessionId'] ?? ''));

// 모든 상태 변경 요청은 CSRF 토큰 검증 필수
if (!verifyCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => '보안 토큰(CSRF)이 유효하지 않습니다. 페이지를 새로고침 후 다시 시도해주세요.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!$conn) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => '데이터베이스 연결에 실패했습니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

ensureBookReviewTable($conn);

// ----------------------------------------------------------------------------
// [1] 리뷰 작성 (action === 'create')
// ----------------------------------------------------------------------------
if ($action === 'create') {
    if ($sessionId === '') {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => '리뷰 작성을 위해 먼저 로그인해 주세요.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $bookId = trim((string)($input['b_id'] ?? ''));
    $rating = (int)($input['rating'] ?? 0);
    $content = trim((string)($input['content'] ?? ''));

    $book = getBookById($bookId);
    if (!$book) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => '존재하지 않는 도서입니다.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($rating < 1 || $rating > 5) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => '별점은 1점부터 5점 사이로 선택해 주세요.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $len = mb_strlen($content, 'UTF-8');
    if ($len < 5 || $len > 500) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => '리뷰 내용은 5자 이상 500자 이하로 입력해 주세요.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $memberName = trim((string)($_SESSION['sessionName'] ?? ''));
    if ($memberName === '') {
        $memberName = $sessionId;
    }
    $now = date('Y/m/d H:i:s');
    $clientIp = substr((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);

    $stmt = mysqli_prepare($conn, "INSERT INTO book_review (b_id, member_id, member_name, rating, content, helpful_count, regist_day, ip) VALUES (?, ?, ?, ?, ?, 0, ?, ?)");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => '리뷰 저장 준비 중 오류가 발생했습니다.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    mysqli_stmt_bind_param($stmt, "sssisss", $bookId, $sessionId, $memberName, $rating, $content, $now, $clientIp);
    $ok = mysqli_stmt_execute($stmt);
    $newId = mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => '리뷰 등록 중 DB 오류가 발생했습니다.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stats = getBookReviewStatsAndList($bookId, $conn);
    $summary = generateLocalReviewSummary($book['name'], $stats);

    echo json_encode([
        'success' => true,
        'message' => '소중한 독자 리뷰가 등록되었습니다!',
        'review_id' => $newId,
        'stats' => $stats,
        'summary' => $summary
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ----------------------------------------------------------------------------
// [2] 리뷰 삭제 (action === 'delete')
// ----------------------------------------------------------------------------
if ($action === 'delete') {
    if ($sessionId === '') {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => '로그인이 필요합니다.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $reviewId = (int)($input['r_id'] ?? 0);
    if ($reviewId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => '유효하지 않은 리뷰 번호입니다.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmtFind = mysqli_prepare($conn, "SELECT b_id, member_id FROM book_review WHERE r_id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmtFind, "i", $reviewId);
    mysqli_stmt_execute($stmtFind);
    $resFind = mysqli_stmt_get_result($stmtFind);
    $row = mysqli_fetch_assoc($resFind);
    mysqli_stmt_close($stmtFind);

    if (!$row) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => '삭제할 리뷰를 찾을 수 없습니다.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 작성자 본인 또는 관리자('admin')만 삭제 가능
    if ($row['member_id'] !== $sessionId && $sessionId !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => '본인이 작성한 리뷰만 삭제할 수 있습니다.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $bookId = $row['b_id'];
    $stmtDel = mysqli_prepare($conn, "DELETE FROM book_review WHERE r_id = ?");
    mysqli_stmt_bind_param($stmtDel, "i", $reviewId);
    $ok = mysqli_stmt_execute($stmtDel);
    mysqli_stmt_close($stmtDel);

    if (!$ok) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => '리뷰 삭제에 실패했습니다.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $book = getBookById($bookId);
    $bookName = $book ? $book['name'] : $bookId;
    $stats = getBookReviewStatsAndList($bookId, $conn);
    $summary = generateLocalReviewSummary($bookName, $stats);

    echo json_encode([
        'success' => true,
        'message' => '리뷰가 삭제되었습니다.',
        'stats' => $stats,
        'summary' => $summary
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ----------------------------------------------------------------------------
// [3] 도움돼요 추천 증가 (action === 'helpful')
// ----------------------------------------------------------------------------
if ($action === 'helpful') {
    $reviewId = (int)($input['r_id'] ?? 0);
    if ($reviewId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => '유효하지 않은 리뷰 번호입니다.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!isset($_SESSION['helpful_reviews']) || !is_array($_SESSION['helpful_reviews'])) {
        $_SESSION['helpful_reviews'] = [];
    }
    if (!empty($_SESSION['helpful_reviews'][$reviewId])) {
        echo json_encode([
            'success' => false,
            'duplicate' => true,
            'message' => '이미 도움돼요를 누르신 리뷰입니다.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmtUpd = mysqli_prepare($conn, "UPDATE book_review SET helpful_count = helpful_count + 1 WHERE r_id = ?");
    mysqli_stmt_bind_param($stmtUpd, "i", $reviewId);
    mysqli_stmt_execute($stmtUpd);
    $affected = mysqli_stmt_affected_rows($stmtUpd);
    mysqli_stmt_close($stmtUpd);

    if ($affected <= 0) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => '해당 리뷰를 찾을 수 없습니다.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $_SESSION['helpful_reviews'][$reviewId] = true;

    $stmtCnt = mysqli_prepare($conn, "SELECT helpful_count FROM book_review WHERE r_id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmtCnt, "i", $reviewId);
    mysqli_stmt_execute($stmtCnt);
    $resCnt = mysqli_stmt_get_result($stmtCnt);
    $rowCnt = mysqli_fetch_assoc($resCnt);
    mysqli_stmt_close($stmtCnt);

    echo json_encode([
        'success' => true,
        'helpful_count' => (int)($rowCnt['helpful_count'] ?? 1)
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => '지원하지 않는 요청 액션입니다.'], JSON_UNESCAPED_UNICODE);
exit;
?>