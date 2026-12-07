<?php
/**
 * ============================================================================
 * [파일 개요] processFindPassword.php - 비밀번호 찾기(본인 확인) 및 재설정 컨트롤러
 * ============================================================================
 * 1. 역할:
 *    - 1단계(action=verify): 아이디, 성명, 이메일/전화번호를 DB와 대조하여 본인 여부를 확인하고,
 *      성공 시 세션에 1회용 재설정 토큰(10분 유효)을 발급합니다.
 *    - 2단계(action=reset): 1회용 토큰과 새 비밀번호 복잡도를 검증한 뒤
 *      Bcrypt 해시(password_hash)로 안전하게 비밀번호를 갱신합니다.
 * ============================================================================
 */
require_once "./dbconn.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ./findPassword.php");
    exit;
}

if (isset($_SESSION["sessionId"])) {
    header("Location: ./welcome.php");
    exit;
}

$action = trim((string)($_POST["action"] ?? ""));
$csrfToken = (string)($_POST["csrf_token"] ?? "");
if (!verifyCsrfToken($csrfToken)) {
    $suffix = ($action === "reset") ? "?step=reset&error=csrf" : "?error=csrf";
    header("Location: ./findPassword.php" . $suffix);
    exit;
}

if ($action === "verify") {
    $id = trim((string)($_POST["id"] ?? ""));
    $name = trim((string)($_POST["name"] ?? ""));
    $contact = trim((string)($_POST["contact"] ?? ""));

    $dbLockUntil = checkRateLimit($conn, 'pw_reset', $id);
    $sessLockUntil = (int)($_SESSION["pw_reset_lock_until"] ?? 0);
    if (time() < max($dbLockUntil, $sessLockUntil)) {
        header("Location: ./findPassword.php?locked=1");
        exit;
    }

    if ($id === "" || $name === "" || $contact === "") {
        header("Location: ./findPassword.php?error=empty");
        exit;
    }

    // 관리자 계정은 웹 비밀번호 찾기 차단
    if (strtolower($id) === "admin") {
        header("Location: ./findPassword.php?error=admin");
        exit;
    }

    $stmt = mysqli_prepare($conn, "SELECT id, name, mail, phone FROM member WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "s", $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);

    $isMatched = false;
    if ($row && trim((string)$row["name"]) === $name) {
        $dbMail = strtolower(trim((string)($row["mail"] ?? "")));
        $dbPhoneDigits = preg_replace('/\D+/', '', (string)($row["phone"] ?? ""));
        $inputLower = strtolower($contact);
        $inputDigits = preg_replace('/\D+/', '', $contact);

        $mailMatch = ($dbMail !== "" && strpos($inputLower, "@") !== false && $dbMail === $inputLower);
        $phoneMatch = ($dbPhoneDigits !== "" && strlen($inputDigits) >= 7 && $dbPhoneDigits === $inputDigits);
        if ($mailMatch || $phoneMatch) {
            $isMatched = true;
        }
    }

    if ($isMatched) {
        clearRateLimit($conn, 'pw_reset', $row["id"]);
        unset($_SESSION["pw_reset_fail_count"], $_SESSION["pw_reset_lock_until"]);
        $_SESSION["pw_reset_verified"] = [
            "id" => $row["id"],
            "token" => bin2hex(random_bytes(32)),
            "expires_at" => time() + 600,
        ];
        header("Location: ./findPassword.php?step=reset");
        exit;
    }

    // 실패 시 지연 + DB/IP+계정 기반 5회 연속 실패 시 5분 잠금
    sleep(1);
    $rl = recordRateLimitFailure($conn, 'pw_reset', $id, 5, 300);
    $_SESSION["pw_reset_fail_count"] = $rl['fail_count'];
    if ($rl['lock_until'] > time()) {
        $_SESSION["pw_reset_lock_until"] = $rl['lock_until'];
        header("Location: ./findPassword.php?locked=1");
        exit;
    }

    header("Location: ./findPassword.php?error=mismatch");
    exit;
}

if ($action === "reset") {
    $verified = $_SESSION["pw_reset_verified"] ?? null;
    $resetToken = (string)($_POST["reset_token"] ?? "");

    if (
        !is_array($verified)
        || empty($verified["id"])
        || empty($verified["token"])
        || (int)($verified["expires_at"] ?? 0) <= time()
        || !hash_equals((string)$verified["token"], $resetToken)
    ) {
        unset($_SESSION["pw_reset_verified"]);
        header("Location: ./findPassword.php?error=expired");
        exit;
    }

    $newPassword = trim((string)($_POST["new_password"] ?? ""));
    $newPasswordConfirm = trim((string)($_POST["new_password_confirm"] ?? ""));

    if ($newPassword === "" || $newPasswordConfirm === "") {
        header("Location: ./findPassword.php?step=reset&error=empty");
        exit;
    }
    if ($newPassword !== $newPasswordConfirm) {
        header("Location: ./findPassword.php?step=reset&error=pw_mismatch");
        exit;
    }
    if (!preg_match('/^(?=.*[A-Za-z])(?=.*\d).{8,}$/', $newPassword)) {
        header("Location: ./findPassword.php?step=reset&error=pw_rule");
        exit;
    }

    $hashedPw = password_hash($newPassword, PASSWORD_DEFAULT);
    $stmt = mysqli_prepare($conn, "UPDATE member SET password = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "ss", $hashedPw, $verified["id"]);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if ($ok) {
        clearRateLimit($conn, 'login', (string)$verified["id"]);
        clearRateLimit($conn, 'pw_reset', (string)$verified["id"]);
        unset(
            $_SESSION["pw_reset_verified"],
            $_SESSION["pw_reset_fail_count"],
            $_SESSION["pw_reset_lock_until"],
            $_SESSION["login_fail_count"],
            $_SESSION["login_lock_until"]
        );
        header("Location: ./login.php?reset=1");
        exit;
    }

    header("Location: ./findPassword.php?step=reset&error=expired");
    exit;
}

header("Location: ./findPassword.php");
exit;
?>
