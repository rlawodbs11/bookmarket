<?php
/**
 * ============================================================================
 * [파일 개요] trackDelivery.php - 에디토리얼 실시간 가상 배송 조회 페이지
 * ============================================================================
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once "./dbconn.php";
require_once "./deliveryTracker.php";

ensureDeliveryColumns($conn);

$sessionId = trim((string)($_SESSION["sessionId"] ?? ""));
$queryOrderId = strtoupper(trim((string)($_GET["order_id"] ?? "")));

$trackedOrder = null;
$trackedItems = [];
$timeline = null;
$lookupError = "";
$myRecentOrders = [];

if ($sessionId !== "" && $conn) {
    $rStmt = mysqli_prepare($conn, "SELECT order_id, status, total_price, order_date, tracking_number FROM orders WHERE member_id = ? ORDER BY order_date DESC LIMIT 10");
    if ($rStmt) {
        mysqli_stmt_bind_param($rStmt, "s", $sessionId);
        mysqli_stmt_execute($rStmt);
        $rRes = mysqli_stmt_get_result($rStmt);
        while ($mr = mysqli_fetch_assoc($rRes)) {
            $myRecentOrders[] = ensureOrderTrackingAssigned($conn, $mr);
        }
        mysqli_stmt_close($rStmt);
    }

    $targetOrderId = $queryOrderId;
    if ($targetOrderId === "" && !empty($myRecentOrders)) {
        $targetOrderId = $myRecentOrders[0]["order_id"];
    }

    if ($targetOrderId !== "") {
        $stmt = mysqli_prepare($conn, "SELECT * FROM orders WHERE order_id = ? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $targetOrderId);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $row = mysqli_fetch_assoc($res) ?: null;
            mysqli_stmt_close($stmt);

            $isAdmin = ($sessionId === "admin");
            $isOwner = ($row && !empty($row["member_id"]) && $row["member_id"] === $sessionId);

            if ($row && ($isAdmin || $isOwner)) {
                $trackedOrder = ensureOrderTrackingAssigned($conn, $row);
                $timeline = buildVirtualDeliveryTimeline($trackedOrder);

                $iStmt = mysqli_prepare($conn, "SELECT b_id, b_name, unit_price, quantity, total_price FROM order_item WHERE order_id = ?");
                if ($iStmt) {
                    mysqli_stmt_bind_param($iStmt, "s", $trackedOrder["order_id"]);
                    mysqli_stmt_execute($iStmt);
                    $iRes = mysqli_stmt_get_result($iStmt);
                    while ($it = mysqli_fetch_assoc($iRes)) {
                        $trackedItems[] = $it;
                    }
                    mysqli_stmt_close($iStmt);
                }
            } elseif ($queryOrderId !== "") {
                $lookupError = "본인 계정의 주문번호만 조회할 수 있습니다. 주문번호를 다시 확인해 주세요.";
            }
        }
    }
}
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>배송 조회 — BookMarket</title>
    <link href="https://getbootstrap.com/docs/5.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body class="d-flex flex-column h-100">
    <?php require "./menu.php"; ?>

    <main class="flex-grow-1" style="padding-top: 84px;">
        <div class="container py-4 py-lg-5">
            <!-- 상단 에디토리얼 헤더 & 인라인 주문번호 검색 -->
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 pb-4 mb-4 bm-hairline-bottom">
                <div>
                    <p class="bm-eyebrow mb-1">DELIVERY TRACKING</p>
                    <h1 class="bm-serif display-6 fw-bold mb-1">배송 조회</h1>
                    <p class="text-muted small mb-0">로그인하신 계정의 주문 내역과 실시간 가상 배송 현황을 언제든 다시 확인하실 수 있습니다.</p>
                </div>
                <?php if ($sessionId !== ""): ?>
                <form method="get" action="./trackDelivery.php" class="d-flex gap-2" style="min-width: 300px;">
                    <input type="text"
                           id="track-order-id"
                           name="order_id"
                           class="form-control form-control-sm font-monospace"
                           placeholder="주문번호 (예: BM20261127-A1B2C3)"
                           value="<?php echo htmlspecialchars($queryOrderId !== '' ? $queryOrderId : ($trackedOrder['order_id'] ?? '')); ?>"
                           required>
                    <button type="submit" class="btn btn-dark btn-sm px-3 text-nowrap">조회</button>
                </form>
                <?php endif; ?>
            </div>

            <?php if ($sessionId === ""): ?>
                <div class="p-5 text-center bg-white" style="border: 1px solid #DDD7CC;">
                    <div class="my-3">
                        <p class="bm-eyebrow mb-2">LOGIN REQUIRED</p>
                        <h4 class="bm-serif fw-bold">로그인이 필요한 서비스입니다</h4>
                        <p class="text-muted small mb-4">모든 주문 및 배송 조회는 로그인 후 안전하게 이용하실 수 있습니다.</p>
                        <div class="d-flex justify-content-center gap-2">
                            <a href="./login.php?reason=delivery&redirect=.%2FtrackDelivery.php" class="btn btn-dark px-4">로그인하러 가기</a>
                            <a href="./addMember.php" class="btn btn-outline-secondary px-4">회원가입</a>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <?php if (!empty($myRecentOrders)): ?>
                    <div class="mb-4 pb-3 bm-hairline-bottom d-flex flex-wrap align-items-center gap-2">
                        <span class="small text-muted me-2 fw-semibold">내 최근 주문</span>
                        <?php foreach ($myRecentOrders as $mr):
                            $isCurrentBtn = ($trackedOrder && $trackedOrder['order_id'] === $mr['order_id']);
                        ?>
                            <a href="./trackDelivery.php?order_id=<?php echo urlencode($mr['order_id']); ?>"
                               class="btn btn-sm <?php echo $isCurrentBtn ? 'btn-dark' : 'btn-outline-secondary'; ?>" style="font-size: 0.78rem;">
                                <?php echo htmlspecialchars($mr['order_id']); ?> (<?php echo htmlspecialchars($mr['status']); ?>)
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($lookupError !== ""): ?>
                    <div class="alert alert-warning border rounded-0 small mb-4" role="alert">
                        <i class="bi bi-shield-lock me-2"></i><?php echo htmlspecialchars($lookupError); ?>
                    </div>
                <?php endif; ?>

                <?php if (!$trackedOrder && empty($myRecentOrders) && $lookupError === ""): ?>
                    <div class="p-5 text-center bg-white" style="border: 1px solid #DDD7CC;">
                        <h5 class="bm-serif fw-bold">조회할 주문 내역이 아직 없습니다</h5>
                        <p class="text-muted small mb-4">도서를 주문하시면 이곳에서 실시간 배송 현황을 바로 확인하실 수 있습니다.</p>
                        <a href="./books.php" class="btn btn-primary px-4">도서 둘러보기</a>
                    </div>
                <?php elseif ($trackedOrder && $timeline):
                    $stepIdx = (int)$timeline['step_index'];
                    $st = $timeline['status'];
                    $badgeCls = getOrderStatusBadgeClass($st);
                ?>
                    <!-- 4단계 1px 헤어라인 수평 스텝퍼 -->
                    <div class="p-4 mb-4 bg-white" style="border: 1px solid #141413;">
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 pb-3 bm-hairline-bottom">
                            <div>
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <span class="badge <?php echo $badgeCls; ?> px-2 py-1"><?php echo htmlspecialchars($st); ?></span>
                                    <span class="font-monospace fw-bold fs-5"><?php echo htmlspecialchars($trackedOrder['order_id']); ?></span>
                                </div>
                                <p class="text-muted small mb-0"><?php echo htmlspecialchars($timeline['current_summary']); ?></p>
                            </div>
                            <div class="text-md-end">
                                <div class="small text-muted"><?php echo htmlspecialchars($timeline['courier_name']); ?> (가상 운송장)</div>
                                <div class="d-inline-flex align-items-center gap-2">
                                    <span id="tracking-no-text" class="font-monospace fw-bold text-dark"><?php echo htmlspecialchars($timeline['tracking_number']); ?></span>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="copyTrackingNo()">복사</button>
                                </div>
                            </div>
                        </div>

                        <?php if ($stepIdx > 0): ?>
                            <div class="bm-track-stepper my-4">
                                <?php foreach ($timeline['steps'] as $step):
                                    $isDone = ($step['index'] < $stepIdx);
                                    $isCurr = ($step['index'] === $stepIdx);
                                    $stepCls = $isCurr ? 'is-active' : ($isDone ? 'is-done' : '');
                                ?>
                                    <div class="bm-track-step <?php echo $stepCls; ?>">
                                        <div class="bm-track-dot"><?php echo $isDone ? '✓' : '0' . (int)$step['index']; ?></div>
                                        <div class="bm-track-step-label"><?php echo htmlspecialchars($step['label']); ?></div>
                                        <div class="bm-track-step-desc"><?php echo htmlspecialchars($step['desc']); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="row g-3 pt-3 bm-hairline-top small">
                            <div class="col-md-4">
                                <div class="text-muted">수령인 / 연락처</div>
                                <div class="fw-semibold"><?php echo htmlspecialchars($trackedOrder['customer_name']); ?> (<?php echo htmlspecialchars($trackedOrder['phone']); ?>)</div>
                            </div>
                            <div class="col-md-5">
                                <div class="text-muted">배송지</div>
                                <div class="fw-semibold"><?php echo htmlspecialchars($trackedOrder['address']); ?></div>
                            </div>
                            <div class="col-md-3">
                                <div class="text-muted">배송 예정일 / 담당 기사</div>
                                <div class="fw-semibold">
                                    <?php echo htmlspecialchars($trackedOrder['shipping_date']); ?>
                                    <?php if (!empty($timeline['driver_name'])): ?>
                                        <div style="color: #D94E28;" class="small"><?php echo htmlspecialchars($timeline['driver_name']); ?> (<?php echo htmlspecialchars($timeline['driver_phone']); ?>)</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 하단 60:40 스플릿 (좌: 물류 이동 기록 / 우: 주문 도서 전표) -->
                    <div class="row g-4">
                        <div class="col-lg-7">
                            <div class="p-4 h-100 bg-white" style="border: 1px solid #DDD7CC;">
                                <h5 class="bm-serif fw-bold mb-3 pb-2 bm-hairline-bottom">배송 이동 상세 이력</h5>
                                <div class="bm-track-timeline">
                                    <?php foreach ($timeline['events'] as $evIdx => $ev): ?>
                                        <div class="bm-track-event <?php echo ($evIdx === 0) ? 'is-latest' : ''; ?>">
                                            <div class="bm-track-event-marker"></div>
                                            <div>
                                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mb-1">
                                                    <span class="fw-bold"><?php echo htmlspecialchars($ev['status']); ?> · <?php echo htmlspecialchars($ev['location']); ?></span>
                                                    <span class="small text-muted font-monospace"><?php echo htmlspecialchars($ev['time']); ?></span>
                                                </div>
                                                <div class="small text-muted"><?php echo htmlspecialchars($ev['detail']); ?></div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-5">
                            <div class="p-4 h-100 bg-white d-flex flex-column" style="border: 1px solid #DDD7CC;">
                                <h5 class="bm-serif fw-bold mb-3 pb-2 bm-hairline-bottom">주문 도서 전표 (<?php echo count($trackedItems); ?>종)</h5>
                                <ul class="list-group list-group-flush mb-3">
                                    <?php foreach ($trackedItems as $it): ?>
                                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center bg-transparent">
                                            <div>
                                                <a href="./book.php?id=<?php echo urlencode($it['b_id']); ?>" class="fw-semibold text-dark text-decoration-none">
                                                    <?php echo htmlspecialchars($it['b_name']); ?>
                                                </a>
                                                <div class="small text-muted"><?php echo (int)$it['quantity']; ?>권</div>
                                            </div>
                                            <span class="fw-bold tabular-nums small"><?php echo number_format((int)$it['total_price']); ?>원</span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                                <div class="d-flex justify-content-between pt-3 bm-hairline-top mb-3">
                                    <span class="text-muted">총 결제 금액</span>
                                    <strong class="fs-5 tabular-nums" style="color: #D94E28;"><?php echo number_format((int)$trackedOrder['total_price']); ?>원</strong>
                                </div>
                                <div class="d-flex gap-2 mt-auto">
                                    <a href="./myOrders.php" class="btn btn-dark btn-sm flex-fill">내 주문 내역</a>
                                    <a href="./welcome.php" class="btn btn-outline-secondary btn-sm flex-fill">홈으로</a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>

    <script>
        function copyTrackingNo() {
            const el = document.getElementById('tracking-no-text');
            if (!el) return;
            const txt = el.textContent.trim();
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(txt).then(() => {
                    alert('운송장 번호(' + txt + ')가 복사되었습니다.');
                });
            }
        }
    </script>

    <?php require "./footer.php"; ?>
