<?php
/** 로그인 세션과 모든 화면에 공통인 보안 설정 */
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$isHttps = ($_SERVER['HTTPS'] ?? 'off') !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params(['path' => '/', 'secure' => $isHttps, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: base-uri 'self'; object-src 'none'; frame-ancestors 'self'");

if (isForeignPost()) {
    http_response_code(400);
    exit('다른 사이트에서 보낸 요청이라 처리하지 않았습니다. CareForm 화면에서 다시 시도해주세요.');
}

/**
 * 다른 사이트가 로그인한 사람의 브라우저로 보낸 저장·삭제 요청인지.
 * 닷홈의 이웃 사이트(*.dothome.co.kr)에는 SameSite 쿠키가 통하지 않아 출처를 직접 비교한다.
 */
function isForeignPost(): bool {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') return false;
    if (isset($_SERVER['HTTP_SEC_FETCH_SITE'])) return !in_array($_SERVER['HTTP_SEC_FETCH_SITE'], ['same-origin', 'none'], true);
    $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
    return $origin !== null && preg_replace('#^https?://#', '', $origin) !== ($_SERVER['HTTP_HOST'] ?? '');
}

/** 로그인할 때의 비밀번호가 그대로인지. 비밀번호를 바꾸면 다른 기기의 로그인이 풀린다. */
function isSamePassword(string $account, ?string $passwordHash): bool {
    $key = hash('sha256', (string)$passwordHash);
    $_SESSION['account_keys'][$account] ??= $key;
    return hash_equals($_SESSION['account_keys'][$account], $key);
}

/** 로그인한 대표(user)나 관리자(admin) 계정이 아직 유효한지. 아니면 로그인을 푼다. */
function hasValidAccount(string $kind): bool {
    static $valid = [];
    $id = $_SESSION[$kind . '_id'] ?? null;
    if ($id === null) return false;
    if (isset($valid[$kind . $id])) return $valid[$kind . $id];

    require_once __DIR__ . '/../api/config/database.php';
    $table = ['user' => 'ss_users', 'admin' => 'ss_admin_users'][$kind];
    $stmt = getDbConnection()->prepare("SELECT password_hash, is_active FROM $table WHERE id = ?");
    $stmt->execute([$id]);
    $account = $stmt->fetch();
    $isValid = $account && $account['is_active'] && isSamePassword($kind . $id, $account['password_hash']);
    if (!$isValid) unset($_SESSION[$kind . '_id'], $_SESSION[$kind . '_email'], $_SESSION[$kind . '_name'], $_SESSION['account_keys']);
    return $valid[$kind . $id] = $isValid;
}

/** 대표로 로그인한다. 남아 있을 수 있는 직원 로그인은 반드시 지운다. */
function loginOwner(array $user): void {
    unset($_SESSION['staff_id'], $_SESSION['staff_store_id'], $_SESSION['staff_name'], $_SESSION['account_keys']);
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_name'] = $user['name'];
}

function requireLogin(): array {
    if (!hasValidAccount('user')) {
        header('Location: index.php');
        exit;
    }
    return [
        'id' => $_SESSION['user_id'],
        'email' => $_SESSION['user_email'],
        'name' => $_SESSION['user_name'],
    ];
}

function redirectIfLoggedIn(): void {
    if (isset($_SESSION['user_id'])) {
        header('Location: dashboard.php');
        exit;
    }
}
