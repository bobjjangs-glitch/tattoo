<?php
/**
 * booking-save.php
 * 예약 등록/수정/상태변경/삭제 POST 처리기.
 * 모든 액션은 POST로만 동작하며, 처리 후 booking.php로 리다이렉트한다.
 */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/staff_auth.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/api/utils/Uuid.php';
require_once __DIR__ . '/includes/plan_guard.php';
require_once __DIR__ . '/includes/booking_schema.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

$pdo = getDbConnection();
ensureBookingSchema($pdo);

$storeId = trim($_POST['id'] ?? '');
$action = $_POST['action'] ?? '';

if ($storeId === '') {
    header('Location: dashboard.php');
    exit;
}

$actor = requireStoreAccess($pdo, $storeId);
$actorRole = $actor['role'];

$stmt = $pdo->prepare('SELECT id, name, plan_status, trial_ends_at FROM ss_stores WHERE id = ?');
$stmt->execute([$storeId]);
$store = $stmt->fetch();
if (!$store) {
    http_response_code(404);
    die('매장을 찾을 수 없거나 접근 권한이 없습니다.');
}

enforcePlanAccess($pdo, $store);

$backToBoard = 'booking.php?id=' . urlencode($storeId);
$backWithDate = static function (string $date) use ($backToBoard): string {
    return $backToBoard . '&date=' . urlencode($date);
};

/** 상태 라벨/유효값 공통 */
const BOOKING_STATUSES = ['reserved', 'confirmed', 'completed', 'canceled', 'noshow'];

function statusLabel(string $s): string {
    return [
        'reserved'  => '예약',
        'confirmed' => '확정',
        'completed' => '완료',
        'canceled'  => '취소',
        'noshow'    => '노쇼',
    ][$s] ?? $s;
}

/** 해당 매장의 예약 1건을 가져온다 (삭제되지 않은 것만) */
function fetchBooking(PDO $pdo, string $storeId, string $bookingId): ?array {
    $stmt = $pdo->prepare('SELECT * FROM ss_bookings WHERE id = ? AND store_id = ? AND deleted_at IS NULL');
    $stmt->execute([$bookingId, $storeId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** 같은 담당자+같은 날짜에 시간이 겹치는 유효 예약이 있는지 검사 (자기 자신/취소·노쇼 제외) */
function findTimeOverlap(PDO $pdo, string $storeId, ?string $staffId, string $date, string $start, string $end, string $excludeId = ''): int {
    $sql = "SELECT COUNT(*) FROM ss_bookings
            WHERE store_id = ? AND booking_date = ? AND deleted_at IS NULL
              AND status NOT IN ('canceled','noshow')
              AND NOT (end_time <= ? OR start_time >= ?)";
    $params = [$storeId, $date, $start, $end];
    if ($staffId !== null && $staffId !== '') {
        $sql .= ' AND staff_id = ?';
        $params[] = $staffId;
    } else {
        // 담당자 미지정 예약은 매장 전체 기준으로 겹침을 잡아준다
        $sql .= ' AND (staff_id IS NULL OR staff_id = \'\')';
    }
    if ($excludeId !== '') {
        $sql .= ' AND id <> ?';
        $params[] = $excludeId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

try {
    /* ================= 상태 빠른 변경 ================= */
    if ($action === 'status') {
        $bookingId = trim($_POST['booking_id'] ?? '');
        $status = $_POST['status'] ?? '';
        if (!in_array($status, BOOKING_STATUSES, true)) {
            header('Location: ' . $backToBoard . '&error=invalid_status');
            exit;
        }
        $booking = fetchBooking($pdo, $storeId, $bookingId);
        if (!$booking) {
            header('Location: ' . $backToBoard . '&error=notfound');
            exit;
        }
        $stmt = $pdo->prepare('UPDATE ss_bookings SET status = ?, updated_at = NOW() WHERE id = ? AND store_id = ?');
        $stmt->execute([$status, $bookingId, $storeId]);
        logAccess($pdo, $storeId, $actor, 'booking_status', 'booking', $bookingId,
            statusLabel($booking['status']) . ' → ' . statusLabel($status));
        // v5: to=<새 상태> 를 실어 보낸다 — 프런트에서 "확정"일 때만 알림을 띄우기 위함
        header('Location: ' . $backWithDate($booking['booking_date']) . '&status_changed=1&to=' . urlencode($status) . '&booking_id=' . urlencode($bookingId));
        exit;
    }

    /* ================= 삭제 (소프트 딜리트) ================= */
    if ($action === 'delete') {
        if (!in_array($actorRole, ['owner', 'admin'], true)) {
            header('Location: ' . $backToBoard . '&error=forbidden');
            exit;
        }
        $bookingId = trim($_POST['booking_id'] ?? '');
        $booking = fetchBooking($pdo, $storeId, $bookingId);
        if (!$booking) {
            header('Location: ' . $backToBoard . '&error=notfound');
            exit;
        }
        $stmt = $pdo->prepare('UPDATE ss_bookings SET deleted_at = NOW(), updated_at = NOW() WHERE id = ? AND store_id = ?');
        $stmt->execute([$bookingId, $storeId]);
        logAccess($pdo, $storeId, $actor, 'booking_delete', 'booking', $bookingId, $booking['service_name']);
        header('Location: ' . $backWithDate($booking['booking_date']) . '&deleted=1');
        exit;
    }

    /* ================= 등록 / 수정 ================= */
    if ($action === 'create' || $action === 'update') {
        $bookingId = trim($_POST['booking_id'] ?? '');

        if ($action === 'update') {
            $existing = fetchBooking($pdo, $storeId, $bookingId);
            if (!$existing) {
                header('Location: ' . $backToBoard . '&error=notfound');
                exit;
            }
        }

        $serviceName = trim($_POST['service_name'] ?? '');
        $customerId  = trim($_POST['customer_id'] ?? '');
        $staffIdRaw  = trim($_POST['staff_id'] ?? '');
        $bookingDate = $_POST['booking_date'] ?? '';
        $startTime   = $_POST['start_time'] ?? '';
        $endTime     = $_POST['end_time'] ?? '';
        $status      = $_POST['status'] ?? 'reserved';
        $priceRaw    = preg_replace('/\D/', '', $_POST['price'] ?? '');
        $memo        = trim($_POST['memo'] ?? '');

        $fieldErrors = [];

        if ($serviceName === '' || mb_strlen($serviceName) > 200) {
            $fieldErrors['service_name'] = '시술명을 200자 이내로 입력해주세요.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bookingDate) || !strtotime($bookingDate)) {
            $fieldErrors['booking_date'] = '예약 날짜를 정확히 선택해주세요.';
        }
        if (!preg_match('/^\d{2}:\d{2}$/', $startTime) || !preg_match('/^\d{2}:\d{2}$/', $endTime)) {
            $fieldErrors['time'] = '시작/종료 시간을 정확히 입력해주세요.';
        } elseif ($endTime <= $startTime) {
            $fieldErrors['time'] = '종료 시간은 시작 시간보다 늦어야 합니다.';
        }
        if (!in_array($status, BOOKING_STATUSES, true)) {
            $status = 'reserved';
        }
        if ($customerId !== '') {
            $chk = $pdo->prepare('SELECT id FROM ss_customers WHERE id = ? AND store_id = ? AND deleted_at IS NULL');
            $chk->execute([$customerId, $storeId]);
            if (!$chk->fetch()) {
                $fieldErrors['customer_id'] = '고객 정보를 찾을 수 없습니다.';
            }
        }
        if ($staffIdRaw !== '') {
            $chk = $pdo->prepare('SELECT id FROM ss_store_staff WHERE id = ? AND store_id = ? AND is_active = 1');
            $chk->execute([$staffIdRaw, $storeId]);
            if (!$chk->fetch()) {
                $fieldErrors['staff_id'] = '담당 아티스트를 찾을 수 없습니다.';
            }
        }
        if (mb_strlen($memo) > 500) {
            $fieldErrors['memo'] = '메모는 500자 이내로 입력해주세요.';
        }

        // 시간 겹침 검사 (형식이 유효할 때만)
        if (!$fieldErrors || empty($fieldErrors['time'])) {
            $overlap = findTimeOverlap(
                $pdo, $storeId,
                $staffIdRaw !== '' ? $staffIdRaw : null,
                $bookingDate, $startTime, $endTime,
                $action === 'update' ? $bookingId : ''
            );
            if ($overlap > 0) {
                $who = $staffIdRaw !== '' ? '같은 담당자' : '담당자 미지정';
                $fieldErrors['time'] = '이 시간대에 ' . $who . '의 다른 예약과 겹칩니다. 시간을 조정해주세요.';
            }
        }

        if ($fieldErrors) {
            // 폼으로 돌려보낸다 (입력값 유지)
            $q = http_build_query([
                'id' => $storeId,
                'error' => 'validation',
                'booking_id' => $action === 'update' ? $bookingId : '',
            ] + array_intersect_key($_POST, [
                'service_name' => 1, 'customer_id' => 1, 'staff_id' => 1,
                'booking_date' => 1, 'start_time' => 1, 'end_time' => 1,
                'status' => 1, 'price' => 1, 'memo' => 1,
            ]));
            header('Location: booking-form.php?' . $q);
            exit;
        }

        $price = ($priceRaw !== '') ? (int)$priceRaw : null;

        if ($action === 'create') {
            $newId = Uuid::v4();
            $stmt = $pdo->prepare(
                'INSERT INTO ss_bookings
                 (id, store_id, customer_id, staff_id, service_name, booking_date, start_time, end_time, status, price, memo, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
            );
            $stmt->execute([
                $newId, $storeId,
                $customerId !== '' ? $customerId : null,
                $staffIdRaw !== '' ? $staffIdRaw : null,
                $serviceName, $bookingDate, $startTime, $endTime, $status, $price,
                $memo !== '' ? $memo : null,
            ]);
            logAccess($pdo, $storeId, $actor, 'booking_create', 'booking', $newId, $serviceName . ' · ' . $bookingDate . ' ' . $startTime);
            header('Location: ' . $backWithDate($bookingDate) . '&created=1');
            exit;
        } else {
            $stmt = $pdo->prepare(
                'UPDATE ss_bookings SET
                 customer_id = ?, staff_id = ?, service_name = ?, booking_date = ?,
                 start_time = ?, end_time = ?, status = ?, price = ?, memo = ?, updated_at = NOW()
                 WHERE id = ? AND store_id = ? AND deleted_at IS NULL'
            );
            $stmt->execute([
                $customerId !== '' ? $customerId : null,
                $staffIdRaw !== '' ? $staffIdRaw : null,
                $serviceName, $bookingDate, $startTime, $endTime, $status, $price,
                $memo !== '' ? $memo : null,
                $bookingId, $storeId,
            ]);
            logAccess($pdo, $storeId, $actor, 'booking_update', 'booking', $bookingId, $serviceName . ' · ' . $bookingDate . ' ' . $startTime);
            header('Location: ' . $backWithDate($bookingDate) . '&updated=1');
            exit;
        }
    }

    // 알 수 없는 액션
    header('Location: ' . $backToBoard);
    exit;

} catch (Throwable $e) {
    error_log('[booking-save] ' . $e->getMessage());
    header('Location: ' . $backToBoard . '&error=server');
    exit;
}
