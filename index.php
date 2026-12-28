<?php
// 운영 환경에서는 화면에 오류를 노출하지 않고 로그로만 남긴다.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/login_throttle.php';

redirectIfLoggedIn();

$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $ip = getClientIp();

    if (!$email || !$password) {
        $errorMsg = '이메일과 비밀번호를 입력해주세요.';
    } else {
        try {
            $pdo = getDbConnection();

            if (isOwnerLoginLocked($pdo, $email, $ip)) {
                $errorMsg = '로그인 시도가 너무 많습니다. ' . LOGIN_LOCK_MINUTES . '분 후 다시 시도해주세요.';
            } else {
                $stmt = $pdo->prepare('SELECT id, email, password_hash, name, is_active FROM ss_users WHERE email = ?');
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if (!$user || !$user['password_hash'] || !password_verify($password, $user['password_hash'])) {
                    // password_hash가 NULL인 경우는 소셜 로그인으로만 가입된 계정이므로
                    // 여기서 반드시 실패 처리해야 한다(비밀번호 없는 계정을 빈 문자열 검증으로 통과시키면 안 됨).
                    recordOwnerLoginAttempt($pdo, $email, $ip, false);
                    $errorMsg = '이메일 또는 비밀번호가 일치하지 않습니다.';
                } elseif (!$user['is_active']) {
                    recordOwnerLoginAttempt($pdo, $email, $ip, false);
                    $errorMsg = '비활성화된 계정입니다. 고객센터에 문의해주세요.';
                } else {
                    recordOwnerLoginAttempt($pdo, $email, $ip, true);

                    $pdo->prepare('UPDATE ss_users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);

                    // ⚠ 핵심 수정: 이전에 남아있을 수 있는 직원(staff) 세션 값을 반드시 제거
                    unset($_SESSION['staff_id'], $_SESSION['staff_store_id'], $_SESSION['staff_name'], $_SESSION['account_keys']);

                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_name'] = $user['name'];

                    header('Location: dashboard.php');
                    exit;
                }
            }
        } catch (Throwable $e) {
            error_log('[login] ' . $e->getMessage());
            $errorMsg = '일시적인 오류가 발생했습니다. 잠시 후 다시 시도해주세요.';
        }
    }
}

// 소셜 로그인 콜백에서 실패 시 붙여주는 쿼리스트링 처리
$socialError = $_GET['social_error'] ?? null;
$socialErrorMessages = [
    'kakao_denied'  => '카카오 로그인이 취소되었습니다.',
    'naver_denied'  => '네이버 로그인이 취소되었습니다.',
    'apple_denied'  => 'Apple 로그인이 취소되었습니다.',
    'invalid_state' => '로그인 요청이 만료되었습니다. 다시 시도해주세요.',
    'kakao_failed'  => '카카오 로그인 처리 중 오류가 발생했습니다.',
    'naver_failed'  => '네이버 로그인 처리 중 오류가 발생했습니다.',
    'apple_failed'  => 'Apple 로그인 처리 중 오류가 발생했습니다.',
];
if ($socialError && isset($socialErrorMessages[$socialError]) && !$errorMsg) {
    $errorMsg = $socialErrorMessages[$socialError];
}

$notice = match (true) {
    ($_GET['reset'] ?? '') === 'success' => '비밀번호를 바꿨습니다. 새 비밀번호로 로그인해주세요.',
    ($_GET['signup'] ?? '') === 'success' => '가입이 완료되었습니다. 로그인해주세요.',
    default => '',
};

$pageTitle = '로그인';
include __DIR__ . '/includes/layout_head.php';
?>
<div class="auth-page">
  <div class="auth-card">
    <div class="auth-logo">CareForm</div>
    <p class="auth-subtitle">이메일로 로그인하세요</p>

    <?php if ($errorMsg): ?>
      <div class="alert-error"><?php echo htmlspecialchars($errorMsg); ?></div>
    <?php elseif ($notice): ?>
      <div class="alert-success" role="status"><?php echo $notice; ?></div>
    <?php endif; ?>

    <form method="POST" action="index.php">
      <div class="form-group">
        <label>이메일</label>
        <input type="email" name="email" required autocomplete="email">
      </div>
      <div class="form-group">
        <label>비밀번호</label>
        <input type="password" name="password" required autocomplete="current-password">
      </div>
      <button type="submit" class="btn-primary">로그인</button>
    </form>
    <div class="auth-links">
      <a href="find-account.php">아이디 찾기</a> <a href="find-account.php?tab=password">비밀번호 찾기</a>
    </div>

    <div class="social-divider"><span>또는</span></div>
    <div class="social-login-list">
      <a href="auth/kakao_start.php" class="btn-social btn-kakao">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 4C6.800 4 2.500 7.300 2.500 11.400c0 2.600 1.800 4.900 4.500 6.200l-.9 3.300 3.900-2.500c.7.1 1.300.1 2 .1 5.200 0 9.500-3.200 9.500-7.100S17.200 4 12 4z"/></svg>카카오로 로그인
      </a>
      <?php if (env('NAVER_CLIENT_ID') && env('NAVER_CLIENT_SECRET')): ?>
      <a href="auth/naver_start.php" class="btn-social btn-naver">
        <span class="btn-social-icon">N</span>네이버로 로그인
      </a>
      <?php endif; ?>
      <?php if (env('APPLE_CLIENT_ID') && env('APPLE_TEAM_ID')): ?>
      <a href="auth/apple_start.php" class="btn-social btn-apple">
        <span class="btn-social-icon"></span>Apple로 로그인
      </a>
      <?php endif; ?>
    </div>

    <div class="auth-links">
      아직 계정이 없으신가요? <a href="signup.php">회원가입</a>
    </div>
  </div>
</div>
<style>
.social-divider {
  display: flex;
  align-items: center;
  text-align: center;
  margin: 20px 0;
  color: #999;
  font-size: 13px;
}
.social-divider::before,
.social-divider::after {
  content: '';
  flex: 1;
  border-bottom: 1px solid #e5e5e5;
}
.social-divider span { padding: 0 10px; }

.social-login-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-bottom: 8px;
}
.btn-social {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 12px;
  border-radius: 8px;
  font-weight: 600;
  font-size: 15px;
  text-decoration: none;
  transition: opacity 0.15s ease;
}
.btn-social:hover { opacity: 0.88; }
.btn-social-icon { font-size: 16px; line-height: 1; }

.btn-kakao { background: #FEE500; color: #191600; }
.btn-naver { background: #03C75A; color: #fff; }
.btn-apple { background: #000; color: #fff; }
</style>
<?php include __DIR__ . '/includes/layout_foot.php'; ?>
