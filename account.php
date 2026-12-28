<?php
/** 대표 계정: 비밀번호 변경. 바꾸면 다른 기기의 로그인은 풀린다. */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/login_throttle.php';

$user = requireLogin();
$pdo = getDbConnection();
$stmt = $pdo->prepare('SELECT email, name, phone, password_hash FROM ss_users WHERE id = ?');
$stmt->execute([$user['id']]);
$account = $stmt->fetch();
$hasPassword = (bool)$account['password_hash']; // 카카오 등으로만 가입했으면 비밀번호가 없다

$post = fn(string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
        header('Location: account.php?changed=1');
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
      <?php if (isset($_GET['changed'])): ?><div class="alert-success" role="status">비밀번호를 바꿨습니다. 다른 기기에서는 새 비밀번호로 다시 로그인해야 합니다.</div><?php endif; ?>
      <?php if ($error): ?><div class="alert-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
      <div class="settings-section">
        <h2>가입 정보</h2>
        <div class="plan-info-row"><span class="label">이메일</span><span class="value"><?= $e($account['email']) ?></span></div>
        <div class="plan-info-row"><span class="label">전화번호</span><span class="value"><?= $e($account['phone'] ?: '-') ?></span></div>
      </div>
      <div class="settings-section">
        <h2><?= $hasPassword ? '비밀번호 바꾸기' : '비밀번호 만들기' ?></h2>
        <form method="POST" action="account.php">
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
