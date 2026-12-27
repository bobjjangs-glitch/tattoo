<?php
/**
 * booking-form.php — 예약 등록/수정 폼
 * ?id=<store_id>[&booking_id=UUID] (수정)
 * 검증 오류로 booking-save.php에서 리다이렉트된 경우 GET 파라미터로 입력값을 복원한다.
 */
$activePage = 'booking';
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/staff_auth.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/plan_guard.php';
require_once __DIR__ . '/includes/booking_schema.php';

$pdo = getDbConnection();
ensureBookingSchema($pdo);
$storeId = $_GET['id'] ?? '';
if ($storeId === '') {
    header('Location: dashboard.php');
    exit;
}

$actor = requireStoreAccess($pdo, $storeId);
$actorRole = $actor['role'];

$stmt = $pdo->prepare('SELECT id, name, industry, plan_status, trial_ends_at FROM ss_stores WHERE id = ?');
$stmt->execute([$storeId]);
$store = $stmt->fetch();
if (!$store) {
    http_response_code(404);
    die('매장을 찾을 수 없습니다.');
}

enforcePlanAccess($pdo, $store);

$bookingId = trim($_GET['booking_id'] ?? '');
$booking = null;
if ($bookingId !== '') {
    $stmt = $pdo->prepare('SELECT * FROM ss_bookings WHERE id = ? AND store_id = ? AND deleted_at IS NULL');
    $stmt->execute([$bookingId, $storeId]);
    $booking = $stmt->fetch();
    if (!$booking) {
        header('Location: booking.php?id=' . urlencode($storeId));
        exit;
    }
    logAccess($pdo, $storeId, $actor, 'view_booking_edit_form', 'booking', $bookingId);
} else {
    logAccess($pdo, $storeId, $actor, 'view_booking_create_form');
}

$isEdit = ($booking !== null);

/* ---------- 기본값: (수정 시 DB 값) → (검증오류 복귀 시 GET 값) → (신규 시 오늘) ---------- */
$source = $isEdit ? $booking : $_GET;
$sel = static function (string $key, $fallback = '') use ($source, $isEdit) {
    if ($isEdit) {
        return $source[$key] !== null ? (string)$source[$key] : $fallback;
    }
    return isset($source[$key]) ? (string)$source[$key] : $fallback;
};

$serviceName = $sel('service_name');
$customerId  = trim((string)$sel('customer_id'));
$staffId     = trim((string)$sel('staff_id'));
// v5: 예약판에서 특정 날짜의 "+ 예약 등록"으로 들어오면 그 날짜를 기본값으로
$presetDate = (string)($_GET['date'] ?? '');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $presetDate) || !strtotime($presetDate)) {
    $presetDate = '';
}
$bookingDate = $sel('booking_date', $presetDate !== '' ? $presetDate : date('Y-m-d'));
$startTime   = substr($sel('start_time', date('H:00')), 0, 5);
$endTime     = substr($sel('end_time', date('H:00', strtotime('+1 hour'))), 0, 5);
$status      = $sel('status', 'reserved');
$price       = $isEdit && $booking['price'] !== null ? (string)(int)$booking['price'] : (string)($_GET['price'] ?? '');
$memo        = $sel('memo');

$validationError = ($_GET['error'] ?? '') === 'validation';

/* ---------- 고객/직원 옵션 ---------- */
try {
    $stmt = $pdo->prepare('SELECT id, name, phone_masked FROM ss_customers WHERE store_id = ? AND deleted_at IS NULL ORDER BY name LIMIT 300');
    $stmt->execute([$storeId]);
    $customerOptions = $stmt->fetchAll() ?: [];
} catch (Throwable $e) {
    $customerOptions = [];
}
try {
    $stmt = $pdo->prepare('SELECT id, name, role FROM ss_store_staff WHERE store_id = ? AND is_active = 1 ORDER BY name');
    $stmt->execute([$storeId]);
    $staffOptions = $stmt->fetchAll() ?: [];
} catch (Throwable $e) {
    $staffOptions = [];
}

$validStatuses = [
    'reserved'  => '예약 (확정 전)',
    'confirmed' => '확정',
    'completed' => '시술 완료',
    'canceled'  => '취소',
    'noshow'    => '노쇼',
];
if (!isset($validStatuses[$status])) {
    $status = 'reserved';
}

$boardUrl = 'booking.php?id=' . urlencode($storeId);
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$bookingDate)) {
    $boardUrl .= '&date=' . urlencode($bookingDate);
}

$pageTitle = $store['name'] . ($isEdit ? ' 예약 수정' : ' 예약 등록');
require_once __DIR__ . '/includes/layout_head.php';
?>
<div class="dashboard-layout">
  <?php require __DIR__ . '/includes/store_sidebar.php'; ?>

  <main class="main-content">
    <header class="dashboard-header">
      <span><?php echo htmlspecialchars($actor['actor_name']); ?>님</span>
    </header>

    <div class="page-content">
      <div class="page-header">
        <h1 class="page-title"><?php echo $isEdit ? '예약 수정' : '예약 등록'; ?></h1>
        <a href="<?php echo htmlspecialchars($boardUrl); ?>" class="btn-secondary" style="width:auto;">← 예약판으로</a>
      </div>

      <?php if ($validationError): ?>
        <div class="alert-error">
          입력값에 문제가 있습니다. 아래 항목을 다시 확인해주세요.
          (담당자/시간이 다른 예약과 겹치지 않는지 확인해주세요.)
        </div>
      <?php endif; ?>

      <div class="form-page-card">
        <form method="post" action="booking-save.php">
          <input type="hidden" name="action" value="<?php echo $isEdit ? 'update' : 'create'; ?>">
          <input type="hidden" name="id" value="<?php echo htmlspecialchars($storeId); ?>">
          <?php if ($isEdit): ?>
            <input type="hidden" name="booking_id" value="<?php echo htmlspecialchars($bookingId); ?>">
          <?php endif; ?>

          <div class="form-group">
            <label>고객 선택<?php if (!$isEdit): ?> (선택)<?php endif; ?></label>
            <select name="customer_id">
              <option value="">고객 미지정 (신규/미등록 고객)</option>
              <?php $anyCustomerSelected = false; ?>
              <?php foreach ($customerOptions as $co): ?>
                <?php $isSel = ($customerId === $co['id']); ?>
                <?php if ($isSel) $anyCustomerSelected = true; ?>
                <option value="<?php echo htmlspecialchars($co['id']); ?>" <?php echo $isSel ? 'selected' : ''; ?>>
                  <?php echo htmlspecialchars($co['name']); ?><?php echo $co['phone_masked'] ? ' (' . htmlspecialchars($co['phone_masked']) . ')' : ''; ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if ($isEdit && $customerId !== '' && !$anyCustomerSelected): ?>
              <p style="color:var(--danger);font-size:12px;margin-top:4px;">기존 고객이 삭제되어 연결이 끊어졌습니다. 다시 선택해주세요.</p>
            <?php endif; ?>
          </div>

          <div class="form-group">
            <label>시술명 *</label>
            <input type="text" name="service_name" maxlength="200" required
                   placeholder="예: 팔뚝 라인워크 타투 (10×5cm)"
                   value="<?php echo htmlspecialchars($serviceName); ?>">
          </div>

          <div class="form-group">
            <label>담당 아티스트 (선택)</label>
            <select name="staff_id">
              <option value="">담당 미지정</option>
              <?php foreach ($staffOptions as $st): ?>
                <option value="<?php echo htmlspecialchars($st['id']); ?>" <?php echo ($staffId === $st['id']) ? 'selected' : ''; ?>>
                  <?php echo htmlspecialchars($st['name']); ?><?php echo $st['role'] === 'admin' ? ' (관리자)' : ''; ?>
                </option>
              <?php endforeach; ?>
            </select>
            <p style="font-size:12px;color:var(--text-sub);margin-top:4px;">담당을 지정하면 같은 담당자의 시간이 겹치는 예약은 등록되지 않습니다.</p>
          </div>

          <div class="bk-form-row">
            <div class="form-group bk-form-col">
              <label>예약 날짜 *</label>
              <input type="date" name="booking_date" required
                     value="<?php echo htmlspecialchars($bookingDate); ?>">
            </div>
            <div class="form-group bk-form-col">
              <label>상태</label>
              <select name="status">
                <?php foreach ($validStatuses as $k => $label): ?>
                  <option value="<?php echo $k; ?>" <?php echo ($status === $k) ? 'selected' : ''; ?>><?php echo $label; ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="bk-form-row">
            <div class="form-group bk-form-col">
              <label>시작 시간 *</label>
              <input type="time" name="start_time" required
                     value="<?php echo htmlspecialchars($startTime); ?>">
            </div>
            <div class="form-group bk-form-col">
              <label>종료 시간 *</label>
              <input type="time" name="end_time" required
                     value="<?php echo htmlspecialchars($endTime); ?>">
            </div>
            <div class="form-group bk-form-col">
              <label>예상 금액(원)</label>
              <input type="text" name="price" inputmode="numeric" placeholder="예: 150000"
                     value="<?php echo htmlspecialchars($price); ?>">
            </div>
          </div>

          <div class="form-group">
            <label>메모 (선택)</label>
            <textarea name="memo" maxlength="500" rows="3"
                      placeholder="예: 커버업 상담 포함, 당일 현금 결제 예정 등"><?php echo htmlspecialchars($memo); ?></textarea>
          </div>

          <div class="form-actions">
            <button type="submit" class="btn-primary"><?php echo $isEdit ? '예약 수정 저장' : '예약 등록'; ?></button>
            <a href="<?php echo htmlspecialchars($boardUrl); ?>" class="btn-secondary" style="display:flex;align-items:center;justify-content:center;text-decoration:none;">취소</a>
          </div>
        </form>
      </div>

      <p style="font-size:12px;color:var(--text-sub);margin-top:16px;">
        * 표시 항목은 필수입니다. 예약 완료 후 예약판에서 상태(확정/완료/취소/노쇼)를 바로 관리할 수 있습니다.
      </p>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/includes/layout_foot.php'; ?>
