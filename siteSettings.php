<?php
/**
 * ============================================================================
 * [파일 개요] siteSettings.php - 사이트 실시간 운영 설정(DB Key-Value) 모듈
 * ============================================================================
 * - 관리자(admin)가 챗봇 Live Ops 명령으로 공지 배너, 메인 문구, 도서 목록 정렬/페이지당 권수,
 *   배송비 정책 등을 소스코드 수정 없이 실시간 제어할 수 있도록 화이트리스트 설정을 관리합니다.
 * ============================================================================
 */

function getSiteSettingDefaults(): array {
    return [
        'notice_banner' => '',
        'hero_greeting' => '오늘은 어떤 책을 찾으시나요?',
        'hero_tagline' => '도서 검색부터 맞춤 추천, 장바구니·주문 조회까지 바로 입력해 보세요.',
        'books_per_page' => '12',
        'books_default_sort' => 'latest',
        'shipping_fee' => '0',
        'free_shipping_min' => '0',
    ];
}

function ensureSiteSettingsTable($conn): void {
    static $checked = false;
    if ($checked || !$conn) return;
    @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS site_settings (
        setting_key VARCHAR(64) PRIMARY KEY,
        setting_value TEXT NOT NULL,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $checked = true;
}

function getAllSiteSettings($conn, bool $forceRefresh = false): array {
    static $cache = null;
    if ($cache !== null && !$forceRefresh) return $cache;
    $settings = getSiteSettingDefaults();
    if ($conn) {
        ensureSiteSettingsTable($conn);
        $res = @mysqli_query($conn, "SELECT setting_key, setting_value FROM site_settings");
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $k = (string)($row['setting_key'] ?? '');
                if (array_key_exists($k, $settings)) {
                    $settings[$k] = (string)($row['setting_value'] ?? '');
                }
            }
        }
    }
    $cache = $settings;
    return $settings;
}

function getSiteSetting($conn, string $key, string $fallback = ''): string {
    $all = getAllSiteSettings($conn);
    return array_key_exists($key, $all) ? (string)$all[$key] : $fallback;
}

function setSiteSetting($conn, string $key, string $value): bool {
    $defaults = getSiteSettingDefaults();
    if (!$conn || !array_key_exists($key, $defaults)) return false;
    ensureSiteSettingsTable($conn);
    $stmt = mysqli_prepare($conn, "INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    if (!$stmt) return false;
    mysqli_stmt_bind_param($stmt, "ss", $key, $value);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    if ($ok) getAllSiteSettings($conn, true);
    return $ok;
}

function resetAllSiteSettings($conn): bool {
    if (!$conn) return false;
    ensureSiteSettingsTable($conn);
    $ok = (bool)@mysqli_query($conn, "DELETE FROM site_settings");
    if ($ok) getAllSiteSettings($conn, true);
    return $ok;
}

function calculateShippingFee($conn, int $subtotal): array {
    $fee = max(0, (int)getSiteSetting($conn, 'shipping_fee', '0'));
    $freeMin = max(0, (int)getSiteSetting($conn, 'free_shipping_min', '0'));
    if ($fee <= 0 || ($freeMin > 0 && $subtotal >= $freeMin)) {
        return ['fee' => 0, 'free_min' => $freeMin, 'label' => '무료배송'];
    }
    $label = number_format($fee) . '원' . ($freeMin > 0 ? ' (' . number_format($freeMin) . '원 이상 무료)' : '');
    return ['fee' => $fee, 'free_min' => $freeMin, 'label' => $label];
}
