<?php
/**
 * 관리자 비밀번호 재설정. 서버에 파일을 올릴 수 있는 사람만 쓸 수 있다.
 * admin/.recover.php 에 토큰의 sha256 해시를 올리면 30분 동안 한 번 열린다. 파일이 없으면 404.
 */
ini_set('display_errors', '0');
require_once __DIR__ . '/includes/admin_auth.php';
require_once __DIR__ . '/../api/config/database.php';
require_once __DIR__ . '/../includes/account_recovery.php';

const RECOVER_FILE = __DIR__ . '/.recover.php';
const RECOVER_MINUTES = 30;

header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$token = $_POST['t'] ?? $_GET['t'] ?? '';
$tokenHash = hash('sha256', is_string($token) ? $token : '');
$isOpen = is_file(RECOVER_FILE)
    && filemtime(RECOVER_FILE) > time() - RECOVER_MINUTES * 60
    && hash_equals((string)require RECOVER_FILE, $tokenHash);

$error = '';
$admins = [];
if ($isOpen) {
    try {
        $pdo = getDbConnection();
        ensureRecoverySchema($pdo);
        $stmt = $pdo->prepare('SELECT 1 FROM ss_password_resets WHERE token_hash = ?');
        $stmt->execute([$tokenHash]);
        $isOpen = !$stmt->fetchColumn();
        $admins = $pdo->query('SELECT id, email, name FROM ss_admin_users WHERE is_active = 1 ORDER BY created_at')->fetchAll();

        if ($isOpen && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $password = (string)($_POST['password'] ?? '');
            $email = array_column($admins, 'email', 'id')[$_POST['admin_id'] ?? ''] ?? null;
            if ($email === null) {
                $error = '관리자 계정을 골라주세요.';
            } elseif (strlen($password) < 8) {
                $error = '비밀번호는 8자리 이상이어야 합니다.';
            } elseif ($password !== (string)($_POST['password_confirm'] ?? '')) {
                $error = '비밀번호가 일치하지 않습니다.';
            } else {
                $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                $pdo->beginTransaction();
                // token_hash가 고유값이라 같은 링크로 두 번 바꿀 수 없다.
                $pdo->prepare("INSERT INTO ss_password_resets (user_id, token_hash, created_at, expires_at, used_at)
                    VALUES ('admin', ?, NOW(), NOW(), NOW())")->execute([$tokenHash]);
                $pdo->prepare('UPDATE ss_admin_users SET password_hash = ? WHERE id = ?')->execute([$hash, $_POST['admin_id']]);
                $pdo->prepare('DELETE FROM ss_admin_login_attempts WHERE email = ? AND success = 0')->execute([$email]);
                $pdo->commit();
                @unlink(RECOVER_FILE);
                unset($_SESSION['admin_id'], $_SESSION['admin_email'], $_SESSION['admin_name']);
                header('Location: index.php?reset=success');
                exit;
            }
        }
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        error_log('[admin recover] ' . $e->getMessage());
        $error = '일시적인 오류가 발생했습니다. 잠시 후 다시 시도해주세요.';
    }
}
if (!$isOpen) {
    http_response_code(404);
    exit('링크가 만료되었거나 이미 사용되었습니다.');
}
$e = fn($value) => htmlspecialchars((string)$value);
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<title>관리자 비밀번호 재설정 - CareForm Admin</title>
<link rel="stylesheet" href="/tattoo/assets/css/common.css">
<link rel="stylesheet" href="/tattoo/assets/css/theme-brand.css">
<link rel="stylesheet" href="/tattoo/admin/assets/css/admin-theme.css?v=<?= filemtime(__DIR__ . '/assets/css/admin-theme.css') ?>">
</head>
<body>
<div class="auth-page admin-auth-page">
  <div class="auth-card">
    <div class="auth-logo">CareForm<span class="admin-tag">Admin</span></div>
    <p class="auth-subtitle">관리자 비밀번호 재설정</p>
    <?php if ($error): ?><div class="alert-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <form method="POST" action="recover.php">
      <input type="hidden" name="t" value="<?= $e($token) ?>">
      <div class="form-group">
        <label for="admin_id">관리자 계정 (로그인 이메일)</label>
        <select id="admin_id" name="admin_id" required>
          <?php foreach ($admins as $a): ?><option value="<?= $e($a['id']) ?>"<?= ($_POST['admin_id'] ?? '') === $a['id'] ? ' selected' : '' ?>><?= $e($a['email']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="password">새 비밀번호 (8자 이상)</label>
        <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
      </div>
      <div class="form-group">
        <label for="password_confirm">새 비밀번호 확인</label>
        <input type="password" id="password_confirm" name="password_confirm" required minlength="8" autocomplete="new-password">
      </div>
      <button type="submit" class="btn-primary">비밀번호 바꾸기</button>
    </form>
  </div>
</div>
</body>
</html>
