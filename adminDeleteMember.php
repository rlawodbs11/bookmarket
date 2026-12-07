<?php
/**
 * ============================================================================
 * [파일명] adminDeleteMember.php
 * [역  할] 관리자가 특정 회원을 강제 탈퇴(삭제) 처리하는 백엔드 스크립트
 * [호출원] adminMembers.php 에서 '탈퇴 처리' 버튼 클릭 시 GET 방식으로 호출됨
 *          (예: adminDeleteMember.php?id=hong&token=...)
 *
 * [교수님 질문 대비 핵심 보안 포인트]
 * 1. 관리자 세션 검증: URL을 직접 입력해 접근하더라도 $_SESSION['sessionId']가
 *    'admin'이 아니면 즉시 차단합니다.
 * 2. CSRF(사이트 간 요청 위조) 토큰 검증: 외부 피싱 링크를 통한 강제 회원 삭제를
 *    방지하기 위해 세션에 발급된 토큰과 GET 파라미터 토큰을 비교합니다.
 * 3. 최고 관리자 계정 보호: 'admin' 계정 자체는 실수로라도 삭제할 수 없도록 막습니다.
 * 4. SQL Injection 방어: mysqli_prepare()와 mysqli_stmt_bind_param()을 사용한
 *    Prepared Statement 방식으로 안전하게 SELECT 및 DELETE 쿼리를 수행합니다.
 * ============================================================================
 */

// 데이터베이스 연결 및 보안 헬퍼 함수(verifyCsrfToken 등) 로드
require_once "./dbconn.php";

// [보안 1단계] 관리자 권한 확인: 비로그인 상태이거나 아이디가 'admin'이 아니면 로그인 페이지로 이동
if (!isset($_SESSION['sessionId']) || $_SESSION['sessionId'] !== 'admin') {
    echo "<script>alert('관리자만 접근 가능합니다.'); location.href='login.php';</script>";
    exit;
}

// [보안 2단계] POST 요청 및 CSRF 토큰 검증
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? $_POST['token'] ?? '')) {
    echo "<script>alert('유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.'); location.href='adminMembers.php';</script>";
    exit;
}

// 삭제할 대상 회원의 아이디를 POST 파라미터에서 추출하고 앞뒤 공백을 제거
$id = isset($_POST['id']) ? trim($_POST['id']) : '';

// 아이디가 비어있는 경우 예외 처리
if (empty($id)) {
    echo "<script>alert('삭제할 회원 ID가 없습니다.'); location.href='adminMembers.php';</script>";
    exit;
}

// [보안 3단계] 최고 관리자('admin') 계정 자체 삭제 방지
if ($id === 'admin') {
    echo "<script>alert('관리자 계정은 삭제할 수 없습니다.'); location.href='adminMembers.php';</script>";
    exit;
}

// [DB 처리 1단계] 삭제 대상 회원이 실제로 member 테이블에 존재하는지 확인 (Prepared Statement)
$checkStmt = mysqli_prepare($conn, "SELECT id FROM member WHERE id = ?");
mysqli_stmt_bind_param($checkStmt, "s", $id); // "s": 문자열(String) 타입으로 바인딩
mysqli_stmt_execute($checkStmt);
mysqli_stmt_store_result($checkStmt); // 결과 행 수를 세기 위해 결과를 메모리에 버퍼링

// 조회된 행의 개수가 0개이면 존재하지 않는 회원임
if (mysqli_stmt_num_rows($checkStmt) === 0) {
    mysqli_stmt_close($checkStmt);
    echo "<script>alert('존재하지 않는 회원입니다.'); location.href='adminMembers.php';</script>";
    exit;
}
mysqli_stmt_close($checkStmt);

// [DB 처리 2단계] member 테이블에서 해당 회원 레코드 삭제 (Prepared Statement)
$delStmt = mysqli_prepare($conn, "DELETE FROM member WHERE id = ?");
mysqli_stmt_bind_param($delStmt, "s", $id);
$result = mysqli_stmt_execute($delStmt);
mysqli_stmt_close($delStmt);

// 삭제 성공 여부에 따라 알림창을 띄우고 회원 관리 목록(adminMembers.php)으로 복귀
if ($result) {
    echo "<script>alert('회원이 탈퇴처리 되었습니다.'); location.href='adminMembers.php';</script>";
} else {
    echo "<script>alert('회원 삭제 처리 중 오류가 발생했습니다.'); location.href='adminMembers.php';</script>";
}
exit;
?>
