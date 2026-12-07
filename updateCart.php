<?php
/**
 * ============================================================================
 * [파일 개요] updateCart.php - 장바구니 수량 동기화 및 실시간 업데이트 처리 스크립트
 * ============================================================================
 * 1. 역할:
 *    - 장바구니 페이지(cart.php)에서 단일 상품의 수량 변경(`+`, `-`, 직접 입력)뿐 아니라,
 *      사용자가 [주문하기]를 눌렀을 때 화면 상의 '모든 도서의 수량 일괄 동기화(Batch Update)'를 수행합니다.
 *    - 사용자가 개별 [변경] 버튼을 일일이 누르지 않고 숫자를 바꾼 뒤 곧바로 [주문하기]를 누르더라도
 *      현재 화면에 입력된 수량이 100% 온전히 세션에 저장된 후 배송 정보 페이지로 넘어가도록 보장합니다.
 *    - 비동기(fetch/AJAX) 요청일 경우 JSON 응답을 반환하여 페이지 깜빡임 없이 실시간 소계/총액을 갱신합니다.
 *
 * 2. 연동 파일:
 *    - cart.php         : 수량 변경 요청 및 일괄 체크아웃 폼 전송
 *    - shippingInfo.php : action === 'checkout' 일 때 수량 동기화 후 직행하는 배송 정보 페이지
 *
 * 3. 주요 PHP/세션 개념 (교수님 질문 포인트 - ★수량 불일치 버그 해결 핵심★):
 *    - [UX 함정 해결: 개별 버튼 누락 문제 원천 차단]:
 *      일반 사용자는 수량을 수정한 뒤 행별 [변경] 버튼을 건너뛰고 하단 [주문하기]를 누르는 경향이 있습니다.
 *      이를 방지하기 위해 [주문하기] 클릭 시 화면 상의 모든 `quantities[id] = qty`를 POST로 전송받아
 *      세션의 모든 도서 수량을 일괄 덮어쓴 뒤 `shippingInfo.php`로 안전하게 리다이렉트합니다.
 *    - [안전한 수량 보정]:
 *      사용자가 0 이하의 값이나 음수, 문자를 입력하더라도 `max(1, min(999, (int)$qty))`로 안전하게 정규화합니다.
 * ============================================================================
 */

// 세션 시작 및 DB/보안 모듈 로드
require_once "./dbconn.php";

$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
          || (isset($_REQUEST['format']) && $_REQUEST['format'] === 'json');

// POST 요청만 허용
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    if ($isAjax) {
        http_response_code(405);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(["success" => false, "message" => "허용되지 않은 요청 방식입니다."], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header("Location: ./cart.php");
    exit;
}

// [보안 검증: Medium-01] CSRF 토큰 검증
$token = $_POST["csrf_token"] ?? "";
if (!verifyCsrfToken($token)) {
    if ($isAjax) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(["success" => false, "message" => "유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요."], JSON_UNESCAPED_UNICODE);
        exit;
    }
    die("<script>alert('유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.'); location.href='./cart.php';</script>");
}

if (!isset($_SESSION["cartlist"]) || !is_array($_SESSION["cartlist"])) {
    $_SESSION["cartlist"] = [];
}

// DB 실시간 재고 상한 조회 헬퍼
$getBookMaxQty = function (string $bookId) use ($conn): int {
    if (!$conn || $bookId === "") return 999;
    $stmt = mysqli_prepare($conn, "SELECT b_unitsInStock FROM book WHERE b_id = ? LIMIT 1");
    if (!$stmt) return 999;
    mysqli_stmt_bind_param($stmt, "s", $bookId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $stock = 999;
    if ($res && $row = mysqli_fetch_assoc($res)) {
        $s = (int)$row["b_unitsInStock"];
        $stock = ($s > 0) ? min(999, $s) : 1;
    }
    mysqli_stmt_close($stmt);
    return $stock;
};

// 요청 파라미터 수신 (POST 전용)
$action = $_POST["action"] ?? "update";
$redirect = $_POST["redirect"] ?? "";
$id = isset($_POST["id"]) ? trim($_POST["id"]) : "";
$quantity = isset($_POST["quantity"]) ? (int)$_POST["quantity"] : 1;
$quantities = $_POST["quantities"] ?? []; // 일괄 동기화용 배열 [ 'ISBN1234' => 3, ... ]
$clamped = false;

// ----------------------------------------------------------------------------
// [1] 다중 수량 일괄 동기화 (Batch Update) - [주문하기] 클릭 시 실행
// ----------------------------------------------------------------------------
if (!empty($quantities) && is_array($quantities)) {
    foreach ($quantities as $bId => $qty) {
        $safeBId = trim($bId);
        if (isset($_SESSION["cartlist"][$safeBId])) {
            $maxAllowed = $getBookMaxQty($safeBId);
            $normalizedQty = max(1, min($maxAllowed, (int)$qty));
            if ($normalizedQty < (int)$qty) $clamped = true;
            $_SESSION["cartlist"][$safeBId]["quantity"] = $normalizedQty;
        }
    }
}

// ----------------------------------------------------------------------------
// [2] 단일 도서 수량 변경 (+, -, update)
// ----------------------------------------------------------------------------
if (!empty($id) && isset($_SESSION["cartlist"][$id])) {
    $maxAllowed = $getBookMaxQty($id);
    if ($action === "plus") {
        $nextQty = (int)$_SESSION["cartlist"][$id]["quantity"] + 1;
        if ($nextQty > $maxAllowed) $clamped = true;
        $_SESSION["cartlist"][$id]["quantity"] = min($maxAllowed, $nextQty);
    } elseif ($action === "minus") {
        $_SESSION["cartlist"][$id]["quantity"] = max(1, (int)$_SESSION["cartlist"][$id]["quantity"] - 1);
    } elseif ($action === "update") {
        $norm = max(1, min($maxAllowed, $quantity));
        if ($norm < $quantity) $clamped = true;
        $_SESSION["cartlist"][$id]["quantity"] = $norm;
    }
}

// ----------------------------------------------------------------------------
// [3] 비동기 AJAX 요청 처리 (JSON 응답)
// ----------------------------------------------------------------------------

if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    $itemSubTotal = 0;
    if (!empty($id) && isset($_SESSION["cartlist"][$id])) {
        $itemSubTotal = (int)$_SESSION["cartlist"][$id]["unitPrice"] * (int)$_SESSION["cartlist"][$id]["quantity"];
    }

    $totalSum = 0;
    $totalCount = 0;
    foreach ($_SESSION["cartlist"] as $it) {
        $totalSum += (int)$it["unitPrice"] * (int)$it["quantity"];
        $totalCount += (int)$it["quantity"];
    }

    echo json_encode([
        "success" => true,
        "id" => $id,
        "quantity" => isset($_SESSION["cartlist"][$id]) ? $_SESSION["cartlist"][$id]["quantity"] : 0,
        "subTotal" => $itemSubTotal,
        "subTotalFormatted" => number_format($itemSubTotal) . "원",
        "totalSum" => $totalSum,
        "totalSumFormatted" => number_format($totalSum) . "원",
        "totalCount" => $totalCount,
        "clamped" => $clamped
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ----------------------------------------------------------------------------
// [4] 화면 이동 (리다이렉트 분기)
// ----------------------------------------------------------------------------
// 주문하기 버튼 클릭 시에는 즉시 배송정보 입력창으로 이동
if ($action === "checkout" || $redirect === "shippingInfo") {
    header("Location: ./shippingInfo.php");
    exit;
}

// 일반 수량 변경 시에는 장바구니 페이지로 복귀
header("Location: ./cart.php");
exit;
?>
