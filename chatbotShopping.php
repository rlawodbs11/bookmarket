<?php
/**
 * BookMarket 스마트 쇼핑·결제·주문·큐레이션·로드맵·리뷰 모듈
 */
// ============================================================================
// [2-1] AI 스마트 컨시어지: 화이트리스트 안전 권한 및 온프레미스 로컬 액션 모듈
// ============================================================================
// ※ 교수님 시연 핵심 (최소 권한 원칙 / Whitelist Action Pattern):
//    AI가 임의의 SQL을 실행하거나 회원(member) 민감정보를 수정/삭제하지 못하도록 원천 차단하고,
//    1) 본인 세션 장바구니($_SESSION['cartlist']) 제어 (book 테이블 존재 검증 필수)
//    2) 본인 주문/배송 조회 (Prepared Statement + sessionId 소유권 검증)
//    3) 도서 추천·예산 큐레이션·학습 로드맵·표지 매칭·날씨/외부 서점 연동
//    위 화이트리스트 액션만 안전하게 개방합니다.

function getCartSummaryMetrics(): array {
    $count = 0;
    $totalPrice = 0;
    $items = [];
    if (isset($_SESSION['cartlist']) && is_array($_SESSION['cartlist'])) {
        foreach ($_SESSION['cartlist'] as $id => $item) {
            $qty = max(1, (int)($item['quantity'] ?? 1));
            $price = (int)($item['unitPrice'] ?? 0);
            $sub = $price * $qty;
            $count += $qty;
            $totalPrice += $sub;
            $items[] = [
                'id' => $item['id'] ?? $id,
                'name' => $item['name'] ?? '',
                'unitPrice' => $price,
                'quantity' => $qty,
                'subtotal' => $sub
            ];
        }
    }
    return ['count' => $count, 'totalPrice' => $totalPrice, 'items' => $items];
}

function escHtml(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function conciergeReply(string $reply, string $engine, string $label, array $extra = []): array {
    return array_merge(['reply' => $reply, 'engine' => $engine, 'engine_label' => $label], $extra);
}

function fetchBookRowById($conn, string $bookId): ?array {
    if (!$conn || $bookId === '') return null;
    $stmt = mysqli_prepare($conn, "SELECT b_id, b_name, b_unitPrice, b_author, b_category, b_fileName, b_unitsInStock FROM book WHERE b_id = ? LIMIT 1");
    if (!$stmt) return null;
    mysqli_stmt_bind_param($stmt, "s", $bookId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($res) ?: null;
    mysqli_stmt_close($stmt);
    return $row;
}

function addBookRowToSessionCart(array $row, int $qty): void {
    if (!isset($_SESSION['cartlist']) || !is_array($_SESSION['cartlist'])) {
        $_SESSION['cartlist'] = [];
    }
    $id = $row['b_id'];
    if (isset($_SESSION['cartlist'][$id])) {
        $_SESSION['cartlist'][$id]['quantity'] += $qty;
    } else {
        $_SESSION['cartlist'][$id] = [
            'id' => $id, 'name' => $row['b_name'], 'unitPrice' => (int)$row['b_unitPrice'],
            'quantity' => $qty, 'author' => $row['b_author'], 'category' => $row['b_category'],
            'filename' => $row['b_fileName'] ?? ''
        ];
    }
}

function findBestBookByNaturalQuery($conn, string $msgLower, string $stopRegex): array {
    $cleaned = preg_replace($stopRegex, ' ', $msgLower);
    $keywords = [];
    foreach (preg_split('/\s+/u', trim((string)$cleaned)) as $w) {
        $w = trim($w);
        if (mb_strlen($w) >= 2) $keywords[] = $w;
    }
    if (empty($keywords) || !$conn) {
        return ['keywords' => $keywords, 'book' => null];
    }
    $resAll = @mysqli_query($conn, "SELECT b_id, b_name, b_unitPrice, b_author, b_category, b_fileName, b_unitsInStock FROM book");
    $bestBook = null;
    $bestScore = 0;
    if ($resAll) {
        while ($r = mysqli_fetch_assoc($resAll)) {
            $haystack = mb_strtolower($r['b_name'] . ' ' . $r['b_author'] . ' ' . $r['b_category']);
            $score = 0;
            foreach ($keywords as $kw) {
                if (mb_strpos($haystack, $kw) !== false) {
                    $score += (mb_strpos(mb_strtolower($r['b_name']), $kw) !== false) ? 3 : 1;
                }
            }
            if ($score > $bestScore || ($score > 0 && $score === $bestScore && (int)$r['b_unitsInStock'] > (int)($bestBook['b_unitsInStock'] ?? -1))) {
                $bestScore = $score;
                $bestBook = $r;
            }
        }
    }
    return ['keywords' => $keywords, 'book' => ($bestScore > 0 ? $bestBook : null)];
}

function buildInlineCheckoutPrepareResponse($conn): array {
    if (empty($_SESSION['sessionId'])) {
        return conciergeReply(
            "🔒 **주문 및 결제는 로그인 후 이용하실 수 있습니다.**\n\n로그인하시면 주문 후 **내 주문 내역**과 **실시간 배송 조회**에서 언제든 다시 확인하실 수 있습니다.\n\n👉 [🔐 로그인 하러가기](./login.php) [👤 회원가입](./addMember.php)",
            'security_guard', '🛡️ 로그인 필요'
        );
    }

    $metrics = getCartSummaryMetrics();
    if ($metrics['count'] === 0) {
        return conciergeReply(
            "🛒 현재 장바구니가 비어 있어 결제를 준비할 수 없습니다.\n먼저 원하시는 도서를 검색해 장바구니에 담아주세요!\n\n👉 [📚 전체 도서 보기](./books.php)",
            'concierge_checkout', '💳 바로 결제'
        );
    }

    $token = bin2hex(random_bytes(16));
    $_SESSION['bm_checkout_token'] = $token;

    $prev = $_SESSION['shipping'] ?? [];
    $defaultName = trim((string)($prev['name'] ?? ''));
    $defaultPhone = trim((string)($prev['phone'] ?? ''));
    $defaultAddress = trim((string)($prev['addressName'] ?? ''));
    $defaultZip = trim((string)($prev['zipCode'] ?? ''));
    $defaultDate = trim((string)($prev['shippingDate'] ?? date('Y-m-d', strtotime('+3 days'))));

    if ($defaultName === '' && $conn) {
        $stmt = mysqli_prepare($conn, "SELECT name, phone, address FROM member WHERE id = ? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $_SESSION['sessionId']);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($res && $mRow = mysqli_fetch_assoc($res)) {
                $defaultName = (string)($mRow['name'] ?? '');
                $defaultPhone = (string)($mRow['phone'] ?? '');
                $defaultAddress = (string)($mRow['address'] ?? '');
            }
            mysqli_stmt_close($stmt);
        }
    }

    $itemsHtml = '';
    $itemsSummaryText = '';
    foreach ($metrics['items'] as $idx => $item) {
        $qty = (int)$item['quantity'];
        $subFmt = number_format((int)$item['subtotal']);
        $itemsHtml .= "<div class=\"bm-checkout-item\"><span>" . escHtml((string)$item['name']) . " × {$qty}권</span><strong>{$subFmt}원</strong></div>";
        $itemsSummaryText .= ($idx + 1) . ". {$item['name']} ({$qty}권, {$subFmt}원)\n";
    }

    $shipInfo = function_exists('calculateShippingFee') ? calculateShippingFee($conn, $metrics['totalPrice']) : ['fee' => 0, 'label' => '무료배송'];
    $grandTotal = $metrics['totalPrice'] + (int)$shipInfo['fee'];
    $totalFmt = number_format($grandTotal);
    $shipLabel = escHtml($shipInfo['label']);
    $richHtml = "<div class=\"bm-checkout-card\">"
        . "<div class=\"bm-checkout-card-hdr\"><strong>주문 확인 및 결제 준비</strong><span>총 {$metrics['count']}권 · {$shipLabel}</span></div>"
        . "<div class=\"bm-checkout-items\">{$itemsHtml}</div>"
        . "<div class=\"bm-checkout-total\"><span>총 결제 예정 금액</span><strong>{$totalFmt}원</strong></div>"
        . "<form class=\"bm-checkout-form\" onsubmit=\"return window.bmSubmitInlineCheckout(event, this);\">"
        . "<input type=\"hidden\" name=\"token\" value=\"" . escHtml($token) . "\">"
        . "<div class=\"bm-checkout-grid\">"
        . "<input type=\"text\" name=\"name\" class=\"bm-checkout-input\" placeholder=\"수령인 성명\" value=\"" . escHtml($defaultName) . "\" required>"
        . "<input type=\"text\" name=\"phone\" class=\"bm-checkout-input\" placeholder=\"연락처 (예: 010-1234-5678)\" value=\"" . escHtml($defaultPhone) . "\" required>"
        . "</div>"
        . "<input type=\"text\" name=\"address\" class=\"bm-checkout-input\" placeholder=\"배송지 주소 (도로명/지번, 상세주소)\" value=\"" . escHtml($defaultAddress) . "\" required>"
        . "<div class=\"bm-checkout-grid\">"
        . "<input type=\"text\" name=\"zipCode\" class=\"bm-checkout-input\" placeholder=\"우편번호 (선택)\" value=\"" . escHtml($defaultZip) . "\">"
        . "<input type=\"date\" name=\"shippingDate\" class=\"bm-checkout-input\" value=\"" . escHtml($defaultDate) . "\" required>"
        . "</div>"
        . "<div class=\"bm-checkout-actions\">"
        . "<button type=\"submit\" class=\"bm-checkout-submit\">결제 완료 (주문 확정)</button>"
        . "<a href=\"./shippingInfo.php\" class=\"bm-checkout-alt\">배송 페이지에서 입력</a>"
        . "</div></form></div>";

    return conciergeReply(
        "💳 **결제 준비가 완료되었습니다.**\n\n{$itemsSummaryText}총 결제 예정 금액은 **{$totalFmt}원**({$shipInfo['label']})입니다.\n아래 카드에서 배송 정보를 확인하신 뒤 **`결제 완료 (주문 확정)`** 버튼을 눌러 주문을 마무리해 주세요.",
        'concierge_checkout', '💳 결제 준비',
        ['rich_html' => $richHtml, 'checkout_ready' => true, 'checkout_token' => $token]
    );
}

function executeInlineCheckoutConfirm(array $checkoutData, $conn): array {
    if (empty($_SESSION['sessionId'])) {
        return conciergeReply("🔒 **주문 및 결제는 로그인 후 이용하실 수 있습니다.**\n\n👉 [🔐 로그인 하러가기](./login.php)", 'security_guard', '🛡️ 로그인 필요');
    }

    $cartList = isset($_SESSION['cartlist']) && is_array($_SESSION['cartlist']) ? $_SESSION['cartlist'] : [];
    if (empty($cartList)) {
        return conciergeReply("⚠️ 장바구니가 비어 있어 결제를 완료할 수 없습니다.", 'concierge_checkout', '💳 결제 안내');
    }

    $sessionToken = (string)($_SESSION['bm_checkout_token'] ?? '');
    $reqToken = (string)($checkoutData['token'] ?? '');
    if ($sessionToken === '' || $reqToken === '' || !hash_equals($sessionToken, $reqToken)) {
        return conciergeReply(
            "🛡️ 결제 확인 토큰이 만료되었거나 유효하지 않습니다. 다시 `[💳 바로 결제 준비](action:prepare_checkout:go)`를 눌러 최신 주문서를 열어주세요.",
            'concierge_checkout', '🛡️ 결제 검증'
        );
    }

    $customerName = trim((string)($checkoutData['name'] ?? ''));
    $phone = trim((string)($checkoutData['phone'] ?? ''));
    $address = trim((string)($checkoutData['address'] ?? ''));
    $zipCode = trim((string)($checkoutData['zipCode'] ?? ''));
    $shippingDate = trim((string)($checkoutData['shippingDate'] ?? date('Y-m-d', strtotime('+3 days'))));

    if ($customerName === '' || $phone === '' || $address === '') {
        return conciergeReply("⚠️ 수령인 성명, 연락처, 배송지 주소를 모두 입력해 주세요.", 'concierge_checkout', '💳 결제 안내');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $shippingDate)) {
        $shippingDate = date('Y-m-d', strtotime('+3 days'));
    }
    if (!$conn) {
        return conciergeReply("⚠️ 데이터베이스 연결 오류가 발생했습니다. 잠시 후 다시 시도해 주세요.", 'concierge_checkout', '💳 결제 오류');
    }

    $orderId = "BM" . date("Ymd") . "-" . strtoupper(substr(md5(uniqid((string)mt_rand(), true)), 0, 6));
    $memberId = (string)$_SESSION['sessionId'];
    $country = '대한민국';
    $orderDate = date("Y/m/d H:i:s");
    $orderIp = substr((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
    ensureDeliveryColumns($conn);
    $trackingInfo = generateVirtualTracking($orderId);
    $courierName = $trackingInfo['courier_name'];
    $trackingNumber = $trackingInfo['tracking_number'];

    $metrics = getCartSummaryMetrics();
    $shipInfo = function_exists('calculateShippingFee') ? calculateShippingFee($conn, $metrics['totalPrice']) : ['fee' => 0, 'label' => '무료배송'];
    $totalPrice = $metrics['totalPrice'] + (int)$shipInfo['fee'];
    $totalCount = $metrics['count'];

    mysqli_begin_transaction($conn);
    try {
        $stmtOrder = mysqli_prepare($conn, "INSERT INTO orders (order_id, member_id, customer_name, phone, country, zip_code, address, shipping_date, courier_name, tracking_number, total_price, status, order_date, order_ip) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '주문완료', ?, ?)");
        if (!$stmtOrder) throw new Exception('주문 마스터 준비 실패');
        mysqli_stmt_bind_param($stmtOrder, "ssssssssssiss", $orderId, $memberId, $customerName, $phone, $country, $zipCode, $address, $shippingDate, $courierName, $trackingNumber, $totalPrice, $orderDate, $orderIp);
        if (!mysqli_stmt_execute($stmtOrder)) {
            mysqli_stmt_close($stmtOrder);
            throw new Exception('주문 마스터 저장 실패');
        }
        mysqli_stmt_close($stmtOrder);

        $stmtBookPrice = mysqli_prepare($conn, "SELECT b_name, b_unitPrice FROM book WHERE b_id = ? LIMIT 1");
        $stmtItem = mysqli_prepare($conn, "INSERT INTO order_item (order_id, b_id, b_name, unit_price, quantity, total_price) VALUES (?, ?, ?, ?, ?, ?)");
        $stmtStock = mysqli_prepare($conn, "UPDATE book SET b_unitsInStock = b_unitsInStock - ? WHERE b_id = ? AND b_unitsInStock >= ?");
        if (!$stmtBookPrice || !$stmtItem || !$stmtStock) throw new Exception('주문 상세/재고 쿼리 준비 실패');

        $verifiedSubtotal = 0;
        $verifiedCount = 0;
        foreach ($cartList as $bId => $item) {
            $qty = max(1, (int)($item['quantity'] ?? 1));
            mysqli_stmt_bind_param($stmtBookPrice, "s", $bId);
            mysqli_stmt_execute($stmtBookPrice);
            $resBk = mysqli_stmt_get_result($stmtBookPrice);
            $bkRow = $resBk ? mysqli_fetch_assoc($resBk) : null;
            if (!$bkRow) throw new Exception("도서 [{$bId}] 정보를 찾을 수 없어 주문을 완료할 수 없습니다.");

            $bName = (string)$bkRow['b_name'];
            $uPrice = (int)$bkRow['b_unitPrice'];
            $subTot = $uPrice * $qty;
            $verifiedSubtotal += $subTot;
            $verifiedCount += $qty;

            mysqli_stmt_bind_param($stmtItem, "sssiii", $orderId, $bId, $bName, $uPrice, $qty, $subTot);
            if (!mysqli_stmt_execute($stmtItem)) throw new Exception("주문 품목 저장 실패 ({$bName})");

            mysqli_stmt_bind_param($stmtStock, "isi", $qty, $bId, $qty);
            mysqli_stmt_execute($stmtStock);
            if (mysqli_stmt_affected_rows($stmtStock) === 0) {
                throw new Exception("도서 [{$bName}]의 재고가 부족하여 주문을 완료할 수 없습니다.");
            }
        }
        mysqli_stmt_close($stmtBookPrice);
        mysqli_stmt_close($stmtItem);
        mysqli_stmt_close($stmtStock);

        $shipInfo = function_exists('calculateShippingFee') ? calculateShippingFee($conn, $verifiedSubtotal) : ['fee' => 0, 'label' => '무료배송'];
        $totalPrice = $verifiedSubtotal + (int)$shipInfo['fee'];
        $totalCount = $verifiedCount;
        $stmtUpTotal = mysqli_prepare($conn, "UPDATE orders SET total_price = ? WHERE order_id = ?");
        if ($stmtUpTotal) {
            mysqli_stmt_bind_param($stmtUpTotal, "is", $totalPrice, $orderId);
            mysqli_stmt_execute($stmtUpTotal);
            mysqli_stmt_close($stmtUpTotal);
        }
        mysqli_commit($conn);
    } catch (Exception $e) {
        mysqli_rollback($conn);
        return conciergeReply("⚠️ **결제를 완료하지 못했습니다:** " . $e->getMessage(), 'concierge_checkout', '💳 결제 실패');
    }

    $_SESSION['cartlist'] = [];
    unset($_SESSION['bm_checkout_token'], $_SESSION['shipping']);

    $totalFmt = number_format($totalPrice);
    $trackHref = "./trackDelivery.php?order_id=" . urlencode($orderId);
    $receiptHtml = "<div class=\"bm-checkout-receipt\">"
        . "<div class=\"bm-checkout-receipt-hdr\"><strong>주문이 완료되었습니다</strong><span class=\"badge bg-success\">주문완료</span></div>"
        . "<div class=\"bm-checkout-receipt-body\">"
        . "<div><span>주문번호</span><strong>" . escHtml($orderId) . "</strong></div>"
        . "<div><span>택배사 / 운송장</span><span class=\"font-monospace\">" . escHtml($courierName) . " · " . escHtml($trackingNumber) . "</span></div>"
        . "<div><span>수령인</span><span>" . escHtml($customerName) . " (" . escHtml(maskTrackerPhone($phone)) . ")</span></div>"
        . "<div><span>배송 예정일</span><span>" . escHtml($shippingDate) . "</span></div>"
        . "<div><span>총 결제 금액</span><strong class=\"text-primary\">{$totalFmt}원 ({$totalCount}권)</strong></div>"
        . "</div></div>";

    return conciergeReply(
        "✅ **주문이 정상적으로 완료되었습니다!**\n- 주문번호: **{$orderId}**\n- 가상 운송장: **{$courierName} ({$trackingNumber})**\n- 결제 금액: **{$totalFmt}원** ({$totalCount}권)\n\n[🚚 실시간 배송 조회]({$trackHref}) [📦 내 주문 내역 확인](./myOrders.php) [📚 계속 쇼핑하기](./books.php)",
        'concierge_checkout', '💳 결제 완료',
        [
            'rich_html' => $receiptHtml,
            'order_id' => $orderId,
            'tracking_number' => $trackingNumber,
            'cart_action' => ['type' => 'clear', 'cart_total_count' => 0, 'cart_total_price' => 0]
        ]
    );
}

function handleSmartConciergeAction(string $msg, $conn, string $reqMode, array $checkoutData = []): ?array {
    $msgLower = mb_strtolower($msg);

    // ------------------------------------------------------------------------
    // [권한 4] 누락된 도서 표지 이미지 일괄 자동 매칭/복구 (YES24 실물 표지 + SVG 폴백)
    // ------------------------------------------------------------------------
    if (preg_match('/^__SYNC_COVERS__(?::[a-z0-9_]+)?$/i', $msg)
        || (preg_match('/(표지|이미지|썸네일|커버)/u', $msgLower) && preg_match('/(채워|복구|매칭|동기화|업데이트|가져와|넣어|추가|생성|없)/u', $msgLower))) {
        if (!function_exists('syncMissingBookCovers')) {
            return conciergeReply("⚠️ 도서 표지 동기화 모듈(`model.php`)을 불러오지 못했습니다.", 'concierge_covers', '🖼️ AI 표지 엔진');
        }
        $stats = syncMissingBookCovers();
        return conciergeReply(
            "🖼️ **도서 표지 이미지 자동 매칭을 완료했습니다!**\n\n- 전체 등록 도서: **{$stats['total']}권**\n"
            . "- 새로 채워진 표지: **{$stats['updated']}권** (YES24 실물 **{$stats['yes24']}권** / 3D SVG **{$stats['svg']}권**)\n"
            . "- 기존 보유 표지: **{$stats['already']}권**\n\n👉 [📚 도서 목록에서 표지 확인하기](./books.php)",
            'concierge_covers', '🖼️ AI 표지 엔진', ['cover_sync' => $stats]
        );
    }

    // ------------------------------------------------------------------------
    // [권한 5] 추천 도서 묶음 일괄 장바구니 담기 (__ADD_BUNDLE__:ISBN1_ISBN2...)
    // ------------------------------------------------------------------------
    if (preg_match('/^__ADD_BUNDLE__:([A-Za-z0-9_\-]+)$/i', $msg, $bm)) {
        return executeSafeAddBundle(array_values(array_filter(array_unique(explode('_', $bm[1])))), $conn);
    }

    // ------------------------------------------------------------------------
    // [기능 #4 & #3 & 외부연동 & 리뷰] 각 컨시어지 핸들러 위임
    // ------------------------------------------------------------------------
    if (($res = handleLearningRoadmap($msg, $conn)) !== null) return $res;
    if (($res = handleBudgetCurator($msg, $conn)) !== null) return $res;
    if (preg_match('/^__REQUEST_BOOK__:([a-z0-9_]+)$/i', $msg) || preg_match('/(입고\s*(?:요청|신청))/u', $msgLower)) {
        return handleBookStockRequest($conn, $msg);
    }
    if (($res = handleExternalBookSearch($msg, $conn)) !== null) return $res;
    if (($res = handleWeatherBookConcierge($msg, $conn)) !== null) return $res;
    if (($res = handleReviewInquiry($msg, $conn)) !== null) return $res;
    if (($res = handleWishlistConcierge($msg, $conn)) !== null) return $res;
    if (($res = handleBookCompareConcierge($msg, $conn)) !== null) return $res;
    if (($res = handleQnaWriteConcierge($msg, $conn)) !== null) return $res;

    // ------------------------------------------------------------------------
    // [권한 2-0] 인라인 결제 준비 & 결제 완료 / 원클릭 바로 주문 (__ORDER_NOW__)
    // ------------------------------------------------------------------------
    if (preg_match('/^__CONFIRM_CHECKOUT__$/i', $msg)) return executeInlineCheckoutConfirm($checkoutData, $conn);
    if (preg_match('/^__PREPARE_CHECKOUT__(?::[a-z0-9_]+)?$/i', $msg)) return buildInlineCheckoutPrepareResponse($conn);

    if (preg_match('/^__ORDER_NOW__:([A-Za-z0-9_\-]+)(?::(\d+))?$/i', $msg, $om)) {
        $qty = isset($om[2]) ? max(1, min(99, (int)$om[2])) : 1;
        $orderRes = executeSafeAddCartById(trim($om[1]), $qty, $conn);
        if (!empty($orderRes['cart_action'])) {
            $prepRes = buildInlineCheckoutPrepareResponse($conn);
            $prepRes['cart_action'] = $orderRes['cart_action'];
            $prepRes['reply'] = "✅ **장바구니에 도서를 담고 바로 결제 준비를 완료했습니다.**\n\n" . $prepRes['reply'];
            return $prepRes;
        }
        return $orderRes;
    }

    $isCheckoutHowTo = preg_match('/(어떻게|방법|메뉴|절차|취소)/u', $msgLower);
    if (!$isCheckoutHowTo && !preg_match('/(담아|넣어|추가|비워|초기화|조회|확인|상태|내역)/u', $msgLower)
        && preg_match('/(결제\s*(준비|해줘|할게|진행|완료|하기)|장바구니\s*(주문|결제)|바로\s*(주문|결제)|지금\s*(주문|결제)|주문\s*(할게|진행|완료|결제))/u', $msgLower)) {
        return buildInlineCheckoutPrepareResponse($conn);
    }

    // ------------------------------------------------------------------------
    // [권한 2-A] 원클릭 장바구니 담기 직접 명령 (__ADD_CART__:도서코드)
    // ------------------------------------------------------------------------
    if (preg_match('/^__ADD_CART__:([A-Za-z0-9_\-]+)(?::(\d+))?$/i', $msg, $m)) {
        return executeSafeAddCartById(trim($m[1]), isset($m[2]) ? max(1, min(99, (int)$m[2])) : 1, $conn);
    }

    // ------------------------------------------------------------------------
    // [권한 2-B] 장바구니 비우기 명령
    // ------------------------------------------------------------------------
    if (preg_match('/(장바구니|카트)\s*(모두|전체|다)?\s*(비워|초기화|삭제|다\s*지워|비우기)/u', $msgLower)) {
        $_SESSION['cartlist'] = [];
        return conciergeReply(
            "🗑️ **장바구니를 깔끔하게 비웠습니다!**\n\n현재 장바구니에 담긴 도서는 **0권**입니다.\n새로운 도서를 찾고 싶으시면 언제든 추천해 달라고 말씀해 주세요!\n\n👉 [📚 도서 목록 둘러보기](./books.php)",
            'concierge_cart', '🛒 AI 쇼핑 컨시어지',
            ['cart_action' => ['type' => 'clear', 'cart_total_count' => 0, 'cart_total_price' => 0]]
        );
    }

    // ------------------------------------------------------------------------
    // [권한 2-C] 장바구니 브리핑 / 현황 / 총액 조회
    // ------------------------------------------------------------------------
    $isHowToOrder = preg_match('/(어떻게|방법|메뉴|절차)/u', $msgLower);
    if (!$isHowToOrder && !preg_match('/(담아|넣어|추가|비워|초기화)/u', $msgLower) && preg_match('/(내\s*장바구니|장바구니\s*(?:현황|확인|조회|브리핑|목록|뭐|얼마|총|합계|몇\s*권)|장바구니(?:에|안|속)\s*(?:뭐|뭘|어떤|있|얼마|담긴|들어)|카트\s*(?:확인|조회|브리핑|뭐|얼마))/u', $msgLower)) {
        $metrics = getCartSummaryMetrics();
        if ($metrics['count'] === 0) {
            $recText = "";
            if ($conn && ($resTop = @mysqli_query($conn, "SELECT b_id, b_name, b_unitPrice FROM book WHERE b_unitsInStock > 0 ORDER BY b_unitsInStock DESC LIMIT 3")) && mysqli_num_rows($resTop) > 0) {
                $recText = "\n\n**🔥 바로 담아볼 만한 인기 도서**\n";
                while ($r = mysqli_fetch_assoc($resTop)) {
                    $recText .= "- 《{$r['b_name']}》 (" . number_format((int)$r['b_unitPrice']) . "원) [🛒 바로 담기](action:add_cart:{$r['b_id']})\n";
                }
            }
            return conciergeReply(
                "🛒 **내 장바구니 브리핑**\n\n현재 장바구니가 비어 있습니다. (**0권 / 0원**){$recText}\n\n👉 [📚 전체 도서 보러가기](./books.php)",
                'concierge_cart', '🛒 AI 쇼핑 컨시어지',
                ['cart_action' => ['type' => 'briefing', 'cart_total_count' => 0, 'cart_total_price' => 0]]
            );
        }

        $lines = "🛒 **내 장바구니 실시간 브리핑**\n\n";
        foreach ($metrics['items'] as $idx => $item) {
            $lines .= ($idx + 1) . ". **[《{$item['name']}》](./book.php?id={$item['id']})**\n"
                    . "   · 수량: **{$item['quantity']}권** | 단가: " . number_format($item['unitPrice']) . "원 | 소계: **" . number_format($item['subtotal']) . "원**\n";
        }
        $shipInfo = function_exists('calculateShippingFee') ? calculateShippingFee($conn, $metrics['totalPrice']) : ['fee' => 0, 'label' => '무료배송'];
        $grandTotal = $metrics['totalPrice'] + (int)$shipInfo['fee'];
        $lines .= "\n📦 **총 수량: {$metrics['count']}권** / 💰 **총 결제 예정 금액: " . number_format($grandTotal) . "원** *(배송비: {$shipInfo['label']})*\n\n👉 [🛒 장바구니 이동](./cart.php) [💳 바로 결제 준비](action:prepare_checkout:go)";
        return conciergeReply($lines, 'concierge_cart', '🛒 AI 쇼핑 컨시어지', [
            'cart_action' => ['type' => 'briefing', 'cart_total_count' => $metrics['count'], 'cart_total_price' => $grandTotal]
        ]);
    }

    // ------------------------------------------------------------------------
    // [권한 2-D] 자연어 도서 장바구니 담기 (예: "JSP 책 2권 장바구니에 담아줘")
    // ------------------------------------------------------------------------
    if (!$isHowToOrder && preg_match('/((장바구니|카트)(에|로)?\s*(담아|넣어|추가)|담아줘|넣어줘)/u', $msgLower)) {
        if (!$conn) return conciergeReply("⚠️ 데이터베이스 연결 상태가 원활하지 않아 도서를 조회할 수 없습니다.", 'concierge_cart', '🛒 AI 쇼핑 컨시어지');

        $qty = preg_match('/(\d+)\s*(권|개)/u', $msgLower, $qm) ? max(1, min(99, (int)$qm[1])) : 1;
        if (preg_match('/(ISBN[A-Za-z0-9]+)/i', $msg, $im)) return executeSafeAddCartById(strtoupper($im[1]), $qty, $conn);

        $match = findBestBookByNaturalQuery($conn, $msgLower, '/(장바구니에?|장바구니로|카트에?|카트로|담아줘|넣어줘|추가해줘|담아|넣어|추가|해줘|해주세요|좀|책|도서|이거|그거|\d+\s*(권|개))/u');
        if (empty($match['keywords'])) {
            $btns = "";
            if ($resList = @mysqli_query($conn, "SELECT b_id, b_name, b_unitPrice FROM book WHERE b_unitsInStock > 0 ORDER BY b_unitsInStock DESC LIMIT 4")) {
                while ($r = mysqli_fetch_assoc($resList)) {
                    $btns .= "- 《{$r['b_name']}》 (" . number_format((int)$r['b_unitPrice']) . "원) [🛒 바로 담기](action:add_cart:{$r['b_id']})\n";
                }
            }
            return conciergeReply("🤔 어떤 책을 장바구니에 담아드릴까요?\n\n아래 버튼을 누르시거나 **\"JSP 책 장바구니에 담아줘\"**처럼 책 제목을 말씀해 주세요!\n\n{$btns}", 'concierge_cart', '🛒 AI 쇼핑 컨시어지');
        }
        if ($match['book']) return executeSafeAddCartById($match['book']['b_id'], $qty, $conn, $match['book']);
        return conciergeReply("😅 입력하신 키워드(**" . escHtml(implode(' ', $match['keywords'])) . "**)와 일치하는 판매 도서를 찾지 못했습니다.\n\n👉 [📚 전체 도서 목록 보기](./books.php)", 'concierge_cart', '🛒 AI 쇼핑 컨시어지');
    }

    // ------------------------------------------------------------------------
    // [권한 3] 개인 주문 및 배송 상태 안전 조회 (Prepared Statement + 본인 소유권 검증)
    // ------------------------------------------------------------------------
    $hasOrderId = preg_match('/\b(BM\d{8}-[A-Z0-9]{6})\b/i', $msg, $orderIdMatch);
    if ($hasOrderId || preg_match('/(내\s*주문|주문\s*내역|주문\s*조회|주문\s*확인|주문\s*상태|배송\s*조회|배송\s*상태|배송\s*현황|배송\s*어디|내\s*배송)/u', $msgLower)) {
        if (!$conn) return conciergeReply("⚠️ 데이터베이스 연결 오류로 주문 내역을 조회할 수 없습니다.", 'concierge_order', '📦 안전 주문 조회');

        $currentMemberId = $_SESSION['sessionId'] ?? '';
        $orders = [];
        ensureDeliveryColumns($conn);

        if ($hasOrderId) {
            $targetOrderId = strtoupper($orderIdMatch[1]);
            $stmt = mysqli_prepare($conn, "SELECT order_id, member_id, customer_name, phone, address, shipping_date, courier_name, tracking_number, total_price, status, order_date FROM orders WHERE order_id = ? LIMIT 1");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "s", $targetOrderId);
                mysqli_stmt_execute($stmt);
                $res = mysqli_stmt_get_result($stmt);
                if ($row = mysqli_fetch_assoc($res)) {
                    // 소유권 검증: 회원 주문인데 다른 회원이 조회 시도 시 차단 (단, admin 예외)
                    if (!empty($row['member_id']) && $currentMemberId !== 'admin' && $row['member_id'] !== $currentMemberId) {
                        mysqli_stmt_close($stmt);
                        return conciergeReply("🔒 **접근 제한 (개인정보 보호)**\n\n해당 주문번호(`{$targetOrderId}`)는 다른 회원의 주문입니다. 본인 계정으로 로그인한 상태에서만 상세 내역을 조회할 수 있습니다.\n\n👉 [🔐 로그인 하러가기](./login.php)", 'security_guard', '🛡️ 보안 접근 제어');
                    }
                    $orders[] = ensureOrderTrackingAssigned($conn, $row);
                }
                mysqli_stmt_close($stmt);
            }
        } elseif (!empty($currentMemberId)) {
            $stmt = mysqli_prepare($conn, "SELECT order_id, member_id, customer_name, phone, address, shipping_date, courier_name, tracking_number, total_price, status, order_date FROM orders WHERE member_id = ? ORDER BY order_date DESC LIMIT 3");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "s", $currentMemberId);
                mysqli_stmt_execute($stmt);
                $res = mysqli_stmt_get_result($stmt);
                while ($row = mysqli_fetch_assoc($res)) $orders[] = ensureOrderTrackingAssigned($conn, $row);
                mysqli_stmt_close($stmt);
            }
        } else {
            return conciergeReply("🔒 **개인정보 보호를 위해 로그인이 필요합니다**\n\n주문 내역 및 실시간 배송 현황은 **로그인 상태**에서 본인 계정의 주문만 안전하게 조회할 수 있습니다.\n\n👉 [🔐 로그인 하러가기](./login.php) [🚚 배송 조회 페이지](./trackDelivery.php)", 'concierge_order', '🛡️ 안전 주문 조회');
        }

        if (empty($orders)) {
            return conciergeReply("📦 **주문 내역 조회 결과**\n\n조회된 주문 내역이 아직 없습니다.\n마음에 드는 도서를 장바구니에 담아 첫 주문을 시작해 보세요!\n\n👉 [📚 도서 둘러보기](./books.php)", 'concierge_order', '📦 안전 주문 조회');
        }

        $reply = "📦 **고객님의 최근 주문 및 배송 상태 브리핑**\n\n";
        $trackCardsHtml = '';
        foreach ($orders as $ord) {
            $tl = buildVirtualDeliveryTimeline($ord);
            $statusEmoji = ($ord['status'] === '배송완료') ? '✅' : (($ord['status'] === '주문취소') ? '❌' : '🚚');
            $reply .= "- **주문번호: `{$ord['order_id']}`** ({$statusEmoji} **{$ord['status']}**)\n"
                    . "  · 택배사/운송장: **{$tl['courier_name']}** (`{$tl['tracking_number']}`)\n"
                    . "  · 배송 현황: {$tl['current_summary']}\n"
                    . "  · 주문일시: {$ord['order_date']} | 결제금액: **" . number_format((int)$ord['total_price']) . "원**\n"
                    . "  · 수령인: {$ord['customer_name']} (" . maskTrackerPhone($ord['phone']) . ")\n";

            if ($stmtItem = mysqli_prepare($conn, "SELECT b_name, quantity, total_price FROM order_item WHERE order_id = ?")) {
                mysqli_stmt_bind_param($stmtItem, "s", $ord['order_id']);
                mysqli_stmt_execute($stmtItem);
                $resItem = mysqli_stmt_get_result($stmtItem);
                $itemSummaries = [];
                while ($it = mysqli_fetch_assoc($resItem)) $itemSummaries[] = "《{$it['b_name']}》 x{$it['quantity']}";
                mysqli_stmt_close($stmtItem);
                if (!empty($itemSummaries)) $reply .= "  · 주문도서: " . implode(', ', $itemSummaries) . "\n";
            }
            $trackUrl = "./trackDelivery.php?order_id=" . urlencode($ord['order_id']);
            $reply .= "  · [🚚 실시간 배송 조회 상세보기]({$trackUrl})\n\n";

            $latestEv = $tl['events'][0] ?? null;
            $escLoc = $latestEv ? escHtml($latestEv['location'] . ' · ' . $latestEv['time']) : '';
            $trackCardsHtml .= "<div class=\"bm-concierge-card\">"
                . "<div class=\"bm-concierge-card-hdr\"><strong>🚚 " . escHtml($ord['order_id']) . "</strong><span class=\"badge bg-primary\">" . escHtml($ord['status']) . "</span></div>"
                . "<div class=\"p-2 px-3 bg-white small\">"
                . "<div class=\"d-flex justify-content-between text-muted mb-1\"><span>" . escHtml($tl['courier_name']) . "</span><span class=\"font-monospace fw-semibold\">" . escHtml($tl['tracking_number']) . "</span></div>"
                . "<div class=\"fw-semibold text-dark\">" . escHtml($tl['current_summary']) . "</div>"
                . ($escLoc !== '' ? "<div class=\"text-muted mt-1\" style=\"font-size:0.74rem;\">최근 위치: {$escLoc}</div>" : '')
                . "<div class=\"mt-2\"><a href=\"{$trackUrl}\" class=\"btn btn-outline-primary btn-sm py-0 px-2\" style=\"font-size:0.76rem;\">배송 조회 상세 보기</a></div>"
                . "</div></div>";
        }
        $reply .= "👉 [📋 전체 주문 내역 자세히 보기](./myOrders.php)";
        return conciergeReply($reply, 'concierge_order', '📦 안전 주문 · 배송 조회', ['rich_html' => $trackCardsHtml]);
    }

    return null;
}

function executeSafeAddCartById(string $bookId, int $qty, $conn, ?array $preloadedRow = null): array {
    $row = $preloadedRow ?? fetchBookRowById($conn, $bookId);
    if (!$row) {
        return conciergeReply("❌ 요청하신 도서(`{$bookId}`)를 서점 DB에서 찾을 수 없습니다.", 'concierge_cart', '🛒 AI 쇼핑 컨시어지');
    }
    if ((int)$row['b_unitsInStock'] <= 0) {
        return conciergeReply("😢 죄송합니다. **《{$row['b_name']}》** 도서는 현재 품절 상태입니다.", 'concierge_cart', '🛒 AI 쇼핑 컨시어지');
    }

    addBookRowToSessionCart($row, $qty);
    $id = $row['b_id'];
    $metrics = getCartSummaryMetrics();
    $itemQtyNow = (int)$_SESSION['cartlist'][$id]['quantity'];

    return conciergeReply(
        "✅ **장바구니에 도서를 담았습니다!**\n\n"
        . "- 도서명: **[《{$row['b_name']}》](./book.php?id={$id})**\n"
        . "- 추가 수량: **+{$qty}권** (장바구니 내 해당 도서 총 **{$itemQtyNow}권**)\n"
        . "- 단가: " . number_format((int)$row['b_unitPrice']) . "원\n\n"
        . "🛒 **현재 내 장바구니 요약**: 총 **{$metrics['count']}권** / 합계 **" . number_format($metrics['totalPrice']) . "원**\n\n"
        . "👉 [🛒 장바구니 확인하기](./cart.php) [💳 바로 주문하기](./shippingInfo.php)",
        'concierge_cart', '🛒 AI 쇼핑 컨시어지',
        ['cart_action' => ['type' => 'add', 'book_id' => $id, 'cart_total_count' => $metrics['count'], 'cart_total_price' => $metrics['totalPrice']]]
    );
}

function buildBookThumbnailUrl(?string $fileName): string {
    $safe = basename(trim((string)$fileName));
    return ($safe !== '' && file_exists(__DIR__ . '/uploads/' . $safe)) ? './uploads/' . rawurlencode($safe) : '';
}

function renderBookThumbHtml(?string $fileName, string $title): string {
    $url = buildBookThumbnailUrl($fileName);
    return $url !== ''
        ? '<img src="' . escHtml($url) . '" alt="' . escHtml($title) . '" class="bm-concierge-thumb">'
        : '<div class="bm-concierge-thumb-empty">📚</div>';
}

function renderBookCardRow(array $bk, array $opts = []): string {
    $thumbHtml = renderBookThumbHtml($bk['b_fileName'] ?? '', (string)($bk['b_name'] ?? ''));
    $safeTitle = escHtml((string)($bk['b_name'] ?? ''));
    $safeAuthor = escHtml((string)($bk['b_author'] ?? ''));
    $safeId = urlencode((string)($bk['b_id'] ?? ''));
    $priceFmt = number_format((int)($bk['b_unitPrice'] ?? $bk['unitPrice'] ?? 0));
    $targetAttr = !empty($opts['new_tab']) ? ' target="_blank"' : '';
    $stageHtml = !empty($opts['stage']) ? '<span class="badge bg-dark-subtle text-dark mb-1" style="font-size:0.65rem;">' . escHtml($opts['stage']) . '</span><br>' : '';
    $tipHtml = !empty($opts['tip']) ? '<div class="bm-concierge-tip">' . escHtml($opts['tip']) . '</div>' : '';

    return "<div class=\"bm-concierge-row\">{$thumbHtml}<div class=\"bm-concierge-info\">{$stageHtml}"
        . "<a href=\"./book.php?id={$safeId}\"{$targetAttr} class=\"bm-concierge-title\">{$safeTitle}</a>"
        . "<div class=\"bm-concierge-meta\">{$safeAuthor} &middot; <strong>{$priceFmt}원</strong></div>{$tipHtml}</div></div>";
}

// ============================================================================
// [권한 5] 추천 도서 묶음 일괄 장바구니 담기 (__ADD_BUNDLE__)
// ============================================================================
function executeSafeAddBundle(array $bookIds, $conn): array {
    if (!$conn || empty($bookIds)) {
        return conciergeReply("⚠️ 일괄 담기할 도서 정보를 찾지 못했습니다.", 'concierge_cart', '🛒 AI 쇼핑 컨시어지');
    }

    $addedBooks = [];
    foreach ($bookIds as $bid) {
        $row = fetchBookRowById($conn, trim($bid));
        if ($row && (int)$row['b_unitsInStock'] > 0) {
            addBookRowToSessionCart($row, 1);
            $addedBooks[] = $row;
        }
    }

    if (empty($addedBooks)) {
        return conciergeReply("😢 요청하신 도서 묶음 중 장바구니에 담을 수 있는 재고 도서가 없습니다.", 'concierge_cart', '🛒 AI 쇼핑 컨시어지');
    }

    $metrics = getCartSummaryMetrics();
    $bundlePrice = 0;
    $listText = "";
    foreach ($addedBooks as $bk) {
        $bundlePrice += (int)$bk['b_unitPrice'];
        $listText .= "- **[《{$bk['b_name']}》](./book.php?id={$bk['b_id']})** (" . number_format((int)$bk['b_unitPrice']) . "원)\n";
    }

    return conciergeReply(
        "✅ **추천 도서 " . count($addedBooks) . "권을 장바구니에 한 번에 담았습니다!**\n\n{$listText}\n"
        . "💰 이번에 담은 조합 합계: **" . number_format($bundlePrice) . "원**\n"
        . "🛒 **현재 내 장바구니 전체**: 총 **{$metrics['count']}권** / 합계 **" . number_format($metrics['totalPrice']) . "원**\n\n"
        . "👉 [🛒 장바구니 확인하기](./cart.php) [💳 바로 주문하기](./shippingInfo.php)",
        'concierge_cart', '🛒 AI 쇼핑 컨시어지',
        ['cart_action' => ['type' => 'add_bundle', 'added_count' => count($addedBooks), 'cart_total_count' => $metrics['count'], 'cart_total_price' => $metrics['totalPrice']]]
    );
}

// ============================================================================
// [기능 #3] 예산 맞춤 북 큐레이터 (최적 조합 계산 + 견적 영수증 카드)
// ============================================================================
function parseKoreanBudget(string $msg): int {
    // 1) "5만 5천원", "6만원", "3만5천"
    if (preg_match('/(\d+(?:\.\d+)?)\s*만\s*(?:(\d+)\s*천)?\s*원?/u', $msg, $m)) {
        $man = (float)$m[1] * 10000;
        $cheon = isset($m[2]) && $m[2] !== '' ? (int)$m[2] * 1000 : 0;
        return (int)($man + $cheon);
    }
    // 2) "45,000원" or "45000원"
    if (preg_match('/(\d{1,3}(?:,\d{3})+|\d{4,6})\s*원/u', $msg, $m)) {
        return (int)str_replace(',', '', $m[1]);
    }
    return 0;
}

function handleBudgetCurator(string $msg, $conn): ?array {
    $msgLower = mb_strtolower($msg);
    $budget = 0;
    $topicHint = '';

    // 1) 원클릭 예산 버튼 (__BUDGET__:60000_it)
    if (preg_match('/^__BUDGET__:(\d+)(?:_([a-z]+))?$/i', $msg, $bm)) {
        $budget = max(5000, min(500000, (int)$bm[1]));
        $topicHint = strtolower($bm[2] ?? '');
    } else {
        $parsedMoney = parseKoreanBudget($msg);
        $hasBudgetWord = preg_match('/(예산|이내|이하|안으로|맞춰|조합|큐레이션|구성|가성비|묶음|세트|살\s*수)/u', $msgLower);
        if (!(($parsedMoney >= 5000 && $hasBudgetWord) || preg_match('/(예산\s*맞춤|책\s*조합|도서\s*조합|도서\s*큐레이션)/u', $msgLower))) {
            return null;
        }
        $budget = $parsedMoney >= 5000 ? min(500000, $parsedMoney) : 60000;
    }

    if (!$conn) {
        return conciergeReply("⚠️ 데이터베이스 연결 오류로 도서 가격 조합을 계산할 수 없습니다.", 'concierge_budget', '💰 예산 북 큐레이터');
    }

    // 선호 분야 판별
    $topicLabel = '전체 분야';
    $catRegex = null;
    if ($topicHint === 'it' || preg_match('/(it|웹|자바|파이썬|개발|코딩|프로그래밍|ai|컴퓨터)/iu', $msgLower)) {
        $catRegex = '/(it|모바일|프로그래밍|컴퓨터)/iu';
        $topicLabel = 'IT/개발';
    } elseif ($topicHint === 'econ' || preg_match('/(경제|경영|재테크|돈|부자|투자|트렌드)/u', $msgLower)) {
        $catRegex = '/(경제|경영|재테크)/u';
        $topicLabel = '경제/재테크';
    } elseif ($topicHint === 'human' || preg_match('/(인문|철학|교양|역사|소설|문학|에세이)/u', $msgLower)) {
        $catRegex = '/(인문|소설|시|희곡|문학)/u';
        $topicLabel = '인문/문학';
    }

    // 중복 제목 제거하면서 판매중 도서 전체 조회
    $res = mysqli_query($conn, "SELECT b_id, b_name, b_unitPrice, b_author, b_category, b_fileName, b_unitsInStock FROM book WHERE b_unitsInStock > 0 ORDER BY b_id ASC");
    $allBooks = [];
    $seenNames = [];
    if ($res) {
        while ($r = mysqli_fetch_assoc($res)) {
            $normName = mb_strtolower(trim($r['b_name']));
            if (isset($seenNames[$normName])) continue;
            $seenNames[$normName] = true;
            $r['unitPrice'] = (int)$r['b_unitPrice'];
            $r['topicMatch'] = ($catRegex === null) ? 1 : (preg_match($catRegex, $r['b_category'] . ' ' . $r['b_name']) ? 1 : 0);
            $allBooks[] = $r;
        }
    }

    $pool = $catRegex !== null ? array_values(array_filter($allBooks, function ($b) { return $b['topicMatch'] === 1; })) : $allBooks;
    if (count($pool) < 2) $pool = $allBooks;

    // 부분집합 최적화: 예산 <= $budget 내에서 최대 조합(3권 -> 2권 -> 1권) 탐색
    $n = count($pool);
    $bestCombo = [];
    $bestScore = -1;
    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            $s2 = $pool[$i]['unitPrice'] + $pool[$j]['unitPrice'];
            if ($s2 <= $budget && ($s2 + 2000) > $bestScore) {
                $bestScore = $s2 + 2000;
                $bestCombo = [$pool[$i], $pool[$j]];
            }
            for ($k = $j + 1; $k < $n; $k++) {
                $s3 = $s2 + $pool[$k]['unitPrice'];
                if ($s3 <= $budget && ($s3 + 4500) > $bestScore) {
                    $bestScore = $s3 + 4500;
                    $bestCombo = [$pool[$i], $pool[$j], $pool[$k]];
                }
            }
        }
    }

    if (empty($bestCombo)) {
        $bestSingle = null;
        foreach ($allBooks as $b) {
            if ($b['unitPrice'] <= $budget && ($bestSingle === null || $b['unitPrice'] > $bestSingle['unitPrice'])) $bestSingle = $b;
        }
        if ($bestSingle !== null) $bestCombo = [$bestSingle];
    }

    if (empty($bestCombo)) {
        return conciergeReply(
            "😅 입력하신 예산 **" . number_format($budget) . "원** 이하로 추천할 수 있는 도서 조합을 찾지 못했습니다.\n최소 도서 가격은 **7,200원**(《세이노의 가르침》)부터 시작합니다! 예산을 **20,000원 이상**으로 다시 말씀해 주세요.",
            'concierge_budget', '💰 예산 북 큐레이터'
        );
    }

    $totalSum = 0;
    $bundleIds = [];
    $itemsHtml = '';
    $itemsMarkdown = '';
    foreach ($bestCombo as $bk) {
        $totalSum += $bk['unitPrice'];
        $bundleIds[] = $bk['b_id'];
        $itemsHtml .= renderBookCardRow($bk, ['new_tab' => true]);
        $itemsMarkdown .= "- **[《{$bk['b_name']}》](./book.php?id={$bk['b_id']})** — " . number_format($bk['unitPrice']) . "원\n";
    }

    $remainBudget = $budget - $totalSum;
    $bundleCode = implode('_', $bundleIds);
    $utilPct = $budget > 0 ? round(($totalSum / $budget) * 100) : 100;
    $cntCombo = count($bestCombo);

    $richHtml = "<div class=\"bm-concierge-card\">"
        . "<div class=\"bm-concierge-card-hdr\">🧾 <strong>" . escHtml($topicLabel) . " 맞춤 견적서</strong> <span class=\"badge bg-primary-subtle text-primary\">예산 활용 {$utilPct}%</span></div>"
        . $itemsHtml
        . "<div class=\"bm-concierge-card-ftr\">"
        . "<div><span>입력 예산</span><strong>" . number_format($budget) . "원</strong></div>"
        . "<div class=\"text-danger\"><span>총 견적 합계 ({$cntCombo}권)</span><strong>" . number_format($totalSum) . "원</strong></div>"
        . "<div class=\"text-success\"><span>남은 잔돈</span><strong>" . number_format($remainBudget) . "원</strong></div>"
        . "</div></div>";

    $reply = "💰 **" . number_format($budget) . "원 이내 ({$topicLabel}) 최적 도서 조합입니다!**\n\n{$itemsMarkdown}\n"
           . "[🛒 이 조합 {$cntCombo}권 한 번에 담기](action:add_bundle:{$bundleCode}) "
           . "[💰 4만원 맞춤](action:budget:40000) [💰 6만원 IT조합](action:budget:60000_it) [💰 5만원 경제조합](action:budget:50000_econ)";

    return conciergeReply($reply, 'concierge_budget', '💰 예산 북 큐레이터', [
        'rich_html' => $richHtml,
        'budget_summary' => ['budget' => $budget, 'total_price' => $totalSum, 'remaining' => $remainBudget, 'book_count' => $cntCombo, 'book_ids' => $bundleIds]
    ]);
}

// ============================================================================
// [기능 #4] 3단계 학습/독서 테크트리 생성기
// ============================================================================
function handleLearningRoadmap(string $msg, $conn): ?array {
    $msgLower = mb_strtolower($msg);
    $trackKey = '';
    if (preg_match('/^__ROADMAP__:([a-z_]+)$/i', $msg, $rm)) {
        $trackKey = strtolower($rm[1]);
    } elseif (preg_match('/(로드맵|테크\s*트리|학습\s*순서|공부\s*순서|독서\s*순서|커리큘럼|입문\s*코스|독서\s*코스)/u', $msgLower)) {
        if (preg_match('/(파이썬|머신러닝|딥러닝|인공지능|ai|전공|cs)/iu', $msgLower)) $trackKey = 'ai_cs';
        elseif (preg_match('/(자바|java|클린|비전공|소프트웨어|엔지니어)/iu', $msgLower)) $trackKey = 'sw_arch';
        elseif (preg_match('/(경제|경영|재테크|부자|투자|돈|금융)/u', $msgLower)) $trackKey = 'econ';
        elseif (preg_match('/(인문|철학|교양|독서|인생|고전)/u', $msgLower)) $trackKey = 'human';
        else $trackKey = 'web';
    } else {
        return null;
    }

    $tracks = [
        'web' => ['💻 웹·백엔드 풀스택 마스터 코스', [
            ['ISBN1234', 'STEP 1 🌱 입문', 'HTML5 · CSS3 · JS로 웹 화면 기초 완벽 다지기'],
            ['ISBN1235', 'STEP 2 🚀 실전', 'JSP · 세션 · DB 연동으로 실제 쇼핑몰 웹앱 구현'],
            ['ISBN1236', 'STEP 3 👑 심화', 'Spring MVC 아키텍처로 실무형 웹 서비스 완성'],
        ]],
        'ai_cs' => ['🐍 파이썬 · AI · CS 전공 정복 코스', [
            ['ISBN1241', 'STEP 1 🌱 입문', '파이썬 문법과 기초 문제 해결 사고력 훈련'],
            ['ISBN1244', 'STEP 2 🚀 실전', '사이킷런·딥러닝 실습으로 AI 모델 직접 구축'],
            ['ISBN1245', 'STEP 3 👑 심화', '네트워크·운영체제·자료구조 CS 기술 면접 대비'],
        ]],
        'sw_arch' => ['👑 소프트웨어 엔지니어링 성장 코스', [
            ['ISBN1266', 'STEP 1 🌱 입문', 'IT 생태계와 핵심 개발 용어 전반의 큰 그림 이해'],
            ['ISBN1255', 'STEP 2 🚀 실전', '객체지향 프로그래밍(OOP)과 자바 코어 실력 확립'],
            ['ISBN1243', 'STEP 3 👑 심화', '유지보수 가능한 깔끔한 코드와 리팩토링 원칙 체득'],
        ]],
        'econ' => ['📈 경제 · 재테크 마인드셋 코스', [
            ['ISBN1248', 'STEP 1 🌱 입문', '자산과 부채의 개념 및 경제적 자유의 기초 원리'],
            ['ISBN1246', 'STEP 2 🚀 실전', '돈의 4가지 속성과 자본을 키우는 실전 금융 태도'],
            ['ISBN1247', 'STEP 3 👑 심화', '실행력과 본질을 꿰뚫는 현실적 부와 커리어 통찰'],
        ]],
        'human' => ['🧠 인문 · 철학 지성 통찰 코스', [
            ['ISBN1249', 'STEP 1 🌱 입문', '삶의 균형과 내면의 단단함을 기르는 철학적 지혜'],
            ['ISBN1251', 'STEP 2 🚀 실전', '사회적 딜레마 속에서 정의와 가치를 판단하는 시각'],
            ['ISBN1250', 'STEP 3 👑 심화', '인류 문명의 역사와 미래를 조망하는 거시적 통찰'],
        ]],
    ];

    list($trackTitle, $stepDefs) = $tracks[$trackKey] ?? $tracks['web'];
    $loadedSteps = [];
    $bundleIds = [];
    $totalPrice = 0;
    foreach ($stepDefs as list($bid, $stage, $tip)) {
        if ($row = fetchBookRowById($conn, $bid)) {
            $loadedSteps[] = ['stage' => $stage, 'tip' => $tip, 'book' => $row];
            $bundleIds[] = $row['b_id'];
            $totalPrice += (int)$row['b_unitPrice'];
        }
    }

    if (empty($loadedSteps)) {
        return conciergeReply("⚠️ 해당 로드맵에 연결된 도서를 현재 DB에서 불러오지 못했습니다.", 'concierge_roadmap', '🎯 AI 학습 테크트리');
    }

    $stepsHtml = '';
    $stepsMd = '';
    foreach ($loadedSteps as $idx => $item) {
        $bk = $item['book'];
        $arrowHtml = ($idx < count($loadedSteps) - 1) ? '<div class="bm-roadmap-arrow">⬇</div>' : '';
        $stepsHtml .= renderBookCardRow($bk, ['new_tab' => true, 'stage' => $item['stage'], 'tip' => $item['tip']]) . $arrowHtml;
        $stepsMd .= "- **{$item['stage']}**: [《{$bk['b_name']}》](./book.php?id={$bk['b_id']}) (" . number_format((int)$bk['b_unitPrice']) . "원) [🛒 담기](action:add_cart:{$bk['b_id']})\n";
    }

    $bundleCode = implode('_', $bundleIds);
    $cntSteps = count($loadedSteps);
    $richHtml = "<div class=\"bm-concierge-card\">"
        . "<div class=\"bm-concierge-card-hdr\">🎯 <strong>" . escHtml($trackTitle) . "</strong></div>"
        . $stepsHtml
        . "<div class=\"bm-concierge-card-ftr\"><div class=\"text-danger\"><span>전체 {$cntSteps}권 패키지 합계</span><strong>" . number_format($totalPrice) . "원</strong></div></div>"
        . "</div>";

    $reply = "🎯 **{$trackTitle}**\n\n입문부터 심화까지 막힘없이 성장할 수 있도록 BookMarket 보유 도서로 3단계 코스를 설계했습니다!\n\n{$stepsMd}\n"
           . "[🎓 이 코스 {$cntSteps}권 한 번에 담기](action:add_bundle:{$bundleCode})\n**다른 분야 테크트리 보기:** "
           . "[💻 웹개발](action:roadmap:web) [🐍 파이썬·AI](action:roadmap:ai_cs) [👑 SW엔지니어링](action:roadmap:sw_arch) [📈 경제·재테크](action:roadmap:econ) [🧠 인문·철학](action:roadmap:human)";

    return conciergeReply($reply, 'concierge_roadmap', '🎯 AI 학습 테크트리', [
        'rich_html' => $richHtml,
        'roadmap_summary' => ['track' => $trackKey, 'title' => $trackTitle, 'total_price' => $totalPrice, 'book_ids' => $bundleIds]
    ]);
}

// ============================================================================
// [기능 #1 연동] 도서 별점·리뷰 평판 및 AI 3줄 요약 안전 조회 (Read-Only)
// ============================================================================
function handleReviewInquiry(string $msg, $conn): ?array {
    $msgLower = mb_strtolower($msg);
    if (!preg_match('/(리뷰|별점|평점|후기|평가)/u', $msgLower)) return null;
    if (!$conn) return conciergeReply("⚠️ 데이터베이스 연결 오류로 리뷰 정보를 불러올 수 없습니다.", 'concierge_review', '⭐ AI 리뷰 분석');

    ensureBookReviewTable($conn);
    seedDefaultBookReviewsIfEmpty($conn);

    // 1) 키워드로 특정 도서가 매칭되는지 먼저 검사
    $match = findBestBookByNaturalQuery($conn, $msgLower, '/(리뷰|별점|평점|후기|평가|어때|어떻|알려줘|보여줘|추천해줘|추천|높은|좋은|순위|랭킹|책|도서|조회|몇\s*점|반응|있어|있나요)/u');
    if ($match['book']) {
        $mb = $match['book'];
        $stats = getBookReviewStatsAndList($mb['b_id'], $conn);
        $summary = generateLocalReviewSummary($mb['b_name'], $stats);
        $bullets = '';
        foreach ($summary['summary_lines'] as $ln) $bullets .= "- {$ln}\n";
        return conciergeReply(
            "⭐ **《{$mb['b_name']}》 독자 리뷰 & AI 분석 브리핑**\n\n"
            . "- 평균 별점: **★ " . number_format((float)$stats['avg_rating'], 1) . " / 5.0** (총 **{$stats['total_count']}건** · 긍정 {$stats['positive_rate']}%)\n"
            . "- 핵심 태그: " . implode(' ', $summary['keywords']) . "\n\n"
            . "**🧠 AI 리뷰 3줄 요약:**\n{$bullets}\n"
            . "👉 [📖 도서 및 리뷰 보러가기](./book.php?id={$mb['b_id']}#book-review-section) [🛒 바로 담기](action:add_cart:{$mb['b_id']})",
            'concierge_review', '⭐ AI 리뷰 분석'
        );
    }

    // 특정 도서가 지정되지 않았으면 전체 평점 TOP 4 도서 안내
    $resTop = @mysqli_query($conn, "SELECT b.b_id, b.b_name, ROUND(AVG(r.rating), 1) AS avg_rating, COUNT(r.r_id) AS rev_cnt FROM book_review r INNER JOIN book b ON r.b_id = b.b_id GROUP BY b.b_id, b.b_name ORDER BY avg_rating DESC, rev_cnt DESC LIMIT 4");
    $lines = "🏆 **BookMarket 독자 평점 TOP 도서**\n\n";
    $rank = 1;
    if ($resTop) {
        while ($row = mysqli_fetch_assoc($resTop)) {
            $lines .= "{$rank}. **[《{$row['b_name']}》](./book.php?id={$row['b_id']}#book-review-section)** — ★ **{$row['avg_rating']}점** ({$row['rev_cnt']}개 리뷰)\n"
                    . "   · [📖 리뷰 보기](./book.php?id={$row['b_id']}#book-review-section) [🛒 바로 담기](action:add_cart:{$row['b_id']})\n\n";
            $rank++;
        }
    }
    if ($rank === 1) $lines .= "아직 등록된 리뷰가 없습니다. [📚 도서 목록](./books.php)에서 첫 리뷰를 남겨보세요!";
    return conciergeReply($lines, 'concierge_review', '⭐ AI 리뷰 분석');
}

// ============================================================================
// [기능 B-3] 챗봇 ↔ 찜 목록(위시리스트) 연동
// ============================================================================
function handleWishlistConcierge(string $msg, $conn): ?array {
    $msgLower = mb_strtolower($msg);
    if (!preg_match('/(찜\s*목록|찜한\s*(?:도서|책)|위시리스트|찜\s*(?:해줘|하기|추가|담아|해제|삭제|취소|빼줘)|찜해줘|찜하기)/u', $msgLower)) {
        return null;
    }

    $memberId = trim((string)($_SESSION['sessionId'] ?? ''));
    if ($memberId === '') {
        return conciergeReply(
            "🔒 **찜 목록 기능은 로그인 후 이용하실 수 있습니다.**\n\n로그인하시면 관심 도서를 찜 목록에 저장하고 장바구니로 한 번에 옮기실 수 있습니다.\n\n👉 [🔐 로그인하러 가기](./login.php)",
            'concierge_wishlist', '❤️ AI 위시리스트'
        );
    }
    if (!$conn) return null;
    if (function_exists('ensureWishlistTable')) ensureWishlistTable($conn);

    // 1) 찜한 책 전체 장바구니 담기
    if (preg_match('/(장바구니|카트)/u', $msgLower) && preg_match('/(담아|넣어|추가|옮겨)/u', $msgLower)) {
        $ids = [];
        if ($stmt = mysqli_prepare($conn, "SELECT b_id FROM wishlist WHERE member_id = ? ORDER BY w_id DESC")) {
            mysqli_stmt_bind_param($stmt, "s", $memberId);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($res) {
                while ($r = mysqli_fetch_assoc($res)) $ids[] = (string)$r['b_id'];
            }
            mysqli_stmt_close($stmt);
        }
        if (empty($ids)) {
            return conciergeReply("❤️ 현재 찜한 도서가 없습니다. 마음에 드는 도서를 먼저 찜해 보세요!\n\n👉 [📚 도서 목록 둘러보기](./books.php)", 'concierge_wishlist', '❤️ AI 위시리스트');
        }
        return executeSafeAddBundle($ids, $conn);
    }

    // 2) 찜 목록 조회
    if (preg_match('/(목록|보여|알려|확인|조회|뭐|몇)/u', $msgLower) && !preg_match('/(해제|삭제|취소|빼줘)/u', $msgLower)) {
        $rows = [];
        if ($stmt = mysqli_prepare($conn, "SELECT b.b_id, b.b_name, b.b_author, b.b_unitPrice FROM wishlist w INNER JOIN book b ON w.b_id = b.b_id WHERE w.member_id = ? ORDER BY w.w_id DESC")) {
            mysqli_stmt_bind_param($stmt, "s", $memberId);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($res) {
                while ($r = mysqli_fetch_assoc($res)) $rows[] = $r;
            }
            mysqli_stmt_close($stmt);
        }
        if (empty($rows)) {
            return conciergeReply("❤️ **내 찜 목록이 비어 있습니다.**\n\n도서 목록이나 상세 페이지에서 하트(♡)를 누르거나 *\"HTML5 책 찜해줘\"*라고 말씀해 보세요!\n\n👉 [📚 도서 목록](./books.php)", 'concierge_wishlist', '❤️ AI 위시리스트');
        }
        $lines = "❤️ **회원님의 찜 목록 (" . count($rows) . "권)**\n\n";
        $ids = [];
        foreach ($rows as $idx => $rw) {
            $ids[] = $rw['b_id'];
            $lines .= ($idx + 1) . ". **[《{$rw['b_name']}》](./book.php?id={$rw['b_id']})** — {$rw['b_author']} · **" . number_format((int)$rw['b_unitPrice']) . "원**\n";
        }
        $bundleCode = implode('_', $ids);
        $lines .= "\n👉 [🛒 찜한 도서 모두 담기](action:add_bundle:{$bundleCode}) [❤️ 찜 목록 페이지](./wishlist.php)";
        return conciergeReply($lines, 'concierge_wishlist', '❤️ AI 위시리스트');
    }

    // 3) 특정 도서 찜하기 / 찜 해제
    $isRemove = (bool)preg_match('/(해제|삭제|취소|빼줘)/u', $msgLower);
    $book = preg_match('/(ISBN[A-Za-z0-9]+)/i', $msg, $im)
        ? fetchBookRowById($conn, strtoupper($im[1]))
        : findBestBookByNaturalQuery($conn, $msgLower, '/(찜\s*목록|찜한|위시리스트|찜해줘|찜하기|찜|해제|삭제|취소|빼줘|해줘|추가|담아|책|도서)/u')['book'];

    if (!$book) {
        return conciergeReply("⚠️ 찜 상태를 변경할 도서를 찾지 못했습니다. 도서명이나 도서코드(`ISBN1234`)를 함께 말씀해 주세요!", 'concierge_wishlist', '❤️ AI 위시리스트');
    }

    if ($isRemove) {
        if ($del = mysqli_prepare($conn, "DELETE FROM wishlist WHERE member_id = ? AND b_id = ?")) {
            mysqli_stmt_bind_param($del, "ss", $memberId, $book['b_id']);
            mysqli_stmt_execute($del);
            mysqli_stmt_close($del);
        }
        return conciergeReply("🤍 **[《{$book['b_name']}》](./book.php?id={$book['b_id']})** 도서를 찜 목록에서 해제했습니다.\n\n👉 [❤️ 찜 목록 보기](./wishlist.php)", 'concierge_wishlist', '❤️ AI 위시리스트');
    }

    if ($ins = mysqli_prepare($conn, "INSERT IGNORE INTO wishlist (member_id, b_id) VALUES (?, ?)")) {
        mysqli_stmt_bind_param($ins, "ss", $memberId, $book['b_id']);
        mysqli_stmt_execute($ins);
        mysqli_stmt_close($ins);
    }
    return conciergeReply("❤️ **[《{$book['b_name']}》](./book.php?id={$book['b_id']})** 도서를 찜 목록에 담았습니다!\n\n👉 [❤️ 찜 목록 보기](./wishlist.php) [🛒 장바구니 담기](action:add_cart:{$book['b_id']})", 'concierge_wishlist', '❤️ AI 위시리스트');
}

// ============================================================================
// [기능 B-4] 도서 2권 나란히 비교 분석 (A vs B)
// ============================================================================
function handleBookCompareConcierge(string $msg, $conn): ?array {
    $msgLower = mb_strtolower($msg);
    if (!preg_match('/(비교|\bvs\b|차이점|차이\s*알려|뭐가\s*더\s*좋|어느\s*게\s*더)/iu', $msgLower)) {
        return null;
    }
    if (!$conn) return null;

    $books = [];
    if (preg_match_all('/(ISBN[A-Za-z0-9]+)/i', $msg, $im) && count($im[1]) >= 2) {
        foreach (array_slice(array_unique($im[1]), 0, 2) as $code) {
            $row = fetchBookRowById($conn, strtoupper($code));
            if ($row) $books[] = $row;
        }
    } else {
        $cleaned = preg_replace('/(비교해줘|비교해|비교|차이점|차이\s*알려줘|차이|뭐가\s*더\s*좋아|어느\s*게\s*더|둘\s*중|알려줘)/u', '', $msg);
        $parts = preg_split('/(?:\bvs\b|이랑|하고|대비|,|와|과|랑)/iu', (string)$cleaned, 2);
        if (is_array($parts) && count($parts) >= 2) {
            $m1 = findBestBookByNaturalQuery($conn, mb_strtolower(trim($parts[0])), '/(책|도서)/u');
            $m2 = findBestBookByNaturalQuery($conn, mb_strtolower(trim($parts[1])), '/(책|도서)/u');
            if (!empty($m1['book']) && !empty($m2['book']) && $m1['book']['b_id'] !== $m2['book']['b_id']) {
                $books = [$m1['book'], $m2['book']];
            }
        }
    }

    if (count($books) < 2) {
        return conciergeReply("⚠️ 비교할 **서로 다른 도서 2권**의 제목이나 도서코드를 말씀해 주세요.\n*(예: `HTML5 웹 프로그래밍이랑 혼자 공부하는 자바스크립트 비교해줘`)*", 'concierge_compare', '⚖️ AI 도서 비교');
    }

    $statsList = [];
    foreach ($books as $bk) {
        $avg = 0.0; $cnt = 0;
        if ($stmt = mysqli_prepare($conn, "SELECT ROUND(AVG(rating), 1) AS avg_r, COUNT(*) AS cnt FROM book_review WHERE b_id = ?")) {
            mysqli_stmt_bind_param($stmt, "s", $bk['b_id']);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($res && $row = mysqli_fetch_assoc($res)) {
                $avg = (float)($row['avg_r'] ?? 0);
                $cnt = (int)($row['cnt'] ?? 0);
            }
            mysqli_stmt_close($stmt);
        }
        $statsList[] = ['avg' => $avg, 'cnt' => $cnt];
    }

    $b1 = $books[0]; $b2 = $books[1];
    $s1 = $statsList[0]; $s2 = $statsList[1];
    $pDiff = abs((int)$b1['b_unitPrice'] - (int)$b2['b_unitPrice']);
    $cheaper = ((int)$b1['b_unitPrice'] <= (int)$b2['b_unitPrice']) ? $b1['b_name'] : $b2['b_name'];

    $richHtml = "<div class=\"bm-concierge-card\">"
        . "<div class=\"bm-concierge-card-hdr\"><strong>⚖️ 도서 2권 비교 분석</strong><span class=\"badge bg-dark\">1:1 비교</span></div>"
        . renderBookCardRow($b1, ['tip' => "분야: {$b1['b_category']} · 재고 " . (int)$b1['b_unitsInStock'] . "권 · ★" . number_format($s1['avg'], 1) . " ({$s1['cnt']}건)"])
        . renderBookCardRow($b2, ['tip' => "분야: {$b2['b_category']} · 재고 " . (int)$b2['b_unitsInStock'] . "권 · ★" . number_format($s2['avg'], 1) . " ({$s2['cnt']}건)"])
        . "<div class=\"bm-concierge-card-ftr\"><div><span>가격 차이</span><strong>" . number_format($pDiff) . "원 (" . escHtml((string)$cheaper) . " 쪽이 더 저렴)</strong></div></div>"
        . "</div>";

    $reply = "⚖️ **《{$b1['b_name']}》 vs 《{$b2['b_name']}》 비교 분석**\n\n"
        . "1. **[《{$b1['b_name']}》](./book.php?id={$b1['b_id']})** ({$b1['b_author']})\n"
        . "   · 가격: **" . number_format((int)$b1['b_unitPrice']) . "원** | 재고: {$b1['b_unitsInStock']}권 | 평점: **★" . number_format($s1['avg'], 1) . "** ({$s1['cnt']}건)\n"
        . "2. **[《{$b2['b_name']}》](./book.php?id={$b2['b_id']})** ({$b2['b_author']})\n"
        . "   · 가격: **" . number_format((int)$b2['b_unitPrice']) . "원** | 재고: {$b2['b_unitsInStock']}권 | 평점: **★" . number_format($s2['avg'], 1) . "** ({$s2['cnt']}건)\n\n"
        . "💡 **요약**: 가격 부담을 줄이려면 **《{$cheaper}》** 쪽이 **" . number_format($pDiff) . "원** 더 경제적입니다.\n\n"
        . "[🛒 {$b1['b_name']} 담기](action:add_cart:{$b1['b_id']}) [🛒 {$b2['b_name']} 담기](action:add_cart:{$b2['b_id']})";

    return conciergeReply($reply, 'concierge_compare', '⚖️ AI 도서 비교', ['rich_html' => $richHtml]);
}

// ============================================================================
// [기능 B-5] 챗봇으로 1:1 Q&A 문의 바로 접수
// ============================================================================
function handleQnaWriteConcierge(string $msg, $conn): ?array {
    $msgLower = mb_strtolower($msg);
    $hasQnaTarget = (bool)preg_match('/(q&a|qna|1:1\s*문의|문의글?|문의)/iu', $msgLower);
    $hasWriteVerb = (bool)preg_match('/(남겨|등록|작성|접수|올려|써줘)/u', $msgLower);
    $isAdminOrStatus = (bool)preg_match('/(답변|응답|현황|미답변|답변\s*대기|조회|확인)/u', $msgLower);
    if (!$hasQnaTarget || !$hasWriteVerb || $isAdminOrStatus) {
        return null;
    }

    $memberId = trim((string)($_SESSION['sessionId'] ?? ''));
    if ($memberId === '') {
        return conciergeReply(
            "🔒 **Q&A 문의 등록은 로그인 후 이용하실 수 있습니다.**\n\n👉 [🔐 로그인하러 가기](./login.php)",
            'concierge_qna', '💬 AI Q&A 접수'
        );
    }
    if (!$conn) return null;

    $isSecret = preg_match('/비밀/u', $msgLower) ? 'Y' : 'N';
    $content = '';
    if (preg_match('/[\'\"“‘](.+?)[\'\"”’]/su', $msg, $qm)) {
        $content = trim($qm[1]);
    } else {
        $content = trim((string)preg_replace('/(q&a|qna|1:1\s*문의|문의글?|비밀글로|비밀글|남겨줘|남겨|등록해줘|등록|작성해줘|작성|접수해줘|접수|올려줘|써줘|으로|로)/iu', '', $msg));
        $content = trim((string)preg_replace('/\s+/u', ' ', $content));
    }
    $content = mb_substr($content, 0, 1000, 'UTF-8');

    if (mb_strlen($content, 'UTF-8') < 4) {
        return conciergeReply("⚠️ 접수할 문의 내용을 4자 이상 입력해 주세요.\n*(예: `Q&A 비밀글로 '이번 주 토요일 수령 가능한가요?' 남겨줘`)*", 'concierge_qna', '💬 AI Q&A 접수');
    }

    $title = mb_strlen($content, 'UTF-8') > 40 ? mb_substr($content, 0, 40, 'UTF-8') . '...' : $content;
    $memberName = trim((string)($_SESSION['sessionName'] ?? $memberId));
    $registDay = date('Y-m-d H:i');
    $ip = function_exists('bm_get_client_ip') ? bm_get_client_ip() : ($_SERVER['REMOTE_ADDR'] ?? '');

    $bId = null;
    $bName = null;
    if (preg_match('/(ISBN[A-Za-z0-9]+)/i', $msg, $im)) {
        $bk = fetchBookRowById($conn, strtoupper($im[1]));
        if ($bk) { $bId = $bk['b_id']; $bName = $bk['b_name']; }
    }

    $ins = mysqli_prepare($conn, "INSERT INTO qna (b_id, b_name, id, name, title, content, is_secret, status, regist_day, ip) VALUES (?, ?, ?, ?, ?, ?, ?, '대기중', ?, ?)");
    $newQid = 0;
    if ($ins) {
        mysqli_stmt_bind_param($ins, "sssssssss", $bId, $bName, $memberId, $memberName, $title, $content, $isSecret, $registDay, $ip);
        mysqli_stmt_execute($ins);
        $newQid = (int)mysqli_insert_id($conn);
        mysqli_stmt_close($ins);
    }

    if ($newQid <= 0) {
        return conciergeReply("⚠️ 문의 등록 중 오류가 발생했습니다. [Q&A 작성 페이지](./qnaWrite.php)에서 다시 시도해 주세요.", 'concierge_qna', '💬 AI Q&A 접수');
    }

    $secLabel = ($isSecret === 'Y') ? '🔒 비밀글' : '🌐 공개글';
    return conciergeReply(
        "✅ **Q&A 문의가 정상적으로 접수되었습니다!**\n\n"
        . "- 접수 번호: **#{$newQid}** ({$secLabel})\n"
        . "- 제목: **{$title}**\n\n"
        . "👉 [📋 등록된 문의 확인](./qnaView.php?id={$newQid}) [💬 Q&A 게시판](./qnaList.php)",
        'concierge_qna', '💬 AI Q&A 접수',
        ['qna_created' => ['q_id' => $newQid, 'is_secret' => $isSecret]]
    );
}


