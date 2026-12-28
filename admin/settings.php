<?php
require_once __DIR__ . '/includes/admin_auth.php';
require_once __DIR__ . '/../api/config/database.php';
require_once __DIR__ . '/../includes/social_login.php';

$admin = requireAdminLogin();
$pdo = getDbConnection();

$successMsg = '';
$errorMsg = '';
$companySuccessMsg = '';
$companyErrorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_fee') {
    $feeRaw = preg_replace('/\D/', '', $_POST['monthly_fee'] ?? '');
    $trialRaw = preg_replace('/\D/', '', $_POST['trial_days'] ?? '');

    if ($feeRaw === '' || (int)$feeRaw < 0) {
        $errorMsg = '월 사용료를 정확히 입력해주세요.';
    } elseif ($trialRaw === '' || (int)$trialRaw < 0) {
        $errorMsg = '무료체험 일수를 정확히 입력해주세요.';
    } else {
        setPlatformSetting($pdo, 'monthly_fee', (string)(int)$feeRaw);
        setPlatformSetting($pdo, 'trial_days', (string)(int)$trialRaw);
        $successMsg = '요금 정책이 저장되었습니다.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_company') {
    $companyName    = trim($_POST['company_name'] ?? '');
    $ceoName        = trim($_POST['ceo_name'] ?? '');
    $bizRegNo       = trim($_POST['biz_reg_no'] ?? '');
    $mailOrderNo    = trim($_POST['mail_order_no'] ?? '');
    $companyEmail   = trim($_POST['company_email'] ?? '');
    $companyAddress = trim($_POST['company_address'] ?? '');

    if ($companyName === '') {
        $companyErrorMsg = '상호(회사명)는 필수 입력 항목입니다.';
    } elseif ($companyEmail !== '' && !filter_var($companyEmail, FILTER_VALIDATE_EMAIL)) {
        $companyErrorMsg = '이메일 형식을 확인해주세요.';
    } else {
        setPlatformSetting($pdo, 'company_name', $companyName);
        setPlatformSetting($pdo, 'ceo_name', $ceoName);
        setPlatformSetting($pdo, 'biz_reg_no', $bizRegNo);
        setPlatformSetting($pdo, 'mail_order_no', $mailOrderNo);
        setPlatformSetting($pdo, 'company_email', $companyEmail);
        setPlatformSetting($pdo, 'company_address', $companyAddress);
        $companySuccessMsg = '사업자 정보가 저장되었습니다.';
    }
}

$_SESSION['csrf_token'] = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_bank') {
    $account = trim((string)($_POST['bank_account'] ?? ''));
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        $errorMsg = '화면이 만료되었습니다. 다시 시도해주세요.';
    } elseif (mb_strlen($account) > 100) {
        $errorMsg = '입금 계좌는 100자 이내로 입력해주세요.';
    } else {
        setPlatformSetting($pdo, 'bank_account', $account);
        $successMsg = $account === '' ? '계좌이체 결제를 닫았습니다.' : '입금 계좌를 저장했습니다. 매장 결제 화면에 바로 표시됩니다.';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_social' && isset(SOCIAL_PROVIDERS[$_POST['provider'] ?? ''])) {
    $provider = $_POST['provider'];
    $clientId = trim((string)($_POST['client_id'] ?? ''));
    $clientSecret = trim((string)($_POST['client_secret'] ?? ''));
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        $errorMsg = '화면이 만료되었습니다. 다시 시도해주세요.';
    } else {
        // 비밀 키를 비워 두면 전에 저장한 값을 그대로 둔다. ID까지 비우면 모두 지운다.
        if ($clientId === '' || $clientSecret !== '') setPlatformSetting($pdo, "{$provider}_client_secret", $clientId === '' ? '' : Crypto::encrypt($clientSecret));
        setPlatformSetting($pdo, "{$provider}_client_id", $clientId);
        setPlatformSetting($pdo, "{$provider}_last_error", '');
        header('Location: settings.php?social=' . $provider . '#social');
        exit;
    }
}
$socialSaved = SOCIAL_PROVIDERS[$_GET['social'] ?? '']['label'] ?? null;
$bankAccount = getPlatformSetting($pdo, 'bank_account', '');

$monthlyFee = (int) getPlatformSetting($pdo, 'monthly_fee', '5900');
$trialDays = (int) getPlatformSetting($pdo, 'trial_days', '14');

$companyName    = getPlatformSetting($pdo, 'company_name', 'CareForm');
$ceoName        = getPlatformSetting($pdo, 'ceo_name', '');
$bizRegNo       = getPlatformSetting($pdo, 'biz_reg_no', '');
$mailOrderNo    = getPlatformSetting($pdo, 'mail_order_no', '');
$companyEmail   = getPlatformSetting($pdo, 'company_email', '');
$companyAddress = getPlatformSetting($pdo, 'company_address', '');

$activePage = 'settings';
$pageTitle = '서비스 설정';
require_once __DIR__ . '/includes/admin_layout_head.php';
?>
<div class="dashboard-layout">
  <?php require __DIR__ . '/includes/admin_sidebar.php'; ?>
  <main class="main-content">
    <header class="dashboard-header"><span><?php echo htmlspecialchars($admin['name']); ?>님 (최고관리자)</span></header>
    <div class="page-content">
      <div class="page-header"><h1 class="page-title">서비스 설정</h1></div>

      <?php if ($successMsg): ?><div class="alert-success"><?php echo htmlspecialchars($successMsg); ?></div><?php endif; ?>
      <?php if ($errorMsg): ?><div class="alert-error"><?php echo htmlspecialchars($errorMsg); ?></div><?php endif; ?>

      <div class="settings-section">
        <h2>구독 요금 정책</h2>
        <p class="section-desc">
          모든 매장에 같은 요금이 적용됩니다. 새로 결제하는 매장부터 이 금액이 청구되고,
          이미 정기결제 중인 매장은 동의한 금액이 유지됩니다.
        </p>
        <form method="post" style="max-width:360px;">
          <input type="hidden" name="action" value="update_fee">
          <div class="form-group">
            <label>월 사용료 (원) *</label>
            <input type="text" name="monthly_fee" value="<?php echo htmlspecialchars((string)$monthlyFee); ?>" required>
          </div>
          <div class="form-group">
            <label>무료체험 기간 (일) *</label>
            <input type="text" name="trial_days" value="<?php echo htmlspecialchars((string)$trialDays); ?>" required>
          </div>
          <button type="submit" class="btn-primary" style="width:auto;padding:12px 28px;">저장</button>
        </form>
      </div>

      <div class="settings-section">
        <h2>계좌이체 결제</h2>
        <p class="section-desc">계좌를 넣으면 매장 결제 화면에 표시됩니다. 비우면 받지 않습니다. 토스 카드 결제가 연결되면 카드 결제가 대신 열립니다.</p>
        <form method="post" style="max-width:480px;">
          <input type="hidden" name="action" value="update_bank">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
          <div class="form-group">
            <label>입금 계좌</label>
            <input type="text" name="bank_account" maxlength="100" value="<?php echo htmlspecialchars($bankAccount); ?>" placeholder="은행 계좌번호 예금주">
          </div>
          <button type="submit" class="btn-primary" style="width:auto;padding:12px 28px;">저장</button>
        </form>
      </div>

      <div class="settings-section" id="social">
        <h2>간편 로그인</h2>
        <p class="section-desc">각 개발자센터에서 받은 키를 저장하면 로그인 화면에 버튼이 바로 나옵니다. 돌아올 주소는 개발자센터에 한 글자도 다르지 않게 등록해야 합니다.</p>
        <?php if ($socialSaved): ?><div class="alert-success" role="status"><?php echo $socialSaved; ?> 설정을 저장했습니다.</div><?php endif; ?>
        <?php foreach (SOCIAL_PROVIDERS as $provider => $config): $keys = socialKeys($pdo, $provider); $lastError = getPlatformSetting($pdo, "{$provider}_last_error", ''); ?>
        <form method="post" action="settings.php#social" class="social-form">
          <h3><?php echo $config['label']; ?> <span class="status-badge <?php echo isSocialEnabled($pdo, $provider) ? 'active' : 'suspended'; ?>"><?php echo isSocialEnabled($pdo, $provider) ? '키 있음' : '키 없음'; ?></span></h3>
          <?php if ($lastError): ?><div class="alert-error">마지막 오류: <?php echo htmlspecialchars($lastError); ?></div><?php endif; ?>
          <input type="hidden" name="action" value="update_social">
          <input type="hidden" name="provider" value="<?php echo $provider; ?>">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
          <div class="form-group">
            <label>돌아올 주소 (Redirect URI)</label>
            <input type="text" readonly onclick="this.select()" value="<?php echo htmlspecialchars(socialCallbackUrl($provider)); ?>">
          </div>
          <div class="form-group">
            <label><?php echo $provider === 'kakao' ? 'REST API 키' : 'Client ID'; ?></label>
            <input type="text" name="client_id" autocomplete="off" value="<?php echo htmlspecialchars($keys['id']); ?>">
          </div>
          <div class="form-group">
            <label>Client Secret</label>
            <input type="password" name="client_secret" autocomplete="new-password" placeholder="<?php echo $keys['secret'] !== '' ? '저장됨. 바꿀 때만 입력' : ''; ?>">
          </div>
          <button type="submit" class="btn-primary" style="width:auto;padding:12px 28px;">저장</button>
          <a href="<?php echo $config['console']; ?>" target="_blank" rel="noopener">개발자센터 열기</a>
        </form>
        <?php endforeach; ?>
      </div>

      <?php if ($companySuccessMsg): ?><div class="alert-success"><?php echo htmlspecialchars($companySuccessMsg); ?></div><?php endif; ?>
      <?php if ($companyErrorMsg): ?><div class="alert-error"><?php echo htmlspecialchars($companyErrorMsg); ?></div><?php endif; ?>

      <div class="settings-section">
        <h2>사업자 정보 (랜딩페이지 하단 표시)</h2>
        <p class="section-desc">
          여기 입력한 값은 홈페이지(landing.php) 하단 푸터에 그대로 노출됩니다.
          전자상거래법상 통신판매업자 표시 의무 대상이라면 실제 사업자등록증·통신판매업신고증에
          기재된 값과 정확히 일치해야 합니다. 다른 회사의 정보를 넣으면 안 됩니다.
        </p>
        <form method="post" style="max-width:480px;">
          <input type="hidden" name="action" value="update_company">
          <div class="form-group">
            <label>상호(서비스명) *</label>
            <input type="text" name="company_name" value="<?php echo htmlspecialchars($companyName); ?>" required>
          </div>
          <div class="form-group">
            <label>대표자명</label>
            <input type="text" name="ceo_name" value="<?php echo htmlspecialchars($ceoName); ?>">
          </div>
          <div class="form-group">
            <label>사업자등록번호</label>
            <input type="text" name="biz_reg_no" value="<?php echo htmlspecialchars($bizRegNo); ?>" placeholder="000-00-00000">
          </div>
          <div class="form-group">
            <label>통신판매업신고번호</label>
            <input type="text" name="mail_order_no" value="<?php echo htmlspecialchars($mailOrderNo); ?>" placeholder="해당 시에만 입력">
          </div>
          <div class="form-group">
            <label>이메일</label>
            <input type="text" name="company_email" value="<?php echo htmlspecialchars($companyEmail); ?>" placeholder="contact@yourdomain.com">
          </div>
          <div class="form-group">
            <label>사업장 주소</label>
            <input type="text" name="company_address" value="<?php echo htmlspecialchars($companyAddress); ?>">
          </div>
          <button type="submit" class="btn-primary" style="width:auto;padding:12px 28px;">저장</button>
        </form>
      </div>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/includes/admin_layout_foot.php'; ?>
