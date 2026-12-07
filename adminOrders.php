<?php
/**
 * ============================================================================
 * [파일명] adminOrders.php - 관리자 전용 주문 및 배송 상태 통합 관리 콘솔
 * ============================================================================
 * 1. 역할:
 *    - 쇼핑몰에서 접수된 전체 주문 내역(`orders`, `order_item`)을 관리자 권한으로 조회하고,
 *      배송 상태(주문완료 → 배송준비 → 배송중 → 배송완료 → 주문취소)를 실시간으로 변경/관리합니다.
 *    - 주문 상태별 건수 및 누적 매출액 KPI 통계를 상단에 시각화하여 운영 현황을 즉시 파악할 수 있습니다.
 *    - 주문 상세 모달을 통해 각 주문의 수령지 상세 주소 및 도서별 단가/수량/소계를 즉각 검토할 수 있습니다.
 *
 * 2. 연동 파일:
 *    - adminSidebar.php : 공통 백오피스 네비게이션 헤더 및 푸터
 *    - dbconn.php       : DB 조회 및 배송 상태 UPDATE 처리
 *
 * 3. 교수님 시연 대비 핵심 포인트:
 *    - [RBAC 관리자 보안 인증]:
 *      비로그인 또는 일반 회원이 직접 URL을 입력해 들어오면 즉시 `login.php`로 튕겨내고 접근 차단합니다.
 *    - [배송 상태 전환 및 재고 연동]:
 *      관리자가 임의로 '주문취소'로 전환할 경우 소속 품목의 수량을 파악하여 도서 재고를 자동으로 복구합니다.
 * ============================================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once "./dbconn.php";
require_once "./deliveryTracker.php";
ensureDeliveryColumns($conn);
require_once "./adminSidebar.php";

// 관리자 권한 체크
requireAdminAuth();

$alertMsg = "";
$alertError = "";

// [배송 상태 변경 처리]
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"]) && $_POST["action"] === "update_status") {
    // [보안 핵심] CSRF 토큰 검증: 악의적인 외부 사이트로부터의 강제 주문 상태 조작 공격 차단
    if (!verifyCsrfToken($_POST["csrf_token"] ?? "")) {
        echo "<script>alert('유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.'); history.back();</script>";
        exit;
    }

    $orderId = trim($_POST["order_id"] ?? "");
    $newStatus = trim($_POST["new_status"] ?? "");
    $validStatuses = ["주문완료", "배송준비", "배송중", "배송완료", "주문취소"];

    if (in_array($newStatus, $validStatuses, true) && !empty($orderId) && $conn) {
        // 기존 상태 확인
        $oldStmt = mysqli_prepare($conn, "SELECT status FROM orders WHERE order_id = ?");
        mysqli_stmt_bind_param($oldStmt, "s", $orderId);
        mysqli_stmt_execute($oldStmt);
        $oldRes = mysqli_stmt_get_result($oldStmt);
        $oldRow = mysqli_fetch_assoc($oldRes);
        mysqli_stmt_close($oldStmt);

        if ($oldRow) {
            $prevStatus = $oldRow["status"];
            // 만약 새로 '주문취소'로 변경되고 이전에는 취소가 아니었다면 재고 복원
            if ($newStatus === "주문취소" && $prevStatus !== "주문취소") {
                mysqli_begin_transaction($conn);
                try {
                    $uStmt = mysqli_prepare($conn, "UPDATE orders SET status = ? WHERE order_id = ?");
                    mysqli_stmt_bind_param($uStmt, "ss", $newStatus, $orderId);
                    mysqli_stmt_execute($uStmt);
                    mysqli_stmt_close($uStmt);

                    // 재고 원복
                    $itStmt = mysqli_prepare($conn, "SELECT b_id, quantity FROM order_item WHERE order_id = ?");
                    mysqli_stmt_bind_param($itStmt, "s", $orderId);
                    mysqli_stmt_execute($itStmt);
                    $itRes = mysqli_stmt_get_result($itStmt);

                    $stockStmt = mysqli_prepare($conn, "UPDATE book SET b_unitsInStock = b_unitsInStock + ? WHERE b_id = ?");
                    while ($itRow = mysqli_fetch_assoc($itRes)) {
                        $q = (int)$itRow["quantity"];
                        $b = $itRow["b_id"];
                        mysqli_stmt_bind_param($stockStmt, "is", $q, $b);
                        mysqli_stmt_execute($stockStmt);
                    }
                    mysqli_stmt_close($itStmt);
                    mysqli_stmt_close($stockStmt);

                    mysqli_commit($conn);
                    $alertMsg = "주문 [{$orderId}]의 상태가 '주문취소'로 변경되었으며 재고가 복원되었습니다.";
                } catch (Exception $e) {
                    mysqli_rollback($conn);
                    $alertError = "상태 변경 중 오류: " . $e->getMessage();
                }
            } else {
                $uStmt = mysqli_prepare($conn, "UPDATE orders SET status = ? WHERE order_id = ?");
                mysqli_stmt_bind_param($uStmt, "ss", $newStatus, $orderId);
                mysqli_stmt_execute($uStmt);
                mysqli_stmt_close($uStmt);
                $alertMsg = "주문 [{$orderId}]의 배송 상태가 '{$newStatus}'(으)로 갱신되었습니다.";
            }
        }
    }
}

// 필터 파라미터 수신
$statusFilter = trim($_GET["status"] ?? "");
$searchKeyword = trim($_GET["search"] ?? "");

// KPI 통계 조회
$kpiTotalCount = 0;
$kpiTotalRevenue = 0;
$kpiPendingCount = 0;
$kpiShippingCount = 0;

if ($conn) {
    $kRes = mysqli_query($conn, "SELECT 
        COUNT(*) as total_orders, 
        COALESCE(SUM(total_price), 0) as total_rev,
        COALESCE(SUM(CASE WHEN status = '주문완료' THEN 1 ELSE 0 END), 0) as pending_cnt,
        COALESCE(SUM(CASE WHEN status = '배송중' THEN 1 ELSE 0 END), 0) as shipping_cnt
        FROM orders WHERE status != '주문취소'");
    if ($kRes && $kRow = mysqli_fetch_assoc($kRes)) {
        $kpiTotalCount = (int)$kRow["total_orders"];
        $kpiTotalRevenue = (int)$kRow["total_rev"];
        $kpiPendingCount = (int)$kRow["pending_cnt"];
        $kpiShippingCount = (int)$kRow["shipping_cnt"];
    }
}

// 주문 목록 조회 (필터 및 검색어 적용)
$whereClauses = ["1=1"];
$params = [];
$types = "";

if (!empty($statusFilter)) {
    $whereClauses[] = "status = ?";
    $params[] = $statusFilter;
    $types .= "s";
}

if (!empty($searchKeyword)) {
    $whereClauses[] = "(order_id LIKE ? OR customer_name LIKE ? OR phone LIKE ?)";
    $likeKw = "%" . $searchKeyword . "%";
    $params[] = $likeKw;
    $params[] = $likeKw;
    $params[] = $likeKw;
    $types .= "sss";
}

$sqlOrders = "SELECT * FROM orders WHERE " . implode(" AND ", $whereClauses) . " ORDER BY order_date DESC";
$ordersList = [];

if ($conn) {
    $stmt = mysqli_prepare($conn, $sqlOrders);
    if (!empty($types)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            // 품목 목록
            $items = [];
            $iStmt = mysqli_prepare($conn, "SELECT * FROM order_item WHERE order_id = ?");
            mysqli_stmt_bind_param($iStmt, "s", $row["order_id"]);
            mysqli_stmt_execute($iStmt);
            $iRes = mysqli_stmt_get_result($iStmt);
            if ($iRes) {
                while ($iRow = mysqli_fetch_assoc($iRes)) {
                    $items[] = $iRow;
                }
            }
            mysqli_stmt_close($iStmt);
            $row["items"] = $items;
            $ordersList[] = $row;
        }
    }
    mysqli_stmt_close($stmt);
}

// CSRF 토큰 발급 (상태 변경 폼 검증용)
$csrfToken = getCsrfToken();

// 상단 헤더 렌더링
renderAdminHeader('orders', '주문 및 배송 관리', '실시간 주문 접수 현황 모니터링 및 단계별 배송 상태 전환');
?>

<div class="row g-3 mb-4">
    <!-- KPI 1: 총 유효 주문 건수 -->
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="text-secondary small fw-medium">총 주문 건수</span>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><i class="bi bi-bag-check"></i></span>
            </div>
            <div class="fs-3 fw-bold tabular-nums"><?php echo number_format($kpiTotalCount); ?>건</div>
            <div class="text-muted small mt-1">취소 제외 유효 주문</div>
        </div>
    </div>

    <!-- KPI 2: 누적 주문 매출액 -->
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="text-secondary small fw-medium">누적 주문 매출액</span>
                <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-currency-krw"></i></span>
            </div>
            <div class="fs-3 fw-bold text-success tabular-nums"><?php echo number_format($kpiTotalRevenue); ?>원</div>
            <div class="text-muted small mt-1">총 결제 완료 누계</div>
        </div>
    </div>

    <!-- KPI 3: 신규 접수(주문완료) 대기 -->
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="text-secondary small fw-medium">신규 주문 대기</span>
                <span class="badge bg-warning-subtle text-warning border border-warning-subtle"><i class="bi bi-bell"></i></span>
            </div>
            <div class="fs-3 fw-bold text-warning tabular-nums"><?php echo number_format($kpiPendingCount); ?>건</div>
            <div class="text-muted small mt-1">배송 처리 대기 주문</div>
        </div>
    </div>

    <!-- KPI 4: 현재 배송 중 -->
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="text-secondary small fw-medium">배송 진행 중</span>
                <span class="badge bg-info-subtle text-info border border-info-subtle"><i class="bi bi-truck"></i></span>
            </div>
            <div class="fs-3 fw-bold text-info tabular-nums"><?php echo number_format($kpiShippingCount); ?>건</div>
            <div class="text-muted small mt-1">택배 이동 중 주문</div>
        </div>
    </div>
</div>

<?php if (!empty($alertMsg)): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i><?php echo htmlspecialchars($alertMsg); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<?php if (!empty($alertError)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo htmlspecialchars($alertError); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<!-- 필터 & 검색 툴바 -->
<div class="adm-card mb-4">
    <div class="adm-card-header flex-wrap">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="adminOrders.php" class="btn btn-sm <?php echo empty($statusFilter) ? 'btn-dark' : 'btn-outline-secondary'; ?>">
                전체
            </a>
            <a href="adminOrders.php?status=주문완료" class="btn btn-sm <?php echo $statusFilter === '주문완료' ? 'btn-primary' : 'btn-outline-primary'; ?>">
                주문완료 <?php if ($kpiPendingCount > 0): ?><span class="badge bg-white text-primary ms-1"><?php echo $kpiPendingCount; ?></span><?php endif; ?>
            </a>
            <a href="adminOrders.php?status=배송준비" class="btn btn-sm <?php echo $statusFilter === '배송준비' ? 'btn-warning text-dark' : 'btn-outline-warning text-dark'; ?>">
                배송준비
            </a>
            <a href="adminOrders.php?status=배송중" class="btn btn-sm <?php echo $statusFilter === '배송중' ? 'btn-info text-dark' : 'btn-outline-info text-dark'; ?>">
                배송중
            </a>
            <a href="adminOrders.php?status=배송완료" class="btn btn-sm <?php echo $statusFilter === '배송완료' ? 'btn-success' : 'btn-outline-success'; ?>">
                배송완료
            </a>
            <a href="adminOrders.php?status=주문취소" class="btn btn-sm <?php echo $statusFilter === '주문취소' ? 'btn-danger' : 'btn-outline-danger'; ?>">
                주문취소
            </a>
        </div>

        <form method="get" action="adminOrders.php" class="d-flex gap-2">
            <?php if (!empty($statusFilter)): ?>
                <input type="hidden" name="status" value="<?php echo htmlspecialchars($statusFilter); ?>">
            <?php endif; ?>
            <input type="text" name="search" class="form-control form-control-sm" placeholder="주문번호, 주문자명, 연락처" value="<?php echo htmlspecialchars($searchKeyword); ?>" style="width: 220px;">
            <button type="submit" class="btn btn-sm btn-adm-outline">
                <i class="bi bi-search"></i> 검색
            </button>
            <?php if (!empty($searchKeyword) || !empty($statusFilter)): ?>
                <a href="adminOrders.php" class="btn btn-sm btn-outline-secondary" title="필터 초기화">
                    <i class="bi bi-arrow-clockwise"></i>
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- 주문 목록 테이블 -->
    <div class="table-responsive">
        <table class="adm-table w-100 mb-0">
            <thead>
                <tr>
                    <th style="width: 14%;">주문번호</th>
                    <th style="width: 13%;">주문자(회원ID)</th>
                    <th style="width: 28%;">주문 품목 요약</th>
                    <th style="width: 12%;" class="text-end">결제금액</th>
                    <th style="width: 13%;" class="text-center">주문일시</th>
                    <th style="width: 10%;" class="text-center">배송상태</th>
                    <th style="width: 10%;" class="text-center">상태변경 / 관리</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($ordersList)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                            일치하는 주문 내역이 없습니다.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($ordersList as $ord): 
                        $ord = ensureOrderTrackingAssigned($conn, $ord);
                        $st = $ord["status"];
                        $stBadge = "badge " . getOrderStatusBadgeClass($st);

                        // 품목 요약 문자열
                        $itemSummary = "";
                        $firstItem = $ord["items"][0] ?? null;
                        if ($firstItem) {
                            $cnt = count($ord["items"]);
                            $itemSummary = htmlspecialchars($firstItem["b_name"]);
                            if ($cnt > 1) {
                                $itemSummary .= " 외 " . ($cnt - 1) . "건";
                            }
                        } else {
                            $itemSummary = "품목 정보 없음";
                        }
                    ?>
                        <tr>
                            <td>
                                <span class="font-monospace fw-bold text-dark"><?php echo htmlspecialchars($ord["order_id"]); ?></span>
                                <div class="small text-muted font-monospace mt-1">
                                    <?php echo htmlspecialchars($ord["tracking_number"] ?? ""); ?>
                                </div>
                            </td>
                            <td>
                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($ord["customer_name"]); ?></div>
                                <div class="small text-muted">
                                    <?php echo !empty($ord["member_id"]) ? "@" . htmlspecialchars($ord["member_id"]) : "<span class='badge bg-light text-secondary border'>비회원</span>"; ?>
                                    | <?php echo htmlspecialchars($ord["phone"]); ?>
                                </div>
                            </td>
                            <td>
                                <div class="fw-medium text-dark text-truncate" style="max-width: 320px;" title="<?php echo $itemSummary; ?>">
                                    <?php echo $itemSummary; ?>
                                </div>
                                <div class="small text-muted mt-1">
                                    배송지: <?php echo htmlspecialchars(mb_substr($ord["address"], 0, 24) . (mb_strlen($ord["address"]) > 24 ? "..." : "")); ?>
                                </div>
                            </td>
                            <td class="text-end fw-bold text-danger tabular-nums">
                                <?php echo number_format($ord["total_price"]); ?>원
                            </td>
                            <td class="text-center small text-muted tabular-nums">
                                <?php echo htmlspecialchars($ord["order_date"]); ?>
                            </td>
                            <td class="text-center">
                                <span class="<?php echo $stBadge; ?>"><?php echo htmlspecialchars($st); ?></span>
                            </td>
                            <td class="text-center">
                                <div class="d-flex align-items-center justify-content-center gap-1">
                                    <!-- 상태 변경 폼 드롭다운 -->
                                    <form method="post" action="adminOrders.php" class="d-inline">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($ord["order_id"]); ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                                        <select name="new_status" class="form-select form-select-sm" style="width: 105px; font-size: 0.8rem;" onchange="this.form.submit()">
                                            <option value="주문완료" <?php echo $st === '주문완료' ? 'selected' : ''; ?>>주문완료</option>
                                            <option value="배송준비" <?php echo $st === '배송준비' ? 'selected' : ''; ?>>배송준비</option>
                                            <option value="배송중" <?php echo $st === '배송중' ? 'selected' : ''; ?>>배송중</option>
                                            <option value="배송완료" <?php echo $st === '배송완료' ? 'selected' : ''; ?>>배송완료</option>
                                            <option value="주문취소" <?php echo $st === '주문취소' ? 'selected' : ''; ?>>주문취소</option>
                                        </select>
                                    </form>

                                    <!-- 배송 조회 바로가기 -->
                                    <a href="./trackDelivery.php?order_id=<?php echo urlencode($ord["order_id"]); ?>" target="_blank" class="btn btn-sm btn-outline-primary" title="가상 배송 조회">
                                        <i class="bi bi-truck"></i>
                                    </a>

                                    <!-- 주문 상세 모달 트리거 -->
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#orderModal-<?php echo preg_replace('/[^a-zA-Z0-9]/', '', $ord["order_id"]); ?>" title="상세 영수증 보기">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>

                                <!-- 모달 UI -->
                                <div class="modal fade" id="orderModal-<?php echo preg_replace('/[^a-zA-Z0-9]/', '', $ord["order_id"]); ?>" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog modal-dialog-centered modal-lg text-start">
                                        <div class="modal-content">
                                            <div class="modal-header bg-light">
                                                <h5 class="modal-title fw-bold">
                                                    <i class="bi bi-receipt text-primary me-2"></i>주문 상세 영수증 (#<?php echo htmlspecialchars($ord["order_id"]); ?>)
                                                </h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body p-4">
                                                <div class="row g-3 mb-4">
                                                    <div class="col-md-6">
                                                        <div class="text-muted small">주문자 / 회원ID</div>
                                                        <div class="fw-bold"><?php echo htmlspecialchars($ord["customer_name"]); ?> (<?php echo htmlspecialchars($ord["member_id"] ?: '비회원'); ?>)</div>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <div class="text-muted small">연락처 / 배송 예정일</div>
                                                        <div class="fw-medium"><?php echo htmlspecialchars($ord["phone"]); ?> / <?php echo htmlspecialchars($ord["shipping_date"]); ?></div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="text-muted small">배송지 주소</div>
                                                        <div class="fw-medium">
                                                            <?php if (!empty($ord["zip_code"])): ?>[<?php echo htmlspecialchars($ord["zip_code"]); ?>]<?php endif; ?>
                                                            <?php echo htmlspecialchars($ord["address"]); ?>
                                                        </div>
                                                    </div>
                                                </div>

                                                <h6 class="fw-bold mb-2 text-secondary">주문 도서 품목 리스트</h6>
                                                <div class="table-responsive border rounded">
                                                    <table class="table table-hover align-middle text-center mb-0">
                                                        <thead class="table-light small">
                                                            <tr>
                                                                <th>도서코드</th>
                                                                <th class="text-start">도서명</th>
                                                                <th>단가</th>
                                                                <th>수량</th>
                                                                <th>소계</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php foreach ($ord["items"] as $it): ?>
                                                                <tr>
                                                                    <td><span class="badge bg-secondary font-monospace"><?php echo htmlspecialchars($it["b_id"]); ?></span></td>
                                                                    <td class="text-start fw-bold"><?php echo htmlspecialchars($it["b_name"]); ?></td>
                                                                    <td class="tabular-nums"><?php echo number_format($it["unit_price"]); ?>원</td>
                                                                    <td><span class="badge bg-light text-dark border"><?php echo (int)$it["quantity"]; ?>권</span></td>
                                                                    <td class="tabular-nums fw-bold text-danger"><?php echo number_format($it["total_price"]); ?>원</td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        </tbody>
                                                        <tfoot>
                                                            <tr class="table-light">
                                                                <td colspan="4" class="text-end fw-bold">최종 결제 금액:</td>
                                                                <td class="fw-bold fs-5 text-danger tabular-nums"><?php echo number_format($ord["total_price"]); ?>원</td>
                                                            </tr>
                                                        </tfoot>
                                                    </table>
                                                </div>
                                            </div>
                                            <div class="modal-footer bg-light">
                                                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">닫기</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
renderAdminFooter();
?>
