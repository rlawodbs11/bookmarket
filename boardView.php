<?php
/**
 * ============================================================================
 * [파일 개요] boardView.php - 게시글 상세 보기 및 조회수 증가 페이지
 * ============================================================================
 * 1. 역할:
 *    - 사용자가 선택한 게시글(`num`)의 조회수(`hit`)를 1 증가시키고 상세 내용을 화면에 표시합니다.
 *    - 현재 로그인한 사용자가 작성자 본인이거나 관리자(`admin`)인 경우에만 [수정], [삭제] 버튼을 노출합니다.
 *
 * 2. 동작 흐름:
 *    - GET 파라미터 `num`을 정수형 `(int)`으로 변환하여 유효성 검증
 *    - `UPDATE board SET hit = hit + 1` 쿼리로 조회수 1 증가
 *    - 해당 게시글 레코드 조회 후 존재하지 않으면 목록으로 이동
 *    - 작성자 본인 또는 관리자 권한 여부(`$isOwner`) 판단 및 CSRF 토큰 발급 후 상세 UI 렌더링
 *
 * 3. 핵심 기술 및 교수님 시연 질문 포인트:
 *    - 작성자 본인 / 관리자 권한 검증 로직:
 *      `$isOwner = (!empty($sessionId) && ($sessionId === $board["id"] || $sessionId === "admin"));`
 *      비로그인 상태가 아니면서, 세션 ID가 글 작성자 ID와 일치하거나 최고 관리자('admin')일 때만 수정/삭제 권한 부여
 *    - CSRF(사이트 간 요청 위조) 방어: 삭제 링크에 `getCsrfToken()` 토큰을 포함하여 외부 악성 링크를 통한 강제 삭제 차단
 *    - 줄바꿈 유지 및 XSS 방어: CSS `white-space: pre-line`과 PHP `htmlspecialchars()` 조합
 * ============================================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require "./dbconn.php";

// [1단계: 게시글 번호 검증] (int) 형변환을 통해 숫자가 아닌 악의적 문자열(SQL Injection) 유입을 원천 차단합니다.
$num = isset($_GET["num"]) ? (int)$_GET["num"] : 0;
if ($num <= 0) {
    header("Location: ./boardList.php");
    exit;
}

// [2단계: 조회수 1 증가] 상세 페이지에 진입할 때마다 해당 글의 조회수(hit)를 1씩 누적합니다.
mysqli_query($conn, "UPDATE board SET hit = hit + 1 WHERE num = {$num}");

// [3단계: 게시글 상세 데이터 조회]
$sql = "SELECT * FROM board WHERE num = {$num}";
$res = mysqli_query($conn, $sql);
$board = mysqli_fetch_assoc($res);

// 삭제되었거나 존재하지 않는 게시글 번호로 접근한 경우 예외 처리
if (!$board) {
    echo "<script>alert('존재하지 않는 게시글입니다.'); location.href = './boardList.php';</script>";
    exit;
}

// [4단계: 작성자 본인 및 관리자 권한 검증 (교수님 단골 질문 포인트)]
// - 현재 로그인한 세션 ID($sessionId)가 비어있지 않고,
// - 게시글 작성자 ID($board["id"])와 일치하거나 관리자 계정("admin")인 경우에만 $isOwner를 true로 설정합니다.
$sessionId = isset($_SESSION["sessionId"]) ? $_SESSION["sessionId"] : "";
$isOwner = (!empty($sessionId) && ($sessionId === $board["id"] || $sessionId === "admin"));

// 게시글 삭제 요청 시 위조된 요청인지 검증하기 위한 CSRF 보안 토큰을 가져옵니다.
$csrfToken = getCsrfToken();
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title><?php echo htmlspecialchars($board["subject"]); ?> - BookMarket</title>
    <link href="./css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex flex-column h-100">
    <?php require "./menu.php"; ?>

    <br>

    <main>
        <div class="container py-5">
            <div class="p-5 mb-4 bg-body-tertiary rounded-3">
                <div class="container-fluid py-5">
                    <h1 class="display-5 fw-bold">게시글 보기</h1>
                    <p class="col-md-8 fs-4">Board Article</p>
                </div>
            </div>

            <div class="row justify-content-center">
                <div class="col-md-10">
                    <div class="card shadow-sm border rounded-3 p-4 bg-light mb-4">
                        <!-- 게시글 제목 출력 -->
                        <h3 class="fw-bold mb-3 border-bottom pb-3"><?php echo htmlspecialchars($board["subject"]); ?></h3>

                        <!-- 작성자 정보, 작성일, 조회수 메타데이터 영역 -->
                        <div class="d-flex justify-content-between text-muted small mb-4 pb-2 border-bottom">
                            <div>
                                <span><strong>글쓴이 :</strong> <?php echo htmlspecialchars($board["name"]); ?> (<?php echo htmlspecialchars($board["id"]); ?>)</span>
                                <span class="ms-3"><strong>작성일 :</strong> <?php echo htmlspecialchars($board["regist_day"]); ?></span>
                            </div>
                            <div>
                                <span><strong>조회수 :</strong> <?php echo $board["hit"]; ?></span>
                            </div>
                        </div>

                        <!-- 게시글 본문 영역: white-space: pre-line 스타일로 DB의 개행문자(\n)를 줄바꿈으로 자동 렌더링 -->
                        <div class="p-3 bg-white border rounded-3 min-vh-25 mb-4" style="min-height: 200px; white-space: pre-line;">
                            <?php echo htmlspecialchars($board["content"]); ?>
                        </div>

                        <!-- 하단 액션 버튼 영역 -->
                        <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                            <a href="./boardList.php" class="btn btn-secondary px-4">목록 &raquo;</a>

                            <div class="d-flex gap-2">
                                <!-- 작성자 본인($board["id"]) 또는 관리자("admin")에게만 수정/삭제 버튼을 렌더링 -->
                                <?php if ($isOwner): ?>
                                    <a href="./boardUpdate.php?num=<?php echo $board["num"]; ?>" class="btn btn-success">수정</a>
                                    <form action="./boardDelete.php" method="post" class="d-inline m-0" onsubmit="return confirm('이 게시글을 정말 삭제하시겠습니까?');">
                                        <input type="hidden" name="num" value="<?php echo (int)$board["num"]; ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES); ?>">
                                        <button type="submit" class="btn btn-danger">삭제</button>
                                    </form>
                                <?php endif; ?>
                                <a href="./boardWrite.php" class="btn btn-primary">글쓰기</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <?php require "./footer.php"; ?>


