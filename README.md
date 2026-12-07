# BookMarket

에디토리얼 인쇄 매거진 스타일의 UI와 온프레미스 AI 도서 상담 챗봇(Ollama `qwen2.5:3b` + PHP 로컬 DB-RAG 폴백), 실시간 배송 조회, 보안 강화 기능이 통합된 PHP + MySQL 온라인 서점 웹 애플리케이션입니다.

## 주요 기능
- **에디토리얼 UI/UX**: 55:45 / 50:50 비대칭 스플릿 레이아웃, 랜덤 문학 1줄 글귀(`login.php` · `addMember.php`), 4열 헤어라인 도서 카탈로그, 영수증 스타일 장바구니, 4단계 실시간 배송 조회(`trackDelivery.php`)
- **AI 도서 상담 챗봇**: 로컬 Ollama(`qwen2.5:3b`) 스트리밍 응답 + DB 기반 RAG 추천, 미연결 시 PHP 지능형 엔진 자동 폴백, 관리자 전용 실시간 사이트 운영(공지·배너·정렬·배송비·할인·주문 상태 제어)
- **보안 적용**: Prepared Statement(SQLi 방어), CSRF 토큰 검증, `HttpOnly`/`SameSite=Lax` 세션 쿠키, 로그인 5회 실패 잠금, 비밀번호 복잡도 검증 및 `password_hash()` 암호화, 업로드 MIME 검증

---

## macOS 실행 가이드

### 1. 저장소 내려받기
```bash
git clone https://github.com/rlawodbs11/bookmarket.git
cd bookmarket
```

### 2. PHP 및 MariaDB(MySQL) 설치 (Homebrew 기준)
Homebrew가 없다면 [brew.sh](https://brew.sh) 안내에 따라 먼저 설치한 뒤 아래를 실행합니다.
```bash
brew install php mariadb
brew services start mariadb
```

### 3. MySQL `root` 비밀번호 설정 (`1234` 기준)
기본 DB 초기화 스크립트(`createTable.php`)와 `dbconn.php`의 로컬 기본값은 `root` / `1234`(포트 `3306`)를 사용합니다.
```bash
mariadb -u root -e "ALTER USER 'root'@'localhost' IDENTIFIED BY '1234'; ALTER USER 'root'@'127.0.0.1' IDENTIFIED BY '1234'; FLUSH PRIVILEGES;"
```
> **다른 계정/비밀번호/포트를 쓰는 경우(예: MAMP `8889`):** 실행 시 환경변수 `BM_DB_HOST`, `BM_DB_USER`, `BM_DB_PASS`, `BM_DB_NAME`, `BM_DB_PORT`를 지정할 수 있습니다. (`createTable.php` 상단 접속 정보도 환경에 맞게 함께 수정하세요.)

### 4. DB 테이블·초기 도서 데이터 자동 구축 및 업로드 권한 설정
```bash
php createTable.php
chmod -R 775 uploads
```
> **도서 카탈로그 자동 복원:** `database/book_catalog_seed.sql`에 38권 도서 카탈로그가 함께 포함되어 있어, 새 PC/노트북에서 `createTable.php`를 실행하면 `uploads/` 표지 이미지와 동일한 도서 데이터가 자동으로 복원됩니다.

### 5. 웹 서버 실행 및 접속
```bash
php -S 127.0.0.1:8080
```
브라우저에서 아래 주소로 접속합니다:
- 메인 페이지: `http://127.0.0.1:8080/welcome.php`

---

## Windows 실행 가이드 (XAMPP 기준)

1. XAMPP 설치 경로(`C:\xampp\htdocs\BookMarket`)에 저장소를 클론합니다.
2. **XAMPP Control Panel**에서 **Apache**와 **MySQL**을 시작합니다. (`MySQL` `root` 비밀번호를 `1234`로 맞추거나 `BM_DB_*` 환경변수를 설정합니다.)
3. PowerShell 또는 CMD에서 초기 DB를 생성합니다:
   ```powershell
   cd C:\xampp\htdocs\BookMarket
   C:\xampp\php\php.exe createTable.php
   ```
4. 브라우저에서 `http://127.0.0.1/BookMarket/welcome.php` (또는 Apache 포트에 맞춰 `:8080`)로 접속합니다.

---

## (선택) AI 챗봇 로컬 LLM(Ollama) 연동

Ollama를 설치하지 않아도 PHP 로컬 챗봇 엔진으로 자동 전환되어 정상 동작합니다.  
로컬 LLM 스트리밍 응답(`qwen2.5:3b`)까지 함께 사용하려면 아래와 같이 실행하세요:

```bash
# macOS (Homebrew)
brew install ollama
launchctl setenv OLLAMA_KEEP_ALIVE 3m
brew services start ollama
ollama pull qwen2.5:3b
```
*(Windows에서는 Ollama 공식 설치 후 터미널에서 `ollama pull qwen2.5:3b` 실행)*

#### 메모리 자동 해제(`keep_alive`) 및 수동 해제 조치 가이드
- BookMarket은 `.env`의 `OLLAMA_KEEP_ALIVE`(기본값 `3m`) 설정을 통해 **마지막 요청 후 3분간 유휴 상태이면 모델이 RAM에서 자동으로 내려가도록** 구성되어 있습니다.
- 응답 직후 즉시 메모리를 비우고 싶다면 `.env`에서 `OLLAMA_KEEP_ALIVE=0`으로 변경하세요.
- **자동으로 메모리가 내려가지 않을 때의 조치 방법:**
  1. **현재 메모리에 올라간 모델 확인**
     ```bash
     ollama ps
     ```
  2. **모델 수동 메모리 해제 (`stop`)**
     ```bash
     ollama stop qwen2.5:3b
     ```
  3. **API 호출로 즉시 메모리 해제 (`keep_alive: 0`)**
     ```bash
     curl -s http://127.0.0.1:11434/api/generate -d '{"model":"qwen2.5:3b","keep_alive":0}'
     ```
  4. **Ollama 서비스 재시작 또는 중지**
     ```bash
     # macOS (Homebrew 서비스)
     brew services restart ollama
     # 완전히 종료할 경우
     brew services stop ollama
     ```
  5. **프로세스가 응답하지 않을 때 강제 종료**
     ```bash
     # macOS / Linux
     pkill -f ollama
     ```
     ```powershell
     # Windows (PowerShell / CMD)
     taskkill /IM ollama.exe /F
     ```

---

## 기본 테스트 계정
- **관리자**: 아이디 `admin` / 비밀번호는 `.env`의 `BM_ADMIN_PASS` 설정값 참조 (`createTable.php` 실행 시 자동 반영)
- 일반 회원은 **회원가입** 페이지(`addMember.php`)에서 바로 생성할 수 있습니다. (영문+숫자 조합 8자 이상)
