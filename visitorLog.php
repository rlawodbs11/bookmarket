<?php
/**
 * ============================================================================
 * [파일 개요] visitorLog.php - 방문자 접속 환경(IP, 브라우저, OS) 수집 및 로그 기록 모듈
 * ============================================================================
 * 1. 역할:
 *    - 주요 페이지(`welcome.php`, `books.php`, `boardList.php` 등) 상단에 `require_once`로 포함되어,
 *      사이트를 방문하는 사용자의 접속 환경을 분석하고 `visitor_log` 테이블에 실시간으로 기록합니다.
 *    - 수집된 데이터는 관리자 대시보드(`adminVisitors.php`)의 통계 차트 및 로그 분석에 활용됩니다.
 *
 * 2. 동작 흐름:
 *    - 한국 표준시(`Asia/Seoul`) 타임존 설정 및 세션/DB 연결 확인
 *    - `$_SESSION['last_logged_page']`를 통해 동일 페이지 연속 새로고침(F5 또는 자동 갱신) 시 중복 기록 방지
 *    - 클라이언트 IP(`REMOTE_ADDR`), User-Agent(`HTTP_USER_AGENT`), 유입 경로(`HTTP_REFERER`) 추출
 *    - `detectBrowser()`와 `detectOS()` 함수로 User-Agent 문자열을 파싱하여 브라우저 및 운영체제 판별
 *    - Prepared Statement를 사용해 `visitor_log` 테이블에 INSERT 수행
 *
 * 3. 핵심 기술 및 교수님 시연 질문 포인트:
 *    - [질문 포인트 1] 왜 `detectBrowser()`에서 Edge/Opera를 Chrome보다 먼저 검사하고, Chrome을 Safari보다 먼저 검사하나요?
 *      * 모던 브라우저의 `HTTP_USER_AGENT` 문자열은 하위 호환성을 위해 여러 엔진 이름을 동시에 포함합니다.
 *      * 예: Edge 브라우저의 User-Agent에는 `"Mozilla/5.0 ... Chrome/... Safari/... Edg/..."`가 모두 들어 있습니다.
 *      * 예: Chrome 브라우저의 User-Agent에는 `"Mozilla/5.0 ... Chrome/... Safari/..."`가 들어 있습니다.
 *      * 따라서 구체적인 파생 브라우저(`Edg` -> `OPR/Opera` -> `Chrome`)를 먼저 검사해야 `Chrome`이나 `Safari`로 오판별되지 않습니다!
 *        (만약 정규식 `preg_match('/Edg/i', $userAgent)` 등으로 구현하더라도 동일한 우선순위 규칙이 적용됩니다.)
 *    - [질문 포인트 2] 왜 `HTTP_X_FORWARDED_FOR` 대신 `REMOTE_ADDR`와 `filter_var`를 사용했나요?
 *      * HTTP 헤더(`X-Forwarded-For`)는 클라이언트가 임의로 조작(IP 스푸핑)할 수 있으므로,
 *        TCP/IP 소켓 연결에서 직접 얻는 `$_SERVER['REMOTE_ADDR']`를 사용하고 `FILTER_VALIDATE_IP`로 형식을 검증합니다.
 * ============================================================================
 */

// visitorLog.php - 방문자 정보 수집 및 기록
// 방문 시각(visit_time)을 정확히 한국 시간으로 기록하기 위해 타임존을 설정합니다.
date_default_timezone_set("Asia/Seoul");
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once "./dbconn.php";

/**
 * [브라우저 판별 함수] $_SERVER['HTTP_USER_AGENT'] 문자열을 분석하여 브라우저 종류를 반환합니다.
 * - 핵심 원리 (탐색 우선순위):
 *   1) Chromium 기반인 Edge('Edg')와 Opera('OPR', 'Opera')는 문자열 내에 'Chrome'과 'Safari'를 모두 포함하므로 최우선 검사
 *   2) Chrome은 문자열 내에 'Safari'(WebKit 계열 호환)를 포함하므로 'Safari'보다 먼저 검사
 *   3) IE 11은 'MSIE' 대신 렌더링 엔진명인 'Trident'만 포함하므로 두 키워드를 OR(||) 조건으로 함께 검사
 */
function detectBrowser($userAgent) {
    if (strpos($userAgent, 'Edg') !== false) return 'Edge';
    if (strpos($userAgent, 'OPR') !== false || strpos($userAgent, 'Opera') !== false) return 'Opera';
    if (strpos($userAgent, 'Chrome') !== false) return 'Chrome';
    if (strpos($userAgent, 'Firefox') !== false) return 'Firefox';
    if (strpos($userAgent, 'Safari') !== false) return 'Safari';
    if (strpos($userAgent, 'MSIE') !== false || strpos($userAgent, 'Trident') !== false) return 'IE';
    return '기타';
}

/**
 * [운영체제(OS) 판별 함수] $_SERVER['HTTP_USER_AGENT'] 문자열에서 OS 커널 버전 및 기기 식별자를 분석합니다.
 * - 핵심 원리 (탐색 우선순위):
 *   1) Windows 계열은 내부 NT 커널 버전으로 세분화 ('Windows NT 10' = Win 10/11, 'NT 6.3' = Win 8.1, 'NT 6.1' = Win 7)
 *   2) Android의 User-Agent에는 'Linux; Android ...'처럼 'Linux'가 함께 포함되므로 반드시 'Android'를 'Linux'보다 먼저 검사!
 *   3) iPhone/iPad의 User-Agent에는 'like Mac OS X'가 포함될 수 있으나, 데스크톱 Mac과 구분하기 위해 모바일/데스크톱 키워드를 매칭
 */
function detectOS($userAgent) {
    if (strpos($userAgent, 'Windows NT 10') !== false) return 'Windows 10/11';
    if (strpos($userAgent, 'Windows NT 6.3') !== false) return 'Windows 8.1';
    if (strpos($userAgent, 'Windows NT 6.1') !== false) return 'Windows 7';
    if (strpos($userAgent, 'Windows') !== false) return 'Windows';
    if (strpos($userAgent, 'Mac OS X') !== false) return 'Mac OS X';
    if (strpos($userAgent, 'Android') !== false) return 'Android';
    if (strpos($userAgent, 'iPhone') !== false || strpos($userAgent, 'iPad') !== false) return 'iOS';
    if (strpos($userAgent, 'Linux') !== false) return 'Linux';
    return '기타';
}

/**
 * [방문자 로그 DB 기록 함수]
 * - 현재 요청의 메타데이터를 정제하여 `visitor_log` 테이블에 저장합니다.
 */
function logVisitor() {
    global $conn;
    // DB 연결이 유효하지 않은 경우 본문 페이지 렌더링에 지장을 주지 않도록 조용히 종료합니다.
    if (!$conn) return;

    // 현재 사용자가 요청한 URI 경로 (예: /BookMarket/books.php)
    $page = $_SERVER['REQUEST_URI'] ?? '';

    // 동일 페이지 연속 새로고침(예: welcome.php 5초 자동 갱신)으로 인한 로그 폭증 방지
    // 직전에 기록한 페이지와 현재 페이지가 같으면 중복 INSERT를 건너뜁니다.
    if (isset($_SESSION['last_logged_page']) && $_SESSION['last_logged_page'] === $page) {
        return;
    }
    $_SESSION['last_logged_page'] = $page;

    // IP 스푸핑 방지를 위해 REMOTE_ADDR를 기본으로 사용하고 유효성 검증 수행
    $rawIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $ip = filter_var($rawIp, FILTER_VALIDATE_IP) ? $rawIp : 'unknown';

    // DB 컬럼 길이 제한(VARCHAR 크기)을 초과하지 않도록 substr()로 문자열 길이를 안전하게 자릅니다.
    $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);
    $referer = substr($_SERVER['HTTP_REFERER'] ?? '', 0, 200);
    // [보안 패치: High-04] 세션 하이재킹 방어: DB 유출 시 공격자가 활성 세션을 탈취하지 못하도록
    // 원본 세션 ID 대신 SHA-256 해시값(앞 40자리)을 비식별화하여 저장
    $sessionId = substr(hash('sha256', session_id()), 0, 40);
    // 로그인한 회원인 경우 회원 ID를 기록하고, 비로그인 방문자는 빈 문자열('')로 기록합니다.
    $memberId = substr($_SESSION['sessionId'] ?? '', 0, 20);
    $visitTime = date('Y/m/d H:i:s');
    $shortPage = substr($page, 0, 200);

    // User-Agent 문자열로부터 브라우저와 OS 이름을 추출합니다.
    $browser = detectBrowser($userAgent);
    $os = detectOS($userAgent);

    // Prepared Statement로 방문자 로그 저장 (@ 연산자로 혹시 모를 로그 테이블 오류가 메인 화면을 깨뜨리지 않게 보호)
    $stmt = @mysqli_prepare($conn, "INSERT INTO visitor_log (ip, user_agent, browser, os, page, referer, session_id, member_id, visit_time) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "sssssssss", $ip, $userAgent, $browser, $os, $shortPage, $referer, $sessionId, $memberId, $visitTime);
        @mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

// 이 파일이 include/require 될 때 즉시 방문자 로깅 함수를 실행합니다.
logVisitor();
?>


