<?php
/**
 * ============================================================================
 * [파일 개요] cart.php - 에디토리얼 65:35 장바구니 & 영수증 주문 요약 페이지
 * ============================================================================
 */
require_once "./dbconn.php";
require_once "./siteSettings.php";
$csrfToken = getCsrfToken();

$cartList = isset($_SESSION["cartlist"]) && is_array($_SESSION["cartlist"]) ? $_SESSION["cartlist"] : [];
$shipFeeBase = max(0, (int)getSiteSetting($conn ?? null, 'shipping_fee', '0'));
$freeMinBase = max(0, (int)getSiteSetting($conn ?? null, 'free_shipping_min', '0'));
$policyDesc = ($shipFeeBase <= 0)
    ? '전 상품 무료배송으로 발송됩니다.'
    : (number_format($freeMinBase) . '원 이상 무료배송 (미만 시 ' . number_format($shipFeeBase) . '원)');
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>장바구니 — BookMarket</title>
    <link href="./css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        .qty-input::-webkit-inner-spin-button,
        .qty-input::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
    </style>
</head>
<body class="d-flex flex-column h-100">
    <?php require "./menu.php"; ?>

    <main class="flex-grow-1" style="padding-top: 84px;">
        <div class="container py-4 py-lg-5">
            <!-- 상단 에디토리얼 헤더 -->
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 pb-4 mb-4 bm-hairline-bottom">
                <div>
                    <p class="bm-eyebrow mb-1">SHOPPING BAG</p>
                    <h1 class="bm-serif display-6 fw-bold mb-0">장바구니</h1>
                </div>
                <span class="small font-monospace text-muted">
                    <?php
                        $preCount = 0;
                        foreach ($cartList as $ci) $preCount += max(1, (int)($ci['quantity'] ?? 1));
                        echo $preCount > 0 ? "{$preCount} ITEMS SELECTED" : "EMPTY BAG";
                    ?>
                </span>
            </div>

            <?php if (empty($cartList)): ?>
                <div class="p-5 text-center bg-white" style="border: 1px solid #DDD7CC;">
                    <div class="my-4">
                        <p class="bm-eyebrow mb-2">EMPTY BAG</p>
                        <h4 class="bm-serif fw-bold mb-2">장바구니에 담긴 도서가 없습니다.</h4>
                        <p class="text-muted small mb-4">원하시는 도서를 둘러보고 장바구니에 담아보세요!</p>
                        <a href="./books.php" class="btn btn-primary px-4 py-2">도서 목록 둘러보기 &rarr;</a>
                    </div>
                </div>
            <?php else: ?>
                <form id="cart-master-form" action="./updateCart.php" method="post">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                    <input type="hidden" name="action" value="checkout">
                    <input type="hidden" name="redirect" value="shippingInfo">

                    <div class="bm-cart-split">
                        <!-- 좌측 65%: 1px 헤어라인 도서 목록 -->
                        <section class="bm-hairline-top">
                            <?php
                                $totalSum = 0;
                                $totalCount = 0;
                                foreach ($cartList as $id => $item):
                                    $qty = max(1, (int)$item["quantity"]);
                                    $unitPrice = (int)$item["unitPrice"];
                                    $subTotal = $unitPrice * $qty;
                                    $totalSum += $subTotal;
                                    $totalCount += $qty;
                                    $thumbFile = basename(trim((string)($item["filename"] ?? "")));
                                    $hasThumb = ($thumbFile !== "" && file_exists("./uploads/" . $thumbFile));
                            ?>
                                <article class="bm-cart-item-row" id="row-<?php echo htmlspecialchars($id); ?>">
                                    <div>
                                        <?php if ($hasThumb): ?>
                                            <img src="./uploads/<?php echo htmlspecialchars($thumbFile); ?>" alt="<?php echo htmlspecialchars($item["name"]); ?>" class="bm-cart-thumb">
                                        <?php else: ?>
                                            <div class="bm-cart-thumb d-flex align-items-center justify-content-center text-muted small">BOOK</div>
                                        <?php endif; ?>
                                    </div>

                                    <div>
                                        <div class="small font-monospace text-muted mb-1"><?php echo htmlspecialchars($item["id"]); ?></div>
                                        <h3 class="bm-serif fs-5 fw-bold mb-1">
                                            <a href="./book.php?id=<?php echo urlencode($item["id"]); ?>" class="text-dark text-decoration-none">
                                                <?php echo htmlspecialchars($item["name"]); ?>
                                            </a>
                                        </h3>
                                        <div class="small text-muted mb-3">
                                            단가 <span id="unit-price-<?php echo htmlspecialchars($id); ?>" data-price="<?php echo $unitPrice; ?>" class="tabular-nums"><?php echo number_format($unitPrice); ?></span>원
                                        </div>

                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <div class="bm-qty-stepper">
                                                <button type="button" onclick="modifyQty('<?php echo htmlspecialchars($id, ENT_QUOTES); ?>', -1)" title="1권 감소">&minus;</button>
                                                <input type="number"
                                                       name="quantities[<?php echo htmlspecialchars($id); ?>]"
                                                       id="qty-input-<?php echo htmlspecialchars($id); ?>"
                                                       value="<?php echo $qty; ?>"
                                                       min="1" max="999"
                                                       class="tabular-nums qty-input"
                                                       oninput="onQtyInputChange('<?php echo htmlspecialchars($id, ENT_QUOTES); ?>')">
                                                <button type="button" onclick="modifyQty('<?php echo htmlspecialchars($id, ENT_QUOTES); ?>', 1)" title="1권 증가">+</button>
                                            </div>
                                            <button type="button" class="btn btn-outline-secondary btn-sm py-1 px-2" style="font-size: 0.78rem;" onclick="submitSingleUpdate('<?php echo htmlspecialchars($id, ENT_QUOTES); ?>')">변경</button>
                                            <button type="button"
                                                    class="btn btn-link p-0 small text-muted text-decoration-underline ms-2 align-baseline"
                                                    onclick="submitCartPostAction('./removeCart.php', { id: '<?php echo htmlspecialchars($item["id"], ENT_QUOTES); ?>' }, '\'<?php echo htmlspecialchars($item["name"], ENT_QUOTES); ?>\' 도서를 장바구니에서 삭제하시겠습니까?')">삭제</button>
                                        </div>
                                    </div>

                                    <div class="text-end tabular-nums">
                                        <div class="small text-muted mb-1">소계</div>
                                        <strong class="fs-5 text-dark"><span id="subtotal-<?php echo htmlspecialchars($id); ?>"><?php echo number_format($subTotal); ?></span>원</strong>
                                    </div>
                                </article>
                            <?php endforeach; ?>

                            <!-- 담긴 도서 목록 하단: 세션 · 쿠키 상태 정보 카드 (보안 마스킹 적용) -->
                            <?php
                                $rawSid = session_id();
                                $maskedSid = ($rawSid !== '') ? (substr($rawSid, 0, 6) . '••••••••') : '미발급';
                                $loginSessionDisplay = !empty($_SESSION['sessionId']) ? (string)$_SESSION['sessionId'] : '비회원 (Guest)';
                                $sessionUserName = !empty($_SESSION['sessionName']) ? (string)$_SESSION['sessionName'] : '-';
                                $roleLabel = empty($_SESSION['sessionId'])
                                    ? '비회원 (Guest)'
                                    : (($_SESSION['sessionId'] === 'admin') ? '관리자 (ADMIN)' : '일반 회원');

                                $cookieParams = session_get_cookie_params();
                                $httpOnlyFlag = !empty($cookieParams['httponly']) ? 'ON' : 'OFF';
                                $sameSiteFlag = !empty($cookieParams['samesite']) ? (string)$cookieParams['samesite'] : 'Lax';
                                $cookiePath = !empty($cookieParams['path']) ? (string)$cookieParams['path'] : '/';
                                $strictModeFlag = ini_get('session.use_strict_mode') ? 'ON' : 'OFF';
                                $onlyCookiesFlag = ini_get('session.use_only_cookies') ? 'ON' : 'OFF';
                                $gcMaxLifetime = max(0, (int)ini_get('session.gc_maxlifetime'));
                                $gcMinutes = (int)round($gcMaxLifetime / 60);

                                $csrfStatus = !empty($_SESSION['csrf_token'])
                                    ? ('발급됨 (' . strlen((string)$_SESSION['csrf_token']) . '자 · 원문 숨김)')
                                    : '미발급';
                                $shippingSessionInfo = (!empty($_SESSION['shipping']) && !empty($_SESSION['shipping']['name']))
                                    ? ('저장됨 (수령인: ' . (string)$_SESSION['shipping']['name'] . ')')
                                    : '미입력 (주문 단계에서 저장)';
                                $sessionKeys = array_keys($_SESSION);

                                $cartSessionBadges = [];
                                foreach ($cartList as $cId => $cItem) {
                                    $cartSessionBadges[] = (string)$cId . ' × ' . max(1, (int)($cItem['quantity'] ?? 1)) . '권';
                                }
                                $sessCookiePresent = isset($_COOKIE[session_name()]);
                                $recentCookieRaw = (string)($_COOKIE['bm_recent_books'] ?? '');
                                $recentCookieList = array_values(array_filter(array_map('trim', explode(',', $recentCookieRaw)), function ($v) {
                                    return (bool)preg_match('/^[a-zA-Z0-9_\-]+$/', $v);
                                }));
                                if (empty($recentCookieList) && !empty($_SESSION['recent_books']) && is_array($_SESSION['recent_books'])) {
                                    $recentCookieList = array_slice($_SESSION['recent_books'], 0, 5);
                                }
                                $recentCookieDisplay = !empty($recentCookieList) ? implode(', ', $recentCookieList) : '기록 없음';
                            ?>
                            <section class="card p-4 mt-4 bm-frosted-bar">
                                <div class="d-flex justify-content-between align-items-center pb-2 mb-3 bm-hairline-bottom flex-wrap gap-2">
                                    <div>
                                        <p class="bm-eyebrow mb-1">SESSION &amp; COOKIE</p>
                                        <h5 class="bm-serif fw-bold mb-0">세션 &middot; 쿠키 정보</h5>
                                    </div>
                                    <span class="badge bg-light text-secondary border">보안 마스킹 적용</span>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-0 small">
                                        <tbody>
                                            <tr>
                                                <th class="text-muted fw-semibold py-2" style="width: 36%;">세션 ID (<code>session_id</code>)</th>
                                                <td class="py-2 font-monospace">
                                                    <?php echo htmlspecialchars($maskedSid, ENT_QUOTES, 'UTF-8'); ?>
                                                    <span class="badge bg-light text-secondary border ms-1">HttpOnly: <?php echo $httpOnlyFlag; ?></span>
                                                    <span class="badge bg-light text-secondary border ms-1">SameSite: <?php echo htmlspecialchars($sameSiteFlag, ENT_QUOTES, 'UTF-8'); ?></span>
                                                    <span class="badge bg-light text-secondary border ms-1">StrictMode: <?php echo $strictModeFlag; ?></span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th class="text-muted fw-semibold py-2">로그인 / 권한 (<code>$_SESSION['sessionId']</code>)</th>
                                                <td class="py-2">
                                                    <span class="fw-medium"><?php echo htmlspecialchars($loginSessionDisplay, ENT_QUOTES, 'UTF-8'); ?></span>
                                                    <?php if ($sessionUserName !== '-'): ?>
                                                        <span class="text-muted">(<?php echo htmlspecialchars($sessionUserName, ENT_QUOTES, 'UTF-8'); ?>)</span>
                                                    <?php endif; ?>
                                                    <span class="badge bg-light text-dark border ms-1"><?php echo htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th class="text-muted fw-semibold py-2">장바구니 세션 (<code>$_SESSION['cartlist']</code>)</th>
                                                <td class="py-2">
                                                    <span class="fw-semibold me-1"><?php echo count($cartList); ?>종 / 총 <?php echo $totalCount; ?>권</span>
                                                    <?php foreach ($cartSessionBadges as $badgeText): ?>
                                                        <span class="badge bg-light text-dark border me-1 font-monospace"><?php echo htmlspecialchars($badgeText, ENT_QUOTES, 'UTF-8'); ?></span>
                                                    <?php endforeach; ?>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th class="text-muted fw-semibold py-2">배송지 임시 세션 (<code>$_SESSION['shipping']</code>)</th>
                                                <td class="py-2"><?php echo htmlspecialchars($shippingSessionInfo, ENT_QUOTES, 'UTF-8'); ?></td>
                                            </tr>
                                            <tr>
                                                <th class="text-muted fw-semibold py-2">CSRF 보안 토큰 (<code>$_SESSION['csrf_token']</code>)</th>
                                                <td class="py-2"><?php echo htmlspecialchars($csrfStatus, ENT_QUOTES, 'UTF-8'); ?></td>
                                            </tr>
                                            <tr>
                                                <th class="text-muted fw-semibold py-2">세션 수명 &middot; 쿠키 설정 (<code>gc_maxlifetime</code>)</th>
                                                <td class="py-2">
                                                    <?php echo number_format($gcMaxLifetime); ?>초 (약 <?php echo $gcMinutes; ?>분)
                                                    &middot; path: <code><?php echo htmlspecialchars($cookiePath, ENT_QUOTES, 'UTF-8'); ?></code>
                                                    &middot; only_cookies: <code><?php echo $onlyCookiesFlag; ?></code>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th class="text-muted fw-semibold py-2">활성 세션 키 (<code>array_keys($_SESSION)</code>)</th>
                                                <td class="py-2">
                                                    <?php foreach ($sessionKeys as $sKey): ?>
                                                        <span class="badge bg-light text-secondary border me-1 font-monospace"><?php echo htmlspecialchars((string)$sKey, ENT_QUOTES, 'UTF-8'); ?></span>
                                                    <?php endforeach; ?>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th class="text-muted fw-semibold py-2">최근 본 도서 쿠키 (<code>bm_recent_books</code>)</th>
                                                <td class="py-2 font-monospace"><?php echo htmlspecialchars($recentCookieDisplay, ENT_QUOTES, 'UTF-8'); ?></td>
                                            </tr>
                                            <tr>
                                                <th class="text-muted fw-semibold py-2 border-bottom-0">세션 쿠키 (<code><?php echo htmlspecialchars(session_name(), ENT_QUOTES, 'UTF-8'); ?></code>)</th>
                                                <td class="py-2 border-bottom-0">
                                                    <?php echo $sessCookiePresent ? '적용됨 (HttpOnly &middot; JS 접근 차단)' : '신규 발급'; ?>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        </section>

                        <!-- 우측 35%: 인쇄 영수증형 주문 요약 패널 -->
                        <aside class="bm-cart-receipt">
                            <p class="bm-eyebrow mb-1">ORDER SUMMARY</p>
                            <h4 class="bm-serif fw-bold pb-3 mb-2 bm-hairline-bottom">주문 요약</h4>

                            <div class="bm-cart-receipt-row">
                                <span class="text-muted">총 주문 수량</span>
                                <strong id="cart-total-count" class="tabular-nums"><?php echo $totalCount; ?>권</strong>
                            </div>
                            <?php
                                $shipInfo = calculateShippingFee($conn ?? null, $totalSum);
                                $finalTotal = $totalSum + (int)$shipInfo['fee'];
                            ?>
                            <div class="bm-cart-receipt-row">
                                <span class="text-muted">배송비</span>
                                <span id="cart-shipping-label" class="fw-medium"><?php echo htmlspecialchars($shipInfo['label']); ?></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-baseline py-3 mb-3">
                                <span class="fw-bold">총 결제 예정 금액</span>
                                <strong class="fs-4 bm-serif tabular-nums" style="color: #D94E28;">
                                    <span id="cart-total-sum"><?php echo number_format($finalTotal); ?></span>원
                                </strong>
                            </div>

                            <div class="d-grid gap-2">
                                <?php if (!empty($_SESSION["sessionId"])): ?>
                                    <button type="submit" class="btn btn-primary py-2 fw-semibold">주문하기 &rarr;</button>
                                <?php else: ?>
                                    <a href="./login.php?reason=order&redirect=.%2Fcart.php" class="btn btn-dark py-2 fw-semibold">로그인 후 주문하기 &rarr;</a>
                                <?php endif; ?>
                                <a href="./books.php" class="btn btn-outline-secondary py-2">쇼핑 계속하기</a>
                            </div>

                            <div class="mt-3 pt-3 bm-hairline-top text-center">
                                <button type="button"
                                        class="btn btn-link p-0 small text-muted text-decoration-underline"
                                        onclick="submitCartPostAction('./deleteCart.php', {}, '장바구니의 모든 도서를 비우시겠습니까?')">장바구니 전체 비우기</button>
                            </div>
                        </aside>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </main>

    <script>
        function submitCartPostAction(actionUrl, params, confirmMsg) {
            if (confirmMsg && !confirm(confirmMsg)) return;
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = actionUrl;
            const csrfInput = document.createElement('input');
            csrfInput.type = 'hidden';
            csrfInput.name = 'csrf_token';
            csrfInput.value = '<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, "UTF-8"); ?>';
            form.appendChild(csrfInput);
            if (params) {
                Object.keys(params).forEach(key => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = key;
                    input.value = params[key];
                    form.appendChild(input);
                });
            }
            document.body.appendChild(form);
            form.submit();
        }

        function modifyQty(bookId, delta) {
            const input = document.getElementById('qty-input-' + bookId);
            if (!input) return;
            let val = parseInt(input.value, 10) || 1;
            val += delta;
            if (val < 1) val = 1;
            if (val > 999) val = 999;
            input.value = val;
            recalculateRowAndTotal(bookId);
            syncQuantityAsync(bookId, val);
        }

        function onQtyInputChange(bookId) {
            const input = document.getElementById('qty-input-' + bookId);
            if (!input) return;
            let val = parseInt(input.value, 10);
            if (isNaN(val) || val < 1) val = 1;
            if (val > 999) val = 999;
            recalculateRowAndTotal(bookId);
            syncQuantityAsync(bookId, val);
        }

        function submitSingleUpdate(bookId) {
            const input = document.getElementById('qty-input-' + bookId);
            const val = parseInt(input.value, 10) || 1;
            syncQuantityAsync(bookId, val, true);
        }

        function recalculateRowAndTotal(bookId) {
            const priceEl = document.getElementById('unit-price-' + bookId);
            const input = document.getElementById('qty-input-' + bookId);
            const subtotalEl = document.getElementById('subtotal-' + bookId);

            if (priceEl && input && subtotalEl) {
                const price = parseInt(priceEl.getAttribute('data-price'), 10) || 0;
                const qty = parseInt(input.value, 10) || 1;
                subtotalEl.textContent = (price * qty).toLocaleString();
            }

            let grandTotal = 0;
            let totalCount = 0;
            document.querySelectorAll('[id^="row-"]').forEach(row => {
                const rId = row.id.replace('row-', '');
                const rPriceEl = document.getElementById('unit-price-' + rId);
                const rInput = document.getElementById('qty-input-' + rId);
                if (rPriceEl && rInput) {
                    const p = parseInt(rPriceEl.getAttribute('data-price'), 10) || 0;
                    const q = parseInt(rInput.value, 10) || 1;
                    grandTotal += (p * q);
                    totalCount += q;
                }
            });

            const BM_SHIPPING_FEE = <?php echo (int)($shipFeeBase ?? 0); ?>;
            const BM_FREE_SHIPPING_MIN = <?php echo (int)($freeMinBase ?? 0); ?>;
            const shippingFree = (BM_SHIPPING_FEE <= 0 || (BM_FREE_SHIPPING_MIN > 0 && grandTotal >= BM_FREE_SHIPPING_MIN));
            const shippingFee = shippingFree ? 0 : BM_SHIPPING_FEE;
            const shippingEl = document.getElementById('cart-shipping-label');
            if (shippingEl) {
                shippingEl.textContent = shippingFree
                    ? '무료배송'
                    : (BM_SHIPPING_FEE.toLocaleString() + '원' + (BM_FREE_SHIPPING_MIN > 0 ? ' (' + BM_FREE_SHIPPING_MIN.toLocaleString() + '원 이상 무료)' : ''));
            }

            const totalSumEl = document.getElementById('cart-total-sum');
            if (totalSumEl) totalSumEl.textContent = (grandTotal + shippingFee).toLocaleString();
            const totalCountEl = document.getElementById('cart-total-count');
            if (totalCountEl) totalCountEl.textContent = totalCount + '권';
        }

        let syncTimers = {};
        function syncQuantityAsync(bookId, qty, showToast = false) {
            if (syncTimers[bookId]) clearTimeout(syncTimers[bookId]);
            syncTimers[bookId] = setTimeout(() => {
                const formData = new FormData();
                formData.append('id', bookId);
                formData.append('quantity', qty);
                formData.append('action', 'update');
                formData.append('format', 'json');
                formData.append('csrf_token', '<?php echo $csrfToken; ?>');

                fetch('./updateCart.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: formData
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success && showToast) {
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({ icon: 'success', title: '수량 변경 완료', text: `수량이 ${data.quantity}권으로 변경되었습니다.`, timer: 1200, showConfirmButton: false });
                        } else {
                            alert('수량이 변경되었습니다.');
                        }
                    }
                })
                .catch(err => console.error('Cart sync error:', err));
            }, 250);
        }
    </script>

    <?php require "./footer.php"; ?>
