<?php
/**
 * ============================================================================
 * [파일명] adminBoard.php
 * [역  할] 커뮤니티 게시판(board 테이블)의 전체 게시글을 모니터링하고
 *          스팸/부적절한 게시글을 즉시 삭제할 수 있는 관리자 페이지
 * [연동파일]
 *   - boardView.php   : 제목 클릭 시 해당 게시글 본문 열람
 *   - boardDelete.php : 삭제 버튼 클릭 시 CSRF 토큰 검증 후 게시글 삭제
 *
 * [교수님 질문 대비 핵심 포인트]
 * 1. XSS(크로스 사이트 스크립팅) 방어:
 *    사용자가 작성한 게시글 제목(`subject`)과 이름(`name`)을 출력할 때
 *    `htmlspecialchars()`로 감싸 악성 스크립트 실행을 원천 차단합니다.
 * 2. 실시간 검색(`filterBoardTable()`):
 *    관리자가 검색창에 키워드를 입력하면 테이블 행(`<tr>`)의 텍스트를 검사해
 *    일치하는 게시글만 즉시 화면에 남깁니다.
 * ============================================================================
 */
require_once "./dbconn.php";
require_once "./adminSidebar.php";
// [보안 검증] 관리자('admin')만 접근 가능
requireAdminAuth();

// 게시글 삭제 요청 시 사용할 CSRF 토큰 발급
$csrfToken = getCsrfToken();

// 게시글 번호(num) 역순(최신글 우선)으로 전체 게시글 조회
$result = mysqli_query($conn, "SELECT * FROM board ORDER BY num DESC");
$posts = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $posts[] = $row;
    }
}
$totalCount = count($posts);

$rightActions = '
    <a href="boardList.php" class="btn-adm-outline">
        <i class="bi bi-box-arrow-up-right"></i>
        <span>고객 게시판 열기</span>
    </a>
';

renderAdminHeader(
    'board',
    '게시글 모니터링',
    '커뮤니티 게시판에 등록된 전체 게시글을 검수하고 스팸 또는 부적절한 게시물을 삭제합니다.',
    $rightActions
);
?>

<div class="adm-card">
    <div class="adm-card-header flex-wrap">
        <div class="d-flex align-items-center gap-2">
            <h2 class="adm-card-title" id="board-table-heading">
                <i class="bi bi-chat-square-text text-secondary"></i>
                <span>전체 게시글 목록</span>
            </h2>
            <span class="badge-soft badge-soft-slate tabular-nums"><?php echo number_format($totalCount); ?>건</span>
        </div>

        <div class="input-group input-group-sm" style="width: 260px;">
            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
            <input type="search" id="boardSearchInput" class="form-control border-start-0 ps-0" placeholder="제목, 작성자 검색..." oninput="filterBoardTable()">
        </div>
    </div>

    <div tabindex="0" role="region" aria-labelledby="board-table-heading" class="table-wrapper">
        <table class="adm-table" id="boardTable">
            <thead>
                <tr>
                    <th scope="col" style="width: 80px;">번호</th>
                    <th scope="col">제목</th>
                    <th scope="col" style="width: 150px;">작성자</th>
                    <th scope="col" style="width: 160px;">작성 일시</th>
                    <th scope="col" class="text-end" style="width: 90px;">조회수</th>
                    <th scope="col" class="text-end" style="width: 110px;">관리</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($totalCount === 0): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-5">등록된 게시글이 없습니다.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($posts as $row): ?>
                        <tr>
                            <th scope="row" class="tabular-nums text-muted">#<?php echo (int)$row['num']; ?></th>
                            <td>
                                <a href="boardView.php?num=<?php echo urlencode($row['num']); ?>" class="text-dark fw-medium text-decoration-none">
                                    <?php echo htmlspecialchars($row['subject']); ?>
                                </a>
                            </td>
                            <td>
                                <span class="fw-medium text-dark"><?php echo htmlspecialchars($row['name'] ?? $row['id']); ?></span>
                                <span class="text-muted ms-1" style="font-size: 0.78rem;">(<?php echo htmlspecialchars($row['id']); ?>)</span>
                            </td>
                            <td class="tabular-nums text-muted" style="font-size: 0.82rem;"><?php echo htmlspecialchars($row['regist_day']); ?></td>
                            <td class="text-end tabular-nums">
                                <span class="badge-soft badge-soft-slate"><?php echo number_format($row['hit']); ?></span>
                            </td>
                            <td class="text-end">
                                <form action="boardDelete.php" method="post" class="d-inline m-0"
                                      onsubmit="return confirm('이 게시글을 영구 삭제하시겠습니까?')">
                                    <input type="hidden" name="num" value="<?php echo (int)$row['num']; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES); ?>">
                                    <button type="submit" class="btn-adm-danger-ghost">
                                        <i class="bi bi-trash3"></i>
                                        <span>삭제</span>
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
        <div>게시글 제목을 클릭하면 상세 본문 페이지로 이동합니다.</div>
        <div class="tabular-nums">총 <strong><?php echo number_format($totalCount); ?></strong>건</div>
    </div>
</div>

<script>
function filterBoardTable() {
    const q = document.getElementById('boardSearchInput').value.toLowerCase();
    const rows = document.querySelectorAll('#boardTable tbody tr');
    rows.forEach(row => {
        if (row.cells.length < 2) return;
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(q) ? '' : 'none';
    });
}
</script>

<?php renderAdminFooter(); ?>
