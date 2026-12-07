<?php
/**
 * ============================================================================
 * [파일 개요] processAddBook.php - 신규 도서 등록 서버 측 처리 및 파일 업로드 스크립트
 * ============================================================================
 * 1. 역할:
 *    - addBook.php에서 POST로 전송된 도서 텍스트 정보와 업로드 이미지 파일($_FILES)을 수신합니다.
 *    - 관리자 권한, CSRF 보안 토큰, 입력 데이터 유효성, 도서코드 중복 여부를 서버 측에서 재검증합니다.
 *    - 업로드된 이미지의 MIME/헤더 검증(validateUploadedImage) 후 안전한 고유 파일명으로
 *      ./uploads/ 폴더에 저장(move_uploaded_file)하고, DB에 신규 도서를 INSERT합니다.
 *
 * 2. 연동 파일:
 *    - addBook.php : 도서 등록 입력 폼 페이지 (요청 출발지)
 *    - model.php   : getBookById()로 중복 ISBN 확인, addBookToModel()로 DB INSERT 수행
 *    - dbconn.php  : verifyCsrfToken(), validateUploadedImage(), sanitizeHttpUrl() 제공
 *    - books.php   : 등록 완료 후 리다이렉트되는 도서 목록 페이지
 *
 * 3. 주요 PHP/보안 개념 (교수님 질문 포인트):
 *    - 왜 JS 검사 후 PHP에서도 또 유효성 검사를 하나요?
 *      -> 클라이언트(브라우저)의 자바스크립트 검사는 사용자가 우회하거나 조작할 수 있으므로,
 *         보안과 데이터 무결성을 위해 서버(PHP)에서 반드시 2차 검증을 수행해야 합니다.
 *    - 파일 업로드 보안 (validateUploadedImage & move_uploaded_file):
 *      1) $_FILES["bookImage"]["tmp_name"]에 임시 저장된 파일의 확장자, 크기(5MB 이하)뿐만 아니라
 *         getimagesize()를 통해 실제 이미지 헤더/MIME 타입(image/jpeg, image/png 등)인지 검사하여 웹쉘(악성 PHP 스크립트) 업로드를 차단합니다.
 *      2) 파일명 충돌 및 경로 탐색 공격을 막기 위해 `도서코드_타임스탬프.확장자` 형태의 새 파일명을 생성합니다.
 *      3) move_uploaded_file() 함수로 임시 폴더의 파일을 실제 서비스 폴더(./uploads/)로 안전하게 이동시킵니다.
 * ============================================================================
 */
// 세션 시작 및 관리자(admin) 로그인 여부 확인
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION["sessionId"]) || $_SESSION["sessionId"] !== "admin") {
    echo "<script>
        alert('도서 등록 권한이 없습니다. 관리자로 로그인해주세요.');
        location.href = './login.php';
    </script>";
    exit;
}
require "./model.php";

// POST 방식 요청이 아닌 경우(예: 주소창에 직접 URL 입력) 등록 폼 페이지로 돌려보냄
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ./addBook.php");
    exit;
}

// CSRF 토큰 검증: 세션에 저장된 토큰과 폼에서 넘어온 토큰이 일치하는지 hash_equals()로 비교
if (!verifyCsrfToken($_POST["csrf_token"] ?? "")) {
    echo "<script>
        alert('유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.');
        history.back();
    </script>";
    exit;
}

// POST로 전달된 도서 입력값 수신 및 앞뒤 공백 제거(trim)
$bookId = isset($_POST["bookId"]) ? trim($_POST["bookId"]) : "";
$name = isset($_POST["name"]) ? trim($_POST["name"]) : "";
$unitPriceRaw = isset($_POST["unitPrice"]) ? trim($_POST["unitPrice"]) : "";
$author = isset($_POST["author"]) ? trim($_POST["author"]) : "";
$releaseDate = isset($_POST["releaseDate"]) ? trim($_POST["releaseDate"]) : "";
$category = isset($_POST["category"]) ? trim($_POST["category"]) : "";
$unitsInStockRaw = isset($_POST["unitsInStock"]) ? trim($_POST["unitsInStock"]) : "";
$condition = isset($_POST["condition"]) ? trim($_POST["condition"]) : "N";
$description = isset($_POST["description"]) ? trim($_POST["description"]) : "";
$link = isset($_POST["link"]) ? trim($_POST["link"]) : "";

// --- 서버 측 유효성 검사 (클라이언트 우회 방지용 2차 검증) ---

// 1. 도서코드 형식 검사 (ISBN + 4~12자리 숫자)
if (!preg_match('/^ISBN[0-9]{4,12}$/', $bookId)) {
    echo "<script>
        alert('[도서코드 오류]\\nISBN과 숫자를 조합하여 8~16자까지 입력하세요. (예: ISBN1234)');
        history.back();
    </script>";
    exit;
}

// 2. 도서명 길이 검사 (한글 포함 글자 수 계산을 위해 mb_strlen 사용, 4~50자)
$nameLength = mb_strlen($name, 'utf-8');
if ($nameLength < 4 || $nameLength > 50) {
    echo "<script>
        alert('[도서명 오류]\\n도서명은 4자 이상 50자 이하로 입력해야 합니다.');
        history.back();
    </script>";
    exit;
}

// 3. 가격 숫자(ctype_digit) 및 0 이상 여부 검사 후 정수형(int) 변환
if (!ctype_digit($unitPriceRaw) || (int)$unitPriceRaw < 0) {
    echo "<script>
        alert('[가격 오류]\\n가격은 0 이상의 정수만 입력할 수 있습니다.');
        history.back();
    </script>";
    exit;
}
$unitPrice = (int)$unitPriceRaw;

// 4. 저자명 필수 입력 검사
if (empty($author)) {
    echo "<script>
        alert('[저자 오류]\\n저자명을 입력해주세요.');
        history.back();
    </script>";
    exit;
}

// 5. 재고 수 숫자 및 0 이상 여부 검사 후 정수형(int) 변환
if (!ctype_digit($unitsInStockRaw) || (int)$unitsInStockRaw < 0) {
    echo "<script>
        alert('[재고 수 오류]\\n재고 수는 0 이상의 정수만 입력할 수 있습니다.');
        history.back();
    </script>";
    exit;
}
$unitsInStock = (int)$unitsInStockRaw;

// 6. 상세설명 길이 검사 (10자 이상 2,000자 이하)
$descLen = mb_strlen($description, 'utf-8');
if ($descLen < 10 || $descLen > 2000) {
    echo "<script>
        alert('[상세설명 오류]\\n상세설명은 10자 이상 2,000자 이하로 입력해야 합니다.');
        history.back();
    </script>";
    exit;
}

// 7. 중복 도서코드(Primary Key) 검사: 이미 DB에 동일한 ISBN이 등록되어 있으면 등록 차단
if (getBookById($bookId) !== null) {
    echo "<script>
        alert('이미 존재하는 도서코드(ISBN)입니다.');
        history.back();
    </script>";
    exit;
}

// 8. 이미지 파일 업로드 처리 (확장자 + 5MB 크기 + 실제 이미지 헤더/MIME 검증)
$filename = "";
// 사용자가 이미지 파일을 첨부한 경우(UPLOAD_ERR_NO_FILE이 아닌 경우)에만 업로드 로직 실행
if (isset($_FILES["bookImage"]) && $_FILES["bookImage"]["error"] !== UPLOAD_ERR_NO_FILE) {
    $imgError = "";
    // dbconn.php의 validateUploadedImage()를 호출하여 용량(5MB), 허용 확장자, 실제 이미지 MIME 헤더를 엄격히 검증
    if (!validateUploadedImage($_FILES["bookImage"], $imgError)) {
        echo "<script>
            alert('{$imgError}');
            history.back();
        </script>";
        exit;
    }

    // 업로드 디렉토리(./uploads/)가 없으면 자동 생성
    $uploadDir = "./uploads/";
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    // PHP가 서버 임시 폴더에 보관한 파일 경로(tmp_name)와 원본 파일명(name)에서 확장자 추출
    $fileTmpPath = $_FILES["bookImage"]["tmp_name"];
    $originalName = $_FILES["bookImage"]["name"];
    $fileExtension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    // 기존 파일 덮어쓰기 및 특수문자 오류를 방지하기 위해 '도서코드_현재시간(time).확장자'로 안전한 고유 파일명 생성
    $newFileName = preg_replace('/[^a-zA-Z0-9_\-]/', '', $bookId) . "_" . time() . "." . $fileExtension;
    $destPath = $uploadDir . $newFileName;

    // move_uploaded_file(): 임시 폴더의 업로드 파일을 최종 목적지(./uploads/파일명)로 이동
    if (move_uploaded_file($fileTmpPath, $destPath)) {
        $filename = $newFileName;
    }
}

// 외부 링크 URL에 javascript: 등 악성 스킴이 들어가지 못하도록 http:// 또는 https:// 프로토콜만 허용
$safeLink = sanitizeHttpUrl($link);
if ($link !== "" && $safeLink === "") {
    echo "<script>
        alert('[외부 링크 오류]\\n외부 구매 링크는 http:// 또는 https:// 주소만 입력할 수 있습니다.');
        history.back();
    </script>";
    exit;
}

// DB에 저장할 신규 도서 연관 배열 구성
$newBook = [
    "name" => $name,
    "unitPrice" => $unitPrice,
    "author" => $author,
    "description" => $description,
    "category" => $category,
    "unitsInStock" => $unitsInStock,
    "releaseDate" => $releaseDate,
    "condition" => $condition,
    "link" => $safeLink,
    "filename" => $filename
];

// model.php의 addBookToModel()을 호출하여 Prepared Statement(INSERT INTO book ...)로 DB에 저장
addBookToModel($bookId, $newBook);

// 등록이 완료되면 도서 목록 페이지(books.php)로 리다이렉트
header("Location: ./books.php");
exit;
?>
