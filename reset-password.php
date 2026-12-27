<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/account_recovery.php';

// 주소에 토큰이 있으므로 다른 사이트로 새거나 저장되지 않게 한다.
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$token = $_POST['t'] ?? $_GET['t'] ?? '';
$token = is_string($token) ? $token : '';
$error = '';
$reset = null;

try {
    $pdo = getDbConnection();
    ensureRecoverySchema($pdo);
    $reset = findReset($pdo, $token);

    if ($reset && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $password = (string)($_POST['password'] ?? '');
        if (strlen($password) < 8) {
            $error = '비밀번호는 8자리 이상이어야 합니다.';
        } elseif ($password !== (string)($_POST['password_confirm'] ?? '')) {
            $error = '비밀번호가 일치하지 않습니다.';
        } elseif (applyReset($pdo, $reset, $password)) {
            unset($_SESSION['user_id'], $_SESSION['user_email'], $_SESSION['user_name']);
            header('Location: index.php?reset=success');
            exit;
        } else {
            $reset = null;
        }
    }
} catch (Throwable $ex) {
    error_log('[password reset] ' . $ex->getMessage());
    $error = '일시적인 오류가 발생했습니다. 잠시 후 다시 시도해주세요.';
}

$e = fn($value) => htmlspecialchars((string)$value);
$pageTitle = '새 비밀번호 설정';
include __DIR__ . '/includes/layout_head.php';
?>
<div class="auth-page">
  <div class="auth-card">
    <div class="auth-logo">CareForm</div>
    <p class="auth-subtitle">새 비밀번호 설정</p>

    <?php if ($error): ?><div class="alert-error" role="alert"><?= $e($error) ?></div><?php endif; ?>

    <?php if ($reset): ?>
      <p class="auth-note"><strong><?= $e(maskEmail($reset['email'])) ?></strong> 계정의 비밀번호를 바꿉니다.</p>
      <form method="POST" action="reset-password.php">
        <input type="hidden" name="t" value="<?= $e($token) ?>">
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
    <?php elseif (!$error): ?>
      <div class="alert-error" role="alert">링크가 만료되었거나 이미 사용되었습니다.</div>
      <a class="btn-primary" href="find-account.php?tab=password">재설정 링크 다시 받기</a>
    <?php endif; ?>

    <div class="auth-links"><a href="index.php">로그인으로 돌아가기</a></div>
  </div>
</div>
<?php include __DIR__ . '/includes/layout_foot.php'; ?>
