<?php
/**
 * ============================================================================
 * [파일 개요] deleteMember.php - 회원 탈퇴 처리 및 계정 삭제 컨트롤러
 * ============================================================================
 * 1. 파일의 역할:
 *    - 로그인한 일반 회원이 탈퇴를 요청했을 때 보안 검증을 거친 후 DB(`member` 테이블)에서
 *      해당 회원 레코드를 영구 삭제하고, 로그인 세션을 해제합니다.
 *
 * 2. 호출 흐름:
 *    - `updateMember.php`의 [회원 탈퇴] 버튼 클릭 -> `confirm()` 확인
 *      -> `deleteMember.php?token=...` 호출 -> DB 삭제 및 세션 해제 후 `./welcome.php`로 이동
 *
 * 3. 사용된 주요 기술 및 교수님 시연 핵심 포인트:
 *    - [관리자 계정 보호 로직]: 만약 관리자(`admin`)가 URL을 직접 입력하여 탈퇴를 시도하더라도
 *      서버 단에서 `$sessionId === "admin"`을 검사하여 관리자 계정 삭제를 원천 방지합니다.
 *    - [GET 요청 CSRF 방어]: `<a>` 태그 링크 클릭(GET 방식)으로 동작하므로, 주소에 `?token=...`을 붙여 보내고
 *      `verifyCsrfToken()`으로 검증함으로써 해커가 게시판 등에 `<img src="deleteMember.php">`를 심어
 *      열람자의 계정을 강제 탈퇴시키는 공격을 완벽히 막아냅니다.
 *    - [세션 기반 삭제(`WHERE id = ?`)]: 삭제할 아이디를 URL 파라미터로 받지 않고 오직 현재 로그인된
 *      `$_SESSION["sessionId"]`만 삭제하므로 타인의 계정을 삭제할 수 없습니다.
 * ============================================================================
 */

// 세션 시작 및 DB 연결 모듈 로드
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require "./dbconn.php";

// 현재 로그인된 사용자 아이디 가져오기
$sessionId = isset($_SESSION["sessionId"]) ? $_SESSION["sessionId"] : "";

// [보안 검증 1] 비로그인 상태 접근 차단
if (empty($sessionId)) {
    echo "<script>alert('로그인이 필요합니다.'); location.href = './login.php';</script>";
    exit;
}

// [보안 검증 2] 최고 관리자(admin) 계정 탈퇴 방지 (시스템 운영에 필수적인 계정 보호)
if ($sessionId === "admin") {
    echo "<script>alert('관리자 계정은 탈퇴할 수 없습니다.'); history.back();</script>";
    exit;
}

// [보안 검증 3] URL 쿼리 스트링으로 전달된 CSRF 토큰 검증 (강제 회원탈퇴 CSRF 공격 차단)
if (!verifyCsrfToken($_GET["token"] ?? "")) {
    echo "<script>alert('잘못된 요청입니다(CSRF 토큰 오류).'); history.back();</script>";
    exit;
}

// ----------------------------------------------------------------------------
// [1] Prepared Statement를 이용한 회원 레코드 삭제 (SQL Injection 방어)
// ----------------------------------------------------------------------------
$stmt = mysqli_prepare($conn, "DELETE FROM member WHERE id = ?");
mysqli_stmt_bind_param($stmt, "s", $sessionId);
$execResult = mysqli_stmt_execute($stmt);
mysqli_stmt_close($stmt);

// ----------------------------------------------------------------------------
// [2] 탈퇴 성공 시 로그인 세션 즉시 파기 및 메인 페이지 이동
// ----------------------------------------------------------------------------
if ($execResult) {
    // DB에서 계정이 삭제되었으므로 남아있는 로그인 세션 정보도 함께 제거
    unset($_SESSION["sessionId"]);
    unset($_SESSION["sessionName"]);
    echo "<script>
        alert('회원 탈퇴가 정상적으로 처리되었습니다. 그동안 이용해 주셔서 감사합니다.');
        location.href = './welcome.php';
    </script>";
} else {
    echo "<script>
        alert('회원 탈퇴 처리 중 오류가 발생했습니다.');
        history.back();
    </script>";
}
exit;
?>
