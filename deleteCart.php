<?php
/**
 * ============================================================================
 * [파일 개요] deleteCart.php - 장바구니 전체 비우기 처리 스크립트
 * ============================================================================
 * 1. 역할:
 *    - 장바구니 페이지(cart.php)에서 '장바구니 비우기' 버튼을 클릭했을 때,
 *      세션에 저장된 장바구니 배열(`$_SESSION["cartlist"]`) 전체를 한 번에 삭제합니다.
 *
 * 2. 연동 파일:
 *    - cart.php : '장바구니 비우기' 요청을 보내고, 처리 후 다시 돌아가는 페이지
 *
 * 3. 주요 PHP/세션 개념 (교수님 질문 포인트):
 *    - 왜 `session_destroy()` 대신 `unset($_SESSION["cartlist"])`를 사용했나요?
 *      -> 만약 `session_destroy()`나 `session_unset()`을 호출하면 장바구니뿐만 아니라
 *         현재 로그인된 사용자 세션 정보(`$_SESSION["sessionId"]`, `$_SESSION["sessionName"]`)까지
 *         모두 날아가서 강제 로그아웃되는 문제가 발생합니다.
 *      -> 따라서 로그인 상태는 그대로 유지하면서 장바구니 데이터만 정확히 비우기 위해
 *         `unset($_SESSION["cartlist"])`를 사용했습니다.
 * ============================================================================
 */
// 세션 시작 및 DB 연결/CSRF 검증 모듈 로드
require_once "./dbconn.php";

// POST 요청만 허용 (GET 링크를 통한 상태 변경 차단)
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ./cart.php");
    exit;
}

// [보안 검증: Medium-01] CSRF 토큰 검증 - 타 사이트에서의 이미지 태그/링크를 통한 장바구니 강제 비우기 차단
$token = $_POST["csrf_token"] ?? "";
if (!verifyCsrfToken($token)) {
    die("<script>alert('유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.'); location.href='./cart.php';</script>");
}

// 로그인 세션($_SESSION["sessionId"])은 유지하고 장바구니 세션 변수($_SESSION["cartlist"])만 선택적으로 제거
if (isset($_SESSION["cartlist"])) {
    unset($_SESSION["cartlist"]);
}

// 비우기 완료 후 장바구니 페이지(cart.php)로 리다이렉트
header("Location: ./cart.php");
exit;
?>
