<?php
/**
 * ============================================================================
 * [파일명] admin.php
 * [역  할] BookMarket 관리자 콘솔의 메인 대시보드 페이지
 * [기  능]
 *   1) 핵심 KPI 집계: 총 도서 수, 총 재고 부수, 평균 정가, 재고 자산 총액,
 *      회원 수, 게시글 수 및 누적 조회수, 오늘/누적 방문자 수를 DB에서 집계합니다.
 *   2) 카테고리별 도서 비중 시각화: GROUP BY 쿼리와 Chart.js 도넛 차트를 연동하여
 *      분야별 도서 종수와 재고 비중을 시각적으로 보여줍니다.
 *   3) 재고 부족 알림: 재고가 50권 이하인 도서를 자동 추출해 관리자에게 알립니다.
 *   4) 최신 현황 프리뷰: 최근 등록 도서 6건과 최근 게시글 5건을 한 화면에 표시합니다.
 *
 * [교수님 질문 대비 SQL 포인트]
 * - `COALESCE(SUM(...), 0)`: 테이블에 데이터가 하나도 없을 때 SUM() 결과가 NULL이 되어
 *   화면 출력 오류가 나는 것을 방지하고 0을 반환하게 하는 SQL 표준 함수입니다.
 * - `COUNT(DISTINCT ip)`: 같은 사람이 하루에 여러 페이지를 새로고침해도 고유 IP 기준으로
 *   순방문자(UV, Unique Visitor)를 중복 없이 1명으로 정확히 계산합니다.
 * ============================================================================
 */
require_once "./dbconn.php";
require_once "./adminSidebar.php";
// [보안 검증] 관리자 계정('admin')으로 로그인한 경우에만 대시보드 접근 허용
requireAdminAuth();

// 1. 도서 카탈로그 핵심 지표
$bookCount = 0;
$totalStock = 0;
$avgPrice = 0;
$totalAssetValue = 0;
$res = mysqli_query($conn, "SELECT COUNT(*) AS cnt, COALESCE(SUM(b_unitsInStock), 0) AS stock_sum, COALESCE(AVG(b_unitPrice), 0) AS price_avg, COALESCE(SUM(b_unitPrice * b_unitsInStock), 0) AS asset_val FROM book");
if ($res && ($row = mysqli_fetch_assoc($res))) {
    $bookCount = (int)$row['cnt'];
    $totalStock = (int)$row['stock_sum'];
    $avgPrice = (int)round($row['price_avg']);
    $totalAssetValue = (float)$row['asset_val'];
}

// 2. 회원 지표
$memberCount = 0;
$res = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM member");
if ($res && ($row = mysqli_fetch_assoc($res))) {
    $memberCount = (int)$row['cnt'];
}

// 3. 게시판 지표
$boardCount = 0;
$totalHits = 0;
$res = mysqli_query($conn, "SELECT COUNT(*) AS cnt, COALESCE(SUM(hit), 0) AS hit_sum FROM board");
if ($res && ($row = mysqli_fetch_assoc($res))) {
    $boardCount = (int)$row['cnt'];
    $totalHits = (int)$row['hit_sum'];
}

// 4. 방문자 지표
$visitorCount = 0;
$totalVisits = 0;
$visitorTableExists = false;
$tableCheck = mysqli_query($conn, "SHOW TABLES LIKE 'visitor_log'");
if ($tableCheck && mysqli_num_rows($tableCheck) > 0) {
    $visitorTableExists = true;
    $today = date('Y/m/d');
    $res = mysqli_query($conn, "SELECT COUNT(DISTINCT ip) AS cnt FROM visitor_log WHERE visit_time LIKE '" . $today . "%'");
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        $visitorCount = (int)$row['cnt'];
    }
    $resTotal = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM visitor_log");
    if ($resTotal && ($rowT = mysqli_fetch_assoc($resTotal))) {
        $totalVisits = (int)$rowT['cnt'];
    }
}

// 4-1. Q&A 지표
$qnaTotalCount = 0;
$qnaWaitingCount = 0;
$resQnaTot = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM qna");
if ($resQnaTot) {
    $qnaTotalCount = (int)mysqli_fetch_assoc($resQnaTot)['cnt'];
}
$resQnaWait = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM qna WHERE status = '대기중'");
if ($resQnaWait) {
    $qnaWaitingCount = (int)mysqli_fetch_assoc($resQnaWait)['cnt'];
}

// 4-2. 주문 및 매출 지표
$orderTotalCount = 0;
$orderTotalRevenue = 0;
$orderPendingCount = 0;
$resOrd = mysqli_query($conn, "SELECT COUNT(*) AS cnt, COALESCE(SUM(total_price), 0) AS rev, COALESCE(SUM(CASE WHEN status='주문완료' THEN 1 ELSE 0 END), 0) AS pending FROM orders WHERE status != '주문취소'");
if ($resOrd && ($rO = mysqli_fetch_assoc($resOrd))) {
    $orderTotalCount = (int)$rO['cnt'];
    $orderTotalRevenue = (int)$rO['rev'];
    $orderPendingCount = (int)$rO['pending'];
}

// 최근 주문 5건
$recentOrders = [];
$resRecentOrders = mysqli_query($conn, "SELECT order_id, customer_name, total_price, status, order_date FROM orders ORDER BY order_date DESC LIMIT 5");
if ($resRecentOrders) {
    while ($r = mysqli_fetch_assoc($resRecentOrders)) {
        $recentOrders[] = $r;
    }
}

// 5. 카테고리별 도서 분포 (상위 6개)
$categoryStats = [];
$resCat = mysqli_query($conn, "SELECT COALESCE(NULLIF(TRIM(b_category), ''), '미분류') AS cat_name, COUNT(*) AS cnt, COALESCE(SUM(b_unitsInStock), 0) AS stock FROM book GROUP BY cat_name ORDER BY cnt DESC LIMIT 6");
if ($resCat) {
    while ($r = mysqli_fetch_assoc($resCat)) {
        $categoryStats[] = $r;
    }
}

// 6. 최근 등록 도서 6권
$recentBooks = [];
$resBooks = mysqli_query($conn, "SELECT b_id, b_name, b_author, b_unitPrice, b_category, b_unitsInStock, b_releaseDate FROM book ORDER BY b_id DESC LIMIT 6");
if ($resBooks) {
    while ($r = mysqli_fetch_assoc($resBooks)) {
        $recentBooks[] = $r;
    }
}

// 7. 재고 점검이 필요한 도서 (재고 50권 이하 상위 4권)
$lowStockBooks = [];
$resLow = mysqli_query($conn, "SELECT b_id, b_name, b_unitsInStock FROM book WHERE b_unitsInStock <= 50 ORDER BY b_unitsInStock ASC LIMIT 4");
if ($resLow) {
    while ($r = mysqli_fetch_assoc($resLow)) {
        $lowStockBooks[] = $r;
    }
}

// 8. 최근 게시글 5건
$recentPosts = [];
$resPosts = mysqli_query($conn, "SELECT num, id, name, subject, regist_day, hit FROM board ORDER BY num DESC LIMIT 5");
if ($resPosts) {
    while ($r = mysqli_fetch_assoc($resPosts)) {
        $recentPosts[] = $r;
    }
}

$headerActions = '
    <a href="adminBooksSync.php" class="btn-adm-outline">
        <i class="bi bi-cloud-arrow-down"></i>
        <span>YES24 자동 수집</span>
    </a>
    <a href="addBook.php" class="btn-adm-primary">
        <i class="bi bi-plus-lg"></i>
        <span>신규 도서 등록</span>
    </a>
';

renderAdminHeader(
    'dashboard',
    '대시보드 개요',
    '서점 카탈로그, 회원, 게시판 활동 및 실시간 트래픽 지표를 한눈에 관리합니다.',
    $headerActions
);
?>

<!-- 1단: 핵심 KPI 메트릭 카드 (4열) -->
<div class="row g-3 mb-4">
    <div class="col-xl-3 col-sm-6">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <span class="kpi-label">총 등록 도서</span>
                <span class="kpi-icon"><i class="bi bi-journal-text"></i></span>
            </div>
            <div class="kpi-value"><?php echo number_format($bookCount); ?><span class="fs-6 fw-normal text-muted ms-1">권</span></div>
            <div class="kpi-meta">
                <span class="badge-soft badge-soft-indigo">총 재고 <?php echo number_format($totalStock); ?>부</span>
                <span>&middot; 평균 ₩<?php echo number_format($avgPrice); ?></span>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-sm-6">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <span class="kpi-label">등록 회원 계정</span>
                <span class="kpi-icon"><i class="bi bi-people"></i></span>
            </div>
            <div class="kpi-value"><?php echo number_format($memberCount); ?><span class="fs-6 fw-normal text-muted ms-1">명</span></div>
            <div class="kpi-meta">
                <span class="badge-soft badge-soft-emerald"><i class="bi bi-shield-check"></i> 비밀번호 해시 보호</span>
                <a href="adminMembers.php" class="text-decoration-none ms-auto" style="color: var(--adm-accent); font-weight: 500;">관리 &rarr;</a>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-sm-6">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <span class="kpi-label">커뮤니티 게시글</span>
                <span class="kpi-icon"><i class="bi bi-chat-left-text"></i></span>
            </div>
            <div class="kpi-value"><?php echo number_format($boardCount); ?><span class="fs-6 fw-normal text-muted ms-1">건</span></div>
            <div class="kpi-meta">
                <span class="badge-soft badge-soft-slate">누적 조회 <?php echo number_format($totalHits); ?>회</span>
                <a href="adminBoard.php" class="text-decoration-none ms-auto" style="color: var(--adm-accent); font-weight: 500;">목록 &rarr;</a>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-sm-6">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <span class="kpi-label">금일 방문자 (고유 IP)</span>
                <span class="kpi-icon"><i class="bi bi-activity"></i></span>
            </div>
            <div class="kpi-value"><?php echo number_format($visitorCount); ?><span class="fs-6 fw-normal text-muted ms-1">명</span></div>
            <div class="kpi-meta">
                <?php if ($visitorTableExists): ?>
                    <span class="badge-soft badge-soft-emerald">누적 <?php echo number_format($totalVisits); ?> PV</span>
                <?php else: ?>
                    <span class="badge-soft badge-soft-amber">로그 미활성</span>
                <?php endif; ?>
                <a href="adminVisitors.php" class="text-decoration-none ms-auto" style="color: var(--adm-accent); font-weight: 500;">분석 &rarr;</a>
            </div>
        </div>
    </div>
</div>

<!-- 1-1단: 주문 및 매출 핵심 현황 퀵 바 -->
<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="adm-card p-3 d-flex align-items-center justify-content-between shadow-sm">
            <div class="d-flex align-items-center gap-3">
                <div class="rounded-3 bg-success-subtle text-success d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; font-size: 1.4rem;">
                    <i class="bi bi-currency-krw"></i>
                </div>
                <div>
                    <div class="text-secondary small fw-medium">누적 주문 매출액 (총 <?php echo number_format($orderTotalCount); ?>건)</div>
                    <div class="fs-4 fw-bold text-dark tabular-nums">₩<?php echo number_format($orderTotalRevenue); ?></div>
                </div>
            </div>
            <a href="adminOrders.php" class="btn-adm-outline py-1 px-3" style="font-size: 0.8rem;">
                전체 주문 &rarr;
            </a>
        </div>
    </div>
    <div class="col-md-6">
        <div class="adm-card p-3 d-flex align-items-center justify-content-between shadow-sm">
            <div class="d-flex align-items-center gap-3">
                <div class="rounded-3 bg-warning-subtle text-warning d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; font-size: 1.4rem;">
                    <i class="bi bi-box-seam"></i>
                </div>
                <div>
                    <div class="text-secondary small fw-medium">신규 주문 대기 (배송 미출고)</div>
                    <div class="fs-4 fw-bold text-warning tabular-nums"><?php echo number_format($orderPendingCount); ?>건</div>
                </div>
            </div>
            <a href="adminOrders.php?status=주문완료" class="btn-adm-primary py-1 px-3" style="font-size: 0.8rem;">
                배송 처리 &rarr;
            </a>
        </div>
    </div>
</div>

<!-- 4단: 최근 주문 접수 현황 (Full Width Table) -->
<div class="adm-card mb-4">
    <div class="adm-card-header">
        <h2 class="adm-card-title">
            <i class="bi bi-bag-check text-primary"></i>
            <span>최근 주문 접수 내역 (최신 5건)</span>
        </h2>
        <a href="adminOrders.php" class="btn-adm-outline py-1 px-2" style="font-size: 0.78rem;">
            <span>전체 주문 관리</span>
            <i class="bi bi-arrow-right"></i>
        </a>
    </div>
    <div tabindex="0" role="region" aria-labelledby="recent-orders-heading" class="table-wrapper">
        <table class="adm-table w-100">
            <thead>
                <tr>
                    <th scope="col" style="width: 20%;">주문번호</th>
                    <th scope="col" style="width: 25%;">주문자</th>
                    <th scope="col" class="text-end" style="width: 20%;">결제금액</th>
                    <th scope="col" class="text-center" style="width: 15%;">배송상태</th>
                    <th scope="col" class="text-center" style="width: 20%;">주문일시</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentOrders)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">접수된 주문 내역이 없습니다.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentOrders as $ro): 
                        $rst = $ro["status"];
                        $rstBadge = "badge-soft badge-soft-slate";
                        if ($rst === "주문완료") $rstBadge = "badge-soft badge-soft-indigo";
                        elseif ($rst === "배송준비") $rstBadge = "badge-soft badge-soft-amber";
                        elseif ($rst === "배송중") $rstBadge = "badge-soft badge-soft-cyan";
                        elseif ($rst === "배송완료") $rstBadge = "badge-soft badge-soft-emerald";
                        elseif ($rst === "주문취소") $rstBadge = "badge-soft badge-soft-rose";
                    ?>
                        <tr>
                            <td class="font-monospace fw-bold text-dark"><?php echo htmlspecialchars($ro['order_id']); ?></td>
                            <td class="fw-medium text-dark"><?php echo htmlspecialchars($ro['customer_name']); ?></td>
                            <td class="text-end tabular-nums fw-bold text-danger">₩<?php echo number_format($ro['total_price']); ?></td>
                            <td class="text-center">
                                <span class="<?php echo $rstBadge; ?>"><?php echo htmlspecialchars($rst); ?></span>
                            </td>
                            <td class="text-center text-muted small tabular-nums"><?php echo htmlspecialchars($ro['order_date']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- 2단: 카탈로그 분포 분석 & 빠른 운영 워크플로우 (8 : 4) -->
<div class="row g-3 mb-4">
    <!-- 카테고리별 도서 비중 및 차트 -->
    <div class="col-lg-8">
        <div class="adm-card h-100">
            <div class="adm-card-header">
                <h2 class="adm-card-title">
                    <i class="bi bi-bar-chart-line text-secondary"></i>
                    <span>카테고리별 도서 카탈로그 및 재고 비중</span>
                </h2>
                <span class="text-muted" style="font-size: 0.78rem;">재고 자산 총액: <strong class="text-dark tabular-nums">₩<?php echo number_format($totalAssetValue); ?></strong></span>
            </div>
            <div class="p-3 p-md-4">
                <div class="row align-items-center g-4">
                    <div class="col-md-5">
                        <div style="position: relative; height: 210px;">
                            <canvas id="categoryChart"></canvas>
                        </div>
                    </div>
                    <div class="col-md-7">
                        <?php if (empty($categoryStats)): ?>
                            <div class="text-muted small py-4 text-center">등록된 도서 데이터가 없습니다.</div>
                        <?php else: ?>
                            <div class="d-flex flex-column gap-3">
                                <?php
                                $palette = ['#4f46e5', '#0ea5e9', '#10b981', '#f59e0b', '#8b5cf6', '#64748b'];
                                foreach ($categoryStats as $idx => $cat):
                                    $pct = $bookCount > 0 ? round(($cat['cnt'] / $bookCount) * 100, 1) : 0;
                                    $color = $palette[$idx % count($palette)];
                                ?>
                                <div>
                                    <div class="d-flex justify-content-between align-items-center mb-1" style="font-size: 0.82rem;">
                                        <div class="d-flex align-items-center gap-2">
                                            <span style="width: 8px; height: 8px; border-radius: 2px; background-color: <?php echo $color; ?>; display: inline-block;"></span>
                                            <span class="fw-semibold text-dark"><?php echo htmlspecialchars($cat['cat_name']); ?></span>
                                        </div>
                                        <div class="text-muted tabular-nums">
                                            <strong class="text-dark"><?php echo number_format($cat['cnt']); ?>종</strong>
                                            <span class="ms-1">(<?php echo $pct; ?>% &middot; 재고 <?php echo number_format($cat['stock']); ?>권)</span>
                                        </div>
                                    </div>
                                    <div class="progress" style="height: 6px; background-color: #f1f5f9;">
                                        <div class="progress-bar" role="progressbar" style="width: <?php echo $pct; ?>%; background-color: <?php echo $color; ?>;" aria-valuenow="<?php echo $pct; ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 우측: 빠른 작업 & 재고 상태 점검 -->
    <div class="col-lg-4">
        <div class="adm-card h-100 d-flex flex-column">
            <div class="adm-card-header">
                <h2 class="adm-card-title">
                    <i class="bi bi-sliders text-secondary"></i>
                    <span>빠른 제어 및 재고 점검</span>
                </h2>
            </div>
            <div class="p-3 d-flex flex-column gap-2 flex-grow-1">
                <a href="adminBooksSync.php" class="p-3 rounded-2 text-decoration-none d-flex align-items-center justify-content-between" style="background-color: #f8fafc; border: 1px solid var(--adm-border);">
                    <div class="d-flex align-items-center gap-3">
                        <span class="kpi-icon" style="background-color: #eef2ff; border-color: #e0e7ff; color: #4f46e5;">
                            <i class="bi bi-cloud-arrow-down"></i>
                        </span>
                        <div>
                            <div class="fw-semibold text-dark" style="font-size: 0.88rem;">YES24 베스트셀러 동기화</div>
                            <div class="text-muted" style="font-size: 0.76rem;">실제 출판 도서 메타데이터 일괄 수집</div>
                        </div>
                    </div>
                    <i class="bi bi-chevron-right text-muted"></i>
                </a>

                <a href="adminQna.php" class="p-3 rounded-2 text-decoration-none d-flex align-items-center justify-content-between" style="background-color: #f8fafc; border: 1px solid var(--adm-border);">
                    <div class="d-flex align-items-center gap-3">
                        <span class="kpi-icon" style="<?php echo $qnaWaitingCount > 0 ? 'background-color: #fffbeb; border-color: #fef3c7; color: #b45309;' : 'background-color: #ecfdf5; border-color: #d1fae5; color: #047857;'; ?>">
                            <i class="bi bi-question-square"></i>
                        </span>
                        <div>
                            <div class="fw-semibold text-dark d-flex align-items-center gap-2" style="font-size: 0.88rem;">
                                <span>Q&amp;A 고객 문의 관리</span>
                                <?php if ($qnaWaitingCount > 0): ?>
                                    <span class="badge-soft badge-soft-amber">대기 <?php echo $qnaWaitingCount; ?>건</span>
                                <?php endif; ?>
                            </div>
                            <div class="text-muted" style="font-size: 0.76rem;">도서 및 쇼핑몰 질문 모니터링 &middot; 관리자 답변 등록</div>
                        </div>
                    </div>
                    <i class="bi bi-chevron-right text-muted"></i>
                </a>

                <a href="editBook.php?edit=update" class="p-3 rounded-2 text-decoration-none d-flex align-items-center justify-content-between" style="background-color: #f8fafc; border: 1px solid var(--adm-border);">
                    <div class="d-flex align-items-center gap-3">
                        <span class="kpi-icon">
                            <i class="bi bi-pencil-square"></i>
                        </span>
                        <div>
                            <div class="fw-semibold text-dark" style="font-size: 0.88rem;">도서 정보 수정 및 삭제</div>
                            <div class="text-muted" style="font-size: 0.76rem;">가격, 재고 수량, 표지 이미지 관리</div>
                        </div>
                    </div>
                    <i class="bi bi-chevron-right text-muted"></i>
                </a>

                <div class="mt-2 pt-2 border-top">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-semibold text-secondary" style="font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.04em;">재고 50권 이하 도서</span>
                        <span class="badge-soft badge-soft-amber"><?php echo count($lowStockBooks); ?>건</span>
                    </div>
                    <?php if (empty($lowStockBooks)): ?>
                        <div class="text-muted small py-2">모든 도서의 재고가 충분합니다 (50권 초과).</div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($lowStockBooks as $lb): ?>
                                <div class="d-flex justify-content-between align-items-center py-1" style="font-size: 0.82rem;">
                                    <a href="updateBook.php?id=<?php echo urlencode($lb['b_id']); ?>" class="text-dark text-decoration-none text-truncate" style="max-width: 210px;">
                                        <?php echo htmlspecialchars($lb['b_name']); ?>
                                    </a>
                                    <span class="badge-soft badge-soft-amber tabular-nums"><?php echo number_format($lb['b_unitsInStock']); ?>권</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 4단: 최근 주문 접수 현황 (Full Width Table) -->
<div class="adm-card mb-4">
    <div class="adm-card-header">
        <h2 class="adm-card-title">
            <i class="bi bi-bag-check text-primary"></i>
            <span>최근 주문 접수 내역 (최신 5건)</span>
        </h2>
        <a href="adminOrders.php" class="btn-adm-outline py-1 px-2" style="font-size: 0.78rem;">
            <span>전체 주문 관리</span>
            <i class="bi bi-arrow-right"></i>
        </a>
    </div>
    <div tabindex="0" role="region" aria-labelledby="recent-orders-heading" class="table-wrapper">
        <table class="adm-table w-100">
            <thead>
                <tr>
                    <th scope="col" style="width: 20%;">주문번호</th>
                    <th scope="col" style="width: 25%;">주문자</th>
                    <th scope="col" class="text-end" style="width: 20%;">결제금액</th>
                    <th scope="col" class="text-center" style="width: 15%;">배송상태</th>
                    <th scope="col" class="text-center" style="width: 20%;">주문일시</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentOrders)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">접수된 주문 내역이 없습니다.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentOrders as $ro): 
                        $rst = $ro["status"];
                        $rstBadge = "badge-soft badge-soft-slate";
                        if ($rst === "주문완료") $rstBadge = "badge-soft badge-soft-indigo";
                        elseif ($rst === "배송준비") $rstBadge = "badge-soft badge-soft-amber";
                        elseif ($rst === "배송중") $rstBadge = "badge-soft badge-soft-cyan";
                        elseif ($rst === "배송완료") $rstBadge = "badge-soft badge-soft-emerald";
                        elseif ($rst === "주문취소") $rstBadge = "badge-soft badge-soft-rose";
                    ?>
                        <tr>
                            <td class="font-monospace fw-bold text-dark"><?php echo htmlspecialchars($ro['order_id']); ?></td>
                            <td class="fw-medium text-dark"><?php echo htmlspecialchars($ro['customer_name']); ?></td>
                            <td class="text-end tabular-nums fw-bold text-danger">₩<?php echo number_format($ro['total_price']); ?></td>
                            <td class="text-center">
                                <span class="<?php echo $rstBadge; ?>"><?php echo htmlspecialchars($rst); ?></span>
                            </td>
                            <td class="text-center text-muted small tabular-nums"><?php echo htmlspecialchars($ro['order_date']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- 3단: 최근 등록 도서 & 최근 커뮤니티 게시글 (7 : 5) -->
<div class="row g-3">
    <!-- 최근 등록 도서 테이블 -->
    <div class="col-xl-7">
        <div class="adm-card h-100">
            <div class="adm-card-header">
                <h2 class="adm-card-title" id="recent-books-heading">
                    <i class="bi bi-book text-secondary"></i>
                    <span>최근 등록된 도서</span>
                </h2>
                <a href="editBook.php?edit=update" class="btn-adm-outline py-1 px-2" style="font-size: 0.78rem;">
                    <span>전체 카탈로그</span>
                    <i class="bi bi-arrow-right"></i>
                </a>
            </div>
            <div tabindex="0" role="region" aria-labelledby="recent-books-heading" class="table-wrapper">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th scope="col">코드</th>
                            <th scope="col">도서명 / 저자</th>
                            <th scope="col">분류</th>
                            <th scope="col" class="text-end">정가</th>
                            <th scope="col" class="text-end">재고</th>
                            <th scope="col" class="text-end">관리</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentBooks)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">등록된 도서가 없습니다.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentBooks as $bk): ?>
                                <tr>
                                    <th scope="row" class="tabular-nums text-secondary" style="font-size: 0.8rem;">
                                        <?php echo htmlspecialchars($bk['b_id']); ?>
                                    </th>
                                    <td>
                                        <div class="fw-semibold text-dark text-truncate" style="max-width: 240px;">
                                            <a href="book.php?id=<?php echo urlencode($bk['b_id']); ?>" class="text-dark text-decoration-none">
                                                <?php echo htmlspecialchars($bk['b_name']); ?>
                                            </a>
                                        </div>
                                        <div class="text-muted" style="font-size: 0.76rem;"><?php echo htmlspecialchars($bk['b_author']); ?></div>
                                    </td>
                                    <td>
                                        <span class="badge-soft badge-soft-slate"><?php echo htmlspecialchars($bk['b_category'] ?: '일반'); ?></span>
                                    </td>
                                    <td class="text-end tabular-nums fw-medium">₩<?php echo number_format($bk['b_unitPrice']); ?></td>
                                    <td class="text-end tabular-nums">
                                        <?php if ((int)$bk['b_unitsInStock'] <= 30): ?>
                                            <span class="badge-soft badge-soft-amber"><?php echo number_format($bk['b_unitsInStock']); ?></span>
                                        <?php else: ?>
                                            <span class="text-secondary"><?php echo number_format($bk['b_unitsInStock']); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="updateBook.php?id=<?php echo urlencode($bk['b_id']); ?>" class="btn-adm-outline py-1 px-2" style="font-size: 0.76rem;">
                                            <i class="bi bi-pencil"></i> 수정
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 최근 커뮤니티 게시글 테이블 -->
    <div class="col-xl-5">
        <div class="adm-card h-100">
            <div class="adm-card-header">
                <h2 class="adm-card-title" id="recent-posts-heading">
                    <i class="bi bi-chat-square-dots text-secondary"></i>
                    <span>최근 게시글 활동</span>
                </h2>
                <a href="adminBoard.php" class="btn-adm-outline py-1 px-2" style="font-size: 0.78rem;">
                    <span>게시판 관리</span>
                    <i class="bi bi-arrow-right"></i>
                </a>
            </div>
            <div tabindex="0" role="region" aria-labelledby="recent-posts-heading" class="table-wrapper">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th scope="col">번호</th>
                            <th scope="col">제목</th>
                            <th scope="col">작성자</th>
                            <th scope="col" class="text-end">조회</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentPosts)): ?>
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">최근 등록된 게시글이 없습니다.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentPosts as $post): ?>
                                <tr>
                                    <th scope="row" class="tabular-nums text-muted" style="font-size: 0.8rem;">#<?php echo (int)$post['num']; ?></th>
                                    <td>
                                        <a href="boardView.php?num=<?php echo urlencode($post['num']); ?>" class="text-dark fw-medium text-decoration-none d-inline-block text-truncate" style="max-width: 190px;">
                                            <?php echo htmlspecialchars($post['subject']); ?>
                                        </a>
                                        <div class="text-muted tabular-nums" style="font-size: 0.73rem;"><?php echo htmlspecialchars(substr($post['regist_day'], 0, 10)); ?></div>
                                    </td>
                                    <td>
                                        <span class="badge-soft badge-soft-slate"><?php echo htmlspecialchars($post['id']); ?></span>
                                    </td>
                                    <td class="text-end tabular-nums text-secondary"><?php echo number_format($post['hit']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- 4단: 최근 주문 접수 현황 (Full Width Table) -->
<div class="adm-card mb-4">
    <div class="adm-card-header">
        <h2 class="adm-card-title">
            <i class="bi bi-bag-check text-primary"></i>
            <span>최근 주문 접수 내역 (최신 5건)</span>
        </h2>
        <a href="adminOrders.php" class="btn-adm-outline py-1 px-2" style="font-size: 0.78rem;">
            <span>전체 주문 관리</span>
            <i class="bi bi-arrow-right"></i>
        </a>
    </div>
    <div tabindex="0" role="region" aria-labelledby="recent-orders-heading" class="table-wrapper">
        <table class="adm-table w-100">
            <thead>
                <tr>
                    <th scope="col" style="width: 20%;">주문번호</th>
                    <th scope="col" style="width: 25%;">주문자</th>
                    <th scope="col" class="text-end" style="width: 20%;">결제금액</th>
                    <th scope="col" class="text-center" style="width: 15%;">배송상태</th>
                    <th scope="col" class="text-center" style="width: 20%;">주문일시</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentOrders)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">접수된 주문 내역이 없습니다.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentOrders as $ro): 
                        $rst = $ro["status"];
                        $rstBadge = "badge-soft badge-soft-slate";
                        if ($rst === "주문완료") $rstBadge = "badge-soft badge-soft-indigo";
                        elseif ($rst === "배송준비") $rstBadge = "badge-soft badge-soft-amber";
                        elseif ($rst === "배송중") $rstBadge = "badge-soft badge-soft-cyan";
                        elseif ($rst === "배송완료") $rstBadge = "badge-soft badge-soft-emerald";
                        elseif ($rst === "주문취소") $rstBadge = "badge-soft badge-soft-rose";
                    ?>
                        <tr>
                            <td class="font-monospace fw-bold text-dark"><?php echo htmlspecialchars($ro['order_id']); ?></td>
                            <td class="fw-medium text-dark"><?php echo htmlspecialchars($ro['customer_name']); ?></td>
                            <td class="text-end tabular-nums fw-bold text-danger">₩<?php echo number_format($ro['total_price']); ?></td>
                            <td class="text-center">
                                <span class="<?php echo $rstBadge; ?>"><?php echo htmlspecialchars($rst); ?></span>
                            </td>
                            <td class="text-center text-muted small tabular-nums"><?php echo htmlspecialchars($ro['order_date']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const ctx = document.getElementById('categoryChart');
    if (!ctx) return;

    const labels = <?php echo json_encode(array_column($categoryStats, 'cat_name'), JSON_UNESCAPED_UNICODE); ?>;
    const counts = <?php echo json_encode(array_map('intval', array_column($categoryStats, 'cnt'))); ?>;

    if (labels.length === 0) return;

    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: labels,
            datasets: [{
                data: counts,
                backgroundColor: ['#4f46e5', '#0ea5e9', '#10b981', '#f59e0b', '#8b5cf6', '#64748b'],
                borderWidth: 2,
                borderColor: '#ffffff',
                hoverOffset: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '68%',
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    backgroundColor: '#0f172a',
                    padding: 10,
                    titleFont: { family: 'Pretendard', size: 12 },
                    bodyFont: { family: 'Pretendard', size: 12 }
                }
            }
        }
    });
});
</script>

<?php renderAdminFooter(); ?>
