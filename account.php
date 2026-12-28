<?php
/** 대표 계정: 비밀번호 변경. 바꾸면 다른 기기의 로그인은 풀린다. */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/login_throttle.php';
require_once __DIR__ . '/includes/social_login.php';
require_once __DIR__ . '/api/utils/Validator.php';

$user = requireLogin();
$pdo = getDbConnection();
$stmt = $pdo->prepare('SELECT email, name, phone, password_hash FROM ss_users WHERE id = ?');
$stmt->execute([$user['id']]);
$account = $stmt->fetch();
$hasPassword = (bool)$account['password_hash']; // 카카오 등으로만 가입했으면 비밀번호가 없다
$needsEmail = str_ends_with($account['email'], SOCIAL_EMAIL_DOMAIN);
ensureSocialSchema($pdo);
$stmt = $pdo->prepare('SELECT provider FROM ss_social_accounts WHERE BINARY user_id = BINARY ?');
$stmt->execute([$user['id']]);
$linked = $stmt->fetchAll(PDO::FETCH_COLUMN);

$post = fn(string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
$error = '';
$socialMessage = takeSocialMessage();
$notice = $socialMessage && $socialMessage['type'] === 'success' ? $socialMessage['text'] : ([
    'password' => '비밀번호를 저장했습니다. 다른 기기에서는 새 비밀번호로 다시 로그인해야 합니다.',
    'email' => '이메일을 저장했습니다. 안내 메일을 이 주소로 보냅니다.',
    'unlink' => '연결을 해제했습니다.',
][$_GET['changed'] ?? ''] ?? '');
if ($socialMessage && !$notice) $error = $socialMessage['text'];

$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? $post('action') : '';
if ($action === 'email' && $needsEmail) {
    $email = trim($post('email'));
    $stmt = $pdo->prepare('SELECT 1 FROM ss_users WHERE email = ?');
    $stmt->execute([$email]);
    if (!Validator::isValidEmail($email) || str_ends_with($email, SOCIAL_EMAIL_DOMAIN)) $error = '올바른 이메일 형식이 아닙니다.';
    elseif ($stmt->fetch()) $error = '이미 가입된 이메일입니다.';
    else {
        $pdo->prepare('UPDATE ss_users SET email = ? WHERE id = ?')->execute([$email, $user['id']]);
        $_SESSION['user_email'] = $email;
        header('Location: account.php?changed=email');
        exit;
    }
} elseif ($action === 'unlink') {
    // 로그인할 방법이 하나도 남지 않게 되는 해제는 막는다
    if (!$hasPassword && count($linked) < 2) $error = '비밀번호를 먼저 만든 뒤 연결을 해제해주세요.';
    else {
        $pdo->prepare('DELETE FROM ss_social_accounts WHERE BINARY user_id = BINARY ? AND provider = ?')->execute([$user['id'], $post('provider')]);
        header('Location: account.php?changed=unlink');
        exit;
    }
} elseif ($action === 'password') {
    $ip = getClientIp();
    if ($hasPassword && isOwnerLoginLocked($pdo, $account['email'], $ip)) {
        $error = '비밀번호를 너무 많이 틀렸습니다. ' . LOGIN_LOCK_MINUTES . '분 후 다시 시도해주세요.';
    } elseif ($hasPassword && !password_verify($post('current'), $account['password_hash'])) {
        recordOwnerLoginAttempt($pdo, $account['email'], $ip, false);
        $error = '현재 비밀번호가 맞지 않습니다.';
    } elseif (strlen($post('password')) < 8) {
        $error = '새 비밀번호는 8자리 이상이어야 합니다.';
    } elseif ($post('password') !== $post('password_confirm')) {
        $error = '새 비밀번호가 서로 다릅니다.';
    } else {
        $pdo->prepare('UPDATE ss_users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($post('password'), PASSWORD_BCRYPT, ['cost' => 12]), $user['id']]);
        unset($_SESSION['account_keys']);
        session_regenerate_id(true);
        header('Location: account.php?changed=password');
        exit;
    }
}

$e = fn($value) => htmlspecialchars((string)$value);
$pageTitle = '내 계정';
require_once __DIR__ . '/includes/layout_head.php';
?>
<div class="dashboard-layout">
  <aside class="sidebar">
    <div class="sidebar-logo"><span class="logo-text">CareForm</span></div>
    <nav class="sidebar-nav">
      <a href="dashboard.php" class="nav-item"><?= icon('home') ?><span>매장 목록</span></a>
      <a href="account.php" class="nav-item active" aria-current="page"><?= icon('settings') ?><span>내 계정</span></a>
    </nav>
    <div class="sidebar-footer"><form method="POST" action="logout.php"><button type="submit" class="logout-btn">로그아웃</button></form></div>
  </aside>
  <main class="main-content">
    <header class="dashboard-header"><span><?= $e($account['name']) ?>님</span></header>
    <div class="page-content">
      <div class="page-header"><h1 class="page-title">내 계정</h1></div>
      <?php if ($notice): ?><div class="alert-success" role="status"><?= $e($notice) ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
      <div class="settings-section">
        <h2>가입 정보</h2>
        <div class="plan-info-row"><span class="label">이름</span><span class="value"><?= $e($user['name']) ?></span></div>
        <div class="plan-info-row"><span class="label">이메일</span><span class="value"><?= $needsEmail ? '등록되지 않음' : $e($account['email']) ?></span></div>
        <div class="plan-info-row"><span class="label">전화번호</span><span class="value"><?= $e($account['phone'] ?: '-') ?></span></div>
        <?php if ($needsEmail): ?>
        <form method="POST" action="account.php">
          <input type="hidden" name="action" value="email">
          <div class="form-group">
            <label for="email">이용 기간 안내를 받을 이메일</label>
            <input type="email" id="email" name="email" required autocomplete="email">
          </div>
          <button type="submit" class="btn-primary">이메일 저장</button>
        </form>
        <?php endif; ?>
      </div>
      <?php if ($providers = array_filter(SOCIAL_PROVIDERS, fn($key) => in_array($key, $linked, true) || isSocialEnabled($pdo, $key), ARRAY_FILTER_USE_KEY)): ?>
      <div class="settings-section">
        <h2>간편 로그인</h2>
        <p class="section-desc">연결해 두면 비밀번호 없이 로그인할 수 있습니다.</p>
        <?php foreach ($providers as $provider => $config): ?>
        <div class="social-row">
          <strong><?= $config['label'] ?></strong>
          <?php if (in_array($provider, $linked, true)): ?>
          <form method="POST" action="account.php">
            <input type="hidden" name="action" value="unlink">
            <input type="hidden" name="provider" value="<?= $provider ?>">
            <button type="submit" class="btn-line">연결 해제</button>
          </form>
          <?php else: ?>
          <a href="auth/start.php?provider=<?= $provider ?>" class="btn-line">연결하기</a>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <div class="settings-section">
        <h2><?= $hasPassword ? '비밀번호 바꾸기' : '비밀번호 만들기' ?></h2>
        <form method="POST" action="account.php">
          <input type="hidden" name="action" value="password">
          <?php foreach (array_filter(['current' => $hasPassword ? '현재 비밀번호' : null, 'password' => '새 비밀번호 (8자리 이상)', 'password_confirm' => '새 비밀번호 확인']) as $name => $label): ?>
          <div class="form-group">
            <label for="<?= $name ?>"><?= $label ?></label>
            <input type="password" id="<?= $name ?>" name="<?= $name ?>" required <?= $name === 'current' ? 'autocomplete="current-password"' : 'minlength="8" autocomplete="new-password"' ?>>
          </div>
          <?php endforeach; ?>
          <button type="submit" class="btn-primary">저장</button>
        </form>
      </div>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/includes/layout_foot.php'; ?>
