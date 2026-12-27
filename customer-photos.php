<?php
/** 고객 한 명의 시술 전후 사진: 올리기, 비교, 삭제 */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/staff_auth.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/plan_guard.php';
require_once __DIR__ . '/includes/consent_form.php';
require_once __DIR__ . '/includes/customer_photo.php';

$pdo = getDbConnection();
$storeId = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$customerId = is_string($_GET['customer_id'] ?? null) ? $_GET['customer_id'] : '';
$actor = requireStoreAccess($pdo, $storeId);
$store = ['id' => $storeId];
enforcePlanAccess($pdo, $store);

$stmt = $pdo->prepare('SELECT id, name, phone_masked FROM ss_customers WHERE id = ? AND store_id = ? AND deleted_at IS NULL');
$stmt->execute([$customerId, $storeId]);
$customer = $stmt->fetch();
if (!$customer) { header('Location: store.php?id=' . urlencode($storeId)); exit; }

ensurePhotoSchema($pdo);
$canDelete = fn(array $photo): bool => in_array($actor['role'], ['owner', 'admin'], true) || $photo['uploader_id'] === $actor['actor_id'];
$self = 'customer-photos.php?id=' . urlencode($storeId) . '&customer_id=' . urlencode($customerId);

$_SESSION['csrf_token'] = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $valid = is_string($_POST['csrf_token'] ?? null) && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
    if (($_POST['action'] ?? '') === 'delete') {
        $photo = $valid && is_string($_POST['photo_id'] ?? null) ? findPhoto($pdo, $storeId, $_POST['photo_id']) : null;
        if ($photo && $photo['customer_id'] === $customerId && $canDelete($photo)) {
            deletePhotos($pdo, [$photo]);
            logAccess($pdo, $storeId, $actor, 'delete_photo', 'customer', $customerId);
        }
        header('Location: ' . $self);
        exit;
    }
    $error = $valid ? savePhoto($pdo, $storeId, $customerId, $actor, $_POST, $_FILES['photo'] ?? null) : '화면이 만료되었습니다. 새로고침한 뒤 다시 시도해 주세요.';
    if (!$error) logAccess($pdo, $storeId, $actor, 'add_photo', 'customer', $customerId);
    header('Content-Type: application/json');
    exit(json_encode(['error' => $error], JSON_UNESCAPED_UNICODE));
}

$photos = listPhotos($pdo, $storeId, $customerId);
$consent = photoConsent($pdo, $storeId, $customerId);
$byDate = [];
foreach ($photos as $photo) $byDate[$photo['taken_on']][$photo['kind']][] = $photo;
$src = fn(array $photo): string => ch('customer-photo.php?id=' . urlencode($storeId) . '&photo=' . $photo['id']);
$ofKind = fn(string $kind): array => array_values(array_filter($photos, fn($p) => $p['kind'] === $kind));
// 처음에는 가장 최근 시술 후 사진과 같은 날(없으면 가장 오래된) 시술 전 사진을 견준다
$after = $ofKind('after')[0] ?? null;
$befores = $ofKind('before');
$before = $after ? ($byDate[$after['taken_on']]['before'][0] ?? end($befores) ?: null) : null;
$usedMb = photoBytes($pdo, $storeId) / 1048576;
logAccess($pdo, $storeId, $actor, 'view_photos', 'customer', $customerId);

$pageTitle = $customer['name'] . '님 시술 사진';
require __DIR__ . '/includes/consent_page_head.php';
?>
<link rel="stylesheet" href="<?= consentAsset('css/customer-photos.css') ?>">
<main class="ph-page">
  <div class="cf-bar"><a class="cf-plain" href="store.php?id=<?= urlencode($storeId) ?>">‹ 고객 목록</a></div>
  <header class="ph-head">
    <h1><?= ch($customer['name']) ?>님 시술 사진</h1>
    <p><?= ch($customer['phone_masked']) ?> · <?= count($photos) ?>장</p>
  </header>

  <?php $select = 'consent-select.php?id=' . urlencode($storeId) . '&customer_id=' . urlencode($customerId); ?>
  <?php if ($consent): ?>
    <p class="ph-consent"><b>사진 동의서 서명함</b> (<?= ch(substr($consent['signed_at'], 0, 10)) ?>)<br>
      <?= $consent['picked'] ? '고객이 고른 항목: ' . ch(implode(', ', $consent['picked'])) : '고객이 활용할 곳을 고르지 않았습니다. 홍보에 쓰지 마세요.' ?>
      <a href="consent-document-view.php?id=<?= urlencode($storeId) ?>&document_id=<?= urlencode($consent['id']) ?>">동의서 보기</a></p>
  <?php else: ?>
    <p class="ph-consent ph-warn"><b>사진 동의서가 없습니다.</b><br>찍기 전에 동의를 먼저 받아 주세요. <a href="<?= ch($select) ?>">동의서 받기</a></p>
  <?php endif; ?>

  <?php if ($before && $after): ?>
  <section class="ph-compare" aria-label="전후 비교">
    <div class="ph-stage">
      <img id="cmpAfter" src="<?= $src($after) ?>" alt="시술 후">
      <img id="cmpBefore" src="<?= $src($before) ?>" alt="시술 전">
      <i></i><span>전</span><span>후</span>
      <input type="range" min="0" max="100" value="50" aria-label="전후 비교 위치">
    </div>
    <p>가운데 선을 좌우로 움직이세요. 아래 사진을 누르면 비교할 사진이 바뀝니다.</p>
  </section>
  <?php endif; ?>

  <form class="ph-form" id="photoForm">
    <input type="hidden" name="csrf_token" value="<?= ch($_SESSION['csrf_token']) ?>">
    <fieldset>
      <legend>사진 올리기</legend>
      <?php foreach (PHOTO_KINDS as $kind => $label): ?>
        <label class="ph-kind"><input type="radio" name="kind" value="<?= $kind ?>" <?= $kind === 'before' ? 'checked' : '' ?>><span><?= $label ?></span></label>
      <?php endforeach; ?>
    </fieldset>
    <label>촬영일<input type="date" name="taken_on" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></label>
    <label>메모 (선택)<input type="text" name="note" maxlength="100" placeholder="예) 왼팔 레터링, 1차"></label>
    <label class="ph-pick">사진 고르기<input type="file" accept="image/jpeg,image/png,image/webp" multiple></label>
    <p id="photoStatus" role="status">고르면 바로 올라갑니다. 매장 전체 <?= number_format($usedMb, 1) ?> / <?= PHOTO_STORE_BYTES / 1048576 ?>MB 사용</p>
  </form>

  <?php foreach ($byDate as $date => $kinds): ?>
  <section class="ph-day">
    <h2><?= date('Y. n. j.', strtotime($date)) ?></h2>
    <div class="ph-cols">
      <?php foreach (PHOTO_KINDS as $kind => $label): ?>
      <div>
        <h3><?= $label ?></h3>
        <?php foreach ($kinds[$kind] ?? [] as $photo): ?>
          <figure>
            <button type="button" data-kind="<?= $kind ?>" data-src="<?= $src($photo) ?>" aria-label="<?= $label ?> 사진 비교하기"><img src="<?= $src($photo) ?>" alt="<?= ch($photo['note'] ?: $label) ?>" loading="lazy"></button>
            <figcaption><span><?= ch($photo['note']) ?></span>
              <?php if ($canDelete($photo)): ?>
              <form method="post" onsubmit="return confirm('이 사진을 지울까요? 되돌릴 수 없습니다.')">
                <input type="hidden" name="csrf_token" value="<?= ch($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="photo_id" value="<?= $photo['id'] ?>">
                <button name="action" value="delete">삭제</button>
              </form>
              <?php endif; ?></figcaption>
          </figure>
        <?php endforeach; ?>
        <?php if (empty($kinds[$kind])): ?><p class="ph-none">사진 없음</p><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endforeach; ?>
  <?php if (!$photos): ?><p class="ph-empty">아직 사진이 없습니다. 시술 전 사진부터 올려 보세요.</p><?php endif; ?>
</main>
<script>const PHOTO_MAX_SIDE = <?= PHOTO_MAX_SIDE ?>;</script>
<script src="<?= consentAsset('js/customer-photos.js') ?>"></script>
</body>
</html>
