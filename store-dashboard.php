<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/plan_guard.php';

$user = requireLogin();
$pdo = getDbConnection();

$storeId = $_GET['id'] ?? '';
$stmt = $pdo->prepare('SELECT * FROM ss_stores WHERE id = ? AND owner_id = ?');
$stmt->execute([$storeId, $user['id']]);
$store = $stmt->fetch();
if (!$store) { http_response_code(404); die('매장을 찾을 수 없거나 접근 권한이 없습니다.'); }

enforcePlanAccess($pdo, $store);

function safeCount(PDO $pdo, string $sql, array $params): int {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}
function safeFetchAll(PDO $pdo, string $sql, array $params): array {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

$today = date('Y-m-d');
$monthStart = date('Y-m-01');
$lastMonthStart = date('Y-m-01', strtotime('-1 month'));
$lastMonthEnd = date('Y-m-t', strtotime('-1 month'));

$newCustomersThisMonth = safeCount($pdo,
    'SELECT COUNT(*) FROM ss_customers WHERE store_id = ? AND created_at >= ? AND deleted_at IS NULL',
    [$storeId, $monthStart]);
$newCustomersLastMonth = safeCount($pdo,
    'SELECT COUNT(*) FROM ss_customers WHERE store_id = ? AND created_at BETWEEN ? AND ? AND deleted_at IS NULL',
    [$storeId, $lastMonthStart, $lastMonthEnd . ' 23:59:59']);
$totalCustomers = safeCount($pdo, 'SELECT COUNT(*) FROM ss_customers WHERE store_id = ? AND deleted_at IS NULL', [$storeId]);

$consentThisMonth = safeCount($pdo,
    'SELECT COUNT(*) FROM ss_consent_documents WHERE store_id = ? AND created_at >= ? AND deleted_at IS NULL',
    [$storeId, $monthStart]);
$consentLastMonth = safeCount($pdo,
    'SELECT COUNT(*) FROM ss_consent_documents WHERE store_id = ? AND created_at BETWEEN ? AND ? AND deleted_at IS NULL',
    [$storeId, $lastMonthStart, $lastMonthEnd . ' 23:59:59']);
$consentTotal = safeCount($pdo, 'SELECT COUNT(*) FROM ss_consent_documents WHERE store_id = ? AND deleted_at IS NULL', [$storeId]);
$templateCount = safeCount($pdo, 'SELECT COUNT(*) FROM ss_consent_templates WHERE store_id = ?', [$storeId]);

$todaySales = safeCount($pdo,
    'SELECT COALESCE(SUM(amount),0) FROM ss_sales WHERE store_id = ? AND sale_date = ? AND deleted_at IS NULL',
    [$storeId, $today]);

$todayBookings = safeCount($pdo,
    "SELECT COUNT(*) FROM ss_bookings WHERE store_id = ? AND booking_date = ? AND deleted_at IS NULL AND status NOT IN ('canceled','noshow')",
    [$storeId, $today]);
$upcomingBookings = safeFetchAll($pdo,
    "SELECT b.id, b.booking_date, b.start_time, b.end_time, b.service_name, b.status,
            c.name AS customer_name, st.name AS staff_name
     FROM ss_bookings b
     LEFT JOIN ss_customers c
        ON c.id COLLATE utf8mb4_unicode_ci = b.customer_id COLLATE utf8mb4_unicode_ci AND c.deleted_at IS NULL
     LEFT JOIN ss_store_staff st
        ON st.id COLLATE utf8mb4_unicode_ci = b.staff_id COLLATE utf8mb4_unicode_ci
     WHERE b.store_id = ? AND b.deleted_at IS NULL
       AND b.booking_date >= ? AND b.status NOT IN ('canceled','noshow')
     ORDER BY b.booking_date, b.start_time LIMIT 5",
    [$storeId, $today]);

$monthSales = safeCount($pdo,
    'SELECT COALESCE(SUM(amount),0) FROM ss_sales WHERE store_id = ? AND sale_date >= ? AND deleted_at IS NULL',
    [$storeId, $monthStart]);
$lastMonthSales = safeCount($pdo,
    'SELECT COALESCE(SUM(amount),0) FROM ss_sales WHERE store_id = ? AND sale_date BETWEEN ? AND ? AND deleted_at IS NULL',
    [$storeId, $lastMonthStart, $lastMonthEnd]);

$hasTemplate = $templateCount > 0;
$hasCustomer = $totalCustomers > 0;
$hasSignedConsent = $consentTotal > 0;
$steps = [
    ['매장 만들기', true, ''],
    ['동의서 양식 고르기', $hasTemplate, 'consent.php'],
    ['첫 고객 등록하기', $hasCustomer, 'customer-register.php'],
    ['첫 서명 받기', $hasSignedConsent, 'store.php'],
];
$doneCount = count(array_filter(array_column($steps, 1)));

$trialDaysLeft = null;
if ($store['plan_status'] === 'trial' && $store['trial_ends_at']) {
    $trialDaysLeft = max(0, (int)ceil((strtotime($store['trial_ends_at']) - time()) / 86400));
}

$chartDays = [];
for ($i = 29; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} day"));
    $chartDays[$d] = 0;
}
$rawDaily = safeFetchAll($pdo,
    'SELECT DATE(created_at) AS d, COUNT(*) AS cnt
     FROM ss_consent_documents
     WHERE store_id = ? AND created_at >= ? AND deleted_at IS NULL
     GROUP BY DATE(created_at)',
    [$storeId, date('Y-m-d', strtotime('-29 day'))]);
foreach ($rawDaily as $row) {
    if (isset($chartDays[$row['d']])) {
        $chartDays[$row['d']] = (int)$row['cnt'];
    }
}
$chartTotal = array_sum($chartDays);

$salesChartDays = [];
for ($i = 29; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} day"));
    $salesChartDays[$d] = 0;
}
$rawSalesDaily = safeFetchAll($pdo,
    'SELECT sale_date AS d, COALESCE(SUM(amount),0) AS total
     FROM ss_sales
     WHERE store_id = ? AND sale_date >= ? AND deleted_at IS NULL
     GROUP BY sale_date',
    [$storeId, date('Y-m-d', strtotime('-29 day'))]);
foreach ($rawSalesDaily as $row) {
    if (isset($salesChartDays[$row['d']])) {
        $salesChartDays[$row['d']] = (int)$row['total'];
    }
}
$salesChartTotal = array_sum($salesChartDays);

$recentCustomers = safeFetchAll($pdo,
    'SELECT id, name, phone_masked, created_at FROM ss_customers
     WHERE store_id = ? AND deleted_at IS NULL ORDER BY created_at DESC LIMIT 5',
    [$storeId]);

$recentConsents = safeFetchAll($pdo,
    'SELECT cd.id, cd.created_at, cd.template_snapshot, c.name AS customer_name
     FROM ss_consent_documents cd
     LEFT JOIN ss_customers c
        ON c.id COLLATE utf8mb4_unicode_ci = cd.customer_id COLLATE utf8mb4_unicode_ci
     WHERE cd.store_id = ? AND cd.deleted_at IS NULL ORDER BY cd.created_at DESC LIMIT 5',
    [$storeId]);

$link = fn(string $page, string $query = ''): string => $page . '?id=' . urlencode($storeId) . $query;
$activePage = 'dashboard';
$storeName = $store['name'];
$pageTitle = $storeName . ' 대시보드';
require_once __DIR__ . '/includes/layout_head.php';
?>
<div class="dashboard-layout">
  <?php require __DIR__ . '/includes/store_sidebar.php'; ?>
  <main class="main-content">
    <header class="dashboard-header">
      <span><?php echo htmlspecialchars($user['name'] ?? ''); ?>님</span>
    </header>

    <div class="page-content">
      <div class="hub-head">
        <div>
          <p><?= koDate('n월 j일 D요일') ?></p>
          <h1 class="page-title"><?= htmlspecialchars($storeName) ?></h1>
        </div>
        <div class="hub-buttons">
          <a href="<?= $link('store.php') ?>" class="btn-add">동의서 받기</a>
          <a href="<?= $link('booking-form.php', '&date=' . $today) ?>" class="btn-line">예약 등록</a>
          <a href="<?= $link('customer-register.php') ?>" class="btn-line">고객 등록</a>
        </div>
      </div>

      <?php if ($trialDaysLeft !== null): ?>
        <div class="trial-banner">
          <span>무료체험이 <b><?= $trialDaysLeft ?>일</b> 남았습니다.</span>
          <a href="<?= $link('billing.php') ?>">요금 보기</a>
        </div>
      <?php endif; ?>

      <?php if ($doneCount < count($steps)): ?>
        <section class="guide-card">
          <h2>시작하기 <small><?= $doneCount ?>/<?= count($steps) ?></small></h2>
          <ol class="guide-steps">
            <?php foreach ($steps as [$label, $done, $page]): ?>
              <li class="<?= $done ? 'done' : '' ?>"><i><?= $done ? icon('check') : '' ?></i>
                <?php if ($done): ?><span><?= $label ?></span><?php else: ?><a href="<?= $link($page) ?>"><?= $label ?></a><?php endif; ?></li>
            <?php endforeach; ?>
          </ol>
        </section>
      <?php endif; ?>

      <?php
      $stats = [
          ['오늘 예약', number_format($todayBookings) . '건', '', 'booking.php'],
          ['오늘 매출', number_format($todaySales) . '원', '', 'sales.php'],
          ['이번 달 매출', number_format($monthSales) . '원', '지난달 ' . number_format($lastMonthSales) . '원', 'sales.php'],
          ['이번 달 새 고객', number_format($newCustomersThisMonth) . '명', '전체 ' . number_format($totalCustomers) . '명', 'store.php'],
          ['이번 달 동의서', number_format($consentThisMonth) . '건', '전체 ' . number_format($consentTotal) . '건', 'store.php'],
      ];
      ?>
      <div class="hub-stats">
        <?php foreach ($stats as [$label, $value, $note, $page]): ?>
          <a href="<?= $link($page) ?>"><span><?= $label ?></span><strong><?= $value ?></strong><?php if ($note !== ''): ?><small><?= $note ?></small><?php endif; ?></a>
        <?php endforeach; ?>
      </div>

      <div class="hub-grid">
        <section class="recent-card">
          <div class="recent-card-head"><h2>다가오는 예약</h2><a href="<?= $link('booking.php') ?>" class="see-all">예약판 보기</a></div>
          <?php if (!$upcomingBookings): ?>
            <div class="recent-empty">예정된 예약이 없습니다.<br><a href="<?= $link('booking-form.php', '&date=' . $today) ?>">예약 등록하기</a></div>
          <?php endif; ?>
          <?php foreach ($upcomingBookings as $b): ?>
            <a class="hub-row" href="<?= $link('booking.php', '&date=' . urlencode($b['booking_date'])) ?>">
              <time><b><?= htmlspecialchars(substr($b['start_time'], 0, 5)) ?></b><?= $b['booking_date'] === $today ? '오늘' : koDate('n/j (D)', strtotime($b['booking_date'])) ?></time>
              <span><b><?= htmlspecialchars($b['customer_name'] ?? '고객 미지정') ?></b><?= htmlspecialchars($b['service_name']) ?></span>
            </a>
          <?php endforeach; ?>
        </section>

        <section class="recent-card">
          <div class="recent-card-head"><h2>최근 받은 동의서</h2></div>
          <?php if (!$recentConsents): ?>
            <div class="recent-empty">아직 받은 동의서가 없습니다.<br><a href="<?= $link('store.php') ?>">고객을 골라 받기</a></div>
          <?php endif; ?>
          <?php foreach ($recentConsents as $cd): ?>
            <a class="hub-row" href="<?= $link('consent-document-view.php', '&document_id=' . urlencode($cd['id'])) ?>">
              <time><b><?= date('H:i', strtotime($cd['created_at'])) ?></b><?= koDate('n/j (D)', strtotime($cd['created_at'])) ?></time>
              <span><b><?= htmlspecialchars($cd['customer_name'] ?? '삭제된 고객') ?></b><?= htmlspecialchars(json_decode($cd['template_snapshot'] ?? '', true)['title'] ?? '동의서') ?></span>
            </a>
          <?php endforeach; ?>
        </section>

        <section class="recent-card">
          <div class="recent-card-head"><h2>30일 매출</h2><span class="count-badge"><?= number_format($salesChartTotal) ?>원</span></div>
          <?php renderBarChart($salesChartDays, '원'); ?>
        </section>

        <section class="recent-card">
          <div class="recent-card-head"><h2>30일 동의서</h2><span class="count-badge"><?= number_format($chartTotal) ?>건</span></div>
          <?php renderBarChart($chartDays, '건'); ?>
        </section>

        <section class="recent-card">
          <div class="recent-card-head"><h2>최근 등록 고객</h2><a href="<?= $link('store.php') ?>" class="see-all">전체 보기</a></div>
          <?php if (!$recentCustomers): ?><div class="recent-empty">아직 등록한 고객이 없습니다.</div><?php endif; ?>
          <?php foreach ($recentCustomers as $c): ?>
            <a class="hub-row" href="<?= $link('consent-select.php', '&customer_id=' . urlencode($c['id'])) ?>">
              <span><b><?= htmlspecialchars($c['name']) ?></b><?= htmlspecialchars($c['phone_masked'] ?? '') ?></span><em>동의서 받기</em>
            </a>
          <?php endforeach; ?>
        </section>
      </div>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/includes/layout_foot.php'; ?>
