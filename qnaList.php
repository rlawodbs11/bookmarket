<?php
/**
 * ============================================================================
 * [파일 개요] qnaList.php - 북마켓 도서 및 쇼핑몰 이용 Q&A(질문과 답변) 목록 페이지
 * ============================================================================
 * 1. 역할:
 *    - 사용자와 관리자가 도서 상품 및 쇼핑몰 이용에 관해 질문하고 답변을 주고받는 Q&A 게시판입니다.
 *    - 전체 문의, 도서별 문의, 일반 문의, 답변 대기 문의, 내 질문 모아보기 등 다양한 탭 필터를 제공합니다.
 *
 * 2. 연동 파일:
 *    - menu.php           : 상단 GNB 네비게이션
 *    - qnaWrite.php       : 새 질문 작성 페이지
 *    - qnaView.php        : Q&A 상세 내용 및 관리자 답변 열람
 *    - book.php           : 관련 도서가 있을 경우 해당 도서 상세 페이지 링크
 *    - footer.php         : 공통 푸터
 *
 * 3. 핵심 보안 및 설계 포인트 (교수님 시연 질문 대비):
 *    - [비밀글 보호 (Secret Post)]: `is_secret === 'Y'`인 경우 작성자 본인 및 관리자(`admin`)만 본문 확인 가능
 *    - [상태 관리]: `status` ('대기중' / '답변완료') 컬럼으로 관리자 답변 여부를 시각적 뱃지로 구분
 *    - [동적 필터 및 페이징]: 카테고리 탭과 검색어, LIMIT 오프셋을 결합한 유연한 쿼리 구성
 * ============================================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "./dbconn.php";
require_once "./visitorLog.php";

$sessionId = $_SESSION["sessionId"] ?? "";
$sessionName = $_SESSION["sessionName"] ?? "";

// 탭 필터 (all: 전체, book: 도서문의만, general: 일반문의만, waiting: 답변대기만, my: 내 질문만)
$tab = isset($_GET["tab"]) ? trim($_GET["tab"]) : "all";
$searchWord = isset($_GET["searchWord"]) ? trim($_GET["searchWord"]) : "";
$page = isset($_GET["page"]) ? max(1, (int)$_GET["page"]) : 1;
$scale = 10; // 한 페이지당 10건

// WHERE 절 동적 생성 (Prepared Statement 바인딩)
$whereClauses = [];
$params = [];
$types = "";

if (!empty($searchWord)) {
    $likeWord = "%{$searchWord}%";
    $whereClauses[] = "(title LIKE ? OR content LIKE ? OR name LIKE ? OR b_name LIKE ?)";
    $params[] = $likeWord; $params[] = $likeWord; $params[] = $likeWord; $params[] = $likeWord;
    $types .= "ssss";
}

if ($tab === "book") {
    $whereClauses[] = "b_id IS NOT NULL AND b_id != ''";
} elseif ($tab === "general") {
    $whereClauses[] = "(b_id IS NULL OR b_id = '')";
} elseif ($tab === "waiting") {
    $whereClauses[] = "status = '대기중'";
} elseif ($tab === "my" && !empty($sessionId)) {
    $whereClauses[] = "id = ?";
    $params[] = $sessionId;
    $types .= "s";
}

$whereSql = count($whereClauses) > 0 ? ("WHERE " . implode(" AND ", $whereClauses)) : "";

// 총 건수 조회
$totalRows = 0;
if ($cStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM qna {$whereSql}")) {
    if ($types !== "") mysqli_stmt_bind_param($cStmt, $types, ...$params);
    mysqli_stmt_execute($cStmt);
    $resCount = mysqli_stmt_get_result($cStmt);
    $totalRows = $resCount ? (int)mysqli_fetch_assoc($resCount)['cnt'] : 0;
    mysqli_stmt_close($cStmt);
}
$totalPage = max(1, ceil($totalRows / $scale));

if ($page > $totalPage) {
    $page = $totalPage;
}
$start = ($page - 1) * $scale;

// 목록 조회 (최신 등록순)
$result = false;
if ($lStmt = mysqli_prepare($conn, "SELECT * FROM qna {$whereSql} ORDER BY q_id DESC LIMIT ?, ?")) {
    $listTypes = $types . "ii";
    $listParams = array_merge($params, [$start, $scale]);
    mysqli_stmt_bind_param($lStmt, $listTypes, ...$listParams);
    mysqli_stmt_execute($lStmt);
    $result = mysqli_stmt_get_result($lStmt);
}

// 전체 통계 (미답변 건수 등)
$waitingCount = 0;
$resWait = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM qna WHERE status = '대기중'");
if ($resWait) {
    $waitingCount = (int)mysqli_fetch_assoc($resWait)['cnt'];
}
?>
<!doctype html>
<html lang="ko" class="h-100">
<head>
    <meta charset="utf-8">
    <title>Q&amp;A 도서 문의 - BookMarket</title>
    <link href="https://getbootstrap.com/docs/5.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        .qna-badge-general {
            background-color: #e2e8f0;
            color: #475569;
            font-size: 0.75rem;
            padding: 4px 8px;
            border-radius: 6px;
        }
        .qna-badge-book {
            background-color: #e0e7ff;
            color: #4338ca;
            font-size: 0.75rem;
            padding: 4px 8px;
            border-radius: 6px;
            text-decoration: none;
        }
        .qna-badge-book:hover {
            background-color: #c7d2fe;
            color: #312e81;
        }
        .table-qna tbody tr:hover {
            background-color: #f8fafc;
        }
        .qna-title-link {
            color: #1e293b;
            text-decoration: none;
            font-weight: 500;
        }
        .qna-title-link:hover {
            color: #0d6efd;
            text-decoration: underline;
        }
    </style>
</head>
<body class="d-flex flex-column h-100">
    <?php require "./menu.php"; ?>
    <br>

    <main class="flex-shrink-0">
        <div class="container py-5">
            <!-- 상단 헤더 배너 -->
            <div class="p-5 mb-4 bg-body-tertiary rounded-3 shadow-sm border">
                <div class="container-fluid py-2">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div>
                            <h1 class="display-6 fw-bold mb-2">
                                <i class="bi bi-question-circle text-primary me-2"></i>도서 및 이용 Q&amp;A
                            </h1>
                            <p class="fs-5 text-muted mb-0">도서 정보, 배송, 재입고 문의 등 궁금한 점을 남겨주시면 관리자가 친절히 답변해 드립니다.</p>
                        </div>
                        <div>
                            <?php if (!empty($sessionId)): ?>
                                <a href="./qnaWrite.php" class="btn btn-primary btn-lg shadow-sm">
                                    <i class="bi bi-pencil-square me-1"></i> 질문 등록하기
                                </a>
                            <?php else: ?>
                                <a href="./login.php" class="btn btn-outline-primary btn-lg" onclick="alert('질문을 등록하시려면 먼저 로그인해 주세요.');">
                                    <i class="bi bi-box-arrow-in-right me-1"></i> 로그인 후 질문하기
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 필터 탭 & 검색 바 -->
            <div class="row align-items-center mb-4 g-3">
                <div class="col-lg-8">
                    <ul class="nav nav-pills">
                        <li class="nav-item">
                            <a class="nav-link <?php echo $tab === 'all' ? 'active' : ''; ?>" href="./qnaList.php?tab=all">
                                전체 <span class="badge bg-light text-dark ms-1"><?php echo $tab === 'all' ? number_format($totalRows) : ''; ?></span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $tab === 'book' ? 'active' : ''; ?>" href="./qnaList.php?tab=book">
                                <i class="bi bi-book me-1"></i>도서 문의
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $tab === 'general' ? 'active' : ''; ?>" href="./qnaList.php?tab=general">
                                <i class="bi bi-info-circle me-1"></i>일반 문의
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $tab === 'waiting' ? 'active' : ''; ?>" href="./qnaList.php?tab=waiting">
                                <i class="bi bi-hourglass-split me-1"></i>답변 대기중
                                <?php if ($waitingCount > 0): ?>
                                    <span class="badge bg-danger ms-1"><?php echo $waitingCount; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <?php if (!empty($sessionId)): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $tab === 'my' ? 'active' : ''; ?>" href="./qnaList.php?tab=my">
                                <i class="bi bi-person me-1"></i>내 질문
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </div>

                <div class="col-lg-4">
                    <form method="get" action="./qnaList.php" class="d-flex gap-2">
                        <input type="hidden" name="tab" value="<?php echo htmlspecialchars($tab); ?>">
                        <input type="search" name="searchWord" class="form-control" placeholder="도서명, 제목, 작성자 검색..." value="<?php echo htmlspecialchars($searchWord); ?>">
                        <button type="submit" class="btn btn-secondary px-3" title="검색">
                            <i class="bi bi-search"></i>
                        </button>
                        <?php if (!empty($searchWord)): ?>
                            <a href="./qnaList.php?tab=<?php echo urlencode($tab); ?>" class="btn btn-outline-secondary" title="검색 초기화">
                                <i class="bi bi-x-lg"></i>
                            </a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>

            <!-- Q&A 목록 테이블 -->
            <div class="card shadow-sm border-0 mb-4">
                <div class="table-responsive">
                    <table class="table table-hover table-qna align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th class="text-center" style="width: 70px;">번호</th>
                                <th style="width: 150px;">분류 / 관련도서</th>
                                <th>문의 제목</th>
                                <th class="text-center" style="width: 100px;">작성자</th>
                                <th class="text-center" style="width: 110px;">상태</th>
                                <th class="text-center" style="width: 120px;">등록일</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($totalRows === 0): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-5 text-muted">
                                        <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary"></i>
                                        등록된 Q&amp;A 문의 내역이 없습니다.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                    <?php
                                    $isSecret = ($row['is_secret'] === 'Y');
                                    // 비밀글 열람 가능 여부 (작성자 본인이거나 관리자일 때만 열람 가능)
                                    $canView = (!$isSecret) || ($sessionId === 'admin') || ($sessionId !== '' && $sessionId === $row['id']);
                                    ?>
                                    <tr>
                                        <td class="text-center text-muted small">
                                            #<?php echo (int)$row['q_id']; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($row['b_id'])): ?>
                                                <a href="./book.php?id=<?php echo urlencode($row['b_id']); ?>" class="qna-badge-book text-truncate d-inline-block" style="max-width: 140px;" title="<?php echo htmlspecialchars($row['b_name'] ?? $row['b_id']); ?>">
                                                    <i class="bi bi-book me-1"></i><?php echo htmlspecialchars($row['b_name'] ?? $row['b_id']); ?>
                                                </a>
                                            <?php else: ?>
                                                <span class="qna-badge-general">
                                                    <i class="bi bi-chat-left-dots me-1"></i>일반문의
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($canView): ?>
                                                <a href="./qnaView.php?q_id=<?php echo (int)$row['q_id']; ?>" class="qna-title-link">
                                                    <?php if ($isSecret): ?>
                                                        <i class="bi bi-lock-fill text-warning me-1" title="비밀글"></i>
                                                    <?php endif; ?>
                                                    <?php echo htmlspecialchars($row['title']); ?>
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted" style="cursor: not-allowed;" onclick="alert('비밀글은 작성자와 관리자만 열람할 수 있습니다.');">
                                                    <i class="bi bi-lock-fill text-warning me-1"></i>
                                                    비밀글로 보호된 문의입니다.
                                                </span>
                                            <?php endif; ?>

                                            <?php if (!empty($row['answer'])): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle ms-1" style="font-size: 0.7rem;">답변완료</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?php
                                            // 작성자 마스킹 (예: 홍길동 -> 홍*동, 아이디는 일부 마스킹)
                                            $uName = $row['name'];
                                            if (mb_strlen($uName) > 2) {
                                                $maskedName = mb_substr($uName, 0, 1) . '*' . mb_substr($uName, 2);
                                            } elseif (mb_strlen($uName) === 2) {
                                                $maskedName = mb_substr($uName, 0, 1) . '*';
                                            } else {
                                                $maskedName = $uName;
                                            }
                                            echo htmlspecialchars($maskedName);
                                            ?>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($row['status'] === '답변완료'): ?>
                                                <span class="badge bg-success px-2 py-1">
                                                    <i class="bi bi-check-circle me-1"></i>답변완료
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark px-2 py-1">
                                                    <i class="bi bi-clock me-1"></i>대기중
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center text-muted small">
                                            <?php echo htmlspecialchars(substr($row['regist_day'], 0, 10)); ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- 하단 카드 푸터: 건수 안내 -->
                <div class="card-footer bg-white d-flex justify-content-between align-items-center py-3">
                    <span class="text-muted small">
                        총 <strong><?php echo number_format($totalRows); ?></strong>건의 문의가 등록되어 있습니다.
                    </span>
                    <?php if (!empty($sessionId)): ?>
                        <a href="./qnaWrite.php" class="btn btn-sm btn-primary">
                            <i class="bi bi-pencil me-1"></i>문의 작성
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 페이징 네비게이션 -->
            <?php if ($totalPage > 1): ?>
                <nav aria-label="QnA 페이지 이동" class="d-flex justify-content-center">
                    <ul class="pagination">
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="./qnaList.php?tab=<?php echo urlencode($tab); ?>&searchWord=<?php echo urlencode($searchWord); ?>&page=<?php echo $page - 1; ?>">이전</a>
                        </li>
                        <?php for ($i = 1; $i <= $totalPage; $i++): ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="./qnaList.php?tab=<?php echo urlencode($tab); ?>&searchWord=<?php echo urlencode($searchWord); ?>&page=<?php echo $i; ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $page >= $totalPage ? 'disabled' : ''; ?>">
                            <a class="page-link" href="./qnaList.php?tab=<?php echo urlencode($tab); ?>&searchWord=<?php echo urlencode($searchWord); ?>&page=<?php echo $page + 1; ?>">다음</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
    </main>

    <?php require "./footer.php"; ?>
</body>
</html>
