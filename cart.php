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
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>장바구니 — BookMarket</title>
    <link href="https://getbootstrap.com/docs/5.3/dist/css/bootstrap.min.css" rel="stylesheet">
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
                                            <a href="./removeCart.php?id=<?php echo urlencode($item["id"]); ?>&csrf_token=<?php echo urlencode($csrfToken); ?>"
                                               class="small text-muted text-decoration-underline ms-2"
                                               onclick="return confirm('\'<?php echo htmlspecialchars($item["name"], ENT_QUOTES); ?>\' 도서를 장바구니에서 삭제하시겠습니까?');">삭제</a>
                                        </div>
                                    </div>

                                    <div class="text-end tabular-nums">
                                        <div class="small text-muted mb-1">소계</div>
                                        <strong class="fs-5 text-dark"><span id="subtotal-<?php echo htmlspecialchars($id); ?>"><?php echo number_format($subTotal); ?></span>원</strong>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </section>

                        <!-- 우측 35%: 인쇄 영수증형 주문 요약 패널 -->
                        <aside class="bm-cart-receipt">
                            <p class="bm-eyebrow mb-1">ORDER SUMMARY</p>
                            <h4 class="bm-serif fw-bold pb-3 mb-2 bm-hairline-bottom">주문 요약</h4>

                            <div class="bm-cart-receipt-row">
                                <span class="text-muted">총 주문 수량</span>
                                <strong id="cart-total-count" class="tabular-nums"><?php echo $totalCount; ?>권</strong>
                            </div>
                            <?php $shipInfo = calculateShippingFee($conn ?? null, $totalSum); ?>
                            <div class="bm-cart-receipt-row">
                                <span class="text-muted">배송비</span>
                                <span class="fw-medium"><?php echo htmlspecialchars($shipInfo['label']); ?></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-baseline py-3 mb-3">
                                <span class="fw-bold">총 결제 예정 금액</span>
                                <strong class="fs-4 bm-serif tabular-nums" style="color: #D94E28;">
                                    <span id="cart-total-sum"><?php echo number_format($totalSum); ?></span>원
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
                                <a href="./deleteCart.php?csrf_token=<?php echo urlencode($csrfToken); ?>"
                                   class="small text-muted text-decoration-underline"
                                   onclick="return confirm('장바구니의 모든 도서를 비우시겠습니까?');">장바구니 전체 비우기</a>
                            </div>
                        </aside>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </main>

    <script>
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

            const totalSumEl = document.getElementById('cart-total-sum');
            if (totalSumEl) totalSumEl.textContent = grandTotal.toLocaleString();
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
