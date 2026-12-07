<?php
/**
 * ============================================================================
 * [파일 개요] adminQna.php - 관리자 콘솔 Q&A 고객 문의 관리 페이지
 * ============================================================================
 * 1. 역할:
 *    - 전체 도서 상품 및 쇼핑몰 이용 Q&A 문의 내역을 모니터링하고, 미답변 질문을
 *      선별하여 즉시 답변을 작성하거나 부적절한 문의를 삭제할 수 있는 관리자 페이지입니다.
 *
 * 2. 연동 파일:
 *    - adminSidebar.php   : 공통 관리자 사이드바 및 헤더 레이아웃
 *    - qnaView.php        : 특정 문의 상세 열람 및 답변 등록 폼 이동
 *    - qnaDelete.php      : 문의 삭제 처리
 *
 * 3. 주요 관리 기능:
 *    - 상태별(전체 / 답변 대기중 / 답변 완료) 탭 필터링
 *    - 제목, 작성자, 도서명 실시간 클라이언트 검색
 *    - 미답변 건수 실시간 경고 뱃지 표시
 * ============================================================================
 */

require_once "./dbconn.php";
require_once "./adminSidebar.php";
requireAdminAuth();

$csrfToken = getCsrfToken();

// 전체 통계
$totalCount = 0;
$waitingCount = 0;
$answeredCount = 0;

$resTotal = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM qna");
if ($resTotal) {
    $totalCount = (int)mysqli_fetch_assoc($resTotal)['cnt'];
}

$resWait = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM qna WHERE status = '대기중'");
if ($resWait) {
    $waitingCount = (int)mysqli_fetch_assoc($resWait)['cnt'];
}
$answeredCount = $totalCount - $waitingCount;

// 탭 필터 ('all', 'waiting', 'answered')
$filter = isset($_GET['filter']) ? trim($_GET['filter']) : 'all';
$whereSql = "";
if ($filter === 'waiting') {
    $whereSql = "WHERE status = '대기중'";
} elseif ($filter === 'answered') {
    $whereSql = "WHERE status = '답변완료'";
}

$result = mysqli_query($conn, "SELECT * FROM qna {$whereSql} ORDER BY (status = '대기중') DESC, q_id DESC");
$qnaList = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $qnaList[] = $row;
    }
}

$rightActions = '
    <a href="qnaList.php" class="btn-adm-outline" target="_blank">
        <i class="bi bi-box-arrow-up-right"></i>
        <span>고객 Q&amp;A 화면 열기</span>
    </a>
';

renderAdminHeader(
    'qna',
    'Q&A 고객 문의 관리',
    '도서 상품 및 쇼핑몰 이용에 대한 고객 문의를 모니터링하고 신속하게 관리자 답변을 작성합니다.',
    $rightActions
);
?>

<!-- 1단: 통계 요약 카드 (3열) -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <span class="kpi-label">전체 등록 문의</span>
                <span class="kpi-icon"><i class="bi bi-chat-left-text"></i></span>
            </div>
            <div class="kpi-value"><?php echo number_format($totalCount); ?><span class="fs-6 fw-normal text-muted ms-1">건</span></div>
            <div class="kpi-meta">
                <span class="badge-soft badge-soft-slate">누적 접수 건수</span>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="kpi-card <?php echo $waitingCount > 0 ? 'border-warning' : ''; ?>">
            <div class="d-flex justify-content-between align-items-start">
                <span class="kpi-label">답변 대기 중</span>
                <span class="kpi-icon" style="<?php echo $waitingCount > 0 ? 'background:#fffbeb; color:#b45309; border-color:#fef3c7;' : ''; ?>">
                    <i class="bi bi-hourglass-split"></i>
                </span>
            </div>
            <div class="kpi-value text-<?php echo $waitingCount > 0 ? 'warning' : 'dark'; ?>">
                <?php echo number_format($waitingCount); ?><span class="fs-6 fw-normal text-muted ms-1">건</span>
            </div>
            <div class="kpi-meta">
                <?php if ($waitingCount > 0): ?>
                    <span class="badge-soft badge-soft-amber"><i class="bi bi-exclamation-circle"></i> 답변 작성 필요</span>
                <?php else: ?>
                    <span class="badge-soft badge-soft-emerald"><i class="bi bi-check-all"></i> 모든 문의 처리 완료</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <span class="kpi-label">답변 완료</span>
                <span class="kpi-icon"><i class="bi bi-check2-circle"></i></span>
            </div>
            <div class="kpi-value text-success"><?php echo number_format($answeredCount); ?><span class="fs-6 fw-normal text-muted ms-1">건</span></div>
            <div class="kpi-meta">
                <span class="badge-soft badge-soft-emerald">답변율 <?php echo $totalCount > 0 ? round(($answeredCount / $totalCount) * 100, 1) : 100; ?>%</span>
            </div>
        </div>
    </div>
</div>

<!-- 2단: 문의 목록 카드 -->
<div class="adm-card">
    <div class="adm-card-header flex-wrap">
        <div class="d-flex align-items-center gap-2">
            <h2 class="adm-card-title" id="qna-table-heading">
                <i class="bi bi-question-circle text-secondary"></i>
                <span>Q&amp;A 접수 목록</span>
            </h2>
            <div class="btn-group btn-group-sm ms-2" role="group">
                <a href="./adminQna.php?filter=all" class="btn <?php echo $filter === 'all' ? 'btn-primary' : 'btn-outline-secondary'; ?>">
                    전체 (<?php echo $totalCount; ?>)
                </a>
                <a href="./adminQna.php?filter=waiting" class="btn <?php echo $filter === 'waiting' ? 'btn-warning' : 'btn-outline-secondary'; ?>">
                    대기중 (<?php echo $waitingCount; ?>)
                </a>
                <a href="./adminQna.php?filter=answered" class="btn <?php echo $filter === 'answered' ? 'btn-success' : 'btn-outline-secondary'; ?>">
                    답변완료 (<?php echo $answeredCount; ?>)
                </a>
            </div>
        </div>

        <div class="input-group input-group-sm" style="width: 260px;">
            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
            <input type="search" id="qnaSearchInput" class="form-control border-start-0 ps-0" placeholder="제목, 작성자, 도서명 검색..." oninput="filterQnaTable()">
        </div>
    </div>

    <div tabindex="0" role="region" aria-labelledby="qna-table-heading" class="table-wrapper">
        <table class="adm-table" id="qnaTable">
            <thead>
                <tr>
                    <th scope="col" style="width: 70px;">번호</th>
                    <th scope="col" style="width: 140px;">분류 / 관련도서</th>
                    <th scope="col">문의 제목</th>
                    <th scope="col" style="width: 130px;">작성자</th>
                    <th scope="col" class="text-center" style="width: 100px;">상태</th>
                    <th scope="col" style="width: 130px;">등록 일시</th>
                    <th scope="col" class="text-end" style="width: 130px;">관리</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($qnaList)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-5">조건에 일치하는 Q&amp;A 문의 내역이 없습니다.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($qnaList as $q): ?>
                        <tr class="<?php echo $q['status'] === '대기중' ? 'table-warning bg-opacity-25' : ''; ?>">
                            <th scope="row" class="tabular-nums text-muted small">#<?php echo (int)$q['q_id']; ?></th>
                            <td>
                                <?php if (!empty($q['b_id'])): ?>
                                    <span class="badge-soft badge-soft-indigo text-truncate d-inline-block" style="max-width: 130px;" title="<?php echo htmlspecialchars($q['b_name'] ?? $q['b_id']); ?>">
                                        <?php echo htmlspecialchars($q['b_name'] ?? $q['b_id']); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge-soft badge-soft-slate">일반문의</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="qnaView.php?q_id=<?php echo (int)$q['q_id']; ?>" class="text-dark fw-medium text-decoration-none">
                                    <?php if ($q['is_secret'] === 'Y'): ?>
                                        <i class="bi bi-lock-fill text-warning me-1" title="비밀글"></i>
                                    <?php endif; ?>
                                    <?php echo htmlspecialchars($q['title']); ?>
                                </a>
                                <?php if (!empty($q['answer'])): ?>
                                    <span class="badge-soft badge-soft-emerald ms-1" style="font-size: 0.7rem;">답변완료</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="fw-medium text-dark"><?php echo htmlspecialchars($q['name']); ?></span>
                                <span class="text-muted ms-1 small">(<?php echo htmlspecialchars($q['id']); ?>)</span>
                            </td>
                            <td class="text-center">
                                <?php if ($q['status'] === '답변완료'): ?>
                                    <span class="badge-soft badge-soft-emerald">답변완료</span>
                                <?php else: ?>
                                    <span class="badge-soft badge-soft-amber fw-bold">대기중</span>
                                <?php endif; ?>
                            </td>
                            <td class="tabular-nums text-muted small">
                                <?php echo htmlspecialchars(substr($q['regist_day'], 0, 10)); ?>
                            </td>
                            <td class="text-end">
                                <a href="qnaView.php?q_id=<?php echo (int)$q['q_id']; ?>" class="btn-adm-outline py-1 px-2" style="font-size: 0.78rem;">
                                    <?php echo $q['status'] === '대기중' ? '<i class="bi bi-pencil-fill text-warning"></i> 답변작성' : '<i class="bi bi-eye"></i> 열람/수정'; ?>
                                </a>
                                <form action="qnaDelete.php" method="post" class="d-inline m-0"
                                      onsubmit="return confirm('이 Q&A 문의를 삭제하시겠습니까?');">
                                    <input type="hidden" name="q_id" value="<?php echo (int)$q['q_id']; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES); ?>">
                                    <button type="submit" class="btn-adm-danger-ghost ms-1">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="px-4 py-3 border-top bg-light bg-opacity-50 d-flex justify-content-between align-items-center text-muted" style="font-size: 0.8rem;">
        <div>미답변 문의의 [답변작성] 버튼을 누르면 상세 본문 열람 및 즉시 답변 작성이 가능합니다.</div>
        <div class="tabular-nums">총 <strong><?php echo number_format(count($qnaList)); ?></strong>건 표시 중</div>
    </div>
</div>

<script>
function filterQnaTable() {
    const q = document.getElementById('qnaSearchInput').value.toLowerCase();
    const rows = document.querySelectorAll('#qnaTable tbody tr');
    rows.forEach(row => {
        if (row.cells.length < 2) return;
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(q) ? '' : 'none';
    });
}
</script>

<?php renderAdminFooter(); ?>
