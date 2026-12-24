<?php
/**
 * 카카오, 네이버, 구글에서 돌아오는 주소. 연결된 회원이면 로그인하고, 처음이면 가입 화면으로 보낸다.
 */
require_once __DIR__ . '/includes/social_login.php';
require_once __DIR__ . '/api/config/database.php';

redirectIfLoggedIn();

$get = fn(string $key): string => is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
$saved = $_SESSION['social_state'] ?? null;
unset($_SESSION['social_state'], $_SESSION['social_pending']);

$fail = function (string $message): void {
    $_SESSION['login_error'] = $message;
    header('Location: index.php');
    exit;
};
if (!$saved || $saved['expires'] < time() || !hash_equals($saved['state'], $get('state'))) $fail('로그인 시간이 지났습니다. 다시 시도해주세요.');
$label = SOCIAL_PROVIDERS[$saved['provider']]['label'];
if ($get('code') === '') {
    if ($get('error') !== 'access_denied') error_log("[social] {$saved['provider']} " . substr($get('error'), 0, 100));
    $fail("$label 로그인을 취소했습니다.");
}

try {
    $profile = fetchSocialProfile($saved['provider'], $get('code'), $saved['state']);
    $pdo = getDbConnection();
    $user = findSocialUser($pdo, $profile);
} catch (Throwable $e) {
    error_log('[social] ' . $e->getMessage());
    $fail("$label 로그인을 하지 못했습니다. 잠시 후 다시 시도해주세요.");
}

if ($user) {
    if (!$user['is_active']) $fail('비활성화된 계정입니다. 고객센터에 문의해주세요.');
    loginOwner($pdo, $user);
    header('Location: dashboard.php');
    exit;
}
$_SESSION['social_pending'] = $profile + ['expires' => time() + SOCIAL_TTL];
header('Location: social-signup.php');
