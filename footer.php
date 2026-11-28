<?php
/**
 * ============================================================================
 * [파일 개요] footer.php - 하단 에디토리얼 푸터, AI 챗봇 및 전역 JS 로드 모듈
 * ============================================================================
 */
?>
<footer class="footer mt-auto py-4 bm-editorial-footer">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2 small">
        <div class="d-flex align-items-center gap-3">
            <span class="bm-serif fw-bold text-dark" style="letter-spacing: 0.08em;">BOOKMARKET</span>
            <span>&copy; <?php echo date('Y'); ?> Curated Editorial Bookstore</span>
        </div>
        <div class="d-flex flex-wrap gap-3">
            <a href="./books.php" class="text-muted text-decoration-none">도서 목록</a>
            <a href="./trackDelivery.php" class="text-muted text-decoration-none">배송 조회</a>
            <a href="./qnaList.php" class="text-muted text-decoration-none">Q&amp;A</a>
            <a href="./boardList.php" class="text-muted text-decoration-none">게시판</a>
        </div>
    </div>
</footer>

<?php require_once "./chatbot.php"; ?>

<script src="https://getbootstrap.com/docs/5.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="./script.js"></script>
</body>
</html>
