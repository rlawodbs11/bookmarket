<?php
/**
 * ============================================================================
 * [파일 개요] deleteBook.php - 관리자 전용 도서 삭제 처리 스크립트
 * ============================================================================
 * 1. 역할:
 *    - 관리자가 특정 도서의 '삭제' 버튼을 클릭했을 때 URL 파라미터(?id=도서코드&token=CSRF토큰)를 받아
 *      DB의 book 테이블에서 해당 도서 레코드를 삭제합니다.
 *    - 또한, 해당 도서에 연결된 `./uploads/` 폴더 내의 표지 이미지 파일을 함께 삭제하고,
 *      현재 세션 장바구니(`$_SESSION["cartlist"]`)에 해당 도서가 담겨 있다면 같이 제거합니다.
 *
 * 2. 연동 파일:
 *    - editBook.php / book.php : 삭제 버튼을 제공하는 출발 페이지
 *    - model.php               : getBookById()로 도서 존재 확인, deleteBookFromModel()로 파일·DB·장바구니 일괄 삭제
 *    - exceptionNoBookId.php   : 존재하지 않는 도서코드 삭제 시도 시 예외 페이지로 이동
 *
 * 3. 주요 PHP/보안 개념 (교수님 질문 포인트):
 *    - 왜 GET 요청에도 CSRF 토큰(`$_GET["token"]`)을 검사하나요?
 *      -> 만약 토큰 검사가 없다면 공격자가 `<img src=".../deleteBook.php?id=ISBN1234">` 같은 악성 태그를
 *         게시판 등에 심어두었을 때, 관리자가 그 글을 열람하기만 해도 도서가 삭제될 수 있습니다.
 *         따라서 `verifyCsrfToken()`으로 관리자 본인이 직접 누른 요청인지 반드시 검증합니다.
 * ============================================================================
 */
// 세션 시작 및 관리자(admin) 권한 검증
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION["sessionId"]) || $_SESSION["sessionId"] !== "admin") {
    echo "<script>
        alert('도서 삭제 권한이 없습니다. 관리자로 로그인해주세요.');
        location.href = './login.php';
    </script>";
    exit;
}
require "./model.php";

// URL 파라미터로 전달된 CSRF 토큰 검증 (위조된 삭제 요청 차단)
if (!verifyCsrfToken($_GET["token"] ?? "")) {
    echo "<script>
        alert('잘못된 요청입니다(CSRF 토큰 오류).');
        location.href = './editBook.php';
    </script>";
    exit;
}

// 삭제할 도서코드(id) 수신
$id = isset($_GET["id"]) ? trim($_GET["id"]) : "";

// 도서코드가 비어있으면 편집 목록 페이지로 이동
if (empty($id)) {
    header("Location: ./editBook.php");
    exit;
}

// 삭제 전 해당 도서가 실제로 DB에 존재하는지 확인 후 없으면 예외 페이지로 이동
$book = getBookById($id);
if (!$book) {
    header("Location: ./exceptionNoBookId.php?id=" . urlencode($id));
    exit;
}

// model.php의 deleteBookFromModel() 호출:
// 1) ./uploads/ 내 이미지 파일 unlink() 삭제 -> 2) DB DELETE 쿼리 실행 -> 3) 세션 장바구니에서도 해당 도서 제거
deleteBookFromModel($id);

// 삭제 완료 후 도서 편집/삭제 목록 페이지로 이동
header("Location: ./editBook.php");
exit;
?>
