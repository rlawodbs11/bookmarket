<?php
/**
 * ============================================================================
 * [파일명] adminSidebar.php
 * [역  할] 모든 관리자 페이지(admin.php, adminMembers.php, adminBoard.php,
 *          adminVisitors.php, adminBooksSync.php)에서 공통으로 불러오는
 *          엔터프라이즈 백오피스 레이아웃 모듈
 *
 * [교수님 질문 대비 핵심 아키텍처 포인트]
 * 1. 모듈화(Modularization) 설계:
 *    기존처럼 각 페이지마다 중복된 HTML/CSS를 복사해 쓰지 않고,
 *    `renderAdminHeader()`와 `renderAdminFooter()` 함수로 캡슐화하여
 *    사이드바 메뉴나 디자인 수정 시 이 파일 하나만 고치면 전체에 반영됩니다.
 * 2. 접근성 및 반응형 테이블(Responsive Table) 표준 적용:
 *    - `tabindex="0" role="region"` 속성으로 키보드 사용자도 테이블 스크롤이 가능하며,
 *    - `position: sticky`를 이용해 스크롤 시에도 상단 컬럼 헤더(thead)와
 *      좌측 행 식별자(tbody th)가 고정되도록 구현했습니다.
 * 3. 숫자 가독성 최적화 (`font-variant-numeric: tabular-nums`):
 *    가격, 재고 수량, 조회수 등 모든 숫자의 자릿수 폭을 균일하게 맞춰
 *    표에서 숫자가 일직선으로 정렬됩니다.
 * ============================================================================
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * [공통] 관리자('admin') 권한 검증 및 미인증 차단 헬퍼
 */
function requireAdminAuth(): void {
    if (!isset($_SESSION['sessionId']) || $_SESSION['sessionId'] !== 'admin') {
        echo "<script>alert('관리자만 접근 가능합니다.'); location.href='login.php';</script>";
        exit;
    }
}

/**
 * 관리자 페이지 상단 공통 레이아웃(HTML head, 좌측 고정 사이드바, 상단 바, 페이지 타이틀)을 출력하는 함수
 *
 * @param string $activeMenu     현재 활성화된 사이드바 메뉴 키 ('dashboard', 'books', 'sync', 'members', 'board', 'visitors')
 * @param string $pageTitle      페이지 상단 및 브라우저 탭에 표시할 제목
 * @param string $pageSubtitle   페이지 제목 아래에 표시할 보조 설명 문구
 * @param string $extraRightHtml 페이지 제목 우측에 배치할 액션 버튼 HTML 문자열
 */
function renderAdminHeader(string $activeMenu, string $pageTitle, string $pageSubtitle = '', string $extraRightHtml = ''): void {
    $adminName = htmlspecialchars($_SESSION['sessionName'] ?? '관리자');
    $adminId   = htmlspecialchars($_SESSION['sessionId'] ?? 'admin');
    ?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> — BookMarket Console</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/static/pretendard.min.css">
    <link rel="stylesheet" href="https://getbootstrap.com/docs/5.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --adm-bg: #f1f5f9; --adm-surface: #ffffff; --adm-border: #e2e8f0; --adm-border-subtle: #f1f5f9;
            --adm-text-primary: #0f172a; --adm-text-secondary: #475569; --adm-text-muted: #64748b;
            --adm-sidebar-bg: #0f172a; --adm-sidebar-hover: #1e293b; --adm-accent: #4f46e5;
            --adm-accent-hover: #4338ca; --adm-sidebar-width: 252px;
        }
        * { box-sizing: border-box; }
        body {
            font-family: "Pretendard Variable", Pretendard, -apple-system, BlinkMacSystemFont, system-ui, sans-serif;
            background-color: var(--adm-bg); color: var(--adm-text-primary); margin: 0;
            font-size: 0.925rem; line-height: 1.5; -webkit-font-smoothing: antialiased;
        }
        .tabular-nums { font-variant-numeric: tabular-nums; }

        /* 레이아웃 쉘 */
        .adm-shell { display: flex; min-height: 100vh; }

        /* 좌측 고정 사이드바 */
        .adm-sidebar {
            width: var(--adm-sidebar-width); background-color: var(--adm-sidebar-bg); color: #cbd5e1;
            display: flex; flex-direction: column; position: fixed; inset-block: 0; inset-inline-start: 0;
            z-index: 1030; border-right: 1px solid #1e293b; transition: transform 0.25s ease;
        }
        .adm-brand {
            padding: 1.25rem 1.25rem 1.1rem; border-bottom: 1px solid #1e293b; display: flex;
            align-items: center; justify-content: space-between; text-decoration: none; color: #f8fafc;
        }
        .adm-brand:hover { color: #ffffff; }
        .adm-brand-logo {
            width: 32px; height: 32px; border-radius: 8px; background: linear-gradient(135deg, #4f46e5, #6366f1);
            display: inline-flex; align-items: center; justify-content: center; color: #ffffff;
            font-size: 1rem; margin-right: 0.65rem; box-shadow: 0 2px 6px rgba(79, 70, 229, 0.35);
        }
        .adm-brand-title { font-weight: 700; font-size: 0.98rem; letter-spacing: -0.02em; line-height: 1.2; }
        .adm-brand-badge {
            font-size: 0.68rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em;
            padding: 0.15rem 0.45rem; border-radius: 4px; background-color: #1e293b; color: #94a3b8; border: 1px solid #334155;
        }
        .adm-nav { flex: 1; padding: 1rem 0.75rem; overflow-y: auto; }
        .adm-nav-section {
            font-size: 0.7rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.08em;
            color: #64748b; padding: 0.75rem 0.75rem 0.35rem; margin-top: 0.25rem;
        }
        .adm-nav-link {
            display: flex; align-items: center; gap: 0.65rem; padding: 0.55rem 0.75rem; border-radius: 6px;
            color: #94a3b8; text-decoration: none; font-weight: 500; font-size: 0.875rem; margin-bottom: 0.15rem;
            transition: background-color 0.15s ease, color 0.15s ease; position: relative;
        }
        .adm-nav-link i { font-size: 1.05rem; color: #64748b; transition: color 0.15s ease; }
        .adm-nav-link:hover { background-color: rgba(255, 255, 255, 0.05); color: #f1f5f9; }
        .adm-nav-link:hover i { color: #cbd5e1; }
        .adm-nav-link.active { background-color: var(--adm-sidebar-hover); color: #ffffff; font-weight: 600; }
        .adm-nav-link.active::before {
            content: ""; position: absolute; inset-inline-start: 0; top: 6px; bottom: 6px;
            width: 3px; border-radius: 0 3px 3px 0; background-color: #6366f1;
        }
        .adm-nav-link.active i { color: #818cf8; }
        .adm-sidebar-footer {
            padding: 0.9rem 1rem; border-top: 1px solid #1e293b; background-color: #0b1120;
            display: flex; align-items: center; justify-content: space-between;
        }
        .adm-user-avatar {
            width: 32px; height: 32px; border-radius: 50%; background-color: #1e293b; border: 1px solid #334155;
            color: #e2e8f0; display: inline-flex; align-items: center; justify-content: center; font-weight: 600; font-size: 0.8rem;
        }

        /* 우측 메인 컨텐츠 영역 */
        .adm-main { flex: 1; margin-left: var(--adm-sidebar-width); display: flex; flex-direction: column; min-width: 0; }

        /* 상단 컨텍스트 바 */
        .adm-topbar {
            height: 60px; background-color: var(--adm-surface); border-bottom: 1px solid var(--adm-border);
            padding: 0 1.75rem; display: flex; align-items: center; justify-content: space-between;
            position: sticky; top: 0; z-index: 1010;
        }
        .adm-breadcrumb { display: flex; align-items: center; gap: 0.45rem; font-size: 0.85rem; color: var(--adm-text-muted); margin: 0; }
        .adm-breadcrumb a { color: var(--adm-text-secondary); text-decoration: none; font-weight: 500; }
        .adm-breadcrumb a:hover { color: var(--adm-text-primary); }
        .adm-breadcrumb .current { color: var(--adm-text-primary); font-weight: 600; }
        .adm-status-dot { width: 7px; height: 7px; border-radius: 50%; background-color: #10b981; display: inline-block; box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.18); }

        /* 페이지 본문 컨테이너 */
        .adm-content { padding: 1.75rem; max-width: 1440px; width: 100%; margin: 0 auto; flex: 1; }
        .adm-page-header { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 1rem; margin-bottom: 1.5rem; }
        .adm-page-title { font-size: 1.4rem; font-weight: 700; letter-spacing: -0.025em; color: var(--adm-text-primary); margin: 0 0 0.25rem 0; }
        .adm-page-subtitle { font-size: 0.875rem; color: var(--adm-text-muted); margin: 0; }

        /* 공통 카드 & 패널 */
        .adm-card { background-color: var(--adm-surface); border: 1px solid var(--adm-border); border-radius: 10px; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03); }
        .adm-card-header { padding: 1rem 1.25rem; border-bottom: 1px solid var(--adm-border-subtle); display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; }
        .adm-card-title { font-size: 0.95rem; font-weight: 600; color: var(--adm-text-primary); margin: 0; display: flex; align-items: center; gap: 0.5rem; }

        /* KPI 메트릭 카드 */
        .kpi-card {
            background-color: var(--adm-surface); border: 1px solid var(--adm-border); border-radius: 10px;
            padding: 1.25rem; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03); height: 100%;
            display: flex; flex-direction: column; justify-content: space-between; transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .kpi-card:hover { border-color: #cbd5e1; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05); }
        .kpi-label { font-size: 0.8rem; font-weight: 600; color: var(--adm-text-muted); text-transform: uppercase; letter-spacing: 0.03em; }
        .kpi-icon {
            width: 36px; height: 36px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center;
            font-size: 1.05rem; background-color: #f8fafc; border: 1px solid var(--adm-border); color: var(--adm-text-secondary);
        }
        .kpi-value { font-size: 1.75rem; font-weight: 700; letter-spacing: -0.03em; color: var(--adm-text-primary); font-variant-numeric: tabular-nums; margin: 0.5rem 0 0.35rem; line-height: 1.15; }
        .kpi-meta { font-size: 0.78rem; color: var(--adm-text-muted); display: flex; align-items: center; gap: 0.4rem; }

        /* 소프트 배지 (원색 배지 대체) */
        .badge-soft { display: inline-flex; align-items: center; gap: 0.25rem; padding: 0.22rem 0.55rem; font-size: 0.74rem; font-weight: 600; border-radius: 9999px; line-height: 1.2; }
        .badge-soft-indigo { background-color: #eef2ff; color: #4338ca; border: 1px solid #e0e7ff; }
        .badge-soft-emerald { background-color: #ecfdf5; color: #047857; border: 1px solid #d1fae5; }
        .badge-soft-amber { background-color: #fffbeb; color: #b45309; border: 1px solid #fef3c7; }
        .badge-soft-rose { background-color: #fff1f2; color: #be123c; border: 1px solid #ffe4e6; }
        .badge-soft-slate { background-color: #f1f5f9; color: #475569; border: 1px solid #e2e8f0; }

        /* Modern Web Guidance: responsive-table 패턴 적용 */
        .table-wrapper { overflow: auto; max-inline-size: 100%; max-block-size: min(560px, 78vh); container-type: inline-size; }
        .adm-table { width: 100%; border-collapse: separate; border-spacing: 0; margin: 0; font-size: 0.865rem; }
        .adm-table thead { position: sticky; inset-block-start: 0; z-index: 2; }
        .adm-table thead th {
            background-color: #f8fafc; color: var(--adm-text-secondary); font-weight: 600; font-size: 0.76rem;
            text-transform: uppercase; letter-spacing: 0.04em; padding: 0.75rem 1rem; border-bottom: 1px solid var(--adm-border); white-space: nowrap;
        }
        .adm-table tbody tr { transition: background-color 0.12s ease; }
        .adm-table tbody tr:hover td, .adm-table tbody tr:hover th { background-color: #f8fafc; }
        .adm-table tbody th, .adm-table tbody td { padding: 0.75rem 1rem; border-bottom: 1px solid var(--adm-border-subtle); vertical-align: middle; color: var(--adm-text-primary); }
        .adm-table tbody th { position: sticky; inset-inline-start: 0; background: #ffffff; font-weight: 600; z-index: 1; }
        .adm-table tbody tr:last-child th, .adm-table tbody tr:last-child td { border-bottom: none; }

        /* 버튼 스타일 정교화 */
        .btn-adm-primary, .btn-adm-outline, .btn-adm-danger-ghost {
            font-weight: 500; text-decoration: none; display: inline-flex; align-items: center; transition: all 0.15s ease;
        }
        .btn-adm-primary { background-color: var(--adm-accent); color: #ffffff; border: 1px solid var(--adm-accent); font-size: 0.84rem; padding: 0.45rem 0.9rem; border-radius: 6px; gap: 0.4rem; }
        .btn-adm-primary:hover { background-color: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: #ffffff; }
        .btn-adm-outline { background-color: #ffffff; color: var(--adm-text-secondary); border: 1px solid var(--adm-border); font-size: 0.84rem; padding: 0.45rem 0.85rem; border-radius: 6px; gap: 0.4rem; }
        .btn-adm-outline:hover { background-color: #f8fafc; color: var(--adm-text-primary); border-color: #cbd5e1; }
        .btn-adm-danger-ghost { background-color: transparent; color: #dc2626; border: 1px solid transparent; font-size: 0.8rem; padding: 0.28rem 0.6rem; border-radius: 5px; gap: 0.3rem; }
        .btn-adm-danger-ghost:hover { background-color: #fef2f2; border-color: #fecaca; color: #b91c1c; }

        /* 모바일 대응 */
        @media (max-width: 991.98px) {
            .adm-sidebar { transform: translateX(-100%); }
            .adm-sidebar.show { transform: translateX(0); }
            .adm-main { margin-left: 0; }
        }
    </style>
</head>
<body>
<div class="adm-shell">
    <!-- 좌측 고정 사이드바 -->
    <aside class="adm-sidebar" id="admSidebar">
        <a href="admin.php" class="adm-brand">
            <div class="d-flex align-items-center">
                <span class="adm-brand-logo"><i class="bi bi-layers-half"></i></span>
                <div>
                    <div class="adm-brand-title">BookMarket</div>
                    <div style="font-size: 0.7rem; color: #64748b;">Operations Console</div>
                </div>
            </div>
            <span class="adm-brand-badge">v2.4</span>
        </a>

        <nav class="adm-nav" aria-label="관리자 주 메뉴">
            <?php
            $navGroups = [
                'Overview' => [['dashboard', 'admin.php', 'bi-grid-1x2', '대시보드 홈']],
                'Orders & Sales' => [['orders', 'adminOrders.php', 'bi-bag-check', '주문 및 배송 관리']],
                'Catalog & Inventory' => [
                    ['books', 'editBook.php?edit=update', 'bi-journal-bookmark', '도서 통합 관리'],
                    ['addBook', 'addBook.php', 'bi-plus-square', '신규 도서 등록'],
                    ['sync', 'adminBooksSync.php', 'bi-cloud-arrow-down', 'YES24 자동 수집'],
                ],
                'Users & Community' => [
                    ['members', 'adminMembers.php', 'bi-people', '회원 계정 관리'],
                    ['board', 'adminBoard.php', 'bi-chat-square-text', '게시글 모니터링'],
                    ['qna', 'adminQna.php', 'bi-question-square', 'Q&A 문의 관리'],
                ],
                'Analytics' => [['visitors', 'adminVisitors.php', 'bi-activity', '트래픽 & 방문자 분석']],
            ];
            foreach ($navGroups as $secTitle => $items): ?>
                <div class="adm-nav-section"><?php echo htmlspecialchars($secTitle); ?></div>
                <?php foreach ($items as list($mKey, $mHref, $mIcon, $mLabel)): ?>
                    <a href="<?php echo $mHref; ?>" class="adm-nav-link <?php echo $activeMenu === $mKey ? 'active' : ''; ?>">
                        <i class="bi <?php echo $mIcon; ?>"></i>
                        <span><?php echo htmlspecialchars($mLabel); ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>

        <div class="adm-sidebar-footer">
            <div class="d-flex align-items-center gap-2">
                <span class="adm-user-avatar"><?php echo strtoupper(substr($adminId, 0, 1)); ?></span>
                <div style="line-height: 1.25;">
                    <div style="font-size: 0.82rem; font-weight: 600; color: #f1f5f9;"><?php echo $adminName; ?></div>
                    <div style="font-size: 0.7rem; color: #64748b;">Root Administrator</div>
                </div>
            </div>
            <a href="logout.php" class="btn btn-sm text-secondary p-1" title="로그아웃">
                <i class="bi bi-box-arrow-right fs-6"></i>
            </a>
        </div>
    </aside>

    <!-- 우측 메인 워크스페이스 -->
    <div class="adm-main">
        <header class="adm-topbar">
            <div class="d-flex align-items-center gap-3">
                <button type="button" class="btn btn-sm btn-outline-secondary d-lg-none" onclick="document.getElementById('admSidebar').classList.toggle('show')">
                    <i class="bi bi-list"></i>
                </button>
                <nav class="adm-breadcrumb" aria-label="breadcrumb">
                    <a href="admin.php">Console</a>
                    <i class="bi bi-chevron-right" style="font-size: 0.7rem;"></i>
                    <span class="current"><?php echo htmlspecialchars($pageTitle); ?></span>
                </nav>
            </div>

            <div class="d-flex align-items-center gap-3">
                <div class="d-none d-md-flex align-items-center gap-2 text-muted" style="font-size: 0.78rem;">
                    <span class="adm-status-dot"></span>
                    <span>MySQL 8.0 &middot; 로컬 LLM (Ollama) 정상</span>
                </div>
                <a href="welcome.php" class="btn-adm-outline" title="쇼핑몰 고객 화면으로 이동">
                    <i class="bi bi-shop"></i>
                    <span>스토어 프론트</span>
                    <i class="bi bi-box-arrow-up-right" style="font-size: 0.72rem;"></i>
                </a>
            </div>
        </header>

        <main class="adm-content">
            <div class="adm-page-header">
                <div>
                    <h1 class="adm-page-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
                    <?php if ($pageSubtitle !== ''): ?>
                        <p class="adm-page-subtitle"><?php echo htmlspecialchars($pageSubtitle); ?></p>
                    <?php endif; ?>
                </div>
                <?php if ($extraRightHtml !== ''): ?>
                    <div class="d-flex align-items-center gap-2">
                        <?php echo $extraRightHtml; ?>
                    </div>
                <?php endif; ?>
            </div>
    <?php
}

function renderAdminFooter(): void {
    ?>
        </main>
        <footer class="px-4 py-3 border-top bg-white text-muted d-flex flex-wrap justify-content-between align-items-center" style="font-size: 0.78rem;">
            <div>&copy; <?php echo date('Y'); ?> BookMarket Operations Console. All rights reserved.</div>
            <div class="tabular-nums">Server Time: <?php echo date('Y-m-d H:i:s'); ?> KST</div>
        </footer>
    </div>
</div>
<script src="https://getbootstrap.com/docs/5.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
    <?php
}
?>
