<?php
/**
 * ============================================================================
 * [파일 개요] processBoardUpdate.php - 게시글 수정 DB 반영 처리기 (Backend)
 * ============================================================================
 * 1. 역할:
 *    - `boardUpdate.php`에서 전송된 수정 데이터(`num`, `subject`, `content`)를 검증하고 DB를 UPDATE합니다.
 *
 * 2. 동작 흐름:
 *    - 로그인 세션 및 POST 요청 메서드 확인
 *    - 전달받은 게시글 번호(`num`), 제목(`subject`), 내용(`content`) 유효성 검사
 *    - DB에서 해당 게시글의 실제 작성자 ID(`id`)를 먼저 조회하여 현재 로그인 사용자와 비교 (권한 재검증)
 *    - 권한이 확인되면 Prepared Statement로 `UPDATE board SET subject = ?, content = ? WHERE num = ?` 실행
 *    - 완료 후 해당 게시글 상세 페이지(`boardView.php?num=...`)로 리다이렉트
 *
 * 3. 핵심 기술 및 교수님 시연 질문 포인트:
 *    - IDOR(Insecure Direct Object Reference, 안전하지 않은 직접 객체 참조) 방어:
 *      사용자가 개발자 도구로 `<input type="hidden" name="num">` 값을 타인의 게시글 번호로 변조해 전송하더라도,
 *      DB의 실제 작성자(`$row["id"]`)와 세션 ID(`$sessionId`)를 대조하므로 타인의 글을 수정할 수 없습니다.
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

// [2단계: POST 요청 방식 확인]
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ./boardList.php");
    exit;
}

if (!verifyCsrfToken($_POST["csrf_token"] ?? "")) {
    http_response_code(403);
    echo "<script>alert('유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.'); history.back();</script>";
    exit;
}

// [3단계: 폼 입력값 수신 및 필수 항목 검증]
$num = isset($_POST["num"]) ? (int)$_POST["num"] : 0;
$subject = isset($_POST["subject"]) ? trim($_POST["subject"]) : "";
$content = isset($_POST["content"]) ? trim($_POST["content"]) : "";

if ($num <= 0 || empty($subject) || empty($content)) {
    echo "<script>alert('필수 입력 항목이 누락되었습니다.'); history.back();</script>";
    exit;
}

// [4단계: 작성자 본인/관리자 권한 재검증 (Prepared Statement)]
// hidden 필드의 num이 변조되었을 가능성에 대비해 DB에서 해당 글의 원래 작성자(id)를 조회합니다.
$checkStmt = mysqli_prepare($conn, "SELECT id FROM board WHERE num = ?");
mysqli_stmt_bind_param($checkStmt, "i", $num);
mysqli_stmt_execute($checkStmt);
$checkRes = mysqli_stmt_get_result($checkStmt);
$row = $checkRes ? mysqli_fetch_assoc($checkRes) : null;
mysqli_stmt_close($checkStmt);

// 게시글이 존재하지 않거나, 작성자 본인도 아니고 관리자(admin)도 아닌 경우 수정을 거부합니다.
if (!$row || ($row["id"] !== $sessionId && $sessionId !== "admin")) {
    echo "<script>alert('수정 권한이 없습니다.'); location.href = './boardList.php';</script>";
    exit;
}

// [5단계: Prepared Statement를 이용한 안전한 게시글 UPDATE]
// "ssi"는 문자열(subject), 문자열(content), 정수(num) 순서로 바인딩함을 의미합니다.
$upStmt = mysqli_prepare($conn, "UPDATE board SET subject = ?, content = ? WHERE num = ?");
mysqli_stmt_bind_param($upStmt, "ssi", $subject, $content, $num);
$execResult = mysqli_stmt_execute($upStmt);
mysqli_stmt_close($upStmt);

// [6단계: 수정 결과에 따른 페이지 이동]
if ($execResult) {
    header("Location: ./boardView.php?num={$num}");
} else {
    echo "<script>alert('게시글 수정 중 오류가 발생했습니다.'); history.back();</script>";
}
exit;
?>


