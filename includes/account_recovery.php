<?php
/** 아이디·비밀번호 찾기. 재설정 토큰은 해시로만 저장하고, 링크는 한 번만 쓸 수 있다. */
require_once __DIR__ . '/env.php';
require_once __DIR__ . '/support.php';

const RESET_MINUTES = 60;             // 재설정 링크 유효 시간
const RESET_MAILS_PER_WINDOW = 3;     // 한 계정에 보내는 메일 수
const RECOVERY_TRIES_PER_WINDOW = 10; // 한 IP의 찾기 시도 수
const RECOVERY_WINDOW_MINUTES = 15;

function ensureRecoverySchema(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS ss_password_resets (
        id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id    VARCHAR(36) NOT NULL,
        token_hash CHAR(64)    NOT NULL,
        created_at DATETIME    NOT NULL,
        expires_at DATETIME    NOT NULL,
        used_at    DATETIME    NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_password_resets_token (token_hash),
        KEY idx_password_resets_user (user_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS ss_recovery_attempts (
        id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        ip_address VARCHAR(45) NOT NULL,
        created_at DATETIME    NOT NULL,
        PRIMARY KEY (id),
        KEY idx_recovery_attempts_ip (ip_address, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
}

/** 시도를 먼저 기록하고 한도 안인지 돌려준다. */
function allowRecoveryAttempt(PDO $pdo, string $ip): bool
{
    $pdo->exec('DELETE FROM ss_recovery_attempts WHERE created_at < NOW() - INTERVAL 1 DAY');
    $pdo->prepare('INSERT INTO ss_recovery_attempts (ip_address, created_at) VALUES (?, NOW())')->execute([$ip]);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM ss_recovery_attempts
        WHERE ip_address = ? AND created_at >= NOW() - INTERVAL ' . RECOVERY_WINDOW_MINUTES . ' MINUTE');
    $stmt->execute([$ip]);
    return (int)$stmt->fetchColumn() <= RECOVERY_TRIES_PER_WINDOW;
}

/** 이름과 전화번호가 모두 맞는 계정. 이메일은 가려서 돌려준다. */
function findAccounts(PDO $pdo, string $name, string $phone): array
{
    $digits = preg_replace('/\D/', '', $phone);
    if ($name === '' || strlen($digits) < 9) return [];
    $stmt = $pdo->prepare("SELECT email, password_hash, created_at FROM ss_users
        WHERE name = ? AND is_active = 1
          AND REPLACE(REPLACE(REPLACE(phone, '-', ''), ' ', ''), '.', '') = ? ORDER BY created_at DESC LIMIT 5");
    $stmt->execute([$name, $digits]);
    return array_map(fn($u) => [
        'email' => maskEmail($u['email']),
        'joined' => substr((string)$u['created_at'], 0, 10),
        'social_only' => !$u['password_hash'],
    ], $stmt->fetchAll());
}

function maskEmail(string $email): string
{
    [$local, $domain] = explode('@', $email, 2) + ['', ''];
    $shown = mb_substr($local, 0, mb_strlen($local) > 3 ? 3 : 1);
    return $shown . str_repeat('*', max(3, mb_strlen($local) - mb_strlen($shown))) . '@' . $domain;
}

/** 재설정 링크를 만든다. 주소는 이때만 알 수 있다. */
function createResetLink(PDO $pdo, string $userId): string
{
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO ss_password_resets (user_id, token_hash, created_at, expires_at)
        VALUES (?, ?, NOW(), NOW() + INTERVAL ' . RESET_MINUTES . ' MINUTE)')->execute([$userId, hash('sha256', $token)]);
    // 접속 주소(Host)는 조작할 수 있으므로 링크에 쓰지 않는다.
    return 'https://' . env('APP_HOST', SITE_HOST) . '/tattoo/reset-password.php?t=' . $token;
}

/** 가입된 이메일이면 재설정 메일을 보낸다. 가입 여부는 화면에 알리지 않으므로 결과를 돌려주지 않는다. */
function sendResetMail(PDO $pdo, string $email): void
{
    $stmt = $pdo->prepare('SELECT id, email FROM ss_users WHERE email = ? AND is_active = 1');
    $stmt->execute([$email]);
    if (!$user = $stmt->fetch()) return;

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM ss_password_resets
        WHERE user_id = ? AND created_at >= NOW() - INTERVAL ' . RECOVERY_WINDOW_MINUTES . ' MINUTE');
    $stmt->execute([$user['id']]);
    if ((int)$stmt->fetchColumn() >= RESET_MAILS_PER_WINDOW) return;

    $link = createResetLink($pdo, (string)$user['id']);
    $sent = @mail($user['email'], '=?UTF-8?B?' . base64_encode('[CareForm] 비밀번호 재설정 안내') . '?=',
        "안녕하세요, CareForm입니다.\n\n아래 주소에서 새 비밀번호를 정해 주세요.\n{$link}\n\n"
        . RESET_MINUTES . "분 동안 한 번만 쓸 수 있습니다.\n직접 요청하지 않았다면 이 메일을 무시하세요. 비밀번호는 바뀌지 않습니다.\n",
        'From: CareForm <no-reply@' . env('APP_HOST', SITE_HOST) . ">\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit");
    if (!$sent) error_log('[account recovery] 재설정 메일 발송 실패');
}

/** 아직 쓸 수 있는 재설정 요청과 가려진 이메일 */
function findReset(PDO $pdo, string $token): ?array
{
    $stmt = $pdo->prepare('SELECT id, user_id FROM ss_password_resets
        WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()');
    $stmt->execute([hash('sha256', $token)]);
    if (!$reset = $stmt->fetch()) return null;
    $stmt = $pdo->prepare('SELECT email FROM ss_users WHERE id = ? AND is_active = 1');
    $stmt->execute([$reset['user_id']]);
    $email = $stmt->fetchColumn();
    return $email === false ? null : $reset + ['email' => $email];
}

/** 비밀번호를 바꾸고 남은 링크를 모두 닫는다. 동시에 두 번 눌러도 한 번만 성공한다. */
function applyReset(PDO $pdo, array $reset, string $password): bool
{
    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('UPDATE ss_password_resets SET used_at = NOW()
            WHERE id = ? AND used_at IS NULL AND expires_at > NOW()');
        $stmt->execute([$reset['id']]);
        if (!$stmt->rowCount()) {
            $pdo->rollBack();
            return false;
        }
        $pdo->prepare('UPDATE ss_password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$reset['user_id']]);
        $pdo->prepare('UPDATE ss_users SET password_hash = ? WHERE id = ?')->execute([$hash, $reset['user_id']]);
        // 여러 번 틀려 잠긴 상태였다면 바로 로그인할 수 있게 푼다.
        $pdo->prepare('DELETE FROM ss_owner_login_attempts WHERE email = ? AND success = 0')->execute([$reset['email']]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
