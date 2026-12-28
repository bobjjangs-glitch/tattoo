<?php
/** 고객이 받은 링크로 여는 화면. 로그인 대신 토큰과 연락처 뒤 4자리로 확인한다. */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/staff_auth.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/api/utils/Uuid.php';
require_once __DIR__ . '/includes/plan_guard.php';
require_once __DIR__ . '/includes/consent_form.php';
require_once __DIR__ . '/includes/consent_link.php';

header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');

$pdo = getDbConnection();
$post = fn(string $key) => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
$find = function (string $sql, array $params) use ($pdo): ?array {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch() ?: null;
};

$token = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
$link = $store = $customer = $template = $document = null;
try {
    $link = findConsentLink($pdo, $token);
} catch (Throwable $e) {
    error_log('[consent-link] ' . $e->getMessage());
}
if ($link) {
    $store = $find('SELECT * FROM ss_stores WHERE id = ?', [$link['store_id']]);
    $customer = $find('SELECT id, name, phone_masked FROM ss_customers WHERE id = ? AND store_id = ? AND deleted_at IS NULL', [$link['customer_id'], $link['store_id']]);
}

if ($store) syncStorePlanStatus($pdo, $store);
$view = $store && $customer && !isStorePlanExpired($store) ? 'phone' : 'closed';
$errors = [];
$justSigned = false;

if ($view === 'phone' && $post('last4') !== '') {
    if (checkConsentLinkPhone($pdo, $link, $customer['phone_masked'], $post('last4'))) {
        $view = 'form';
    } else {
        $left = CONSENT_LINK_MAX_TRIES - $link['tries'] - 1;
        if ($left > 0) $errors[] = "번호가 맞지 않습니다. {$left}번 더 입력할 수 있습니다.";
        else $view = 'closed';
    }
}

if ($view === 'form' && !$link['document_id']) {
    $template = $find('SELECT * FROM ss_consent_templates WHERE id = ? AND store_id = ? AND is_active = 1', [$link['template_id'], $link['store_id']]);
    $formVersion = $template ? hash('sha256', serialize($template)) : '';
    if (!$template) {
        $view = 'closed';
    } elseif ($post('signature_data') !== '') {
        [$errors, $answers] = consentReadAnswers($template, $_POST);
        $signature = consentSignaturePng($post('signature_data'));
        if ($signature === null) $errors[] = '서명을 입력해 주세요.';
        if (!hash_equals($formVersion, $post('form_version'))) $errors = ['작성하는 동안 매장에서 동의서 내용을 바꿨습니다. 새 내용을 확인하고 다시 작성해 주세요.'];
        if (!$errors) {
            try {
                $justSigned = signConsentLink($pdo, $link, $template, $answers, $signature) !== null;
                if ($justSigned) {
                    logAccess($pdo, $store['id'], ['actor_type' => $link['creator_type'], 'actor_id' => $link['creator_id'], 'actor_name' => $link['creator_name']],
                        'sign_consent_link', 'customer', $customer['id'], $template['title'] . ' (고객 휴대폰)');
                }
                $link = findConsentLink($pdo, $token);
                if (!$link) $view = 'closed';
            } catch (Throwable $e) {
                error_log('[consent-link] ' . $e->getMessage());
                $errors[] = '저장하지 못했습니다. 잠시 뒤 다시 시도해 주세요.';
            }
        }
    }
}
if ($view === 'form' && $link['document_id']) {
    $document = $find('SELECT * FROM ss_consent_documents WHERE id = ? AND store_id = ? AND deleted_at IS NULL', [$link['document_id'], $link['store_id']]);
    $view = $document ? 'signed' : 'closed';
}
// 닷홈이 오류 코드 화면을 자기 안내로 바꾸므로 닫힌 링크도 200으로 응답한다.

$pageTitle = $view === 'closed' ? '사용할 수 없는 링크' : $store['name'] . ' 동의서';
if ($view === 'signed') {
    $template = json_decode($document['template_snapshot'], true);
    $answers = json_decode($document['checklist_answers'], true);
    $signedAt = strtotime($document['signed_at']);
    $pageTitle = $template['title'] . '_' . $customer['name'] . '_' . date('Ymd', $signedAt);
}
require __DIR__ . '/includes/consent_page_head.php';
?>
<div class="cf-page">
<?php if ($view === 'closed'): ?>
  <main class="cf-done">
    <h1>사용할 수 없는 링크입니다</h1>
    <p>기간이 지났거나 매장에서 닫은 링크입니다.<br>매장에 새 링크를 요청해 주세요.</p>
  </main>

<?php elseif ($view === 'phone'): ?>
  <main class="cf-done">
    <h1><?= ch($store['name']) ?></h1>
    <p>시술 동의서를 작성해 주세요.<br>본인 확인을 위해 매장에 알려준 휴대폰 번호 뒤 4자리를 입력해 주세요.</p>
    <?php if ($errors): ?><div class="cf-alert" role="alert"><?= ch($errors[0]) ?></div><?php endif; ?>
    <form method="post" class="cf-phone">
      <input name="last4" inputmode="numeric" autocomplete="off" pattern="[0-9]{4}" maxlength="4" required autofocus aria-label="휴대폰 번호 뒤 4자리">
      <button type="submit">확인</button>
    </form>
  </main>

<?php elseif ($view === 'signed'): ?>
  <nav class="cf-bar">
    <strong><?= $justSigned ? '서명을 마쳤습니다. 매장에 전달됐어요.' : '이미 서명한 동의서입니다.' ?></strong>
    <button type="button" onclick="print()">PDF 저장·인쇄</button>
  </nav>
  <p class="cf-tip no-print">이 링크로 <?= date('n월 j일 H:i', strtotime($link['expires_at'])) ?>까지 다시 볼 수 있습니다. 카카오톡에서 저장이 안 되면 링크를 크롬이나 사파리에서 열어 주세요.</p>
  <?php renderConsentForm($template,
      ['매장' => $store['name'], '서명일시' => date('Y년 n월 j일 H:i', $signedAt), '고객' => $customer['name'], '연락처' => $customer['phone_masked']],
      $answers, consentSignatureData($document['signature_image_url'])); ?>
  <div class="cf-proof">문서 번호 <?= ch($document['id']) ?><br>검증값(SHA-256) <?= ch($answers['_hash'] ?? '') ?></div>

<?php else: ?>
  <?php if ($errors): ?><div class="cf-alert" role="alert"><?= implode('<br>', array_map('ch', $errors)) ?></div><?php endif; ?>
  <form method="post" class="cf-form">
    <input type="hidden" name="last4" value="<?= ch($post('last4')) ?>">
    <input type="hidden" name="form_version" value="<?= $formVersion ?>">
    <?php renderConsentForm($template, ['매장' => $store['name'], '작성일' => date('Y년 n월 j일'), '고객' => $customer['name'], '연락처' => $customer['phone_masked']]); ?>
    <div class="cf-submit"><div><p role="status"></p><button type="submit">서명하고 제출</button></div></div>
  </form>
  <script src="<?= consentAsset('js/consent-form.js') ?>"></script>
<?php endif; ?>
</div>
</body>
</html>
