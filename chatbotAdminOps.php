<?php
/**
 * ============================================================================
 * [파일 개요] chatbotAdminOps.php - 관리자 전용 실시간 운영(Live Ops) 챗봇 모듈
 * ============================================================================
 * - 최소 권한 원칙(RBAC): $_SESSION['sessionId'] === 'admin' 인 경우에만 실행되며,
 *   일반 회원/비로그인 사용자가 시도할 경우 즉시 보안 가드레일로 차단합니다.
 * - 허용 화이트리스트 작업:
 *   1) 상단 공지 배너 설정/해제, 메인 타이틀/서브문구 변경
 *   2) 도서 목록 페이지당 출력 권수(3~36권) 및 기본 정렬 기준 변경
 *   3) 배송비 정책 설정 (전 상품 무료 / N원 미만 M원)
 *   4) 도서 가격·재고·카테고리 할인율(5~50%) 실시간 수정
 *   5) 주문/배송 상태 실시간 변경 및 전체 설정 조회/초기화
 * ============================================================================
 */

function adminOpsReply(string $reply, array $extra = []): array {
    return array_merge([
        'reply' => $reply,
        'engine' => 'admin_live_ops',
        'engine_label' => '⚙️ 관리자 Live Ops'
    ], $extra);
}

function adminOpsDenied(): array {
    return [
        'reply' => "🔒 **관리자 전용 운영 명령입니다.**\n\n사이트 설정 변경 및 도서·주문 데이터 수정은 **관리자(`admin`) 계정**으로 로그인한 상태에서만 실행할 수 있습니다.\n\n👉 [🔐 관리자 로그인](./login.php)",
        'engine' => 'security_guard',
        'engine_label' => '🛡️ 관리자 권한 필요'
    ];
}

function adminOpsCheckAuth(string $csrfToken): ?array {
    if (($_SESSION['sessionId'] ?? '') !== 'admin') return adminOpsDenied();
    if (!function_exists('verifyCsrfToken') || !verifyCsrfToken($csrfToken)) {
        return [
            'reply' => "🛡️ 유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.",
            'engine' => 'security_guard',
            'engine_label' => '🛡️ CSRF 검증 실패'
        ];
    }
    return null;
}

function parseKoreanAmount(string $text): int {
    if (preg_match('/(\d+(?:\.\d+)?)\s*만\s*(?:(\d+)\s*천)?\s*원?/u', $text, $m)) {
        return (int)((float)$m[1] * 10000 + (isset($m[2]) && $m[2] !== '' ? (int)$m[2] * 1000 : 0));
    }
    if (preg_match('/(\d{1,3}(?:,\d{3})+|\d{3,7})\s*원/u', $text, $m)) {
        return (int)str_replace(',', '', $m[1]);
    }
    return -1;
}

function handleAdminLiveOps(string $msg, $conn, string $csrfToken = ''): ?array {
    $msgLower = mb_strtolower(trim($msg));

    // [1] 관리자 설정 현황 조회 / 전체 기본값 복원
    if (preg_match('/(관리자\s*설정|운영\s*설정|사이트\s*설정)\s*(확인|조회|보기|현재|상태|알려)/u', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        $s = getAllSiteSettings($conn, true);
        $sortNames = ['latest' => '최신순', 'price_asc' => '가격 낮은 순', 'price_desc' => '가격 높은 순', 'stock_desc' => '재고 많은 순', 'name_asc' => '도서명순'];
        $sortLabel = $sortNames[$s['books_default_sort']] ?? $s['books_default_sort'];
        $shipLabel = ((int)$s['shipping_fee'] <= 0)
            ? '전 상품 무료배송'
            : (((int)$s['free_shipping_min'] > 0 ? number_format((int)$s['free_shipping_min']) . '원 미만 ' : '고정 ') . number_format((int)$s['shipping_fee']) . '원');
        $bannerLabel = $s['notice_banner'] !== '' ? $s['notice_banner'] : '(꺼짐)';
        return adminOpsReply(
            "⚙️ **현재 BookMarket 실시간 운영 설정**\n\n"
            . "- **상단 공지 배너**: {$bannerLabel}\n"
            . "- **메인 타이틀**: {$s['hero_greeting']}\n"
            . "- **메인 서브 문구**: {$s['hero_tagline']}\n"
            . "- **도서 목록 페이지당 권수**: **{$s['books_per_page']}권**\n"
            . "- **도서 목록 기본 정렬**: **{$sortLabel}**\n"
            . "- **배송비 정책**: **{$shipLabel}**\n\n"
            . "👉 [🏠 홈 확인](./welcome.php) [📚 도서 목록 확인](./books.php) [🛡️ 관리자 대시보드](./admin.php)",
            ['admin_ops' => ['action' => 'status', 'settings' => $s]]
        );
    }

    if (preg_match('/(관리자\s*설정|운영\s*설정|사이트\s*설정)\s*(초기화|리셋|기본값|복원)/u', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        resetAllSiteSettings($conn);
        return adminOpsReply(
            "🔄 **모든 사이트 운영 설정을 기본값으로 복원했습니다.**\n- 공지 배너: 꺼짐 | 페이지당 12권 | 최신순 | 전 상품 무료배송\n\n👉 [🏠 홈 확인](./welcome.php) [📚 도서 목록](./books.php)",
            ['admin_ops' => ['action' => 'reset']]
        );
    }

    // [2] 상단 공지 배너 설정 / 해제
    if (preg_match('/(상단\s*공지|공지\s*배너|공지사항\s*배너)/u', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        if (preg_match('/(꺼줘|끄기|해제|삭제|제거|지워|없애|off)/iu', $msgLower)) {
            setSiteSetting($conn, 'notice_banner', '');
            return adminOpsReply("✅ **상단 공지 배너를 비활성화(숨김)했습니다.**\n\n👉 [🏠 홈에서 확인](./welcome.php)", ['admin_ops' => ['action' => 'notice_off']]);
        }
        $bannerText = '';
        if (preg_match('/[\'\"“‘](.+?)[\'\"”’]/u', $msg, $qm)) {
            $bannerText = trim($qm[1]);
        } elseif (preg_match('/(?:상단\s*공지|공지\s*배너|공지사항\s*배너)\s*[:：]?\s*(.+?)(?:\s*(?:으로|로)?\s*(?:띄워줘|설정해줘|바꿔줘|변경해줘|등록해줘|보여줘|넣어줘))?$/u', $msg, $bm)) {
            $bannerText = trim($bm[1]);
        }
        $bannerText = mb_substr($bannerText, 0, 120, 'UTF-8');
        if ($bannerText === '') {
            return adminOpsReply("⚠️ 배너에 표시할 문구를 따옴표로 감싸서 입력해 주세요.\n*(예: `상단 공지 '기말 발표 시연 중 전 도서 무료배송' 띄워줘`)*");
        }
        setSiteSetting($conn, 'notice_banner', $bannerText);
        return adminOpsReply(
            "📢 **상단 공지 배너를 즉시 반영했습니다!**\n- 표시 문구: **{$bannerText}**\n\n새로고침하거나 아래 페이지로 이동하면 모든 화면 상단에 표시됩니다.\n👉 [🏠 홈에서 확인](./welcome.php) [📚 도서 목록](./books.php)",
            ['admin_ops' => ['action' => 'notice_on', 'value' => $bannerText]]
        );
    }

    // [3] 메인 타이틀 / 서브 문구 변경
    if (preg_match('/(메인\s*(?:제목|타이틀|문구|헤드라인|서브\s*문구|부제)|히어로\s*(?:제목|문구))/u', $msgLower) && preg_match('/(바꿔|변경|수정|설정)/u', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        $isSub = (bool)preg_match('/(서브|부제|설명)/u', $msgLower);
        $newVal = '';
        if (preg_match('/[\'\"“‘](.+?)[\'\"”’]/u', $msg, $qm)) {
            $newVal = trim($qm[1]);
        }
        if ($newVal === '') {
            return adminOpsReply("⚠️ 바꿀 문구를 따옴표로 감싸서 입력해 주세요.\n*(예: `메인 제목 '북마켓 기말 시연 에디션'으로 바꿔줘`)*");
        }
        $key = $isSub ? 'hero_tagline' : 'hero_greeting';
        $newVal = mb_substr($newVal, 0, 120, 'UTF-8');
        setSiteSetting($conn, $key, $newVal);
        $label = $isSub ? '메인 서브 문구' : '메인 타이틀';
        return adminOpsReply(
            "✏️ **{$label}을(를) 즉시 변경했습니다!**\n- 변경된 문구: **{$newVal}**\n\n👉 [🏠 홈에서 확인](./welcome.php)",
            ['admin_ops' => ['action' => 'hero_text', 'key' => $key, 'value' => $newVal]]
        );
    }

    // [4] 도서 목록 페이지당 출력 권수 변경
    if (preg_match('/(페이지당|한\s*페이지(?:에|당)?)\s*(?:도서|책)?\s*(\d+)\s*(?:권|개)/u', $msgLower, $pm) && preg_match('/(바꿔|변경|수정|설정|보이게|출력)/u', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        $perPage = max(3, min(36, (int)$pm[2]));
        setSiteSetting($conn, 'books_per_page', (string)$perPage);
        return adminOpsReply(
            "📄 **도서 목록 페이지당 출력 권수를 `{$perPage}권`으로 변경했습니다!**\n*(허용 안전 범위: 3~36권)*\n\n👉 [📚 도서 목록에서 확인](./books.php)",
            ['admin_ops' => ['action' => 'books_per_page', 'value' => $perPage]]
        );
    }

    // [5] 도서 목록 기본 정렬 변경
    if (preg_match('/(기본\s*정렬|도서\s*목록\s*정렬)/u', $msgLower) && preg_match('/(바꿔|변경|수정|설정)/u', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        $sortKey = 'latest';
        $sortLabel = '최신 등록순';
        if (preg_match('/(가격\s*낮은|저렴|낮은\s*가격|싼)/u', $msgLower)) { $sortKey = 'price_asc'; $sortLabel = '가격 낮은 순'; }
        elseif (preg_match('/(가격\s*높은|비싼|높은\s*가격)/u', $msgLower)) { $sortKey = 'price_desc'; $sortLabel = '가격 높은 순'; }
        elseif (preg_match('/(재고)/u', $msgLower)) { $sortKey = 'stock_desc'; $sortLabel = '재고 많은 순'; }
        elseif (preg_match('/(이름|제목|가나다)/u', $msgLower)) { $sortKey = 'name_asc'; $sortLabel = '도서명순'; }
        setSiteSetting($conn, 'books_default_sort', $sortKey);
        return adminOpsReply(
            "🔀 **도서 목록 기본 정렬을 `{$sortLabel}`(`{$sortKey}`)으로 변경했습니다!**\n\n👉 [📚 도서 목록에서 확인](./books.php)",
            ['admin_ops' => ['action' => 'books_default_sort', 'value' => $sortKey]]
        );
    }

    // [6] 배송비 정책 변경
    if (preg_match('/(배송비|무료배송)/u', $msgLower) && preg_match('/(바꿔|변경|수정|설정|적용)/u', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        if (preg_match('/(전\s*상품\s*무료|무료\s*(?:로|배송으로)\s*(?:바꿔|변경|설정|복원)|배송비\s*0원)/u', $msgLower)) {
            setSiteSetting($conn, 'shipping_fee', '0');
            setSiteSetting($conn, 'free_shipping_min', '0');
            return adminOpsReply("🚚 **배송비 정책을 `전 상품 무료배송`으로 변경했습니다!**", ['admin_ops' => ['action' => 'shipping', 'fee' => 0, 'free_min' => 0]]);
        }
        $freeMin = 0;
        if (preg_match('/(\d+(?:\.\d+)?\s*만(?:\s*\d+\s*천)?\s*원?|\d{1,3}(?:,\d{3})+\s*원|\d{4,6}\s*원)\s*(?:미만|이하|이상)/u', $msg, $fm)) {
            $freeMin = max(0, parseKoreanAmount($fm[1]));
        }
        $fee = 0;
        if (preg_match('/배송비\s*(?:를|는)?\s*(\d+(?:\.\d+)?\s*만(?:\s*\d+\s*천)?\s*원?|\d{1,3}(?:,\d{3})+\s*원|\d{3,5}\s*원)/u', $msg, $feem)) {
            $fee = max(0, min(20000, parseKoreanAmount($feem[1])));
        }
        if ($fee <= 0) {
            return adminOpsReply("⚠️ 배송비 금액을 함께 입력해 주세요.\n*(예: `3만원 미만 배송비 3000원으로 바꿔줘` 또는 `전 상품 무료배송으로 설정해줘`)*");
        }
        setSiteSetting($conn, 'shipping_fee', (string)$fee);
        setSiteSetting($conn, 'free_shipping_min', (string)$freeMin);
        $desc = ($freeMin > 0 ? number_format($freeMin) . '원 미만 주문 시 ' : '전 주문 ') . number_format($fee) . '원';
        return adminOpsReply(
            "🚚 **배송비 정책을 즉시 변경했습니다!**\n- 적용 정책: **{$desc}**",
            ['admin_ops' => ['action' => 'shipping', 'fee' => $fee, 'free_min' => $freeMin]]
        );
    }

    // [7] 도서 가격 / 재고 / 카테고리 할인 실시간 수정
    if (preg_match('/(카테고리|분야|도서|책)/u', $msgLower) && preg_match('/(\d{1,2})\s*%\s*할인/u', $msgLower, $dm) && preg_match('/(적용|바꿔|변경|해줘)/u', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        $pct = (int)$dm[1];
        if ($pct < 5 || $pct > 50) {
            return adminOpsReply("⚠️ 안전을 위해 일괄 할인율은 **5% ~ 50%** 범위만 허용됩니다.");
        }
        $catKeyword = preg_match('/(it|프로그래밍|경제|경영|인문|소설|문학|자기계발)/iu', $msg, $cm) ? $cm[1] : '';
        if ($catKeyword === '' || !$conn) {
            return adminOpsReply("⚠️ 할인할 카테고리명(예: `IT`, `경제`, `인문`, `소설`)을 함께 입력해 주세요.");
        }
        $rate = (100 - $pct) / 100.0;
        $like = '%' . $catKeyword . '%';
        $stmt = mysqli_prepare($conn, "UPDATE book SET b_unitPrice = GREATEST(1000, ROUND((b_unitPrice * ?) / 100) * 100) WHERE b_category LIKE ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ds", $rate, $like);
            mysqli_stmt_execute($stmt);
            $affected = mysqli_stmt_affected_rows($stmt);
            mysqli_stmt_close($stmt);
            return adminOpsReply(
                "🏷️ **`{$catKeyword}` 카테고리 도서 {$affected}권에 {$pct}% 할인을 적용했습니다!**\n\n👉 [📚 도서 목록에서 변경 가격 확인](./books.php)",
                ['admin_ops' => ['action' => 'category_discount', 'category' => $catKeyword, 'percent' => $pct, 'affected' => $affected]]
            );
        }
    }

    if (preg_match('/(가격|정가|판매가)/u', $msgLower) && preg_match('/(바꿔|변경|수정|설정)/u', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        $newPrice = parseKoreanAmount($msg);
        if ($newPrice < 1000 || $newPrice > 500000) {
            return adminOpsReply("⚠️ 변경할 가격은 **1,000원 ~ 500,000원** 범위로 입력해 주세요.\n*(예: `ISBN1234 가격 25000원으로 바꿔줘`)*");
        }
        $book = preg_match('/(ISBN[A-Za-z0-9]+)/i', $msg, $im)
            ? fetchBookRowById($conn, strtoupper($im[1]))
            : findBestBookByNaturalQuery($conn, $msgLower, '/(가격|정가|판매가|바꿔줘|변경해줘|수정해줘|바꿔|변경|수정|설정|으로|로|을|를|책|도서|\d[\d,\.]*\s*(?:만|천)?\s*원)/u')['book'];
        if (!$book) return adminOpsReply("⚠️ 가격을 수정할 도서를 찾지 못했습니다. 도서코드(`ISBN1234`)나 정확한 도서명을 입력해 주세요.");
        $oldPrice = (int)$book['b_unitPrice'];
        $stmt = mysqli_prepare($conn, "UPDATE book SET b_unitPrice = ? WHERE b_id = ?");
        mysqli_stmt_bind_param($stmt, "is", $newPrice, $book['b_id']);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return adminOpsReply(
            "💰 **도서 가격을 실시간으로 수정했습니다!**\n- 도서: **[《{$book['b_name']}》](./book.php?id={$book['b_id']})** (`{$book['b_id']}`)\n- 변경 전: " . number_format($oldPrice) . "원 → **변경 후: " . number_format($newPrice) . "원**\n\n👉 [📖 도서 상세에서 확인](./book.php?id={$book['b_id']})",
            ['admin_ops' => ['action' => 'book_price', 'book_id' => $book['b_id'], 'old_price' => $oldPrice, 'new_price' => $newPrice]]
        );
    }

    if ((preg_match('/(재고)/u', $msgLower) && preg_match('/(바꿔|변경|수정|설정)/u', $msgLower)) || preg_match('/품절\s*(?:처리|로\s*바꿔|설정)/u', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        $newStock = preg_match('/품절/u', $msgLower) ? 0 : (preg_match('/(\d+)\s*(?:권|개)/u', $msgLower, $sm) ? max(0, min(9999, (int)$sm[1])) : -1);
        if ($newStock < 0) {
            return adminOpsReply("⚠️ 변경할 재고 수량을 입력해 주세요.\n*(예: `ISBN1234 재고 50권으로 바꿔줘` 또는 `ISBN1234 품절 처리해줘`)*");
        }
        $book = preg_match('/(ISBN[A-Za-z0-9]+)/i', $msg, $im)
            ? fetchBookRowById($conn, strtoupper($im[1]))
            : findBestBookByNaturalQuery($conn, $msgLower, '/(재고|품절|처리|바꿔줘|변경해줘|수정해줘|바꿔|변경|수정|설정|으로|로|을|를|책|도서|\d+\s*(?:권|개))/u')['book'];
        if (!$book) return adminOpsReply("⚠️ 재고를 수정할 도서를 찾지 못했습니다. 도서코드(`ISBN1234`)나 정확한 도서명을 입력해 주세요.");
        $oldStock = (int)$book['b_unitsInStock'];
        $stmt = mysqli_prepare($conn, "UPDATE book SET b_unitsInStock = ? WHERE b_id = ?");
        mysqli_stmt_bind_param($stmt, "is", $newStock, $book['b_id']);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return adminOpsReply(
            "📦 **도서 재고를 실시간으로 수정했습니다!**\n- 도서: **[《{$book['b_name']}》](./book.php?id={$book['b_id']})** (`{$book['b_id']}`)\n- 재고: {$oldStock}권 → **{$newStock}권**" . ($newStock === 0 ? " *(품절 상태)*" : "") . "\n\n👉 [📖 도서 상세에서 확인](./book.php?id={$book['b_id']})",
            ['admin_ops' => ['action' => 'book_stock', 'book_id' => $book['b_id'], 'old_stock' => $oldStock, 'new_stock' => $newStock]]
        );
    }

    // [8] 주문/배송 상태 실시간 변경
    if (preg_match('/(주문완료|배송준비|배송중|배송완료|주문취소)/u', $msg, $stMatch) && preg_match('/(주문|배송)/u', $msgLower) && preg_match('/(바꿔|변경|수정|처리|전환)/u', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        $newStatus = $stMatch[1];
        $targetOrderId = '';
        if (preg_match('/\b(BM\d{8}-[A-Z0-9]{6})\b/i', $msg, $om)) {
            $targetOrderId = strtoupper($om[1]);
        } elseif ($conn && ($resLatest = @mysqli_query($conn, "SELECT order_id FROM orders ORDER BY order_date DESC LIMIT 1")) && ($rowL = mysqli_fetch_assoc($resLatest))) {
            $targetOrderId = (string)$rowL['order_id'];
        }
        if ($targetOrderId === '' || !$conn) {
            return adminOpsReply("⚠️ 상태를 변경할 주문을 찾지 못했습니다.");
        }
        $stmt = mysqli_prepare($conn, "UPDATE orders SET status = ? WHERE order_id = ?");
        mysqli_stmt_bind_param($stmt, "ss", $newStatus, $targetOrderId);
        mysqli_stmt_execute($stmt);
        $aff = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);
        if ($aff === 0) {
            $chk = mysqli_prepare($conn, "SELECT status FROM orders WHERE order_id = ? LIMIT 1");
            mysqli_stmt_bind_param($chk, "s", $targetOrderId);
            mysqli_stmt_execute($chk);
            $rChk = mysqli_stmt_get_result($chk);
            $exists = $rChk ? mysqli_fetch_assoc($rChk) : null;
            mysqli_stmt_close($chk);
            if (!$exists) return adminOpsReply("⚠️ 주문번호(`{$targetOrderId}`)를 DB에서 찾지 못했습니다.");
        }
        $trackUrl = './trackDelivery.php?order_id=' . urlencode($targetOrderId);
        return adminOpsReply(
            "🚚 **주문 배송 상태를 즉시 변경했습니다!**\n- 주문번호: **`{$targetOrderId}`**\n- 변경된 상태: **{$newStatus}**\n\n👉 [🚚 배송 조회에서 확인]({$trackUrl}) [📋 관리자 주문 관리](./adminOrders.php)",
            ['admin_ops' => ['action' => 'order_status', 'order_id' => $targetOrderId, 'status' => $newStatus]]
        );
    }

    // [9] 관리자 실시간 경영 브리핑 (매출/주문 현황, 재고 부족 도서, 미답변 Q&A)
    if (preg_match('/(매출|주문\s*현황|경영\s*브리핑|운영\s*리포트|판매\s*현황|오늘\s*주문)/u', $msgLower) && preg_match('/(요약|알려|조회|확인|브리핑|리포트|현황|어때|얼마)/u', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        if (!$conn) return adminOpsReply("⚠️ DB 연결을 확인할 수 없습니다.");

        $totOrders = 0; $totRev = 0;
        if ($r = @mysqli_query($conn, "SELECT COUNT(*) AS cnt, COALESCE(SUM(total_price), 0) AS rev FROM orders WHERE status <> '주문취소'")) {
            if ($row = mysqli_fetch_assoc($r)) { $totOrders = (int)$row['cnt']; $totRev = (int)$row['rev']; }
        }
        $todayOrders = 0; $todayRev = 0;
        if ($r = @mysqli_query($conn, "SELECT COUNT(*) AS cnt, COALESCE(SUM(total_price), 0) AS rev FROM orders WHERE status <> '주문취소' AND LEFT(order_date, 10) = CURDATE()")) {
            if ($row = mysqli_fetch_assoc($r)) { $todayOrders = (int)$row['cnt']; $todayRev = (int)$row['rev']; }
        }
        $pendingCnt = 0;
        if ($r = @mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM orders WHERE status IN ('주문완료', '배송준비')")) {
            if ($row = mysqli_fetch_assoc($r)) { $pendingCnt = (int)$row['cnt']; }
        }

        $topLines = [];
        if ($r = @mysqli_query($conn, "SELECT oi.b_id, oi.b_name, SUM(oi.quantity) AS qty FROM order_item oi INNER JOIN orders o ON oi.order_id = o.order_id WHERE o.status <> '주문취소' GROUP BY oi.b_id, oi.b_name ORDER BY qty DESC LIMIT 3")) {
            while ($row = mysqli_fetch_assoc($r)) {
                $topLines[] = "  - **[《{$row['b_name']}》](./book.php?id={$row['b_id']})** ({$row['qty']}권 판매)";
            }
        }
        $topSection = !empty($topLines) ? "\n- **인기 판매 Top 3**:\n" . implode("\n", $topLines) : "";

        return adminOpsReply(
            "📊 **BookMarket 실시간 경영 브리핑**\n\n"
            . "- **오늘 주문 / 매출**: **{$todayOrders}건 / " . number_format($todayRev) . "원**\n"
            . "- **누적 유효 주문 / 매출**: **{$totOrders}건 / " . number_format($totRev) . "원**\n"
            . "- **출고 대기(주문완료·배송준비)**: **{$pendingCnt}건**"
            . $topSection . "\n\n"
            . "👉 [🛡️ 관리자 대시보드](./admin.php) [📋 주문 관리](./adminOrders.php)",
            ['admin_ops' => ['action' => 'sales_briefing', 'today_orders' => $todayOrders, 'today_revenue' => $todayRev, 'total_orders' => $totOrders, 'total_revenue' => $totRev]]
        );
    }

    if (preg_match('/(재고\s*부족|품절\s*도서|재고\s*적은|부족한\s*도서|재고\s*\d+\s*권\s*이하)/u', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        if (!$conn) return adminOpsReply("⚠️ DB 연결을 확인할 수 없습니다.");

        $threshold = 10;
        if (preg_match('/(\d+)\s*권\s*이하/u', $msgLower, $tm)) {
            $threshold = max(0, min(500, (int)$tm[1]));
        }
        $lowBooks = [];
        if ($stmt = mysqli_prepare($conn, "SELECT b_id, b_name, b_unitsInStock FROM book WHERE b_unitsInStock <= ? ORDER BY b_unitsInStock ASC, b_id ASC LIMIT 10")) {
            mysqli_stmt_bind_param($stmt, "i", $threshold);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($res) {
                while ($row = mysqli_fetch_assoc($res)) {
                    $lowBooks[] = $row;
                }
            }
            mysqli_stmt_close($stmt);
        }

        if (empty($lowBooks)) {
            return adminOpsReply("✅ 현재 재고 **{$threshold}권 이하**인 도서가 없습니다! 모든 도서의 재고가 충분합니다.\n\n👉 [📚 도서 관리](./editBook.php)", ['admin_ops' => ['action' => 'low_stock', 'count' => 0]]);
        }

        $lines = [];
        foreach ($lowBooks as $lb) {
            $st = (int)$lb['b_unitsInStock'];
            $tag = ($st === 0) ? '**품절**' : "{$st}권";
            $lines[] = "- **[《{$lb['b_name']}》](./book.php?id={$lb['b_id']})** (`{$lb['b_id']}`) — 재고 {$tag} · [수정](./updateBook.php?id={$lb['b_id']})";
        }
        return adminOpsReply(
            "📦 **재고 부족 도서 현황 ({$threshold}권 이하, 최대 10건)**\n\n" . implode("\n", $lines) . "\n\n👉 [📚 도서 관리](./editBook.php)",
            ['admin_ops' => ['action' => 'low_stock', 'threshold' => $threshold, 'count' => count($lowBooks)]]
        );
    }

    if (preg_match('/(미답변|답변\s*대기|답변\s*안\s*달린|q&a\s*현황|qna\s*현황)/iu', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        if (!$conn) return adminOpsReply("⚠️ DB 연결을 확인할 수 없습니다.");

        $pendingCnt = 0;
        if ($r = @mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM qna WHERE status <> '답변완료' OR answer IS NULL OR answer = ''")) {
            if ($row = mysqli_fetch_assoc($r)) $pendingCnt = (int)$row['cnt'];
        }
        if ($pendingCnt === 0) {
            return adminOpsReply("✅ **모든 Q&A 문의에 답변이 완료되었습니다!**\n\n👉 [📋 Q&A 관리](./adminQna.php)", ['admin_ops' => ['action' => 'unanswered_qna', 'count' => 0]]);
        }

        $qLines = [];
        if ($r = @mysqli_query($conn, "SELECT q_id, title, name, regist_day FROM qna WHERE status <> '답변완료' OR answer IS NULL OR answer = '' ORDER BY q_id DESC LIMIT 8")) {
            while ($row = mysqli_fetch_assoc($r)) {
                $qLines[] = "- **#{$row['q_id']}** [{$row['title']}](./qnaView.php?id={$row['q_id']}) *(작성자: {$row['name']})*";
            }
        }
        return adminOpsReply(
            "💬 **미답변 Q&A 현황 (총 {$pendingCnt}건)**\n\n" . implode("\n", $qLines) . "\n\n👉 [📋 Q&A 관리](./adminQna.php)",
            ['admin_ops' => ['action' => 'unanswered_qna', 'count' => $pendingCnt]]
        );
    }

    // [10] 관리자 챗봇으로 Q&A 공식 답변 바로 등록 (A-1)
    if (preg_match('/((?:q&a|qna|문의)\s*#?(\d+)\s*번?.*?(?:답변|응답)|#?(\d+)\s*번?\s*(?:q&a|qna|문의).*?(?:답변|응답))/iu', $msgLower, $qm) && preg_match('/(달아|등록|작성|남겨|처리|수정|해줘)/u', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        if (!$conn) return adminOpsReply("⚠️ DB 연결을 확인할 수 없습니다.");

        $qId = (int)(!empty($qm[2]) ? $qm[2] : ($qm[3] ?? 0));
        $answerText = '';
        if (preg_match('/[\'\"“‘](.+?)[\'\"”’]/su', $msg, $am)) {
            $answerText = trim($am[1]);
        }
        $answerText = mb_substr($answerText, 0, 2000, 'UTF-8');
        if ($qId <= 0 || $answerText === '') {
            return adminOpsReply("⚠️ Q&A 번호와 답변 내용을 따옴표로 감싸서 입력해 주세요.\n*(예: `Q&A 3번에 '평일 오후 3시 이전 주문 시 당일 출고됩니다.'라고 답변 달아줘`)*");
        }

        $chk = mysqli_prepare($conn, "SELECT q_id, title FROM qna WHERE q_id = ? LIMIT 1");
        $qnaRow = null;
        if ($chk) {
            mysqli_stmt_bind_param($chk, "i", $qId);
            mysqli_stmt_execute($chk);
            $rChk = mysqli_stmt_get_result($chk);
            $qnaRow = $rChk ? mysqli_fetch_assoc($rChk) : null;
            mysqli_stmt_close($chk);
        }
        if (!$qnaRow) {
            return adminOpsReply("⚠️ **#{$qId}번** Q&A 문의를 찾을 수 없습니다.");
        }

        $adminName = (string)($_SESSION['sessionName'] ?? '관리자');
        $answerDay = date('Y-m-d H:i');
        $upd = mysqli_prepare($conn, "UPDATE qna SET answer = ?, status = '답변완료', answer_admin = ?, answer_day = ? WHERE q_id = ?");
        if ($upd) {
            mysqli_stmt_bind_param($upd, "sssi", $answerText, $adminName, $answerDay, $qId);
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
        }

        return adminOpsReply(
            "✅ **Q&A #{$qId}번에 공식 답변을 등록했습니다!**\n- 문의 제목: **{$qnaRow['title']}**\n- 등록된 답변: {$answerText}\n\n👉 [📋 답변 확인하기](./qnaView.php?id={$qId}) [📋 Q&A 관리](./adminQna.php)",
            ['admin_ops' => ['action' => 'qna_answer', 'q_id' => $qId]]
        );
    }

    // [11] 관리자 챗봇으로 신규 도서 한 줄 등록 (A-2)
    if (preg_match('/(신규\s*도서|새\s*도서|도서\s*등록|책\s*등록)/u', $msgLower) && preg_match('/(등록|추가|올려|생성)/u', $msgLower)) {
        if (($err = adminOpsCheckAuth($csrfToken)) !== null) return $err;
        if (!$conn) return adminOpsReply("⚠️ DB 연결을 확인할 수 없습니다.");

        $bookTitle = '';
        if (preg_match('/[\'\"“‘](.+?)[\'\"”’]/u', $msg, $tm)) {
            $bookTitle = trim($tm[1]);
        }
        $bookTitle = mb_substr($bookTitle, 0, 100, 'UTF-8');
        if ($bookTitle === '') {
            return adminOpsReply("⚠️ 등록할 도서명을 따옴표로 감싸서 입력해 주세요.\n*(예: `신규 도서 등록 '클린 코드' 저자 로버트 마틴 가격 33000원 분야 IT 재고 20권`)*");
        }

        $author = 'BookMarket 편집부';
        if (preg_match('/저자\s*[:：]?\s*(.+?)(?=\s*(?:가격|정가|판매가|분야|분류|재고|설명)|$)/u', $msg, $aum)) {
            $parsedAuthor = trim($aum[1]);
            if ($parsedAuthor !== '') $author = mb_substr($parsedAuthor, 0, 50, 'UTF-8');
        }

        $price = parseKoreanAmount($msg);
        if ($price < 1000 || $price > 500000) $price = 20000;

        $category = 'IT모바일';
        if (preg_match('/(?:분야|분류)\s*[:：]?\s*(.+?)(?=\s*(?:저자|가격|정가|판매가|재고|설명)|$)/u', $msg, $cm)) {
            $parsedCat = trim($cm[1]);
            if ($parsedCat !== '') $category = mb_substr($parsedCat, 0, 50, 'UTF-8');
        }

        $stock = 20;
        if (preg_match('/재고\s*[:：]?\s*(\d+)\s*(?:권|개)?/u', $msg, $sm)) {
            $stock = max(0, min(9999, (int)$sm[1]));
        }

        // 고유 ISBN 코드 생성 및 중복 확인
        $newId = '';
        for ($try = 0; $try < 15; $try++) {
            $cand = 'ISBN' . random_int(5000, 9999);
            $chk = mysqli_prepare($conn, "SELECT b_id FROM book WHERE b_id = ? LIMIT 1");
            $exists = false;
            if ($chk) {
                mysqli_stmt_bind_param($chk, "s", $cand);
                mysqli_stmt_execute($chk);
                $rChk = mysqli_stmt_get_result($chk);
                $exists = ($rChk && mysqli_fetch_assoc($rChk)) ? true : false;
                mysqli_stmt_close($chk);
            }
            if (!$exists) { $newId = $cand; break; }
        }
        if ($newId === '') $newId = 'ISBN' . time();

        $desc = "{$bookTitle} ({$author} 저) — BookMarket 추천 신간 도서입니다.";
        $relDate = date('Y-m-d');
        $ins = mysqli_prepare($conn, "INSERT INTO book (b_id, b_name, b_unitPrice, b_author, b_description, b_category, b_unitsInStock, b_releaseDate, b_condition, b_fileName, b_link) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'N', '', '')");
        if ($ins) {
            mysqli_stmt_bind_param($ins, "ssisssis", $newId, $bookTitle, $price, $author, $desc, $category, $stock, $relDate);
            mysqli_stmt_execute($ins);
            mysqli_stmt_close($ins);
        }

        return adminOpsReply(
            "📚 **신규 도서를 실시간으로 등록했습니다!**\n\n"
            . "- 도서코드: **`{$newId}`**\n"
            . "- 도서명: **[《{$bookTitle}》](./book.php?id={$newId})**\n"
            . "- 저자: {$author} | 분야: {$category}\n"
            . "- 가격: **" . number_format($price) . "원** | 재고: **{$stock}권**\n\n"
            . "👉 [📖 등록된 도서 보기](./book.php?id={$newId}) [✏️ 도서 수정](./updateBook.php?id={$newId})",
            ['admin_ops' => ['action' => 'book_create', 'book_id' => $newId]]
        );
    }

    return null;
}
