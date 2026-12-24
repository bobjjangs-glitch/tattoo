<?php
/**
 * 정기결제 환불 화면
 */
require_once __DIR__ . '/includes/admin_auth.php';
require_once __DIR__ . '/../api/config/database.php';
require_once __DIR__ . '/../includes/refund.php';

$admin = requireAdminLogin();
$pdo = getDbConnection();
$e = fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES);

$orderId = is_string($_GET['order'] ?? null) ? $_GET['order'] : '';
$order = findOrder($pdo, $orderId);
if (!$order || $order['status'] !== 'paid') { http_response_code(404); die('환불할 결제를 찾을 수 없습니다.'); }

$_SESSION['csrf_token'] = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ignore_user_abort(true);
    set_time_limit(180);
    $post = fn(string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    $_SESSION['refund_flash'] = hash_equals($_SESSION['csrf_token'], $post('csrf_token'))
        ? refundOrder($pdo, $orderId, (int)$post('amount'), $post('reason'), $post('ends_service') === '1', (string)$admin['id'])
        : ['result' => 'failed', 'message' => '화면이 만료되었습니다. 다시 시도해주세요.'];
    header('Location: refund.php?order=' . urlencode($orderId));
    exit;
}
$flash = $_SESSION['refund_flash'] ?? null;
unset($_SESSION['refund_flash']);

$stmt = $pdo->prepare('SELECT * FROM ss_stores WHERE id = ?');
$stmt->execute([$order['store_id']]);
$store = $stmt->fetch() ?: ['name' => '삭제된 매장', 'plan_expires_at' => null];
$stmt = $pdo->prepare('SELECT * FROM ss_billing_refunds WHERE order_id = ? ORDER BY created_at DESC');
$stmt->execute([$orderId]);
$refunds = $stmt->fetchAll();
$pending = findPendingRefund($pdo, $orderId);
$refundable = $order['amount'] - $order['refunded_amount'];
$isLatest = isLatestPaidOrder($pdo, $order);
$prorated = proratedRefund($order, $store, $isLatest);
$statusLabels = ['pending' => '확인 중', 'done' => '환불 완료', 'failed' => '실패'];

$activePage = 'billing';
$pageTitle = '환불';
require_once __DIR__ . '/includes/admin_layout_head.php';
?>
<div class="dashboard-layout">
  <?php require __DIR__ . '/includes/admin_sidebar.php'; ?>
  <main class="main-content">
    <header class="dashboard-header"><span><?= $e($admin['name']) ?>님 (최고관리자)</span></header>
    <div class="page-content">
      <div class="page-header"><h1 class="page-title">환불</h1></div>
      <?php if ($flash): ?>
        <div class="<?= ['refunded' => 'alert-success', 'unknown' => 'alert-warning'][$flash['result']] ?? 'alert-error' ?>" role="status"><?= $e($flash['message']) ?></div>
      <?php endif; ?>

      <div class="settings-section">
        <h2>결제 정보</h2>
        <div class="plan-info-list">
          <?php foreach ([
              '매장' => $store['name'],
              '결제일' => substr($order['updated_at'], 0, 16),
              '결제 금액' => number_format($order['amount']) . '원',
              '이미 환불한 금액' => number_format($order['refunded_amount']) . '원',
              '이용 만료일' => substr((string)$store['plan_expires_at'], 0, 10) ?: '-',
          ] as $label => $value): ?>
            <div class="plan-info-row"><span class="label"><?= $label ?></span><span class="value"><?= $e($value) ?></span></div>
          <?php endforeach; ?>
        </div>
      </div>

      <?php if ($refundable > 0): ?>
      <div class="settings-section">
        <h2>환불하기</h2>
        <form method="post" id="refundForm">
          <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_token']) ?>">
          <?php if ($pending): ?>
            <p class="section-desc"><?= number_format($pending['amount']) ?>원 환불의 결과를 아직 받지 못했습니다. 확인이 끝나야 다시 환불할 수 있습니다.</p>
            <button type="submit" class="btn-primary" style="width:auto;">결과 확인</button>
          <?php else: ?>
            <div class="form-group">
              <label for="amount">환불 금액 (최대 <?= number_format($refundable) ?>원)</label>
              <input type="text" inputmode="numeric" pattern="[0-9]+" id="amount" name="amount" value="<?= $prorated ?: $refundable ?>" required>
              <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px;">
                <button type="button" class="btn-secondary" data-amount="<?= $refundable ?>">전액 <?= number_format($refundable) ?>원</button>
                <?php if ($prorated && $prorated < $refundable): ?>
                  <button type="button" class="btn-secondary" data-amount="<?= $prorated ?>">남은 기간만 <?= number_format($prorated) ?>원</button>
                <?php endif; ?>
              </div>
            </div>
            <div class="form-group">
              <label for="reason">환불 사유 (토스와 결제 이력에 남습니다)</label>
              <input type="text" id="reason" name="reason" maxlength="200" value="고객 요청" required>
            </div>
            <label style="display:flex;gap:8px;align-items:center;margin-bottom:16px;font-size:14px;">
              <input type="checkbox" name="ends_service" value="1" <?= $isLatest ? 'checked' : '' ?>> 지금 이용을 종료하고 정기결제도 해지
            </label>
            <button type="submit" class="btn-primary" style="width:auto;">환불하기</button>
          <?php endif; ?>
        </form>
      </div>
      <?php endif; ?>

      <?php if ($refunds): ?>
      <div class="settings-section">
        <h2>환불 이력</h2>
        <div style="overflow-x:auto;"><table class="data-table">
          <thead><tr><th>요청일</th><th>금액</th><th>상태</th><th>이용 종료</th><th>사유</th></tr></thead>
          <tbody>
            <?php foreach ($refunds as $refund): ?>
              <tr>
                <td><?= $e(substr($refund['created_at'], 0, 16)) ?></td>
                <td><?= number_format($refund['amount']) ?>원</td>
                <td><?= $statusLabels[$refund['status']] ?></td>
                <td><?= $refund['ends_service'] ? '예' : '아니요' ?></td>
                <td><?= $e($refund['reason'] . ($refund['error_message'] ? ' / ' . $refund['error_message'] : '')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
      <?php endif; ?>
      <a href="billing.php" class="btn-secondary" style="display:inline-block;text-decoration:none;">결제 내역으로</a>
    </div>
  </main>
</div>
<script>
(() => {
  const form = document.getElementById('refundForm');
  if (!form) return;
  form.addEventListener('click', event => {
    if (event.target.dataset.amount) form.elements.amount.value = event.target.dataset.amount;
  });
  form.addEventListener('submit', event => {
    const amount = form.elements.amount;
    if (amount && !confirm(`${Number(amount.value).toLocaleString()}원을 환불할까요? 되돌릴 수 없습니다.`)) return event.preventDefault();
    form.querySelector('[type=submit]').disabled = true;
  });
})();
</script>
<?php require_once __DIR__ . '/includes/admin_layout_foot.php'; ?>
