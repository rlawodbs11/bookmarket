<?php
/**
 * ============================================================================
 * [파일 개요] updateBook.php - 기존 도서 정보 수정 입력 폼 페이지 (관리자 전용)
 * ============================================================================
 * 1. 역할:
 *    - 관리자가 특정 도서(?id=도서코드)의 기존 정보를 수정할 수 있도록
 *      DB에서 해당 도서 데이터를 불러와 입력 폼(input, radio, textarea)에 미리 채워 보여주는 페이지입니다.
 *    - 새 이미지를 첨부하면 기존 이미지를 교체하고, 첨부하지 않으면 기존 이미지를 그대로 유지합니다.
 *
 * 2. 연동 파일:
 *    - model.php             : getBookById($id)로 수정 대상 도서의 기존 데이터 조회
 *    - exceptionNoBookId.php : 존재하지 않는 도서코드일 경우 예외 페이지로 이동
 *    - processUpdateBook.php : 수정 폼 제출 시 실제 이미지 교체 및 DB UPDATE를 수행하는 처리 파일
 *
 * 3. 주요 PHP/HTML 개념 (교수님 질문 포인트):
 *    - readonly 속성: 도서코드(b_id)는 DB 테이블의 기본키(Primary Key)이므로 수정할 수 없도록 `readonly`로 고정하되,
 *      폼 전송(POST) 시 서버로 값은 전달되도록 합니다(참고: `disabled` 속성을 쓰면 POST로 값이 전송되지 않음).
 *    - 라디오 버튼 상태 복원: DB에 저장된 상태값($book["condition"])이 'N', 'O', 'E' 중 무엇인지 비교하여 `checked` 속성을 동적으로 출력합니다.
 * ============================================================================
 */
    // 세션 시작 및 관리자(admin) 권한 검증
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!isset($_SESSION["sessionId"]) || $_SESSION["sessionId"] !== "admin") {
        echo "<script>
            alert('도서 수정은 관리자만 이용 가능합니다.');
            location.href = './login.php';
        </script>";
        exit;
    }
    require "./model.php";

    // 수정할 도서코드(id)를 GET 파라미터에서 받아 DB 조회
    $id = isset($_GET["id"]) ? trim($_GET["id"]) : "";
    $book = getBookById($id);

    // 대상 도서가 DB에 없으면 예외 안내 페이지로 리다이렉트
    if (!$book) {
        header("Location: ./exceptionNoBookId.php?id=" . urlencode($id));
        exit;
    }
    // 폼 위조 방지를 위한 CSRF 토큰 발급
    $csrfToken = getCsrfToken();
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>도서 수정 - BookMarket</title>
    <link href="https://getbootstrap.com/docs/5.3/dist/css/bootstrap.min.css" rel="stylesheet">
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
                    <h1 class="display-5 fw-bold text-primary">도서 수정</h1>
                    <p class="col-md-8 fs-4">Book Modification</p>
                </div>
            </div>

            <div class="row justify-content-center">
                <div class="col-md-9">
                    <div class="card p-4 shadow-sm border rounded-3 bg-light">
                        <!-- 도서 수정 폼: 이미지 파일 교체를 지원하기 위해 enctype="multipart/form-data" 지정 -->
                        <form name="updateBookForm" action="./processUpdateBook.php" method="post" enctype="multipart/form-data" onsubmit="return checkUpdateBook()">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                            <div class="mb-3 row">
                                <label for="bookId" class="col-sm-2 col-form-label fw-bold">도서코드</label>
                                <div class="col-sm-10">
                                    <!-- 도서코드는 기본키(PK)이므로 수정 불가(readonly), 하지만 POST 전송 시 processUpdateBook.php로 값은 전달됨 -->
                                    <input type="text" id="bookId" name="bookId" class="form-control bg-light" value="<?php echo htmlspecialchars($id); ?>" readonly>
                                    <div class="form-text text-muted">도서코드는 고유 키이므로 수정할 수 없습니다.</div>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="name" class="col-sm-2 col-form-label fw-bold">도서명</label>
                                <div class="col-sm-10">
                                    <input type="text" id="name" name="name" class="form-control" value="<?php echo htmlspecialchars($book["name"]); ?>" required>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="unitPrice" class="col-sm-2 col-form-label fw-bold">가격</label>
                                <div class="col-sm-10">
                                    <div class="input-group">
                                        <input type="number" id="unitPrice" name="unitPrice" class="form-control" value="<?php echo $book["unitPrice"]; ?>" min="0" required>
                                        <span class="input-group-text">원</span>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="author" class="col-sm-2 col-form-label fw-bold">저자</label>
                                <div class="col-sm-10">
                                    <input type="text" id="author" name="author" class="form-control" value="<?php echo htmlspecialchars($book["author"]); ?>" required>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="releaseDate" class="col-sm-2 col-form-label fw-bold">출판일</label>
                                <div class="col-sm-10">
                                    <input type="date" id="releaseDate" name="releaseDate" class="form-control" value="<?php echo htmlspecialchars($book["releaseDate"]); ?>" required>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="category" class="col-sm-2 col-form-label fw-bold">분류</label>
                                <div class="col-sm-10">
                                    <input type="text" id="category" name="category" class="form-control" value="<?php echo htmlspecialchars($book["category"]); ?>" required>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="unitsInStock" class="col-sm-2 col-form-label fw-bold">재고 수</label>
                                <div class="col-sm-10">
                                    <div class="input-group">
                                        <input type="number" id="unitsInStock" name="unitsInStock" class="form-control" value="<?php echo $book["unitsInStock"]; ?>" min="0" required>
                                        <span class="input-group-text">권</span>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label class="col-sm-2 col-form-label fw-bold">상태</label>
                                <div class="col-sm-10 d-flex align-items-center gap-4 pt-2">
                                    <!-- 기존 도서 상태($book["condition"])와 일치하는 라디오 버튼에 checked 속성 부여 -->
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="condition" id="conditionNew" value="N" <?php echo ($book["condition"] === "N") ? "checked" : ""; ?>>
                                        <label class="form-check-label" for="conditionNew">신규도서</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="condition" id="conditionOld" value="O" <?php echo ($book["condition"] === "O") ? "checked" : ""; ?>>
                                        <label class="form-check-label" for="conditionOld">중고도서</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="condition" id="conditionEBook" value="E" <?php echo ($book["condition"] === "E") ? "checked" : ""; ?>>
                                        <label class="form-check-label" for="conditionEBook">E-Book</label>
                                    </div>
                                </div>
                            </div>

                            <!-- 도서 이미지 업로드 및 기존 등록된 이미지 표시 영역 -->
                            <div class="mb-3 row">
                                <label for="bookImage" class="col-sm-2 col-form-label fw-bold">도서 이미지</label>
                                <div class="col-sm-10">
                                    <?php if (!empty($book["filename"]) && file_exists("./uploads/" . $book["filename"])): ?>
                                        <div class="mb-2">
                                            <span class="badge bg-secondary mb-1">현재 등록된 이미지:</span><br>
                                            <img src="./uploads/<?php echo htmlspecialchars($book["filename"]); ?>" alt="현재 이미지" class="img-thumbnail" style="max-height: 120px;">
                                        </div>
                                    <?php endif; ?>
                                    <input type="file" id="bookImage" name="bookImage" class="form-control" accept="image/*" onchange="previewImage(event)">
                                    <div class="form-text text-muted">새 이미지를 선택하면 기존 이미지가 교체됩니다. (미선택 시 기존 이미지 유지)</div>
                                    <div id="imagePreviewContainer" class="mt-2" style="display: none;">
                                        <span class="badge bg-info text-dark mb-1">새로 변경할 이미지 미리보기:</span><br>
                                        <img id="imagePreview" src="#" alt="미리보기" class="img-thumbnail" style="max-height: 140px;">
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="description" class="col-sm-2 col-form-label fw-bold">상세설명</label>
                                <div class="col-sm-10">
                                    <!-- textarea는 value 속성이 아니라 여는 태그와 닫는 태그 사이에 기존 내용을 출력해야 함 -->
                                    <textarea id="description" name="description" class="form-control" rows="4" required><?php echo htmlspecialchars($book["description"]); ?></textarea>
                                </div>
                            </div>

                            <div class="mb-4 row">
                                <label for="link" class="col-sm-2 col-form-label fw-bold">외부링크</label>
                                <div class="col-sm-10">
                                    <input type="url" id="link" name="link" class="form-control" value="<?php echo htmlspecialchars($book["link"]); ?>">
                                </div>
                            </div>

                            <div class="text-center pt-3 border-top d-flex justify-content-center gap-2">
                                <button type="submit" class="btn btn-primary px-4 py-2">수정 완료</button>
                                <a href="./book.php?id=<?php echo urlencode($id); ?>" class="btn btn-secondary px-4 py-2">취소</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        // 수정 폼 제출 시 클라이언트 측 유효성 검사 함수
        function checkUpdateBook() {
            const name = document.getElementById("name");
            const unitPrice = document.getElementById("unitPrice");
            const author = document.getElementById("author");
            const description = document.getElementById("description");

            if (name.value.trim().length < 4 || name.value.trim().length > 50) {
                alert("[도서명 오류]\n도서명은 4자 이상 50자 이하로 입력해야 합니다.");
                name.focus();
                return false;
            }

            if (unitPrice.value.trim().length === 0 || parseInt(unitPrice.value) < 0) {
                alert("[가격 오류]\n가격은 0 이상의 숫자만 입력할 수 있습니다.");
                unitPrice.focus();
                return false;
            }

            if (author.value.trim().length === 0) {
                alert("[저자 오류]\n저자명을 입력해주세요.");
                author.focus();
                return false;
            }

            if (description.value.trim().length < 10) {
                alert("[상세설명 오류]\n상세설명은 최소 10자 이상 입력해야 합니다.");
                description.focus();
                return false;
            }

            return true;
        }

        // 새 이미지 파일 선택 시 FileReader로 화면에 미리보기를 렌더링하는 함수
        function previewImage(event) {
            const input = event.target;
            const previewContainer = document.getElementById('imagePreviewContainer');
            const preview = document.getElementById('imagePreview');
            
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    previewContainer.style.display = 'block';
                }
                reader.readAsDataURL(input.files[0]);
            } else {
                preview.src = '#';
                previewContainer.style.display = 'none';
            }
        }
    </script>

    <?php
        require "./footer.php";
    ?>
