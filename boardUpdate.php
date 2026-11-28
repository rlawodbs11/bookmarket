<?php
/**
 * ============================================================================
 * [파일 개요] boardUpdate.php - 게시글 수정 입력 폼 페이지
 * ============================================================================
 * 1. 역할:
 *    - 기존에 작성된 게시글 데이터를 DB에서 불러와 폼에 채워 넣고 수정할 수 있는 UI를 제공합니다.
 *
 * 2. 동작 흐름:
 *    - GET 파라미터 `num`을 수신하여 대상 게시글을 DB에서 조회
 *    - 현재 로그인한 사용자(`$_SESSION["sessionId"]`)가 작성자 본인이거나 관리자(`admin`)인지 권한 검증
 *    - 권한이 확인되면 기존 제목(`subject`)과 내용(`content`)을 폼에 바인딩하여 출력
 *    - 수정 완료 버튼 클릭 시 `processBoardUpdate.php`로 POST 전송 (글 번호 `num`은 hidden 필드로 전달)
 *
 * 3. 핵심 기술 및 교수님 시연 질문 포인트:
 *    - URL 직접 접근을 통한 권한 우회 방어:
 *      `boardView.php`에서 수정 버튼을 숨기더라도 악의적인 사용자가 `boardUpdate.php?num=3`처럼
 *      URL로 직접 접근할 수 있으므로, 페이지 상단에서 반드시 작성자 본인/관리자 여부를 재검증합니다.
 * ============================================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require "./dbconn.php";

// [1단계: 게시글 번호 파라미터 검증]
$num = isset($_GET["num"]) ? (int)$_GET["num"] : 0;
if ($num <= 0) {
    header("Location: ./boardList.php");
    exit;
}

// [2단계: 수정 대상 게시글 조회]
$sql = "SELECT * FROM board WHERE num = {$num}";
$res = mysqli_query($conn, $sql);
$board = mysqli_fetch_assoc($res);

if (!$board) {
    echo "<script>alert('존재하지 않는 게시글입니다.'); location.href = './boardList.php';</script>";
    exit;
}

// [3단계: 작성자 본인 및 관리자 권한 검증]
// 비로그인 상태이거나, 로그인한 ID가 작성자 ID($board["id"])도 아니고 관리자("admin")도 아니면 접근을 차단합니다.
$sessionId = $_SESSION["sessionId"] ?? "";
if (empty($sessionId) || ($sessionId !== $board["id"] && $sessionId !== "admin")) {
    echo "<script>alert('게시글을 수정할 권한이 없습니다.'); location.href = './boardView.php?num={$num}';</script>";
    exit;
}
$csrfToken = getCsrfToken();
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>게시글 수정 - BookMarket</title>
    <link href="https://getbootstrap.com/docs/5.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex flex-column h-100">
    <?php require "./menu.php"; ?>

    <br>

    <main>
        <div class="container py-5">
            <div class="p-5 mb-4 bg-body-tertiary rounded-3">
                <div class="container-fluid py-5">
                    <h1 class="display-5 fw-bold text-success">게시글 수정</h1>
                    <p class="col-md-8 fs-4">Edit Article</p>
                </div>
            </div>

            <div class="row justify-content-center">
                <div class="col-md-9">
                    <div class="card p-4 shadow-sm border rounded-3 bg-light">
                        <!-- 게시글 수정 폼: processBoardUpdate.php로 POST 전송 -->
                        <form name="updateBoard" action="./processBoardUpdate.php" method="post">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                            <!-- 어떤 게시글을 수정할지 식별하기 위해 글 번호(num)를 hidden 타입으로 전송 -->
                            <input type="hidden" name="num" value="<?php echo $board["num"]; ?>">

                            <!-- 작성자 이름 (수정 불가: readonly) -->
                            <div class="mb-3 row">
                                <label class="col-sm-2 col-form-label fw-bold">글쓴이</label>
                                <div class="col-sm-10">
                                    <input type="text" class="form-control bg-light" value="<?php echo htmlspecialchars($board["name"]); ?>" readonly>
                                </div>
                            </div>

                            <!-- 기존 제목을 value 속성에 바인딩 -->
                            <div class="mb-3 row">
                                <label for="subject" class="col-sm-2 col-form-label fw-bold">제목</label>
                                <div class="col-sm-10">
                                    <input type="text" id="subject" name="subject" class="form-control" value="<?php echo htmlspecialchars($board["subject"]); ?>" required>
                                </div>
                            </div>

                            <!-- 기존 본문 내용을 textarea 태그 내부에 바인딩 -->
                            <div class="mb-4 row">
                                <label for="content" class="col-sm-2 col-form-label fw-bold">내용</label>
                                <div class="col-sm-10">
                                    <textarea id="content" name="content" class="form-control" rows="8" required><?php echo htmlspecialchars($board["content"]); ?></textarea>
                                </div>
                            </div>

                            <!-- 수정 완료 및 취소(상세 보기로 복귀) 버튼 -->
                            <div class="text-center pt-3 border-top d-flex justify-content-center gap-2">
                                <button type="submit" class="btn btn-success px-4 py-2">수정 완료</button>
                                <a href="./boardView.php?num=<?php echo $board["num"]; ?>" class="btn btn-secondary px-4 py-2">취소</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <?php require "./footer.php"; ?>


