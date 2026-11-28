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

// 세션을 사용하여 장바구니 배열($_SESSION["cartlist"])에 접근하기 위해 세션 시작
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once "./model.php";

// GET 또는 POST 파라미터로 전달된 도서코드, 수량, 바로구매 여부 수신
$id = isset($_REQUEST["id"]) ? trim($_REQUEST["id"]) : "";
$quantity = isset($_REQUEST["quantity"]) ? max(1, (int)$_REQUEST["quantity"]) : 1;
$isBuyNow = !empty($_REQUEST["buy_now"]);

// 도서코드가 전달되지 않았으면 도서 목록 페이지로 돌려보냄
if (empty($id)) {
    header("Location: ./books.php");
    exit;
}

// DB에서 해당 도서코드의 도서 정보 조회
$book = getBookById($id);

// 만약 존재하지 않는 도서코드라면 경고창을 띄우고 도서 목록으로 이동
if (!$book) {
    echo "<script>
        alert('존재하지 않는 도서입니다.');
        location.href = './books.php';
    </script>";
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
    if (isset($_REQUEST["format"]) && $_REQUEST["format"] === "json") {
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
