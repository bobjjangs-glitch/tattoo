<?php
/**
 * 소셜 로그인으로 처음 온 회원의 가입 화면. 이메일을 받지 못한 서비스도 있어 직접 확인받는다.
 */
require_once __DIR__ . '/includes/social_login.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/api/utils/Validator.php';

redirectIfLoggedIn();
$profile = pendingSocialProfile();
if (!$profile) {
    $_SESSION['login_error'] = '가입 시간이 지났습니다. 다시 시도해주세요.';
    header('Location: index.php');
    exit;
}

$label = SOCIAL_PROVIDERS[$profile['provider']]['label'];
$post = fn(string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$name = $isPost ? $post('name') : $profile['name'];
$email = $isPost ? $post('email') : $profile['email'];
$_SESSION['csrf_token'] = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(32));
$error = '';

if ($isPost) {
    if (!hash_equals($_SESSION['csrf_token'], $post('csrf_token'))) $error = '화면이 만료되었습니다. 다시 시도해주세요.';
    elseif ($name === '' || mb_strlen($name) > 50) $error = '이름을 50자 이내로 입력해주세요.';
    elseif (!Validator::isValidEmail($email)) $error = '올바른 이메일 형식이 아닙니다.';
    elseif ($post('agree') !== '1') $error = '이용약관과 개인정보처리방침에 동의해주세요.';
    else {
        try {
            $pdo = getDbConnection();
            $stmt = $pdo->prepare('SELECT 1 FROM ss_users WHERE email = ?');
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $_SESSION['social_pending']['link_email'] = $email;
                $_SESSION['login_error'] = "이미 가입된 이메일입니다. 비밀번호로 로그인하면 {$label} 계정이 연결됩니다.";
                header('Location: index.php');
                exit;
            }
            $pdo->beginTransaction();
            // 비밀번호로는 로그인할 수 없도록 아무도 모르는 값을 넣는다
            $pdo->prepare('INSERT INTO ss_users (email, password_hash, name, phone, is_active, created_at) VALUES (?, ?, ?, NULL, 1, NOW())')
                ->execute([$email, password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT), $name]);
            $user = ['id' => $pdo->lastInsertId(), 'email' => $email, 'name' => $name];
            linkSocialAccount($pdo, $profile, $user['id']);
            $pdo->commit();

            unset($_SESSION['social_pending']);
            loginOwner($pdo, $user);
            header('Location: dashboard.php');
            exit;
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            error_log('[social-signup] ' . $e->getMessage());
            $error = '가입 처리 중 오류가 발생했습니다. 잠시 후 다시 시도해주세요.';
        }
    }
}

$pageTitle = '회원가입';
include __DIR__ . '/includes/layout_head.php';
?>
<div class="auth-page">
  <div class="auth-card">
    <div class="auth-logo">CareForm</div>
    <p class="auth-subtitle"><?= $label ?> 계정으로 가입합니다</p>
    <?php if ($error): ?><div class="alert-error" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
      <div class="form-group">
        <label for="name">이름</label>
        <input type="text" id="name" name="name" maxlength="50" required value="<?= htmlspecialchars($name) ?>">
      </div>
      <div class="form-group">
        <label for="email">이메일 (결제와 만료 안내를 받습니다)</label>
        <input type="email" id="email" name="email" required autocomplete="email" value="<?= htmlspecialchars($email) ?>">
      </div>
      <label class="social-agree">
        <input type="checkbox" name="agree" value="1" required>
        <span><a href="terms.php" target="_blank">이용약관</a>과 <a href="privacy.php" target="_blank">개인정보처리방침</a>에 동의합니다</span>
      </label>
      <button type="submit" class="btn-primary">가입하고 시작하기</button>
    </form>
    <div class="auth-links"><a href="index.php">로그인으로 돌아가기</a></div>
  </div>
</div>
<?php include __DIR__ . '/includes/layout_foot.php'; ?>
