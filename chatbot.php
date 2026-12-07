<!--
============================================================================
[파일 개요] chatbot.php - BookMarket AI 도서 상담원 플로팅 위젯 (Frontend UI & AJAX)
============================================================================
1. 역할:
   - 공통 푸터(`footer.php`)에 포함되어 쇼핑몰의 모든 페이지 우측 하단에 플로팅 런처 버튼과
     채팅 모달 윈도우를 렌더링합니다.
   - 사용자의 질문을 입력받아 페이지 새로고침 없이 비동기(`fetch` API)로 `processChatbot.php`에 전송하고,
     AI 응답을 받아 실시간 말풍선으로 출력합니다.

2. 동작 흐름:
   - 우측 하단 런처 버튼(`#chatbot-launcher`) 클릭 시 `toggleChatbot()`으로 채팅창 열기/닫기
   - 빠른 질문 칩(`quickAsk()`) 클릭 또는 텍스트 입력 후 전송 시 `handleChatSubmit()` 실행
   - 사용자 말풍선 추가 및 3점 바운스 타이핑 인디케이터(`appendTypingIndicator()`) 표시
   - `fetch('./processChatbot.php')`로 현재 질문(`message`)과 이전 대화 맥락(`chatHistory`)을 JSON 전송
   - 응답 수신 후 `formatBotReply()`로 XSS 이스케이프 및 마크다운(볼드, 이탤릭, 링크, 줄바꿈) 변환 후 렌더링
   - 멀티턴 대화가 이어지도록 `chatHistory` 배열에 user/model 대화 쌍을 누적 저장

3. 핵심 기술 및 교수님 시연 질문 포인트:
   - 비동기 통신(AJAX / Fetch API `async/await`): 화면 깜빡임 없이 백엔드와 JSON 데이터를 주고받음
   - 안전한 마크다운 렌더링(`formatBotReply`): HTML 특수문자(`&`, `<`, `>`)를 먼저 치환하여 XSS를 방어한 뒤,
     정규표현식(Regex)으로 `**강조**` 및 `[도서명](./book.php?id=...)` 링크만 안전한 HTML 태그로 변환
   - 클라이언트 측 멀티턴 상태 관리(`chatHistory` 배열) 및 중복 전송 방지 플래그(`isChatbotLoading`)
============================================================================
-->
<!-- chatbot.php - 북마켓 AI 챗봇 인터페이스 -->
<style>
/* 챗봇 플로팅 버튼: 에디토리얼 잉크 블랙 + 버밀리온 호버 */
#chatbot-launcher {
    position: fixed; bottom: 24px; right: 24px; width: 58px; height: 58px; border-radius: 50%;
    background: #141413; color: #F6F3EC; border: 1px solid #2B2A28;
    box-shadow: 0 8px 24px rgba(20, 20, 19, 0.22); cursor: pointer; z-index: 1050;
    display: flex; align-items: center; justify-content: center; transition: transform 0.2s, background 0.2s;
}
#chatbot-launcher:hover { transform: scale(1.06); background: #D94E28; border-color: #D94E28; }
#chatbot-launcher svg { width: 26px; height: 26px; }

/* 챗봇 모달 윈도우 (반투명 트레싱지 글래스 효과) */
#chatbot-window {
    position: fixed; bottom: 96px; right: 24px; width: 380px; height: 520px;
    max-width: calc(100vw - 32px); max-height: calc(100vh - 120px);
    background: rgba(250, 248, 244, 0.84);
    -webkit-backdrop-filter: saturate(160%) blur(18px);
    backdrop-filter: saturate(160%) blur(18px);
    border-radius: 16px; box-shadow: 0 18px 46px rgba(20, 20, 19, 0.22); display: none; flex-direction: column;
    overflow: hidden; z-index: 1050; border: 1px solid rgba(20, 20, 19, 0.82); animation: chatbotSlideUp 0.25s ease-out;
}
@keyframes chatbotSlideUp {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

/* 챗봇 헤더 */
.chatbot-header { background: rgba(20, 20, 19, 0.92); color: #F6F3EC; padding: 12px 16px; display: flex; align-items: center; justify-content: space-between; }
.chatbot-header-title { font-size: 0.95rem; font-weight: bold; display: flex; align-items: center; gap: 8px; }

/* 하이브리드 엔진 모드 셀렉터 바 */
.chatbot-mode-bar { background: rgba(250, 248, 244, 0.62); border-bottom: 1px solid #DDD7CC; padding: 6px 12px; display: flex; align-items: center; justify-content: space-between; font-size: 0.78rem; color: #5C5852; }
.chatbot-mode-select { font-size: 0.76rem; padding: 2px 8px; border-radius: 8px; border: 1px solid #DDD7CC; background-color: #FFFFFF; color: #141413; outline: none; cursor: pointer; }

/* 메시지 영역 */
.chatbot-body { flex: 1; padding: 16px; overflow-y: auto; background-color: rgba(250, 248, 244, 0.48); display: flex; flex-direction: column; gap: 12px; }
.chat-msg { max-width: 82%; padding: 10px 14px; border-radius: 14px; font-size: 0.9rem; line-height: 1.45; word-break: break-word; }
.chat-msg.bot { align-self: flex-start; background: rgba(255, 255, 255, 0.88); color: #141413; border: 1px solid #DDD7CC; border-bottom-left-radius: 4px; }
.chat-msg.user { align-self: flex-end; background: #141413; color: #F6F3EC; border-bottom-right-radius: 4px; }

/* 빠른 질문 칩 */
.chatbot-quick-chips { padding: 8px 12px; background: rgba(255, 255, 255, 0.72); border-top: 1px solid #DDD7CC; display: flex; gap: 6px; overflow-x: auto; white-space: nowrap; }
.chatbot-chip { font-size: 0.76rem; padding: 4px 11px; border-radius: 999px; background: #FAF8F4; color: #141413; border: 1px solid #DDD7CC; cursor: pointer; transition: all 0.15s; }
.chatbot-chip:hover { background: #141413; color: #F6F3EC; border-color: #141413; }

/* 말풍선 내부 인터랙티브 액션 버튼 */
.chatbot-action-btn {
    display: inline-flex; align-items: center; gap: 4px; margin: 4px 4px 2px 0; padding: 4px 11px;
    font-size: 0.78rem; font-weight: 600; border-radius: 999px; border: 1px solid #D94E28;
    background: #FAF8F4; color: #D94E28; cursor: pointer; transition: all 0.15s ease;
}
.chatbot-action-btn:hover { background: #D94E28; color: #FFFFFF; border-color: #D94E28; }

/* 리치 카드 UI */
.bm-concierge-card { margin: 6px 0 8px 0; border: 1px solid #DDD7CC; border-radius: 12px; background: #FAF8F4; overflow: hidden; font-size: 0.78rem; }
.bm-concierge-card-hdr { background: #ECE7DC; color: #141413; padding: 6px 10px; display: flex; justify-content: space-between; align-items: center; font-size: 0.78rem; }
.bm-concierge-row { display: flex; gap: 8px; padding: 8px 10px; border-bottom: 1px dashed #DDD7CC; align-items: center; background: #FFFFFF; }
.bm-concierge-thumb, .bm-concierge-thumb-empty { width: 42px; height: 58px; border-radius: 6px; flex-shrink: 0; }
.bm-concierge-thumb { object-fit: cover; border: 1px solid #DDD7CC; }
.bm-concierge-thumb-empty { background: #ECE7DC; display: flex; align-items: center; justify-content: center; }
.bm-concierge-info { min-width: 0; flex: 1; line-height: 1.35; }
.bm-concierge-title { font-weight: 700; color: #141413; text-decoration: none; display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.bm-concierge-title:hover { color: #D94E28; text-decoration: underline; }
.bm-concierge-meta { color: #5C5852; font-size: 0.74rem; }
.bm-concierge-tip { color: #5C5852; font-size: 0.71rem; margin-top: 2px; }
.bm-concierge-card-ftr { background: #FAF8F4; padding: 7px 10px; display: flex; flex-direction: column; gap: 2px; }
.bm-concierge-card-ftr > div { display: flex; justify-content: space-between; font-size: 0.75rem; }
.bm-roadmap-arrow { text-align: center; font-size: 0.72rem; color: #5C5852; background: #FAF8F4; line-height: 1.2; padding: 2px 0; }

/* 입력 영역 */
.chatbot-footer { padding: 10px 12px; background: rgba(255, 255, 255, 0.78); border-top: 1px solid #DDD7CC; }
.chatbot-footer form { display: flex; gap: 8px; }
.chatbot-input { flex: 1; border: 1px solid #DDD7CC; border-radius: 9px; padding: 8px 12px; font-size: 0.9rem; outline: none; }
.chatbot-input:focus { border-color: #141413; }
.chatbot-send-btn { border-radius: 9px; padding: 8px 16px; border: none; background: #D94E28; color: #FFFFFF; font-size: 0.9rem; font-weight: 600; cursor: pointer; transition: background 0.15s; }
.chatbot-send-btn:hover { background: #BC3F1D; }

/* 타이핑 인디케이터 */
.typing-dots span { display: inline-block; width: 6px; height: 6px; border-radius: 50%; background-color: #adb5bd; margin: 0 2px; animation: typingBounce 1.4s infinite ease-in-out both; }
.typing-dots span:nth-child(1) { animation-delay: -0.32s; }
.typing-dots span:nth-child(2) { animation-delay: -0.16s; }
@keyframes typingBounce { 0%, 80%, 100% { transform: scale(0); } 40% { transform: scale(1); } }
</style>

<!-- 플로팅 런처 버튼 -->
<button id="chatbot-launcher" aria-label="AI 도서 상담원 열기" onclick="toggleChatbot()">
    <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 16 16">
        <path d="M16 8c0 3.866-3.582 7-8 7a9 9 0 0 1-2.347-.306c-.584.296-1.925.864-4.181 1.234-.2.032-.352-.176-.273-.362.354-.836.674-1.95.77-2.966C.744 11.37 0 9.76 0 8c0-3.866 3.582-7 8-7s8 3.134 8 7M5 8a1 1 0 1 0-2 0 1 1 0 0 0 2 0m4 0a1 1 0 1 0-2 0 1 1 0 0 0 2 0m4 0a1 1 0 1 0-2 0 1 1 0 0 0 2 0"/>
    </svg>
</button>

<!-- 챗봇 창 -->
<div id="chatbot-window">
    <div class="chatbot-header">
        <div class="chatbot-header-title">
            <span>🤖</span>
            <span>북마켓 챗봇</span>
            <span class="badge" style="background: rgba(246,243,236,0.16); color: #F6F3EC; font-size: 0.65rem; padding: 2px 6px; border: 1px solid rgba(246,243,236,0.28);">AI Concierge</span>
        </div>
        <button type="button" class="btn-close btn-close-white btn-sm" aria-label="닫기" onclick="toggleChatbot()"></button>
    </div>

    <!-- AI 엔진 모드 표시 바 -->
    <div class="chatbot-mode-bar">
        <span><i class="bi bi-cpu me-1"></i>AI 엔진:</span>
        <select id="chatbot-mode-select" class="chatbot-mode-select" onchange="handleModeChange(this.value)">
            <option value="local" selected>🏠 기본 로컬 AI 엔진 (초고속)</option>
            <option value="ollama">🤖 로컬 LLM (Ollama 서버 실행 시)</option>
        </select>
    </div>

    <!-- 대화 메시지 영역 -->
    <div class="chatbot-body" id="chatbot-messages">
        <div class="chat-msg bot">
            <div class="mb-1">
                <span class="badge bg-light text-secondary border" style="font-size: 0.68rem;">북마켓 챗봇</span>
            </div>
            안녕하세요! 📚 저는 <strong>북마켓 챗봇</strong>입니다.<br><br>
            도서 추천(페이지 바로 이동)·학습 질문 답변·별점 리뷰 요약·예산 큐레이션·학습 로드맵까지 도와드릴게요!
        </div>
    </div>

    <!-- 빠른 질문 칩 -->
    <div class="chatbot-quick-chips">
        <span class="chatbot-chip" onclick="quickAsk('오늘 서울 날씨에 어울리는 책 추천해줘')">🌦️ 날씨 맞춤 추천</span>
        <span class="chatbot-chip" onclick="quickAsk('외부 서점에서 해리포터 책 찾아줘')">🌐 외부 서점 검색</span>
        <span class="chatbot-chip" onclick="quickAsk('6만원 이내로 IT 책 조합 짜줘')">💰 예산 맞춤 큐레이션</span>
        <span class="chatbot-chip" onclick="quickAsk('웹 개발 공부 로드맵 짜줘')">🎯 학습 테크트리</span>
        <span class="chatbot-chip" onclick="quickAsk('도서 표지 이미지 자동으로 채워줘')">🖼️ 도서 표지 채우기</span>
        <span class="chatbot-chip" onclick="quickAsk('내 장바구니 브리핑해줘')">🛒 내 장바구니</span>
        <span class="chatbot-chip" onclick="quickAsk('내 주문 배송 상태 조회해줘')">📦 내 주문/배송</span>
        <span class="chatbot-chip" onclick="quickAsk('어떤 책들이 인기 있나요?')">📚 추천 도서</span>
        <span class="chatbot-chip" onclick="quickAsk('배송 기간과 배송비는 어떻게 되나요?')">🚚 배송 안내</span>
    </div>

    <!-- 입력창 -->
    <div class="chatbot-footer">
        <form onsubmit="handleChatSubmit(event)">
            <input type="text" id="chatbot-input" class="chatbot-input" placeholder="도서 추천, 학습 질문, 장바구니·배송 등을 물어보세요..." autocomplete="off">
            <button type="submit" id="chatbot-send-btn" class="chatbot-send-btn">전송</button>
        </form>
    </div>
</div>

<script>
const bmChatbotCsrfToken = '<?php echo htmlspecialchars(function_exists("getCsrfToken") ? getCsrfToken() : "", ENT_QUOTES, "UTF-8"); ?>';
// 멀티턴 대화 문맥 유지를 위해 이전 질문과 답변을 저장하는 배열
let chatHistory = [];
// AI 응답 대기 중 중복 전송을 막기 위한 상태 플래그
let isChatbotLoading = false;

// [상단 메뉴 장바구니 배지 실시간 동기화]
function updateNavbarCartBadge(totalCount) {
    const cartLink = document.querySelector('header a[href="./cart.php"]');
    if (!cartLink) return;
    let badge = cartLink.querySelector('.badge.rounded-pill');
    if (totalCount > 0) {
        if (!badge) {
            badge = document.createElement('span');
            badge.className = 'badge rounded-pill bg-danger ms-1';
            cartLink.appendChild(badge);
        }
        badge.textContent = String(totalCount);
    } else if (badge) {
        badge.remove();
    }
}

// [말풍선 내부 액션 버튼 클릭 처리]
function dispatchChatbotActionRequest(msg, displayUserMsg) {
    if (typeof window.bmInlineChatSubmit === 'function') {
        window.bmInlineChatSubmit(msg, displayUserMsg);
        return;
    }
    sendChatRequest(msg, displayUserMsg);
}

function handleChatbotAction(actionType, actionVal) {
    if (actionType === 'prepare_checkout') {
        dispatchChatbotActionRequest('__PREPARE_CHECKOUT__', '💳 바로 결제 준비');
        return;
    }
    if (actionType === 'sync_covers') {
        dispatchChatbotActionRequest('__SYNC_COVERS__', '🖼️ 도서 표지 자동 매칭');
        return;
    }
    const actionMap = {
        add_cart: ['__ADD_CART__', `🛒 장바구니 담기 (${actionVal})`],
        order_now: ['__ORDER_NOW__', `💳 바로 주문하기 (${actionVal})`],
        add_bundle: ['__ADD_BUNDLE__', '🛒 추천 조합 한 번에 장바구니 담기'],
        budget: ['__BUDGET__', '💰 다른 예산 조합 보기'],
        roadmap: ['__ROADMAP__', '🎯 다른 분야 3단계 테크트리 보기'],
        weather: ['__WEATHER__', `🌦️ 실시간 날씨 맞춤 추천 (${actionVal})`],
        ext_search: ['__EXT_SEARCH__', '🌐 외부 서점 검색'],
        request_book: ['__REQUEST_BOOK__', '📥 우리 서점에 도서 입고 요청']
    };
    const spec = actionMap[actionType];
    if (spec && actionVal) {
        dispatchChatbotActionRequest(`${spec[0]}:${actionVal}`, spec[1]);
    }
}

// [엔진 모드 초기화] 기본값은 빠른 PHP 로컬 엔진('local')이며, 사용자가 선택한 경우에만 저장값을 유지합니다.
function initBookMarketChatbotState() {
    const savedMode = localStorage.getItem('bookmarket_chatbot_mode');
    const mode = (savedMode === 'ollama' || savedMode === 'local') ? savedMode : 'local';
    localStorage.setItem('bookmarket_chatbot_mode', mode);
    localStorage.removeItem('bookmarket_custom_ui');
    const modeSelect = document.getElementById('chatbot-mode-select');
    if (modeSelect) {
        modeSelect.value = mode;
    }
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initBookMarketChatbotState);
} else {
    initBookMarketChatbotState();
}

function handleModeChange(newMode) {
    localStorage.setItem('bookmarket_chatbot_mode', newMode);
}

// [챗봇 창 토글 함수] 런처 아이콘 또는 닫기(X) 버튼 클릭 시 모달 표시 상태를 전환합니다.
function toggleChatbot() {
    const win = document.getElementById('chatbot-window');
    if (!win) return;
    if (win.style.display === 'flex') {
        win.style.display = 'none';
    } else {
        win.style.display = 'flex';
        // 창이 열릴 때 즉시 타이핑할 수 있도록 입력창에 자동 포커스 부여
        document.getElementById('chatbot-input').focus();
    }
}

// [빠른 질문 칩 실행 함수] 미리 정의된 추천 질문 버튼을 클릭하면 입력창에 값을 넣고 즉시 전송합니다.
function quickAsk(questionText) {
    const input = document.getElementById('chatbot-input');
    input.value = questionText;
    handleChatSubmit(new Event('submit'));
}

function bmFriendlyPageLabel(stringUrl) {
    const map = {
        'cart.php': '장바구니',
        'books.php': '도서 목록',
        'myorders.php': '내 주문 조회',
        'trackdelivery.php': '배송 조회',
        'qnalist.php': 'Q&A 게시판',
        'qnawrite.php': 'Q&A 문의',
        'boardlist.php': '자유 게시판',
        'login.php': '로그인',
        'addmember.php': '회원가입',
        'findpassword.php': '비밀번호 찾기',
        'updatemember.php': '회원 정보 수정',
        'welcome.php': '홈',
        'book.php': '도서 상세 보기',
        'wishlist.php': '찜 목록'
    };
    const lower = String(stringUrl || '').toLowerCase();
    for (const [k, v] of Object.entries(map)) {
        if (lower.includes(k)) return v;
    }
    return '페이지 바로가기';
}

// [AI 응답 마크다운 변환 및 XSS 방어 함수]
// 1) &, <, > 문자를 HTML 엔티티로 먼저 치환하여 악성 스크립트 삽입(XSS)을 차단합니다.
// 2) [보안 개선] action: 버튼(화이트리스트 영숫자)과 안전한 URL(http, https, ./, /)만 허용합니다.
function formatBotReply(text, isStreaming = false) {
    if (!text) return '';
    let raw = String(text);
    if (isStreaming) {
        // 스트리밍 도중 아직 닫히지 않은 꼬리 내부 토큰 조각([__ROAD..., action:...)이 깜빡이지 않도록 보류
        raw = raw
            .replace(/[\[\(]?\\?\s*(?:__(?:ADD|ORDER|PREPARE|CONFIRM|SYNC|BUDGET|ROADMAP|WEATHER|EXT|REQUEST)[A-Z0-9_:\-\\]*|action:[a-z0-9_:\-\\]*)$/i, '')
            .replace(/\\$/, '');
    }
    let formatted = raw
        .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
        .replace(/\\([\[\]\(\)_])/g, '$1')
        .replace(/https?:\/\/(?:localhost|127\.0\.0\.1)(?::\d+)?\/bookmarket\/([a-zA-Z0-9_\-]+\.php(?:\?(?:[a-zA-Z0-9_=&%\-\.]|&amp;)*)?)/gi, './$1')
        // 내부 명령 프로토콜([__ROADMAP:human__], __ADD_BUNDLE__:... 등) 먼저 제거 후 볼드 변환
        .replace(/[\[\(]?\s*__(?:ADD_CART|ORDER_NOW|PREPARE_CHECKOUT|CONFIRM_CHECKOUT|ADD_BUNDLE|SYNC_COVERS|BUDGET|ROADMAP|WEATHER|EXT_SEARCH|REQUEST_BOOK)(?::[a-zA-Z0-9_\-]+)?__(?::[a-zA-Z0-9_\-]+)?\s*[\]\)]?/gi, '')
        .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
        .replace(/__(.*?)__/g, '<strong>$1</strong>')
        .replace(/\*(.*?)\*/g, '<em>$1</em>')
        // 안전한 화이트리스트 인앱 액션 버튼 치환
        .replace(/\[([^\]]+)\]\(action:([a-z_]+):([a-zA-Z0-9_\-]+)\)/g, (_, label, actType, actVal) => {
            const allowedActions = new Set(['add_cart', 'order_now', 'add_bundle', 'budget', 'roadmap', 'weather', 'ext_search', 'request_book', 'prepare_checkout', 'sync_covers']);
            if (!allowedActions.has(actType)) return '';
            return `<button type="button" class="chatbot-action-btn" onclick="handleChatbotAction('${actType}', '${actVal}')">${label}</button>`;
        })
        // 깨지거나 비정상적인 내부 action:/명령 프로토콜 텍스트가 화면에 노출되지 않도록 제거
        .replace(/[\[\(]\s*action:[a-z_]+(?::[a-zA-Z0-9_\-]+)*\s*[\]\)]/gi, '')
        .replace(/\baction:[a-z_]+:[a-zA-Z0-9_\-]+/gi, '')
        .replace(/[ \t]{2,}/g, ' ')
        // [./cart.php] 또는 [cart.php] 같이 괄호 URL 없이 대괄호만 있는 패턴 -> 친절한 한글 링크 치환
        .replace(/\[(?:\.\/)?((?:cart|books|myOrders|trackDelivery|qnaList|qnaWrite|boardList|login|addMember|findPassword|updateMember|welcome|book)\.php(?:\?(?:[a-zA-Z0-9_=&%\-\.]|&amp;)*)?)\](?!\()/gi, (_, filePath) => {
            const safeHref = filePath.startsWith('./') ? filePath : './' + filePath;
            return `<a href="${safeHref}" class="fw-bold text-primary text-decoration-underline">${bmFriendlyPageLabel(safeHref)}</a>`;
        })
        // 화이트리스트 URL 검증: http://, https://, ./, / 로 시작하는 안전한 링크만 <a> 태그로 치환 (내부 ./ 링크는 현재 창에서 즉시 이동)
        .replace(/\[(.*?)\]\(((?:https?:\/\/|\.\/|\/)(?:[a-zA-Z0-9_\-\.\/\?=&%#+]|&amp;)+)\)/gi, (_, label, safeUrl) => {
            const isInternal = safeUrl.startsWith('./') || safeUrl.startsWith('/');
            const targetAttr = isInternal ? '' : ' target="_blank" rel="noopener noreferrer"';
            const cleanLabel = /\.php(?:\b|\?)/i.test(label) ? bmFriendlyPageLabel(safeUrl) : label;
            return `<a href="${safeUrl}" class="fw-bold text-primary text-decoration-underline"${targetAttr}>${cleanLabel}</a>`;
        })
        // Ollama가 마크다운 없이 일반 텍스트로 출력한 안전한 내부 경로(./book.php?id=ISBN... 등)도 친절한 한글 링크로 자동 변환
        .replace(/(^|[\s(>])(\.\/(?:book\.php\?id=[a-zA-Z0-9_\-]+|books\.php|cart\.php|qnaList\.php|qnaWrite\.php|boardList\.php|myOrders\.php|trackDelivery\.php|login\.php|addMember\.php|findPassword\.php|updateMember\.php|welcome\.php))/gi, (_, prefix, path) => {
            return `${prefix}<a href="${path}" class="fw-bold text-primary text-decoration-underline">${bmFriendlyPageLabel(path)}</a>`;
        })
        .replace(/\n/g, '<br>');
    return formatted;
}

// [공용 말풍선 & 비동기 채팅 교환 엔진] 플로팅 챗봇과 홈 검색 허브가 공유합니다.
function buildBotBadgeHtml(engineLabel) {
    if (!engineLabel) return '';
    let badgeClass = 'bg-primary-subtle text-primary border border-primary-subtle';
    if (engineLabel.includes('로컬')) {
        badgeClass = 'bg-success-subtle text-success border border-success-subtle';
    } else if (engineLabel.includes('쇼핑') || engineLabel.includes('예산') || engineLabel.includes('테크트리') || engineLabel.includes('표지') || engineLabel.includes('날씨') || engineLabel.includes('외부') || engineLabel.includes('리뷰') || engineLabel.includes('입고') || engineLabel.includes('Live Ops')) {
        badgeClass = 'bg-info-subtle text-info-emphasis border border-info-subtle';
    } else if (engineLabel.includes('보안') || engineLabel.includes('안전')) {
        badgeClass = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
    }
    return `<div class="mb-1"><span class="badge ${badgeClass}" style="font-size: 0.65rem; padding: 2px 6px;">${engineLabel}</span></div>`;
}

function appendChatBubble(bodyEl, sender, text, engineLabel = '', richHtml = '') {
    if (!bodyEl) return null;
    const msgDiv = document.createElement('div');
    msgDiv.className = `chat-msg ${sender}`;
    if (sender === 'bot') {
        msgDiv.innerHTML = buildBotBadgeHtml(engineLabel) + richHtml + formatBotReply(text);
    } else {
        msgDiv.textContent = text;
    }
    bodyEl.appendChild(msgDiv);
    bodyEl.scrollTop = bodyEl.scrollHeight;
    return msgDiv;
}

window.bmRunChatExchange = async function (opts) {
    const messagesEl = opts.messagesEl;
    const stageEl = opts.stageEl || null;
    const inputEl = opts.inputEl || null;
    const historyArr = Array.isArray(opts.history) ? opts.history : [];
    const onWorking = typeof opts.onWorkingChange === 'function' ? opts.onWorkingChange : () => {};

    if (stageEl) stageEl.classList.remove('d-none');
    appendChatBubble(messagesEl, 'user', opts.displayMsg || opts.msg);

    const typingDiv = document.createElement('div');
    typingDiv.className = 'chat-msg bot typing-dots';
    typingDiv.innerHTML = '<span></span><span></span><span></span>';
    if (messagesEl) {
        messagesEl.appendChild(typingDiv);
        messagesEl.scrollTop = messagesEl.scrollHeight;
    }

    onWorking(true);
    try {
        const urlParams = new URLSearchParams(window.location.search);
        const pageContext = {
            path: window.location.pathname || '',
            book_id: window.location.pathname.includes('book.php') ? (urlParams.get('id') || '') : ''
        };
        const reqBody = {
            message: opts.msg,
            history: historyArr,
            mode: opts.mode || 'ollama',
            stream: true,
            page_context: pageContext,
            csrf_token: bmChatbotCsrfToken
        };
        if (opts.extraPayload && typeof opts.extraPayload === 'object') {
            Object.assign(reqBody, opts.extraPayload);
        }
        const response = await fetch('./processChatbot.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(reqBody)
        });
        const contentType = response.headers.get('content-type') || '';

        if (contentType.includes('application/x-ndjson') && response.body) {
            typingDiv.remove();
            const streamDiv = document.createElement('div');
            streamDiv.className = 'chat-msg bot';
            const badgeSlot = document.createElement('div');
            const richSlot = document.createElement('div');
            const textSlot = document.createElement('div');
            textSlot.innerHTML = '<span class="typing-dots"><span></span><span></span><span></span></span>';
            streamDiv.append(badgeSlot, richSlot, textSlot);
            if (messagesEl) {
                messagesEl.appendChild(streamDiv);
                messagesEl.scrollTop = messagesEl.scrollHeight;
            }

            const reader = response.body.getReader();
            const decoder = new TextDecoder('utf-8');
            let buf = '';
            let accText = '';
            let doneEvent = null;

            const handleStreamLine = (line) => {
                if (!line) return;
                let ev = null;
                try { ev = JSON.parse(line); } catch (e) { return; }
                if (ev.type === 'meta') {
                    badgeSlot.innerHTML = buildBotBadgeHtml(ev.engine_label || '');
                    if (ev.rich_html) richSlot.innerHTML = ev.rich_html;
                    if (ev.cart_action && typeof ev.cart_action.cart_total_count === 'number') {
                        updateNavbarCartBadge(ev.cart_action.cart_total_count);
                    }
                } else if (ev.type === 'token' && ev.text) {
                    accText += ev.text;
                    textSlot.innerHTML = formatBotReply(accText, true);
                    if (messagesEl) messagesEl.scrollTop = messagesEl.scrollHeight;
                } else if (ev.type === 'done') {
                    doneEvent = ev;
                }
            };

            while (true) {
                const { value, done } = await reader.read();
                if (done) break;
                buf += decoder.decode(value, { stream: true });
                let idx;
                while ((idx = buf.indexOf('\n')) !== -1) {
                    handleStreamLine(buf.slice(0, idx).trim());
                    buf = buf.slice(idx + 1);
                }
            }
            if (buf.trim()) handleStreamLine(buf.trim());

            const finalEv = doneEvent || {};
            const finalReply = finalEv.reply || accText || '답변을 불러오지 못했습니다.';
            badgeSlot.innerHTML = buildBotBadgeHtml(finalEv.engine_label || '🤖 북마켓 챗봇');
            if (typeof finalEv.rich_html === 'string' && finalEv.rich_html !== '') {
                richSlot.innerHTML = finalEv.rich_html;
            }
            textSlot.innerHTML = formatBotReply(finalReply);
            if (finalEv.cart_action && typeof finalEv.cart_action.cart_total_count === 'number') {
                updateNavbarCartBadge(finalEv.cart_action.cart_total_count);
            }
            if (messagesEl) messagesEl.scrollTop = messagesEl.scrollHeight;

            const cleanHistReply = finalReply.replace(/\[[^\]]*\]\(\s*action:[^)]*\)/gi, '').trim();
            historyArr.push({ role: 'user', parts: [{ text: opts.displayMsg || opts.msg }] });
            historyArr.push({ role: 'model', parts: [{ text: cleanHistReply }] });
            if (typeof finalEv.redirect_url === 'string' && finalEv.redirect_url.startsWith('./')) {
                setTimeout(() => { window.location.href = finalEv.redirect_url; }, 500);
            }
            return;
        }

        const data = await response.json();
        typingDiv.remove();

        if (data.cart_action && typeof data.cart_action.cart_total_count === 'number') {
            updateNavbarCartBadge(data.cart_action.cart_total_count);
        }

        const botReply = data.reply || '답변을 불러오지 못했습니다.';
        appendChatBubble(messagesEl, 'bot', botReply, data.engine_label || '🏠 로컬 지능형 엔진', data.rich_html || '');

        const cleanHistBotReply = botReply.replace(/\[[^\]]*\]\(\s*action:[^)]*\)/gi, '').trim();
        historyArr.push({ role: 'user', parts: [{ text: opts.displayMsg || opts.msg }] });
        historyArr.push({ role: 'model', parts: [{ text: cleanHistBotReply }] });

        if (typeof data.redirect_url === 'string' && data.redirect_url.startsWith('./')) {
            setTimeout(() => { window.location.href = data.redirect_url; }, 500);
        }
    } catch (err) {
        typingDiv.remove();
        appendChatBubble(messagesEl, 'bot', '⚠️ 서버와 통신 중 오류가 발생했습니다. 잠시 후 다시 시도해주세요.', '오류');
    } finally {
        onWorking(false);
        if (inputEl) inputEl.focus();
    }
};

// [비동기 채팅 전송 핸들러]
async function handleChatSubmit(e) {
    if (e) e.preventDefault();
    const input = document.getElementById('chatbot-input');
    const msg = input.value.trim();
    if (!msg) return;
    input.value = '';
    await sendChatRequest(msg, msg);
}

async function sendChatRequest(msg, displayUserMsg, extraPayload = null) {
    if (isChatbotLoading) return;
    const modeSelect = document.getElementById('chatbot-mode-select');
    await window.bmRunChatExchange({
        msg,
        displayMsg: displayUserMsg,
        extraPayload,
        history: chatHistory,
        mode: modeSelect ? modeSelect.value : 'ollama',
        messagesEl: document.getElementById('chatbot-messages'),
        inputEl: document.getElementById('chatbot-input'),
        onWorkingChange: (working) => {
            isChatbotLoading = working;
            const btn = document.getElementById('chatbot-send-btn');
            if (btn) btn.disabled = working;
        }
    });
}

// 홈 화면 및 플로팅 챗봇 공용 인라인 결제 제출 핸들러
window.bmSubmitInlineCheckout = function (e, formEl) {
    if (e) e.preventDefault();
    if (!formEl) return false;
    const fd = new FormData(formEl);
    const checkoutData = {
        token: String(fd.get('token') || ''),
        name: String(fd.get('name') || '').trim(),
        phone: String(fd.get('phone') || '').trim(),
        address: String(fd.get('address') || '').trim(),
        zipCode: String(fd.get('zipCode') || '').trim(),
        shippingDate: String(fd.get('shippingDate') || '')
    };
    const submitBtn = formEl.querySelector('.bm-checkout-submit');
    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = '주문 처리 중...';
    }
    if (typeof window.bmInlineChatSubmit === 'function') {
        window.bmInlineChatSubmit('__CONFIRM_CHECKOUT__', '결제 완료 (주문 확정)', { checkout_data: checkoutData });
    } else {
        sendChatRequest('__CONFIRM_CHECKOUT__', '결제 완료 (주문 확정)', { checkout_data: checkoutData });
    }
    return false;
};

// 홈 화면 인라인 AI 허브에서 공통 포매터/배지 동기화 함수를 재사용할 수 있도록 노출
window.bmFormatBotReply = formatBotReply;
window.bmUpdateNavbarCartBadge = updateNavbarCartBadge;
</script>
