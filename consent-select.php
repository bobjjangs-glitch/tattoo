<?php
/**
 * consent-select.php
 * 고객관리 > 동의서 작성 > 템플릿 선택 화면
 */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/staff_auth.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/plan_guard.php';
require_once __DIR__ . '/api/utils/Uuid.php';
require_once __DIR__ . '/includes/consent_form.php';
require_once __DIR__ . '/includes/consent_link.php';

$pdo  = getDbConnection();

$storeId    = $_GET['id'] ?? '';
$customerId = $_GET['customer_id'] ?? '';

if ($storeId === '' || $customerId === '') {
    http_response_code(400);
    die('필수 파라미터(id, customer_id)가 없습니다.');
}

$actor = requireStoreAccess($pdo, $storeId);

$stmt = $pdo->prepare("SELECT * FROM ss_stores WHERE id = ? LIMIT 1");
$stmt->execute([$storeId]);
$store = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$store) {
    http_response_code(404);
    die('매장 정보를 찾을 수 없습니다.');
}

enforcePlanAccess($pdo, $store);

$stmt = $pdo->prepare("SELECT * FROM ss_customers WHERE id = ? AND store_id = ? AND deleted_at IS NULL LIMIT 1");
$stmt->execute([$customerId, $storeId]);
$customer = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$customer) {
    http_response_code(404);
    die('고객 정보를 찾을 수 없습니다.');
}

$stmt = $pdo->prepare("
    SELECT id, title, industry, version
    FROM ss_consent_templates
    WHERE store_id = ? AND is_active = 1
    ORDER BY created_at ASC
");
$stmt->execute([$storeId]);
$templates = $stmt->fetchAll(PDO::FETCH_ASSOC);

ensureConsentLinkSchema($pdo);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titles = array_column($templates, 'title', 'id');
    $templateId = $_POST['template_id'] ?? '';
    if (($_POST['action'] ?? '') === 'create_link' && is_string($templateId) && isset($titles[$templateId]) && consentPhoneLast4($customer['phone_masked']) !== '') {
        $_SESSION['new_consent_link'] = [
            'customer_id' => $customerId, 'title' => $titles[$templateId],
            'url' => createConsentLink($pdo, $storeId, $customerId, $templateId, $actor),
        ];
        logAccess($pdo, $storeId, $actor, 'create_consent_link', 'customer', $customerId, $titles[$templateId]);
    } elseif (($_POST['action'] ?? '') === 'cancel_link') {
        $pdo->prepare('UPDATE ss_consent_links SET canceled_at = NOW() WHERE id = ? AND store_id = ? AND customer_id = ? AND canceled_at IS NULL')
            ->execute([$_POST['link_id'] ?? '', $storeId, $customerId]);
        logAccess($pdo, $storeId, $actor, 'cancel_consent_link', 'customer', $customerId);
    }
    header('Location: consent-select.php?' . http_build_query(['id' => $storeId, 'customer_id' => $customerId]));
    exit;
}
$newLink = $_SESSION['new_consent_link'] ?? null;
unset($_SESSION['new_consent_link']);
if (($newLink['customer_id'] ?? '') !== $customerId) $newLink = null;
$links = listConsentLinks($pdo, $storeId, $customerId);

logAccess($pdo, $storeId, $actor, 'view_consent_select', 'customer', $customerId);

function industryBadge($industry) {
    $map = [
        'tattoo'   => '타투',
        'common'   => '공통',
        'perm'     => '반영구',
        'piercing' => '피어싱',
    ];
    return $map[$industry] ?? $industry;
}

$pageTitle = '동의서 작성';
require_once __DIR__ . '/includes/flow_head.php';
?>
<link rel="stylesheet" href="<?= consentAsset('css/consent-form.css') ?>">
<div class="consent-flow-page">
    <div class="consent-flow-topbar">
        <a href="store.php?id=<?= urlencode($storeId) ?>" class="btn-back">‹ 위로</a>
        <div class="consent-flow-topbar-right">
            <button type="button" class="btn-info"
                onclick="alert('작성 중인 동의서는 저장되지 않으며, 서명 완료 후에만 고객 기록에 남습니다.')">
                🔒 정보
            </button>
            <a href="store.php?id=<?= urlencode($storeId) ?>" class="btn-exit">↪ 나가기</a>
        </div>
    </div>

    <div class="consent-flow-body">
        <h1 class="consent-flow-title">동의서 작성</h1>
        <p class="consent-flow-subtitle"><?= ch($customer['name']) ?>님이 작성할 동의서를 골라 주세요</p>

        <?php if ($newLink): ?>
        <section class="cl-new">
            <h2>링크를 만들었습니다</h2>
            <p>이 주소는 지금만 볼 수 있습니다. 복사해서 고객에게 카톡이나 문자로 보내 주세요. <?= CONSENT_LINK_HOURS ?>시간 동안 쓸 수 있고, 고객이 휴대폰 번호 뒤 4자리를 입력하면 열립니다.</p>
            <textarea id="linkMessage" readonly rows="4" aria-label="고객에게 보낼 문구"><?= ch("[{$store['name']}] {$newLink['title']}입니다. " . CONSENT_LINK_HOURS . "시간 안에 아래 주소에서 작성해 주세요.\n{$newLink['url']}") ?></textarea>
            <div><button type="button" id="copyLink" class="cl-main">문구와 주소 복사</button><button type="button" id="shareLink" hidden>공유하기</button></div>
        </section>
        <?php endif; ?>

        <?php if (empty($templates)): ?>
            <div class="alert alert-error">
                등록된 동의서 템플릿이 없습니다. 먼저 [동의서 관리]에서 템플릿을 생성해주세요.
            </div>
        <?php else: ?>
            <div class="consent-select-list">
                <?php foreach ($templates as $tpl): ?>
                    <div class="consent-select-card cl-card">
                        <span class="consent-select-title">
                            <?= htmlspecialchars($tpl['title']) ?>
                            <span class="badge badge-industry"><?= htmlspecialchars(industryBadge($tpl['industry'])) ?></span>
                        </span>
                        <form method="post">
                            <input type="hidden" name="action" value="create_link">
                            <input type="hidden" name="template_id" value="<?= htmlspecialchars($tpl['id']) ?>">
                            <button type="submit">링크 만들기</button>
                        </form>
                        <a class="cl-main" href="consent-sign.php?id=<?= urlencode($storeId) ?>&customer_id=<?= urlencode($customerId) ?>&template_id=<?= urlencode($tpl['id']) ?>">여기서 서명</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($links): $titles = array_column($templates, 'title', 'id'); ?>
        <section class="cl-list">
            <h2>보낸 링크</h2>
            <?php foreach ($links as $l): ?>
            <div>
                <span><?= ch($titles[$l['template_id']] ?? '삭제된 양식') ?><small><?= date('n월 j일 H:i', strtotime($l['created_at'])) ?>에 만듦<?= $l['is_open'] ? ', ' . date('n월 j일 H:i', strtotime($l['expires_at'])) . '까지' : '' ?></small></span>
                <strong><?= ch($l['state']) ?></strong>
                <?php if ($l['document_id']): ?><a href="consent-document-view.php?<?= ch(http_build_query(['id' => $storeId, 'document_id' => $l['document_id']])) ?>">보기</a><?php endif; ?>
                <?php if ($l['is_open']): ?>
                <form method="post"><input type="hidden" name="action" value="cancel_link"><input type="hidden" name="link_id" value="<?= ch($l['id']) ?>"><button type="submit">링크 닫기</button></form>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </section>
        <?php endif; ?>
    </div>
</div>
<?php if ($newLink): ?>
<script>
(() => {
    const message = document.getElementById('linkMessage'), copy = document.getElementById('copyLink'), share = document.getElementById('shareLink');
    copy.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(message.value); }
        catch { message.select(); document.execCommand('copy'); }
        copy.textContent = '복사했습니다';
    });
    if (navigator.share) {
        share.hidden = false;
        share.addEventListener('click', () => navigator.share({ text: message.value }).catch(() => {}));
    }
})();
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/flow_foot.php'; ?>
