<?php
/**
 * ============================================================================
 * [파일명] adminFetchBooks.php
 * [역  할] API 키 없이 YES24 공개 검색 결과를 DOMDocument/XPath로 직접 수집하여
 *          BookMarketDB의 `book` 테이블에 표지 이미지와 함께 일괄 INSERT 하는 백엔드 API
 * [호출원] adminBooksSync.php 에서 fetch() 비동기(AJAX) POST 요청으로 호출됨
 * ============================================================================
 */

@set_time_limit(90);
ini_set('display_errors', '0');
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. 관리자 권한 검증
if (!isset($_SESSION['sessionId']) || $_SESSION['sessionId'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => '관리자 권한이 필요합니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once "./dbconn.php";
require_once "./model.php";

$rawInput = file_get_contents('php://input');
$inputData = json_decode($rawInput, true);

// CSRF 토큰 검증
if (!verifyCsrfToken($inputData['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'CSRF 토큰이 유효하지 않습니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$category = trim($inputData['category'] ?? '종합');
$count = min(15, max(3, (int)($inputData['count'] ?? 5)));

// 카테고리별 YES24 검색 키워드 매핑
$searchKeywordMap = [
    'IT 프로그래밍 및 컴퓨터 공학' => '프로그래밍 개발',
    '종합 베스트셀러' => '베스트셀러',
    '소설 및 문학' => '한국 소설 베스트',
    '경제 경영 및 재테크' => '경제 경영 투자',
    '인문 철학 및 교양' => '인문 철학',
    '자기계발' => '자기계발 습관'
];
$searchQuery = $searchKeywordMap[$category] ?? $category;

// 2. 현재 DB 최대 ISBN 번호 및 기존 도서명 조회
$maxNum = 1240;
$resMax = mysqli_query($conn, "SELECT b_id FROM book WHERE b_id LIKE 'ISBN%'");
if ($resMax) {
    while ($row = mysqli_fetch_assoc($resMax)) {
        $numPart = (int)preg_replace('/[^0-9]/', '', $row['b_id']);
        if ($numPart > $maxNum) {
            $maxNum = $numPart;
        }
    }
}

$existingNames = [];
$resNames = mysqli_query($conn, "SELECT b_name FROM book");
if ($resNames) {
    while ($row = mysqli_fetch_assoc($resNames)) {
        $existingNames[mb_strtolower(trim($row['b_name']))] = true;
    }
}

// 3. YES24 실시간 검색 결과 파싱 (API 키 불필요)
$searchUrl = 'https://www.yes24.com/Product/Search?domain=ALL&query=' . urlencode($searchQuery);
$ch = curl_init($searchUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
curl_setopt($ch, CURLOPT_TIMEOUT, 12);
curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) BookMarket/1.0');
$html = curl_exec($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200 || empty($html)) {
    echo json_encode([
        'success' => false,
        'message' => "YES24 도서 검색 페이지 연결에 실패했습니다. (HTTP {$httpCode})"
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
$xpath = new DOMXPath($dom);
$items = $xpath->query('//li[@data-goods-no]');

if (!$items || $items->length === 0) {
    echo json_encode([
        'success' => false,
        'message' => 'YES24 검색 결과에서 도서 목록을 추출하지 못했습니다.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$insertCount = 0;
$stmt = mysqli_prepare($conn, "INSERT INTO book (b_id, b_name, b_unitPrice, b_author, b_description, b_category, b_unitsInStock, b_releaseDate, b_condition, b_fileName, b_link) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

for ($i = 0; $i < $items->length && $insertCount < $count; $i++) {
    $li = $items->item($i);
    $goodsNo = trim($li->getAttribute('data-goods-no'));
    if (!ctype_digit($goodsNo)) continue;

    $titleNode = $xpath->query('.//a[contains(@class,"gd_name")]', $li)->item(0);
    $rawName = trim(preg_replace('/\s+/', ' ', $titleNode ? $titleNode->textContent : ''));
    if ($rawName === '') continue;

    $normName = mb_strtolower($rawName);
    if (isset($existingNames[$normName])) continue;
    $existingNames[$normName] = true;

    $authNode = $xpath->query('.//span[contains(@class,"info_auth")]', $li)->item(0);
    $rawAuthor = trim(preg_replace('/\s+/', ' ', $authNode ? $authNode->textContent : '저자 미상'));
    $rawAuthor = preg_replace('/\s*(저|역|글|그림).*$/u', '', $rawAuthor);

    $pubNode = $xpath->query('.//span[contains(@class,"info_pub")]', $li)->item(0);
    $publisher = trim(preg_replace('/\s+/', ' ', $pubNode ? $pubNode->textContent : '출판사'));

    $dateNode = $xpath->query('.//span[contains(@class,"info_date")]', $li)->item(0);
    $rawDate = trim(preg_replace('/\s+/', ' ', $dateNode ? $dateNode->textContent : ''));
    $relDate = date('Y/m/d');
    if (preg_match('/(\d{4})\D+(\d{1,2})/', $rawDate, $dm)) {
        $relDate = sprintf('%04d/%02d/01', (int)$dm[1], (int)$dm[2]);
    }

    $priceNode = $xpath->query('.//strong[contains(@class,"txt_num")]', $li)->item(0);
    $rawPrice = $priceNode ? preg_replace('/[^0-9]/', '', $priceNode->textContent) : '';
    $unitPrice = (int)$rawPrice > 0 ? (int)$rawPrice : 20000;

    $maxNum++;
    $b_id = "ISBN" . str_pad($maxNum, 4, '0', STR_PAD_LEFT);
    $name = mb_substr($rawName, 0, 95, 'UTF-8');
    $author = mb_substr(trim($rawAuthor) ?: '작가 미상', 0, 48, 'UTF-8');
    $cat = mb_substr($category, 0, 45, 'UTF-8');
    $desc = "{$publisher}에서 출간한 [{$cat}] 분야 인기 도서 《{$name}》입니다. ({$author} 저)";
    $stock = rand(50, 200);
    $cond = 'N';
    $link = "https://www.yes24.com/Product/Goods/{$goodsNo}";
    $coverFile = ensureBookCoverImage($b_id, $name, $author, $cat, $link, false);

    mysqli_stmt_bind_param($stmt, "ssisssissss", $b_id, $name, $unitPrice, $author, $desc, $cat, $stock, $relDate, $cond, $coverFile, $link);
    if (mysqli_stmt_execute($stmt)) {
        $insertCount++;
    }
}
mysqli_stmt_close($stmt);

if ($insertCount === 0) {
    echo json_encode([
        'success' => false,
        'message' => '이미 모든 추천 도서가 등록되어 있거나 새로운 도서를 찾지 못했습니다.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode([
    'success' => true,
    'message' => "YES24 공개 검색에서 인기 도서 {$insertCount}권과 표지를 성공적으로 수집해 추가했습니다!",
    'count' => $insertCount
], JSON_UNESCAPED_UNICODE);
exit;
?>