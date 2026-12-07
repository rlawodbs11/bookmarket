<?php
/**
 * ============================================================================
 * [파일 개요] addCart.php - 장바구니에 도서 추가 및 '바로 구매' 분기 처리 스크립트
 * ============================================================================
 * 1. 역할:
 *    - 도서 상세 페이지(book.php)에서 [장바구니 담기] 또는 [바로 구매]를 눌렀을 때
 *      전달된 도서코드(?id=...)와 선택 수량(?quantity=...)을 받아 서버 세션(`$_SESSION["cartlist"]`)에 반영합니다.
 *    - [바로 구매(buy_now=1)] 요청인 경우, 장바구니 확인 페이지(cart.php)를 거치지 않고
 *      곧바로 배송 정보 입력 페이지(shippingInfo.php)로 다이렉트 리다이렉트하여 구매 동선을 최적화합니다.
 *    - 일반 장바구니 담기인 경우, 처리가 끝난 뒤 장바구니 목록(cart.php)으로 이동합니다.
 *
 * 2. 연동 파일:
 *    - book.php         : 도서 주문 및 바로 구매 요청 발송
 *    - model.php        : getBookById($id)로 도서의 유효성 검증 및 단가/도서명 조회
 *    - cart.php         : 일반 장바구니 담기 완료 후 이동 페이지
 *    - shippingInfo.php : 바로 구매 시 즉시 직행하는 배송지 입력 페이지
 *
 * 3. 주요 PHP/세션 개념 (교수님 질문 포인트 - ★매우 중요★):
 *    - [바로 구매 vs 장바구니 담기 분기]:
 *      사용자가 '바로 구매'를 원할 때 별도의 임시 세션을 분리하지 않고 동일한 장바구니 세션을 활용하되,
 *      `buy_now=1` 플래그를 확인하여 즉시 `shippingInfo.php`로 `header("Location: ...")` 점프시킵니다.
 *    - [수량 파라미터(quantity)의 안전한 처리]:
 *      클라이언트가 0 또는 음수를 보내더라도 `max(1, (int)$_REQUEST['quantity'])`로 1 이상을 보장합니다.
 * ============================================================================
 */

require_once "./model.php";

$isJsonRequest = (isset($_POST["format"]) && $_POST["format"] === "json") || (isset($_GET["format"]) && $_GET["format"] === "json");

// [보안 검증] POST 요청 및 CSRF 토큰 검증
if ($_SERVER["REQUEST_METHOD"] !== "POST" || !verifyCsrfToken($_POST["csrf_token"] ?? "")) {
    if ($isJsonRequest) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(["success" => false, "message" => "유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요."], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo "<script>alert('유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.'); location.href = './books.php';</script>";
    exit;
}

// POST 파라미터로 전달된 도서코드, 수량, 바로구매 여부 수신
$id = isset($_POST["id"]) ? trim($_POST["id"]) : "";
$quantity = isset($_POST["quantity"]) ? max(1, min(999, (int)$_POST["quantity"])) : 1;
$isBuyNow = !empty($_POST["buy_now"]);

// 도서코드가 전달되지 않았으면 도서 목록 페이지로 돌려보냄
if (empty($id)) {
    header("Location: ./books.php");
    exit;
}

// DB에서 해당 도서코드의 도서 정보 조회
$book = getBookById($id);

// 만약 존재하지 않는 도서코드라면 경고창을 띄우고 도서 목록으로 이동
if (!$book) {
    if ($isJsonRequest) {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(["success" => false, "message" => "존재하지 않는 도서입니다."], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo "<script>
        alert('존재하지 않는 도서입니다.');
        location.href = './books.php';
    </script>";
    exit;
}

// 품절 및 재고 초과 사전 검증
$availableStock = max(0, (int)($book["unitsInStock"] ?? 0));
$existingQty = isset($_SESSION["cartlist"][$id]["quantity"]) ? (int)$_SESSION["cartlist"][$id]["quantity"] : 0;
$requestedTotal = $isBuyNow ? $quantity : ($existingQty + $quantity);
if ($availableStock <= 0 || $requestedTotal > $availableStock) {
    $errMsg = ($availableStock <= 0)
        ? "현재 품절된 도서입니다."
        : "재고가 부족합니다. (현재 구매 가능 수량: {$availableStock}권)";
    if ($isJsonRequest) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(["success" => false, "message" => $errMsg], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $safeBookUrl = "./book.php?id=" . urlencode($id);
    echo "<script>alert(" . json_encode($errMsg, JSON_UNESCAPED_UNICODE) . "); location.href = " . json_encode($safeBookUrl) . ";</script>";
    exit;
}

// [장바구니 세션 초기화] 아직 장바구니 세션 배열이 생성되지 않았다면 빈 배열([])로 초기화
if (!isset($_SESSION["cartlist"]) || !is_array($_SESSION["cartlist"])) {
    $_SESSION["cartlist"] = [];
}

// [장바구니 담기 및 바로 구매 처리]
if ($isBuyNow) {
    // [바로 구매 모드]: 즉시 결제를 진행해야 하므로 해당 도서의 수량을 선택한 수량으로 즉시 설정/갱신
    $_SESSION["cartlist"][$id] = [
        "id" => $id,
        "name" => $book["name"],
        "unitPrice" => (int)$book["unitPrice"],
        "quantity" => $quantity,
        "author" => $book["author"],
        "category" => $book["category"],
        "filename" => $book["filename"] ?? ""
    ];

    // 장바구니(cart.php)를 거치지 않고 곧바로 배송 정보 입력 단계(shippingInfo.php)로 이동
    header("Location: ./shippingInfo.php");
    exit;
} else {
    // [일반 장바구니 담기 모드]:
    // 1) 이미 장바구니에 동일한 도서코드가 존재하는 경우 -> 기존 주문 수량에 선택 수량을 가산
    if (isset($_SESSION["cartlist"][$id])) {
        $_SESSION["cartlist"][$id]["quantity"] += $quantity;
    } else {
        // 2) 장바구니에 처음 담는 도서인 경우 -> 도서 정보 연관 배열 신규 등록
        $_SESSION["cartlist"][$id] = [
            "id" => $id,
            "name" => $book["name"],
            "unitPrice" => (int)$book["unitPrice"],
            "quantity" => $quantity,
            "author" => $book["author"],
            "category" => $book["category"],
            "filename" => $book["filename"] ?? ""
        ];
    }

    // 비동기 JSON 응답 요청인 경우 장바구니 총 수량 반환
    if ($isJsonRequest) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            "success" => true,
            "cart_total_count" => getSessionCartTotalCount()
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 장바구니 확인 페이지(cart.php)로 리다이렉트
    header("Location: ./cart.php");
    exit;
}
?>
