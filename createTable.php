<?php
/**
 * ============================================================================
 * [파일 개요] createTable.php - 데이터베이스 및 전체 테이블 자동 구축(초기화) 스크립트
 * ============================================================================
 * 1. 파일의 역할:
 *    - 프로젝트 실행에 필요한 데이터베이스(BookMarketDB)와 핵심 4개 테이블(book, member, board, visitor_log)을
 *      한 번의 접속만으로 자동 생성(DDL 실행)하고, 초기 시연용 샘플 데이터(도서 3권, 관리자 계정, 환영 게시글)를
 *      중복 없이 안전하게 입력(Seeding)해 주는 설치/초기화 파일입니다.
 *
 * 2. 호출 흐름:
 *    - 프로젝트를 새 PC(또는 교수님 시연 PC)에 옮긴 후 브라우저에서 `/createTable.php`에 최초 1회 접속하거나,
 *      관리자 페이지 등에서 DB 초기화가 필요할 때 호출됩니다.
 *
 * 3. 사용된 주요 기술 및 교수님 시연 핵심 포인트:
 *    - [멱등성(Idempotency) 보장]: `CREATE DATABASE/TABLE IF NOT EXISTS` 구문과 데이터 존재 여부 사전 조회(SELECT)를
 *      통해 페이지를 여러 번 새로고침해도 에러나 중복 데이터 없이 안전하게 동작합니다.
 *    - [관리자 비밀번호 해시 암호화]: 초기 `admin` 계정의 비밀번호(`1234`)를 평문이 아닌 `password_hash()`(Bcrypt)로
 *      암호화하여 저장하며, 만약 기존 DB에 평문으로 들어있다면 자동으로 해시로 업그레이드합니다.
 * ============================================================================
 */

// 상단 메뉴(menu.php)에서 로그인 세션을 참조하므로 세션이 없으면 시작
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ----------------------------------------------------------------------------
// [0] MySQL 서버 초기 접속 (데이터베이스가 아직 없을 수 있으므로 DB명 없이 서버에만 먼저 접속)
// ----------------------------------------------------------------------------
require_once __DIR__ . '/env.php';
$dbConfig = bm_get_db_config();
$db_host = $dbConfig['host'];
$db_user = $dbConfig['user'];
$db_pass = $dbConfig['pass'];
$db_name = $dbConfig['name'];
$db_port = $dbConfig['port'];

if (!preg_match('/^[a-zA-Z0-9_]+$/', $db_name)) {
    die("잘못된 데이터베이스 이름입니다: " . htmlspecialchars($db_name, ENT_QUOTES, 'UTF-8'));
}

// ----------------------------------------------------------------------------
// [보안 접근 제어: High-05] DB 구축/초기화 스크립트 무단 호출 방어
// ----------------------------------------------------------------------------
// 1) CLI 환경(터미널)에서의 실행은 항상 허용 (개발자/서버 관리자 작업)
// 2) 최초 설치 환경(BookMarketDB 또는 member 테이블 내 admin 계정이 아직 없는 상태)은 허용
// 3) 이미 구축이 완료된 이후에는 웹 브라우저에서 'admin' 관리자 세션이 있어야만 접근 가능하도록 차단
$isCli = (php_sapi_name() === 'cli');
if (!$isCli) {
    $tempConn = @mysqli_connect($db_host, $db_user, $db_pass, $db_name, $db_port);
    if ($tempConn) {
        $adminCheck = @mysqli_query($tempConn, "SELECT id FROM member WHERE id = 'admin'");
        if ($adminCheck && mysqli_num_rows($adminCheck) > 0) {
            // 이미 사이트가 구축되어 운영 중인 상태: 관리자 세션 체크
            $currentSessionId = $_SESSION['sessionId'] ?? '';
            if ($currentSessionId !== 'admin') {
                http_response_code(403);
                mysqli_close($tempConn);
                die("
                <!doctype html>
                <html lang='ko'>
                <head>
                    <meta charset='utf-8'>
                    <title>접근 제한 - 403 Forbidden</title>
                    <link href='./css/bootstrap.min.css' rel='stylesheet'>
                </head>
                <body class='bg-light d-flex align-items-center' style='min-height: 100vh;'>
                    <div class='container' style='max-width: 580px;'>
                        <div class='card shadow-sm border-danger p-4 text-center'>
                            <h3 class='text-danger fw-bold mb-3'>🔒 DB 초기화 접근 제한 (403 Forbidden)</h3>
                            <p class='text-secondary mb-3'>
                                시스템 보안을 위해 데이터베이스 구축 및 초기화 스크립트는 <strong>관리자(admin) 로그인</strong> 상태이거나 <strong>서버 CLI 콘솔</strong>에서만 재실행할 수 있습니다.
                            </p>
                            <div class='d-flex justify-content-center gap-2 mt-2'>
                                <a href='./login.php' class='btn btn-primary btn-sm px-3'>관리자 로그인</a>
                                <a href='./welcome.php' class='btn btn-outline-secondary btn-sm px-3'>메인 홈으로 이동</a>
                            </div>
                        </div>
                    </div>
                </body>
                </html>
                ");
            }
        }
        mysqli_close($tempConn);
    }
}

// ※ 왜 dbconn.php를 바로 쓰지 않고 직접 연결하나요?
// -> dbconn.php는 'BookMarketDB'가 이미 존재한다고 가정하고 연결하지만, 이 파일은 DB 자체가 아예 없는
//    최초 상태에서 DB를 새로 만들어야 하므로 DB 이름 없이 MySQL 서버 자체에 먼저 연결합니다.
$conn = mysqli_connect($db_host, $db_user, $db_pass, "", $db_port);
if (!$conn) {
    die("MySQL 서버 연결 실패: " . mysqli_connect_error());
}
// 한글 및 이모지 깨짐 방지를 위해 utf8mb4 문자셋 설정
mysqli_set_charset($conn, "utf8mb4");

// ----------------------------------------------------------------------------
// [1] 데이터베이스(BookMarketDB) 생성 및 선택
// ----------------------------------------------------------------------------
// IF NOT EXISTS: 이미 데이터베이스가 존재하면 에러를 내지 않고 건너뜀
$sql_db = "CREATE DATABASE IF NOT EXISTS `{$db_name}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
mysqli_query($conn, $sql_db);
// 방금 생성(또는 확인)한 DB를 작업 데이터베이스로 선택 (SQL의 USE 와 동일)
mysqli_select_db($conn, $db_name);

// ----------------------------------------------------------------------------
// [2] 도서 관리 테이블 (book) 생성
// ----------------------------------------------------------------------------
// 도서 고유코드(b_id)를 기본키(PRIMARY KEY)로 사용하여 중복 도서 등록을 방지하고 빠른 검색을 지원함
$sql_table_book = "CREATE TABLE IF NOT EXISTS book (
    b_id VARCHAR(20) NOT NULL PRIMARY KEY,          -- 도서 고유 코드 (예: ISBN1234)
    b_name VARCHAR(100) NOT NULL,                   -- 도서명
    b_unitPrice INT NOT NULL,                       -- 가격 (정수형)
    b_author VARCHAR(50) NOT NULL,                  -- 저자명
    b_description TEXT,                             -- 도서 상세 설명 (긴 텍스트)
    b_category VARCHAR(50),                         -- 분류/카테고리 (예: IT모바일)
    b_unitsInStock INT DEFAULT 0,                   -- 재고 수량 (기본값 0)
    b_releaseDate VARCHAR(20),                      -- 출판일
    b_condition VARCHAR(20),                        -- 도서 상태 (N:신규, O:중고, E:E-Book)
    b_fileName VARCHAR(100),                        -- 업로드된 표지 이미지 파일명
    b_link VARCHAR(255)                             -- 외부 구매 사이트(YES24 등) 링크 URL
) DEFAULT CHARSET=utf8mb4";
mysqli_query($conn, $sql_table_book);

// ----------------------------------------------------------------------------
// [3] 회원 관리 테이블 (member) 생성
// ----------------------------------------------------------------------------
// ※ 교수님 질문 포인트: 왜 password 컬럼 길이를 VARCHAR(255)로 크게 잡았나요?
// -> PHP의 password_hash()로 암호화된 Bcrypt 해시 문자열은 기본적으로 60자이며, 향후 알고리즘 업그레이드 시
//    더 길어질 수 있으므로 PHP 공식 매뉴얼 권장사항인 VARCHAR(255)로 설계했습니다.
$sql_table_member = "CREATE TABLE IF NOT EXISTS member (
    id VARCHAR(20) NOT NULL PRIMARY KEY,            -- 회원 아이디 (기본키)
    password VARCHAR(255) NOT NULL,                 -- 단방향 해시 암호화된 비밀번호
    name VARCHAR(50) NOT NULL,                      -- 회원 성명
    gender VARCHAR(10),                             -- 성별 (남/여)
    birth VARCHAR(20),                              -- 생년월일
    mail VARCHAR(50),                               -- 이메일 주소
    phone VARCHAR(20),                              -- 전화번호
    address VARCHAR(100),                           -- 집 주소
    regist_day VARCHAR(30)                          -- 가입 일시
) DEFAULT CHARSET=utf8mb4";
mysqli_query($conn, $sql_table_member);

// ----------------------------------------------------------------------------
// [4] 게시판 테이블 (board) 생성
// ----------------------------------------------------------------------------
// 게시글 번호(num)에 AUTO_INCREMENT를 적용하여 글이 작성될 때마다 1씩 자동 증가하도록 설계함
$sql_table_board = "CREATE TABLE IF NOT EXISTS board (
    num INT NOT NULL AUTO_INCREMENT PRIMARY KEY,    -- 게시글 고유 번호 (자동 증가 기본키)
    id VARCHAR(20) NOT NULL,                        -- 작성자 회원 아이디
    name VARCHAR(50) NOT NULL,                      -- 작성자 이름
    subject VARCHAR(100) NOT NULL,                  -- 게시글 제목
    content TEXT NOT NULL,                          -- 게시글 본문 내용
    regist_day VARCHAR(30),                         -- 작성 일시
    hit INT DEFAULT 0,                              -- 조회수 (기본값 0)
    ip VARCHAR(30)                                  -- 작성자 IP 주소
) DEFAULT CHARSET=utf8mb4";
mysqli_query($conn, $sql_table_board);

// ----------------------------------------------------------------------------
// [5] 방문자 로그 테이블 (visitor_log) 생성
// ----------------------------------------------------------------------------
// 관리자 대시보드(admin.php)에서 방문자 통계, 브라우저/OS 점유율 등을 분석하기 위한 로그 테이블
$sql_table_visitor_log = "CREATE TABLE IF NOT EXISTS visitor_log (
    num INT NOT NULL AUTO_INCREMENT PRIMARY KEY,    -- 로그 고유 번호 (자동 증가 기본키)
    ip VARCHAR(50),                                 -- 방문자 IP 주소
    user_agent TEXT,                                -- 브라우저 원본 User-Agent 문자열
    browser VARCHAR(50),                            -- 분석된 브라우저 종류 (Chrome, Edge 등)
    os VARCHAR(50),                                 -- 분석된 운영체제 종류 (Windows, Mac 등)
    page VARCHAR(200),                              -- 접속한 페이지 경로
    referer VARCHAR(200),                           -- 유입 경로 (이전 페이지 URL)
    session_id VARCHAR(64),                         -- 중복 방문 식별용 세션 ID (보안 SHA-256 해시값 저장)
    member_id VARCHAR(20),                          -- 로그인한 회원일 경우 회원 ID
    visit_time VARCHAR(30)                          -- 방문 일시
) DEFAULT CHARSET=utf8mb4";
mysqli_query($conn, $sql_table_visitor_log);

// ----------------------------------------------------------------------------
// [6] 도서 쇼핑몰 Q&A(질문과 답변) 테이블 (qna) 생성
// ----------------------------------------------------------------------------
// 상품별 문의 및 쇼핑몰 일반 문의를 관리하고 관리자 답변을 연동하는 Q&A 테이블
$sql_table_qna = "CREATE TABLE IF NOT EXISTS qna (
    q_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,   -- Q&A 고유 일련번호 (기본키)
    b_id VARCHAR(20) DEFAULT NULL,                  -- 관련 도서 코드 (NULL이면 일반 쇼핑몰 문의)
    b_name VARCHAR(100) DEFAULT NULL,               -- 관련 도서명 (조회 최적화용)
    id VARCHAR(20) NOT NULL,                        -- 작성자 회원 아이디
    name VARCHAR(50) NOT NULL,                      -- 작성자 성명
    title VARCHAR(150) NOT NULL,                    -- 질문 제목
    content TEXT NOT NULL,                          -- 질문 상세 본문
    is_secret CHAR(1) DEFAULT 'N',                  -- 비밀글 여부 ('Y': 작성자 본인 및 관리자만 열람, 'N': 공개)
    status VARCHAR(20) DEFAULT '대기중',             -- 답변 상태 ('대기중' 또는 '답변완료')
    answer TEXT DEFAULT NULL,                       -- 관리자 답변 본문
    answer_admin VARCHAR(50) DEFAULT NULL,          -- 답변 작성 관리자 성명/아이디
    answer_day VARCHAR(30) DEFAULT NULL,            -- 답변 등록/수정 일시
    regist_day VARCHAR(30) NOT NULL,                -- 질문 등록 일시
    ip VARCHAR(50) DEFAULT NULL                     -- 작성자 IP 주소
) DEFAULT CHARSET=utf8mb4";
mysqli_query($conn, $sql_table_qna);

// ----------------------------------------------------------------------------
// [7] 주문 마스터 테이블 (orders) 생성
// ----------------------------------------------------------------------------
// 고객이 주문 완료 시 배송지 정보 및 결제 총액, 주문 진행 상태를 영구 보존하는 테이블
$sql_table_orders = "CREATE TABLE IF NOT EXISTS orders (
    order_id VARCHAR(50) NOT NULL PRIMARY KEY,      -- 고유 주문번호 (예: BM20261104-A1B2C3)
    member_id VARCHAR(20) DEFAULT NULL,             -- 주문자 회원 ID (비회원 주문 시 NULL)
    customer_name VARCHAR(50) NOT NULL,             -- 수령인/주문자 성명
    phone VARCHAR(30) NOT NULL,                     -- 연락처
    country VARCHAR(50) DEFAULT '대한민국',          -- 배송 국가
    zip_code VARCHAR(20) DEFAULT NULL,              -- 우편번호
    address VARCHAR(255) NOT NULL,                  -- 배송지 상세 주소
    shipping_date VARCHAR(30) DEFAULT NULL,         -- 희망 배송 예정일
    total_price INT NOT NULL DEFAULT 0,             -- 총 주문 결제 금액 (원)
    status VARCHAR(20) DEFAULT '주문완료',           -- 주문/배송 상태 ('주문완료', '배송준비', '배송중', '배송완료', '주문취소')
    order_date VARCHAR(30) NOT NULL,                -- 주문 일시
    order_ip VARCHAR(50) DEFAULT NULL,              -- 주문자 IP 주소
    INDEX idx_orders_member (member_id),
    INDEX idx_orders_date (order_date)
) DEFAULT CHARSET=utf8mb4";
mysqli_query($conn, $sql_table_orders);

// ----------------------------------------------------------------------------
// [8] 주문 상세 품목 테이블 (order_item) 생성
// ----------------------------------------------------------------------------
// 한 건의 주문(orders)에 포함된 개별 도서(품목, 단가, 수량, 소계)를 저장하는 테이블
$sql_table_order_item = "CREATE TABLE IF NOT EXISTS order_item (
    item_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,-- 품목 고유 번호 (기본키)
    order_id VARCHAR(50) NOT NULL,                  -- 소속 주문번호 (orders.order_id 참조)
    b_id VARCHAR(20) NOT NULL,                      -- 도서 고유코드 (book.b_id 참조)
    b_name VARCHAR(100) NOT NULL,                   -- 주문 당시 도서명 스냅샷
    unit_price INT NOT NULL,                        -- 주문 당시 단가 (원)
    quantity INT NOT NULL DEFAULT 1,                -- 주문 수량
    total_price INT NOT NULL DEFAULT 0,             -- 단가 * 수량 소계 (원)
    INDEX idx_order_item_order (order_id),
    INDEX idx_order_item_book (b_id)
) DEFAULT CHARSET=utf8mb4";
mysqli_query($conn, $sql_table_order_item);

// ----------------------------------------------------------------------------
// [8-2] 도서 별점 리뷰 테이블 (book_review) 생성
// ----------------------------------------------------------------------------
// 도서 상세페이지(book.php)의 사용자 별점(1~5), 한줄평 리뷰 및 AI 리뷰 요약 분석용 테이블
$sql_table_book_review = "CREATE TABLE IF NOT EXISTS book_review (
    r_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,   -- 리뷰 고유 번호 (기본키)
    b_id VARCHAR(20) NOT NULL,                      -- 대상 도서 코드 (book.b_id 참조)
    member_id VARCHAR(20) NOT NULL,                 -- 작성자 회원 아이디
    member_name VARCHAR(50) NOT NULL,               -- 작성자 이름
    rating TINYINT NOT NULL DEFAULT 5,              -- 별점 (1~5점)
    content TEXT NOT NULL,                          -- 리뷰 본문
    helpful_count INT NOT NULL DEFAULT 0,           -- 도움돼요 추천 수
    regist_day VARCHAR(30) NOT NULL,                -- 작성 일시
    ip VARCHAR(50) DEFAULT NULL,                    -- 작성자 IP 주소
    INDEX idx_review_book (b_id),
    INDEX idx_review_member (member_id)
) DEFAULT CHARSET=utf8mb4";
mysqli_query($conn, $sql_table_book_review);

// [8-3] DB/IP 기반 보안 레이트 리밋(무차별 대입 공격 방어) 테이블 생성
$sql_table_rate_limit = "CREATE TABLE IF NOT EXISTS security_rate_limit (
    action_key VARCHAR(128) NOT NULL PRIMARY KEY,
    fail_count INT NOT NULL DEFAULT 0,
    lock_until INT NOT NULL DEFAULT 0,
    updated_at INT NOT NULL DEFAULT 0
) DEFAULT CHARSET=utf8mb4";
mysqli_query($conn, $sql_table_rate_limit);

// [8-4] 회원 찜하기(위시리스트) 테이블 생성
$sql_table_wishlist = "CREATE TABLE IF NOT EXISTS wishlist (
    w_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    member_id VARCHAR(50) NOT NULL,
    b_id VARCHAR(50) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_member_book (member_id, b_id),
    INDEX idx_wishlist_member (member_id)
) DEFAULT CHARSET=utf8mb4";
mysqli_query($conn, $sql_table_wishlist);

require_once "./model.php";
if (function_exists("seedDefaultBookReviewsIfEmpty")) {
    seedDefaultBookReviewsIfEmpty($conn);
}

// ----------------------------------------------------------------------------
// [6] 기본 샘플 도서 3권 데이터 자동 입력 (중복 체크 후 없을 때만 INSERT)
// ----------------------------------------------------------------------------
$sampleBooks = [
    [
        "id" => "ISBN1234",
        "name" => "HTML5 웹 프로그래밍",
        "unitPrice" => 29000,
        "author" => "윤인성",
        "description" => "이 책은 웹 프로그래밍을 시작하는 입문자를 위한 실습서입니다. 단계별 예제를 따라 하며 HTML5, CSS3, 자바스크립트의 기초를 익히고 jQuery와 실무에서 쓰이는 다양한 플러그인을 경험할 수 있습니다.",
        "category" => "IT모바일",
        "unitsInStock" => 1000,
        "releaseDate" => "2023/08/05",
        "condition" => "N",
        "fileName" => "",
        "link" => "https://www.yes24.com/Product/Goods/118386121"
    ],
    [
        "id" => "ISBN1235",
        "name" => "JSP 웹 프로그래밍",
        "unitPrice" => 27000,
        "author" => "송미영",
        "description" => "JSP의 이론적 개념 → 기본 실습 → 응용 실습 순의 단계별 학습이 가능합니다. 응용 실습이 합쳐져 최종적으로 쇼핑몰 하나를 완성하는 구성이라 배운 내용이 어디에 어떻게 적용되는지 알 수 있습니다.",
        "category" => "IT모바일",
        "unitsInStock" => 1000,
        "releaseDate" => "2018/10/08",
        "condition" => "N",
        "fileName" => "",
        "link" => "https://www.yes24.com/Mall/Main/Book/001?CategoryNumber=001"
    ],
    [
        "id" => "ISBN1236",
        "name" => "스프링 프레임워크",
        "unitPrice" => 30000,
        "author" => "김명호",
        "description" => "스프링 프레임워크의 전체적인 구조와 핵심 이론을 다양한 예제 프로젝트를 통해 배울 수 있습니다. 전자 도서관 시스템의 여러 기능을 구현하며 스프링 MVC의 심화 개념과 실무 기술도 익힐 수 있습니다.",
        "category" => "IT모바일",
        "unitsInStock" => 1000,
        "releaseDate" => "2023/07/10",
        "condition" => "N",
        "fileName" => "",
        "link" => "https://www.yes24.com/Mall/Main/Book/001?CategoryNumber=001"
    ]
];

// 각 샘플 도서마다 이미 DB에 존재하는지 b_id로 먼저 조회한 뒤, 없을 때만(num_rows === 0) INSERT 실행
foreach ($sampleBooks as $b) {
    // 디스크(./uploads/)에 해당 도서의 표지 이미지가 이미 존재하면 자동으로 b_fileName 연결 (맥/타 PC 이관 호환)
    if (empty($b["fileName"])) {
        foreach (['jpg', 'png', 'svg'] as $ext) {
            $candidateFile = $b["id"] . "." . $ext;
            if (file_exists(__DIR__ . "/uploads/" . $candidateFile)) {
                $b["fileName"] = $candidateFile;
                break;
            }
        }
    }

    // mysqli_real_escape_string: 문자열 내 특수문자(작은따옴표 등)를 이스케이프 처리하여 SQL 구문 오류 및 인젝션 방지
    $checkSql = "SELECT b_id FROM book WHERE b_id = '" . mysqli_real_escape_string($conn, $b["id"]) . "'";
    $res = mysqli_query($conn, $checkSql);
    if (mysqli_num_rows($res) === 0) {
        $insertSql = "INSERT INTO book (b_id, b_name, b_unitPrice, b_author, b_description, b_category, b_unitsInStock, b_releaseDate, b_condition, b_fileName, b_link)
                      VALUES (
                          '" . mysqli_real_escape_string($conn, $b["id"]) . "',
                          '" . mysqli_real_escape_string($conn, $b["name"]) . "',
                          " . (int)$b["unitPrice"] . ",
                          '" . mysqli_real_escape_string($conn, $b["author"]) . "',
                          '" . mysqli_real_escape_string($conn, $b["description"]) . "',
                          '" . mysqli_real_escape_string($conn, $b["category"]) . "',
                          " . (int)$b["unitsInStock"] . ",
                          '" . mysqli_real_escape_string($conn, $b["releaseDate"]) . "',
                          '" . mysqli_real_escape_string($conn, $b["condition"]) . "',
                          '" . mysqli_real_escape_string($conn, $b["fileName"]) . "',
                          '" . mysqli_real_escape_string($conn, $b["link"]) . "'
                      )";
        mysqli_query($conn, $insertSql);
    }
}

// [6-1] 저장된 도서 카탈로그 시드(database/book_catalog_seed.sql) 자동 복원
// 다른 PC/노트북으로 이전 후 createTable.php를 최초 실행할 때 기본 3권만 있으면 38권 카탈로그를 자동 임포트합니다.
$seedSqlPath = __DIR__ . '/database/book_catalog_seed.sql';
$cntRes = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM book");
$currentBookCount = $cntRes ? (int)mysqli_fetch_assoc($cntRes)['cnt'] : 0;
if ($currentBookCount <= 3 && is_file($seedSqlPath) && is_readable($seedSqlPath)) {
    $seedSql = file_get_contents($seedSqlPath);
    if ($seedSql !== false && trim($seedSql) !== '') {
        if (mysqli_multi_query($conn, $seedSql)) {
            do {
                if ($r = mysqli_store_result($conn)) {
                    mysqli_free_result($r);
                }
            } while (mysqli_more_results($conn) && mysqli_next_result($conn));
        }
    }
}

// ----------------------------------------------------------------------------
// [7] 샘플 관리자(admin) 계정 생성 및 비밀번호 해시 암호화 적용
// ----------------------------------------------------------------------------
// ※ 교수님 질문 포인트: 관리자 계정은 어떻게 초기화되며 비밀번호 보안은 어떻게 처리했나요?
// -> 'admin' 계정이 없으면 초기 비밀번호 '1234'를 `password_hash("1234", PASSWORD_DEFAULT)`로 단방향 해시하여 생성합니다.
//    만약 이전 버전에서 평문 '1234'로 저장된 계정이 있다면 즉시 안전한 해시값으로 UPDATE 마이그레이션합니다.
$checkAdmin = mysqli_query($conn, "SELECT id, password FROM member WHERE id = 'admin'");
if (mysqli_num_rows($checkAdmin) === 0) {
    $adminInitPass = bm_env('BM_ADMIN_PASS', '');
    if ($adminInitPass === '') {
        die("초기 관리자 비밀번호(BM_ADMIN_PASS)가 설정되지 않았습니다. .env 파일 또는 환경변수에 BM_ADMIN_PASS를 설정한 뒤 다시 실행하세요.");
    }
    $now = date("Y/m/d H:i:s");
    $adminHashedPw = password_hash($adminInitPass, PASSWORD_DEFAULT);
    $stmtAdmin = mysqli_prepare($conn, "INSERT INTO member (id, password, name, gender, birth, mail, phone, address, regist_day) VALUES ('admin', ?, '관리자', '남', '1990/01/01', 'admin@bookmarket.com', '010-1234-5678', '서울특별시 강남구', ?)");
    if ($stmtAdmin) {
        mysqli_stmt_bind_param($stmtAdmin, "ss", $adminHashedPw, $now);
        mysqli_stmt_execute($stmtAdmin);
        mysqli_stmt_close($stmtAdmin);
    }
} else {
    $adminRow = mysqli_fetch_assoc($checkAdmin);
    // 기존에 평문으로 저장되어 있다면 해시로 즉시 업그레이드
    if ($adminRow && empty(password_get_info((string)$adminRow["password"])['algo'])) {
        $adminHashedPw = password_hash((string)$adminRow["password"], PASSWORD_DEFAULT);
        $stmtUpdAdmin = mysqli_prepare($conn, "UPDATE member SET password = ? WHERE id = 'admin'");
        if ($stmtUpdAdmin) {
            mysqli_stmt_bind_param($stmtUpdAdmin, "s", $adminHashedPw);
            mysqli_stmt_execute($stmtUpdAdmin);
            mysqli_stmt_close($stmtUpdAdmin);
        }
    }
}

// ----------------------------------------------------------------------------
// [8] 샘플 환영 게시글 1건 자동 생성 (게시판이 완전히 비어 있을 때만 생성)
// ----------------------------------------------------------------------------
$checkBoard = mysqli_query($conn, "SELECT num FROM board LIMIT 1");
if (mysqli_num_rows($checkBoard) === 0) {
    $now = date("Y/m/d H:i:s");
    $insertSamplePost = "INSERT INTO board (id, name, subject, content, regist_day, hit, ip)
                         VALUES ('admin', '관리자', 'BookMarket 오픈을 환영합니다!', 'BookMarket 온라인 서점에 오신 것을 환영합니다.\n자유롭게 도서를 구경하고 게시판을 이용해보세요.', '{$now}', 1, '127.0.0.1')";
    mysqli_query($conn, $insertSamplePost);
}

// ----------------------------------------------------------------------------
// [9] 샘플 Q&A 3건 자동 생성 (Q&A 테이블이 완전히 비어 있을 때만 생성)
// ----------------------------------------------------------------------------
$checkQna = mysqli_query($conn, "SELECT q_id FROM qna LIMIT 1");
if (mysqli_num_rows($checkQna) === 0) {
    $now = date("Y/m/d H:i:s");
    $samplesQna = [
        [
            "b_id" => "ISBN1234",
            "b_name" => "HTML5 웹 프로그래밍",
            "id" => "hong",
            "name" => "홍길동",
            "title" => "실습 예제 소스 코드는 어디서 다운로드받나요?",
            "content" => "책에 수록된 실습 예제 소스 코드 및 실습 파일은 어디서 받을 수 있나요? 출판사 자료실 링크가 궁금합니다.",
            "is_secret" => "N",
            "status" => "답변완료",
            "answer" => "안녕하세요, 고객님! BookMarket 도서 담당자입니다.\n해당 도서의 실습 예제 소스는 한빛아카데미 출판사 자료실 또는 YES24 도서 상세페이지의 부록 CD/자료실 다운로드 메뉴에서 무료로 받으실 수 있습니다. 이용해 주셔서 감사합니다!",
            "answer_admin" => "admin",
            "answer_day" => date("Y/m/d H:i:s", strtotime("+1 hour"))
        ],
        [
            "b_id" => null,
            "b_name" => null,
            "id" => "user1",
            "name" => "이몽룡",
            "title" => "배송 기간 및 배송비 기준 문의드립니다.",
            "content" => "도서 2권 이상 주문 시 묶음 배송이 가능한지, 그리고 수도권 배송 기간은 며칠 정도 걸리는지 궁금합니다.",
            "is_secret" => "N",
            "status" => "답변완료",
            "answer" => "안녕하세요, 이몽룡 고객님!\nBookMarket은 전 상품 무료배송으로 운영되고 있으며, 평일 오후 3시 이전 주문 건은 당일 출고되어 수도권 기준 익일(1~2일 내) 수령 가능합니다. 안전하게 포장하여 보내드리겠습니다.",
            "answer_admin" => "admin",
            "answer_day" => date("Y/m/d H:i:s", strtotime("+2 hour"))
        ],
        [
            "b_id" => "ISBN1235",
            "b_name" => "JSP 웹 프로그래밍",
            "id" => "hong",
            "name" => "홍길동",
            "title" => "최신 개정판 도서인지 문의드립니다.",
            "content" => "현재 판매 중인 도서가 최신 3판 개정판인지, 전자책(eBook) 쿠폰이 동봉되어 있는지 문의드립니다.",
            "is_secret" => "N",
            "status" => "대기중",
            "answer" => null,
            "answer_admin" => null,
            "answer_day" => null
        ]
    ];

    $stmtQna = mysqli_prepare($conn, "INSERT INTO qna (b_id, b_name, id, name, title, content, is_secret, status, answer, answer_admin, answer_day, regist_day, ip) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '127.0.0.1')");
    foreach ($samplesQna as $sq) {
        mysqli_stmt_bind_param(
            $stmtQna,
            "ssssssssssss",
            $sq['b_id'],
            $sq['b_name'],
            $sq['id'],
            $sq['name'],
            $sq['title'],
            $sq['content'],
            $sq['is_secret'],
            $sq['status'],
            $sq['answer'],
            $sq['answer_admin'],
            $sq['answer_day'],
            $now
        );
        mysqli_stmt_execute($stmtQna);
    }
    mysqli_stmt_close($stmtQna);
}

// ----------------------------------------------------------------------------
// [10] 샘플 주문 2건 및 주문 상품 자동 생성 (orders 테이블이 비어 있을 때만 생성)
// ----------------------------------------------------------------------------
$checkOrders = mysqli_query($conn, "SELECT order_id FROM orders LIMIT 1");
if (mysqli_num_rows($checkOrders) === 0) {
    // 1) 3일 전 완료된 샘플 주문 1
    $order1Id = "BM" . date("Ymd", strtotime("-3 days")) . "-9F2B1C";
    $order1Date = date("Y/m/d 14:20:15", strtotime("-3 days"));
    $ship1Date = date("Y-m-d", strtotime("-1 days"));
    $sqlOrd1 = "INSERT INTO orders (order_id, member_id, customer_name, phone, country, zip_code, address, shipping_date, total_price, status, order_date, order_ip)
                VALUES ('{$order1Id}', 'hong', '홍길동', '010-9876-5432', '대한민국', '06236', '서울특별시 강남구 테헤란로 152 강남파이낸스센터 12층', '{$ship1Date}', 56000, '배송완료', '{$order1Date}', '127.0.0.1')";
    mysqli_query($conn, $sqlOrd1);

    mysqli_query($conn, "INSERT INTO order_item (order_id, b_id, b_name, unit_price, quantity, total_price)
                         VALUES ('{$order1Id}', 'ISBN1234', 'HTML5 웹 프로그래밍', 29000, 1, 29000)");
    mysqli_query($conn, "INSERT INTO order_item (order_id, b_id, b_name, unit_price, quantity, total_price)
                         VALUES ('{$order1Id}', 'ISBN1235', 'JSP 웹 프로그래밍', 27000, 1, 27000)");

    // 2) 어제 접수되어 현재 배송 중인 샘플 주문 2
    $order2Id = "BM" . date("Ymd", strtotime("-1 days")) . "-3D8A4E";
    $order2Date = date("Y/m/d 10:15:40", strtotime("-1 days"));
    $ship2Date = date("Y-m-d", strtotime("+2 days"));
    $sqlOrd2 = "INSERT INTO orders (order_id, member_id, customer_name, phone, country, zip_code, address, shipping_date, total_price, status, order_date, order_ip)
                VALUES ('{$order2Id}', 'hong', '홍길동', '010-9876-5432', '대한민국', '06236', '서울특별시 강남구 테헤란로 152 강남파이낸스센터 12층', '{$ship2Date}', 60000, '배송중', '{$order2Date}', '127.0.0.1')";
    mysqli_query($conn, $sqlOrd2);

    mysqli_query($conn, "INSERT INTO order_item (order_id, b_id, b_name, unit_price, quantity, total_price)
                         VALUES ('{$order2Id}', 'ISBN1236', '스프링 프레임워크', 30000, 2, 60000)");
}
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>테이블 생성 - BookMarket</title>
    <!-- Bootstrap 5.3 CSS 로드 -->
    <link href="./css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex flex-column h-100">
    <!-- 상단 공통 네비게이션 바 포함 -->
    <?php require "./menu.php"; ?>

    <br>

    <!-- 메인 콘텐츠 영역: 데이터베이스 및 테이블 구축 완료 안내 UI -->
    <main>
        <div class="container py-5">
            <div class="p-5 mb-4 bg-body-tertiary rounded-3">
                <div class="container-fluid py-5">
                    <h1 class="display-5 fw-bold text-success">데이터베이스 및 전체 테이블 생성 완료</h1>
                    <p class="col-md-8 fs-4">Database Table Initialization</p>
                </div>
            </div>

            <div class="card p-5 text-center bg-light border shadow-sm">
                <div class="my-3">
                    <!-- DB 체크 완료 아이콘 (SVG) -->
                    <svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" fill="#198754" class="bi bi-database-check mb-3" viewBox="0 0 16 16">
                        <path d="M12.5 16a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7m1.679-4.493-1.335 2.226a.5.5 0 0 1-.861.012l-.666-1.11a.5.5 0 0 1 .858-.514l.235.392 1.054-1.758a.5.5 0 1 1 .87.522z"/>
                        <path d="M12.096 6.223A4.92 4.92 0 0 0 13 5.698V7c0 .026-.002.051-.005.077a2.5 2.5 0 0 1-.9.771zm-.654 3.738A5.4 5.4 0 0 0 13 8.825V10c0 .026-.002.051-.005.077a2.5 2.5 0 0 1-.9.771zm-7.942-5.46C3.5 4.5 4.5 4.5 5.5 4.5c.348 0 .684-.012 1.008-.035a5 5 0 0 1 1.62-.958C7.457 3.504 6.512 3.5 5.5 3.5c-2.485 0-4.5.672-4.5 1.5S3.015 6.5 5.5 6.5c.348 0 .684-.012 1.008-.035a5 5 0 0 1 .53-.615C6.417 5.86 5.967 5.86 5.5 5.86c-1.485 0-3-.359-3-.86z"/>
                        <path d="M8 1c-4.418 0-8 1.79-8 4v6c0 2.21 3.582 4 8 4a7.9 7.9 0 0 0 2-.258A4.5 4.5 0 0 1 9.5 11c0-1.07.38-2.052 1.014-2.818C10.158 8.077 9.123 8 8 8c-3.866 0-7-1.343-7-3V3.871C2.08 4.557 4.78 5 8 5c1.47 0 2.825-.09 3.978-.246C12.44 4.093 13 3.327 13 2.5c0-.827-.56-1.593-1.022-2.254C10.825.09 9.47 0 8 0z"/>
                    </svg>

                    <h3 class="fw-bold text-success mb-3">모든 테이블이 정상적으로 준비되었습니다!</h3>
                    <p class="fs-6 text-secondary">
                        <span class="badge bg-dark">book</span>
                        <span class="badge bg-primary">member</span>
                        <span class="badge bg-info text-dark">board</span>
                        <span class="badge bg-success">qna</span>
                        <span class="badge bg-warning text-dark">orders</span>
                        <span class="badge bg-danger">order_item</span>
                        <span class="badge bg-secondary">visitor_log</span>
                    </p>
                    <p class="text-muted mb-4">
                        테이블 생성과 초기 관리자 계정 및 샘플 데이터가 안전하게 준비되었습니다.
                    </p>

                    <!-- 바로가기 버튼 영역 -->
                    <div class="d-flex justify-content-center gap-2">
                        <a href="./books.php" class="btn btn-primary px-4 py-2">도서 목록 보러가기 &raquo;</a>
                        <a href="./login.php" class="btn btn-success px-4 py-2">로그인하러 가기 &raquo;</a>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- 하단 공통 푸터 포함 -->
    <?php require "./footer.php"; ?>
