<?php
/**
 * ============================================================================
 * [파일명] adminBooksSync.php
 * [역  할] 관리자가 원하는 도서 분야와 수집 권수(5권/10권)를 선택하여
 *          YES24 인기 도서 데이터를 원클릭으로 수집·적재하는 데이터 파이프라인 UI 페이지
 * [연동파일]
 *   - adminFetchBooks.php : 버튼 클릭 시 비동기 `fetch()` 요청을 받아 API 키 없이
 *                           YES24 공개 검색 결과를 파싱하여 DB에 INSERT 하는 백엔드 엔드포인트
 *
 * [교수님 질문 대비 핵심 포인트]
 * 1. 비동기 통신(AJAX / Fetch API):
 *    페이지 전체가 새로고침되면서 멈추는 현상을 방지하기 위해 `async / await`와
 *    `fetch('./adminFetchBooks.php')`를 사용하여 백그라운드에서 데이터를 적재하고
 *    완료 즉시 상단 도서 수 배지(`#book-count-badge`)를 동적으로 갱신합니다.
 * 2. 안전한 JSON 파싱(`response.text()` -> `JSON.parse()`):
 *    네트워크 지연이나 서버 경고 발생 시에도 원시 응답을 먼저 텍스트로 확인한 뒤
 *    파싱하여 명확한 상태 메시지를 관리자에게 보여줍니다.
 * ============================================================================
 */
require_once "./dbconn.php";
require_once "./adminSidebar.php";
// [보안 검증] 관리자('admin')만 접근 가능
requireAdminAuth();

$csrfToken = getCsrfToken();

// 현재 등록된 도서 수 및 최근 등록 도서 8권 조회
$resCount = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM book");
$bookCount = $resCount ? (int)mysqli_fetch_assoc($resCount)['cnt'] : 0;

$latestBooks = [];
$resLatest = mysqli_query($conn, "SELECT b_id, b_name, b_author, b_unitPrice, b_category, b_releaseDate FROM book ORDER BY b_id DESC LIMIT 8");
if ($resLatest) {
    while ($r = mysqli_fetch_assoc($resLatest)) {
        $latestBooks[] = $r;
    }
}

$rightActions = '
    <span class="badge-soft badge-soft-indigo tabular-nums py-1 px-3">
        <i class="bi bi-database"></i> 현재 카탈로그: <strong id="book-count-badge" class="ms-1">' . number_format($bookCount) . '</strong>권
    </span>
    <a href="books.php" class="btn-adm-outline">
        <i class="bi bi-book"></i>
        <span>고객 도서 목록</span>
    </a>
';

renderAdminHeader(
    'sync',
    'YES24 도서 데이터 파이프라인',
    'YES24 분야별 인기 도서 메타데이터를 조회하여 로컬 MySQL 카탈로그에 중복 없이 일괄 적재합니다.',
    $rightActions
);
?>

<div class="row g-4">
    <!-- 좌측: 파이프라인 설정 및 실행 제어 (5열) -->
    <div class="col-lg-5">
        <div class="adm-card mb-3">
            <div class="adm-card-header">
                <h2 class="adm-card-title">
                    <i class="bi bi-sliders2 text-secondary"></i>
                    <span>동기화 작업 구성</span>
                </h2>
                <span class="badge-soft badge-soft-emerald">자동 중복 필터링</span>
            </div>

            <div class="p-3 p-md-4">
                <div class="mb-3">
                    <label for="sync-category" class="form-label fw-semibold text-dark" style="font-size: 0.84rem;">대상 카테고리 선택</label>
                    <select id="sync-category" class="form-select" style="font-size: 0.9rem;">
                        <option value="IT 프로그래밍 및 컴퓨터 공학" selected>IT / 프로그래밍 &middot; 컴퓨터공학</option>
                        <option value="종합 베스트셀러">YES24 종합 베스트셀러</option>
                        <option value="소설 및 문학">소설 / 시 / 에세이</option>
                        <option value="경제 경영 및 재테크">경제 / 경영 / 재테크</option>
                        <option value="인문 철학 및 교양">인문 / 역사 / 철학</option>
                        <option value="자기계발">자기계발 / 커리어</option>
                    </select>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-semibold text-dark d-block" style="font-size: 0.84rem;">배치 적재 수량 (Batch Size)</label>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="p-2 px-3 rounded-2 border d-flex align-items-center gap-2 w-100" style="cursor: pointer; background-color: #f8fafc;">
                                <input class="form-check-input m-0" type="radio" name="syncCount" id="cnt5" value="5" checked>
                                <span style="font-size: 0.85rem; font-weight: 500;">5권 적재 <small class="text-muted">(권장)</small></span>
                            </label>
                        </div>
                        <div class="col-6">
                            <label class="p-2 px-3 rounded-2 border d-flex align-items-center gap-2 w-100" style="cursor: pointer; background-color: #f8fafc;">
                                <input class="form-check-input m-0" type="radio" name="syncCount" id="cnt10" value="10">
                                <span style="font-size: 0.85rem; font-weight: 500;">10권 적재</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="p-3 rounded-2 mb-4" style="background-color: #f8fafc; border: 1px solid var(--adm-border); font-size: 0.8rem; color: var(--adm-text-secondary);">
                    <div class="fw-semibold text-dark mb-1"><i class="bi bi-info-circle me-1"></i> 파이프라인 처리 명세</div>
                    <ul class="mb-0 ps-3">
                        <li>기존 `book` 테이블에 등록된 도서명과 대조하여 중복 도서를 제외합니다.</li>
                        <li>도서코드(`ISBNxxxx`) 자동 채번 및 YES24 검색 연동 URL을 생성합니다.</li>
                    </ul>
                </div>

                <button type="button" id="btn-sync" class="btn-adm-primary w-100 justify-content-center py-2" style="font-size: 0.92rem;" onclick="runBookSync()">
                    <span id="btn-spinner" class="spinner-border spinner-border-sm" style="display: none;" role="status"></span>
                    <i id="btn-icon" class="bi bi-cloud-arrow-down"></i>
                    <span id="btn-text">YES24 도서 데이터 동기화 실행</span>
                </button>
            </div>
        </div>

        <!-- 실행 결과 상태 패널 -->
        <div id="result-box" style="display: none;" class="adm-card p-3 p-md-4">
            <div class="d-flex align-items-start gap-3">
                <span id="result-icon-wrap" class="kpi-icon"><i id="result-icon" class="bi bi-check-lg"></i></span>
                <div class="flex-grow-1">
                    <h3 id="result-title" class="fs-6 fw-bold mb-1">동기화 완료</h3>
                    <p id="result-message" class="text-muted small mb-3"></p>
                    <div class="d-flex gap-2">
                        <a href="adminBooksSync.php" class="btn-adm-outline py-1 px-2" style="font-size: 0.78rem;">
                            <i class="bi bi-arrow-clockwise"></i> 목록 새로고침
                        </a>
                        <a href="editBook.php?edit=update" class="btn-adm-outline py-1 px-2" style="font-size: 0.78rem;">
                            <i class="bi bi-journal-bookmark"></i> 도서 관리로 이동
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 우측: 최근 적재된 도서 카탈로그 프리뷰 (7열) -->
    <div class="col-lg-7">
        <div class="adm-card h-100">
            <div class="adm-card-header">
                <h2 class="adm-card-title" id="sync-catalog-heading">
                    <i class="bi bi-table text-secondary"></i>
                    <span>최근 적재된 카탈로그 내역</span>
                </h2>
                <a href="editBook.php?edit=update" class="btn-adm-outline py-1 px-2" style="font-size: 0.78rem;">
                    <span>전체 수정/삭제</span>
                    <i class="bi bi-arrow-right"></i>
                </a>
            </div>

            <div tabindex="0" role="region" aria-labelledby="sync-catalog-heading" class="table-wrapper">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th scope="col">ISBN 코드</th>
                            <th scope="col">도서명 / 저자</th>
                            <th scope="col">분류</th>
                            <th scope="col" class="text-end">정가</th>
                            <th scope="col" class="text-end">출판일</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($latestBooks)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-5">등록된 도서가 없습니다.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($latestBooks as $bk): ?>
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
                                        <div class="text-muted" style="font-size: 0.75rem;"><?php echo htmlspecialchars($bk['b_author']); ?></div>
                                    </td>
                                    <td><span class="badge-soft badge-soft-slate"><?php echo htmlspecialchars($bk['b_category'] ?: '일반'); ?></span></td>
                                    <td class="text-end tabular-nums fw-medium">₩<?php echo number_format($bk['b_unitPrice']); ?></td>
                                    <td class="text-end tabular-nums text-muted" style="font-size: 0.8rem;"><?php echo htmlspecialchars($bk['b_releaseDate']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
const csrfToken = '<?php echo htmlspecialchars($csrfToken, ENT_QUOTES); ?>';

async function runBookSync() {
    const btn = document.getElementById('btn-sync');
    const spinner = document.getElementById('btn-spinner');
    const btnIcon = document.getElementById('btn-icon');
    const btnText = document.getElementById('btn-text');
    const resultBox = document.getElementById('result-box');
    const category = document.getElementById('sync-category').value;
    const count = document.querySelector('input[name="syncCount"]:checked').value;

    btn.disabled = true;
    spinner.style.display = 'inline-block';
    btnIcon.style.display = 'none';
    btnText.textContent = '데이터 수집 및 DB 적재 중...';
    resultBox.style.display = 'none';

    try {
        const response = await fetch('./adminFetchBooks.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                category: category,
                count: parseInt(count),
                csrf_token: csrfToken
            })
        });

        const rawText = await response.text();
        let data;
        try {
            data = JSON.parse(rawText);
        } catch (parseErr) {
            throw new Error(`서버 응답 파싱 오류 (HTTP ${response.status})`);
        }

        resultBox.style.display = 'block';
        const iconWrap = document.getElementById('result-icon-wrap');
        const icon = document.getElementById('result-icon');
        const title = document.getElementById('result-title');

        if (data.success) {
            iconWrap.style.backgroundColor = '#ecfdf5';
            iconWrap.style.borderColor = '#d1fae5';
            iconWrap.style.color = '#047857';
            icon.className = 'bi bi-check-lg';
            title.textContent = '도서 카탈로그 적재 완료';
            title.className = 'fs-6 fw-bold mb-1 text-success';
            document.getElementById('result-message').textContent = data.message;

            const badge = document.getElementById('book-count-badge');
            const current = parseInt(badge.textContent.replace(/,/g, '')) || 0;
            badge.textContent = (current + data.count).toLocaleString();
        } else {
            iconWrap.style.backgroundColor = '#fff1f2';
            iconWrap.style.borderColor = '#ffe4e6';
            iconWrap.style.color = '#be123c';
            icon.className = 'bi bi-exclamation-triangle';
            title.textContent = '동기화 실패';
            title.className = 'fs-6 fw-bold mb-1 text-danger';
            document.getElementById('result-message').textContent = data.message;
        }
    } catch (err) {
        resultBox.style.display = 'block';
        const iconWrap = document.getElementById('result-icon-wrap');
        iconWrap.style.backgroundColor = '#fff1f2';
        iconWrap.style.borderColor = '#ffe4e6';
        iconWrap.style.color = '#be123c';
        document.getElementById('result-icon').className = 'bi bi-x-octagon';
        document.getElementById('result-title').textContent = '통신 오류';
        document.getElementById('result-title').className = 'fs-6 fw-bold mb-1 text-danger';
        document.getElementById('result-message').textContent = '서버와 통신 중 문제가 발생했습니다: ' + err.message;
    } finally {
        btn.disabled = false;
        spinner.style.display = 'none';
        btnIcon.style.display = 'inline-block';
        btnText.textContent = 'YES24 도서 데이터 동기화 실행';
    }
}
</script>

<?php renderAdminFooter(); ?>
