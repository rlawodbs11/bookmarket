<?php
/**
 * ============================================================================
 * [파일 개요] editBook.php - 관리자 전용 도서 편집 및 삭제 관리 목록 페이지
 * ============================================================================
 * 1. 역할:
 *    - 관리자(admin)가 전체 도서 목록을 한눈에 보면서 특정 도서의 정보를 '수정'하거나
 *      '삭제'할 수 있는 도서 관리 대시보드 페이지입니다.
 *    - 상단에는 전체 등록된 도서 권수(`count($listOfBooks)`)와 '+ 신규 도서 등록' 바로가기 버튼을 제공합니다.
 *
 * 2. 연동 파일:
 *    - model.php      : getAllBooks()로 전체 도서 목록 조회
 *    - addBook.php    : 신규 도서 등록 페이지로 이동
 *    - updateBook.php : 특정 도서 수정 폼 페이지로 이동 (?id=도서코드)
 *    - deleteBook.php : 특정 도서 삭제 처리 페이지로 이동 (?id=도서코드&token=CSRF토큰)
 *
 * 3. 주요 PHP/보안 개념 (교수님 질문 포인트):
 *    - 관리자 권한 체크: $_SESSION["sessionId"] !== "admin" 인 경우 비인가 접근으로 간주하여 로그인 페이지로 이동
 *    - CSRF 토큰 연동 삭제: GET 방식으로 삭제 요청을 보낼 때 외부 사이트의 악의적 링크 클릭으로 도서가 삭제되지 않도록
 *      세션에서 생성한 CSRF 토큰($csrfToken)을 함께 전달하여 검증합니다.
 * ============================================================================
 */
    // 세션 시작 및 관리자 권한 확인
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!isset($_SESSION["sessionId"]) || $_SESSION["sessionId"] !== "admin") {
        echo "<script>
            alert('도서 수정/삭제는 관리자만 이용 가능합니다.');
            location.href = './login.php';
        </script>";
        exit;
    }
    require "./model.php";
    // DB에서 전체 도서 목록 조회 및 삭제 요청 보호용 CSRF 토큰 발급
    $listOfBooks = getAllBooks();
    $csrfToken = getCsrfToken();
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>도서 편집 및 삭제 - BookMarket</title>
    <link href="./css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex flex-column h-100">
    <?php
        require "./menu.php";
    ?>

    <br>

    <main>
        <div class="container py-5">
            <div class="p-5 mb-4 bg-body-tertiary rounded-3">
                <div class="container-fluid py-5">
                    <h1 class="display-5 fw-bold text-dark">도서 편집 / 삭제</h1>
                    <p class="col-md-8 fs-4">Book Edit & Delete</p>
                </div>
            </div>

            <!-- 상단 요약 바: 총 등록 도서 수 표시 및 신규 도서 등록 버튼 -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <p class="text-secondary mb-0">총 등록된 도서: <strong><?php echo count($listOfBooks); ?></strong>권</p>
                <a href="./addBook.php" class="btn btn-primary">+ 신규 도서 등록</a>
            </div>

            <!-- 도서 관리 카드 리스트 -->
            <div class="row align-items-md-stretch">
                <?php foreach ($listOfBooks as $id => $book): ?>
                    <div class="col-md-4 mb-4">
                        <div class="h-100 p-4 border rounded-3 bg-light d-flex flex-column shadow-sm">
                            <!-- 도서 썸네일 이미지 영역 -->
                            <div class="mb-3 d-flex justify-content-center align-items-center" style="height: 180px;">
                                <?php if (!empty($book["filename"]) && file_exists("./uploads/" . $book["filename"])): ?>
                                    <img src="./uploads/<?php echo htmlspecialchars($book["filename"]); ?>" class="img-fluid rounded" style="max-height: 100%; object-fit: contain;" alt="<?php echo htmlspecialchars($book["name"]); ?>">
                                <?php else: ?>
                                    <svg xmlns="http://www.w3.org/2000/svg" width="90" height="90" fill="#adb5bd" class="bi bi-book" viewBox="0 0 16 16">
                                        <path d="M1 2.828c.885-.37 2.154-.769 3.388-.893 1.33-.134 2.458.063 3.112.752v9.746c-.935-.53-2.12-.603-3.213-.493-1.18.12-2.37.461-3.287.811V2.828zm7.5-.141c.654-.689 1.782-.886 3.112-.752 1.234.124 2.503.523 3.388.893v9.923c-.918-.35-2.107-.692-3.287-.81-1.094-.111-2.278-.039-3.213.492V2.687zM8 1.783C7.015.936 5.587.81 4.287.94c-1.514.153-3.042.672-3.994 1.105A.5.5 0 0 0 0 2.5v11a.5.5 0 0 0 .707.455c.882-.4 2.303-.881 3.68-1.02 1.409-.142 2.59.087 3.223.877a.5.5 0 0 0 .78 0c.633-.79 1.814-1.019 3.222-.877 1.378.139 2.8.62 3.681 1.02A.5.5 0 0 1 16 13.5v-11a.5.5 0 0 0-.293-.455c-.952-.433-2.48-.952-3.994-1.105C10.413.809 8.985.936 8 1.783z"/>
                                    </svg>
                                <?php endif; ?>
                            </div>

                            <h3 class="fw-bold fs-4 mb-2"><?php echo htmlspecialchars($book["name"]); ?></h3>
                            <p class="text-secondary small mb-2"><?php echo htmlspecialchars($book["author"]) . " | " . htmlspecialchars($book["releaseDate"]); ?></p>
                            <p class="text-muted small mb-2"><span class="badge bg-secondary"><?php echo htmlspecialchars($id); ?></span> | 재고: <?php echo number_format($book["unitsInStock"]); ?>권</p>
                            <p class="fw-bold text-danger fs-5 mt-auto mb-3"><?php echo number_format($book["unitPrice"]); ?>원</p>

                            <!-- 수정 및 삭제 액션 버튼 -->
                            <div class="d-flex gap-2">
                                <!-- 수정 버튼: 선택한 도서의 ID를 GET 파라미터로 updateBook.php에 전달 -->
                                <a href="./updateBook.php?id=<?php echo urlencode($id); ?>" class="btn btn-success flex-fill">수정 &raquo;</a>
                                <!-- 삭제 버튼: 실수 방지를 위해 자바스크립트 확인 함수(deleteBook) 호출 -->
                                <button type="button" class="btn btn-danger flex-fill" onclick="deleteBook('<?php echo htmlspecialchars($id, ENT_QUOTES); ?>', '<?php echo htmlspecialchars($book["name"], ENT_QUOTES); ?>')">
                                    삭제 &raquo;
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </main>

    <script>
        // 서버에서 발급한 CSRF 토큰을 자바스크립트 변수에 저장하여 삭제 요청 시 함께 전달
        const csrfToken = '<?php echo htmlspecialchars($csrfToken, ENT_QUOTES); ?>';
        function deleteBook(bookId, bookName) {
            if (typeof Swal !== "undefined") {
                Swal.fire({
                    title: '도서 삭제',
                    text: `'${bookName}' 도서를 삭제하시겠습니까?`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc3545',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: '삭제',
                    cancelButtonText: '취소'
                }).then((result) => {
                    if (result.isConfirmed) {
                        submitDeleteBookPost(bookId, csrfToken);
                    }
                });
            } else {
                if (confirm(`'${bookName}' 도서를 삭제하시겠습니까?`)) {
                    submitDeleteBookPost(bookId, csrfToken);
                }
            }
        }

        function submitDeleteBookPost(bookId, csrfToken) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = './deleteBook.php';
            [['id', bookId], ['csrf_token', csrfToken]].forEach(([k, v]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = k;
                input.value = v;
                form.appendChild(input);
            });
            document.body.appendChild(form);
            form.submit();
        }
    </script>

    <?php
        require "./footer.php";
    ?>
