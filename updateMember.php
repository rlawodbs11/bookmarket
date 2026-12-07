<?php
/**
 * ============================================================================
 * [파일 개요] updateMember.php - 에디토리얼 2컬럼 회원 정보 조회 및 수정/탈퇴 페이지
 * ============================================================================
 * 1. 역할:
 *    - 현재 로그인한 회원의 정보와 활동 요약(주문·리뷰·Q&A)을 조회하여 보여주고,
 *      기본정보·연락처·비밀번호 변경 및 분리된 계정 탈퇴(Danger Zone)를 제공합니다.
 * 2. 보안 포인트:
 *    - URL 파라미터가 아닌 서버 세션($_SESSION["sessionId"])으로만 조회(IDOR 방어)
 *    - 모든 출력값 htmlspecialchars() 이스케이프(XSS 방어)
 *    - 수정 폼과 탈퇴 폼(외부 숨김 POST 폼) 모두 CSRF 토큰 검증
 * ============================================================================
 */
require_once "./dbconn.php";

$sessionId = isset($_SESSION["sessionId"]) ? trim((string)$_SESSION["sessionId"]) : "";
if ($sessionId === "") {
    echo "<script>alert('로그인이 필요한 서비스입니다.'); location.href = './login.php';</script>";
    exit;
}

// 현재 로그인한 회원 정보 조회
$stmt = mysqli_prepare($conn, "SELECT * FROM member WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "s", $sessionId);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$member = $res ? mysqli_fetch_assoc($res) : null;
mysqli_stmt_close($stmt);

if (!$member) {
    echo "<script>alert('회원 정보를 찾을 수 없습니다.'); location.href = './welcome.php';</script>";
    exit;
}

// 활동 요약 KPI 3종 조회 (주문, 리뷰, Q&A)
function bmCountByMember($conn, string $sql, string $memberId): int {
    if (!$conn) return 0;
    $st = @mysqli_prepare($conn, $sql);
    if (!$st) return 0;
    mysqli_stmt_bind_param($st, "s", $memberId);
    mysqli_stmt_execute($st);
    $r = mysqli_stmt_get_result($st);
    $row = $r ? mysqli_fetch_assoc($r) : null;
    mysqli_stmt_close($st);
    return (int)($row['cnt'] ?? 0);
}

$orderCount = bmCountByMember($conn, "SELECT COUNT(*) AS cnt FROM orders WHERE member_id = ?", $sessionId);
$reviewCount = bmCountByMember($conn, "SELECT COUNT(*) AS cnt FROM book_review WHERE member_id = ?", $sessionId);
$qnaCount = bmCountByMember($conn, "SELECT COUNT(*) AS cnt FROM qna WHERE id = ?", $sessionId);

// 생년월일 포맷 정규화 (1990/01/01 -> 1990-01-01, <input type="date"> 호환)
$rawBirth = trim((string)($member["birth"] ?? ""));
$birthInputValue = preg_match('/^\d{4}[\/\-]\d{2}[\/\-]\d{2}$/', $rawBirth)
    ? str_replace('/', '-', $rawBirth)
    : $rawBirth;

$displayName = trim((string)($member["name"] ?? $member["id"]));
$avatarInitial = mb_substr($displayName, 0, 1, "UTF-8");
$registDateDisplay = substr((string)($member["regist_day"] ?? ""), 0, 10) ?: "-";
$csrfToken = getCsrfToken();
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>회원 정보 관리 — BookMarket</title>
    <link href="./css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body class="d-flex flex-column h-100">
    <?php require "./menu.php"; ?>

    <main class="flex-grow-1" style="padding-top: 84px;">
        <div class="container py-4 py-lg-5">
            <!-- 상단 에디토리얼 헤더 -->
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 pb-4 mb-4 bm-hairline-bottom">
                <div>
                    <p class="bm-eyebrow mb-1">MEMBER PROFILE</p>
                    <h1 class="bm-serif display-6 fw-bold mb-1">회원 정보 관리</h1>
                    <p class="text-muted small mb-0">개인정보, 기본 배송지 및 비밀번호를 안전하게 관리하세요.</p>
                </div>
                <div class="d-flex gap-2">
                    <a href="./myOrders.php" class="btn btn-outline-secondary btn-sm px-3">
                        <i class="bi bi-receipt me-1"></i>내 주문 내역
                    </a>
                    <a href="./trackDelivery.php" class="btn btn-dark btn-sm px-3">
                        <i class="bi bi-truck me-1"></i>배송 조회
                    </a>
                </div>
            </div>

            <!-- 2컬럼 에디토리얼 프로필 그리드 (Bootstrap + 에디토리얼 테마 이중 보장) -->
            <div class="row g-4 align-items-start">
                <!-- 좌측: 프로필 요약 사이드바 (Sticky) -->
                <div class="col-lg-4">
                <aside class="bm-profile-card">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="bm-profile-avatar" aria-hidden="true">
                            <?php echo htmlspecialchars($avatarInitial, ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                        <div class="min-w-0">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <h2 class="bm-serif h5 fw-bold mb-0 text-truncate">
                                    <?php echo htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8'); ?>
                                </h2>
                                <?php if ($sessionId === "admin"): ?>
                                    <span class="badge text-bg-dark" style="font-size: 0.66rem; letter-spacing: 0.08em;">ADMIN</span>
                                <?php endif; ?>
                            </div>
                            <div class="small text-muted font-monospace">@<?php echo htmlspecialchars($member["id"], ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                    </div>

                    <div class="small text-muted pb-3 mb-3 bm-hairline-bottom d-flex justify-content-between">
                        <span>가입일</span>
                        <span class="tabular-nums fw-medium text-dark"><?php echo htmlspecialchars($registDateDisplay, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>

                    <!-- 활동 요약 KPI -->
                    <div class="row g-0 bm-profile-stat-grid mb-3">
                        <div class="col-4 bm-profile-stat-cell">
                            <div class="bm-profile-stat-val tabular-nums"><?php echo number_format($orderCount); ?></div>
                            <div class="bm-profile-stat-lbl">주문</div>
                        </div>
                        <div class="col-4 bm-profile-stat-cell">
                            <div class="bm-profile-stat-val tabular-nums"><?php echo number_format($reviewCount); ?></div>
                            <div class="bm-profile-stat-lbl">리뷰</div>
                        </div>
                        <div class="col-4 bm-profile-stat-cell">
                            <div class="bm-profile-stat-val tabular-nums"><?php echo number_format($qnaCount); ?></div>
                            <div class="bm-profile-stat-lbl">Q&amp;A</div>
                        </div>
                    </div>

                    <!-- 퀵 내비게이션 -->
                    <nav aria-label="회원 바로가기">
                        <a href="./wishlist.php" class="bm-profile-nav-link d-flex align-items-center justify-content-between">
                            <span><i class="bi bi-heart me-2"></i>찜한 도서</span>
                            <i class="bi bi-chevron-right small text-muted"></i>
                        </a>
                        <a href="./myOrders.php" class="bm-profile-nav-link d-flex align-items-center justify-content-between">
                            <span><i class="bi bi-bag-check me-2"></i>주문 내역 보기</span>
                            <i class="bi bi-chevron-right small text-muted"></i>
                        </a>
                        <a href="./trackDelivery.php" class="bm-profile-nav-link d-flex align-items-center justify-content-between">
                            <span><i class="bi bi-geo-alt me-2"></i>실시간 배송 조회</span>
                            <i class="bi bi-chevron-right small text-muted"></i>
                        </a>
                        <a href="./cart.php" class="bm-profile-nav-link d-flex align-items-center justify-content-between">
                            <span><i class="bi bi-cart3 me-2"></i>장바구니</span>
                            <i class="bi bi-chevron-right small text-muted"></i>
                        </a>
                        <a href="./qnaList.php" class="bm-profile-nav-link d-flex align-items-center justify-content-between">
                            <span><i class="bi bi-chat-left-text me-2"></i>1:1 문의 (Q&amp;A)</span>
                            <i class="bi bi-chevron-right small text-muted"></i>
                        </a>
                    </nav>
                </aside>
                </div>

                <!-- 우측: 3단계 구조화 수정 폼 + 분리된 Danger Zone -->
                <div class="col-lg-8 d-flex flex-column gap-4">
                    <form name="updateMemberForm" action="./processUpdateMember.php" method="post" onsubmit="return checkUpdateForm()" class="d-flex flex-column gap-4">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

                        <!-- 섹션 01: 기본 정보 -->
                        <section class="bm-profile-section">
                            <div class="bm-profile-section-hdr">
                                <h3 class="bm-serif h5 fw-bold mb-0">기본 정보</h3>
                                <span class="bm-profile-section-num">01 · BASIC INFO</span>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="id" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">아이디</label>
                                    <input type="text" id="id" name="id" class="form-control bg-light font-monospace" value="<?php echo htmlspecialchars($member["id"], ENT_QUOTES, 'UTF-8'); ?>" readonly>
                                    <div class="form-text">아이디는 변경할 수 없습니다.</div>
                                </div>

                                <div class="col-md-6">
                                    <label for="name" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">성명</label>
                                    <input type="text" id="name" name="name" class="form-control" value="<?php echo htmlspecialchars($member["name"], ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-uppercase d-block" style="letter-spacing: 0.06em;">성별</label>
                                    <div class="d-flex align-items-center gap-4 pt-2">
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="gender" id="genderM" value="남" <?php echo ($member["gender"] === "남") ? "checked" : ""; ?>>
                                            <label class="form-check-label" for="genderM">남성</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="gender" id="genderF" value="여" <?php echo ($member["gender"] === "여") ? "checked" : ""; ?>>
                                            <label class="form-check-label" for="genderF">여성</label>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <label for="birth" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">생년월일</label>
                                    <input type="date" id="birth" name="birth" class="form-control tabular-nums" value="<?php echo htmlspecialchars($birthInputValue, ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>
                            </div>
                        </section>

                        <!-- 섹션 02: 연락처 및 기본 배송지 -->
                        <section class="bm-profile-section">
                            <div class="bm-profile-section-hdr">
                                <h3 class="bm-serif h5 fw-bold mb-0">연락처 및 기본 배송지</h3>
                                <span class="bm-profile-section-num">02 · CONTACT &amp; ADDRESS</span>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="mail" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">이메일</label>
                                    <input type="email" id="mail" name="mail" class="form-control" value="<?php echo htmlspecialchars((string)$member["mail"], ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>

                                <div class="col-md-6">
                                    <label for="phone" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">전화번호</label>
                                    <input type="tel" id="phone" name="phone" class="form-control tabular-nums" value="<?php echo htmlspecialchars((string)$member["phone"], ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>

                                <div class="col-12">
                                    <label for="address" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">기본 배송지 주소</label>
                                    <input type="text" id="address" name="address" class="form-control" value="<?php echo htmlspecialchars((string)$member["address"], ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>
                            </div>
                        </section>

                        <!-- 섹션 03: 비밀번호 변경 (선택) -->
                        <section class="bm-profile-section">
                            <div class="bm-profile-section-hdr">
                                <h3 class="bm-serif h5 fw-bold mb-0">비밀번호 변경 <span class="small fw-normal text-muted">(선택)</span></h3>
                                <span class="bm-profile-section-num">03 · SECURITY</span>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="password" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">새 비밀번호</label>
                                    <input type="password" id="password" name="password" class="form-control" placeholder="변경 시에만 입력 (영문+숫자 8자 이상)" oninput="updatePwHint()">
                                    <div id="pw-rule-hint" class="form-text">비밀번호를 변경하지 않으려면 비워두세요.</div>
                                </div>

                                <div class="col-md-6">
                                    <label for="password_confirm" class="form-label small fw-bold text-uppercase" style="letter-spacing: 0.06em;">새 비밀번호 확인</label>
                                    <input type="password" id="password_confirm" name="password_confirm" class="form-control" placeholder="새 비밀번호 다시 입력" oninput="updatePwHint()">
                                    <div id="pw-match-hint" class="form-text"></div>
                                </div>
                            </div>

                            <div class="d-flex justify-content-end gap-2 pt-4 mt-4 bm-hairline-top">
                                <a href="./welcome.php" class="btn btn-outline-secondary px-4 py-2">취소</a>
                                <button type="submit" class="btn btn-dark px-4 py-2 fw-semibold">정보 수정 완료</button>
                            </div>
                        </section>
                    </form>

                    <!-- 분리된 Danger Zone (일반 회원만 표시) -->
                    <?php if ($sessionId !== "admin"): ?>
                        <section class="bm-danger-zone d-flex flex-wrap justify-content-between align-items-center gap-3">
                            <div>
                                <p class="bm-eyebrow mb-1">ACCOUNT DELETION</p>
                                <h4 class="bm-serif h6 fw-bold mb-1">회원 탈퇴</h4>
                                <p class="small text-muted mb-0">탈퇴 시 계정 정보는 즉시 삭제되며 복구할 수 없습니다.</p>
                            </div>
                            <button type="button" class="btn btn-outline-danger btn-sm px-3 py-2 fw-semibold"
                                    onclick="if (confirm('정말 회원 탈퇴를 진행하시겠습니까?\n탈퇴 후 계정 정보는 복구할 수 없습니다.')) document.getElementById('deleteMemberForm').submit();">
                                <i class="bi bi-person-x me-1"></i>회원 탈퇴
                            </button>
                        </section>
                        <form id="deleteMemberForm" action="./deleteMember.php" method="post" class="d-none">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <script>
        function updatePwHint() {
            const pw = document.getElementById('password').value;
            const pw2 = document.getElementById('password_confirm').value;
            const ruleEl = document.getElementById('pw-rule-hint');
            const matchEl = document.getElementById('pw-match-hint');
            const pwRegex = /^(?=.*[A-Za-z])(?=.*\d).{8,}$/;

            if (pw.length === 0) {
                ruleEl.textContent = '비밀번호를 변경하지 않으려면 비워두세요.';
                ruleEl.className = 'form-text';
            } else if (pwRegex.test(pw)) {
                ruleEl.textContent = '✓ 안전한 비밀번호 규칙(영문+숫자 8자 이상)을 충족합니다.';
                ruleEl.className = 'form-text text-success';
            } else {
                ruleEl.textContent = '영문자와 숫자를 조합하여 최소 8자 이상이어야 합니다.';
                ruleEl.className = 'form-text text-danger';
            }

            if (pw2.length === 0 && pw.length === 0) {
                matchEl.textContent = '';
            } else if (pw === pw2 && pw2.length > 0) {
                matchEl.textContent = '✓ 비밀번호가 일치합니다.';
                matchEl.className = 'form-text text-success';
            } else if (pw2.length > 0) {
                matchEl.textContent = '비밀번호가 일치하지 않습니다.';
                matchEl.className = 'form-text text-danger';
            } else {
                matchEl.textContent = '';
            }
        }

        function checkUpdateForm() {
            const form = document.updateMemberForm;
            const pwRegex = /^(?=.*[A-Za-z])(?=.*\d).{8,}$/;
            if (form.password.value.length > 0 && !pwRegex.test(form.password.value)) {
                alert("새 비밀번호는 영문자와 숫자를 조합하여 최소 8자 이상이어야 합니다.");
                form.password.focus();
                return false;
            }
            if (form.password.value !== form.password_confirm.value) {
                alert("비밀번호가 일치하지 않습니다.");
                form.password_confirm.focus();
                return false;
            }
            if (form.name.value.trim() === "") {
                alert("성명을 입력하세요.");
                form.name.focus();
                return false;
            }
            return true;
        }
    </script>

    <?php require "./footer.php"; ?>
</body>
</html>
