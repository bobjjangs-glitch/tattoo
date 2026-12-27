<?php
/**
 * booking_schema.php — ss_bookings 테이블 자동 마이그레이션
 *
 * 예약판/예약 등록/상태변경/알림 API가 동작하기 전에 이 파일의
 * ensureBookingSchema()를 호출하면 DB에 테이블이 없거나 구버전
 * 컬럼이 빠져 있어도 자동으로 생성/보강한다. (별도 SQL 실행 불필요)
 *
 * - CREATE TABLE IF NOT EXISTS 이므로 이미 있으면 건드리지 않는다.
 * - 컬럼 점검은 information_schema로 하므로 MySQL에서 안전하다.
 *   (호스팅 MySQL은 ADD COLUMN IF NOT EXISTS를 지원하지 않는다)
 * - 요청마다 한 번만 수행한다(static 가드).
 */

function ensureBookingSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS ss_bookings (
              id            VARCHAR(36)  NOT NULL,
              store_id      VARCHAR(36)  NOT NULL,
              customer_id   VARCHAR(36)  NULL,
              staff_id      VARCHAR(36)  NULL,
              service_name  VARCHAR(200) NOT NULL,
              booking_date  DATE         NOT NULL,
              start_time    TIME         NOT NULL,
              end_time      TIME         NOT NULL,
              status        ENUM('reserved','confirmed','completed','canceled','noshow') NOT NULL DEFAULT 'reserved',
              price         INT          NULL,
              memo          VARCHAR(500) NULL,
              created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
              updated_at    DATETIME     NULL,
              deleted_at    DATETIME     NULL,
              PRIMARY KEY (id),
              KEY idx_bookings_store_date (store_id, booking_date),
              KEY idx_bookings_customer (customer_id),
              KEY idx_bookings_staff (staff_id),
              KEY idx_bookings_deleted (deleted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        // 구버전 테이블(컬럼 일부 누락) 보강 — 없는 컬럼만 ALTER 한다.
        $stmt = $pdo->query(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ss_bookings'"
        );
        $cols = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

        $wanted = [
            'staff_id'   => "ALTER TABLE ss_bookings ADD COLUMN staff_id VARCHAR(36) NULL AFTER customer_id",
            'status'     => "ALTER TABLE ss_bookings ADD COLUMN status ENUM('reserved','confirmed','completed','canceled','noshow') NOT NULL DEFAULT 'reserved' AFTER end_time",
            'price'      => "ALTER TABLE ss_bookings ADD COLUMN price INT NULL",
            'memo'       => "ALTER TABLE ss_bookings ADD COLUMN memo VARCHAR(500) NULL",
            'updated_at' => "ALTER TABLE ss_bookings ADD COLUMN updated_at DATETIME NULL",
            'deleted_at' => "ALTER TABLE ss_bookings ADD COLUMN deleted_at DATETIME NULL",
        ];
        foreach ($wanted as $col => $ddl) {
            if (!in_array($col, $cols, true)) {
                $pdo->exec($ddl);
            }
        }
    } catch (Throwable $e) {
        // 마이그레이션 실패가 예약 기능 전체를 죽이지 않도록 방어.
        // (이후 쿼리에서 실제 오류가 나면 그쪽에서 안내한다)
        error_log('[booking_schema] ' . $e->getMessage());
    }
}
