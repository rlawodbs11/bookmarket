<?php
/**
 * ============================================================================
 * [파일 개요] aiReviewSummary.php - 로컬 LLM(Ollama) + 로컬 NLP 리뷰 3줄 요약 API
 * ============================================================================
 * 1. 역할:
 *    - 특정 도서(`b_id`)의 독자 리뷰 목록을 분석하여 3줄 핵심 요약과 `#해시태그`를 반환합니다.
 *    - `mode=local` 시 즉시 로컬 NLP 분석(`generateLocalReviewSummary`)을 수행하고,
 *      그 외 모드에서는 로컬 Ollama(`qwen2.5:3b`, `keep_alive: '3m'`) 추론을 시도한 뒤
 *      미실행/지연 시 로컬 NLP 분석기로 자동 폴백합니다.
 * ============================================================================
 */

header('Content-Type: application/json; charset=utf-8');
require_once "./model.php";
require_once "./chatbotConfig.php";

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = [];
}

$bookId = trim((string)($_REQUEST['b_id'] ?? ($input['b_id'] ?? '')));
$mode = trim((string)($_REQUEST['mode'] ?? ($input['mode'] ?? 'local')));

$book = getBookById($bookId);
if (!$book) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => '도서를 찾을 수 없습니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$stats = getBookReviewStatsAndList($bookId, $conn);
$summary = generateLocalReviewSummary($book['name'], $stats);
$summary['engine_label'] = '🧠 로컬 AI 리뷰 분석 엔진 (실시간)';

if ((int)$stats['total_count'] > 0 && $mode !== 'local' && defined('OLLAMA_API_URL')) {
    $reviewSnippets = [];
    foreach (array_slice($stats['reviews'], 0, 8) as $idx => $rv) {
        $num = $idx + 1;
        $reviewSnippets[] = "{$num}. (★{$rv['rating']}) " . mb_substr(trim((string)$rv['content']), 0, 140, 'UTF-8');
    }
    $reviewsBlock = implode("\n", $reviewSnippets);

    $prompt = "도서 《{$book['name']}》에 대한 아래 실제 독자 리뷰 {$stats['total_count']}건(평균 ★{$stats['avg_rating']})을 분석하여 순수 JSON 하나로만 응답하세요.\n" .
              "형식: {\"summary_lines\":[\"1줄: 전반적 만족도 및 평점 요약\",\"2줄: 독자들이 꼽은 핵심 장점\",\"3줄: 아쉬운 점 또는 추천 독자층\"],\"keywords\":[\"#키워드1\",\"#키워드2\",\"#키워드3\",\"#키워드4\"]}\n" .
              "조건: 한국어로 간결하게, keywords는 반드시 '#'으로 시작하는 3~4개 태그.\n\n[독자 리뷰]\n" . $reviewsBlock;

    @set_time_limit(45);
    $ch = curl_init(OLLAMA_API_URL);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        'model' => defined('OLLAMA_MODEL') ? OLLAMA_MODEL : 'qwen2.5:3b',
        'messages' => [
            ['role' => 'user', 'content' => $prompt]
        ],
        'stream' => false,
        'keep_alive' => defined('OLLAMA_KEEP_ALIVE') ? OLLAMA_KEEP_ALIVE : '3m',
        'options' => ['temperature' => 0.3, 'num_predict' => 240, 'num_ctx' => 1536]
    ], JSON_UNESCAPED_UNICODE));
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
    curl_setopt($ch, CURLOPT_TIMEOUT, 25);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code === 200 && !empty($res)) {
        $d = json_decode($res, true);
        $aiRaw = (string)($d['message']['content'] ?? ($d['response'] ?? ''));
        if ($aiRaw !== '' && preg_match('/\{.*\}/s', $aiRaw, $jm)) {
            $parsed = json_decode($jm[0], true);
            if (is_array($parsed) && !empty($parsed['summary_lines']) && is_array($parsed['summary_lines'])) {
                $cleanLines = [];
                foreach (array_slice($parsed['summary_lines'], 0, 3) as $ln) {
                    $t = trim(strip_tags((string)$ln));
                    if ($t !== '') $cleanLines[] = $t;
                }
                $cleanTags = [];
                if (!empty($parsed['keywords']) && is_array($parsed['keywords'])) {
                    foreach (array_slice($parsed['keywords'], 0, 5) as $tg) {
                        $t = trim(strip_tags((string)$tg));
                        if ($t !== '') {
                            if ($t[0] !== '#') $t = '#' . $t;
                            $cleanTags[] = $t;
                        }
                    }
                }
                if (count($cleanLines) >= 2 && count($cleanTags) >= 2) {
                    $summary['summary_lines'] = $cleanLines;
                    $summary['keywords'] = $cleanTags;
                    $summary['engine_label'] = '🤖 로컬 LLM 리뷰 요약 (Ollama · Qwen2.5 3B)';
                }
            }
        }
    }
}

echo json_encode([
    'success' => true,
    'b_id' => $bookId,
    'stats' => $stats,
    'summary' => $summary
], JSON_UNESCAPED_UNICODE);
exit;
?>