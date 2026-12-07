<?php
/**
 * ============================================================================
 * [파일 개요] qnaView.php - Q&A 상세 열람 및 관리자 답변 작성/수정 페이지
 * ============================================================================
 * 1. 역할:
 *    - 특정 Q&A의 질문 상세 본문과 관리자 답변을 열람할 수 있는 화면입니다.
 *    - 최고 관리자(`admin`)로 로그인한 경우 이 화면에서 바로 답변을 작성하거나 수정할 수 있습니다.
 *
 * 2. 연동 파일:
 *    - qnaList.php            : 목록으로 복귀
 *    - processQnaAnswer.php   : 관리자 답변 등록/수정 처리
 *    - qnaDelete.php          : 질문 삭제 처리 (작성자 또는 관리자 전용)
 *    - book.php               : 관련 도서가 있을 경우 해당 도서 상세 페이지 이동
 *
 * 3. 핵심 보안 포인트:
 *    - [비밀글 열람 권한 검증]: `is_secret === 'Y'`인 경우 작성자 본인과 관리자만 열람 가능
 *    - [XSS 방어]: 질문/답변 본문 출력 시 `htmlspecialchars()` 후 `nl2br()` 처리
 *    - [CSRF 방어]: 관리자 답변 등록 및 삭제 시 CSRF 토큰 검증
 * ============================================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "./dbconn.php";
require_once "./visitorLog.php";

$sessionId = $_SESSION["sessionId"] ?? "";
$sessionName = $_SESSION["sessionName"] ?? "";
$isAdmin = ($sessionId === "admin");

$qId = isset($_GET["q_id"]) ? (int)$_GET["q_id"] : 0;
if ($qId <= 0) {
    echo "<script>alert('유효하지 않은 문의 번호입니다.'); location.href='./qnaList.php';</script>";
    exit;
}

// Q&A 조회 (Prepared Statement)
$stmt = mysqli_prepare($conn, "SELECT * FROM qna WHERE q_id = ?");
mysqli_stmt_bind_param($stmt, "i", $qId);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$qna = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);

if (!$qna) {
    echo "<script>alert('존재하지 않거나 이미 삭제된 문의입니다.'); location.href='./qnaList.php';</script>";
    exit;
}

// 비밀글 열람 권한 검증
$isSecret = ($qna['is_secret'] === 'Y');
$isAuthor = (!empty($sessionId) && $sessionId === $qna['id']);
if ($isSecret && !$isAdmin && !$isAuthor) {
    echo "<script>alert('비밀글로 보호된 문의는 작성자와 관리자만 확인할 수 있습니다.'); location.href='./qnaList.php';</script>";
    exit;
}

// 관련 도서의 추가 정보(가격, 표지 등)가 있다면 조회
$bookInfo = null;
if (!empty($qna['b_id'])) {
    $bStmt = mysqli_prepare($conn, "SELECT b_id, b_name, b_author, b_unitPrice, b_fileName FROM book WHERE b_id = ?");
    mysqli_stmt_bind_param($bStmt, "s", $qna['b_id']);
    mysqli_stmt_execute($bStmt);
    $bRes = mysqli_stmt_get_result($bStmt);
    if ($bRow = mysqli_fetch_assoc($bRes)) {
        $bookInfo = $bRow;
    }
    mysqli_stmt_close($bStmt);
}

$csrfToken = getCsrfToken();
?>
<!doctype html>
<html lang="ko" class="h-100">
<head>
    <meta charset="utf-8">
    <title><?php echo htmlspecialchars($qna['title']); ?> - Q&amp;A - BookMarket</title>
    <link href="./css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        .qna-box {
            background: #ffffff;
            border-radius: 14px;
            box-shadow: none;
            border: 1px solid #DDD7CC;
        }
        .qna-answer-box {
            background: #FAF8F4;
            border-left: 3px solid #D94E28;
            border-radius: 12px;
        }
    </style>
</head>
<body class="d-flex flex-column h-100">
    <?php require "./menu.php"; ?>
    <br>

    <main class="flex-shrink-0">
        <div class="container py-5">
            <div class="row justify-content-center">
                <div class="col-lg-9">
                    <!-- 브레드크럼 -->
                    <nav aria-label="breadcrumb" class="mb-3">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="./welcome.php">Home</a></li>
                            <li class="breadcrumb-item"><a href="./qnaList.php">Q&amp;A 목록</a></li>
                            <li class="breadcrumb-item active" aria-current="page">문의 상세</li>
                        </ol>
                    </nav>

                    <!-- 질문 본체 카드 -->
                    <div class="qna-box p-4 p-md-5 mb-4">
                        <!-- 질문 헤더 메타정보 -->
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pb-3 mb-3 border-bottom">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge bg-secondary">#<?php echo (int)$qna['q_id']; ?></span>
                                <?php if ($qna['status'] === '답변완료'): ?>
                                    <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>답변완료</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark"><i class="bi bi-clock me-1"></i>답변대기</span>
                                <?php endif; ?>

                                <?php if ($isSecret): ?>
                                    <span class="badge bg-dark"><i class="bi bi-lock-fill me-1"></i>비밀글</span>
                                <?php endif; ?>
                            </div>
                            <div class="text-muted small">
                                <span><i class="bi bi-calendar3 me-1"></i>등록일: <?php echo htmlspecialchars($qna['regist_day']); ?></span>
                            </div>
                        </div>

                        <!-- 관련 도서 카드 (있을 경우) -->
                        <?php if ($bookInfo): ?>
                            <div class="card mb-4 border-info-subtle bg-info-subtle shadow-sm">
                                <div class="card-body p-3 d-flex align-items-center justify-content-between flex-wrap gap-3">
                                    <div class="d-flex align-items-center gap-3">
                                        <?php if (!empty($bookInfo['b_fileName']) && file_exists('./uploads/' . $bookInfo['b_fileName'])): ?>
                                            <img src="./uploads/<?php echo htmlspecialchars($bookInfo['b_fileName']); ?>" alt="표지" class="rounded border" style="width: 45px; height: 60px; object-fit: cover;">
                                        <?php else: ?>
                                            <div class="bg-white rounded border d-flex align-items-center justify-content-center" style="width: 45px; height: 60px;">
                                                <i class="bi bi-book text-secondary fs-4"></i>
                                            </div>
                                        <?php endif; ?>
                                        <div>
                                            <span class="badge bg-primary mb-1">문의 대상 도서</span>
                                            <h6 class="fw-bold mb-0 text-dark"><?php echo htmlspecialchars($bookInfo['b_name']); ?></h6>
                                            <small class="text-muted">저자: <?php echo htmlspecialchars($bookInfo['b_author']); ?> &middot; ₩<?php echo number_format($bookInfo['b_unitPrice']); ?></small>
                                        </div>
                                    </div>
                                    <a href="./book.php?id=<?php echo urlencode($bookInfo['b_id']); ?>" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-arrow-up-right me-1"></i> 도서 상세 보기
                                    </a>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- 문의 제목 -->
                        <h3 class="fw-bold text-dark mb-3">
                            <span class="badge bg-primary me-2" style="font-size: 1rem; vertical-align: middle;">Q</span>
                            <?php echo htmlspecialchars($qna['title']); ?>
                        </h3>

                        <!-- 작성자 정보 -->
                        <div class="d-flex align-items-center gap-2 mb-4 text-muted small">
                            <i class="bi bi-person-circle fs-5 text-secondary"></i>
                            <span class="fw-bold text-dark"><?php echo htmlspecialchars($qna['name']); ?></span>
                            <span>(<?php echo htmlspecialchars($qna['id']); ?>)</span>
                        </div>

                        <!-- 질문 본문 내용 -->
                        <div class="p-3 bg-light rounded-3 mb-4 text-dark" style="font-size: 1.05rem; line-height: 1.7; min-height: 120px;">
                            <?php echo nl2br(htmlspecialchars($qna['content'])); ?>
                        </div>

                        <!-- ==================================================== -->
                        <!-- 관리자 답변 영역 -->
                        <!-- ==================================================== -->
                        <?php if (!empty($qna['answer'])): ?>
                            <div class="qna-answer-box p-4 mt-4 shadow-sm">
                                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge bg-success fs-6"><i class="bi bi-award me-1"></i>BookMarket 공식 답변</span>
                                        <strong class="text-dark"><?php echo htmlspecialchars($qna['answer_admin'] ?? '관리자'); ?></strong>
                                    </div>
                                    <span class="text-muted small">
                                        <i class="bi bi-clock-history me-1"></i>답변일시: <?php echo htmlspecialchars($qna['answer_day'] ?? ''); ?>
                                    </span>
                                </div>
                                <div class="text-dark" style="font-size: 1rem; line-height: 1.7;">
                                    <?php echo nl2br(htmlspecialchars($qna['answer'])); ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-warning d-flex align-items-center mt-4" role="alert">
                                <i class="bi bi-hourglass-split fs-4 me-3"></i>
                                <div>
                                    <strong>현재 관리자 답변을 준비 중입니다.</strong><br>
                                    <small class="text-muted">영업일 기준 24시간 이내에 담당자가 확인 후 성심성의껏 답변을 등록해 드리겠습니다.</small>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- 관리자 전용: 답변 등록 / 수정 폼 -->
                        <?php if ($isAdmin): ?>
                            <div class="card mt-4 border-success">
                                <div class="card-header bg-success text-white fw-bold d-flex justify-content-between align-items-center">
                                    <span><i class="bi bi-pencil-fill me-1"></i> 관리자 답변 관리 (Admin Only)</span>
                                    <span class="badge bg-light text-dark"><?php echo empty($qna['answer']) ? '신규 답변 등록' : '기존 답변 수정'; ?></span>
                                </div>
                                <div class="card-body">
                                    <form action="./processQnaAnswer.php" method="post">
                                        <input type="hidden" name="q_id" value="<?php echo (int)$qna['q_id']; ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">

                                        <div class="mb-3">
                                            <label for="answer" class="form-label fw-bold">답변 내용</label>
                                            <textarea class="form-control" id="answer" name="answer" rows="5" placeholder="고객 문의에 대한 상세하고 친절한 답변을 작성해 주세요." required><?php echo htmlspecialchars($qna['answer'] ?? ''); ?></textarea>
                                        </div>

                                        <div class="d-flex justify-content-end gap-2">
                                            <?php if (!empty($qna['answer'])): ?>
                                                <button type="submit" name="action" value="delete" class="btn btn-outline-danger btn-sm" onclick="return confirm('작성된 답변을 삭제하시겠습니까?');">
                                                    <i class="bi bi-trash me-1"></i> 답변 삭제
                                                </button>
                                            <?php endif; ?>
                                            <button type="submit" name="action" value="save" class="btn btn-success">
                                                <i class="bi bi-check-circle me-1"></i>
                                                <?php echo empty($qna['answer']) ? '답변 등록하기' : '답변 수정하기'; ?>
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- 하단 버튼 영역 -->
                        <div class="d-flex justify-content-between align-items-center mt-5 pt-3 border-top">
                            <a href="./qnaList.php" class="btn btn-outline-secondary">
                                <i class="bi bi-list-ul me-1"></i> Q&amp;A 목록으로
                            </a>

                            <div class="d-flex gap-2">
                                <?php if ($isAuthor || $isAdmin): ?>
                                    <button type="button" class="btn btn-outline-danger" onclick="deleteQnaConfirm(<?php echo (int)$qna['q_id']; ?>)">
                                        <i class="bi bi-trash3 me-1"></i> 문의 삭제
                                    </button>
                                <?php endif; ?>

                                <?php if (!empty($sessionId)): ?>
                                    <a href="./qnaWrite.php<?php echo !empty($qna['b_id']) ? '?book_id=' . urlencode($qna['b_id']) : ''; ?>" class="btn btn-primary">
                                        <i class="bi bi-pencil me-1"></i> 새 질문 작성
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
    const csrfToken = '<?php echo htmlspecialchars($csrfToken, ENT_QUOTES); ?>';
    function deleteQnaConfirm(qId) {
        if (confirm('이 문의글을 정말 삭제하시겠습니까?\n삭제된 내용은 복구할 수 없습니다.')) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = './qnaDelete.php';
            [['q_id', qId], ['csrf_token', csrfToken]].forEach(([k, v]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = k;
                input.value = v;
                form.appendChild(input);
            });
            document.body.appendChild(form);
            form.submit();
        }
    }
    </script>

    <?php require "./footer.php"; ?>
</body>
</html>
