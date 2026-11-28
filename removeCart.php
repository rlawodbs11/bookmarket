<?php
/**
 * ============================================================================
 * [파일 개요] removeCart.php - 장바구니에서 특정 도서 1건 개별 삭제 스크립트
 * ============================================================================
 * 1. 역할:
 *    - 장바구니 페이지(cart.php)에서 특정 도서의 '삭제' 버튼을 클릭했을 때,
 *      URL 파라미터(?id=도서코드)로 전달받은 도서 1건만 세션 장바구니에서 제거합니다.
 *
 * 2. 연동 파일:
 *    - cart.php : 개별 도서 삭제 요청을 보내고, 삭제 완료 후 다시 돌아가는 페이지
 *
 * 3. 주요 PHP/세션 개념 (교수님 질문 포인트):
 *    - `removeCart.php`와 `deleteCart.php`의 차이점은 무엇인가요?
 *      -> `removeCart.php`는 `unset($_SESSION["cartlist"][$id])`를 사용하여
 *         2차원 장바구니 배열 중 **특정 도서코드(`$id`)에 해당하는 요소 1개만** 제거합니다.
 *      -> 반면 `deleteCart.php`는 `unset($_SESSION["cartlist"])`를 사용하여
 *         장바구니 세션 변수 **전체**를 비웁니다.
 * ============================================================================
 */
// 세션 시작 및 DB 연결/CSRF 검증 모듈 로드
require_once "./dbconn.php";

// [보안 검증: Medium-01] CSRF 토큰 검증 - 타 사이트에서 위조된 도서 삭제 요청 차단
$token = $_GET["csrf_token"] ?? $_POST["csrf_token"] ?? "";
if (!verifyCsrfToken($token)) {
    die("<script>alert('유효하지 않은 요청이거나 보안 토큰(CSRF)이 만료되었습니다.'); location.href='./cart.php';</script>");
}

// 삭제할 도서코드(id)를 GET 파라미터에서 수신
$id = isset($_GET["id"]) ? trim($_GET["id"]) : "";

// 도서코드가 비어있지 않고 세션 장바구니 배열 내에 해당 도서코드 키가 존재하면 해당 항목만 제거(unset)
if (!empty($id) && isset($_SESSION["cartlist"][$id])) {
    unset($_SESSION["cartlist"][$id]);
}

// 삭제 처리 후 장바구니 목록 페이지(cart.php)로 리다이렉트
header("Location: ./cart.php");
exit;
?>
