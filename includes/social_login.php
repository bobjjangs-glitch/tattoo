<?php
/**
 * 카카오, 네이버, 구글 로그인(OAuth 2.0). .env에 키가 있는 서비스만 버튼이 나온다.
 */
require_once __DIR__ . '/env.php';
require_once __DIR__ . '/session.php';

const SOCIAL_TTL = 600;
const SOCIAL_PROVIDERS = [
    'kakao' => [
        'label' => '카카오', 'needs_secret' => false,
        'authorize' => 'https://kauth.kakao.com/oauth/authorize', 'token' => 'https://kauth.kakao.com/oauth/token',
        'profile' => 'https://kapi.kakao.com/v2/user/me', 'params' => [],
        'id' => 'id', 'email' => 'kakao_account.email', 'name' => 'kakao_account.profile.nickname',
    ],
    'naver' => [
        'label' => '네이버', 'needs_secret' => true,
        'authorize' => 'https://nid.naver.com/oauth2.0/authorize', 'token' => 'https://nid.naver.com/oauth2.0/token',
        'profile' => 'https://openapi.naver.com/v1/nid/me', 'params' => [],
        'id' => 'response.id', 'email' => 'response.email', 'name' => 'response.name',
    ],
    'google' => [
        'label' => 'Google', 'needs_secret' => true,
        'authorize' => 'https://accounts.google.com/o/oauth2/v2/auth', 'token' => 'https://oauth2.googleapis.com/token',
        'profile' => 'https://openidconnect.googleapis.com/v1/userinfo', 'params' => ['scope' => 'openid email profile'],
        'id' => 'sub', 'email' => 'email', 'name' => 'name',
    ],
];

function socialKey(string $provider, string $name): ?string {
    return env(strtoupper($provider) . '_' . $name);
}

function enabledSocialProviders(): array {
    return array_filter(SOCIAL_PROVIDERS, fn($config, $provider) =>
        socialKey($provider, 'CLIENT_ID') && (!$config['needs_secret'] || socialKey($provider, 'CLIENT_SECRET')), ARRAY_FILTER_USE_BOTH);
}

/** 각 개발자센터에 등록하는 주소. 모든 서비스가 같은 주소를 쓴다. */
function socialCallbackUrl(): string {
    $host = env('APP_HOST', $_SERVER['HTTP_HOST'] ?? 'localhost');
    $scheme = preg_match('/^(localhost|127\.0\.0\.1)(:|$)/', $host) ? 'http' : 'https';
    return "$scheme://$host" . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/social-callback.php';
}

function socialAuthorizeUrl(string $provider): string {
    $state = bin2hex(random_bytes(16));
    $_SESSION['social_state'] = ['provider' => $provider, 'state' => $state, 'expires' => time() + SOCIAL_TTL];
    return SOCIAL_PROVIDERS[$provider]['authorize'] . '?' . http_build_query([
        'response_type' => 'code', 'client_id' => socialKey($provider, 'CLIENT_ID'),
        'redirect_uri' => socialCallbackUrl(), 'state' => $state,
    ] + SOCIAL_PROVIDERS[$provider]['params']);
}

/** 인가 코드로 프로필을 가져온다. 실패하면 예외를 던진다. */
function fetchSocialProfile(string $provider, string $code, string $state): array {
    $config = SOCIAL_PROVIDERS[$provider];
    $token = socialRequest($provider, $config['token'], [CURLOPT_POSTFIELDS => http_build_query(array_filter([
        'grant_type' => 'authorization_code', 'client_id' => socialKey($provider, 'CLIENT_ID'),
        'client_secret' => socialKey($provider, 'CLIENT_SECRET'), 'redirect_uri' => socialCallbackUrl(),
        'code' => $code, 'state' => $provider === 'naver' ? $state : null,
    ]))]);
    if (empty($token['access_token'])) throw new RuntimeException("$provider 토큰 발급 실패: " . ($token['error'] ?? ''));

    $raw = socialRequest($provider, $config['profile'], [CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token['access_token']]]);
    $read = function (string $path) use ($raw): string {
        $value = array_reduce(explode('.', $path), fn($node, $key) => is_array($node) ? ($node[$key] ?? null) : null, $raw);
        return is_scalar($value) ? trim((string)$value) : '';
    };
    if ($read($config['id']) === '') throw new RuntimeException("$provider 프로필에 회원 고유값이 없습니다.");
    return ['provider' => $provider, 'id' => $read($config['id']), 'email' => $read($config['email']), 'name' => $read($config['name'])];
}

function socialRequest(string $provider, string $url, array $options): array {
    // 시험할 때만 SOCIAL_API_BASE로 모의 서버를 쓴다
    if ($base = env('SOCIAL_API_BASE')) $url = $base . "/$provider" . parse_url($url, PHP_URL_PATH);
    $curl = curl_init($url);
    curl_setopt_array($curl, $options + [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10]);
    $response = curl_exec($curl);
    if ($response === false) throw new RuntimeException("$provider 연결 실패: " . curl_error($curl));
    return json_decode($response, true) ?: [];
}

function findSocialUser(PDO $pdo, array $profile): ?array {
    $stmt = $pdo->prepare('SELECT user_id FROM ss_social_accounts WHERE provider = ? AND provider_id = ?');
    $stmt->execute([$profile['provider'], $profile['id']]);
    $userId = $stmt->fetchColumn();
    if ($userId === false) return null;
    $stmt = $pdo->prepare('SELECT id, email, name, is_active FROM ss_users WHERE id = ?');
    $stmt->execute([$userId]);
    return $stmt->fetch() ?: null;
}

function linkSocialAccount(PDO $pdo, array $profile, string $userId): void {
    // 탈퇴한 회원에 묶여 있던 연결은 새 회원으로 바꾼다
    $pdo->prepare('INSERT INTO ss_social_accounts (provider, provider_id, user_id, created_at) VALUES (?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)')
        ->execute([$profile['provider'], $profile['id'], $userId, date('Y-m-d H:i:s')]);
}

/** 가입이나 연결을 기다리는 소셜 프로필 */
function pendingSocialProfile(): ?array {
    $profile = $_SESSION['social_pending'] ?? null;
    if ($profile && $profile['expires'] > time()) return $profile;
    unset($_SESSION['social_pending']);
    return null;
}

/** 이미 가입된 이메일은 자동으로 합치지 않고, 그 계정의 비밀번호로 로그인했을 때만 연결한다. */
function linkPendingSocialAccount(PDO $pdo, array $user): void {
    $profile = pendingSocialProfile();
    if ($profile && isset($profile['link_email']) && strcasecmp($profile['link_email'], $user['email']) === 0) {
        linkSocialAccount($pdo, $profile, (string)$user['id']);
    }
    unset($_SESSION['social_pending']);
}
