<?php
/**
 * ============================================================================
 * [파일명] adminMembers.php
 * [역  할] 전체 가입 회원 목록을 조회하고 실시간 검색 및 강제 탈퇴 처리를 수행하는 페이지
 * [연동파일]
 *   - adminSidebar.php : 공통 사이드바 및 테이블 디자인 로드
 *   - adminDeleteMember.php : '탈퇴 처리' 클릭 시 회원 삭제 처리 수행
 *
 * [교수님 질문 대비 핵심 포인트]
 * 1. CSRF 방어 토큰(`getCsrfToken()`):
 *    탈퇴 처리 링크에 `&token=...`을 함께 전달하여 관리자의 의도치 않은 요청을 차단합니다.
 * 2. 클라이언트 사이드 실시간 필터링(`filterMemberTable()`):
 *    서버에 매번 요청을 보내지 않고도 JavaScript DOM 탐색을 통해 아이디, 성명, 이메일을
 *    입력 즉시 실시간으로 필터링합니다.
 * 3. 최고 관리자 삭제 방지 UI:
 *    `id === 'admin'`인 행에는 탈퇴 버튼 대신 '시스템 보호' 배지를 출력합니다.
 * ============================================================================
 */
require_once "./dbconn.php";
require_once "./adminSidebar.php";
// [보안 검증] 관리자('admin') 세션이 아니면 접근 차단
requireAdminAuth();

// 회원 삭제 요청 시 위조 방지를 위한 CSRF 토큰 발급
$csrfToken = getCsrfToken();

// 최근 가입일(regist_day) 내림차순으로 전체 회원 목록 조회
$result = mysqli_query($conn, "SELECT * FROM member ORDER BY regist_day DESC");
$members = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $members[] = $row;
    }
}
$totalCount = count($members);

$rightActions = '
    <span class="badge-soft badge-soft-indigo tabular-nums py-1 px-3">
        <i class="bi bi-person-check"></i> 전체 회원 ' . number_format($totalCount) . '명
    </span>
';

renderAdminHeader(
    'members',
    '회원 계정 관리',
    '서점에 가입된 회원 계정 정보를 조회하고 비정상 계정을 탈퇴 처리합니다.',
    $rightActions
);
?>

<div class="adm-card">
    <div class="adm-card-header flex-wrap">
        <h2 class="adm-card-title" id="members-table-heading">
            <i class="bi bi-people text-secondary"></i>
            <span>등록 회원 디렉터리</span>
        </h2>

        <div class="d-flex align-items-center gap-2">
            <div class="input-group input-group-sm" style="width: 260px;">
                <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                <input type="search" id="memberSearchInput" class="form-control border-start-0 ps-0" placeholder="아이디, 성명, 이메일 검색..." oninput="filterMemberTable()">
            </div>
        </div>
    </div>

    <div tabindex="0" role="region" aria-labelledby="members-table-heading" class="table-wrapper">
        <table class="adm-table" id="memberTable">
            <thead>
                <tr>
                    <th scope="col">아이디</th>
                    <th scope="col">성명</th>
                    <th scope="col">권한 / 성별</th>
                    <th scope="col">이메일</th>
                    <th scope="col">연락처</th>
                    <th scope="col">가입 일시</th>
                    <th scope="col" class="text-end">계정 관리</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($totalCount === 0): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-5">등록된 회원이 없습니다.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($members as $row): ?>
                        <tr>
                            <th scope="row" class="tabular-nums">
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($row['id']); ?></span>
                            </th>
                            <td class="fw-medium"><?php echo htmlspecialchars($row['name']); ?></td>
                            <td>
                                <?php if ($row['id'] === 'admin'): ?>
                                    <span class="badge-soft badge-soft-indigo"><i class="bi bi-shield-lock"></i> 관리자</span>
                                <?php else: ?>
                                    <span class="badge-soft badge-soft-slate">일반회원</span>
                                <?php endif; ?>

                                <?php
                                $gender = trim($row['gender'] ?? '');
                                if ($gender === 'M' || $gender === '남' || $gender === '남성') {
                                    echo '<span class="badge-soft badge-soft-slate ms-1">남</span>';
                                } elseif ($gender === 'F' || $gender === '여' || $gender === '여성') {
                                    echo '<span class="badge-soft badge-soft-slate ms-1">여</span>';
                                } elseif ($gender !== '') {
                                    echo '<span class="badge-soft badge-soft-slate ms-1">' . htmlspecialchars($gender) . '</span>';
                                }
                                ?>
                            </td>
                            <td class="text-secondary"><?php echo htmlspecialchars($row['mail'] ?: '-'); ?></td>
                            <td class="tabular-nums text-secondary"><?php echo htmlspecialchars($row['phone'] ?: '-'); ?></td>
                            <td class="tabular-nums text-muted" style="font-size: 0.82rem;"><?php echo htmlspecialchars($row['regist_day']); ?></td>
                            <td class="text-end">
                                <?php if ($row['id'] !== 'admin'): ?>
                                    <form action="adminDeleteMember.php" method="post" class="d-inline m-0"
                                          onsubmit="return confirm('<?php echo htmlspecialchars($row['name'], ENT_QUOTES); ?> (<?php echo htmlspecialchars($row['id'], ENT_QUOTES); ?>) 회원을 탈퇴 처리하시겠습니까?')">
                                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($row['id'], ENT_QUOTES); ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES); ?>">
                                        <button type="submit" class="btn-adm-danger-ghost">
                                            <i class="bi bi-person-x"></i>
                                            <span>탈퇴 처리</span>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size: 0.78rem;">시스템 보호</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="px-4 py-3 border-top bg-light bg-opacity-50 d-flex justify-content-between align-items-center text-muted" style="font-size: 0.8rem;">
        <div>비밀번호는 단방향 해시(Bcrypt)로 암호화되어 관리자도 원문을 열람할 수 없습니다.</div>
        <div class="tabular-nums">총 <strong><?php echo number_format($totalCount); ?></strong>명</div>
    </div>
</div>

<script>
function filterMemberTable() {
    const q = document.getElementById('memberSearchInput').value.toLowerCase();
    const rows = document.querySelectorAll('#memberTable tbody tr');
    rows.forEach(row => {
        if (row.cells.length < 2) return;
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(q) ? '' : 'none';
    });
}
</script>

<?php renderAdminFooter(); ?>
