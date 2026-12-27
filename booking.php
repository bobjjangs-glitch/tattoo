<?php
/**
 * booking.php — 예약판 (월간 캘린더 + 일간 일정 관리)
 * ?id=<store_id>           : 이번 달 캘린더
 * &month=YYYY-MM           : 지정 달 캘린더
 * &date=YYYY-MM-DD         : 해당 날짜 일간 보기 (기본: 오늘)
 * &status=reserved|...     : 상태 필터 (캘린더/일간 공통 적용)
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
$canDelete = in_array($actorRole, ['owner', 'admin'], true);

$stmt = $pdo->prepare('SELECT id, name, industry, plan_status, trial_ends_at FROM ss_stores WHERE id = ?');
$stmt->execute([$storeId]);
$store = $stmt->fetch();
if (!$store) {
    http_response_code(404);
    die('매장을 찾을 수 없습니다.');
}

enforcePlanAccess($pdo, $store);

logAccess($pdo, $storeId, $actor, 'view_booking_board');

/* ---------- 파라미터 정리 ---------- */
$today = date('Y-m-d');
$monthParam = $_GET['month'] ?? '';
$month = preg_match('/^\d{4}-\d{2}$/', $monthParam) ? $monthParam : date('Y-m');
$monthTs = strtotime($month . '-01');
if ($monthTs === false) {
    $month = date('Y-m');
    $monthTs = strtotime($month . '-01');
}
$dateParam = $_GET['date'] ?? '';
$viewDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateParam) && strtotime($dateParam)
    ? $dateParam
    : (substr($month, 0, 7) === substr($today, 0, 7) ? $today : date('Y-m-d', $monthTs));

$statusFilter = $_GET['status'] ?? '';
$validStatuses = ['reserved', 'confirmed', 'completed', 'canceled', 'noshow'];
if (!in_array($statusFilter, $validStatuses, true)) {
    $statusFilter = '';
}

$prevMonth = date('Y-m', strtotime($month . '-01 -1 month'));
$nextMonth = date('Y-m', strtotime($month . '-01 +1 month'));
$prevDate = date('Y-m-d', strtotime($viewDate . ' -1 day'));
$nextDate = date('Y-m-d', strtotime($viewDate . ' +1 day'));

/* ---------- DB 조회 ---------- */
function safeFetchAllB(PDO $pdo, string $sql, array $params): array {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable $e) {
        error_log('[booking.php] ' . $e->getMessage());
        return [];
    }
}
function safeCountB(PDO $pdo, string $sql, array $params): int {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('[booking.php] ' . $e->getMessage());
        return 0;
    }
}

$statusCond = $statusFilter !== ''
    ? " AND b.status = " . $pdo->quote($statusFilter)
    : " AND b.status NOT IN ('canceled','noshow')";

/* 달 전체 예약 (캘린더 칩 표시용) */
$monthStart = $month . '-01';
$monthEnd = date('Y-m-t', $monthTs);
$monthBookings = safeFetchAllB($pdo,
    "SELECT b.id, b.service_name, b.booking_date, b.start_time, b.end_time, b.status, b.staff_id,
            c.name AS customer_name, st.name AS staff_name
     FROM ss_bookings b
     LEFT JOIN ss_customers c
        ON c.id COLLATE utf8mb4_unicode_ci = b.customer_id COLLATE utf8mb4_unicode_ci AND c.deleted_at IS NULL
     LEFT JOIN ss_store_staff st
        ON st.id COLLATE utf8mb4_unicode_ci = b.staff_id COLLATE utf8mb4_unicode_ci
     WHERE b.store_id = ? AND b.deleted_at IS NULL
       AND b.booking_date BETWEEN ? AND ?
       $statusCond
     ORDER BY b.booking_date, b.start_time",
    [$storeId, $monthStart, $monthEnd]);

/* 일간 예약 (일정 리스트용) */
$dayBookings = safeFetchAllB($pdo,
    "SELECT b.*, c.name AS customer_name, st.name AS staff_name
     FROM ss_bookings b
     LEFT JOIN ss_customers c
        ON c.id COLLATE utf8mb4_unicode_ci = b.customer_id COLLATE utf8mb4_unicode_ci AND c.deleted_at IS NULL
     LEFT JOIN ss_store_staff st
        ON st.id COLLATE utf8mb4_unicode_ci = b.staff_id COLLATE utf8mb4_unicode_ci
     WHERE b.store_id = ? AND b.deleted_at IS NULL
       AND b.booking_date = ?
       $statusCond
     ORDER BY b.start_time",
    [$storeId, $viewDate]);

/* 통계 */
$statTodayTotal = safeCountB($pdo,
    "SELECT COUNT(*) FROM ss_bookings WHERE store_id = ? AND booking_date = ? AND deleted_at IS NULL AND status NOT IN ('canceled','noshow')",
    [$storeId, $today]);
$statTodayConfirmed = safeCountB($pdo,
    "SELECT COUNT(*) FROM ss_bookings WHERE store_id = ? AND booking_date = ? AND deleted_at IS NULL AND status = 'confirmed'",
    [$storeId, $today]);
$statTodayWaiting = safeCountB($pdo,
    "SELECT COUNT(*) FROM ss_bookings WHERE store_id = ? AND booking_date = ? AND deleted_at IS NULL AND status = 'reserved'",
    [$storeId, $today]);
$statUpcoming = safeCountB($pdo,
    "SELECT COUNT(*) FROM ss_bookings WHERE store_id = ? AND booking_date >= ? AND deleted_at IS NULL AND status NOT IN ('canceled','noshow','completed')",
    [$storeId, $today]);

/* 고객/직원 옵션 (빠른 등록 링크용은 아니고 일간 뷰 상태변경에 필요 없지만 유지보수 편의상 조회) */
$staffOptions = safeFetchAllB($pdo,
    'SELECT id, name FROM ss_store_staff WHERE store_id = ? AND is_active = 1 ORDER BY name',
    [$storeId]);

/* ---------- 상태 표시 헬퍼 ---------- */
function statusBadgeClass(string $s): string {
    return [
        'reserved'  => 'bk-st-reserved',
        'confirmed' => 'bk-st-confirmed',
        'completed' => 'bk-st-completed',
        'canceled'  => 'bk-st-canceled',
        'noshow'    => 'bk-st-noshow',
    ][$s] ?? 'bk-st-reserved';
}
function statusLabelB(string $s): string {
    return [
        'reserved'  => '예약',
        'confirmed' => '확정',
        'completed' => '시술 완료',
        'canceled'  => '취소',
        'noshow'    => '노쇼',
    ][$s] ?? $s;
}

/* ---------- 캘린더 그리드 계산 (일요일 시작) ---------- */
$firstDow = (int)date('w', $monthTs);              // 0=일
$daysInMonth = (int)date('t', $monthTs);
$grid = [];
$cursor = 1 - $firstDow;                          // 음수 = 이전 달 칸
$cellDate = null;
while (true) {
    $ts = strtotime($month . '-01 ' . ($cursor - 1) . ' day');
    $cellDate = date('Y-m-d', $ts);
    $grid[] = [
        'date' => $cellDate,
        'in_month' => substr($cellDate, 0, 7) === $month,
        'is_today' => $cellDate === $today,
        'dow' => (int)date('w', $ts),
    ];
    $cursor++;
    if (count($grid) % 7 === 0 && $cursor > $daysInMonth) break;
}

/* 날짜별 예약 묶기 */
$bookingsByDate = [];
foreach ($monthBookings as $b) {
    $bookingsByDate[$b['booking_date']][] = $b;
}

$pageTitle = htmlspecialchars($store['name']) . ' 예약판';
require_once __DIR__ . '/includes/layout_head.php';
?>
<div class="dashboard-layout">
  <?php require __DIR__ . '/includes/store_sidebar.php'; ?>

  <main class="main-content">
    <header class="dashboard-header">
      <span><?php echo htmlspecialchars($actor['actor_name']); ?>님</span>
    </header>

    <div class="page-content">

      <?php if (isset($_GET['created'])): ?>
        <div class="alert-success">예약이 등록되었습니다.</div>
      <?php endif; ?>
      <?php if (isset($_GET['updated'])): ?>
        <div class="alert-success">예약이 수정되었습니다.</div>
      <?php endif; ?>
      <?php if (isset($_GET['deleted'])): ?>
        <div class="alert-success">예약이 삭제되었습니다.</div>
      <?php endif; ?>
      <?php if (isset($_GET['status_changed'])): ?>
        <div class="alert-success">예약 상태가 변경되었습니다.</div>
      <?php endif; ?>
      <?php if (($_GET['error'] ?? '') === 'validation'): ?>
        <div class="alert-error">입력값에 문제가 있습니다. 다시 확인해주세요.</div>
      <?php elseif (($_GET['error'] ?? '') === 'forbidden'): ?>
        <div class="alert-error">권한이 없습니다.</div>
      <?php elseif (($_GET['error'] ?? '') === 'server'): ?>
        <div class="alert-error">처리 중 오류가 발생했습니다. 잠시 후 다시 시도해주세요.</div>
      <?php endif; ?>

      <div class="page-header">
        <h1 class="page-title">예약판</h1>
        <a href="booking-form.php?id=<?php echo urlencode($storeId); ?>&date=<?php echo urlencode($viewDate); ?>"
           class="btn-primary" style="width:auto;padding:11px 22px;">+ 예약 등록</a>
      </div>

      <div class="stat-cards">
        <div class="stat-card">
          <div class="stat-label">오늘 예약</div>
          <div class="stat-value"><?php echo $statTodayTotal; ?>건</div>
          <div class="stat-sub"><?php echo koDate('n월 j일 (D)'); ?> 기준</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">오늘 확정</div>
          <div class="stat-value"><?php echo $statTodayConfirmed; ?>건</div>
          <div class="stat-sub">확정 대기 <?php echo $statTodayWaiting; ?>건</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">예정 예약</div>
          <div class="stat-value"><?php echo $statUpcoming; ?>건</div>
          <div class="stat-sub">오늘 이후 · 취소 제외</div>
        </div>
      </div>

      <?php if (!empty($staffOptions)): ?>
      <div class="bk-staff-legend">
        <?php foreach ($staffOptions as $i => $st): ?>
          <span class="bk-legend-chip"><span class="bk-legend-dot bk-dot-<?php echo $i % 5; ?>"></span><?php echo htmlspecialchars($st['name']); ?></span>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <!-- ===== 상태 필터 ===== -->
      <div class="filter-chips" style="margin-top:20px;">
        <a class="filter-chip <?php echo $statusFilter === '' ? 'active' : ''; ?>"
           href="booking.php?id=<?php echo urlencode($storeId); ?>&month=<?php echo urlencode($month); ?>&date=<?php echo urlencode($viewDate); ?>">전체 (취소·노쇼 제외)</a>
        <?php foreach ($validStatuses as $s): ?>
          <a class="filter-chip <?php echo $statusFilter === $s ? 'active' : ''; ?>"
             href="booking.php?id=<?php echo urlencode($storeId); ?>&month=<?php echo urlencode($month); ?>&date=<?php echo urlencode($viewDate); ?>&status=<?php echo urlencode($s); ?>">
             <?php echo statusLabelB($s); ?>
          </a>
        <?php endforeach; ?>
      </div>

      <!-- ===== 월간 캘린더 ===== -->
      <div class="bk-calendar-card">
        <div class="bk-cal-header">
          <a class="btn-mini" href="booking.php?id=<?php echo urlencode($storeId); ?>&month=<?php echo urlencode($prevMonth); ?>&date=<?php echo urlencode($viewDate); ?><?php echo $statusFilter ? '&status=' . urlencode($statusFilter) : ''; ?>">‹ 이전달</a>
          <div class="bk-cal-title">
            <a href="booking.php?id=<?php echo urlencode($storeId); ?>&month=<?php echo urlencode(date('Y-m')); ?>&date=<?php echo urlencode($today); ?>" class="btn-mini">오늘</a>
            <?php echo date('Y년 n월', $monthTs); ?>
          </div>
          <a class="btn-mini" href="booking.php?id=<?php echo urlencode($storeId); ?>&month=<?php echo urlencode($nextMonth); ?>&date=<?php echo urlencode($viewDate); ?><?php echo $statusFilter ? '&status=' . urlencode($statusFilter) : ''; ?>">다음달 ›</a>
        </div>
        <div class="bk-cal-grid">
          <?php
          $weekLabels = ['일', '월', '화', '수', '목', '금', '토'];
          foreach ($weekLabels as $i => $wl): ?>
            <div class="bk-cal-dow bk-dow-<?php echo $i; ?>"><?php echo $wl; ?></div>
          <?php endforeach; ?>
          <?php foreach ($grid as $cell):
            $d = $cell['date'];
            $list = $bookingsByDate[$d] ?? [];
          ?>
            <a class="bk-cal-cell <?php echo $cell['in_month'] ? '' : 'bk-out-month'; ?> <?php echo $cell['is_today'] ? 'bk-today' : ''; ?> <?php echo $d === $viewDate ? 'bk-selected' : ''; ?>"
               href="booking.php?id=<?php echo urlencode($storeId); ?>&month=<?php echo urlencode($month); ?>&date=<?php echo urlencode($d); ?><?php echo $statusFilter ? '&status=' . urlencode($statusFilter) : ''; ?>">
              <span class="bk-cal-daynum <?php echo $cell['dow'] === 0 ? 'bk-sun' : ($cell['dow'] === 6 ? 'bk-sat' : ''); ?>"><?php echo (int)substr($d, 8, 2); ?></span>
              <?php foreach (array_slice($list, 0, 3) as $b): ?>
                <span class="bk-chip <?php echo statusBadgeClass($b['status']); ?>">
                  <b><?php echo htmlspecialchars(substr($b['start_time'], 0, 5)); ?></b>
                  <?php echo htmlspecialchars($b['customer_name'] ?? $b['service_name']); ?>
                </span>
              <?php endforeach; ?>
              <?php if (count($list) > 3): ?>
                <span class="bk-chip bk-more">+<?php echo count($list) - 3; ?>건 더보기</span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- ===== 일간 일정 ===== -->
      <div class="bk-day-card">
        <div class="bk-day-header">
          <a class="btn-mini" href="booking.php?id=<?php echo urlencode($storeId); ?>&month=<?php echo urlencode(substr($prevDate, 0, 7)); ?>&date=<?php echo urlencode($prevDate); ?><?php echo $statusFilter ? '&status=' . urlencode($statusFilter) : ''; ?>">‹ 전날</a>
          <div class="bk-day-title">
            <?php echo koDate('Y년 n월 j일 (D)', strtotime($viewDate)); ?>
            <span class="bk-day-count"><?php echo count($dayBookings); ?>건</span>
          </div>
          <a class="btn-mini" href="booking.php?id=<?php echo urlencode($storeId); ?>&month=<?php echo urlencode(substr($nextDate, 0, 7)); ?>&date=<?php echo urlencode($nextDate); ?><?php echo $statusFilter ? '&status=' . urlencode($statusFilter) : ''; ?>">다음날 ›</a>
        </div>

        <?php if (empty($dayBookings)): ?>
          <div class="recent-empty">
            이 날짜에 등록된 예약이 없습니다.<br>
            <a href="booking-form.php?id=<?php echo urlencode($storeId); ?>&date=<?php echo urlencode($viewDate); ?>"
               style="color:var(--primary);font-weight:700;">+ 이 날짜에 예약 추가하기</a>
          </div>
        <?php else: ?>
          <div class="bk-day-list">
            <?php foreach ($dayBookings as $b): ?>
              <div class="bk-day-item <?php echo statusBadgeClass($b['status']); ?>">
                <div class="bk-item-time">
                  <div class="bk-item-start"><?php echo htmlspecialchars(substr($b['start_time'], 0, 5)); ?></div>
                  <div class="bk-item-end">~<?php echo htmlspecialchars(substr($b['end_time'], 0, 5)); ?></div>
                </div>
                <div class="bk-item-body">
                  <div class="bk-item-top">
                    <span class="bk-item-customer"><?php echo htmlspecialchars($b['customer_name'] ?? '고객 미지정'); ?></span>
                    <span class="bk-status-badge <?php echo statusBadgeClass($b['status']); ?>"><?php echo statusLabelB($b['status']); ?></span>
                  </div>
                  <div class="bk-item-meta">
                    <?php echo htmlspecialchars($b['service_name']); ?>
                    <?php if (!empty($b['staff_name'])): ?> · 담당 <?php echo htmlspecialchars($b['staff_name']); ?><?php endif; ?>
                    <?php if (!empty($b['price'])): ?> · 예상 <?php echo number_format((int)$b['price']); ?>원<?php endif; ?>
                  </div>
                  <?php if (!empty($b['memo'])): ?>
                    <div class="bk-item-memo"><?php echo htmlspecialchars(mb_substr($b['memo'], 0, 80)); ?></div>
                  <?php endif; ?>
                  <?php if ($b['customer_id']): ?>
                    <div class="bk-item-links">
                      <a href="consent-select.php?id=<?php echo urlencode($storeId); ?>&customer_id=<?php echo urlencode($b['customer_id']); ?>">동의서 작성 →</a>
                      <a href="consent-history.php?id=<?php echo urlencode($storeId); ?>&customer_id=<?php echo urlencode($b['customer_id']); ?>">동의서 내역 →</a>
                    </div>
                  <?php endif; ?>
                </div>
                <div class="bk-item-actions">
                  <?php if (!in_array($b['status'], ['canceled', 'noshow'], true)): ?>
                    <?php if ($b['status'] === 'reserved'): ?>
                      <form method="post" action="booking-save.php">
                        <input type="hidden" name="action" value="status">
                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($storeId); ?>">
                        <input type="hidden" name="booking_id" value="<?php echo htmlspecialchars($b['id']); ?>">
                        <input type="hidden" name="status" value="confirmed">
                        <button type="submit" class="btn-mini bk-act-confirm">확정</button>
                      </form>
                      <form method="post" action="booking-save.php">
                        <input type="hidden" name="action" value="status">
                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($storeId); ?>">
                        <input type="hidden" name="booking_id" value="<?php echo htmlspecialchars($b['id']); ?>">
                        <input type="hidden" name="status" value="canceled">
                        <button type="submit" class="btn-mini danger">취소</button>
                      </form>
                    <?php elseif ($b['status'] === 'confirmed'): ?>
                      <form method="post" action="booking-save.php">
                        <input type="hidden" name="action" value="status">
                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($storeId); ?>">
                        <input type="hidden" name="booking_id" value="<?php echo htmlspecialchars($b['id']); ?>">
                        <input type="hidden" name="status" value="completed">
                        <button type="submit" class="btn-mini bk-act-done">완료 처리</button>
                      </form>
                      <form method="post" action="booking-save.php">
                        <input type="hidden" name="action" value="status">
                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($storeId); ?>">
                        <input type="hidden" name="booking_id" value="<?php echo htmlspecialchars($b['id']); ?>">
                        <input type="hidden" name="status" value="noshow">
                        <button type="submit" class="btn-mini danger">노쇼</button>
                      </form>
                    <?php endif; ?>
                  <?php else: ?>
                    <form method="post" action="booking-save.php">
                      <input type="hidden" name="action" value="status">
                      <input type="hidden" name="id" value="<?php echo htmlspecialchars($storeId); ?>">
                      <input type="hidden" name="booking_id" value="<?php echo htmlspecialchars($b['id']); ?>">
                      <input type="hidden" name="status" value="reserved">
                      <button type="submit" class="btn-mini">예약 복원</button>
                    </form>
                  <?php endif; ?>
                  <a class="btn-mini" href="booking-form.php?id=<?php echo urlencode($storeId); ?>&booking_id=<?php echo urlencode($b['id']); ?>">수정</a>
                  <?php if ($canDelete): ?>
                    <form method="post" action="booking-save.php" onsubmit="return confirm('이 예약을 삭제하시겠습니까? 되돌릴 수 없습니다.');">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?php echo htmlspecialchars($storeId); ?>">
                      <input type="hidden" name="booking_id" value="<?php echo htmlspecialchars($b['id']); ?>">
                      <button type="submit" class="btn-mini danger">삭제</button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

    </div>
  </main>
</div>
<?php require_once __DIR__ . '/includes/layout_foot.php'; ?>
