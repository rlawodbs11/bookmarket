<?php
/**
 * ============================================================================
 * [파일명] adminVisitors.php
 * [역  할] 쇼핑몰 방문자 접속 로그(`visitor_log` 테이블)를 기반으로
 *          누적 페이지뷰(PV), 순방문자(UV), 브라우저 및 운영체제(OS) 점유율을
 *          분석하여 시각화하는 트래픽 분석 페이지
 * [연동파일]
 *   - visitorLog.php : 고객이 쇼핑몰에 접속할 때마다 IP, 브라우저, OS를 기록하는 로거
 *
 * [교수님 질문 대비 핵심 포인트]
 * 1. PV(Page View)와 UV(Unique Visitor)의 차이:
 *    - `COUNT(*)`: 전체 페이지 열람 횟수(누적 페이지뷰, PV)
 *    - `COUNT(DISTINCT ip)`: 중복 IP를 제거한 실제 순방문자 수(UV)
 * 2. `GROUP BY browser` / `GROUP BY os`:
 *    SQL의 집계 함수와 GROUP BY 절을 사용하여 어떤 브라우저(Chrome, Edge 등)와
 *    운영체제(Windows, Android 등)에서 가장 많이 접속했는지 백분율(%)로 계산합니다.
 * ============================================================================
 */
require_once "./dbconn.php";
require_once "./adminSidebar.php";
// [보안 검증] 관리자('admin')만 접근 가능
requireAdminAuth();

// visitor_log 테이블 존재 여부 확인
$tableCheck = mysqli_query($conn, "SHOW TABLES LIKE 'visitor_log'");
$tableExists = ($tableCheck && mysqli_num_rows($tableCheck) > 0);

$totalVisits   = 0;
$todayVisitors = 0;
$uniqueIps     = 0;
$browserStats  = [];
$osStats       = [];
$recentLogs    = [];

if ($tableExists) {
    $res = mysqli_query($conn, "SELECT COUNT(*) AS cnt, COUNT(DISTINCT ip) AS uniq_ip FROM visitor_log");
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        $totalVisits = (int)$row['cnt'];
        $uniqueIps = (int)$row['uniq_ip'];
    }

    $today = date('Y/m/d');
    $res = mysqli_query($conn, "SELECT COUNT(DISTINCT ip) AS cnt FROM visitor_log WHERE visit_time LIKE '" . $today . "%'");
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        $todayVisitors = (int)$row['cnt'];
    }

    $res = mysqli_query($conn, "SELECT browser, COUNT(*) AS cnt FROM visitor_log GROUP BY browser ORDER BY cnt DESC");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $browserStats[] = $row;
        }
    }

    $res = mysqli_query($conn, "SELECT os, COUNT(*) AS cnt FROM visitor_log GROUP BY os ORDER BY cnt DESC");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $osStats[] = $row;
        }
    }

    $resLogs = mysqli_query($conn, "SELECT * FROM visitor_log ORDER BY num DESC LIMIT 60");
    if ($resLogs) {
        while ($row = mysqli_fetch_assoc($resLogs)) {
            $recentLogs[] = $row;
        }
    }
}

renderAdminHeader(
    'visitors',
    '트래픽 & 방문자 분석',
    '실시간 방문자 세션, 클라이언트 브라우저 및 운영체제 점유율, 페이지 접근 로그를 분석합니다.'
);
?>

<?php if (!$tableExists): ?>
    <div class="adm-card p-4 border-warning">
        <div class="d-flex align-items-start gap-3">
            <span class="kpi-icon text-warning"><i class="bi bi-exclamation-triangle"></i></span>
            <div>
                <h2 class="fs-6 fw-bold mb-1">방문자 로그 테이블이 활성화되지 않았습니다</h2>
                <p class="text-muted small mb-0">
                    <code>visitor_log</code> 테이블이 존재하지 않습니다. 방문자 로깅이 실행되면 자동으로 데이터가 수집됩니다.
                </p>
            </div>
        </div>
    </div>
<?php else: ?>

    <!-- 상단 KPI 요약 -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="kpi-label">누적 페이지뷰 (PV)</span>
                    <span class="kpi-icon"><i class="bi bi-eye"></i></span>
                </div>
                <div class="kpi-value"><?php echo number_format($totalVisits); ?><span class="fs-6 fw-normal text-muted ms-1">회</span></div>
                <div class="kpi-meta">
                    <span class="badge-soft badge-soft-indigo">고유 IP <?php echo number_format($uniqueIps); ?>개</span>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="kpi-label">금일 순방문자 (UV)</span>
                    <span class="kpi-icon"><i class="bi bi-person-Vcard"></i></span>
                </div>
                <div class="kpi-value"><?php echo number_format($todayVisitors); ?><span class="fs-6 fw-normal text-muted ms-1">명</span></div>
                <div class="kpi-meta">
                    <span class="badge-soft badge-soft-emerald"><i class="bi bi-calendar-check"></i> <?php echo date('Y-m-d'); ?> 기준</span>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="kpi-label">감지된 클라이언트 환경</span>
                    <span class="kpi-icon"><i class="bi bi-laptop"></i></span>
                </div>
                <div class="kpi-value"><?php echo number_format(count($browserStats)); ?><span class="fs-6 fw-normal text-muted ms-1">종 브라우저</span></div>
                <div class="kpi-meta">
                    <span class="badge-soft badge-soft-slate">운영체제 <?php echo number_format(count($osStats)); ?>종</span>
                </div>
            </div>
        </div>
    </div>

    <!-- 브라우저 & OS 분포 (6 : 6) -->
    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <div class="adm-card h-100">
                <div class="adm-card-header">
                    <h2 class="adm-card-title">
                        <i class="bi bi-globe2 text-secondary"></i>
                        <span>브라우저별 점유율</span>
                    </h2>
                </div>
                <div class="p-3 p-md-4">
                    <?php if (empty($browserStats)): ?>
                        <div class="text-muted small text-center py-3">수집된 브라우저 데이터가 없습니다.</div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($browserStats as $b):
                                $pct = $totalVisits > 0 ? round(($b['cnt'] / $totalVisits) * 100, 1) : 0;
                            ?>
                            <div>
                                <div class="d-flex justify-content-between mb-1" style="font-size: 0.82rem;">
                                    <span class="fw-semibold text-dark"><?php echo htmlspecialchars($b['browser'] ?: 'Unknown'); ?></span>
                                    <span class="text-muted tabular-nums">
                                        <strong class="text-dark"><?php echo number_format($b['cnt']); ?>회</strong> (<?php echo $pct; ?>%)
                                    </span>
                                </div>
                                <div class="progress" style="height: 6px; background-color: #f1f5f9;">
                                    <div class="progress-bar" style="width: <?php echo $pct; ?>%; background-color: #4f46e5;"></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="adm-card h-100">
                <div class="adm-card-header">
                    <h2 class="adm-card-title">
                        <i class="bi bi-cpu text-secondary"></i>
                        <span>운영체제(OS)별 점유율</span>
                    </h2>
                </div>
                <div class="p-3 p-md-4">
                    <?php if (empty($osStats)): ?>
                        <div class="text-muted small text-center py-3">수집된 OS 데이터가 없습니다.</div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($osStats as $o):
                                $pct = $totalVisits > 0 ? round(($o['cnt'] / $totalVisits) * 100, 1) : 0;
                            ?>
                            <div>
                                <div class="d-flex justify-content-between mb-1" style="font-size: 0.82rem;">
                                    <span class="fw-semibold text-dark"><?php echo htmlspecialchars($o['os'] ?: 'Unknown'); ?></span>
                                    <span class="text-muted tabular-nums">
                                        <strong class="text-dark"><?php echo number_format($o['cnt']); ?>회</strong> (<?php echo $pct; ?>%)
                                    </span>
                                </div>
                                <div class="progress" style="height: 6px; background-color: #f1f5f9;">
                                    <div class="progress-bar" style="width: <?php echo $pct; ?>%; background-color: #0ea5e9;"></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- 최근 접속 로그 테이블 -->
    <div class="adm-card">
        <div class="adm-card-header">
            <h2 class="adm-card-title" id="visitor-logs-heading">
                <i class="bi bi-terminal text-secondary"></i>
                <span>최근 원시 접속 로그 (최대 60건)</span>
            </h2>
            <span class="text-muted" style="font-size: 0.78rem;">실시간 역순 정렬</span>
        </div>

        <div tabindex="0" role="region" aria-labelledby="visitor-logs-heading" class="table-wrapper">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th scope="col">클라이언트 IP</th>
                        <th scope="col">브라우저</th>
                        <th scope="col">OS</th>
                        <th scope="col">요청 경로 (URI)</th>
                        <th scope="col">회원 계정</th>
                        <th scope="col" class="text-end">접속 시각</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentLogs)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-5">기록된 접속 로그가 없습니다.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentLogs as $log):
                            $memberId = $log['member_id'] ?? ($log['id'] ?? '');
                            $pageUri  = $log['page'] ?? ($log['visit_page'] ?? '/');
                        ?>
                        <tr>
                            <th scope="row" class="tabular-nums" style="font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 0.8rem;">
                                <?php echo htmlspecialchars($log['ip'] ?? '-'); ?>
                            </th>
                            <td><span class="badge-soft badge-soft-slate"><?php echo htmlspecialchars($log['browser'] ?? '-'); ?></span></td>
                            <td><span class="badge-soft badge-soft-slate"><?php echo htmlspecialchars($log['os'] ?? '-'); ?></span></td>
                            <td class="text-secondary text-truncate" style="max-width: 280px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 0.8rem;">
                                <?php echo htmlspecialchars($pageUri); ?>
                            </td>
                            <td>
                                <?php if (!empty($memberId)): ?>
                                    <span class="badge-soft badge-soft-indigo"><?php echo htmlspecialchars($memberId); ?></span>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size: 0.78rem;">Guest</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end tabular-nums text-muted" style="font-size: 0.8rem;">
                                <?php echo htmlspecialchars($log['visit_time'] ?? ''); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php endif; ?>

<?php renderAdminFooter(); ?>
