-- 정기결제 환불. 토스 관리자에서 한 환불도 여기에 남긴다.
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 결제 이력에 refunded 상태를 쓸 수 있게 한다
ALTER TABLE ss_billing_history MODIFY status VARCHAR(20) NOT NULL DEFAULT 'paid';
