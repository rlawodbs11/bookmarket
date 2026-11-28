<?php
/**
 * ============================================================================
 * [파일 개요] boardWrite.php - 고객 게시판 신규 게시글 작성 폼 페이지
 * ============================================================================
 * 1. 역할:
 *    - 로그인한 회원이 새로운 게시글(제목, 내용)을 작성할 수 있는 입력 폼 UI를 제공합니다.
 *
 * 2. 동작 흐름:
 *    - 세션 시작 후 `$_SESSION["sessionId"]` 존재 여부를 확인하여 비로그인 접근을 차단합니다.
 *    - 세션에 저장된 회원 아이디(`sessionId`)와 이름(`sessionName`)을 글쓴이 필드에 읽기 전용(readonly)으로 자동 표시합니다.
 *    - 폼 제출 시 클라이언트 측 JavaScript(`checkBoardForm()`)로 공백 입력을 1차 검증한 뒤 `processBoardWrite.php`로 POST 전송합니다.
 *
 * 3. 핵심 기술 및 교수님 시연 질문 포인트:
 *    - 세션 기반 접근 제어(Authentication): 비로그인 사용자가 URL을 직접 입력해 접근하더라도 로그인 페이지로 강제 이동
 *    - 클라이언트/서버 이중 유효성 검사: HTML5 `required` + JS `trim()` 검증 + 서버 측 `processBoardWrite.php` 검증
 *    - 작성자 위변조 방지: 글쓴이 정보는 폼 입력값을 신뢰하지 않고 서버 세션값을 그대로 사용
 * ============================================================================
 */

// 세션이 시작되지 않은 경우 세션을 활성화합니다.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// [로그인 필수 검사] 비로그인 사용자는 게시글을 작성할 수 없으므로 경고창 출력 후 로그인 페이지로 이동시킵니다.
if (!isset($_SESSION["sessionId"])) {
    echo "<script>
        alert('게시글을 작성하려면 로그인이 필요합니다.');
        location.href = './login.php';
    </script>";
    exit;
}

require_once "./dbconn.php";
$csrfToken = getCsrfToken();

// 현재 로그인한 사용자의 아이디와 이름을 세션에서 가져옵니다. (이름이 없으면 아이디로 대체: Null 병합 연산자 ??)
$sessionId = $_SESSION["sessionId"];
$sessionName = $_SESSION["sessionName"] ?? $sessionId;
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>게시글 작성 - BookMarket</title>
    <link href="https://getbootstrap.com/docs/5.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex flex-column h-100">
    <!-- 상단 네비게이션 메뉴 로드 -->
    <?php require "./menu.php"; ?>

    <br>

    <main>
        <div class="container py-5">
            <!-- 페이지 타이틀 배너 -->
            <div class="p-5 mb-4 bg-body-tertiary rounded-3">
                <div class="container-fluid py-5">
                    <h1 class="display-5 fw-bold">게시글 작성</h1>
                    <p class="col-md-8 fs-4">Write Article</p>
                </div>
            </div>

            <div class="row justify-content-center">
                <div class="col-md-9">
                    <div class="card p-4 shadow-sm border rounded-3 bg-light">
                        <!-- 게시글 작성 폼: POST 방식으로 processBoardWrite.php에 전송하며, 제출 전 checkBoardForm() 실행 -->
                        <form name="newBoard" action="./processBoardWrite.php" method="post" onsubmit="return checkBoardForm()">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                            <!-- 글쓴이 표시 영역 (수정 불가능하도록 readonly 속성 부여) -->
                            <div class="mb-3 row">
                                <label class="col-sm-2 col-form-label fw-bold">글쓴이</label>
                                <div class="col-sm-10">
                                    <input type="text" class="form-control bg-light" value="<?php echo htmlspecialchars($sessionName); ?> (<?php echo htmlspecialchars($sessionId); ?>)" readonly>
                                </div>
                            </div>

                            <!-- 게시글 제목 입력 필드 -->
                            <div class="mb-3 row">
                                <label for="subject" class="col-sm-2 col-form-label fw-bold">제목</label>
                                <div class="col-sm-10">
                                    <input type="text" id="subject" name="subject" class="form-control" placeholder="게시글 제목을 입력하세요" required autofocus>
                                </div>
                            </div>

                            <!-- 게시글 본문 내용 입력 필드 -->
                            <div class="mb-4 row">
                                <label for="content" class="col-sm-2 col-form-label fw-bold">내용</label>
                                <div class="col-sm-10">
                                    <textarea id="content" name="content" class="form-control" rows="8" placeholder="게시글 내용을 자유롭게 작성하세요" required></textarea>
                                </div>
                            </div>

                            <!-- 하단 등록 및 취소 버튼 영역 -->
                            <div class="text-center pt-3 border-top d-flex justify-content-center gap-2">
                                <button type="submit" class="btn btn-primary px-4 py-2">등록하기</button>
                                <a href="./boardList.php" class="btn btn-secondary px-4 py-2">취소</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- 클라이언트 측 폼 유효성 검증 스크립트 (공백만 입력한 경우 방지) -->
    <script>
        function checkBoardForm() {
            const subject = document.getElementById("subject");
            const content = document.getElementById("content");
            // 제목의 앞뒤 공백을 제거한 길이가 0이면 제출 차단
            if (subject.value.trim().length === 0) {
                alert("제목을 입력하세요.");
                subject.focus();
                return false;
            }
            // 내용의 앞뒤 공백을 제거한 길이가 0이면 제출 차단
            if (content.value.trim().length === 0) {
                alert("내용을 입력하세요.");
                content.focus();
                return false;
            }
            return true;
        }
    </script>

    <?php require "./footer.php"; ?>


