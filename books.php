<?php
/**
 * ============================================================================
 * [파일 개요] books.php - 전체 도서 목록 조회, 실시간 검색, 카테고리 필터, 정렬 및 페이징 페이지
 * ============================================================================
 * 1. 역할:
 *    - 데이터베이스(book 테이블)에 등록된 도서 목록을 사용자 친화적인 3열 반응형 카드로 출력합니다.
 *    - 도서명·저자명·설명 통합 검색, 분야별 카테고리 칩 필터, 정렬(최신순/가격순/재고순),
 *      그리고 대량 도서 조회를 위한 12권 단위 페이지네이션(Pagination)을 지원합니다.
 *
 * 2. 연동 파일:
 *    - model.php      : DB 연결 객체($conn) 참조
 *    - visitorLog.php : 페이지 방문자 로그 기록
 *    - menu.php       : 상단 공통 네비게이션 바
 *    - book.php       : 상세 정보 조회 및 바로 구매/장바구니 담기
 *    - footer.php     : 하단 공통 푸터
 *
 * 3. 주요 PHP/SQL/보안 개념 (교수님 질문 포인트 - ★매우 중요★):
 *    - [동적 WHERE 절 및 Prepared Statement]:
 *      검색어와 카테고리 선택에 따라 조건절(`WHERE ...`)을 유연하게 조립하고,
 *      SQL Injection을 원천 차단하기 위해 `mysqli_prepare()`와 `mysqli_stmt_bind_param()`을 적용했습니다.
 *    - [페이징(Pagination) 계산 공식]:
 *      1) 시작 위치(Offset): `$offset = ($page - 1) * $limit;`
 *      2) 총 페이지 수(Total Pages): `$totalPages = ceil($totalCount / $limit);`
 *      3) 이전/다음 및 페이지 번호 링크 구성 시 기존 검색어/카테고리/정렬 GET 쿼리스트링을 유지(`http_build_query`)합니다.
 * ============================================================================
 */

require "./model.php";
require_once "./visitorLog.php";
$csrfToken = getCsrfToken();
require_once "./siteSettings.php";

// GET 파라미터 수신 및 정규화 (기본 정렬/페이지당 권수는 관리자 실시간 설정 반영)
$keyword = trim($_GET["keyword"] ?? "");
$category = trim($_GET["category"] ?? "");
$defaultSort = getSiteSetting($conn, 'books_default_sort', 'latest');
$sort = (isset($_GET["sort"]) && trim($_GET["sort"]) !== "") ? trim($_GET["sort"]) : $defaultSort;
$page = max(1, (int)($_GET["page"] ?? 1));
$limit = max(3, min(36, (int)getSiteSetting($conn, 'books_per_page', '12')));
$offset = ($page - 1) * $limit;

// 1. 전체 도서에 등록된 고유 카테고리 목록 조회 (필터 칩 렌더링용)
$categoryList = [];
if ($conn) {
    $catRes = mysqli_query($conn, "SELECT DISTINCT b_category FROM book WHERE b_category IS NOT NULL AND TRIM(b_category) != '' ORDER BY b_category ASC");
    if ($catRes) {
        while ($cRow = mysqli_fetch_assoc($catRes)) {
            $categoryList[] = $cRow["b_category"];
        }
    }
}

// 2. 검색 및 필터 조건(WHERE) 조립
$whereArr = ["1=1"];
$params = [];
$types = "";

if (!empty($keyword)) {
    $whereArr[] = "(b_name LIKE ? OR b_author LIKE ? OR b_description LIKE ? OR b_id LIKE ?)";
    $likeStr = "%" . $keyword . "%";
    $params[] = $likeStr;
    $params[] = $likeStr;
    $params[] = $likeStr;
    $params[] = $likeStr;
    $types .= "ssss";
}

if (!empty($category)) {
    $whereArr[] = "b_category = ?";
    $params[] = $category;
    $types .= "s";
}

$whereSql = implode(" AND ", $whereArr);

// 3. 정렬(ORDER BY) 기준 분기
$orderSql = "b_id DESC"; // 기본값: 최신 등록순
if ($sort === "price_asc") {
    $orderSql = "b_unitPrice ASC, b_id DESC";
} elseif ($sort === "price_desc") {
    $orderSql = "b_unitPrice DESC, b_id DESC";
} elseif ($sort === "stock_desc") {
    $orderSql = "b_unitsInStock DESC, b_id DESC";
} elseif ($sort === "name_asc") {
    $orderSql = "b_name ASC";
}

// 4. 조건에 맞는 전체 도서 수 카운트 (총 페이지 수 산출용)
$totalCount = 0;
if ($conn) {
    $countSql = "SELECT COUNT(*) AS total FROM book WHERE " . $whereSql;
    $cStmt = mysqli_prepare($conn, $countSql);
    if (!empty($types)) {
        mysqli_stmt_bind_param($cStmt, $types, ...$params);
    }
    mysqli_stmt_execute($cStmt);
    $cRes = mysqli_stmt_get_result($cStmt);
    if ($cRes && ($cRow = mysqli_fetch_assoc($cRes))) {
        $totalCount = (int)$cRow["total"];
    }
    mysqli_stmt_close($cStmt);
}

$totalPages = max(1, (int)ceil($totalCount / $limit));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}

// 5. 현재 페이지의 도서 데이터 조회
$books = [];
if ($conn) {
    $dataSql = "SELECT b_id, b_name, b_unitPrice, b_author, b_description, b_category, b_unitsInStock, b_releaseDate, b_condition, b_fileName, b_link 
                FROM book 
                WHERE {$whereSql} 
                ORDER BY {$orderSql} 
                LIMIT ?, ?";
    $dStmt = mysqli_prepare($conn, $dataSql);
    $bindTypes = $types . "ii";
    $bindParams = array_merge($params, [$offset, $limit]);
    mysqli_stmt_bind_param($dStmt, $bindTypes, ...$bindParams);
    mysqli_stmt_execute($dStmt);
    $dRes = mysqli_stmt_get_result($dStmt);
    if ($dRes) {
        while ($row = mysqli_fetch_assoc($dRes)) {
            $books[$row["b_id"]] = [
                "id" => $row["b_id"],
                "name" => $row["b_name"],
                "unitPrice" => $row["b_unitPrice"],
                "author" => $row["b_author"],
                "description" => $row["b_description"],
                "category" => $row["b_category"],
                "unitsInStock" => $row["b_unitsInStock"],
                "releaseDate" => $row["b_releaseDate"],
                "condition" => $row["b_condition"],
                "filename" => $row["b_fileName"],
                "link" => $row["b_link"]
            ];
        }
    }
    mysqli_stmt_close($dStmt);
}

// 6. 도서별 평균 별점, 찜 목록, 최근 본 도서 조회
$ratingMap = [];
$wishMap = (!empty($_SESSION['sessionId']) && $conn && function_exists('getUserWishlistIds')) ? getUserWishlistIds($conn, (string)$_SESSION['sessionId']) : [];
$recentBooks = ($conn && function_exists('getRecentBooks')) ? getRecentBooks($conn, 5) : [];
if ($conn) {
    ensureBookReviewTable($conn);
    seedDefaultBookReviewsIfEmpty($conn);
    $rRes = @mysqli_query($conn, "SELECT b_id, ROUND(AVG(rating), 1) AS avg_rating, COUNT(*) AS rev_cnt FROM book_review GROUP BY b_id");
    if ($rRes) {
        while ($rr = mysqli_fetch_assoc($rRes)) {
            $ratingMap[$rr['b_id']] = [
                'avg' => (float)$rr['avg_rating'],
                'cnt' => (int)$rr['rev_cnt']
            ];
        }
    }
}

// 쿼리스트링 유지 헬퍼 함수
function buildQueryUrl($newParams = []) {
    $curr = $_GET;
    foreach ($newParams as $k => $v) {
        if ($v === null || $v === "") {
            unset($curr[$k]);
        } else {
            $curr[$k] = $v;
        }
    }
    return "./books.php?" . http_build_query($curr);
}
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>도서 목록 - BookMarket</title>
    <link href="./css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        .book-card {
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .book-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08) !important;
        }
        .category-chip {
            border-radius: 999px;
            padding: 0.35rem 0.85rem;
            font-size: 0.85rem;
            text-decoration: none;
            transition: all 0.15s ease;
        }
    </style>
</head>
<body class="d-flex flex-column h-100">
    <?php require "./menu.php"; ?>

    <br>

    <main>
        <div class="container py-5">
            <!-- 상단 점보트론 -->
            <div class="p-5 mb-4 bg-body-tertiary rounded-3 shadow-sm">
                <div class="container-fluid py-4">
                    <h1 class="display-5 fw-bold">도서 목록</h1>
                    <p class="col-md-8 fs-4 text-secondary mb-0">Book Catalog &amp; Search</p>
                </div>
            </div>

            <!-- 검색바 및 정렬 컨트롤 툴바 -->
            <div class="card p-3 mb-4 border-0 shadow-sm bg-light rounded-3 bm-frosted-bar">
                <form method="get" action="./books.php" class="row g-2 align-items-center">
                    <?php if (!empty($category)): ?>
                        <input type="hidden" name="category" value="<?php echo htmlspecialchars($category); ?>">
                    <?php endif; ?>

                    <!-- 검색어 입력 인풋 -->
                    <div class="col-md-6 col-lg-7">
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                            <input type="text" name="keyword" class="form-control" placeholder="도서명, 저자, 키워드, 도서코드 검색..." value="<?php echo htmlspecialchars($keyword); ?>">
                            <?php if (!empty($keyword)): ?>
                                <a href="<?php echo buildQueryUrl(['keyword' => null, 'page' => 1]); ?>" class="btn btn-outline-secondary" title="검색어 지우기">
                                    <i class="bi bi-x-lg"></i>
                                </a>
                            <?php endif; ?>
                            <button type="submit" class="btn btn-primary px-4 fw-medium">검색</button>
                        </div>
                    </div>

                    <!-- 정렬 옵션 드롭다운 -->
                    <div class="col-md-4 col-lg-3">
                        <select name="sort" class="form-select" onchange="this.form.submit()">
                            <option value="latest" <?php echo $sort === 'latest' ? 'selected' : ''; ?>>최신 등록순</option>
                            <option value="price_asc" <?php echo $sort === 'price_asc' ? 'selected' : ''; ?>>가격 낮은순</option>
                            <option value="price_desc" <?php echo $sort === 'price_desc' ? 'selected' : ''; ?>>가격 높은순</option>
                            <option value="stock_desc" <?php echo $sort === 'stock_desc' ? 'selected' : ''; ?>>재고 많은순</option>
                            <option value="name_asc" <?php echo $sort === 'name_asc' ? 'selected' : ''; ?>>도서명순 (가나다)</option>
                        </select>
                    </div>

                    <!-- 초기화 버튼 -->
                    <div class="col-md-2 col-lg-2 text-md-end">
                        <a href="./books.php" class="btn btn-outline-secondary w-100" title="전체 조건 초기화">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> 초기화
                        </a>
                    </div>
                </form>

                <!-- 카테고리 칩 필터 목록 -->
                <div class="d-flex align-items-center gap-2 mt-3 flex-wrap pt-2 border-top">
                    <span class="text-secondary small fw-bold me-1"><i class="bi bi-tags me-1"></i>분야별:</span>
                    <a href="<?php echo buildQueryUrl(['category' => null, 'page' => 1]); ?>" 
                       class="category-chip <?php echo empty($category) ? 'bg-primary text-white fw-bold shadow-sm' : 'bg-white text-secondary border'; ?>">
                        전체 보기
                    </a>
                    <?php foreach ($categoryList as $cName): ?>
                        <a href="<?php echo buildQueryUrl(['category' => $cName, 'page' => 1]); ?>" 
                           class="category-chip <?php echo $category === $cName ? 'bg-primary text-white fw-bold shadow-sm' : 'bg-white text-secondary border'; ?>">
                            <?php echo htmlspecialchars($cName); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- 검색 결과 건수 표시 -->
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="text-secondary small">
                    총 <strong class="text-dark fs-6"><?php echo number_format($totalCount); ?></strong>권의 도서가 있습니다.
                    <?php if (!empty($keyword)): ?>
                        (검색어: '<span class="text-primary fw-bold"><?php echo htmlspecialchars($keyword); ?></span>')
                    <?php endif; ?>
                    <?php if (!empty($category)): ?>
                        (분야: '<span class="text-primary fw-bold"><?php echo htmlspecialchars($category); ?></span>')
                    <?php endif; ?>
                </div>
                <div class="text-muted small">
                    페이지 <strong class="text-dark"><?php echo $page; ?></strong> / <?php echo $totalPages; ?>
                </div>
            </div>

            <!-- 도서 카드 그리드 (3열 x 4행) -->
            <div class="row align-items-md-stretch text-center g-4">
                <?php if (empty($books)): ?>
                    <div class="col-12">
                        <div class="card p-5 text-center bg-light border-0 shadow-sm my-4">
                            <i class="bi bi-search text-secondary display-3 mb-3"></i>
                            <h4 class="fw-bold text-dark">일치하는 도서가 없습니다.</h4>
                            <p class="text-muted mb-4">검색어를 변경하시거나 선택된 분야 필터를 해제해 보세요.</p>
                            <div>
                                <a href="./books.php" class="btn btn-primary px-4">전체 도서 보기</a>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($books as $id => $book): ?>
                        <div class="col-md-6 col-lg-4">
                            <div class="h-100 p-4 border rounded-3 bg-white d-flex flex-column shadow-sm book-card position-relative">
                                <!-- 찜하기 하트 버튼 -->
                                <?php $isWished = isset($wishMap[$id]); ?>
                                <button type="button"
                                        class="btn btn-sm btn-light border rounded-circle position-absolute top-0 start-0 m-3 d-flex align-items-center justify-content-center"
                                        style="width: 34px; height: 34px; z-index: 2;"
                                        onclick="toggleBookWishlist('<?php echo htmlspecialchars($id, ENT_QUOTES); ?>', this)"
                                        title="<?php echo $isWished ? '찜 해제' : '찜하기'; ?>"
                                        aria-label="찜하기">
                                    <i class="bi <?php echo $isWished ? 'bi-heart-fill text-danger' : 'bi-heart text-muted'; ?>"></i>
                                </button>

                                <!-- 카테고리 배지 -->
                                <div class="position-absolute top-0 end-0 m-3">
                                    <span class="badge bg-light text-secondary border">
                                        <?php echo htmlspecialchars($book["category"] ?: '일반'); ?>
                                    </span>
                                </div>

                                <!-- 도서 이미지 -->
                                <div class="mb-3 d-flex justify-content-center align-items-center" style="height: 190px;">
                                    <?php if (!empty($book["filename"]) && file_exists("./uploads/" . $book["filename"])): ?>
                                        <img src="./uploads/<?php echo htmlspecialchars($book["filename"]); ?>" class="img-fluid rounded" style="max-height: 100%; object-fit: contain;" alt="<?php echo htmlspecialchars($book["name"]); ?>">
                                    <?php else: ?>
                                        <svg xmlns="http://www.w3.org/2000/svg" width="85" height="85" fill="#adb5bd" class="bi bi-book" viewBox="0 0 16 16">
                                            <path d="M1 2.828c.885-.37 2.154-.769 3.388-.893 1.33-.134 2.458.063 3.112.752v9.746c-.935-.53-2.12-.603-3.213-.493-1.18.12-2.37.461-3.287.811V2.828zm7.5-.141c.654-.689 1.782-.886 3.112-.752 1.234.124 2.503.523 3.388.893v9.923c-.918-.35-2.107-.692-3.287-.81-1.094-.111-2.278-.039-3.213.492V2.687zM8 1.783C7.015.936 5.587.81 4.287.94c-1.514.153-3.042.672-3.994 1.105A.5.5 0 0 0 0 2.5v11a.5.5 0 0 0 .707.455c.882-.4 2.303-.881 3.68-1.02 1.409-.142 2.59.087 3.223.877a.5.5 0 0 0 .78 0c.633-.79 1.814-1.019 3.222-.877 1.378.139 2.8.62 3.681 1.02A.5.5 0 0 1 16 13.5v-11a.5.5 0 0 0-.293-.455c-.952-.433-2.48-.952-3.994-1.105C10.413.809 8.985.936 8 1.783z"/>
                                        </svg>
                                    <?php endif; ?>
                                </div>

                                <!-- 도서 기본 정보 -->
                                <h3 class="fw-bold fs-5 mb-1 text-truncate" title="<?php echo htmlspecialchars($book["name"]); ?>">
                                    <?php echo htmlspecialchars($book["name"]); ?>
                                </h3>
                                <p class="text-secondary small mb-2">
                                    <?php echo htmlspecialchars($book["author"]); ?>
                                    <?php if (!empty($book["releaseDate"])): ?>
                                        | <span class="text-muted"><?php echo htmlspecialchars($book["releaseDate"]); ?></span>
                                    <?php endif; ?>
                                </p>

                                <?php $rStat = $ratingMap[$id] ?? null; ?>
                                <div class="mb-2">
                                    <?php if ($rStat && $rStat['cnt'] > 0): ?>
                                        <a href="./book.php?id=<?php echo urlencode($id); ?>#book-review-section" class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle text-decoration-none">
                                            ★ <?php echo number_format($rStat['avg'], 1); ?> (<?php echo $rStat['cnt']; ?>)
                                        </a>
                                    <?php else: ?>
                                        <a href="./book.php?id=<?php echo urlencode($id); ?>#book-review-section" class="badge rounded-pill bg-light text-muted border text-decoration-none">
                                            ☆ 리뷰 작성 대기
                                        </a>
                                    <?php endif; ?>
                                </div>
                                
                                <p class="text-start text-muted small mb-3" style="min-height: 40px; line-height: 1.4;">
                                    <?php echo htmlspecialchars(mb_substr($book["description"] ?? '', 0, 75, 'utf-8')) . "..."; ?>
                                </p>
                                
                                <!-- 가격 및 재고 정보 -->
                                <div class="d-flex justify-content-between align-items-center mt-auto mb-3 pt-2 border-top">
                                    <span class="text-muted small">재고 <?php echo number_format($book["unitsInStock"]); ?>권</span>
                                    <span class="fw-bold text-danger fs-5"><?php echo number_format($book["unitPrice"]); ?>원</span>
                                </div>

                                <!-- 상세 정보 및 바로 구매 버튼 -->
                                <div class="d-flex gap-2">
                                    <a href="./book.php?id=<?php echo urlencode($id); ?>" class="btn btn-outline-secondary w-50 btn-sm py-2">
                                        상세보기 &raquo;
                                    </a>
                                    <form action="./addCart.php" method="post" class="w-50 m-0">
                                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($id, ENT_QUOTES); ?>">
                                        <input type="hidden" name="quantity" value="1">
                                        <input type="hidden" name="buy_now" value="1">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES); ?>">
                                        <button type="submit" class="btn btn-danger w-100 btn-sm py-2 fw-medium">
                                            <i class="bi bi-lightning-charge-fill"></i> 바로구매
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- 하단 페이지네이션 (Pagination) -->
            <?php if ($totalPages > 1): ?>
                <nav class="mt-5" aria-label="도서 목록 페이지 이동">
                    <ul class="pagination justify-content-center">
                        <!-- 이전 페이지 링크 -->
                        <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?php echo buildQueryUrl(['page' => $page - 1]); ?>" aria-label="이전">
                                <span aria-hidden="true">&laquo; 이전</span>
                            </a>
                        </li>

                        <!-- 페이지 번호 목록 -->
                        <?php
                            $startPage = max(1, $page - 2);
                            $endPage = min($totalPages, $page + 2);
                            for ($p = $startPage; $p <= $endPage; $p++):
                        ?>
                            <li class="page-item <?php echo ($p === $page) ? 'active' : ''; ?>">
                                <a class="page-link" href="<?php echo buildQueryUrl(['page' => $p]); ?>">
                                    <?php echo $p; ?>
                                </a>
                            </li>
                        <?php endfor; ?>

                        <!-- 다음 페이지 링크 -->
                        <li class="page-item <?php echo ($page >= $totalPages) ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?php echo buildQueryUrl(['page' => $page + 1]); ?>" aria-label="다음">
                                <span aria-hidden="true">다음 &raquo;</span>
                            </a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>

            <?php if (!empty($recentBooks)): ?>
                <section class="mt-5 pt-4 bm-hairline-top">
                    <div class="d-flex justify-content-between align-items-end mb-3">
                        <div>
                            <p class="bm-eyebrow mb-1">RECENTLY VIEWED</p>
                            <h2 class="bm-serif h5 fw-bold mb-0">최근 본 도서</h2>
                        </div>
                        <span class="small text-muted">최대 5권까지 자동 기록됩니다</span>
                    </div>
                    <div class="row g-3">
                        <?php foreach ($recentBooks as $rb): ?>
                            <div class="col-6 col-md-4 col-lg">
                                <a href="./book.php?id=<?php echo urlencode($rb['b_id']); ?>" class="card h-100 p-3 text-decoration-none book-card bm-frosted-bar">
                                    <div class="text-center mb-2" style="height: 110px;">
                                        <?php if (!empty($rb['b_fileName']) && file_exists('./uploads/' . $rb['b_fileName'])): ?>
                                            <img src="./uploads/<?php echo htmlspecialchars($rb['b_fileName']); ?>" alt="<?php echo htmlspecialchars($rb['b_name']); ?>" class="img-fluid rounded" style="max-height: 105px; object-fit: contain;">
                                        <?php else: ?>
                                            <div class="h-100 d-flex align-items-center justify-content-center text-muted small">NO COVER</div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small fw-bold text-dark text-truncate"><?php echo htmlspecialchars($rb['b_name']); ?></div>
                                    <div class="small text-danger fw-semibold tabular-nums mt-auto pt-1"><?php echo number_format((int)$rb['b_unitPrice']); ?>원</div>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </main>

    <script>
        const bmBooksCsrfToken = <?php echo json_encode($csrfToken, JSON_UNESCAPED_UNICODE); ?>;
        async function toggleBookWishlist(bookId, btn) {
            const fd = new FormData();
            fd.append('b_id', bookId);
            fd.append('csrf_token', bmBooksCsrfToken);
            try {
                const res = await fetch('./toggleWishlist.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: fd
                });
                const data = await res.json();
                if (data.need_login && data.login_url) {
                    if (confirm('찜하기 기능은 로그인 후 이용할 수 있습니다. 로그인 페이지로 이동할까요?')) {
                        window.location.href = data.login_url + '?redirect=' + encodeURIComponent('./books.php');
                    }
                    return;
                }
                if (!data.success) {
                    alert(data.message || '처리에 실패했습니다.');
                    return;
                }
                const icon = btn.querySelector('i');
                if (icon) {
                    icon.className = data.wishlisted ? 'bi bi-heart-fill text-danger' : 'bi bi-heart text-muted';
                }
                btn.title = data.wishlisted ? '찜 해제' : '찜하기';
                const navBadge = document.getElementById('nav-wishlist-badge');
                if (navBadge && typeof data.count === 'number') {
                    navBadge.textContent = String(data.count);
                    navBadge.classList.toggle('d-none', data.count <= 0);
                }
            } catch (e) {
                alert('네트워크 오류가 발생했습니다.');
            }
        }
    </script>

    <?php require "./footer.php"; ?>
</body>
</html>
