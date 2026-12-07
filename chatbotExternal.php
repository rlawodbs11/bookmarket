<?php
/**
 * BookMarket 외부 서비스 연동(Open-Meteo 기상, YES24/OpenLibrary 검색, 입고요청) 모듈
 */
require_once __DIR__ . '/env.php';

// ============================================================================
// [외부 연동 공통] HTTP GET cURL 요청 헬퍼
// ============================================================================
function fetchExternalHttpGet(string $url, int $timeout = 7): array {
    if (!function_exists('curl_init')) return ['code' => 0, 'body' => ''];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) BookMarket/1.0'
    ]);
    bm_apply_curl_ssl_options($ch);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => is_string($body) ? $body : ''];
}

// ============================================================================
// [외부 연동 #1] 실시간 기상 Open-Meteo API 연동 (날씨 맞춤 도서 추천)
// ============================================================================
function fetchLiveWeatherByCity(string $cityQuery): ?array {
    $cities = [
        '서울' => [37.5665, 126.9780], '부산' => [35.1796, 129.0756], '인천' => [37.4563, 126.7052],
        '대구' => [35.8714, 128.6014], '대전' => [36.3504, 127.3845], '광주' => [35.1595, 126.8526],
        '울산' => [35.5384, 129.3114], '제주' => [33.4996, 126.5312], '수원' => [37.2636, 127.0286],
        '춘천' => [37.8813, 127.7298], '전주' => [35.8242, 127.1480], '청주' => [36.6424, 127.4890]
    ];
    $enAlias = [
        'seoul' => '서울', 'busan' => '부산', 'incheon' => '인천', 'daegu' => '대구',
        'daejeon' => '대전', 'gwangju' => '광주', 'ulsan' => '울산', 'jeju' => '제주',
        'suwon' => '수원', 'chuncheon' => '춘천', 'jeonju' => '전주', 'cheongju' => '청주'
    ];

    $key = mb_strtolower(trim($cityQuery));
    $key = $enAlias[$key] ?? $key;
    $lat = 37.5665;
    $lon = 126.9780;
    $cityLabel = '서울';

    if (isset($cities[$key])) {
        list($lat, $lon) = $cities[$key];
        $cityLabel = $key;
    } elseif ($key !== '') {
        // 기본 목록에 없는 국내/해외 도시명은 Open-Meteo Geocoding API로 좌표 실시간 조회
        $geoRes = fetchExternalHttpGet('https://geocoding-api.open-meteo.com/v1/search?name=' . urlencode($cityQuery) . '&count=1&language=ko&format=json', 5);
        if ($geoRes['code'] === 200 && $geoRes['body'] !== '') {
            $gd = json_decode($geoRes['body'], true);
            if (!empty($gd['results'][0]['latitude'])) {
                $lat = (float)$gd['results'][0]['latitude'];
                $lon = (float)$gd['results'][0]['longitude'];
                $cityLabel = (string)($gd['results'][0]['name'] ?? $cityQuery);
            }
        }
    }

    $res = fetchExternalHttpGet("https://api.open-meteo.com/v1/forecast?latitude={$lat}&longitude={$lon}&current=temperature_2m,relative_humidity_2m,weather_code,is_day,wind_speed_10m&timezone=Asia%2FSeoul", 6);
    if ($res['code'] !== 200 || $res['body'] === '') return null;
    $json = json_decode($res['body'], true);
    if (empty($json['current'])) return null;

    $cur = $json['current'];
    $temp = (float)($cur['temperature_2m'] ?? 0);
    $humidity = (int)($cur['relative_humidity_2m'] ?? 0);
    $wcode = (int)($cur['weather_code'] ?? 0);
    $isDay = (int)($cur['is_day'] ?? 1);
    $wind = (float)($cur['wind_speed_10m'] ?? 0);

    // WMO 기상 코드를 한국어 날씨, 이모지, 맞춤 도서 분위기 코멘트로 매핑
    if (in_array($wcode, [51, 53, 55, 56, 57, 61, 63, 65, 66, 67, 80, 81, 82, 95, 96, 99], true)) {
        list($emoji, $condText, $catFilter, $moodNote) = ['🌧️', '비 / 소나기', '/(소설|인문|시|희곡|문학)/u', '비 오는 날에는 차분하게 몰입하기 좋은 인문·소설 도서가 잘 어울립니다.'];
    } elseif (in_array($wcode, [71, 73, 75, 77, 85, 86], true)) {
        list($emoji, $condText, $catFilter, $moodNote) = ['❄️', '눈 / 겨울 날씨', '/(인문|소설|경제)/u', '눈 내리는 날 따뜻하게 읽기 좋은 인문·소설 추천 도서입니다.'];
    } elseif ($isDay === 0) {
        list($emoji, $condText, $catFilter, $moodNote) = ['🌙', ($wcode <= 1) ? '맑은 밤' : '구름 낀 밤', '/(it|프로그래밍|소설|인문)/iu', '고요한 밤 시간에 깊이 있게 읽기 좋은 IT·인문 도서를 골라봤습니다.'];
    } elseif ($wcode <= 2 && $temp >= 18) {
        list($emoji, $condText, $catFilter, $moodNote) = ['☀️', ($wcode === 0) ? '화창하게 맑음' : '구름 조금 맑음', '/(경제|인문|소설)/u', '포근하고 화창한 날씨에 기분 좋게 펼치기 좋은 추천 도서입니다.'];
    } else {
        list($emoji, $condText, $catFilter, $moodNote) = [($wcode <= 2) ? '🌤️' : '☁️', ($wcode <= 2) ? '선선하고 맑음' : '구름 많음/흐림', '/(it|프로그래밍|경제|인문)/iu', '집중하기 좋은 차분한 날씨에 어울리는 도서를 추천해 드립니다.'];
    }

    return [
        'city' => $cityLabel, 'temp' => $temp, 'humidity' => $humidity, 'wind' => $wind,
        'weather_code' => $wcode, 'is_day' => $isDay, 'emoji' => $emoji,
        'condition' => $condText, 'catFilter' => $catFilter, 'moodNote' => $moodNote
    ];
}

function handleWeatherBookConcierge(string $msg, $conn): ?array {
    $msgLower = mb_strtolower($msg);
    $cityCandidate = '';

    if (preg_match('/^__WEATHER__:([a-z0-9_가-힣]+)$/iu', $msg, $wm)) {
        $cityCandidate = trim($wm[1]);
    } elseif (preg_match('/(날씨|기온|기상|오늘\s*(?:비|눈)|(?:비|눈)\s*(?:와|오나))/u', $msgLower)) {
        if (preg_match('/(서울|부산|인천|대구|대전|광주|울산|제주|수원|춘천|전주|청주|도쿄|뉴욕|런던|파리)/u', $msg, $cm)) {
            $cityCandidate = $cm[1];
        } else {
            $cityCandidate = '서울';
        }
    } else {
        return null;
    }

    $weather = fetchLiveWeatherByCity($cityCandidate);
    if ($weather === null) {
        return [
            'reply' => "⚠️ 현재 외부 기상 API(`Open-Meteo`) 연결이 원활하지 않습니다. 잠시 후 다시 시도해 주세요!",
            'engine' => 'concierge_weather',
            'engine_label' => '🌦️ 실시간 날씨 · Open-Meteo API'
        ];
    }

    // 날씨 분위기에 맞는 보유 도서 2권 조회
    $recBooks = [];
    if ($conn) {
        $res = @mysqli_query($conn, "SELECT b_id, b_name, b_author, b_unitPrice, b_category, b_fileName FROM book WHERE b_unitsInStock > 0 ORDER BY b_id ASC");
        $matched = [];
        $fallback = [];
        if ($res) {
            $seen = [];
            while ($r = mysqli_fetch_assoc($res)) {
                $nKey = mb_strtolower(trim($r['b_name']));
                if (isset($seen[$nKey])) continue;
                $seen[$nKey] = true;
                if (preg_match($weather['catFilter'], $r['b_category'])) {
                    $matched[] = $r;
                } else {
                    $fallback[] = $r;
                }
            }
        }
        $pool = !empty($matched) ? $matched : $fallback;
        if (count($pool) > 2) {
            // 같은 날씨라도 다양하게 추천하되 일관된 상위 후보 선택
            $recBooks = array_slice($pool, 0, 2);
        } else {
            $recBooks = $pool;
        }
    }

    $booksHtml = '';
    $booksMd = '';
    foreach ($recBooks as $bk) {
        $priceFmt = number_format((int)$bk['b_unitPrice']);
        $booksHtml .= renderBookCardRow($bk);
        $booksMd .= "- **[《{$bk['b_name']}》](./book.php?id={$bk['b_id']})** ({$priceFmt}원) [🛒 바로 담기](action:add_cart:{$bk['b_id']}) [💳 바로 주문](action:order_now:{$bk['b_id']})\n";
    }

    $safeCity = escHtml($weather['city']);
    $safeCond = escHtml($weather['condition']);
    $richHtml = "<div class=\"bm-concierge-card\">"
        . "<div class=\"bm-concierge-card-hdr\">{$weather['emoji']} <strong>{$safeCity} 실시간 기상</strong> <span class=\"badge bg-primary-subtle text-primary\">Open-Meteo 연동</span></div>"
        . "<div class=\"p-2 px-3 bg-white border-bottom small d-flex justify-content-between align-items-center\">"
        . "<span>현재 <strong>{$weather['temp']}°C</strong> · {$safeCond}</span>"
        . "<span class=\"text-muted\">습도 {$weather['humidity']}% · 바람 {$weather['wind']}km/h</span></div>{$booksHtml}</div>";

    $reply = "{$weather['emoji']} **{$weather['city']} 현재 실시간 날씨 ({$weather['temp']}°C, {$weather['condition']})**\n\n"
           . "{$weather['moodNote']}\n\n**📚 오늘 날씨 추천 도서:**\n{$booksMd}\n"
           . "[🌦️ 서울](action:weather:seoul) [🌊 부산](action:weather:busan) [🍊 제주](action:weather:jeju)";

    return conciergeReply($reply, 'concierge_weather', '🌦️ 실시간 날씨 · Open-Meteo API', [
        'rich_html' => $richHtml,
        'weather_data' => [
            'city' => $weather['city'], 'temp' => $weather['temp'],
            'humidity' => $weather['humidity'], 'wind' => $weather['wind'], 'condition' => $weather['condition']
        ]
    ]);
}

// ============================================================================
// [외부 연동 #2] 외부 서점(YES24 + Open Library) 실시간 검색 & 3사 비교 + 입고 요청
// ============================================================================
function searchYes24ExternalBooks(string $query, int $limit = 3): array {
    $res = fetchExternalHttpGet('https://www.yes24.com/Product/Search?domain=ALL&query=' . urlencode($query), 8);
    if ($res['code'] !== 200 || $res['body'] === '') return [];

    $results = [];
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $res['body']);
    $xpath = new DOMXPath($dom);
    $items = $xpath->query('//li[@data-goods-no]');
    if (!$items) return [];

    $xt = function ($q, $ctx, $def = '') use ($xpath) {
        $n = $xpath->query($q, $ctx)->item(0);
        $v = trim(preg_replace('/\s+/', ' ', $n ? $n->textContent : ''));
        return $v !== '' ? $v : $def;
    };

    for ($i = 0; $i < $items->length && count($results) < $limit; $i++) {
        $li = $items->item($i);
        $gno = trim($li->getAttribute('data-goods-no'));
        if (!ctype_digit($gno)) continue;
        $title = $xt('.//a[contains(@class,"gd_name")]', $li);
        if ($title === '') continue;
        $price = $xt('.//strong[contains(@class,"txt_num")]', $li, '가격 정보 없음');
        if (strpos($price, '원') === false) $price .= '원';

        $results[] = [
            'source' => 'YES24',
            'title' => mb_substr($title, 0, 60, 'UTF-8'),
            'author' => mb_substr($xt('.//span[contains(@class,"info_auth")]', $li, '저자 미상'), 0, 35, 'UTF-8'),
            'publisher' => mb_substr($xt('.//span[contains(@class,"info_pub")]', $li, '출판사'), 0, 25, 'UTF-8'),
            'price' => $price,
            'thumb' => "https://image.yes24.com/goods/{$gno}/M",
            'link' => "https://www.yes24.com/Product/Goods/{$gno}"
        ];
    }
    return $results;
}

function searchOpenLibraryExternalBooks(string $query, int $limit = 3): array {
    $res = fetchExternalHttpGet('https://openlibrary.org/search.json?q=' . urlencode($query) . '&limit=' . $limit, 7);
    if ($res['code'] !== 200 || $res['body'] === '') return [];
    $json = json_decode($res['body'], true);
    if (empty($json['docs']) || !is_array($json['docs'])) return [];

    $results = [];
    foreach (array_slice($json['docs'], 0, $limit) as $doc) {
        $title = trim((string)($doc['title'] ?? ''));
        if ($title === '') continue;
        $authors = !empty($doc['author_name']) && is_array($doc['author_name']) ? implode(', ', array_slice($doc['author_name'], 0, 2)) : 'Unknown';
        $pubYear = (string)($doc['first_publish_year'] ?? '');
        $coverId = (string)($doc['cover_i'] ?? '');
        $workKey = (string)($doc['key'] ?? '');

        $results[] = [
            'source' => 'Open Library',
            'title' => mb_substr($title, 0, 60, 'UTF-8'),
            'author' => mb_substr($authors, 0, 35, 'UTF-8'),
            'publisher' => $pubYear !== '' ? "초판 {$pubYear}년" : '해외 원서 DB',
            'price' => '해외 서지 정보',
            'thumb' => ctype_digit($coverId) ? "https://covers.openlibrary.org/b/id/{$coverId}-M.jpg" : '',
            'link' => ($workKey !== '' && $workKey[0] === '/') ? ('https://openlibrary.org' . $workKey) : 'https://openlibrary.org'
        ];
    }
    return $results;
}

function handleExternalBookSearch(string $msg, $conn): ?array {
    $msgLower = mb_strtolower($msg);
    $query = '';

    if (preg_match('/^__EXT_SEARCH__:(.+)$/iu', $msg, $em)) {
        $arg = trim($em[1]);
        $query = ($arg === 'last') ? trim((string)($_SESSION['last_ext_book_query'] ?? '해리포터')) : (($arg === 'harry') ? '해리포터' : $arg);
    } elseif (preg_match('/(외부\s*(?:서점|검색|도서)|타\s*서점|교보|알라딘|구글\s*북스|오픈\s*라이브러리|해외\s*서점|없는\s*책|가격\s*비교)/u', $msgLower)) {
        $cleaned = preg_replace('/(외부\s*(?:서점|도서|책)?(?:에서)?|타\s*서점(?:에서)?|교보문고|교보|알라딘|구글\s*북스|오픈\s*라이브러리|해외\s*서점|없는\s*책|외부\s*검색|가격\s*비교|찾아줘|검색해줘|검색|알려줘|있어|있나요|도서|책|:)/u', ' ', $msg);
        $query = trim(preg_replace('/\s+/u', ' ', $cleaned));
        if (mb_strlen($query, 'UTF-8') < 2) $query = '해리포터';
    } else {
        return null;
    }

    $query = mb_substr($query, 0, 50, 'UTF-8');
    $_SESSION['last_ext_book_query'] = $query;

    // 1차 YES24 실시간 검색 -> 결과 없으면 2차 Open Library 글로벌 API 조회
    $extBooks = searchYes24ExternalBooks($query, 3);
    if (empty($extBooks)) $extBooks = searchOpenLibraryExternalBooks($query, 3);

    $encQ = urlencode($query);
    $storeLinks = "[YES24](https://www.yes24.com/Product/Search?domain=ALL&query={$encQ}) · "
                . "[교보문고](https://search.kyobobook.co.kr/search?keyword={$encQ}) · "
                . "[알라딘](https://www.aladin.co.kr/search/wsearchresult.aspx?SearchTarget=All&SearchWord={$encQ})";

    if (empty($extBooks)) {
        return conciergeReply(
            "🌐 **외부 서점 실시간 검색 결과 (`{$query}`)**\n\n외부 서점 응답이 일시적으로 지연되었거나 일치하는 도서를 찾지 못했습니다. 아래 서점 바로가기에서 직접 확인해 보세요!\n\n👉 {$storeLinks}\n\n[📥 우리 서점에 입고 요청하기](action:request_book:last)",
            'concierge_external', '🌐 외부 서점 Live 검색', ['external_results' => []]
        );
    }

    $itemsHtml = '';
    $itemsMd = '';
    foreach ($extBooks as $idx => $eb) {
        $safeTitle = escHtml($eb['title']);
        $safeThumb = $eb['thumb'] !== '' ? escHtml(sanitizeHttpUrl($eb['thumb'])) : '';
        $thumbEl = $safeThumb !== '' ? "<img src=\"{$safeThumb}\" alt=\"{$safeTitle}\" class=\"bm-concierge-thumb\">" : '<div class="bm-concierge-thumb-empty">🌐</div>';

        $itemsHtml .= "<div class=\"bm-concierge-row\">{$thumbEl}<div class=\"bm-concierge-info\">"
            . "<a href=\"" . escHtml(sanitizeHttpUrl($eb['link'])) . "\" target=\"_blank\" rel=\"noopener noreferrer\" class=\"bm-concierge-title\">{$safeTitle}</a>"
            . "<div class=\"bm-concierge-meta\">" . escHtml($eb['author']) . " · " . escHtml($eb['publisher']) . "</div>"
            . "<div class=\"bm-concierge-meta\"><strong class=\"text-danger\">" . escHtml($eb['price']) . "</strong> <span class=\"badge bg-light text-secondary border\">" . escHtml($eb['source']) . "</span></div>"
            . "</div></div>";

        $itemsMd .= ($idx + 1) . ". **[{$eb['title']}]({$eb['link']})** — {$eb['price']} ({$eb['source']})\n";
    }

    $richHtml = "<div class=\"bm-concierge-card\">"
        . "<div class=\"bm-concierge-card-hdr\">🌐 <strong>외부 서점 검색: " . escHtml($query) . "</strong> <span class=\"badge bg-success-subtle text-success\">실시간</span></div>"
        . "{$itemsHtml}</div>";

    return conciergeReply(
        "🌐 **'{$query}' 외부 서점 실시간 조회 결과입니다!**\n\n{$itemsMd}\n**🔎 국내 3대 서점 바로 비교하기:** {$storeLinks}\n\n[📥 우리 서점에 입고 요청하기](action:request_book:last)",
        'concierge_external', '🌐 외부 서점 Live 검색',
        ['rich_html' => $richHtml, 'external_results' => $extBooks, 'external_query' => $query]
    );
}

function handleBookStockRequest($conn, string $msg): array {
    $sessionId = trim((string)($_SESSION['sessionId'] ?? ''));
    if ($sessionId === '') {
        return conciergeReply(
            "🔒 **입고 요청을 등록하려면 로그인이 필요합니다**\n\n로그인 후 `[📥 우리 서점에 입고 요청하기]`를 누르시면 Q&A 게시판에 자동으로 입고 신청이 접수됩니다.\n\n👉 [🔐 로그인 하러가기](./login.php)",
            'concierge_external', '🛡️ 입고 요청 안내'
        );
    }

    $bookTitle = trim((string)($_SESSION['last_ext_book_query'] ?? ''));
    if ($bookTitle === '' && preg_match('/입고\s*(?:요청|신청)\s*[:：]?\s*(.+)$/u', $msg, $m)) {
        $bookTitle = trim($m[1]);
    }
    $bookTitle = mb_substr($bookTitle !== '' ? $bookTitle : '외부 도서', 0, 50, 'UTF-8');

    if (!$conn) {
        return conciergeReply("⚠️ 데이터베이스 연결 오류로 입고 요청을 저장하지 못했습니다.", 'concierge_external', '📥 도서 입고 요청');
    }

    $memberName = trim((string)($_SESSION['sessionName'] ?? '')) ?: $sessionId;
    $qTitle = "[입고 요청] 《{$bookTitle}》 도서 입고 신청합니다.";
    $qContent = "AI 챗봇 외부 서점 검색을 통해 확인한 《{$bookTitle}》 도서의 BookMarket 신규 입고를 요청합니다.";
    $now = date('Y/m/d H:i:s');
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);

    $stmt = mysqli_prepare($conn, "INSERT INTO qna (b_id, b_name, id, name, title, content, is_secret, status, regist_day, ip) VALUES (NULL, NULL, ?, ?, ?, ?, 'N', '대기중', ?, ?)");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ssssss", $sessionId, $memberName, $qTitle, $qContent, $now, $ip);
        $ok = mysqli_stmt_execute($stmt);
        $newQnaId = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);

        if ($ok && $newQnaId > 0) {
            return conciergeReply(
                "📥 **도서 입고 요청이 Q&A 게시판에 정상 접수되었습니다!**\n\n- 요청 도서: **《{$bookTitle}》**\n- 접수 번호: **#{$newQnaId}** (상태: 대기중)\n\n👉 [📋 등록된 입고 요청글 확인하기](./qnaView.php?q_id={$newQnaId})",
                'concierge_external', '📥 도서 입고 요청 완료', ['qna_id' => $newQnaId]
            );
        }
    }

    return conciergeReply("⚠️ 입고 요청 등록 중 오류가 발생했습니다. [Q&A 게시판](./qnaWrite.php)을 이용해 주세요.", 'concierge_external', '📥 도서 입고 요청');
}

