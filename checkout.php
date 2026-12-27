<?php
/**
 * 결제 화면. 토스 키가 있으면 카드 정기결제, 없으면 계좌이체나 문의를 안내한다.
 * 카드 정보는 토스 등록창에서만 입력하고 우리 서버를 거치지 않는다.
 */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/plan_guard.php';
require_once __DIR__ . '/includes/bank_transfer.php';

$user = requireLogin();
$pdo = getDbConnection();

$storeId = $_GET['id'] ?? '';
$stmt = $pdo->prepare('SELECT * FROM ss_stores WHERE id = ? AND owner_id = ?');
$stmt->execute([$storeId, $user['id']]);
$store = $stmt->fetch();
if (!$store) { http_response_code(404); die('매장을 찾을 수 없거나 접근 권한이 없습니다.'); }

ensureBillingSchema($pdo);
syncStorePlanStatus($pdo, $store);

$planName = getPlatformSetting($pdo, 'plan_name', '스탠다드 플랜');
$subscription = prepareSubscription($pdo, $storeId, (int)getPlatformSetting($pdo, 'monthly_fee', 5900));
$isChange = $subscription['status'] === 'active';
$billingAt = $isChange ? $subscription['next_billing_at'] : firstBillingAt($store);
$billsNow = strtotime($billingAt) <= time();
$fee = number_format($subscription['amount']);
$mode = billingMode($pdo);
$transfer = findRequestedTransfer($pdo, $storeId);

$_SESSION['csrf_token'] = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mode === 'bank') {
    $result = hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))
        ? requestTransfer($pdo, $store, trim((string)($_POST['depositor'] ?? '')), (int)$subscription['amount'])
        : ['result' => 'failed', 'message' => '화면이 만료되었습니다. 다시 시도해주세요.'];
    $_SESSION['billing_flash'] = $result;
    header('Location: ' . ($result['result'] === 'requested' ? 'billing.php' : 'checkout.php') . '?id=' . urlencode($storeId));
    exit;
}

$_SESSION['checkout_store_id'] = $storeId; // 등록에 실패하고 돌아올 매장
$flash = $_SESSION['billing_flash'] ?? null;
unset($_SESSION['billing_flash']);
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>정기결제 - CareForm</title>
<link rel="stylesheet" href="/tattoo/assets/css/common.css">
<link rel="stylesheet" href="/tattoo/assets/css/theme-brand.css">
<style>
  html, body { margin:0; background:#eef0ed; }
  .checkout-page { min-height:100vh; display:flex; align-items:center; justify-content:center; padding:20px; }
  .checkout-card { background:#fff; border-radius:18px; padding:36px 32px; max-width:420px; width:100%; box-shadow:0 20px 50px rgba(0,0,0,.12); }
  .checkout-logo { font-weight:800; font-size:18px; color:#3E5544; margin-bottom:4px; }
  .checkout-title { font-size:20px; font-weight:700; margin:4px 0 20px; color:#222; }
  .checkout-plan-box { background:#f6f7f5; border-radius:12px; padding:16px 18px; margin-bottom:22px; }
  .checkout-plan-box .row { display:flex; justify-content:space-between; font-size:14px; color:#555; margin-bottom:6px; }
  .checkout-plan-box .row:last-child { margin-bottom:0; font-weight:700; color:#222; font-size:16px; }
  .checkout-agree { display:flex; gap:10px; align-items:flex-start; font-size:13px; line-height:1.6; color:#444; margin:0 0 14px; cursor:pointer; }
  .checkout-agree input { width:20px; height:20px; margin:0; flex:none; accent-color:#3E5544; }
  .checkout-text { font-size:14px; line-height:1.7; color:#444; margin:0 0 14px; }
  .checkout-account { margin:0 0 16px; padding:14px 16px; border:1px solid #cfd6cc; border-radius:10px; font-size:16px; font-weight:700; user-select:all; overflow-wrap:anywhere; }
  .checkout-field { display:block; font-size:13px; color:#555; }
  .checkout-field input { display:block; width:100%; box-sizing:border-box; margin:6px 0 4px; padding:12px; border:1px solid #cfd6cc; border-radius:8px; font-size:16px; }
  .pay-submit-btn { display:block; box-sizing:border-box; text-align:center; text-decoration:none; width:100%; padding:14px; border:none; border-radius:10px; background:#3E5544; color:#fff; font-size:15px; font-weight:700; cursor:pointer; margin-top:8px; transition:background .15s, transform .12s, opacity .15s; }
  .pay-submit-btn:active { transform:scale(.98); }
  .pay-submit-btn:disabled { opacity:.45; cursor:default; }
  .pay-submit-btn:focus-visible, .checkout-back:focus-visible { outline:2px solid #3E5544; outline-offset:2px; }
  .pay-submit-btn:hover { background:#2e4033; }
  .checkout-alert { padding:12px 14px; border-radius:8px; font-size:13px; margin-bottom:16px; }
  .checkout-alert.error { background:#fdecec; color:#c0392b; }
  .checkout-alert.success { background:#eaf6ec; color:#2c7a3f; }
  .checkout-back { display:block; text-align:center; margin-top:16px; font-size:12px; color:#666; text-decoration:none; }
  .checkout-note { font-size:12px; color:#666; margin-top:18px; line-height:1.6; text-align:center; }
  .checkout-badge { display:inline-block; margin-left:6px; padding:2px 8px; border-radius:999px; background:#F2E9DA; color:#76561F; font-size:12px; }
  @media (prefers-reduced-motion: no-preference) {
    .checkout-card { animation:checkout-in .3s cubic-bezier(.2,0,0,1) backwards; }
    @keyframes checkout-in { from { opacity:0; transform:translateY(12px); } }
  }
</style>
</head>
<body>
<div class="checkout-page">
  <main class="checkout-card">
    <div class="checkout-logo">CareForm<?php if (tossTestMode()): ?><span class="checkout-badge">테스트 모드</span><?php endif; ?></div>
    <h1 class="checkout-title"><?php echo $mode !== 'card' ? '이용권 결제' : ($isChange ? '결제 카드 변경' : '정기결제 시작'); ?></h1>

    <div class="checkout-plan-box">
      <div class="row"><span>매장명</span><span><?php echo htmlspecialchars($store['name']); ?></span></div>
      <div class="row"><span>플랜</span><span><?php echo htmlspecialchars($planName); ?></span></div>
      <?php if ($mode === 'card'): ?><div class="row"><span><?php echo $isChange ? '다음 결제일' : '첫 결제일'; ?></span><span><?php echo $billsNow ? '오늘' : substr($billingAt, 0, 10); ?></span></div><?php endif; ?>
      <div class="row"><span>결제 금액</span><span><?php echo $mode === 'bank' ? '한 달' : '월'; ?> <?php echo $fee; ?>원</span></div>
    </div>

    <div id="checkoutAlert" class="checkout-alert error" role="alert" <?php echo $flash ? '' : 'hidden'; ?>><?php echo htmlspecialchars($flash['message'] ?? ''); ?></div>

    <?php if ($mode === 'card'): ?>
      <label class="checkout-agree">
        <input type="checkbox" id="agree">
        <span><?php echo $billsNow ? '오늘부터' : substr($billingAt, 0, 10) . '부터'; ?> 매월 <?php echo $fee; ?>원이 등록한 카드로 자동 결제되는 것에 동의합니다. 결제 관리에서 언제든 해지할 수 있습니다.</span>
      </label>
      <button type="button" id="register" class="pay-submit-btn" disabled><?php echo $isChange ? '새 카드 등록하기' : ($billsNow ? "카드 등록하고 {$fee}원 결제하기" : '카드 등록하기'); ?></button>
    <?php elseif ($transfer): ?>
      <p class="checkout-text"><?php echo htmlspecialchars($transfer['depositor']); ?> 이름의 입금을 확인하고 있습니다. 확인되면 바로 이용할 수 있습니다.</p>
    <?php elseif ($mode === 'bank'): ?>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
        <p class="checkout-text">아래 계좌로 <b><?php echo $fee; ?>원</b>을 보낸 뒤 입금자 이름을 알려주세요.</p>
        <p class="checkout-account"><?php echo htmlspecialchars(getPlatformSetting($pdo, 'bank_account', '')); ?></p>
        <label class="checkout-field">입금자 이름<input type="text" name="depositor" maxlength="50" required autocomplete="name"></label>
        <button type="submit" class="pay-submit-btn">입금했어요</button>
      </form>
      <p class="checkout-note">입금을 확인하면 이용 기간이 한 달 늘어납니다. 자동으로 연장되지 않습니다.</p>
    <?php else: ?>
      <p class="checkout-text">온라인 결제를 준비하고 있습니다. 메일로 문의해 주시면 이용 방법을 안내해 드립니다.</p>
      <a class="pay-submit-btn" href="mailto:<?php echo SUPPORT_EMAIL; ?>?subject=<?php echo rawurlencode('[CareForm] 이용권 문의 - ' . $store['name']); ?>">메일로 문의하기</a>
      <p class="checkout-note"><?php echo SUPPORT_EMAIL; ?></p>
    <?php endif; ?>

    <a href="billing.php?id=<?php echo urlencode($storeId); ?>" class="checkout-back">나중에 하기 (결제 관리로)</a>
    <?php if ($mode === 'card'): ?><p class="checkout-note">카드 정보는 토스페이먼츠가 받고, CareForm은 가려진 카드번호만 보관합니다.</p><?php endif; ?>
  </main>
</div>
<?php if ($mode === 'card'): ?>
<script src="https://js.tosspayments.com/v2/standard"></script>
<script>
(() => {
  const config = <?php echo json_encode(['clientKey' => env('TOSS_CLIENT_KEY'), 'customerKey' => $subscription['customer_key'], 'email' => $user['email'], 'name' => $user['name']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;
  const agree = document.getElementById('agree');
  const register = document.getElementById('register');
  const alertBox = document.getElementById('checkoutAlert');
  const refresh = () => { register.disabled = !agree.checked; };
  const callbackUrl = new URL('billing-callback.php', location.href).href;

  agree.addEventListener('change', refresh);
  addEventListener('pageshow', refresh);
  register.addEventListener('click', async () => {
    register.disabled = true;
    alertBox.hidden = true;
    try {
      await TossPayments(config.clientKey).payment({ customerKey: config.customerKey }).requestBillingAuth({
        method: 'CARD',
        successUrl: callbackUrl,
        failUrl: callbackUrl,
        customerEmail: config.email || undefined,
        customerName: config.name || undefined,
      });
    } catch (error) {
      alertBox.textContent = error.code === 'USER_CANCEL' ? '카드 등록을 취소했습니다.' : '카드 등록창을 열지 못했습니다. 다시 시도해주세요.';
      alertBox.hidden = false;
      refresh();
    }
  });
})();
</script>
<?php endif; ?>
</body>
</html>
