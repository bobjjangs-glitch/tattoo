<?php
/** 고객 시술 전후 사진. 파일은 웹에서 직접 열 수 없고 customer-photo.php가 권한을 확인한 뒤 보내 준다. */

const PHOTO_KINDS = ['before' => '시술 전', 'after' => '시술 후'];
const PHOTO_MAX_BYTES = 3 * 1024 * 1024;
const PHOTO_MAX_SIDE = 1600;
const PHOTO_STORE_BYTES = 100 * 1024 * 1024; // 매장 한 곳이 쓸 수 있는 용량

function ensurePhotoSchema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS ss_customer_photos (
        id            VARCHAR(36)  NOT NULL PRIMARY KEY,
        store_id      VARCHAR(36)  NOT NULL,
        customer_id   VARCHAR(36)  NOT NULL,
        kind          ENUM('before','after') NOT NULL,
        taken_on      DATE         NOT NULL,
        note          VARCHAR(100) NOT NULL DEFAULT '',
        bytes         INT UNSIGNED NOT NULL,
        uploader_id   VARCHAR(36)  NOT NULL,
        uploader_name VARCHAR(100) NOT NULL,
        created_at    DATETIME     NOT NULL,
        KEY idx_customer_photos (store_id, customer_id, taken_on)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function photoPath(array $photo): string
{
    return photoDir() . '/' . $photo['id'] . '.jpg';
}

/** 저장 폴더. 처음 만들 때 웹 접근을 막는 설정을 함께 둔다. */
function photoDir(): string
{
    $dir = __DIR__ . '/../uploads/photos';
    if (!is_file("$dir/.htaccess")) {
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        file_put_contents("$dir/.htaccess", "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
    return $dir;
}

/** 저장하지 못하면 화면에 보여줄 이유를 돌려준다. */
function savePhoto(PDO $pdo, string $storeId, string $customerId, array $actor, array $post, ?array $file): ?string
{
    $text = fn(string $key): string => is_string($post[$key] ?? null) ? trim($post[$key]) : '';
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text('taken_on'));
    if (!isset(PHOTO_KINDS[$text('kind')])) return '시술 전인지 후인지 골라 주세요.';
    if (!$date || $date->format('Y-m-d') !== $text('taken_on') || $date > new DateTimeImmutable()) return '촬영일을 확인해 주세요.';
    if (!$file || !is_string($file['tmp_name'] ?? null) || $file['error'] !== UPLOAD_ERR_OK) return '사진을 받지 못했습니다. 다시 시도해 주세요.';

    $size = @getimagesize($file['tmp_name']);
    if (!$size || $size[2] !== IMAGETYPE_JPEG || max($size[0], $size[1]) > PHOTO_MAX_SIDE || $file['size'] > PHOTO_MAX_BYTES) {
        return '사진 파일을 확인해 주세요.';
    }
    if (photoBytes($pdo, $storeId) + $file['size'] > PHOTO_STORE_BYTES) return '사진 저장 공간이 가득 찼습니다. 오래된 사진을 지워 주세요.';

    $id = bin2hex(random_bytes(16));
    $path = photoPath(['id' => $id]);
    if (!move_uploaded_file($file['tmp_name'], $path)) return '사진을 저장하지 못했습니다. 잠시 후 다시 시도해 주세요.';
    try {
        $pdo->prepare('INSERT INTO ss_customer_photos (id, store_id, customer_id, kind, taken_on, note, bytes, uploader_id, uploader_name, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())')->execute([
            $id, $storeId, $customerId, $text('kind'), $text('taken_on'), mb_substr($text('note'), 0, 100), $file['size'], $actor['actor_id'], $actor['actor_name'],
        ]);
    } catch (Throwable $e) {
        unlink($path);
        throw $e;
    }
    return null;
}

function photoBytes(PDO $pdo, string $storeId): int
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(bytes), 0) FROM ss_customer_photos WHERE store_id = ?');
    $stmt->execute([$storeId]);
    return (int)$stmt->fetchColumn();
}

function listPhotos(PDO $pdo, string $storeId, string $customerId): array
{
    $stmt = $pdo->prepare('SELECT * FROM ss_customer_photos WHERE store_id = ? AND customer_id = ? ORDER BY taken_on DESC, created_at');
    $stmt->execute([$storeId, $customerId]);
    return $stmt->fetchAll();
}

function findPhoto(PDO $pdo, string $storeId, string $photoId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM ss_customer_photos WHERE id = ? AND store_id = ?');
    $stmt->execute([$photoId, $storeId]);
    return $stmt->fetch() ?: null;
}

/** 파일까지 완전히 지운다. 파일을 못 지우면 기록을 남겨 다음에 다시 지운다. */
function deletePhotos(PDO $pdo, array $photos): void
{
    foreach ($photos as $photo) {
        $path = photoPath($photo);
        if (!is_file($path) || unlink($path)) {
            $pdo->prepare('DELETE FROM ss_customer_photos WHERE id = ?')->execute([$photo['id']]);
        }
    }
}

/** 삭제된 매장이나 고객의 사진을 정리한다. */
function purgeOrphanPhotos(PDO $pdo): void
{
    try {
        deletePhotos($pdo, $pdo->query('SELECT p.id FROM ss_customer_photos p
            LEFT JOIN ss_stores s ON BINARY s.id = BINARY p.store_id
            LEFT JOIN ss_customers c ON BINARY c.id = BINARY p.customer_id AND c.deleted_at IS NULL
            WHERE s.id IS NULL OR c.id IS NULL LIMIT 500')->fetchAll());
    } catch (Throwable $e) {
        error_log('[customer_photo] 정리 실패: ' . $e->getMessage());
    }
}

/** 가장 최근에 서명한 사진 동의서에서 고객이 고른 항목. 동의서가 없으면 null. */
function photoConsent(PDO $pdo, string $storeId, string $customerId): ?array
{
    $stmt = $pdo->prepare('SELECT id, template_snapshot, checklist_answers, signed_at FROM ss_consent_documents
        WHERE store_id = ? AND customer_id = ? AND deleted_at IS NULL ORDER BY signed_at DESC');
    $stmt->execute([$storeId, $customerId]);
    foreach ($stmt->fetchAll() as $document) {
        $snapshot = json_decode($document['template_snapshot'] ?? '', true) ?: [];
        if (!str_contains($snapshot['title'] ?? '', '사진')) continue;
        $answers = json_decode($document['checklist_answers'] ?? '', true) ?: [];
        $picked = array_filter($answers, fn($key) => is_int($key), ARRAY_FILTER_USE_KEY);
        return ['id' => $document['id'], 'signed_at' => $document['signed_at'], 'picked' => array_merge([], ...array_values(array_filter($picked, 'is_array')))];
    }
    return null;
}
