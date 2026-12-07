<?php
/**
 * ============================================================================
 * [파일 개요] wishlist.php - 회원 찜한 도서(위시리스트) 관리 페이지
 * ============================================================================
 */
require_once "./dbconn.php";
$csrfToken = getCsrfToken();

if (empty($_SESSION["sessionId"])) {
    header("Location: ./login.php?redirect=" . urlencode("./wishlist.php"));
    exit;
}

$memberId = (string)$_SESSION["sessionId"];
$wishBooks = [];

if ($conn) {
    ensureWishlistTable($conn);
    $sql = "SELECT b.b_id, b.b_name, b.b_author, b.b_category, b.b_unitPrice, b.b_unitsInStock, b.b_fileName, w.created_at
            FROM wishlist w
            INNER JOIN book b ON w.b_id = b.b_id
            WHERE w.member_id = ?
            ORDER BY w.w_id DESC";
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "s", $memberId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $wishBooks[] = $row;
            }
        }
        mysqli_stmt_close($stmt);
    }
}
?>
<!doctype html>
<html lang="ko" class="h-100">
<head>
    <meta charset="utf-8">
    <title>찜한 도서 — BookMarket</title>
    <link href="./css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body class="d-flex flex-column h-100">
    <?php require "./menu.php"; ?>

    <main class="flex-grow-1" style="padding-top: 84px;">
        <div class="container py-4 py-lg-5">
            <div class="pb-4 mb-4 bm-hairline-bottom d-flex flex-wrap justify-content-between align-items-end gap-3">
                <div>
                    <p class="bm-eyebrow mb-1">MY WISHLIST</p>
                    <h1 class="bm-serif display-6 fw-bold mb-1">찜한 도서</h1>
                    <p class="text-muted small mb-0">관심 도서를 모아보고 바로 장바구니에 담아보세요.</p>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-light text-dark border px-3 py-2">총 <strong id="wishlist-total-count"><?php echo count($wishBooks); ?></strong>권</span>
                    <a href="./books.php" class="btn btn-outline-secondary btn-sm px-3">도서 더 둘러보기</a>
                </div>
            </div>

            <div id="wishlist-empty-box" class="card p-5 text-center bm-frosted-bar <?php echo empty($wishBooks) ? '' : 'd-none'; ?>">
                <div class="mb-3 text-muted" style="font-size: 2.2rem;"><i class="bi bi-heart"></i></div>
                <h4 class="bm-serif fw-bold mb-2">아직 찜한 도서가 없습니다</h4>
                <p class="text-muted small mb-4">도서 목록이나 상세 페이지에서 하트(♡) 버튼을 눌러 관심 도서를 저장해 보세요.</p>
                <div>
                    <a href="./books.php" class="btn btn-primary px-4">도서 목록 보러가기 &rarr;</a>
                </div>
            </div>

            <?php if (!empty($wishBooks)): ?>
                <div id="wishlist-grid" class="row g-4">
                    <?php foreach ($wishBooks as $wb):
                        $bid = (string)$wb['b_id'];
                        $stock = (int)$wb['b_unitsInStock'];
                    ?>
                        <div class="col-md-6 col-lg-4" id="wish-card-<?php echo htmlspecialchars($bid, ENT_QUOTES); ?>">
                            <div class="h-100 p-4 border bg-white d-flex flex-column book-card position-relative">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span class="badge bg-light text-secondary border"><?php echo htmlspecialchars($wb['b_category'] ?: '일반'); ?></span>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary px-2 py-1"
                                            onclick="removeWishlistItem('<?php echo htmlspecialchars($bid, ENT_QUOTES); ?>')"
                                            title="찜 해제">
                                        <i class="bi bi-heart-fill text-danger me-1"></i>해제
                                    </button>
                                </div>

                                <a href="./book.php?id=<?php echo urlencode($bid); ?>" class="mb-3 d-flex justify-content-center align-items-center text-decoration-none" style="height: 185px;">
                                    <?php if (!empty($wb['b_fileName']) && file_exists('./uploads/' . $wb['b_fileName'])): ?>
                                        <img src="./uploads/<?php echo htmlspecialchars($wb['b_fileName']); ?>" class="img-fluid rounded" style="max-height: 100%; object-fit: contain;" alt="<?php echo htmlspecialchars($wb['b_name']); ?>">
                                    <?php else: ?>
                                        <i class="bi bi-book text-muted" style="font-size: 3rem;"></i>
                                    <?php endif; ?>
                                </a>

                                <h3 class="bm-serif fs-5 fw-bold mb-1 text-truncate" title="<?php echo htmlspecialchars($wb['b_name']); ?>">
                                    <a href="./book.php?id=<?php echo urlencode($bid); ?>" class="text-dark text-decoration-none">
                                        <?php echo htmlspecialchars($wb['b_name']); ?>
                                    </a>
                                </h3>
                                <div class="small text-muted mb-3"><?php echo htmlspecialchars($wb['b_author']); ?></div>

                                <div class="d-flex justify-content-between align-items-center mt-auto mb-3 pt-2 bm-hairline-top">
                                    <span class="small text-muted">재고 <?php echo number_format($stock); ?>권</span>
                                    <strong class="fs-5 text-danger tabular-nums"><?php echo number_format((int)$wb['b_unitPrice']); ?>원</strong>
                                </div>

                                <div class="d-flex gap-2">
                                    <a href="./book.php?id=<?php echo urlencode($bid); ?>" class="btn btn-outline-secondary btn-sm flex-fill">상세 보기</a>
                                    <form action="./addCart.php" method="post" class="flex-fill m-0">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($bid, ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="quantity" value="1">
                                        <button type="submit" class="btn btn-primary btn-sm w-100" <?php echo $stock <= 0 ? 'disabled' : ''; ?>>
                                            <?php echo $stock <= 0 ? '품절' : '장바구니 담기'; ?>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script>
        const wishlistCsrfToken = <?php echo json_encode($csrfToken, JSON_UNESCAPED_UNICODE); ?>;

        async function removeWishlistItem(bookId) {
            const fd = new FormData();
            fd.append('b_id', bookId);
            fd.append('csrf_token', wishlistCsrfToken);
            try {
                const res = await fetch('./toggleWishlist.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: fd
                });
                const data = await res.json();
                if (!data.success) {
                    alert(data.message || '처리에 실패했습니다.');
                    return;
                }
                const card = document.getElementById('wish-card-' + bookId);
                if (card) card.remove();

                const cntEl = document.getElementById('wishlist-total-count');
                if (cntEl) cntEl.textContent = String(data.count ?? 0);

                const navBadge = document.getElementById('nav-wishlist-badge');
                if (navBadge) {
                    if (data.count > 0) {
                        navBadge.textContent = String(data.count);
                        navBadge.classList.remove('d-none');
                    } else {
                        navBadge.classList.add('d-none');
                    }
                }

                if ((data.count ?? 0) === 0) {
                    const emptyBox = document.getElementById('wishlist-empty-box');
                    if (emptyBox) emptyBox.classList.remove('d-none');
                }
            } catch (e) {
                alert('네트워크 오류가 발생했습니다.');
            }
        }
    </script>

    <?php require "./footer.php"; ?>
</body>
</html>
