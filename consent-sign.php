<?php
/** 고객이 동의서를 읽고 서명하는 화면. id 파라미터는 매장 ID다. */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/staff_auth.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/api/utils/Uuid.php';
require_once __DIR__ . '/includes/consent_form.php';

$param = fn(string $key) => is_string($v = $_POST[$key] ?? $_GET[$key] ?? '') ? $v : '';
$storeId = $param('id');
$templateId = $param('template_id');
$customerId = $param('customer_id');
if ($storeId === '' || $templateId === '' || $customerId === '') {
    http_response_code(400);
    exit('필수 파라미터(id, template_id, customer_id)가 없습니다.');
}

$pdo = getDbConnection();
$actor = requireStoreAccess($pdo, $storeId);

$find = function (string $sql, array $params, string $message) use ($pdo): array {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    if (!$row) {
        http_response_code(404);
        exit($message);
    }
    return $row;
};
$template = $find('SELECT * FROM ss_consent_templates WHERE id = ? AND store_id = ? AND is_active = 1', [$templateId, $storeId], '동의서 양식을 찾을 수 없습니다.');
$store = $find('SELECT id, name FROM ss_stores WHERE id = ?', [$storeId], '매장을 찾을 수 없습니다.');
$customer = $find('SELECT id, name, phone_masked FROM ss_customers WHERE id = ? AND store_id = ? AND deleted_at IS NULL', [$customerId, $storeId], '고객 정보를 찾을 수 없습니다.');

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$errors, $answers] = consentReadAnswers($template, $_POST);
    $signature = consentSignaturePng($_POST['signature_data'] ?? null);
    if ($signature === null) $errors[] = '서명을 입력해 주세요.';

    if (!$errors) {
        $dir = __DIR__ . '/uploads/signatures/';
        $file = bin2hex(random_bytes(16)) . '.png';
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $saved = file_put_contents($dir . $file, $signature) === strlen($signature);
        try {
            if (!$saved) throw new RuntimeException('서명 파일 저장 실패');
            $answers['_hash'] = consentHash($template, $answers, $signature);
            $documentId = Uuid::v4();
            $pdo->prepare('INSERT INTO ss_consent_documents
                (id, store_id, customer_id, template_id, staff_id, template_snapshot, checklist_answers, signature_image_url, signed_at, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())')->execute([
                $documentId, $storeId, $customerId, $templateId,
                $actor['actor_type'] === 'staff' ? $actor['actor_id'] : null,
                json_encode($template, JSON_UNESCAPED_UNICODE), json_encode($answers, JSON_UNESCAPED_UNICODE),
                '/tattoo/uploads/signatures/' . $file,
            ]);
            logAccess($pdo, $storeId, $actor, 'sign_consent', 'customer', $customerId, $template['title']);
            header('Location: consent-sign.php?' . http_build_query(['id' => $storeId, 'template_id' => $templateId, 'customer_id' => $customerId, 'done' => $documentId]));
            exit;
        } catch (Throwable $e) {
            @unlink($dir . $file);
            error_log('[consent-sign] ' . $e->getMessage());
            $errors[] = '저장하지 못했습니다. 잠시 뒤 다시 시도해 주세요.';
        }
    }
}

$pageTitle = $template['title'];
require __DIR__ . '/includes/consent_page_head.php';
?>
<div class="cf-page">
<?php if ($param('done') !== ''): ?>
  <main class="cf-done">
    <svg viewBox="0 0 72 72" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="36" cy="36" r="32"/><path d="m22 37 10 10 19-21"/></svg>
    <h1>동의서 작성을 마쳤습니다</h1>
    <p><?= ch($customer['name']) ?>님, 감사합니다.<br>화면을 담당자에게 돌려주세요.</p>
    <a href="consent-document-view.php?<?= ch(http_build_query(['id' => $storeId, 'document_id' => $param('done')])) ?>">담당자: 저장된 동의서 보기</a>
  </main>
<?php else: ?>
  <nav class="cf-bar">
    <a class="cf-plain" href="consent-select.php?<?= ch(http_build_query(['id' => $storeId, 'customer_id' => $customerId])) ?>">다른 동의서 고르기</a>
  </nav>
  <?php if ($errors): ?><div class="cf-alert" role="alert"><?= implode('<br>', array_map('ch', $errors)) ?></div><?php endif; ?>
  <form method="post" class="cf-form" action="consent-sign.php">
    <?php foreach (['id' => $storeId, 'template_id' => $templateId, 'customer_id' => $customerId] as $name => $value): ?>
    <input type="hidden" name="<?= $name ?>" value="<?= ch($value) ?>">
    <?php endforeach; ?>
    <?php renderConsentForm($template, ['매장' => $store['name'], '작성일' => date('Y년 n월 j일'), '고객' => $customer['name'], '연락처' => $customer['phone_masked']]); ?>
    <div class="cf-submit"><div><p role="status"></p><button type="submit">서명하고 제출</button></div></div>
  </form>
  <script src="<?= consentAsset('js/consent-form.js') ?>"></script>
<?php endif; ?>
</div>
</body>
</html>
