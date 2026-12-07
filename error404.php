<?php
/**
 * ============================================================================
 * [파일 개요] error404.php - 404 Not Found 웹 페이지 부재 예외 처리 및 메인 리다이렉트
 * ============================================================================
 * 1. 역할:
 *    - 사용자가 오타나 잘못된 링크로 존재하지 않는 웹 페이지(URL)를 요청했을 때
 *      아파치 기본 404 에러 화면 대신 호출됩니다.
 *    - 잘못 요청된 URI를 확인하고 메인 페이지(`welcome.php`)로 안전하게 자동 리다이렉트합니다.
 *
 * 2. 보안 및 UX 가치 (교수님 단골 질문!):
 *    - [CWE-209 서버 정보 유출 방어]:
 *      기본 아파치 404 화면에는 웹 서버 소프트웨어 종류(Apache/XAMPP), 버전, OpenSSL 버전,
 *      OS 환경 및 포트 번호가 그대로 노출되어 해커의 사전 정보 수집(Reconnaissance)에 악용됩니다.
 *      전용 404 핸들러를 통해 서버 메타데이터 노출을 원천 차단합니다.
 *    - [사용자 이탈(Bounce Rate) 방지 및 UX 향상]:
 *      에러 페이지에서 멈추지 않고 알림 파라미터(`?msg=not_found`)와 함께 쇼핑몰 메인으로
 *      자연스럽게 복귀시켜 구매 전환율과 서비스 완성도를 높입니다.
 * ============================================================================
 */

// 세션 시작
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 요청된 잘못된 URI 경로 확인 및 현재 앱 루트 기준 동적 welcome.php 경로 계산
$requestedUri = $_SERVER['REQUEST_URI'] ?? '';
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
$welcomeUrl = ($basePath === '' ? '' : $basePath) . '/welcome.php';
$welcomeUrlEscaped = htmlspecialchars($welcomeUrl, ENT_QUOTES, 'UTF-8');

// 1. AJAX/Fetch 비동기 요청일 경우 JSON 형식으로 404 및 리다이렉트 정보 반환
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'error' => 404,
        'message' => '요청하신 웹 리소스를 찾을 수 없습니다.',
        'requested_url' => $requestedUri,
        'redirect' => $welcomeUrl
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 2. 브라우저 일반 웹 요청 시: 군더더기 없이 즉시 메인 홈(welcome.php)으로 302 리다이렉트
if (!headers_sent()) {
    header("Location: " . $welcomeUrl);
    exit;
}
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta http-equiv="refresh" content="0; url=<?php echo $welcomeUrlEscaped; ?>">
    <title>페이지 이동 중 - BookMarket</title>
    <script>
        // 헤더 전송 이후 대체 자바스크립트 즉시 리다이렉트
        window.location.replace(<?php echo json_encode($welcomeUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>);
    </script>
</head>
<body style="font-family: sans-serif; text-align: center; padding-top: 50px;">
    <h3>메인 페이지로 이동 중입니다...</h3>
    <p><a href="<?php echo $welcomeUrlEscaped; ?>">메인 페이지로 바로가기</a></p>
</body>
</html>
