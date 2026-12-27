<?php
/** 결제 화면을 처음 열 때 결제용 테이블을 만든다. 기존 자료는 바꾸지 않는다. */
function ensureBillingSchema(PDO $pdo): void {
    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS ss_subscriptions (
    store_id              CHAR(36)     NOT NULL PRIMARY KEY,
    customer_key          VARCHAR(64)  NOT NULL UNIQUE,
    billing_key_encrypted TEXT         NULL,
    card_number           VARCHAR(30)  NULL COMMENT '토스가 가린 번호',
    amount                INT UNSIGNED NOT NULL COMMENT '고객이 동의한 월 요금',
    status                ENUM('none','active','failed','canceled') NOT NULL DEFAULT 'none',
    billing_day           TINYINT UNSIGNED NULL COMMENT '매월 결제일. 짧은 달은 말일',
    next_billing_at       DATETIME     NULL,
    attempts              TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '이번 결제의 연속 실패 횟수',
    last_attempt_at       DATETIME     NULL,
    last_error            VARCHAR(255) NULL,
    created_at            DATETIME     NOT NULL,
    updated_at            DATETIME     NOT NULL,
    KEY idx_due (status, next_billing_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS ss_billing_orders (
    order_id      VARCHAR(64)  NOT NULL PRIMARY KEY,
    store_id      CHAR(36)     NOT NULL,
    amount        INT UNSIGNED NOT NULL,
    status        ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
    payment_key   VARCHAR(200) NULL,
    error_code    VARCHAR(100) NULL,
    error_message VARCHAR(255) NULL,
    created_at    DATETIME     NOT NULL,
    updated_at    DATETIME     NOT NULL,
    KEY idx_store_status (store_id, status),
    KEY idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS ss_billing_refunds (
    refund_id         VARCHAR(64)  NOT NULL PRIMARY KEY COMMENT '토스 멱등키로도 쓴다',
    order_id          VARCHAR(64)  NOT NULL,
    store_id          CHAR(36)     NOT NULL,
    amount            INT UNSIGNED NOT NULL,
    refundable_amount INT UNSIGNED NOT NULL COMMENT '요청할 때 남아 있던 금액',
    reason            VARCHAR(200) NOT NULL,
    ends_service      TINYINT(1)   NOT NULL COMMENT '1이면 이용 종료와 정기결제 해지까지 한다',
    status            ENUM('pending','done','failed') NOT NULL DEFAULT 'pending',
    error_message     VARCHAR(255) NULL,
    admin_id          CHAR(36)     NULL COMMENT '토스 관리자에서 환불했으면 NULL',
    created_at        DATETIME     NOT NULL,
    updated_at        DATETIME     NOT NULL,
    KEY idx_order (order_id, status),
    KEY idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS ss_bank_transfers (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    store_id     CHAR(36)     NOT NULL,
    depositor    VARCHAR(50)  NOT NULL,
    amount       INT UNSIGNED NOT NULL,
    status       ENUM('requested','confirmed','rejected') NOT NULL DEFAULT 'requested',
    admin_id     CHAR(36)     NULL,
    created_at   DATETIME     NOT NULL,
    updated_at   DATETIME     NOT NULL,
    KEY idx_store_status (store_id, status),
    KEY idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

    // 결제 이력에 환불(refunded) 상태를 쓸 수 있게 한다
    $type = $pdo->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ss_billing_history' AND COLUMN_NAME = 'status'")->fetchColumn();
    if ($type === 'enum') $pdo->exec("ALTER TABLE ss_billing_history MODIFY status VARCHAR(20) NOT NULL DEFAULT 'paid'");
}
