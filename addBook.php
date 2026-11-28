<?php
/**
 * ============================================================================
 * [파일 개요] addBook.php - 신규 도서 등록 입력 폼 페이지 (관리자 전용)
 * ============================================================================
 * 1. 역할:
 *    - 관리자(admin)가 새로운 도서 정보(도서코드, 도서명, 가격, 저자, 출판일, 분류, 재고, 상태, 표지 이미지, 상세설명 등)를
 *      입력하여 서버에 제출(POST)하는 화면입니다.
 *    - 폼 전송 전에 자바스크립트(checkAddBook)를 통해 클라이언트 측 입력값 유효성 검사를 수행하고,
 *      FileReader API를 활용한 업로드 이미지 실시간 미리보기 기능을 제공합니다.
 *
 * 2. 연동 파일:
 *    - dbconn.php         : DB 연결 및 CSRF 토큰 생성 함수(getCsrfToken) 로드
 *    - processAddBook.php : 본 페이지의 form 데이터를 POST 방식으로 전달받아 실제 파일 업로드 및 DB INSERT 수행
 *    - login.php          : 관리자가 아닐 경우 접근을 차단하고 로그인 페이지로 이동
 *
 * 3. 주요 PHP/JS 개념 (교수님 질문 포인트):
 *    - 관리자 권한 체크: $_SESSION["sessionId"] !== "admin" 일 때 접근 즉시 차단
 *    - enctype="multipart/form-data": <input type="file">을 통해 이미지 등 바이너리 파일을 서버로 업로드할 때 반드시 지정해야 하는 인코딩 속성
 *    - 정규표현식(RegExp) 유효성 검사: 도서코드는 /^ISBN[0-9]{4,12}$/ 패턴으로 검사하여 형식 강제
 *    - HTML5 FileReader: 서버에 업로드하기 전에 브라우저 메모리에서 선택한 이미지 파일을 읽어 미리보기 제공
 * ============================================================================
 */
    // 세션이 시작되지 않았다면 세션을 시작하여 로그인 정보 확인
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    // [관리자 권한 검증] 비로그인 상태이거나 세션 아이디가 'admin'이 아니면 경고창 출력 후 로그인 페이지로 강제 이동
    if (!isset($_SESSION["sessionId"]) || $_SESSION["sessionId"] !== "admin") {
        echo "<script>
            alert('도서 등록은 관리자만 이용 가능합니다.');
            location.href = './login.php';
        </script>";
        exit;
    }
    require_once "./dbconn.php";
    // 폼 위조 전송(CSRF) 공격 방어를 위한 일회성/세션 보안 토큰 생성
    $csrfToken = getCsrfToken();
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>도서 등록 - BookMarket</title>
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
                    <h1 class="display-5 fw-bold">도서 등록</h1>
                    <p class="col-md-8 fs-4">Book Addition</p>
                </div>
            </div>

            <div class="row justify-content-center">
                <div class="col-md-9">
                    <div class="card p-4 shadow-sm border rounded-3 bg-light">
                        <!-- 
                            [중요 포인트]
                            1. method="post": 대용량 텍스트 및 파일 데이터를 본문(Body)에 담아 전송
                            2. enctype="multipart/form-data": 이미지 파일($_FILES) 업로드를 위한 필수 속성
                            3. onsubmit="return checkAddBook()": checkAddBook()이 false를 반환하면 폼 제출(submit)이 중단됨
                        -->
                        <form name="newBook" action="./processAddBook.php" method="post" enctype="multipart/form-data" onsubmit="return checkAddBook()">
                            <!-- 서버에서 검증할 CSRF 보안 토큰을 숨김 필드(hidden)로 전송 -->
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                            <div class="mb-3 row">
                                <label for="bookId" class="col-sm-2 col-form-label fw-bold">도서코드</label>
                                <div class="col-sm-10">
                                    <input type="text" id="bookId" name="bookId" class="form-control" placeholder="예: ISBN1237 (ISBN + 숫자 4~12자리)">
                                    <div class="form-text text-muted">ISBN과 숫자를 조합하여 8~16자 이내로 입력하세요. (첫 글자는 반드시 ISBN으로 시작)</div>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="name" class="col-sm-2 col-form-label fw-bold">도서명</label>
                                <div class="col-sm-10">
                                    <input type="text" id="name" name="name" class="form-control" placeholder="도서명을 입력하세요 (4~50자)">
                                    <div class="form-text text-muted">최소 4자에서 50자까지 입력하세요.</div>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="unitPrice" class="col-sm-2 col-form-label fw-bold">가격</label>
                                <div class="col-sm-10">
                                    <div class="input-group">
                                        <input type="text" id="unitPrice" name="unitPrice" class="form-control" placeholder="숫자만 입력 (예: 25000)">
                                        <span class="input-group-text">원</span>
                                    </div>
                                    <div class="form-text text-muted">0원 이상의 숫자만 입력 가능합니다.</div>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="author" class="col-sm-2 col-form-label fw-bold">저자</label>
                                <div class="col-sm-10">
                                    <input type="text" id="author" name="author" class="form-control" placeholder="저자명을 입력하세요">
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="releaseDate" class="col-sm-2 col-form-label fw-bold">출판일</label>
                                <div class="col-sm-10">
                                    <!-- 기본값으로 오늘 날짜(date('Y-m-d'))를 자동 세팅 -->
                                    <input type="date" id="releaseDate" name="releaseDate" class="form-control" value="<?php echo date('Y-m-d'); ?>">
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="category" class="col-sm-2 col-form-label fw-bold">분류</label>
                                <div class="col-sm-10">
                                    <input type="text" id="category" name="category" class="form-control" placeholder="예: IT모바일, 소설, 인문 등">
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="unitsInStock" class="col-sm-2 col-form-label fw-bold">재고 수</label>
                                <div class="col-sm-10">
                                    <div class="input-group">
                                        <input type="text" id="unitsInStock" name="unitsInStock" class="form-control" value="100">
                                        <span class="input-group-text">권</span>
                                    </div>
                                    <div class="form-text text-muted">0 이상의 숫자만 입력 가능합니다.</div>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label class="col-sm-2 col-form-label fw-bold">상태</label>
                                <div class="col-sm-10 d-flex align-items-center gap-4 pt-2">
                                    <!-- 도서 상태 라디오 버튼: N(신규도서), O(중고도서), E(E-Book) -->
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="condition" id="conditionNew" value="N" checked>
                                        <label class="form-check-label" for="conditionNew">신규도서</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="condition" id="conditionOld" value="O">
                                        <label class="form-check-label" for="conditionOld">중고도서</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="condition" id="conditionEBook" value="E">
                                        <label class="form-check-label" for="conditionEBook">E-Book</label>
                                    </div>
                                </div>
                            </div>

                            <!-- 도서 이미지 업로드 필드: 파일 선택 시 onchange 이벤트로 previewImage() 실행 -->
                            <div class="mb-3 row">
                                <label for="bookImage" class="col-sm-2 col-form-label fw-bold">도서 이미지</label>
                                <div class="col-sm-10">
                                    <input type="file" id="bookImage" name="bookImage" class="form-control" accept="image/*" onchange="previewImage(event)">
                                    <div class="form-text text-muted">jpg, jpeg, png, gif, webp 형식의 이미지 파일 (최대 5MB)</div>
                                    <div id="imagePreviewContainer" class="mt-2" style="display: none;">
                                        <img id="imagePreview" src="#" alt="미리보기" class="img-thumbnail" style="max-height: 180px;">
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3 row">
                                <label for="description" class="col-sm-2 col-form-label fw-bold">상세설명</label>
                                <div class="col-sm-10">
                                    <textarea id="description" name="description" class="form-control" rows="4" placeholder="도서에 대한 상세 설명을 최소 10자 이상 작성하세요"></textarea>
                                    <div class="form-text text-muted">최소 10자 이상 입력하세요.</div>
                                </div>
                            </div>

                            <div class="mb-4 row">
                                <label for="link" class="col-sm-2 col-form-label fw-bold">외부링크</label>
                                <div class="col-sm-10">
                                    <input type="url" id="link" name="link" class="form-control" placeholder="예: https://www.yes24.com/Product/Goods/...">
                                </div>
                            </div>

                            <div class="text-center pt-3 border-top">
                                <button type="submit" class="btn btn-primary px-4 py-2 me-2">도서 등록</button>
                                <a href="./books.php" class="btn btn-secondary px-4 py-2">취소</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        /**
         * [도서 등록 클라이언트 측 유효성 검사 함수]
         * 폼 제출(submit) 직전에 호출되며, 각 입력 항목의 형식과 길이를 검사합니다.
         * 조건에 맞지 않으면 경고창을 띄우고 해당 입력창으로 포커스(focus)를 이동시킨 뒤 false를 반환하여 전송을 막습니다.
         */
        function checkAddBook() {
            const bookId = document.getElementById("bookId");
            const name = document.getElementById("name");
            const unitPrice = document.getElementById("unitPrice");
            const author = document.getElementById("author");
            const unitsInStock = document.getElementById("unitsInStock");
            const description = document.getElementById("description");
            const bookImage = document.getElementById("bookImage");

            // 1. 도서코드 검사: 반드시 'ISBN'으로 시작하고 뒤에 숫자 4~12자리가 오는 정규표현식 검사
            const regExpBookId = /^ISBN[0-9]{4,12}$/;
            if (!regExpBookId.test(bookId.value.trim())) {
                showAlert("[도서코드 오류]\nISBN과 숫자를 조합하여 8~16자까지 입력하세요.\n(예: ISBN1234)", () => {
                    bookId.focus();
                    bookId.select();
                });
                return false;
            }

            // 2. 도서명 검사: 최소 4자 이상, 최대 50자 이하
            if (name.value.trim().length < 4 || name.value.trim().length > 50) {
                showAlert("[도서명 오류]\n도서명은 4자 이상 50자 이하로 입력해야 합니다.", () => {
                    name.focus();
                    name.select();
                });
                return false;
            }

            // 3. 가격 검사: 0 이상의 정수(숫자만)로 구성되어 있는지 정규표현식(/^[0-9]+$/)으로 확인
            const regExpPrice = /^[0-9]+$/;
            if (unitPrice.value.trim().length === 0 || !regExpPrice.test(unitPrice.value.trim())) {
                showAlert("[가격 오류]\n가격은 0 이상의 숫자만 입력해야 합니다.", () => {
                    unitPrice.focus();
                    unitPrice.select();
                });
                return false;
            }

            // 4. 저자 검사: 빈칸 여부 확인
            if (author.value.trim().length === 0) {
                showAlert("[저자 오류]\n저자명을 입력해주세요.", () => {
                    author.focus();
                });
                return false;
            }

            // 5. 재고 수 검사: 숫자 여부 확인
            if (unitsInStock.value.trim().length === 0 || !regExpPrice.test(unitsInStock.value.trim())) {
                showAlert("[재고 수 오류]\n재고 수는 0 이상의 숫자만 입력해야 합니다.", () => {
                    unitsInStock.focus();
                    unitsInStock.select();
                });
                return false;
            }

            // 6. 상세설명 검사: 최소 10자 이상 입력 강제
            if (description.value.trim().length < 10) {
                showAlert("[상세설명 오류]\n상세설명은 최소 10자 이상 입력해야 합니다.", () => {
                    description.focus();
                });
                return false;
            }

            // 7. 이미지 파일 유효성 검사 (사용자가 파일을 선택한 경우에만 확장자 및 5MB 용량 제한 확인)
            if (bookImage.files && bookImage.files.length > 0) {
                const file = bookImage.files[0];
                const validExtensions = ["jpg", "jpeg", "png", "gif", "webp"];
                const fileExt = file.name.split('.').pop().toLowerCase();

                if (!validExtensions.includes(fileExt)) {
                    showAlert("[이미지 파일 오류]\njpg, jpeg, png, gif, webp 형식의 이미지 파일만 업로드할 수 있습니다.", () => {
                        bookImage.value = "";
                        document.getElementById('imagePreviewContainer').style.display = 'none';
                    });
                    return false;
                }

                // 5MB(5 * 1024 * 1024 바이트) 용량 제한 검사
                const maxSize = 5 * 1024 * 1024;
                if (file.size > maxSize) {
                    showAlert("[이미지 용량 초과]\n이미지 파일의 크기는 5MB 이하이어야 합니다.", () => {
                        bookImage.value = "";
                        document.getElementById('imagePreviewContainer').style.display = 'none';
                    });
                    return false;
                }
            }

            // 모든 유효성 검사를 통과하면 true를 반환하여 processAddBook.php로 폼 전송 진행
            return true;
        }

        // SweetAlert2 또는 기본 alert()을 호출하는 공통 알림창 헬퍼 함수
        function showAlert(message, callback) {
            if (typeof Swal !== "undefined") {
                Swal.fire({
                    title: '입력 확인',
                    html: message.replace(/\n/g, '<br>'),
                    icon: 'warning',
                    confirmButtonText: '확인'
                }).then(() => {
                    if (callback) callback();
                });
            } else {
                alert(message);
                if (callback) callback();
            }
        }

        // FileReader 객체를 이용해 사용자가 선택한 로컬 이미지 파일을 Base64 Data URL로 읽어와 화면에 즉시 미리보기 표시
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
