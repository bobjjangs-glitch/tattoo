<?php
/** 고객 휴대폰 서명 링크. 주소의 토큰은 해시로만 저장하므로 만든 직후에만 주소를 볼 수 있다. */

const CONSENT_LINK_HOURS = 72;
const CONSENT_LINK_MAX_TRIES = 5;

function ensureConsentLinkSchema(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS ss_consent_links (
        id            VARCHAR(36) NOT NULL,
        token_hash    CHAR(64)    NOT NULL,
        store_id      VARCHAR(36) NOT NULL,
        customer_id   VARCHAR(36) NOT NULL,
        template_id   VARCHAR(36) NOT NULL,
        document_id   VARCHAR(36) NULL,
        creator_type  VARCHAR(20) NOT NULL,
        creator_id    VARCHAR(36) NOT NULL,
        creator_name  VARCHAR(100) NOT NULL,
        tries         TINYINT UNSIGNED NOT NULL DEFAULT 0,
        created_at    DATETIME    NOT NULL,
        expires_at    DATETIME    NOT NULL,
        canceled_at   DATETIME    NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_consent_links_token (token_hash),
        KEY idx_consent_links_customer (store_id, customer_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
}

/** 링크를 만들고 고객에게 보낼 주소를 돌려준다. */
function createConsentLink(PDO $pdo, string $storeId, string $customerId, string $templateId, array $actor): string
{
    $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
    $pdo->prepare('INSERT INTO ss_consent_links
        (id, token_hash, store_id, customer_id, template_id, creator_type, creator_id, creator_name, created_at, expires_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ' . CONSENT_LINK_HOURS . ' HOUR))')->execute([
        Uuid::v4(), hash('sha256', $token), $storeId, $customerId, $templateId,
        $actor['actor_type'], $actor['actor_id'], $actor['actor_name'],
    ]);
    return 'https://' . $_SERVER['HTTP_HOST'] . '/tattoo/consent-link.php?t=' . $token;
}

/** 아직 쓸 수 있는 링크만 찾는다. */
function findConsentLink(PDO $pdo, string $token): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM ss_consent_links
        WHERE token_hash = ? AND canceled_at IS NULL AND expires_at > NOW() AND tries < ' . CONSENT_LINK_MAX_TRIES);
    $stmt->execute([hash('sha256', $token)]);
    return $stmt->fetch() ?: null;
}

/** 연락처 뒤 4자리 비교. 동시에 여러 번 넣어도 한도를 넘지 못하게 횟수를 먼저 쓰고, 맞으면 되돌린다. */
function checkConsentLinkPhone(PDO $pdo, array $link, string $maskedPhone, string $input): bool
{
    $stmt = $pdo->prepare('UPDATE ss_consent_links SET tries = tries + 1 WHERE id = ? AND tries < ' . CONSENT_LINK_MAX_TRIES);
    $stmt->execute([$link['id']]);
    $last4 = consentPhoneLast4($maskedPhone);
    if (!$stmt->rowCount() || $last4 === '' || !hash_equals($last4, $input)) return false;
    $pdo->prepare('UPDATE ss_consent_links SET tries = 0 WHERE id = ?')->execute([$link['id']]);
    return true;
}

function consentPhoneLast4(?string $maskedPhone): string
{
    return preg_match('/\d{4}\z/', (string)$maskedPhone, $m) ? $m[0] : '';
}

/** 서명을 저장하고 링크를 한 번만 닫는다. 이미 서명됐거나 그 사이 취소·만료됐으면 null. */
function signConsentLink(PDO $pdo, array $link, array $template, array $answers, string $signature): ?string
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id FROM ss_consent_links
            WHERE id = ? AND document_id IS NULL AND canceled_at IS NULL AND expires_at > NOW() FOR UPDATE');
        $stmt->execute([$link['id']]);
        if (!$stmt->fetchColumn()) {
            $pdo->rollBack();
            return null;
        }
        $documentId = consentSaveDocument($pdo, $template, $link['customer_id'], null, ['_via' => 'link'] + $answers, $signature);
        $pdo->prepare('UPDATE ss_consent_links SET document_id = ? WHERE id = ?')->execute([$documentId, $link['id']]);
        $pdo->commit();
        return $documentId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** 고객 한 명에게 보낸 최근 링크와 상태 */
function listConsentLinks(PDO $pdo, string $storeId, string $customerId): array
{
    $stmt = $pdo->prepare("SELECT *, CASE
            WHEN canceled_at IS NOT NULL THEN '취소함'
            WHEN document_id IS NOT NULL THEN '서명 완료'
            WHEN expires_at <= NOW() THEN '기간 지남'
            WHEN tries >= " . CONSENT_LINK_MAX_TRIES . " THEN '잠김'
            ELSE '서명 대기' END AS state,
            canceled_at IS NULL AND expires_at > NOW() AS is_open
        FROM ss_consent_links WHERE store_id = ? AND customer_id = ? ORDER BY created_at DESC LIMIT 10");
    $stmt->execute([$storeId, $customerId]);
    return $stmt->fetchAll();
}
