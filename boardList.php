<?php
/**
 * ============================================================================
 * [파일 개요] boardList.php - 고객 게시판 목록 조회 및 검색 페이지
 * ============================================================================
 * 1. 역할:
 *    - 데이터베이스의 `board` 테이블에 등록된 게시글 목록을 최신순(num DESC)으로 조회하여 출력합니다.
 *    - 제목(subject) 또는 글쓴이(name) 기준의 키워드 검색 기능을 제공합니다.
 *
 * 2. 동작 흐름:
 *    - 세션 시작 및 DB 연결(`dbconn.php`), 방문자 로그 기록(`visitorLog.php`) 수행
 *    - GET 파라미터(`searchKey`, `searchWord`)를 수신하여 동적 WHERE 절 구성
 *    - SQL Injection 방지를 위해 `mysqli_real_escape_string()`으로 검색어 이스케이프 처리
 *    - 게시글 목록 조회 및 총 게시글 수(`mysqli_num_rows`) 산출 후 테이블 렌더링
 *
 * 3. 핵심 기술 및 교수님 시연 질문 포인트:
 *    - 동적 쿼리 생성 및 SQL 인젝션 방어 (`mysqli_real_escape_string`)
 *    - XSS(Cross-Site Scripting) 방어를 위한 `htmlspecialchars()` 출력 이스케이프
 *    - [참고: 게시판 페이징(Pagination) 알고리즘 원리]
 *      * $scale (한 페이지당 게시글 수, 예: 10개)
 *      * $total_page = ceil($totalRows / $scale) : 전체 페이지 수 (올림 처리)
 *      * $start = ($page - 1) * $scale : 현재 페이지에서 가져올 DB 시작 레코드 인덱스(LIMIT $start, $scale)
 * ============================================================================
 */

// 세션이 시작되지 않은 경우에만 안전하게 세션을 시작합니다.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// 데이터베이스 연결 설정 및 CSRF 헬퍼 함수 로드
require "./dbconn.php";
// 페이지 방문자 접속 통계(IP, 브라우저, OS 등) 자동 기록
require_once "./visitorLog.php";

// [검색 파라미터 수신] GET 방식으로 전달된 검색 조건(제목/글쓴이)과 검색어의 앞뒤 공백을 제거합니다.
$searchKey = isset($_GET["searchKey"]) ? trim($_GET["searchKey"]) : "subject";
$searchWord = isset($_GET["searchWord"]) ? trim($_GET["searchWord"]) : "";

// [동적 WHERE 절 생성] 검색어가 입력된 경우에만 조건절을 구성합니다.
$whereSql = "";
if (!empty($searchWord)) {
    // SQL Injection 공격을 방지하기 위해 특수문자를 이스케이프 처리합니다.
    $safeWord = mysqli_real_escape_string($conn, $searchWord);
    // 화이트리스트 방식: searchKey가 'name'일 때만 작성자 검색, 그 외에는 모두 'subject'(제목) 검색으로 제한
    if ($searchKey === "name") {
        $whereSql = "WHERE name LIKE '%{$safeWord}%'";
    } else {
        $whereSql = "WHERE subject LIKE '%{$safeWord}%'";
    }
}

/*
 * [게시글 목록 조회 쿼리 및 페이징 확장 원리]
 * - 글 번호(num) 기준 내림차순(DESC)으로 정렬하여 최신 글이 가장 위에 표시되도록 합니다.
 * - 만약 대용량 게시판을 위해 페이징($scale, $total_page, $start)을 적용할 경우:
 *   1) $scale = 10; // 한 페이지당 출력할 게시글 수
 *   2) $total_page = ceil($totalRows / $scale); // 전체 레코드 수를 $scale로 나누어 올림(ceil)하여 총 페이지 수 계산
 *   3) $page = isset($_GET["page"]) ? max(1, (int)$_GET["page"]) : 1; // 현재 페이지 번호
 *   4) $start = ($page - 1) * $scale; // DB에서 읽기 시작할 오프셋(Offset) 계산 (예: 1페이지->0, 2페이지->10)
 *   5) SQL 끝에 "LIMIT {$start}, {$scale}" 구문을 추가하여 해당 구간만 조회
 */
$sql = "SELECT * FROM board {$whereSql} ORDER BY num DESC";
$res = mysqli_query($conn, $sql);
// 조회된 결과 집합(Result Set)의 총 행(게시글) 개수를 구합니다.
$totalRows = mysqli_num_rows($res);
?>
<!doctype html>
<html class="h-100">
<head>
    <meta charset="utf-8">
    <title>고객 게시판 - BookMarket</title>
    <!-- Bootstrap 5.3 CSS 프레임워크 로드 -->
    <link href="https://getbootstrap.com/docs/5.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex flex-column h-100">
    <!-- 상단 공통 네비게이션 바 포함 -->
    <?php require "./menu.php"; ?>

    <br>

    <main>
        <div class="container py-5">
            <!-- 상단 헤더(점보트론 스타일 배너) 영역 -->
            <div class="p-5 mb-4 bg-body-tertiary rounded-3">
                <div class="container-fluid py-5">
                    <h1 class="display-5 fw-bold">고객 게시판</h1>
                    <p class="col-md-8 fs-4">Board</p>
                </div>
            </div>

            <!-- 전체 게시글 건수 표시 및 글쓰기 페이지 이동 버튼 -->
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    총 게시글: <span class="badge bg-secondary fs-6"><?php echo $totalRows; ?></span>건
                </div>
                <div>
                    <a href="./boardWrite.php" class="btn btn-primary">글쓰기 &raquo;</a>
                </div>
            </div>

            <!-- 게시글 목록 테이블 영역 -->
            <div class="table-responsive shadow-sm rounded-3">
                <table class="table table-hover align-middle text-center border mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th style="width: 10%;">번호</th>
                            <th style="width: 50%;">제목</th>
                            <th style="width: 15%;">글쓴이</th>
                            <th style="width: 15%;">작성일</th>
                            <th style="width: 10%;">조회수</th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- 조회된 게시글이 0건일 때의 안내 메시지 처리 -->
                        <?php if ($totalRows === 0): ?>
                            <tr>
                                <td colspan="5" class="py-5 text-muted">등록된 게시글이 없습니다.</td>
                            </tr>
                        <?php else: ?>
                            <!-- 게시글 레코드를 한 줄씩 연관 배열($row)로 가져와 반복 출력 -->
                            <?php while ($row = mysqli_fetch_assoc($res)): ?>
                                <tr>
                                    <td><?php echo $row["num"]; ?></td>
                                    <td class="text-start fw-bold">
                                        <!-- 게시글 클릭 시 고유 번호(num)를 GET 파라미터로 넘겨 상세 보기(boardView.php)로 이동 -->
                                        <!-- XSS 공격 방지를 위해 htmlspecialchars()로 제목 내 HTML 태그 실행 차단 -->
                                        <a href="./boardView.php?num=<?php echo $row["num"]; ?>" class="text-decoration-none text-dark">
                                            <?php echo htmlspecialchars($row["subject"]); ?>
                                        </a>
                                    </td>
                                    <td><?php echo htmlspecialchars($row["name"]); ?></td>
                                    <td class="text-muted small"><?php echo htmlspecialchars($row["regist_day"]); ?></td>
                                    <td><span class="badge bg-light text-dark border"><?php echo $row["hit"]; ?></span></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- 검색 폼: GET 방식으로 현재 페이지(boardList.php)에 검색 조건과 검색어를 전달 -->
            <form action="./boardList.php" method="get" class="row justify-content-center mt-4 g-2">
                <div class="col-auto">
                    <select name="searchKey" class="form-select">
                        <option value="subject" <?php echo ($searchKey === "subject") ? "selected" : ""; ?>>제목</option>
                        <option value="name" <?php echo ($searchKey === "name") ? "selected" : ""; ?>>글쓴이</option>
                    </select>
                </div>
                <div class="col-auto">
                    <input type="text" name="searchWord" class="form-control" placeholder="검색어 입력" value="<?php echo htmlspecialchars($searchWord); ?>">
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-outline-primary">검색</button>
                    <!-- 검색어가 적용된 상태일 때만 전체 목록으로 돌아가는 '초기화' 버튼 노출 -->
                    <?php if (!empty($searchWord)): ?>
                        <a href="./boardList.php" class="btn btn-outline-secondary">초기화</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </main>

    <!-- 하단 공통 푸터 및 AI 챗봇 위젯 포함 -->
    <?php require "./footer.php"; ?>


