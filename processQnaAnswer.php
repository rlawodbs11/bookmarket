<?php
/**
 * ============================================================================
 * [파일 개요] processQnaAnswer.php - 관리자 Q&A 답변 등록 / 수정 / 삭제 처리 프로세서
 * ============================================================================
 * 1. 역할:
 *    - `qnaView.php` 또는 관리자 페이지(`adminQna.php`)에서 관리자(`admin`)가 작성한 답변을
 *      `qna` 테이블에 UPDATE 처리합니다.
 *
 * 2. 주요 보안 포인트:
 *    - [관리자 권한 단독 허용]: `$_SESSION['sessionId'] === 'admin'`이 아닌 사용자는 즉시 접근 차단
 *    - [CSRF 토큰 검증]: `verifyCsrfToken()`으로 악의적 외부 요청 차단
 *    - [Prepared Statement]: 안전한 파라미터 바인딩으로 SQL Injection 방어
 * ============================================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "./dbconn.php";

// POST 요청만 허용
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo "<script>alert('잘못된 접근입니다.'); location.href='./qnaList.php';</script>";
    exit;
}

// 1. 관리자 권한 검증
$sessionId = $_SESSION["sessionId"] ?? "";
if ($sessionId !== "admin") {
    echo "<script>alert('관리자만 답변을 작성할 수 있습니다.'); location.href='./login.php';</script>";
    exit;
}

// 2. CSRF 토큰 검증
$csrfToken = $_POST["csrf_token"] ?? "";
if (!verifyCsrfToken($csrfToken)) {
    echo "<script>alert('유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.'); history.back();</script>";
    exit;
}

$qId = isset($_POST["q_id"]) ? (int)$_POST["q_id"] : 0;
$action = $_POST["action"] ?? "save";
$answer = trim($_POST["answer"] ?? "");

if ($qId <= 0) {
    echo "<script>alert('잘못된 문의 번호입니다.'); location.href='./qnaList.php';</script>";
    exit;
}

$now = date("Y/m/d H:i:s");
$adminName = $_SESSION["sessionName"] ?? "관리자";

if ($action === "delete") {
    // 답변 삭제 처리 -> 상태를 '대기중'으로 복원
    $stmt = mysqli_prepare($conn, "UPDATE qna SET answer = NULL, answer_admin = NULL, answer_day = NULL, status = '대기중' WHERE q_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $qId);
    $res = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if ($res) {
        echo "<script>alert('답변이 삭제되었습니다.'); location.href='./qnaView.php?q_id={$qId}';</script>";
    } else {
        echo "<script>alert('답변 삭제 중 오류가 발생했습니다.'); history.back();</script>";
    }
} else {
    // 답변 저장(신규 또는 수정) 처리 -> 상태를 '답변완료'로 변경
    if (empty($answer)) {
        echo "<script>alert('답변 내용을 입력해 주세요.'); history.back();</script>";
        exit;
    }

    $status = "답변완료";
    $stmt = mysqli_prepare($conn, "UPDATE qna SET answer = ?, answer_admin = ?, answer_day = ?, status = ? WHERE q_id = ?");
    mysqli_stmt_bind_param($stmt, "ssssi", $answer, $adminName, $now, $status, $qId);
    $res = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if ($res) {
        echo "<script>alert('답변이 성공적으로 등록되었습니다.'); location.href='./qnaView.php?q_id={$qId}';</script>";
    } else {
        echo "<script>alert('답변 등록 중 오류가 발생했습니다.'); history.back();</script>";
    }
}
exit;
?>
