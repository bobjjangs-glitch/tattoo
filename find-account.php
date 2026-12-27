<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/api/utils/Validator.php';
require_once __DIR__ . '/includes/login_throttle.php';
require_once __DIR__ . '/includes/account_recovery.php';

redirectIfLoggedIn();

$tab = ($_GET['tab'] ?? '') === 'password' ? 'password' : 'id';
$input = array_map(fn($key) => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '', ['name' => 'name', 'phone' => 'phone', 'email' => 'email']);
$error = '';
$accounts = null;
$mailSent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo = getDbConnection();
        ensureRecoverySchema($pdo);
        if ($tab === 'id' && ($input['name'] === '' || $input['phone'] === '')) {
            $error = '이름과 전화번호를 입력해주세요.';
        } elseif ($tab === 'password' && !Validator::isValidEmail($input['email'])) {
            $error = '올바른 이메일 형식이 아닙니다.';
        } elseif (!allowRecoveryAttempt($pdo, getClientIp())) {
            $error = '시도가 너무 많습니다. ' . RECOVERY_WINDOW_MINUTES . '분 후 다시 시도해주세요.';
        } elseif ($tab === 'id') {
            $accounts = findAccounts($pdo, $input['name'], $input['phone']);
        } else {
            sendResetMail($pdo, $input['email']);
            $mailSent = true;
        }
    } catch (Throwable $e) {
        error_log('[account recovery] ' . $e->getMessage());
        $error = '일시적인 오류가 발생했습니다. 잠시 후 다시 시도해주세요.';
    }
}

$e = fn($value) => htmlspecialchars((string)$value);
$support = '<a href="mailto:' . $e(SUPPORT_EMAIL) . '">' . $e(SUPPORT_EMAIL) . '</a>';
$pageTitle = $tab === 'id' ? '아이디 찾기' : '비밀번호 찾기';
include __DIR__ . '/includes/layout_head.php';
?>
<div class="auth-page">
  <div class="auth-card">
    <div class="auth-logo">CareForm</div>
    <nav class="auth-tabs" aria-label="계정 찾기">
      <?php foreach (['id' => '아이디 찾기', 'password' => '비밀번호 찾기'] as $key => $label): ?>
        <a href="find-account.php?tab=<?= $key ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= $label ?></a>
      <?php endforeach; ?>
    </nav>

    <?php if ($error): ?><div class="alert-error" role="alert"><?= $e($error) ?></div><?php endif; ?>

    <?php if ($accounts): ?>
      <p class="auth-note">가입된 아이디(이메일)입니다. 개인정보 보호를 위해 일부를 가렸습니다.</p>
      <ul class="found-accounts">
        <?php foreach ($accounts as $account): ?>
          <li>
            <strong><?= $e($account['email']) ?></strong>
            <span><?= $e($account['joined']) ?> 가입<?= $account['social_only'] ? ', 카카오 등 간편 로그인 계정' : '' ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
      <a class="btn-primary" href="index.php">로그인하기</a>
      <div class="auth-links"><a href="find-account.php?tab=password">비밀번호 찾기</a></div>
    <?php elseif ($mailSent): ?>
      <div class="alert-success" role="status">입력한 이메일로 가입된 계정이 있으면 재설정 링크를 보냅니다.</div>
      <p class="auth-note">메일의 링크는 <?= RESET_MINUTES ?>분 동안 쓸 수 있습니다. 보이지 않으면 스팸함을 확인하고, 그래도 없으면 <?= $support ?>로 문의해주세요.</p>
      <a class="btn-primary" href="index.php">로그인으로 돌아가기</a>
    <?php else: ?>
      <?php if ($accounts === []): ?>
        <div class="alert-error" role="alert">일치하는 계정이 없습니다. 이름과 전화번호를 확인해주세요.</div>
      <?php endif; ?>
      <form method="POST" action="find-account.php?tab=<?= $tab ?>">
        <?php if ($tab === 'id'): ?>
          <div class="form-group">
            <label for="name">이름</label>
            <input type="text" id="name" name="name" required autocomplete="name" value="<?= $e($input['name']) ?>">
          </div>
          <div class="form-group">
            <label for="phone">가입할 때 적은 전화번호</label>
            <input type="tel" id="phone" name="phone" required autocomplete="tel" inputmode="tel" value="<?= $e($input['phone']) ?>">
          </div>
          <button type="submit" class="btn-primary">아이디 찾기</button>
          <p class="auth-note">가입할 때 전화번호를 적지 않았다면 <?= $support ?>로 문의해주세요.</p>
        <?php else: ?>
          <div class="form-group">
            <label for="email">가입한 이메일</label>
            <input type="email" id="email" name="email" required autocomplete="email" value="<?= $e($input['email']) ?>">
          </div>
          <button type="submit" class="btn-primary">재설정 링크 받기</button>
        <?php endif; ?>
      </form>
    <?php endif; ?>

    <?php if (!$accounts && !$mailSent): ?><div class="auth-links"><a href="index.php">로그인으로 돌아가기</a></div><?php endif; ?>
  </div>
</div>
<?php include __DIR__ . '/includes/layout_foot.php'; ?>
