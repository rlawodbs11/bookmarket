<?php
/**
 * ============================================================================
 * [파일 개요] qnaWrite.php - 도서 및 쇼핑몰 이용 Q&A 질문 작성 폼
 * ============================================================================
 * 1. 역할:
 *    - 로그인한 회원이 특정 도서 상품 또는 쇼핑몰 일반 이용에 관해 질문을 작성하는 화면입니다.
 *    - `book.php`에서 [이 도서에 질문하기]를 통해 들어온 경우 해당 도서가 기본 선택됩니다.
 *
 * 2. 연동 파일:
 *    - menu.php              : 상단 GNB 네비게이션
 *    - processQnaWrite.php   : 폼 제출 시 비즈니스 로직(DB INSERT) 처리
 *    - qnaList.php           : 취소 시 목록 복귀
 *    - footer.php            : 공통 푸터
 *
 * 3. 핵심 보안 포인트:
 *    - [접근 제어]: 비로그인 사용자는 즉시 로그인 페이지로 리다이렉트
 *    - [CSRF 방어]: 폼에 세션 기반 CSRF 토큰을 숨김 필드로 탑재하여 검증
 *    - [XSS 방어]: 기존 도서명 등 화면 출력 시 `htmlspecialchars()` 적용
 * ============================================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "./dbconn.php";
require_once "./visitorLog.php";

$sessionId = $_SESSION["sessionId"] ?? "";
$sessionName = $_SESSION["sessionName"] ?? "";

// 비로그인 사용자는 로그인 페이지로 유도
if (empty($sessionId)) {
    echo "<script>alert('Q&A 질문을 작성하시려면 로그인이 필요합니다.'); location.href='./login.php';</script>";
    exit;
}

// 특정 도서 상세페이지에서 넘어온 도서 코드(?book_id=ISBN...) 확인
$preBookId = isset($_GET["book_id"]) ? trim($_GET["book_id"]) : "";
$preBook = null;

if (!empty($preBookId)) {
    $stmt = mysqli_prepare($conn, "SELECT b_id, b_name, b_author, b_unitPrice, b_category, b_fileName FROM book WHERE b_id = ?");
    mysqli_stmt_bind_param($stmt, "s", $preBookId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    if ($res && mysqli_num_rows($res) > 0) {
        $preBook = mysqli_fetch_assoc($res);
    }
    mysqli_stmt_close($stmt);
}

// 전체 도서 목록 조회 (셀렉트 박스 선택용)
$allBooks = [];
$resAll = mysqli_query($conn, "SELECT b_id, b_name FROM book ORDER BY b_name ASC");
if ($resAll) {
    while ($bRow = mysqli_fetch_assoc($resAll)) {
        $allBooks[] = $bRow;
    }
}

$csrfToken = getCsrfToken();
?>
<!doctype html>
<html lang="ko" class="h-100">
<head>
    <meta charset="utf-8">
    <title>Q&amp;A 질문 작성 - BookMarket</title>
    <link href="https://getbootstrap.com/docs/5.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body class="d-flex flex-column h-100">
    <?php require "./menu.php"; ?>
    <br>

    <main class="flex-shrink-0">
        <div class="container py-5">
            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <!-- 헤더 -->
                    <div class="d-flex justify-content-between align-items-center mb-4 pb-2 border-bottom">
                        <div>
                            <h2 class="fw-bold mb-1">
                                <i class="bi bi-pencil-square text-primary me-2"></i>Q&amp;A 질문 등록
                            </h2>
                            <p class="text-muted mb-0">도서 및 서비스 이용과 관련된 문의사항을 자세히 적어주세요.</p>
                        </div>
                        <a href="./qnaList.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i> 목록으로
                        </a>
                    </div>

                    <!-- 특정 도서 대상 문의일 경우 도서 정보 요약 카드 -->
                    <?php if ($preBook): ?>
                        <div class="card mb-4 border-primary-subtle bg-primary-subtle shadow-sm">
                            <div class="card-body d-flex align-items-center gap-3">
                                <?php if (!empty($preBook['b_fileName']) && file_exists('./uploads/' . $preBook['b_fileName'])): ?>
                                    <img src="./uploads/<?php echo htmlspecialchars($preBook['b_fileName']); ?>" alt="표지" class="rounded border" style="width: 55px; height: 75px; object-fit: cover;">
                                <?php else: ?>
                                    <div class="bg-white rounded border d-flex align-items-center justify-content-center" style="width: 55px; height: 75px;">
                                        <i class="bi bi-book text-secondary fs-3"></i>
                                    </div>
                                <?php endif; ?>
                                <div>
                                    <span class="badge bg-primary mb-1"><?php echo htmlspecialchars($preBook['b_category'] ?? '도서'); ?></span>
                                    <h5 class="fw-bold mb-1 text-dark"><?php echo htmlspecialchars($preBook['b_name']); ?></h5>
                                    <small class="text-muted">
                                        저자: <?php echo htmlspecialchars($preBook['b_author']); ?> &middot;
                                        정가: ₩<?php echo number_format($preBook['b_unitPrice']); ?> &middot;
                                        코드: <code><?php echo htmlspecialchars($preBook['b_id']); ?></code>
                                    </small>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- 질문 작성 폼 -->
                    <div class="card shadow-sm border-0">
                        <div class="card-body p-4">
                            <form action="./processQnaWrite.php" method="post" onsubmit="return validateQnaForm(event)">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">

                                <!-- 관련 도서 선택 -->
                                <div class="mb-3">
                                    <label for="book_id" class="form-label fw-bold">
                                        <i class="bi bi-journal-bookmark me-1"></i>문의 대상 도서 (선택)
                                    </label>
                                    <select class="form-select" id="book_id" name="book_id">
                                        <option value="">-- 일반 쇼핑몰/배송/회원 문의 (도서 선택 안함) --</option>
                                        <?php foreach ($allBooks as $bk): ?>
                                            <option value="<?php echo htmlspecialchars($bk['b_id']); ?>" <?php echo ($preBookId === $bk['b_id']) ? 'selected' : ''; ?>>
                                                [<?php echo htmlspecialchars($bk['b_id']); ?>] <?php echo htmlspecialchars($bk['b_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text">특정 도서에 관한 질문인 경우 선택해 주시면 보다 정확한 답변이 가능합니다.</div>
                                </div>

                                <!-- 작성자 정보 (읽기 전용) -->
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-bold">작성자</label>
                                        <input type="text" class="form-control bg-light" value="<?php echo htmlspecialchars($sessionName); ?> (<?php echo htmlspecialchars($sessionId); ?>)" readonly>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-bold">공개 설정</label>
                                        <div class="form-check mt-2">
                                            <input class="form-check-input" type="checkbox" id="is_secret" name="is_secret" value="Y">
                                            <label class="form-check-label text-dark" for="is_secret">
                                                <i class="bi bi-lock-fill text-warning me-1"></i> 비밀글로 등록 (작성자 본인 및 관리자만 확인)
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <!-- 문의 제목 -->
                                <div class="mb-3">
                                    <label for="title" class="form-label fw-bold">문의 제목 <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="title" name="title" maxlength="150" placeholder="예: 실습 예제 소스코드 다운로드 링크 문의, 재입고 일정 등" required>
                                </div>

                                <!-- 문의 내용 -->
                                <div class="mb-4">
                                    <label for="content" class="form-label fw-bold">문의 내용 <span class="text-danger">*</span></label>
                                    <textarea class="form-control" id="content" name="content" rows="7" placeholder="궁금하신 내용을 구체적으로 적어주시면 빠르게 답변해 드리겠습니다." required></textarea>
                                </div>

                                <!-- 버튼 그룹 -->
                                <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                                    <a href="./qnaList.php" class="btn btn-secondary px-4">취소</a>
                                    <button type="submit" class="btn btn-primary px-4 fw-bold">
                                        <i class="bi bi-check-lg me-1"></i> 질문 등록하기
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
    function validateQnaForm(e) {
        const title = document.getElementById('title').value.trim();
        const content = document.getElementById('content').value.trim();

        if (title.length < 2) {
            alert('문의 제목을 2자 이상 입력해 주세요.');
            document.getElementById('title').focus();
            e.preventDefault();
            return false;
        }

        if (content.length < 5) {
            alert('문의 내용을 5자 이상 상세히 입력해 주세요.');
            document.getElementById('content').focus();
            e.preventDefault();
            return false;
        }

        return true;
    }
    </script>

    <?php require "./footer.php"; ?>
</body>
</html>
