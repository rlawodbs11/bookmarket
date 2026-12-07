<?php
/**
 * ============================================================================
 * [파일 개요] dbconn.php - 데이터베이스 연결 및 공통 보안 헬퍼 함수 모듈
 * ============================================================================
 * 1. 파일의 역할:
 *    - 프로젝트 전체에서 공통으로 사용하는 MySQL(MariaDB) 데이터베이스 연결 객체($conn)를 생성합니다.
 *    - 웹 애플리케이션의 핵심 보안 위협(CSRF, XSS/악성 URL, 악성 파일 업로드/웹셸)을 방어하기 위한
 *      공통 보안 검증 함수들을 정의하여 다른 PHP 파일들에게 제공합니다.
 *
 * 2. 호출 흐름:
 *    - model.php, processLogin.php, processAddMember.php, updateMember.php 등
 *      DB 작업이나 보안 토큰 검증이 필요한 거의 모든 페이지 최상단에서 require / require_once로 호출됩니다.
 *
 * 3. 사용된 주요 기술 및 교수님 시연 핵심 포인트:
 *    - [UTF8MB4 인코딩]: 이모지(Emoji)를 포함한 모든 다국어 유니코드 문자가 깨지지 않도록 utf8mb4 적용
 *    - [CSRF 방어]: 암호학적으로 안전한 난수(random_bytes) 생성 및 타이밍 공격 방어 비교(hash_equals)
 *    - [URL 스킴 검증]: javascript: 등의 악성 스크립트 실행(XSS)을 막기 위해 http/https만 허용
 *    - [3단계 이미지 업로드 검증]: 용량 제한(5MB) -> 파일 확장자 화이트리스트 -> 실제 이미지 헤더(MIME) 검사로 웹셸(Web Shell) 업로드 원천 차단
 * ============================================================================
 */

// 한국 표준시(KST, UTC+9)로 기본 시간대 설정 (가입일시, 게시글 작성일시, 방문 기록 등의 시간을 정확히 기록하기 위함)
date_default_timezone_set("Asia/Seoul");
if (!headers_sent()) {
    @header_remove('X-Powered-By');
}

// ----------------------------------------------------------------------------
// [0] 보안 강화 세션 초기화 함수 (HttpOnly, SameSite, Secure 플래그 적용)
// ----------------------------------------------------------------------------
/**
 * [보안 세션 시작 함수] startSecureSession()
 * - 왜 필요한가? (교수님 단골 질문 포인트!)
 *   기본 session_start()는 HttpOnly 속성이 누락되어 XSS 공격 발생 시 자바스크립트(document.cookie)로
 *   PHPSESSID가 손쉽게 탈취될 수 있습니다. 본 함수는 세션 쿠키에 HttpOnly와 SameSite=Lax 플래그를 강제 적용하여
 *   세션 하이재킹(Session Hijacking) 및 교차 사이트 요청 위조(CSRF)를 1차적으로 원천 차단합니다.
 */
function startSecureSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        $isSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on';
        // 세션 쿠키 보안 매개변수 설정
        session_set_cookie_params([
            'lifetime' => 0,                 // 브라우저 종료 시 세션 만료
            'path'     => '/',               // 사이트 전역
            'domain'   => '',                // 현재 호스트
            'secure'   => $isSecure,         // HTTPS 접속 시에만 Secure 전송
            'httponly' => true,              // ★ 핵심: 자바스크립트(document.cookie)의 세션 ID 접근 차단 (XSS 방어)
            'samesite' => 'Lax'              // ★ 외부 사이트로부터의 무단 요청 시 세션 쿠키 전송 차단 (CSRF 방어)
        ]);
        // URL 매개변수를 통한 세션 전달 금지 (쿠키만 사용)
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        session_start();
    }
}

// dbconn.php가 로드될 때 안전한 세션을 기본적으로 시작
startSecureSession();

// ----------------------------------------------------------------------------
// [1] 데이터베이스 연결 설정 정보
// ----------------------------------------------------------------------------
// ※ 교수님 질문 포인트: 왜 'localhost' 대신 '127.0.0.1'을 사용했나요?
// -> Windows/XAMPP 환경에서 'localhost'를 쓰면 IPv6(::1)나 이름 해석(DNS Lookup) 과정을 거쳐 미세한 지연이 발생할 수 있으나,
//    IPv4 루프백 주소인 '127.0.0.1'을 직접 지정하면 TCP/IP로 즉시 빠르게 연결됩니다.
require_once __DIR__ . '/env.php';
$dbConfig = bm_get_db_config();
$db_host = $dbConfig['host'];       // DB 서버 호스트 주소 (환경변수/.env 우선, 로컬 IPv4 폴백)
$db_user = $dbConfig['user'];       // DB 접속 계정 아이디
$db_pass = $dbConfig['pass'];       // DB 접속 계정 비밀번호
$db_name = $dbConfig['name'];       // 사용할 데이터베이스 이름
$db_port = $dbConfig['port'];       // MySQL 기본 포트 번호

// mysqli 절차지향 방식으로 MySQL 데이터베이스 서버에 연결하여 연결 객체($conn) 생성
$conn = mysqli_connect($db_host, $db_user, $db_pass, $db_name, $db_port);

// DB 연결에 성공했을 경우 문자셋(Charset)을 utf8mb4로 설정
// ※ 왜 필요한가? 기본 utf8은 3바이트까지만 지원하여 4바이트 이모지 입력 시 DB 오류가 발생하지만, utf8mb4는 완벽 지원함
if ($conn) {
    mysqli_set_charset($conn, "utf8mb4");
}

/**
 * [보조 함수] PDO(PHP Data Objects) 방식 데이터베이스 연결 반환 함수
 * - 왜 필요한가? 기본적으로는 mysqli($conn)를 사용하지만, 추후 확장이나 객체지향적 트랜잭션/예외 처리가
 *   필요한 기능에서 유연하게 가져다 쓸 수 있도록 준비된 함수입니다.
 * - 어떻게 동작하는가? DSN 문자열로 연결을 생성하며, 에러 발생 시 예외(Exception)를 던지고
 *   조회 결과를 연관 배열(FETCH_ASSOC)로 가져오도록 옵션을 설정합니다.
 */
function getPDOConnection() {
    global $db_host, $db_user, $db_pass, $db_name, $db_port;
    try {
        $pdo = new PDO("mysql:host={$db_host};port={$db_port};dbname={$db_name};charset=utf8mb4", $db_user, $db_pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,          // SQL 오류 발생 시 PDOException 예외 발생
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC      // 컬럼명을 키(Key)로 하는 연관 배열 형태로 결과 반환
        ]);
        return $pdo;
    } catch (PDOException $e) {
        // 연결 실패 시 프로그램이 멈추지 않도록 null 반환
        return null;
    }
}

// ----------------------------------------------------------------------------
// [2] 공통 보안 헬퍼 함수 (시연 시 보안성 강조 포인트!)
// ----------------------------------------------------------------------------

/**
 * [보안 함수 1] CSRF(Cross-Site Request Forgery, 사이트 간 요청 위조) 토큰 생성 및 반환
 * - 왜 필요한가? (교수님 단골 질문!)
 *   사용자가 로그인한 상태에서 해커가 만든 악성 링크나 게시물을 클릭했을 때, 사용자의 의도와 무관하게
 *   회원정보 수정, 회원탈퇴, 도서 삭제 등의 요청이 서버로 전송되는 공격을 'CSRF 공격'이라고 합니다.
 *   이를 막기 위해 서버 세션에 비밀 난수(토큰)를 저장해 두고, 정상적인 폼(Form)에서 온 요청인지 확인합니다.
 * - 어떻게 동작하는가?
 *   random_bytes(32)로 예측 불가능한 32바이트 암호학적 난수를 만들고, bin2hex()로 64자리 16진수 문자열로 변환하여
 *   세션($_SESSION["csrf_token"])에 저장한 뒤 반환합니다.
 */
function getCsrfToken() {
    startSecureSession();
    // 세션에 발급된 CSRF 토큰이 없을 때만 새로 생성 (로그인 세션 동안 동일한 토큰 유지)
    if (empty($_SESSION["csrf_token"])) {
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
    }
    return $_SESSION["csrf_token"];
}

/**
 * [보안 함수 2] CSRF 토큰 검증 함수
 * - 왜 필요한가? 사용자가 폼(POST)이나 링크(GET)로 보낸 토큰이 서버 세션에 저장된 토큰과 일치하는지 검사합니다.
 * - 어떻게 동작하는가? (교수님 질문 포인트: 왜 일반 비교 연산자(===) 대신 hash_equals()를 썼나요?)
 *   일반 `===` 연산자는 첫 글자부터 비교하다가 틀리면 즉시 종료되므로, 응답 시간 차이를 분석해 토큰 값을 추측하는
 *   '타이밍 공격(Timing Attack)'에 취약할 수 있습니다. `hash_equals()`는 문자열 길이와 상관없이 항상 일정한 비교 시간을
 *   소요하므로 타이밍 공격을 완벽히 방어합니다.
 */
function verifyCsrfToken($token) {
    startSecureSession();
    // 세션 토큰이 없거나 전달받은 토큰이 비어 있으면 즉시 검증 실패(false) 반환
    if (empty($_SESSION["csrf_token"]) || empty($token)) {
        return false;
    }
    // 시간차 공격(Timing Attack)에 안전한 문자열 비교 수행
    return hash_equals($_SESSION["csrf_token"], (string)$token);
}

/**
 * [보안 함수 3] 외부 링크 URL 스킴(Scheme) 검증 및 정제 함수
 * - 왜 필요한가? 도서 구매 링크 등을 등록할 때 해커가 `javascript:alert(document.cookie)` 같은 악성 스크립트 주소(XSS)를
 *   입력하여 클릭한 사용자의 세션을 탈취하는 것을 방지하기 위해 필요합니다.
 * - 어떻게 동작하는가? 정규표현식(preg_match)으로 반드시 `http://` 또는 `https://`로 시작하는지 확인하고,
 *   PHP 내장 필터(FILTER_SANITIZE_URL)로 부적절한 특수문자를 제거합니다.
 */
function sanitizeHttpUrl($url) {
    $url = trim((string)$url);
    if ($url === "") {
        return "";
    }
    // 대소문자 구분 없이(/i) 시작(^)이 http:// 또는 https:// 인지 정규식 검사
    if (!preg_match('/^https?:\/\//i', $url)) {
        return "";
    }
    // URL에 허용되지 않는 불법 문자들을 제거하여 안전한 URL만 반환
    return filter_var($url, FILTER_SANITIZE_URL) ?: "";
}

/**
 * [보안 함수 4] 업로드된 이미지 파일 3중 보안 검증 함수
 * - 왜 필요한가? (교수님 단골 질문!)
 *   파일 업로드 기능에서 아무런 검증을 하지 않으면, 해커가 악성 PHP 코드(`.php` 웹셸)를 이미지 파일(`.jpg`)로 위장해
 *   서버에 업로드한 뒤 실행하여 서버 제어권을 탈취할 수 있습니다. 이를 막기 위해 3단계로 철저히 검증합니다.
 * - 어떻게 동작하는가?
 *   1단계: 파일 업로드 성공 여부 및 최대 파일 크기(5MB) 초과 여부 확인
 *   2단계: 파일명에서 확장자를 추출하여 허용된 이미지 확장자(jpg, jpeg, png, gif, webp)인지 확인 (화이트리스트 방식)
 *   3단계: 확장자만 바꾼 가짜 이미지를 걸러내기 위해 `getimagesize()`로 파일 내부 바이너리 헤더와 실제 MIME 타입을 검사
 */
function validateUploadedImage($file, &$errorMsg = "") {
    // 0. 파일 객체 존재 여부 및 PHP 업로드 에러 코드 확인 (UPLOAD_ERR_OK는 0으로 정상 업로드를 의미)
    if (!isset($file) || $file["error"] !== UPLOAD_ERR_OK) {
        $errorMsg = "파일 업로드 오류가 발생했습니다.";
        return false;
    }

    // 1. 용량 제한 검사 (5MB = 5 * 1024KB * 1024Bytes) - 대용량 파일 업로드로 인한 서버 디스크 고갈(DoS) 방지
    $maxSize = 5 * 1024 * 1024;
    if ($file["size"] > $maxSize) {
        $errorMsg = "[이미지 오류]\\n이미지 파일의 크기는 5MB 이하이어야 합니다.";
        return false;
    }

    // 2. 파일 확장자 화이트리스트 검사 (대소문자 우회를 막기 위해 strtolower로 소문자 변환 후 엄격 비교 true)
    $ext = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
    $allowedExtensions = ["jpg", "jpeg", "png", "gif", "webp"];
    if (!in_array($ext, $allowedExtensions, true)) {
        $errorMsg = "[이미지 오류]\\njpg, jpeg, png, gif, webp 형식의 이미지 파일만 업로드할 수 있습니다.";
        return false;
    }

    // 3. 실제 이미지 헤더 및 MIME 타입 검사 (웹셸 파일을 test.jpg로 이름만 바꿔 올리는 공격 완벽 차단)
    $imgInfo = @getimagesize($file["tmp_name"]);
    $allowedMimes = ["image/jpeg", "image/png", "image/gif", "image/webp"];
    if ($imgInfo === false || !in_array($imgInfo["mime"], $allowedMimes, true)) {
        $errorMsg = "[이미지 오류]\\n유효한 이미지 파일이 아닙니다.";
        return false;
    }

    // 모든 검증을 통과한 안전한 이미지 파일일 경우 true 반환
    return true;
}

/**
 * [보안/공통] Open Redirect 방어용 내부 PHP 경로 검증 헬퍼
 */
function sanitizeInternalRedirect(?string $raw, string $default = './welcome.php'): string {
    $val = trim((string)$raw);
    return preg_match('/^\.\/[a-zA-Z0-9_]+\.php(?:\?[a-zA-Z0-9_=&%\-\.]+)?$/', $val) ? $val : $default;
}

/**
 * [공통] 현재 세션 장바구니($_SESSION["cartlist"]) 총 수량 합산 반환
 */
function getSessionCartTotalCount(): int {
    $total = 0;
    if (isset($_SESSION["cartlist"]) && is_array($_SESSION["cartlist"])) {
        foreach ($_SESSION["cartlist"] as $item) {
            $total += max(1, (int)($item["quantity"] ?? 1));
        }
    }
    return $total;
}

/**
 * [보안] DB/IP 기반 무차별 대입(Brute-Force) 방어 테이블 보장 및 레이트 리밋 헬퍼
 */
function ensureRateLimitTable($conn): void {
    static $ensured = false;
    if ($ensured || !$conn) return;
    $ensured = true;
    @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS security_rate_limit (
        action_key VARCHAR(128) NOT NULL PRIMARY KEY,
        fail_count INT NOT NULL DEFAULT 0,
        lock_until INT NOT NULL DEFAULT 0,
        updated_at INT NOT NULL DEFAULT 0
    ) DEFAULT CHARSET=utf8mb4");
}

function bm_get_client_ip(): string {
    return substr(trim((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1')), 0, 45);
}

function bm_rate_limit_keys(string $scope, string $identifier): array {
    $ip = bm_get_client_ip();
    $cleanId = strtolower(trim($identifier));
    $keys = [
        ['key' => "{$scope}:ip:{$ip}", 'max' => 15]
    ];
    if ($cleanId !== '') {
        $acctKey = "{$scope}:acct:{$ip}:" . substr(hash('sha256', $cleanId), 0, 32);
        $keys[] = ['key' => $acctKey, 'max' => 5];
    }
    return $keys;
}

function checkRateLimit($conn, string $scope, string $identifier = ''): int {
    if (!$conn) return 0;
    ensureRateLimitTable($conn);
    $now = time();
    $maxLockUntil = 0;
    foreach (bm_rate_limit_keys($scope, $identifier) as $entry) {
        $stmt = mysqli_prepare($conn, "SELECT lock_until FROM security_rate_limit WHERE action_key = ? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $entry['key']);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $row = $res ? mysqli_fetch_assoc($res) : null;
            mysqli_stmt_close($stmt);
            if ($row && (int)$row['lock_until'] > $now) {
                $maxLockUntil = max($maxLockUntil, (int)$row['lock_until']);
            }
        }
    }
    return $maxLockUntil;
}

function recordRateLimitFailure($conn, string $scope, string $identifier = '', int $maxFails = 5, int $lockSeconds = 300): array {
    if (!$conn) return ['fail_count' => 1, 'lock_until' => 0];
    ensureRateLimitTable($conn);
    $now = time();
    $acctFailCount = 0;
    $maxLockUntil = 0;

    foreach (bm_rate_limit_keys($scope, $identifier) as $entry) {
        $limit = (strpos($entry['key'], ':ip:') !== false) ? max($maxFails * 3, 15) : $maxFails;
        $stmt = mysqli_prepare($conn, "SELECT fail_count, lock_until, updated_at FROM security_rate_limit WHERE action_key = ? LIMIT 1");
        $failCount = 0;
        $lockUntil = 0;
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $entry['key']);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($row = ($res ? mysqli_fetch_assoc($res) : null)) {
                $prevUpdated = (int)$row['updated_at'];
                $prevLock = (int)$row['lock_until'];
                // 이전 잠금이 이미 만료되었거나 30분 이상 지났으면 카운트 초기화
                if (($prevLock > 0 && $prevLock <= $now) || ($now - $prevUpdated > 1800)) {
                    $failCount = 0;
                } else {
                    $failCount = (int)$row['fail_count'];
                }
            }
            mysqli_stmt_close($stmt);
        }
        $failCount++;
        if ($failCount >= $limit) {
            $lockUntil = $now + $lockSeconds;
        }
        $up = mysqli_prepare($conn, "INSERT INTO security_rate_limit (action_key, fail_count, lock_until, updated_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE fail_count = VALUES(fail_count), lock_until = VALUES(lock_until), updated_at = VALUES(updated_at)");
        if ($up) {
            mysqli_stmt_bind_param($up, "siii", $entry['key'], $failCount, $lockUntil, $now);
            mysqli_stmt_execute($up);
            mysqli_stmt_close($up);
        }
        if (strpos($entry['key'], ':acct:') !== false) {
            $acctFailCount = $failCount;
        }
        if ($lockUntil > $maxLockUntil) {
            $maxLockUntil = $lockUntil;
        }
    }

    return ['fail_count' => $acctFailCount ?: 1, 'lock_until' => $maxLockUntil];
}

function clearRateLimit($conn, string $scope, string $identifier = ''): void {
    if (!$conn) return;
    ensureRateLimitTable($conn);
    foreach (bm_rate_limit_keys($scope, $identifier) as $entry) {
        if (strpos($entry['key'], ':ip:') !== false) continue; // 계정별 잠금/실패만 초기화
        $stmt = mysqli_prepare($conn, "DELETE FROM security_rate_limit WHERE action_key = ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $entry['key']);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }
}

/**
 * [보안] 챗봇 IP 기반 분당 요청 제한 (쿠키 삭제/세션 우회 LLM 자원 고갈 방어)
 * - 60초 윈도우 내 $maxPerMinute회 초과 시 false 반환
 */
function checkChatbotIpRateLimit($conn, int $maxPerMinute = 20): bool {
    if (!$conn) return true;
    ensureRateLimitTable($conn);
    $ip = bm_get_client_ip();
    $key = "chatbot:ip:{$ip}";
    $now = time();

    $count = 0;
    $windowStart = $now;
    $stmt = mysqli_prepare($conn, "SELECT fail_count, updated_at FROM security_rate_limit WHERE action_key = ? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "s", $key);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($row = ($res ? mysqli_fetch_assoc($res) : null)) {
            $prevAt = (int)$row['updated_at'];
            if ($now - $prevAt < 60) {
                $count = (int)$row['fail_count'];
                $windowStart = $prevAt;
            }
        }
        mysqli_stmt_close($stmt);
    }

    if ($count >= $maxPerMinute) {
        return false;
    }

    $newCount = $count + 1;
    $up = mysqli_prepare($conn, "INSERT INTO security_rate_limit (action_key, fail_count, lock_until, updated_at) VALUES (?, ?, 0, ?) ON DUPLICATE KEY UPDATE fail_count = VALUES(fail_count), updated_at = VALUES(updated_at)");
    if ($up) {
        mysqli_stmt_bind_param($up, "sii", $key, $newCount, $windowStart);
        mysqli_stmt_execute($up);
        mysqli_stmt_close($up);
    }
    return true;
}

/**
 * [기능 1] 찜하기(위시리스트) 테이블 자동 보장 및 조회 헬퍼
 */
function ensureWishlistTable($conn): void {
    static $done = false;
    if ($done || !$conn) return;
    @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS wishlist (
        w_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        member_id VARCHAR(50) NOT NULL,
        b_id VARCHAR(50) NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_member_book (member_id, b_id),
        INDEX idx_wishlist_member (member_id)
    ) DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function getUserWishlistIds($conn, string $memberId): array {
    $map = [];
    if (!$conn || $memberId === '') return $map;
    ensureWishlistTable($conn);
    $stmt = mysqli_prepare($conn, "SELECT b_id FROM wishlist WHERE member_id = ?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "s", $memberId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $map[(string)$row['b_id']] = true;
            }
        }
        mysqli_stmt_close($stmt);
    }
    return $map;
}

/**
 * [기능 2] 최근 본 도서 기록 (세션 + HttpOnly 쿠키, 최대 5권)
 */
function recordRecentBook(string $bookId): void {
    $bookId = trim($bookId);
    if ($bookId === '' || !preg_match('/^[a-zA-Z0-9_\-]+$/', $bookId)) return;

    $list = [];
    if (!empty($_SESSION['recent_books']) && is_array($_SESSION['recent_books'])) {
        $list = $_SESSION['recent_books'];
    } elseif (!empty($_COOKIE['bm_recent_books'])) {
        $list = array_filter(explode(',', (string)$_COOKIE['bm_recent_books']));
    }

    $cleaned = [$bookId];
    foreach ($list as $item) {
        $item = trim((string)$item);
        if ($item !== '' && $item !== $bookId && preg_match('/^[a-zA-Z0-9_\-]+$/', $item)) {
            $cleaned[] = $item;
        }
        if (count($cleaned) >= 5) break;
    }

    $_SESSION['recent_books'] = $cleaned;
    if (!headers_sent()) {
        @setcookie('bm_recent_books', implode(',', $cleaned), [
            'expires' => time() + (7 * 86400),
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    }
}

function getRecentBooks($conn, int $limit = 5): array {
    if (!$conn) return [];
    $ids = [];
    if (!empty($_SESSION['recent_books']) && is_array($_SESSION['recent_books'])) {
        $ids = $_SESSION['recent_books'];
    } elseif (!empty($_COOKIE['bm_recent_books'])) {
        $ids = array_filter(explode(',', (string)$_COOKIE['bm_recent_books']));
    }

    $validIds = [];
    foreach ($ids as $bid) {
        $bid = trim((string)$bid);
        if ($bid !== '' && preg_match('/^[a-zA-Z0-9_\-]+$/', $bid) && !in_array($bid, $validIds, true)) {
            $validIds[] = $bid;
        }
        if (count($validIds) >= $limit) break;
    }
    if (empty($validIds)) return [];

    $placeholders = implode(',', array_fill(0, count($validIds), '?'));
    $types = str_repeat('s', count($validIds));
    $sql = "SELECT b_id, b_name, b_author, b_category, b_unitPrice, b_unitsInStock, b_fileName FROM book WHERE b_id IN ({$placeholders})";
    $byId = [];
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, $types, ...$validIds);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $byId[(string)$row['b_id']] = $row;
            }
        }
        mysqli_stmt_close($stmt);
    }

    $ordered = [];
    foreach ($validIds as $bid) {
        if (isset($byId[$bid])) $ordered[] = $byId[$bid];
    }
    return $ordered;
}
?>
