-- 토스페이먼츠 정기결제

-- 매장별 구독과 등록 카드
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 승인 요청 전에 먼저 남기는 주문. 응답을 못 받아도 주문번호로 결과를 확인한다.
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
