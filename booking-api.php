<?php
/**
 * booking-api.php — 예약 알림용 JSON API (GET)
 * 파라미터:
 *   id=<store_id>       (필수)
 *   window=<hours>      (선택, 기본 24) 최근 N시간 이내 "확정" 예약 반환
 * 반환:
 *   { ok: true, bookings: [ {id, service_name, booking_date, start_time, end_time,
 *      customer_name, staff_name, status, confirmed_at} ], server_time: "Y-m-d H:i:s" }
 * 대표(owner) 또는 직원(staff) 로그인 상태에서만 동작한다.
 * ※ 예약이 새로 "등록"될 때는 알리지 않고, "확정(confirmed)" 상태가 된
 *   예약만 반환한다 (v5 알림 정책).
 */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/staff_auth.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/plan_guard.php';
require_once __DIR__ . '/includes/booking_schema.php';

header('Content-Type: application/json; charset=utf-8');

function bkApiError(string $msg): void {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

$storeId = trim($_GET['id'] ?? '');
if ($storeId === '') {
    bkApiError('missing id');
}

$window = (int)($_GET['window'] ?? 24);
if ($window < 1 || $window > 168) {
    $window = 24;
}

try {
    $pdo = getDbConnection();
    ensureBookingSchema($pdo);
    $actor = requireStoreAccess($pdo, $storeId);

    $stmt = $pdo->prepare('SELECT id, plan_status FROM ss_stores WHERE id = ?');
    $stmt->execute([$storeId]);
    $store = $stmt->fetch();
    if (!$store) {
        bkApiError('store not found');
    }
    enforcePlanAccess($pdo, $store);

    $stmt = $pdo->prepare(
        "SELECT b.id, b.service_name, b.booking_date, b.start_time, b.end_time, b.status,
                COALESCE(b.updated_at, b.created_at) AS confirmed_at,
                c.name AS customer_name, st.name AS staff_name
         FROM ss_bookings b
         LEFT JOIN ss_customers c
            ON c.id COLLATE utf8mb4_unicode_ci = b.customer_id COLLATE utf8mb4_unicode_ci AND c.deleted_at IS NULL
         LEFT JOIN ss_store_staff st
            ON st.id COLLATE utf8mb4_unicode_ci = b.staff_id COLLATE utf8mb4_unicode_ci
         WHERE b.store_id = ? AND b.deleted_at IS NULL
           AND b.status = 'confirmed'
           AND COALESCE(b.updated_at, b.created_at) >= (NOW() - INTERVAL {$window} HOUR)
         ORDER BY COALESCE(b.updated_at, b.created_at) DESC
         LIMIT 50"
    );
    $stmt->execute([$storeId]);
    $bookings = $stmt->fetchAll() ?: [];

    echo json_encode([
        'ok' => true,
        'bookings' => $bookings,
        'server_time' => date('Y-m-d H:i:s'),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[booking-api] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'server error'], JSON_UNESCAPED_UNICODE);
}
