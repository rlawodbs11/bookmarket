<?php
/**
 * ============================================================================
 * [파일 개요] exceptionNoBookId.php - 도서코드(ID) 미존재 예외 처리 안내 페이지
 * ============================================================================
 * 1. 역할:
 *    - 사용자가 주소창에 존재하지 않는 도서코드(?id=...)를 직접 입력하거나,
 *      이미 삭제된 도서의 상세/수정/삭제 페이지에 접근했을 때 보여줄 사용자 친화적인 오류 안내 페이지입니다.
 *    - 어떤 도서코드로 잘못된 요청이 들어왔는지 화면에 표시하고, 도서 목록이나 홈으로 돌아갈 수 있는 버튼을 제공합니다.
 *
 * 2. 연동 파일:
 *    - book.php, updateBook.php, deleteBook.php : `getBookById($id)` 결과가 null(없음)일 때 이 페이지로 리다이렉트
 *    - books.php, welcome.php                   : 사용자가 정상적인 페이지로 복귀할 수 있도록 연결
 *
 * 3. 주요 PHP 개념 (교수님 질문 포인트):
 *    - 예외 처리 흐름: DB 조회 결과가 없을 때 빈 화면이나 PHP 에러를 그대로 노출하지 않고,
 *      `header("Location: ./exceptionNoBookId.php?id=...")`를 통해 전용 예외 페이지로 안내하여 웹 애플리케이션의 완성도와 보안을 높입니다.
 * ============================================================================
 */
    // 잘못 요청된 도서코드(id)를 GET 파라미터에서 가져옴
    $id = isset($_GET["id"]) ? trim($_GET["id"]) : "";
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>도서 오류 - BookMarket</title>
    <link href="https://getbootstrap.com/docs/5.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex flex-column h-100">
    <?php
        require "./menu.php";
    ?>

    <br>

    <main>
        <div class="container py-5">
            <!-- 상단 오류 배너 영역 -->
            <div class="p-5 mb-4 bg-body-tertiary rounded-3">
                <div class="container-fluid py-5">
                    <h1 class="display-5 fw-bold text-danger">오류 발생</h1>
                    <p class="col-md-8 fs-4">Exception Error</p>
                </div>
            </div>

            <!-- 오류 상세 안내 카드 -->
            <div class="card p-5 text-center bg-light border shadow-sm">
                <div class="my-4">
                    <!-- 경고 삼각형 아이콘 (SVG) -->
                    <svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" fill="#dc3545" class="bi bi-exclamation-triangle mb-4" viewBox="0 0 16 16">
                        <path d="M7.938 2.016a.13.13 0 0 1 .125 0l6.857 11.656c.028.048.028.109 0 .157A.13.13 0 0 1 14.79 14H1.21a.13.13 0 0 1-.122-.171L7.945 2.016a.13.13 0 0 1-.007 0zm.812-.99A1.875 1.875 0 0 0 7.125.875L.268 12.531A1.875 1.875 0 0 0 1.88 15.25h12.24a1.875 1.875 0 0 0 1.612-2.719L8.875 1.026a1.875 1.875 0 0 0-.125 0z"/>
                        <path d="M7.002 11a1 1 0 1 1 2 0 1 1 0 0 1-2 0zM7.1 4.995a.905.905 0 1 1 1.8 0l-.35 3.507a.552.552 0 0 1-1.1 0z"/>
                    </svg>

                    <h3 class="fw-bold text-danger mb-3">해당 도서를 찾을 수 없습니다.</h3>
                    <!-- 사용자가 요청했던 잘못된 도서코드가 있다면 XSS 방지 처리(htmlspecialchars) 후 출력 -->
                    <?php if (!empty($id)): ?>
                        <p class="fs-5 text-secondary">
                            요청하신 도서코드: <strong class="badge bg-secondary fs-6"><?php echo htmlspecialchars($id); ?></strong>
                        </p>
                    <?php endif; ?>
                    <p class="text-muted mb-4">
                        존재하지 않거나 삭제된 도서입니다. 도서 목록에서 다시 확인해주세요.
                    </p>

                    <!-- 복귀 네비게이션 버튼 -->
                    <div class="d-flex justify-content-center gap-2">
                        <a href="./books.php" class="btn btn-primary px-4 py-2">도서 목록으로 이동 &raquo;</a>
                        <a href="./welcome.php" class="btn btn-secondary px-4 py-2">홈으로 이동</a>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <?php
        require "./footer.php";
    ?>
