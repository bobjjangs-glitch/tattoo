<?php
/** 양식 미리보기. template_id(매장 양식) 또는 preset(기본 양식) 중 하나를 받는다. 저장하지 않는다. */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/staff_auth.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/consent_form.php';

$storeId = (string)($_GET['id'] ?? '');
$pdo = getDbConnection();
$actor = requireStoreAccess($pdo, $storeId);
requireAdminRole($actor, $storeId);

$presets = require __DIR__ . '/includes/consent_presets.php';
$presetKey = (string)($_GET['preset'] ?? '');
$template = $presets[$presetKey] ?? null;
if (!$template) {
    $stmt = $pdo->prepare('SELECT * FROM ss_consent_templates WHERE id = ? AND store_id = ?');
    $stmt->execute([(string)($_GET['template_id'] ?? ''), $storeId]);
    $template = $stmt->fetch();
}
if (!$template) {
    http_response_code(404);
    exit('동의서 양식을 찾을 수 없습니다.');
}
$stmt = $pdo->prepare('SELECT name FROM ss_stores WHERE id = ?');
$stmt->execute([$storeId]);

$pageTitle = $template['title'] . ' 미리보기';
require __DIR__ . '/includes/consent_page_head.php';
?>
<div class="cf-page">
  <nav class="cf-bar">
    <a class="cf-plain" href="consent.php?id=<?= ch(urlencode($storeId)) ?>">동의서 관리로</a>
    <div class="cf-bar-actions">
      <button type="button" onclick="print()">인쇄</button>
      <?php if (isset($presets[$presetKey])): ?>
      <form method="post" action="consent.php?id=<?= ch(urlencode($storeId)) ?>">
        <input type="hidden" name="action" value="add_preset"><input type="hidden" name="preset" value="<?= ch($presetKey) ?>">
        <button type="submit">우리 매장에 추가</button>
      </form>
      <?php endif; ?>
    </div>
  </nav>
  <form class="cf-form" data-preview>
    <?php renderConsentForm($template, ['매장' => $stmt->fetchColumn(), '작성일' => date('Y년 n월 j일'), '고객' => '홍길동', '연락처' => '010-****-0000']); ?>
    <div class="cf-submit no-print"><div><p role="status"></p><button type="submit">서명하고 제출</button></div></div>
  </form>
  <script src="<?= consentAsset('js/consent-form.js') ?>"></script>
</div>
</body>
</html>
