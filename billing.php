<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/plan_guard.php';
require_once __DIR__ . '/includes/subscription.php';

$user = requireLogin();
$pdo = getDbConnection();

$storeId = $_GET['id'] ?? '';
$stmt = $pdo->prepare('SELECT * FROM ss_stores WHERE id = ? AND owner_id = ?');
$stmt->execute([$storeId, $user['id']]);
$store = $stmt->fetch();
if (!$store) { http_response_code(404); die('매장을 찾을 수 없거나 접근 권한이 없습니다.'); }

syncStorePlanStatus($pdo, $store);

$planName = getPlatformSetting($pdo, 'plan_name', '스탠다드 플랜');
$monthlyFee = (int)getPlatformSetting($pdo, 'monthly_fee', 5900);

$_SESSION['csrf_token'] = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        $result = ['result' => 'failed', 'message' => '화면이 만료되었습니다. 다시 시도해주세요.'];
    } elseif (($_POST['action'] ?? '') === 'cancel') {
        $result = cancelSubscription($pdo, $storeId);
    } else {
        ignore_user_abort(true);
        set_time_limit(180);
        $result = retrySubscription($pdo, $store);
    }
    $_SESSION['billing_flash'] = $result;
    header('Location: billing.php?id=' . urlencode($storeId));
    exit;
}
$flash = $_SESSION['billing_flash'] ?? null;
unset($_SESSION['billing_flash']);

$subscription = findSubscription($pdo, $storeId);
$hasCard = $subscription && $subscription['billing_key_encrypted'];
$isAutoBilling = $hasCard && $subscription['status'] === 'active';
$needsRetry = $hasCard && ($subscription['status'] === 'failed' || $subscription['attempts'] > 0 || findPendingOrder($pdo, $storeId));
if ($isAutoBilling) $monthlyFee = (int)$subscription['amount'];

$isExpired = isStorePlanExpired($store);

$trialDaysLeft = null;
if ($store['plan_status'] === 'trial' && $store['trial_ends_at']) {
    $trialDaysLeft = max(0, (int)ceil((strtotime($store['trial_ends_at']) - time()) / 86400));
}

$history = getBillingHistory($pdo, $storeId);

$statusLabelMap = [
    'trial' => '체험중',
    'active' => '사용 중',
    'suspended' => '중지됨',
    'canceled' => '해지됨',
];

$activePage = 'billing';
$pageTitle = htmlspecialchars($store['name']) . ' 결제 관리';
require_once __DIR__ . '/includes/layout_head.php';
?>
<div class="dashboard-layout">
  <?php require __DIR__ . '/includes/store_sidebar.php'; ?>
  <main class="main-content">
    <header class="dashboard-header"><span><?php echo htmlspecialchars($user['name'] ?? ''); ?>님</span></header>
    <div class="page-content">
      <div class="page-header"><h1 class="page-title">결제 관리</h1></div>

      <?php if ($flash): ?>
        <div class="<?php echo $flash['result'] === 'failed' ? 'alert-error' : ($flash['result'] === 'unknown' ? 'alert-warning' : 'alert-success'); ?>" role="status"><?php echo htmlspecialchars($flash['message']); ?></div>
      <?php endif; ?>

      <?php if ($isExpired): ?>
        <div class="alert-error">
          <?php
            if ($store['plan_status'] === 'canceled') {
                echo '구독이 해지된 매장입니다.';
            } elseif ($store['plan_status'] === 'suspended') {
                echo '이용이 중지된 매장입니다.';
            } else {
                echo '무료 체험 기간이 종료되었습니다.';
            }
          ?>
          <a href="checkout.php?id=<?php echo urlencode($storeId); ?>">결제를 진행해주세요.</a>
        </div>
      <?php elseif ($trialDaysLeft !== null): ?>
        <div class="trial-banner">
          <span>⏰ 무료체험 <?php echo $trialDaysLeft; ?>일 남았습니다. <?php echo $isAutoBilling ? '체험이 끝나면 등록한 카드로 결제됩니다.' : '계속 이용하려면 카드를 등록해주세요.'; ?></span>
        </div>
      <?php elseif ($store['plan_status'] === 'active' && $store['plan_expires_at']): ?>
        <div class="trial-banner">
          <span><?php echo substr($store['plan_expires_at'], 0, 10); ?><?php echo $isAutoBilling ? '에 자동으로 결제됩니다.' : '까지 이용할 수 있습니다. 계속 이용하려면 카드를 등록해주세요.'; ?></span>
        </div>
      <?php endif; ?>

      <div class="settings-section">
        <h2>이용 플랜</h2>
        <div class="plan-info-list">
          <div class="plan-info-row"><span class="label">플랜명</span><span class="value"><?php echo htmlspecialchars($planName); ?></span></div>
          <div class="plan-info-row"><span class="label">요금</span><span class="value"><?php echo number_format($monthlyFee); ?>원/월</span></div>
          <div class="plan-info-row"><span class="label">상태</span><span class="value">
            <span class="status-badge <?php echo htmlspecialchars($store['plan_status']); ?>">
              <?php echo $statusLabelMap[$store['plan_status']] ?? htmlspecialchars($store['plan_status']); ?>
            </span>
          </span></div>
          <div class="plan-info-row"><span class="label">시작일</span><span class="value"><?php echo substr($store['created_at'], 0, 10); ?></span></div>
          <div class="plan-info-row"><span class="label">만료일</span><span class="value"><?php echo substr((string)($store['plan_status'] === 'trial' ? $store['trial_ends_at'] : $store['plan_expires_at']), 0, 10) ?: '-'; ?></span></div>
        </div>
      </div>

      <div class="settings-section">
        <h2>결제 카드</h2>
        <?php if ($hasCard): ?>
          <div class="plan-info-list">
            <div class="plan-info-row"><span class="label">카드번호</span><span class="value"><?php echo htmlspecialchars($subscription['card_number'] ?? '-'); ?></span></div>
            <div class="plan-info-row"><span class="label">다음 결제일</span><span class="value"><?php echo $isAutoBilling ? substr($subscription['next_billing_at'], 0, 10) : '-'; ?></span></div>
          </div>
          <?php if ($subscription['last_error']): ?>
            <div class="alert-error">지난 결제가 실패했습니다: <?php echo htmlspecialchars($subscription['last_error']); ?></div>
          <?php endif; ?>
          <form method="post" style="display:flex;flex-wrap:wrap;gap:8px;margin-top:16px;">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <?php if ($needsRetry): ?>
              <button type="submit" name="action" value="retry" class="btn-primary" style="width:auto;"
                onclick="setTimeout(() => this.disabled = true)">다시 결제하기</button>
            <?php endif; ?>
            <a href="checkout.php?id=<?php echo urlencode($storeId); ?>" class="btn-secondary" style="text-decoration:none;">카드 변경</a>
            <button type="submit" name="action" value="cancel" class="btn-secondary" style="color:var(--danger);"
              onclick="return confirm('정기결제를 해지할까요? 이미 결제한 기간까지는 계속 이용할 수 있습니다.')">정기결제 해지</button>
          </form>
        <?php else: ?>
          <p class="section-desc">카드를 등록하면 매월 자동으로 결제됩니다.</p>
          <a href="checkout.php?id=<?php echo urlencode($storeId); ?>" class="btn-primary" style="display:inline-block;width:auto;text-decoration:none;">카드 등록하기</a>
        <?php endif; ?>
      </div>

      <div class="settings-section">
        <h2>결제 이력</h2>
        <?php if (!$history): ?>
          <div class="empty-state" style="padding:40px 20px;">결제 이력이 없습니다.</div>
        <?php else: ?>
          <table class="billing-history-table" style="width:100%;border-collapse:collapse;font-size:14px;">
            <thead>
              <tr style="text-align:left;border-bottom:1px solid #e5e7e2;">
                <th style="padding:10px 8px;">결제일</th>
                <th style="padding:10px 8px;">플랜</th>
                <th style="padding:10px 8px;">금액</th>
                <th style="padding:10px 8px;">상태</th>
                <th style="padding:10px 8px;">비고</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($history as $h): ?>
                <tr style="border-bottom:1px solid #f1f2ef;">
                  <td style="padding:10px 8px;"><?php echo htmlspecialchars(substr($h['paid_at'], 0, 16)); ?></td>
                  <td style="padding:10px 8px;"><?php echo htmlspecialchars($h['plan_name']); ?></td>
                  <td style="padding:10px 8px;"><?php echo number_format($h['amount']); ?>원</td>
                  <td style="padding:10px 8px;">
                    <?php echo $h['status'] === 'paid' ? '결제완료' : (['failed' => '결제실패', 'refunded' => '환불'][$h['status']] ?? htmlspecialchars($h['status'])); ?>
                  </td>
                  <td style="padding:10px 8px;color:#888;"><?php echo htmlspecialchars($h['memo'] ?? '-'); ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/includes/layout_foot.php'; ?>
