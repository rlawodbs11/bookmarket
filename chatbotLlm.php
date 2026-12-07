<?php
/**
 * BookMarket 로컬 LLM(Ollama) + DB-RAG + 폴백 엔진 모듈
 */
// ============================================================================
// [1] 로컬 지능형 도서 RAG & 쇼핑몰 FAQ 응답 생성 함수
// 외부 인터넷이나 API 키 없이 MySQL DB와 연동하여 100% 로컬에서 동작하는 지식 검색 엔진
// ============================================================================
function generateLocalReply(string $msg, $conn): string {
    $msgLower = mb_strtolower($msg);

    // 1. 인사 및 챗봇 소개 질의
    if (preg_match('/(안녕|반가|하이|hello|hi|누구|소개|반갑)/u', $msgLower)) {
        return "안녕하세요! 📚 저는 **북마켓 챗봇**입니다.\n\n" .
               "도서 추천 및 상세 페이지 바로 이동, 학습 개념 설명, 예산 맞춤 큐레이션, 3단계 학습 로드맵, 별점·리뷰 분석까지 즉시 도와드립니다. 무엇을 도와드릴까요?\n\n" .
               "*(예: '파이썬 책 추천하고 쉽게 설명해줘', '6만원 이내로 IT 책 조합 짜줘', '웹 개발 로드맵 짜줘')*";
    }

    // 1-2. 감사 인사 및 지원 기능 안내
    if (preg_match('/(감사|고마워|고맙|땡큐|thank)/iu', $msgLower)) {
        return "천만에요! 😊 도움이 되셨다니 기쁩니다.\n더 찾으시는 도서나 필요한 기능(도서 추천, 장바구니 확인, 학습 로드맵 등)이 있으면 언제든 말씀해 주세요!";
    }
    if (preg_match('/(무슨\s*기능|할\s*수\s*있|기능\s*알려|도움말|뭐\s*할\s*수)/u', $msgLower)) {
        return "🤖 **북마켓 챗봇 주요 기능**\n\n" .
               "- 📚 **도서 추천 & 학습 상담**: *\"파이썬 입문 책 추천해줘\"*, *\"REST API 쉽게 설명해줘\"*\n" .
               "- 💰 **예산 큐레이션 & 학습 로드맵**: *\"6만원 이내 IT 책 조합 짜줘\"*, *\"웹 개발 로드맵 짜줘\"*\n" .
               "- ⭐ **리뷰 평점 & 장바구니/주문**: *\"평점 높은 책 추천해줘\"*, *\"JSP 책 장바구니에 담아줘\"*, *\"내 주문 조회\"*\n" .
               "- 🌦️ **날씨/외부 서점 연동**: *\"오늘 서울 날씨 추천\"*, *\"외부 서점에서 해리포터 찾아줘\"*";
    }

    // 2. Q&A / 질문 / 문의 관련 질의
    if (preg_match('/(q&a|qna|문의|질문|고객센터|상담|도서 문의)/u', $msgLower)) {
        return "❓ **BookMarket Q&A 서비스 이용 안내**\n\n" .
               "도서에 대한 궁금한 점이나 쇼핑몰 이용 문의는 상단 메뉴의 **[Q&A 게시판](./qnaList.php)**을 통해 등록하실 수 있습니다!\n\n" .
               "- **도서별 전용 Q&A**: 각 도서의 [도서 상세페이지](./books.php) 하단 '이 도서에 질문하기' 버튼을 누르시면 해당 도서에 대한 문의를 남기실 수 있습니다.\n" .
               "- **비밀글 지원**: 개인정보나 비밀 상담이 필요하신 경우 '비밀글'로 체크하시면 작성자 본인과 관리자만 안전하게 열람할 수 있습니다.\n" .
               "- **관리자 답변**: 영업일 기준 24시간 이내에 관리자가 성심껏 공식 답변을 등록해 드립니다.\n\n" .
               "👉 [Q&A 게시판 바로가기](./qnaList.php)";
    }

    // 3. 배송 및 출고 관련 질의
    if (preg_match('/(배송|택배|언제|얼마|기간|출고|배송비)/u', $msgLower)) {
        $shipFee = function_exists('getSiteSetting') ? max(0, (int)getSiteSetting($conn, 'shipping_fee', '0')) : 0;
        $freeMin = function_exists('getSiteSetting') ? max(0, (int)getSiteSetting($conn, 'free_shipping_min', '0')) : 0;
        $shipPolicyText = ($shipFee <= 0)
            ? "**전 상품 무료배송**으로 운영되고 있습니다!"
            : "기본 **" . number_format($shipFee) . "원**" . ($freeMin > 0 ? " (**" . number_format($freeMin) . "원 이상 주문 시 무료배송**)" : "") . "입니다.";

        return "🚚 **BookMarket 배송 안내**\n\n" .
               "- **배송비**: BookMarket은 현재 {$shipPolicyText}\n" .
               "- **배송 기간**: 평일 오후 3시 이전 주문 건은 당일 출고되며, 수도권은 주문 완료 후 **1~2영업일 이내**, 그 외 지역은 **3일 이내**에 안전하게 받아보실 수 있습니다.\n" .
               "- **도서 수령**: 주문하신 도서는 에어캡과 전용 박스로 꼼꼼히 포장되어 발송됩니다.\n\n" .
               "주문 현황이나 특이사항 문의는 [Q&A 게시판](./qnaList.php)에 남겨주시면 빠르게 안내해 드리겠습니다.";
    }

    // 4. 주문 / 장바구니 / 결제 관련 질의
    if (preg_match('/(주문|장바구니|카트|구매|결제|사고 싶)/u', $msgLower)) {
        $shipFee = function_exists('getSiteSetting') ? max(0, (int)getSiteSetting($conn, 'shipping_fee', '0')) : 0;
        $freeMin = function_exists('getSiteSetting') ? max(0, (int)getSiteSetting($conn, 'free_shipping_min', '0')) : 0;
        $shipStepText = ($shipFee <= 0)
            ? "안전하게 무료배송됩니다!"
            : "배송비 정책(" . number_format($shipFee) . "원" . ($freeMin > 0 ? ", " . number_format($freeMin) . "원 이상 무료" : "") . ")이 적용되어 안전하게 배송됩니다!";

        return "🛒 **도서 주문 및 구매 방법**\n\n" .
               "1. **[도서 목록(Books)](./books.php)**에서 원하시는 도서를 선택하여 상세페이지로 이동합니다.\n" .
               "2. **[도서 주문 &raquo;]** 버튼을 클릭하여 장바구니에 담습니다.\n" .
               "3. 상단 메뉴의 **[장바구니](./cart.php)**에서 주문 수량을 확인하고 **[주문하기]**를 진행합니다.\n" .
               "4. 받으실 분의 주소와 연락처를 입력하시면 {$shipStepText}\n\n" .
               "지금 어떤 책을 찾고 계신가요? 책 제목이나 분야(웹, 자바, 소설 등)를 말씀해 주시면 바로 찾아드릴게요!";
    }

    // 5. 회원가입 / 로그인 / 보안 / 비밀번호 찾기 관련 질의
    if (preg_match('/(회원|가입|로그인|비밀번호|계정|탈퇴|해시)/u', $msgLower)) {
        return "👤 **회원 계정 및 보안 안내**\n\n" .
               "- **로그인/회원가입**: 상단 우측의 [로그인](./login.php) 또는 [회원가입](./addMember.php) 메뉴를 이용하실 수 있습니다.\n" .
               "- **비밀번호 찾기/재설정**: 비밀번호를 잊으셨다면 [비밀번호 찾기](./findPassword.php)에서 아이디·성명·이메일/전화번호 확인 후 바로 재설정하실 수 있습니다.\n" .
               "- **철저한 보안**: 모든 고객님의 비밀번호는 최신 **Bcrypt 단방향 해시 알고리즘**(`password_hash`)으로 암호화되어 관리자도 원문을 알 수 없도록 안전하게 보호됩니다.\n" .
               "- **회원 혜택**: 로그인 시 장바구니 유지, 주문 배송지 자동완성, [Q&A 문의 등록](./qnaWrite.php) 등을 편리하게 이용하실 수 있습니다.";
    }

    // 6. 도서 검색 및 추천 처리 (실제 DB 키워드 매칭 RAG)
    $searchKeywords = [];
    // 불용어 제거 및 의미 있는 단어 추출
    $cleaned = preg_replace('/(추천|해줘|알려줘|있어|있나요|찾아줘|어떤|어때|도서|책|권|판매|관련)/u', ' ', $msgLower);
    $words = preg_split('/\s+/u', trim($cleaned));
    foreach ($words as $w) {
        $w = trim($w);
        if (mb_strlen($w) >= 2) {
            $searchKeywords[] = $w;
        }
    }

    $matchedBooks = [];
    if (!empty($searchKeywords) && $conn) {
        $likeClauses = [];
        $params = [];
        $types = "";
        foreach ($searchKeywords as $kw) {
            $likeKw = "%{$kw}%";
            $likeClauses[] = "(b_name LIKE ? OR b_category LIKE ? OR b_author LIKE ? OR b_description LIKE ?)";
            $params[] = $likeKw; $params[] = $likeKw; $params[] = $likeKw; $params[] = $likeKw;
            $types .= "ssss";
        }
        $sqlSearch = "SELECT b_id, b_name, b_author, b_unitPrice, b_category, b_unitsInStock, b_description FROM book WHERE " . implode(" OR ", $likeClauses) . " ORDER BY b_unitsInStock DESC LIMIT 4";
        if ($sStmt = mysqli_prepare($conn, $sqlSearch)) {
            mysqli_stmt_bind_param($sStmt, $types, ...$params);
            mysqli_stmt_execute($sStmt);
            $resSearch = mysqli_stmt_get_result($sStmt);
            if ($resSearch) {
                while ($bRow = mysqli_fetch_assoc($resSearch)) {
                    $matchedBooks[] = $bRow;
                }
            }
            mysqli_stmt_close($sStmt);
        }
    }

    // 검색된 도서가 있을 경우 마크다운 목록 생성
    if (!empty($matchedBooks)) {
        $reply = "🔍 **고객님의 질문과 관련된 도서를 찾았습니다!**\n\n";
        foreach ($matchedBooks as $bk) {
            $reply .= "- **[《{$bk['b_name']}》](./book.php?id={$bk['b_id']})**\n";
            $reply .= "  · 저자: {$bk['b_author']} | 분류: {$bk['b_category']}\n";
            $reply .= "  · 가격: **" . number_format($bk['b_unitPrice']) . "원** | 재고: {$bk['b_unitsInStock']}권\n";
            $reply .= "  · 소개: " . sanitizeRagDescription((string)$bk['b_description'], 80) . "...\n";
            $reply .= "  · [👉 도서 상세정보 보기](./book.php?id={$bk['b_id']}) [🛒 장바구니 바로 담기](action:add_cart:{$bk['b_id']})\n\n";
        }
        $reply .= "도서 제목을 클릭해 상세 페이지로 이동하거나 **[🛒 장바구니 바로 담기]** 버튼으로 즉시 담아보세요!";
        return $reply;
    }

    // 특정 검색어가 없거나 일반 추천 질의일 경우 베스트셀러/추천 도서 3권 안내
    $recommendBooks = [];
    if ($conn) {
        $sqlRec = "SELECT b_id, b_name, b_author, b_unitPrice, b_category, b_description FROM book ORDER BY b_unitsInStock DESC LIMIT 3";
        $resRec = mysqli_query($conn, $sqlRec);
        if ($resRec) {
            while ($rRow = mysqli_fetch_assoc($resRec)) {
                $recommendBooks[] = $rRow;
            }
        }
    }

    if (!empty($recommendBooks)) {
        $reply = "📚 **BookMarket 인기 추천 도서 안내**\n\n" .
                 "현재 고객님들께 많은 사랑을 받고 있는 대표 도서를 추천해 드립니다!\n\n";
        foreach ($recommendBooks as $bk) {
            $reply .= "- **[《{$bk['b_name']}》](./book.php?id={$bk['b_id']})**\n";
            $reply .= "  · 저자: {$bk['b_author']} | 가격: **" . number_format($bk['b_unitPrice']) . "원**\n";
            $reply .= "  · 특징: " . sanitizeRagDescription((string)$bk['b_description'], 75) . "...\n";
            $reply .= "  · [🛒 장바구니 바로 담기](action:add_cart:{$bk['b_id']})\n\n";
        }
        $reply .= "더 많은 도서를 보시려면 **[도서 목록(Books)](./books.php)**에서 다양한 분야의 도서를 확인해 보세요!\n\n" .
                  "*(원하시는 책 분야나 제목을 입력하시면 즉시 검색해 드립니다.)*";
        return $reply;
    }

    return "안녕하세요! 온라인 서점 BookMarket입니다. 도서 추천, 재고 및 가격 조회, 배송 안내 등 궁금하신 점을 말씀해 주시면 안내해 드리겠습니다.";
}

// ============================================================================
// [2] 로컬 Ollama LLM 호출 함수 (keep_alive='3m' 자동 해제 + 페이지 이동 카드 연동)
// ============================================================================
/**
 * Ollama 응답 본문에 포함된 도서 링크 경로 오타(./book.php/book.php?id=..., ././book.php?id=...)를 정규화하고,
 * $ragBooks가 제공된 경우 존재하지 않는 가짜 도서코드 링크를 ./books.php로 안전 치환합니다.
 */
function sanitizeOllamaReplyLinks(string $reply, array $ragBooks = []): string {
    // 0) LLM이 백슬래시로 이스케이프한 마크다운 기호(\[, \], \(, \), \_) 및 localhost 절대경로 정규화
    $cleanReply = (string)preg_replace('/\\\\([\[\]\(\)_])/', '$1', trim($reply));
    $cleanReply = (string)preg_replace(
        '/https?:\/\/(?:localhost|127\.0\.0\.1)(?::\d+)?\/bookmarket\/([a-zA-Z0-9_\-]+\.php(?:\?[a-zA-Z0-9_=&%\-\.]*)?)/i',
        './$1',
        $cleanReply
    );

    // 1) ./book.php/book.php?id=..., /book.php/book.php?id=..., ././book.php?id=..., book.php?id=... -> ./book.php?id=...
    $normalized = preg_replace(
        '/(?:\.\/|\/)*(?:book\.php\/)+book\.php\?id=/i',
        './book.php?id=',
        $cleanReply
    );
    $normalized = preg_replace(
        '/(?:\.\/)+book\.php\?id=/i',
        './book.php?id=',
        (string)$normalized
    );

    // 2) 할루시네이션(목록에 없는 가짜 도서코드) 링크가 본문에 포함되면 전체 도서 목록(./books.php)으로 안전 치환
    if (!empty($ragBooks)) {
        $normalized = (string)preg_replace_callback('/\.\/book\.php\?id=([a-zA-Z0-9_\-]+)/i', function ($m) use ($ragBooks) {
            $foundId = strtoupper($m[1]);
            foreach ($ragBooks as $bid => $bk) {
                if (strtoupper($bid) === $foundId) {
                    return './book.php?id=' . $bid;
                }
            }
            return './books.php';
        }, (string)$normalized);
    }

    // 3) [./cart.php], [./books.php](./books.php), 단독 ./cart.php 등 .php 파일명 노출을 친절한 한글 마크다운 링크로 변환
    $pageLabels = [
        'cart.php' => '장바구니',
        'books.php' => '도서 목록',
        'myOrders.php' => '내 주문 조회',
        'trackDelivery.php' => '배송 조회',
        'qnaList.php' => 'Q&A 게시판',
        'qnaWrite.php' => 'Q&A 문의',
        'boardList.php' => '자유 게시판',
        'login.php' => '로그인',
        'addMember.php' => '회원가입',
        'findPassword.php' => '비밀번호 찾기',
        'updateMember.php' => '회원 정보 수정',
        'welcome.php' => '홈',
        'book.php' => '도서 상세 보기',
        'wishlist.php' => '찜 목록',
    ];
    $phpPattern = implode('|', array_map(function ($k) { return preg_quote($k, '/'); }, array_keys($pageLabels)));

    // 3-a) [./cart.php] 또는 [cart.php] (뒤에 (...)가 없는 경우) -> [장바구니](./cart.php)
    $normalized = (string)preg_replace_callback('/\[(?:\.\/)?(' . $phpPattern . ')(\?[a-zA-Z0-9_=&%\-\.]*)?\](?!\()/i', function ($m) use ($pageLabels) {
        $fileKey = $m[1];
        $label = $fileKey;
        foreach ($pageLabels as $k => $v) {
            if (strcasecmp($k, $fileKey) === 0) { $label = $v; $fileKey = $k; break; }
        }
        $qs = $m[2] ?? '';
        return "[{$label}](./{$fileKey}{$qs})";
    }, (string)$normalized);

    // 3-b) [./cart.php](./cart.php) 처럼 라벨에 .php 파일명이 들어간 마크다운 링크 -> [장바구니](./cart.php)
    $normalized = (string)preg_replace_callback('/\[([^\]]*\.php[^\]]*)\]\((\.\/[a-zA-Z0-9_\-]+\.php(?:\?[a-zA-Z0-9_=&%\-\.]*)?)\)/i', function ($m) use ($pageLabels) {
        $url = $m[2];
        $label = '페이지 바로가기';
        foreach ($pageLabels as $k => $v) {
            if (stripos($url, $k) !== false) { $label = $v; break; }
        }
        return "[{$label}]({$url})";
    }, (string)$normalized);

    // 3-c) 본문에 마크다운 없이 단독 노출된 ./cart.php 등 -> [장바구니](./cart.php)
    $normalized = (string)preg_replace_callback('/(^|[\s>])(\.\/(' . $phpPattern . ')(\?[a-zA-Z0-9_=&%\-\.]*)?)(?=[\s.,)!?\]<]|$)/iu', function ($m) use ($pageLabels) {
        $fileKey = $m[3];
        $label = $fileKey;
        foreach ($pageLabels as $k => $v) {
            if (strcasecmp($k, $fileKey) === 0) { $label = $v; $fileKey = $k; break; }
        }
        $qs = $m[4] ?? '';
        return $m[1] . "[{$label}](./{$fileKey}{$qs})";
    }, (string)$normalized);

    // 4) LLM이 잘못 생성하거나 할루시네이션한 내부 action:/명령 프로토콜 문법 제거 (정상 액션 버튼은 서버가 별도 결합)
    $normalized = (string)preg_replace('/\[[^\]]*\]\(\s*action:[^)]*\)/iu', '', (string)$normalized);
    $normalized = (string)preg_replace('/[\[\(]\s*action:[a-z_]+(?::[a-zA-Z0-9_\-]+)*\s*[\]\)]/iu', '', (string)$normalized);
    $normalized = (string)preg_replace('/\baction:[a-z_]+:[a-zA-Z0-9_\-]+/iu', '', (string)$normalized);
    $normalized = (string)preg_replace('/[\[\(]?\s*__(?:ADD_CART|ORDER_NOW|PREPARE_CHECKOUT|CONFIRM_CHECKOUT|ADD_BUNDLE|SYNC_COVERS|BUDGET|ROADMAP|WEATHER|EXT_SEARCH|REQUEST_BOOK)(?::[a-zA-Z0-9_\-]+)?__(?::[a-zA-Z0-9_\-]+)?\s*[\]\)]?/iu', '', (string)$normalized);
    $normalized = (string)preg_replace('/__(.+?)__/u', '**$1**', (string)$normalized);
    $normalized = (string)preg_replace('/[ \t]{2,}/', ' ', (string)$normalized);
    $normalized = (string)preg_replace('/\n{3,}/', "\n\n", (string)$normalized);

    return trim((string)$normalized);
}

function buildOllamaReferencedBooksCard(string $ollamaReply, array $ragBooks, string $userMessage): array {
    $replyLower = mb_strtolower($ollamaReply);
    $msgLower = mb_strtolower($userMessage);
    $matchedBooks = [];

    foreach ($ragBooks as $bid => $bk) {
        $titleLower = mb_strtolower(trim($bk['b_name']));
        $idHit = (mb_strpos($replyLower, mb_strtolower($bid)) !== false);
        $titleHit = ($titleLower !== '' && mb_strpos($replyLower, $titleLower) !== false);
        if ($idHit || $titleHit) {
            $matchedBooks[$bid] = $bk;
        }
    }

    // 본문에 도서명이 직접 언급되지 않았더라도 추천/책 질문이라면 질문 키워드와 일치하는 최상위 도서 매칭
    if (empty($matchedBooks) && preg_match('/(추천|책|도서|교재|입문|공부|살까|골라)/u', $msgLower)) {
        foreach (array_slice($ragBooks, 0, 2, true) as $bid => $bk) {
            $matchedBooks[$bid] = $bk;
        }
    }

    $richHtml = '';
    $navLinksMd = '';
    if (!empty($matchedBooks)) {
        $rowsHtml = '';
        $quickBtns = [];
        foreach (array_slice($matchedBooks, 0, 3, true) as $bid => $bk) {
            $rowsHtml .= function_exists('renderBookCardRow') ? renderBookCardRow($bk) : '';
            $quickBtns[] = "[📖 《{$bk['b_name']}》 페이지 이동](./book.php?id={$bid}) [🛒 바로 담기](action:add_cart:{$bid}) [💳 바로 주문](action:order_now:{$bid})";
        }
        $richHtml = "<div class=\"bm-concierge-card\">"
            . "<div class=\"bm-concierge-card-hdr\">📚 <strong>관련 도서 바로가기</strong></div>"
            . $rowsHtml
            . "</div>";
        $navLinksMd = "\n\n**👉 바로 이동하기:**\n- " . implode("\n- ", $quickBtns);
    }

    // 사이트 메뉴/페이지 이동 요청 시 직접 이동 링크 보강
    $pageMap = [
        '도서 목록|전체 도서|책 목록|서점 구경' => ['📚 도서 목록(Books)', './books.php'],
        '장바구니|카트' => ['🛒 장바구니', './cart.php'],
        'q&a|qna|문의 게시판|질문' => ['❓ Q&A 게시판', './qnaList.php'],
        '자유 게시판|게시판|커뮤니티' => ['📋 게시판', './boardList.php'],
        '내 주문|주문 내역|배송 조회' => ['📦 내 주문 조회', './myOrders.php'],
        '로그인' => ['🔐 로그인', './login.php'],
        '비밀번호\s*찾기|비밀번호\s*재설정|비번\s*찾기' => ['🔑 비밀번호 찾기', './findPassword.php'],
        '회원가입|가입' => ['👤 회원가입', './addMember.php']
    ];
    $extraPageLinks = [];
    foreach ($pageMap as $pattern => $info) {
        if (preg_match('/(' . $pattern . ')/iu', $msgLower) && mb_strpos($ollamaReply, $info[1]) === false) {
            $extraPageLinks[] = "[{$info[0]} 이동]({$info[1]})";
        }
    }
    if (!empty($extraPageLinks)) {
        $navLinksMd .= "\n\n**🔗 요청하신 페이지 바로가기:** " . implode(' · ', $extraPageLinks);
    }

    $cleanedReply = sanitizeOllamaReplyLinks($ollamaReply, $ragBooks);

    return [
        'reply' => $cleanedReply . $navLinksMd,
        'rich_html' => $richHtml
    ];
}

function extractConciergeActionLinks(string $reply): string {
    $lines = preg_split("/\r?\n/", $reply);
    $keptLines = [];
    $seen = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '') continue;
        if (preg_match('/\]\((?:action:[a-z_]+:[a-zA-Z0-9_\-]+|\.\/[a-zA-Z0-9_\-\.\/\?=&%#+]+|https?:\/\/[^\s\)]+)\)/u', $trimmed)) {
            $cleaned = preg_replace('/^👉\s*/u', '', $trimmed);
            if (!isset($seen[$cleaned])) {
                $seen[$cleaned] = true;
                $keptLines[] = $cleaned;
            }
        }
    }
    if (empty($keptLines)) {
        return '';
    }
    return "\n\n**👉 바로가기 / 실행하기:**\n" . implode("\n", array_slice($keptLines, 0, 8));
}

function extractEnhancedKoreanKeywords(string $userMessage): array {
    $msgLower = mb_strtolower($userMessage);
    $cleaned = preg_replace('/(추천|해줘|해주세요|알려줘|있어|있나요|찾아줘|어떤|어때|도서|책|권|판매|관련|쉽게|설명|좋은지|좋은|왜|이유|초보자가|봐도|될까|어울리는)/u', ' ', $msgLower);
    $words = preg_split('/\s+/u', trim((string)$cleaned));
    $keywords = [];
    foreach ($words as $w) {
        $w = trim((string)$w);
        if ($w === '') continue;
        if (mb_strlen($w, 'UTF-8') >= 3) {
            $stripped = preg_replace('/(에서|에게|으로|부터|까지|처럼|보다|이랑|을|를|은|는|이|가|의|로|과|와|도|만|랑)$/u', '', $w);
            if ($stripped !== '' && mb_strlen($stripped, 'UTF-8') >= 2) $w = $stripped;
        }
        if (mb_strlen($w, 'UTF-8') >= 2) $keywords[] = $w;
    }
    $synonyms = [
        'js' => ['javascript', 'html5', '웹'],
        '자바스크립트' => ['javascript', 'html5', '웹'],
        'javascript' => ['html5', '웹'],
        '백엔드' => ['jsp', 'spring', '자바', '웹'],
        '프론트엔드' => ['html5', 'css', '웹'],
        '재테크' => ['경제', '돈', '부자', '투자'],
        '코딩' => ['프로그래밍', '파이썬', '자바', '웹'],
        'ai' => ['인공지능', '머신러닝', '딥러닝', '파이썬'],
        '초보' => ['입문', '기초', 'it'],
        '비전공' => ['입문', '기초', 'it'],
        '비전공자' => ['입문', '기초', 'it'],
        '문학' => ['소설', '인문'],
    ];
    $expanded = $keywords;
    foreach ($keywords as $kw) {
        if (isset($synonyms[$kw])) {
            $expanded = array_merge($expanded, $synonyms[$kw]);
        }
        foreach ($synonyms as $synKey => $synVals) {
            if (mb_strlen($synKey, 'UTF-8') >= 2 && mb_strpos($kw, $synKey) !== false) {
                $expanded = array_merge($expanded, $synVals);
            }
        }
    }
    return array_values(array_unique($expanded));
}

function stripInternalProtocolTokens(string $text): string {
    $cleaned = (string)preg_replace('/\[[^\]]*\]\(\s*action:[^)]*\)/iu', '', $text);
    $cleaned = (string)preg_replace('/[\[\(]\s*action:[a-z_]+(?::[a-zA-Z0-9_\-]+)*\s*[\]\)]/iu', '', $cleaned);
    $cleaned = (string)preg_replace('/\baction:[a-z_]+:[a-zA-Z0-9_\-]+/iu', '', $cleaned);
    $cleaned = (string)preg_replace('/[\[\(]?\s*__(?:ADD_CART|ORDER_NOW|PREPARE_CHECKOUT|CONFIRM_CHECKOUT|ADD_BUNDLE|SYNC_COVERS|BUDGET|ROADMAP|WEATHER|EXT_SEARCH|REQUEST_BOOK)(?::[a-zA-Z0-9_\-]+)?__(?::[a-zA-Z0-9_\-]+)?\s*[\]\)]?/iu', '', $cleaned);
    $cleaned = (string)preg_replace('/[ \t]{2,}/', ' ', $cleaned);
    return trim($cleaned);
}

function humanizeInternalUserMessage(string $userMessage): string {
    if (preg_match('/^__ROADMAP__:([a-z_]+)$/i', $userMessage)) {
        return '선택한 분야의 3단계 학습 로드맵을 친절하게 안내해 주세요.';
    }
    if (preg_match('/^__BUDGET__:([a-z0-9_]+)$/i', $userMessage)) {
        return '선택한 예산에 맞는 추천 도서 조합을 친절하게 안내해 주세요.';
    }
    if (preg_match('/^__WEATHER__:(.+)$/iu', $userMessage)) {
        return '현재 날씨에 어울리는 추천 도서를 친절하게 안내해 주세요.';
    }
    if (preg_match('/^__EXT_SEARCH__:(.+)$/iu', $userMessage)) {
        return '외부 서점 검색 결과를 친절하게 요약해 주세요.';
    }
    if (preg_match('/^__[A-Z_]+__/i', $userMessage)) {
        return '요청하신 도서 정보를 친절하게 안내해 주세요.';
    }
    return $userMessage;
}

function sanitizeRagDescription(string $desc, int $maxLen = 110): string {
    $clean = strip_tags($desc);
    // 마크다운 피싱 링크([텍스트](URL))를 일반 텍스트로 평탄화하고 원시 URL 제거
    $clean = (string)preg_replace('/\[([^\]]+)\]\([^)]*\)/u', '$1', $clean);
    $clean = (string)preg_replace('/https?:\/\/\S+/iu', '', $clean);
    $clean = stripInternalProtocolTokens($clean);
    // 간접 프롬프트 인젝션(Indirect Prompt Injection) 지시문 무력화
    $clean = (string)preg_replace('/(ignore\s+(?:all\s+)?(?:previous|prior)\s+instructions|(?:system|reveal)\s+prompt|이전\s*(?:모든\s*)?지시(?:사항)?\s*(?:를\s*)?무시|시스템\s*프롬프트)/iu', '', $clean);
    $clean = str_replace(['[', ']'], ['(', ')'], $clean);
    $clean = trim((string)preg_replace('/\s+/u', ' ', $clean));
    if ($maxLen > 0 && mb_strlen($clean, 'UTF-8') > $maxLen) {
        $clean = mb_substr($clean, 0, $maxLen, 'UTF-8');
    }
    return $clean;
}

function prepareOllamaChatRequest(string $userMessage, string $systemPrompt, $conn = null, string $toolContext = '', array $chatHistory = [], array $pageContext = []): array {
    $ragContext = "";
    $books = [];

    // 현재 로그인/장바구니/열람 중인 도서 컨텍스트 구성
    $statusLines = [];
    if (!empty($_SESSION['sessionId'])) {
        $uName = trim((string)($_SESSION['sessionName'] ?? $_SESSION['sessionId']));
        $statusLines[] = "- 로그인 회원: {$uName} ({$_SESSION['sessionId']})";
    } else {
        $statusLines[] = "- 로그인 상태: 비로그인 (주문·배송조회는 로그인 필요)";
    }
    if (function_exists('getCartSummaryMetrics')) {
        $cm = getCartSummaryMetrics();
        if ($cm['count'] > 0) {
            $cartNames = [];
            foreach (array_slice($cm['items'], 0, 5) as $ci) {
                $cartNames[] = "{$ci['name']}({$ci['quantity']}권)";
            }
            $statusLines[] = "- 현재 장바구니 ({$cm['count']}권, " . number_format($cm['totalPrice']) . "원): " . implode(', ', $cartNames);
        }
    }

    $currentBookId = trim((string)($pageContext['book_id'] ?? ''));
    if ($currentBookId !== '' && $conn) {
        $stmtCur = mysqli_prepare($conn, "SELECT b_id, b_name, b_author, b_category, b_description, b_unitPrice, b_unitsInStock, b_fileName FROM book WHERE b_id = ? LIMIT 1");
        if ($stmtCur) {
            mysqli_stmt_bind_param($stmtCur, "s", $currentBookId);
            mysqli_stmt_execute($stmtCur);
            $resCur = mysqli_stmt_get_result($stmtCur);
            if ($curBook = mysqli_fetch_assoc($resCur)) {
                $books[$curBook['b_id']] = $curBook;
                $descCur = sanitizeRagDescription((string)($curBook['b_description'] ?? ''), 140);
                $statusLines[] = "- [현재 고객이 보고 있는 도서]: {$curBook['b_name']} (코드:{$curBook['b_id']}, 저자:{$curBook['b_author']}, 분류:{$curBook['b_category']}, 가격:" . number_format((int)$curBook['b_unitPrice']) . "원, 재고:{$curBook['b_unitsInStock']}권, 소개:{$descCur})";
            }
            mysqli_stmt_close($stmtCur);
        }
    }
    if (!empty($statusLines)) {
        $ragContext .= "\n[현재 고객 상태]\n" . implode("\n", $statusLines) . "\n";
    }

    if ($toolContext !== '') {
        $cleanToolContext = stripInternalProtocolTokens($toolContext);
        if ($cleanToolContext !== '') {
            $ragContext .= "\n[실시간 서점 조회 데이터]\n" . $cleanToolContext . "\n";
        }
    } elseif ($conn) {
        $keywords = extractEnhancedKoreanKeywords($userMessage);
        $sqlWithRating = "SELECT b.b_id, b.b_name, b.b_author, b.b_category, b.b_description, b.b_unitPrice, b.b_unitsInStock, b.b_fileName, rv.avg_rating, rv.rev_cnt FROM book b LEFT JOIN (SELECT b_id, ROUND(AVG(rating), 1) AS avg_rating, COUNT(*) AS rev_cnt FROM book_review GROUP BY b_id) rv ON rv.b_id = b.b_id ORDER BY b.b_unitsInStock DESC, b.b_id ASC";
        $resAll = @mysqli_query($conn, $sqlWithRating);
        if (!$resAll) {
            $resAll = @mysqli_query($conn, "SELECT b_id, b_name, b_author, b_category, b_description, b_unitPrice, b_unitsInStock, b_fileName FROM book ORDER BY b_unitsInStock DESC, b_id ASC");
        }
        $scoredList = [];
        $seenNames = [];
        if ($resAll) {
            while ($r = mysqli_fetch_assoc($resAll)) {
                $nKey = mb_strtolower(trim($r['b_name']));
                if (isset($seenNames[$nKey])) continue;
                $seenNames[$nKey] = true;

                $score = ($currentBookId !== '' && $r['b_id'] === $currentBookId) ? 50 : 0;
                $nameLow = mb_strtolower($r['b_name']);
                $catAuthLow = mb_strtolower($r['b_category'] . ' ' . $r['b_author']);
                $descLow = mb_strtolower((string)($r['b_description'] ?? ''));
                foreach ($keywords as $kw) {
                    if (mb_strpos($nameLow, $kw) !== false) $score += 10;
                    elseif (mb_strpos($catAuthLow, $kw) !== false) $score += 5;
                    elseif (mb_strpos($descLow, $kw) !== false) $score += 2;
                }
                $r['_score'] = $score;
                $scoredList[] = $r;
            }
        }

        usort($scoredList, function ($a, $b) {
            if ($a['_score'] !== $b['_score']) return ($b['_score'] > $a['_score']) ? 1 : -1;
            return ((int)$b['b_unitsInStock'] > (int)$a['b_unitsInStock']) ? 1 : -1;
        });

        foreach (array_slice($scoredList, 0, 5) as $r) {
            $books[$r['b_id']] = $r;
        }

        if (!empty($books)) {
            $ragContext .= "\n[BookMarket 판매 도서 목록]\n";
            foreach ($books as $b) {
                $priceStr = number_format((int)$b['b_unitPrice']);
                $ratingStr = (!empty($b['rev_cnt']) && (int)$b['rev_cnt'] > 0) ? ", 평점:★{$b['avg_rating']}({$b['rev_cnt']}건)" : "";
                $descSnippet = sanitizeRagDescription((string)($b['b_description'] ?? ''), 110);
                $ragContext .= "- {$b['b_name']} (코드:{$b['b_id']}, 분야:{$b['b_category']}, 저자:{$b['b_author']}, 가격:{$priceStr}원, 재고:{$b['b_unitsInStock']}권{$ratingStr}, 링크:./book.php?id={$b['b_id']}) — 소개: {$descSnippet}\n";
            }
        }
        $ragContext .= "\n[BookMarket 주요 페이지 링크]\n"
                     . "- 도서 전체 목록: ./books.php | 장바구니: ./cart.php | Q&A 게시판: ./qnaList.php\n"
                     . "- 자유 게시판: ./boardList.php | 내 주문 조회: ./myOrders.php | 배송 조회: ./trackDelivery.php | 로그인: ./login.php | 회원가입: ./addMember.php\n";
    }

    $toolInstruction = ($toolContext !== '')
        ? "\n중요: 위 [실시간 서점 조회 데이터]에 기재된 정확한 도서명·도서코드·개별 가격·합계 금액·주문/장바구니 수치를 임의로 암산하거나 변형하지 말고 그대로 인용해 자연스러운 한국어로 요약 안내하세요. 데이터에 없는 사실이나 임의의 도서·코드를 지어내지 마세요. 내부 명령어(__ROADMAP__, action: 등)나 절대 URL(http://localhost/...)은 절대 출력하지 마세요."
        : "\n중요: 도서를 추천할 때는 반드시 위 [BookMarket 판매 도서 목록]에 있는 정확한 도서명·코드·가격·소개와 링크([《도서명》](./book.php?id=도서코드))만 사용하고, 다른 책의 설명이나 목록에 없는 도서·코드를 절대 지어내지 마세요. 내부 명령어(__ROADMAP__, action: 등)나 절대 URL(http://localhost/...)은 절대 출력하지 마세요.";

    $messages = [
        ['role' => 'system', 'content' => trim($systemPrompt) . "\n" . $ragContext . $toolInstruction]
    ];

    if (!empty($chatHistory) && is_array($chatHistory)) {
        foreach (array_slice($chatHistory, -6) as $turn) {
            $role = (($turn['role'] ?? '') === 'user') ? 'user' : 'assistant';
            $txt = '';
            if (isset($turn['parts'][0]['text'])) $txt = (string)$turn['parts'][0]['text'];
            elseif (isset($turn['content'])) $txt = (string)$turn['content'];
            $txt = stripInternalProtocolTokens(trim(preg_replace('/\s+/u', ' ', strip_tags($txt))));
            if ($txt !== '') {
                if (mb_strlen($txt, 'UTF-8') > 220) $txt = mb_substr($txt, 0, 220, 'UTF-8') . '...';
                $messages[] = ['role' => $role, 'content' => $txt];
            }
        }
    }
    $messages[] = ['role' => 'user', 'content' => humanizeInternalUserMessage($userMessage)];

    return ['messages' => $messages, 'books' => $books];
}

function buildOllamaPayload(array $messages, bool $stream): array {
    return [
        'model' => defined('OLLAMA_MODEL') ? OLLAMA_MODEL : 'qwen2.5:3b',
        'messages' => $messages,
        'stream' => $stream,
        'keep_alive' => defined('OLLAMA_KEEP_ALIVE') ? OLLAMA_KEEP_ALIVE : '3m',
        'options' => [
            'temperature' => 0.3,
            'num_predict' => 480,
            'num_ctx' => 4096,
            'repeat_penalty' => 1.12
        ]
    ];
}

function callOllamaLocal($userMessage, $systemPrompt, $conn = null, string $toolContext = '', array $chatHistory = [], bool $attachRagCard = true, array $pageContext = []): ?array {
    if (!defined('OLLAMA_API_URL')) return null;
    @set_time_limit(90);

    $prep = prepareOllamaChatRequest($userMessage, $systemPrompt, $conn, $toolContext, $chatHistory, $pageContext);
    $payload = buildOllamaPayload($prep['messages'], false);

    $ch = curl_init(OLLAMA_API_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT => 60,
        CURLOPT_CONNECTTIMEOUT => 2,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200 && !empty($response)) {
        $data = json_decode($response, true);
        $rawText = trim((string)($data['message']['content'] ?? $data['response'] ?? ''));
        if ($rawText !== '') {
            if (!$attachRagCard) {
                return ['reply' => sanitizeOllamaReplyLinks($rawText), 'rich_html' => ''];
            }
            return buildOllamaReferencedBooksCard($rawText, $prep['books'], $userMessage);
        }
    }
    return null;
}

function emitNdjsonEvent(array $payload): void {
    echo json_encode($payload, JSON_UNESCAPED_UNICODE) . "\n";
    @flush();
}

function streamOllamaLocal(string $userMessage, string $systemPrompt, $conn = null, string $toolContext = '', array $chatHistory = [], bool $attachRagCard = true, array $pageContext = [], array $metaExtra = [], string $postActionLinks = ''): bool {
    @set_time_limit(90);
    $prep = prepareOllamaChatRequest($userMessage, $systemPrompt, $conn, $toolContext, $chatHistory, $pageContext);

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    @ini_set('output_buffering', 'off');
    @ini_set('zlib.output_compression', '0');

    header('Content-Type: application/x-ndjson; charset=utf-8');
    header('Cache-Control: no-cache, no-transform');
    header('X-Accel-Buffering: no');

    $ollamaLabel = '🤖 북마켓 챗봇 (Ollama · Qwen2.5 3B)';
    emitNdjsonEvent(array_merge([
        'type' => 'meta',
        'engine' => 'ollama',
        'engine_label' => $ollamaLabel,
        'rich_html' => (string)($metaExtra['rich_html'] ?? ''),
    ], array_intersect_key($metaExtra, ['cart_action' => true, 'tool_engine' => true])));

    $fullReply = '';
    if (defined('OLLAMA_API_URL') && function_exists('curl_init')) {
        $payload = buildOllamaPayload($prep['messages'], true);
        $lineBuf = '';
        $ch = curl_init(OLLAMA_API_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => 75,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_WRITEFUNCTION => function ($chHandle, $chunk) use (&$lineBuf, &$fullReply) {
                $lineBuf .= $chunk;
                while (($pos = strpos($lineBuf, "\n")) !== false) {
                    $line = trim(substr($lineBuf, 0, $pos));
                    $lineBuf = substr($lineBuf, $pos + 1);
                    if ($line === '') continue;
                    $ev = json_decode($line, true);
                    if (!is_array($ev)) continue;
                    $delta = (string)($ev['message']['content'] ?? $ev['response'] ?? '');
                    if ($delta !== '') {
                        $fullReply .= $delta;
                        emitNdjsonEvent(['type' => 'token', 'text' => $delta]);
                    }
                }
                return strlen($chunk);
            }
        ]);
        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($httpCode !== 200) {
            $fullReply = '';
        }
    }

    $fullReply = trim($fullReply);
    if ($fullReply !== '') {
        $finalRichHtml = (string)($metaExtra['rich_html'] ?? '');
        $finalReply = sanitizeOllamaReplyLinks($fullReply);
        if ($attachRagCard) {
            $rag = buildOllamaReferencedBooksCard($finalReply, $prep['books'], $userMessage);
            $finalReply = $rag['reply'];
            if ($finalRichHtml === '') $finalRichHtml = $rag['rich_html'];
        } elseif ($postActionLinks !== '') {
            $finalReply .= $postActionLinks;
        }
        $donePayload = array_merge($metaExtra, [
            'type' => 'done',
            'reply' => $finalReply,
            'rich_html' => $finalRichHtml,
            'engine' => 'ollama',
            'engine_label' => $ollamaLabel,
        ]);
        unset($donePayload['fallback_reply']);
        emitNdjsonEvent($donePayload);
        return true;
    }

    // Ollama 미응답 시 기존 도구 결과 또는 로컬 PHP DB-RAG 엔진으로 자동 폴백
    $fallbackReply = (string)($metaExtra['fallback_reply'] ?? '');
    $fallbackEngine = ($fallbackReply !== '') ? (string)($metaExtra['tool_engine'] ?? 'concierge') : 'local_fallback';
    $fallbackLabel = ($fallbackReply !== '') ? (string)($metaExtra['fallback_label'] ?? '🏠 로컬 지능형 엔진') : '🏠 로컬 지능형 엔진 (자동 폴백)';
    if ($fallbackReply === '') {
        $fallbackReply = generateLocalReply($userMessage, $conn);
    }
    $donePayload = array_merge($metaExtra, [
        'type' => 'done',
        'reply' => $fallbackReply,
        'engine' => $fallbackEngine,
        'engine_label' => $fallbackLabel,
    ]);
    unset($donePayload['fallback_reply'], $donePayload['fallback_label']);
    emitNdjsonEvent($donePayload);
    return true;
}

