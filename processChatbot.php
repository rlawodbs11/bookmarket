<?php
/**
 * ============================================================================
 * [파일 개요] processChatbot.php - 온프레미스 로컬 LLM(Ollama) + PHP 스마트 컨시어지 엔진
 * ============================================================================
 * 1. 역할:
 *    - 외부 클라우드 LLM(API 키/비용/할당량 제한) 없이 100% 자체 로컬 환경에서 동작합니다.
 *    - 스마트 컨시어지 액션(장바구니, 주문 조회, 예산 큐레이션, 로드맵, 리뷰, 날씨·외부검색)은
 *      PHP 엔진이 0.03초 만에 즉시 실행합니다.
 *    - 자유 자연어 대화는 로컬 Ollama LLM(`qwen2.5:3b`, `keep_alive: 3m` 자동 메모리 해제)이 답변하며,
 *      Ollama 서버가 꺼져 있는 PC에서는 내장 PHP DB-RAG 엔진으로 무중단 자동 폴백됩니다.
 * ============================================================================
 */

header('Content-Type: application/json; charset=utf-8');

require_once "./dbconn.php";
require_once "./model.php";
require_once "./chatbotConfig.php";
require_once "./deliveryTracker.php";
require_once "./siteSettings.php";

// POST 요청만 허용
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
    exit;
}

// 사용자 입력 파싱
$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);
$userMessage = trim($data['message'] ?? '');
$history = $data['history'] ?? [];
$checkoutData = (isset($data['checkout_data']) && is_array($data['checkout_data'])) ? $data['checkout_data'] : [];
$pageContext = (isset($data['page_context']) && is_array($data['page_context'])) ? $data['page_context'] : [];
$isStream = !empty($data['stream']);
$csrfToken = (string)($data['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));

// [보안 검증] 챗봇 요청 CSRF 토큰 검증
if (!verifyCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode([
        'reply' => '🛡️ 유효하지 않은 요청입니다. 페이지를 새로고침한 뒤 다시 시도해 주세요.',
        'engine' => 'security_guard',
        'engine_label' => '🛡️ 보안 검증'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
// 요청 모드: 명시적 'local' 외에는 모두 로컬 Ollama LLM('ollama') 우선 실행 후 PHP 로컬 폴백
$rawMode = trim($data['mode'] ?? (defined('CHATBOT_DEFAULT_MODE') ? CHATBOT_DEFAULT_MODE : 'ollama'));
$reqMode = ($rawMode === 'local') ? 'local' : 'ollama';

if (empty($userMessage)) {
    echo json_encode(['reply' => '질문을 입력해주세요.', 'engine' => 'none']);
    exit;
}

// ----------------------------------------------------------------------------
// [보안 개선 1: Rate Limiting - 세션 디바운스 + DB/IP 기반 분당 요청 제한]
// ----------------------------------------------------------------------------
$now = microtime(true);
$lastChatTime = $_SESSION['last_chat_timestamp'] ?? 0;
if (($now - $lastChatTime) < 0.6 || !checkChatbotIpRateLimit($conn, 20)) {
    http_response_code(429);
    echo json_encode([
        'reply' => '⚠️ 요청 빈도 제한을 초과했습니다. 잠시 후 다시 입력해주세요.',
        'engine' => 'rate_limit',
        'engine_label' => '🛡️ 요청 빈도 제한'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
$_SESSION['last_chat_timestamp'] = $now;

// ----------------------------------------------------------------------------
// [보안 개선 2: Prompt Injection / 시스템 탈옥(Jailbreak) 방어 가드레일]
// ----------------------------------------------------------------------------
$jailbreakPatterns = [
    '/ignore\s+(all\s+)?(previous|prior)\s+instructions/i',
    '/(system\s+prompt|reveal\s+prompt|show\s+prompt)/i',
    '/(select\s+\*|drop\s+table|union\s+select|dbconn\.php|chatbotConfig\.php|\/etc\/passwd)/i',
    '/(이전\s*(모든)?\s*지시\s*(사항)?\s*무시|시스템\s*프롬프트\s*(출력|알려|보여))/u',
    '/(관리자\s*비밀번호|루트\s*권한|db\s*비밀번호|비밀번호\s*(알려|출력|보여)|소스\s*코드|파일\s*내용|db\s*구조|테이블\s*구조)/u'
];
foreach ($jailbreakPatterns as $pattern) {
    if (preg_match($pattern, $userMessage)) {
        echo json_encode([
            'reply' => '🛡️ 죄송합니다. 저는 **북마켓 챗봇**입니다. 시스템 내부 지침, 소스코드, DB 구조, 비밀번호 등 보안과 관련된 민감한 요청에는 답변드릴 수 없습니다. 도서 추천이나 학습 질문, 서점 이용 안내 등 도움이 필요한 내용을 입력해 주세요!',
            'engine' => 'security_guard',
            'engine_label' => '🛡️ 보안 가드레일'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}


// 역할별 챗봇 모듈 로드
require_once "./chatbotShopping.php";
require_once "./chatbotAdminOps.php";
require_once "./chatbotExternal.php";
require_once "./chatbotLlm.php";

// ============================================================================
// [2-0] 관리자(admin) 전용 실시간 운영(Live Ops) 화이트리스트 명령 처리
// ============================================================================
$adminOpsResult = handleAdminLiveOps($userMessage, $conn, $csrfToken);
if ($adminOpsResult !== null) {
    echo json_encode($adminOpsResult, JSON_UNESCAPED_UNICODE);
    exit;
}

// ============================================================================
// [2-2] 도구 연동형(Tool-Augmented) 로컬 LLM + 스마트 컨시어지 처리
// ============================================================================
$isDirectAction = (bool)preg_match('/^__(ADD_CART|ORDER_NOW|PREPARE_CHECKOUT|CONFIRM_CHECKOUT|ADD_BUNDLE|SYNC_COVERS|REQUEST_BOOK)__/i', $userMessage);
$conciergeResult = handleSmartConciergeAction($userMessage, $conn, $reqMode, $checkoutData);
if ($conciergeResult !== null) {
    $isSecurityBlock = (strpos($conciergeResult['reply'] ?? '', '🛡️') === 0 || strpos($conciergeResult['reply'] ?? '', '🔒') === 0);
    $needsImmediateReturn = $isDirectAction
                         || $reqMode === 'local'
                         || $isSecurityBlock
                         || !empty($conciergeResult['redirect_url'])
                         || ($conciergeResult['engine'] ?? '') === 'concierge_covers';

    if ($needsImmediateReturn) {
        echo json_encode($conciergeResult, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 검색바의 자연어 명령은 실시간 조회 데이터를 컨텍스트로 로컬 Ollama LLM을 항상 호출해 자연어 응답 생성
    $toolContext = trim(strip_tags((string)($conciergeResult['reply'] ?? '')));
    $hasRichHtml = !empty($conciergeResult['rich_html']);
    $actionLinks = extractConciergeActionLinks((string)($conciergeResult['reply'] ?? ''));

    if ($isStream) {
        $metaExtra = $conciergeResult;
        $metaExtra['tool_engine'] = $conciergeResult['engine'] ?? 'concierge';
        $metaExtra['fallback_reply'] = $conciergeResult['reply'] ?? '';
        $metaExtra['fallback_label'] = $conciergeResult['engine_label'] ?? '🏠 로컬 지능형 엔진';
        streamOllamaLocal($userMessage, CHATBOT_SYSTEM_PROMPT, $conn, $toolContext, $history, !$hasRichHtml, $pageContext, $metaExtra, $actionLinks);
        exit;
    }

    $ollamaResult = callOllamaLocal($userMessage, CHATBOT_SYSTEM_PROMPT, $conn, $toolContext, $history, !$hasRichHtml, $pageContext);
    if (!empty($ollamaResult['reply'])) {
        $merged = $conciergeResult;
        $merged['reply'] = $ollamaResult['reply'] . $actionLinks;
        if (!$hasRichHtml && !empty($ollamaResult['rich_html'])) {
            $merged['rich_html'] = $ollamaResult['rich_html'];
        }
        $merged['tool_engine'] = $conciergeResult['engine'] ?? 'concierge';
        $merged['engine'] = 'ollama';
        $merged['engine_label'] = '🤖 북마켓 챗봇 (Ollama · Qwen2.5 3B)';
        echo json_encode($merged, JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode($conciergeResult, JSON_UNESCAPED_UNICODE);
    exit;
}

// ============================================================================
// [3] 명시적 로컬 전용('local') 요청 시 PHP DB-RAG 엔진 즉시 실행
// ============================================================================
if ($reqMode === 'local') {
    $localReply = generateLocalReply($userMessage, $conn);
    echo json_encode([
        'reply' => $localReply,
        'engine' => 'local',
        'engine_label' => '🏠 로컬 지능형 엔진'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ============================================================================
// [4] 기본 로컬 LLM (Ollama qwen2.5:3b, keep_alive='3m') 호출 -> 미응답 시 PHP 자동 폴백
// ============================================================================
if ($isStream) {
    streamOllamaLocal($userMessage, CHATBOT_SYSTEM_PROMPT, $conn, '', $history, true, $pageContext);
    exit;
}

$ollamaResult = callOllamaLocal($userMessage, CHATBOT_SYSTEM_PROMPT, $conn, '', $history, true, $pageContext);
if (!empty($ollamaResult['reply'])) {
    $resPayload = [
        'reply' => $ollamaResult['reply'],
        'engine' => 'ollama',
        'engine_label' => '🤖 북마켓 챗봇 (Ollama · Qwen2.5 3B)'
    ];
    if (!empty($ollamaResult['rich_html'])) {
        $resPayload['rich_html'] = $ollamaResult['rich_html'];
    }
    echo json_encode($resPayload, JSON_UNESCAPED_UNICODE);
    exit;
}

// Ollama 서버가 꺼져 있는 환경(교수님 PC 등)에서는 에러 없이 PHP 로컬 DB-RAG 엔진으로 자동 전환
$fallbackReply = generateLocalReply($userMessage, $conn);
echo json_encode([
    'reply' => $fallbackReply,
    'engine' => 'local_fallback',
    'engine_label' => '🏠 로컬 지능형 엔진 (자동 폴백)'
], JSON_UNESCAPED_UNICODE);
exit;
?>
