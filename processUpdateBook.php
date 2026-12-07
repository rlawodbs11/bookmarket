<?php
/**
 * ============================================================================
 * [파일 개요] processUpdateBook.php - 도서 정보 수정 및 이미지 교체 처리 스크립트
 * ============================================================================
 * 1. 역할:
 *    - updateBook.php에서 POST로 전송된 도서 수정 데이터와 새 이미지 파일($_FILES)을 처리합니다.
 *    - 새 이미지가 업로드된 경우:
 *      1) validateUploadedImage()로 용량(5MB), 확장자, 실제 이미지 MIME/헤더를 검증합니다.
 *      2) 서버 용량 낭비를 막기 위해 `@unlink()`로 기존에 등록되어 있던 이전 이미지 파일을 삭제합니다.
 *      3) `move_uploaded_file()`로 새 이미지를 `./uploads/` 폴더에 저장하고 DB의 b_fileName 컬럼도 함께 UPDATE합니다.
 *    - 새 이미지가 업로드되지 않은 경우:
 *      기존 이미지 파일명(b_fileName)은 건드리지 않고 나머지 텍스트/숫자 정보만 UPDATE합니다.
 *
 * 2. 연동 파일:
 *    - updateBook.php : 도서 수정 입력 폼 페이지
 *    - model.php      : getBookById()로 이전 파일명 조회, updateBookInModel()로 DB UPDATE 수행
 *    - dbconn.php     : verifyCsrfToken(), validateUploadedImage(), sanitizeHttpUrl() 제공
 *    - book.php       : 수정 완료 후 해당 도서 상세 페이지(?id=도서코드)로 리다이렉트
 *
 * 3. 주요 PHP 개념 (교수님 질문 포인트):
 *    - unlink($prevPath): 서버 디스크에 저장된 기존 이미지 파일을 물리적으로 삭제하는 PHP 파일 시스템 함수
 *    - 조건부 이미지 컬럼 업데이트: `$newFileName`이 비어있지 않을 때만 `$updateData["filename"]`을 포함시켜,
 *      이미지를 새로 첨부하지 않았을 때 기존 이미지가 지워지지 않고 그대로 유지되도록 설계되어 있습니다.
 * ============================================================================
 */
// 세션 시작 및 관리자(admin) 권한 검증
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION["sessionId"]) || $_SESSION["sessionId"] !== "admin") {
    echo "<script>
        alert('도서 수정 권한이 없습니다. 관리자로 로그인해주세요.');
        location.href = './login.php';
    </script>";
    exit;
}
require "./model.php";

// POST 요청이 아닌 경우 도서 목록으로 리다이렉트
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ./books.php");
    exit;
}

// CSRF 토큰 검증으로 위조된 수정 요청 차단
if (!verifyCsrfToken($_POST["csrf_token"] ?? "")) {
    echo "<script>
        alert('유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.');
        history.back();
    </script>";
    exit;
}

// POST 파라미터 수신 및 타입 캐스팅/공백 제거
$bookId = isset($_POST["bookId"]) ? trim($_POST["bookId"]) : "";
$name = isset($_POST["name"]) ? trim($_POST["name"]) : "";
$unitPrice = isset($_POST["unitPrice"]) ? (int)$_POST["unitPrice"] : 0;
$author = isset($_POST["author"]) ? trim($_POST["author"]) : "";
$releaseDate = isset($_POST["releaseDate"]) ? trim($_POST["releaseDate"]) : "";
$category = isset($_POST["category"]) ? trim($_POST["category"]) : "";
$unitsInStock = isset($_POST["unitsInStock"]) ? (int)$_POST["unitsInStock"] : 0;
$condition = isset($_POST["condition"]) ? trim($_POST["condition"]) : "N";
$description = isset($_POST["description"]) ? trim($_POST["description"]) : "";
$link = isset($_POST["link"]) ? trim($_POST["link"]) : "";

// 필수 항목(도서코드, 도서명, 저자) 누락 검사
if (empty($bookId) || empty($name) || empty($author)) {
    echo "<script>
        alert('필수 입력 항목이 누락되었습니다.');
        history.back();
    </script>";
    exit;
}

if ($unitPrice < 0 || $unitsInStock < 0) {
    echo "<script>
        alert('가격과 재고 수는 0 이상의 정수만 입력할 수 있습니다.');
        history.back();
    </script>";
    exit;
}

$descLen = mb_strlen($description, 'utf-8');
if ($descLen < 10 || $descLen > 2000) {
    echo "<script>
        alert('상세설명은 10자 이상 2,000자 이하로 입력해야 합니다.');
        history.back();
    </script>";
    exit;
}

// 새 이미지 파일 업로드 처리 (선택사항, 확장자 + 5MB 크기 + 실제 이미지 헤더/MIME 검증)
$newFileName = "";
if (isset($_FILES["bookImage"]) && $_FILES["bookImage"]["error"] !== UPLOAD_ERR_NO_FILE) {
    $imgError = "";
    // 업로드된 파일이 실제 유효한 이미지인지 MIME 타입과 헤더를 검증
    if (!validateUploadedImage($_FILES["bookImage"], $imgError)) {
        echo "<script>
            alert('{$imgError}');
            history.back();
        </script>";
        exit;
    }

    $uploadDir = "./uploads/";
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $fileTmpPath = $_FILES["bookImage"]["tmp_name"];
    $originalName = $_FILES["bookImage"]["name"];
    $fileExtension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    // 기존에 등록된 이미지가 있다면 서버 용량 절약을 위해 이전 이미지 파일을 unlink()로 먼저 삭제
    $prevBook = getBookById($bookId);
    if ($prevBook && !empty($prevBook["filename"])) {
        $prevPath = $uploadDir . $prevBook["filename"];
        if (file_exists($prevPath)) {
            @unlink($prevPath);
        }
    }

    // 새 이미지 파일명(도서코드_타임스탬프.확장자) 생성 후 임시 폴더에서 ./uploads/ 폴더로 이동
    $newFileName = preg_replace('/[^a-zA-Z0-9_\-]/', '', $bookId) . "_" . time() . "." . $fileExtension;
    move_uploaded_file($fileTmpPath, $uploadDir . $newFileName);
}

// 외부 링크 http/https 프로토콜 검증
$safeLink = sanitizeHttpUrl($link);
if ($link !== "" && $safeLink === "") {
    echo "<script>
        alert('외부 구매 링크는 http:// 또는 https:// 주소만 입력할 수 있습니다.');
        history.back();
    </script>";
    exit;
}

// DB에 업데이트할 데이터 배열 구성
$updateData = [
    "name" => $name,
    "unitPrice" => $unitPrice,
    "author" => $author,
    "description" => $description,
    "category" => $category,
    "unitsInStock" => $unitsInStock,
    "releaseDate" => $releaseDate,
    "condition" => $condition,
    "link" => $safeLink
];

// 새 이미지가 업로드된 경우에만 filename 키를 추가 (미첨부 시 기존 DB의 b_fileName 값 유지)
if (!empty($newFileName)) {
    $updateData["filename"] = $newFileName;
}

// model.php의 updateBookInModel()을 호출하여 Prepared Statement(UPDATE book SET ...) 실행
updateBookInModel($bookId, $updateData);

// 수정 완료 후 수정된 도서의 상세 페이지(book.php)로 이동
header("Location: ./book.php?id=" . urlencode($bookId));
exit;
?>
