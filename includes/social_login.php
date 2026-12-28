<?php
/** 카카오·네이버·구글 로그인(OAuth 2.0). 키는 관리자 > 설정에서 넣고, 키가 있는 서비스만 버튼이 나온다. */
require_once __DIR__ . '/env.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/support.php';
require_once __DIR__ . '/platform_settings.php';
require_once __DIR__ . '/../api/config/database.php';
require_once __DIR__ . '/../api/utils/Crypto.php';

const SOCIAL_EMAIL_DOMAIN = '@social.local'; // 이메일을 받지 못한 회원의 임시 주소
const SOCIAL_PROVIDERS = [
    'kakao' => [
        'label' => '카카오', 'needs_secret' => false, 'console' => 'https://developers.kakao.com/console/app',
        'authorize' => 'https://kauth.kakao.com/oauth/authorize', 'token' => 'https://kauth.kakao.com/oauth/token',
        'profile' => 'https://kapi.kakao.com/v2/user/me',
        // scope를 보내지 않으면 카카오 동의항목에 켜 둔 것만 묻는다. 허용되지 않은 항목을 요구하면 로그인이 막힌다.
        'params' => [], 'id' => 'id', 'name' => 'kakao_account.profile.nickname',
        'email' => 'kakao_account.email', 'verified' => 'kakao_account.is_email_verified',
    ],
    'naver' => [
        'label' => '네이버', 'needs_secret' => true, 'console' => 'https://developers.naver.com/apps/#/list',
        'authorize' => 'https://nid.naver.com/oauth2.0/authorize', 'token' => 'https://nid.naver.com/oauth2.0/token',
        'profile' => 'https://openapi.naver.com/v1/nid/me',
        'params' => [], 'id' => 'response.id', 'name' => 'response.name',
        'email' => 'response.email', 'verified' => null, // 확인된 주소인지 알려 주지 않는다
    ],
    'google' => [
        'label' => 'Google', 'needs_secret' => true, 'console' => 'https://console.cloud.google.com/apis/credentials',
        'authorize' => 'https://accounts.google.com/o/oauth2/v2/auth', 'token' => 'https://oauth2.googleapis.com/token',
        'profile' => 'https://openidconnect.googleapis.com/v1/userinfo',
        'params' => ['scope' => 'openid email profile', 'prompt' => 'select_account'], 'id' => 'sub', 'name' => 'name',
        'email' => 'email', 'verified' => 'email_verified',
    ],
];

/** 관리자가 저장한 키를 먼저 쓰고, 없으면 .env 값을 쓴다. */
function socialKeys(PDO $pdo, string $provider): array {
    $prefix = strtoupper($provider);
    $savedId = getPlatformSetting($pdo, "{$provider}_client_id", '');
    if ($savedId !== '') {
        $secret = getPlatformSetting($pdo, "{$provider}_client_secret", '');
        return ['id' => $savedId, 'secret' => $secret === '' ? '' : Crypto::decrypt($secret)];
    }
    return ['id' => (string)env("{$prefix}_CLIENT_ID"), 'secret' => (string)env("{$prefix}_CLIENT_SECRET")];
}

function isSocialEnabled(PDO $pdo, string $provider): bool {
    $keys = socialKeys($pdo, $provider);
    return $keys['id'] !== '' && (!SOCIAL_PROVIDERS[$provider]['needs_secret'] || $keys['secret'] !== '');
}

/** 로그인 화면에 보여줄 서비스. 구글은 카카오톡 같은 앱 안의 브라우저에서 로그인을 막으므로 뺀다. */
function enabledSocialProviders(): array {
    $isInApp = preg_match('/KAKAOTALK|NAVER\(|Instagram|FBAN|FBAV|Line\//', $_SERVER['HTTP_USER_AGENT'] ?? '');
    try {
        $pdo = getDbConnection();
        return array_filter(SOCIAL_PROVIDERS, fn($config, $provider) =>
            !($isInApp && $provider === 'google') && isSocialEnabled($pdo, $provider), ARRAY_FILTER_USE_BOTH);
    } catch (Throwable $e) {
        error_log('[social] ' . $e->getMessage());
        return [];
    }
}

/** 각 개발자센터에 똑같이 등록해야 하는 주소 */
function socialCallbackUrl(string $provider): string {
    return env('SOCIAL_TEST_ORIGIN') ? env('SOCIAL_TEST_ORIGIN') . "/tattoo/auth/{$provider}_callback.php" : publicUrl("auth/{$provider}_callback.php");
}

/** 로그인 화면(로그인한 상태면 내 계정)으로 돌려보내며 안내를 한 번 보여준다. */
function leaveSocialLogin(string $message, string $type = 'error'): never {
    $_SESSION['social_message'] = ['text' => $message, 'type' => $type];
    header('Location: ../' . (isset($_SESSION['user_id']) ? 'account.php' : 'index.php'));
    exit;
}

function takeSocialMessage(): ?array {
    $message = $_SESSION['social_message'] ?? null;
    unset($_SESSION['social_message']);
    return $message;
}

function startSocialLogin(string $provider): never {
    if (!isset(SOCIAL_PROVIDERS[$provider])) leaveSocialLogin('지원하지 않는 로그인입니다.');
    $pdo = getDbConnection();
    if (!isSocialEnabled($pdo, $provider)) leaveSocialLogin(SOCIAL_PROVIDERS[$provider]['label'] . ' 로그인은 아직 준비 중입니다.');
    unset($_SESSION['social_pending']);
    $state = bin2hex(random_bytes(16));
    $_SESSION['social_state'][$provider] = $state;
    header('Location: ' . socialEndpoint($provider, 'authorize') . '?' . http_build_query([
        'response_type' => 'code', 'client_id' => socialKeys($pdo, $provider)['id'],
        'redirect_uri' => socialCallbackUrl($provider), 'state' => $state,
    ] + SOCIAL_PROVIDERS[$provider]['params']));
    exit;
}

/** 로그인 서비스에서 돌아왔을 때: 로그인한 회원이면 계정을 연결하고, 아니면 로그인하거나 가입시킨다. */
function finishSocialLogin(string $provider): never {
    $label = SOCIAL_PROVIDERS[$provider]['label'];
    $get = fn(string $key): string => is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
    $state = $_SESSION['social_state'][$provider] ?? '';
    unset($_SESSION['social_state'][$provider]);
    if ($state === '' || !hash_equals($state, $get('state'))) leaveSocialLogin('로그인 시간이 지났습니다. 다시 시도해주세요.');
    $pdo = getDbConnection();

    try {
        if ($get('code') === '') {
            if ($get('error') === 'access_denied') leaveSocialLogin("$label 로그인을 취소했습니다.");
            throw new RuntimeException('인증 거절: ' . $get('error') . ' ' . $get('error_description'));
        }
        $profile = fetchSocialProfile($pdo, $provider, $get('code'), $state);
        ensureSocialSchema($pdo);
        $linkedId = findSocialUserId($pdo, $provider, $profile['id']);
        if (hasValidAccount('user')) {
            if ($linkedId !== null && $linkedId !== (string)$_SESSION['user_id']) leaveSocialLogin("이미 다른 회원에게 연결된 $label 계정입니다.");
            if ($linkedId === null) linkSocialAccount($pdo, $provider, $profile, (string)$_SESSION['user_id']);
            leaveSocialLogin("$label 계정을 연결했습니다. 다음부터 {$label}로 로그인할 수 있습니다.", 'success');
        }
        $user = findUserById($pdo, $linkedId ?? signUpWithSocial($pdo, $provider, $profile));
        setPlatformSetting($pdo, "{$provider}_last_error", '');
    } catch (Throwable $e) {
        error_log("[social] $provider " . $e->getMessage());
        // 서버 로그를 볼 수 없는 호스팅이라 관리자 화면에서 원인을 확인하게 남긴다
        try { setPlatformSetting($pdo, "{$provider}_last_error", mb_substr(date('m-d H:i ') . $e->getMessage(), 0, 200)); } catch (Throwable) {}
        leaveSocialLogin("$label 로그인을 하지 못했습니다. 잠시 후 다시 시도하거나 이메일로 로그인해주세요.");
    }
    if (!$user['is_active']) leaveSocialLogin('비활성화된 계정입니다. 고객센터에 문의해주세요.');

    $pdo->prepare('UPDATE ss_users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
    loginOwner($user);
    header('Location: ../dashboard.php');
    exit;
}

/** 시험할 때만 SOCIAL_TEST_API로 모의 서버를 쓴다. */
function socialEndpoint(string $provider, string $name): string {
    $url = SOCIAL_PROVIDERS[$provider][$name];
    return env('SOCIAL_TEST_API') ? env('SOCIAL_TEST_API') . "/$provider/$name" : $url;
}

function fetchSocialProfile(PDO $pdo, string $provider, string $code, string $state): array {
    $keys = socialKeys($pdo, $provider);
    $token = requestSocial(socialEndpoint($provider, 'token'), [CURLOPT_POSTFIELDS => http_build_query(array_filter([
        'grant_type' => 'authorization_code', 'client_id' => $keys['id'], 'client_secret' => $keys['secret'],
        'redirect_uri' => socialCallbackUrl($provider), 'code' => $code, 'state' => $provider === 'naver' ? $state : null,
    ]))]);
    if (empty($token['access_token'])) {
        throw new RuntimeException('토큰 발급 실패 ' . implode(' ', array_filter([$token['error_code'] ?? '', $token['error'] ?? '', $token['error_description'] ?? ''])));
    }
    $raw = requestSocial(socialEndpoint($provider, 'profile'), [CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token['access_token']]]);
    $read = function (?string $path) use ($raw) {
        $value = array_reduce(explode('.', (string)$path), fn($node, $key) => is_array($node) ? ($node[$key] ?? null) : null, $raw);
        return is_scalar($value) ? $value : null;
    };
    $config = SOCIAL_PROVIDERS[$provider];
    $id = (string)$read($config['id']);
    if ($id === '') throw new RuntimeException('프로필에 회원 고유값이 없습니다. ' . ($raw['message'] ?? $raw['msg'] ?? ''));
    $email = (string)$read($config['email']);
    $isUsable = filter_var($email, FILTER_VALIDATE_EMAIL) && (!$config['verified'] || filter_var($read($config['verified']), FILTER_VALIDATE_BOOLEAN));
    return ['id' => $id, 'email' => $isUsable ? $email : '', 'name' => mb_substr(trim((string)$read($config['name'])), 0, 50) ?: "{$config['label']} 회원"];
}

function requestSocial(string $url, array $options): array {
    $curl = curl_init($url);
    curl_setopt_array($curl, $options + [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10]);
    $response = curl_exec($curl);
    if ($response === false) throw new RuntimeException('연결 실패: ' . curl_error($curl));
    return json_decode($response, true) ?: [];
}

function ensureSocialSchema(PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS ss_social_accounts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id VARCHAR(36) NOT NULL,
        provider VARCHAR(20) NOT NULL,
        provider_user_id VARCHAR(191) NOT NULL,
        email VARCHAR(255) NULL,
        created_at DATETIME NOT NULL,
        UNIQUE KEY uq_provider_user (provider, provider_user_id),
        KEY idx_user (user_id)
    ) DEFAULT CHARSET=utf8mb4');
}

function findSocialUserId(PDO $pdo, string $provider, string $providerUserId): ?string {
    $stmt = $pdo->prepare('SELECT u.id FROM ss_social_accounts s JOIN ss_users u ON BINARY u.id = BINARY s.user_id WHERE s.provider = ? AND s.provider_user_id = ?');
    $stmt->execute([$provider, $providerUserId]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (string)$id;
}

function findUserById(PDO $pdo, string $id): array {
    $stmt = $pdo->prepare('SELECT id, email, name, is_active FROM ss_users WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch();
}

function linkSocialAccount(PDO $pdo, string $provider, array $profile, string $userId): void {
    // 지워진 회원에게 남아 있던 연결은 새 회원으로 바꾼다
    $pdo->prepare('DELETE FROM ss_social_accounts WHERE provider = ? AND provider_user_id = ?')->execute([$provider, $profile['id']]);
    $pdo->prepare('INSERT INTO ss_social_accounts (user_id, provider, provider_user_id, email, created_at) VALUES (?, ?, ?, ?, NOW())')
        ->execute([$userId, $provider, $profile['id'], $profile['email'] ?: null]);
}

/**
 * 처음 온 사람을 가입시키고 회원 번호를 돌려준다.
 * 같은 이메일의 회원이 있으면 바로 합치지 않고, 그 회원의 비밀번호로 로그인했을 때 연결한다.
 * 가입 때 이메일 주인인지 확인하지 않아 남의 계정과 섞일 수 있기 때문이다.
 */
function signUpWithSocial(PDO $pdo, string $provider, array $profile): string {
    $stmt = $pdo->prepare('SELECT 1 FROM ss_users WHERE email = ?');
    $stmt->execute([$profile['email']]);
    if ($profile['email'] !== '' && $stmt->fetch()) {
        $_SESSION['social_pending'] = ['provider' => $provider, 'profile' => $profile, 'until' => time() + 600];
        header('Location: ../index.php');
        exit;
    }
    $pdo->beginTransaction();
    try {
        $email = $profile['email'] ?: $provider . '_' . substr(hash('sha256', $profile['id']), 0, 20) . SOCIAL_EMAIL_DOMAIN;
        $pdo->prepare("INSERT INTO ss_users (email, password_hash, name, phone, is_active, created_at) VALUES (?, '', ?, NULL, 1, NOW())")
            ->execute([$email, $profile['name']]);
        $stmt = $pdo->prepare('SELECT id FROM ss_users WHERE email = ?');
        $stmt->execute([$email]);
        $userId = (string)$stmt->fetchColumn();
        linkSocialAccount($pdo, $provider, $profile, $userId);
        $pdo->commit();
        return $userId;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** 비밀번호를 확인하면 연결할 간편 로그인. 10분이 지나면 버린다. */
function pendingSocialLink(): ?array {
    $pending = $_SESSION['social_pending'] ?? null;
    if ($pending && $pending['until'] < time()) unset($_SESSION['social_pending']);
    return $_SESSION['social_pending'] ?? null;
}

/** 이메일로 로그인한 회원이 안내에 나온 그 이메일의 주인일 때만 연결한다. */
function linkPendingSocial(PDO $pdo, array $user): void {
    $pending = pendingSocialLink();
    unset($_SESSION['social_pending']);
    if (!$pending || strcasecmp($pending['profile']['email'], $user['email']) !== 0) return;
    try {
        if (findSocialUserId($pdo, $pending['provider'], $pending['profile']['id']) === null) {
            linkSocialAccount($pdo, $pending['provider'], $pending['profile'], (string)$user['id']);
        }
    } catch (Throwable $e) {
        error_log('[social] link ' . $e->getMessage()); // 연결에 실패해도 로그인은 된다
    }
}
