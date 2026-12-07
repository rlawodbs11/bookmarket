<?php
/**
 * ============================================================================
 * [파일 개요] env.php - 로컬 환경변수(.env) 로더 및 공통 설정/SSL 헬퍼
 * ============================================================================
 */

function bm_load_env(string $path = __DIR__ . '/.env'): void {
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $loaded = true;

    if (!is_file($path) || !is_readable($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || strpos($trimmed, '#') === 0) {
            continue;
        }
        $eqPos = strpos($trimmed, '=');
        if ($eqPos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $eqPos));
        $val = trim(substr($trimmed, $eqPos + 1));

        if ($key === '') {
            continue;
        }

        $len = strlen($val);
        if ($len >= 2 && (
            ($val[0] === '"' && $val[$len - 1] === '"') ||
            ($val[0] === "'" && $val[$len - 1] === "'")
        )) {
            $val = substr($val, 1, -1);
        }

        if (getenv($key) === false) {
            $_ENV[$key] = $val;
            $_SERVER[$key] = $val;
            putenv("{$key}={$val}");
        }
    }
}

function bm_env(string $key, string $default = ''): string {
    bm_load_env();
    $val = getenv($key);
    if ($val !== false) {
        return (string)$val;
    }
    if (array_key_exists($key, $_ENV)) {
        return (string)$_ENV[$key];
    }
    return $default;
}

function bm_get_db_config(): array {
    return [
        'host' => bm_env('BM_DB_HOST', '127.0.0.1'),
        'user' => bm_env('BM_DB_USER', 'root'),
        'pass' => bm_env('BM_DB_PASS', ''),
        'name' => bm_env('BM_DB_NAME', 'BookMarketDB'),
        'port' => (int)bm_env('BM_DB_PORT', '3306'),
    ];
}

function bm_apply_curl_ssl_options($ch): void {
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

    $curlCa = trim((string)ini_get('curl.cainfo'));
    if ($curlCa === '') {
        $opensslCa = trim((string)ini_get('openssl.cafile'));
        if ($opensslCa !== '' && is_file($opensslCa) && is_readable($opensslCa)) {
            curl_setopt($ch, CURLOPT_CAINFO, $opensslCa);
        }
    }
}
