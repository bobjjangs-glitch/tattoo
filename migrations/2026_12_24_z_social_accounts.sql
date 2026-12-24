-- 카카오, 네이버, 구글 로그인으로 연결한 계정
CREATE TABLE IF NOT EXISTS ss_social_accounts (
    provider    VARCHAR(20)  NOT NULL,
    provider_id VARCHAR(191) NOT NULL COMMENT '소셜 서비스가 준 회원 고유값',
    user_id     VARCHAR(36)  NOT NULL COMMENT 'ss_users.id',
    created_at  DATETIME     NOT NULL,
    PRIMARY KEY (provider, provider_id),
    KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
