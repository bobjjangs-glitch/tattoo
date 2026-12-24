<?php
/**
 * treatment-record.php
 * 문신행위 기록지 작성. 서명된 동의서에서 시작한다.
 * corrects_id가 있으면 기존 기록을 불러와 정정본을 새로 만든다. (원본은 그대로 남는다)
 */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/staff_auth.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/api/utils/Uuid.php';
require_once __DIR__ . '/api/utils/Crypto.php';
require_once __DIR__ . '/includes/plan_guard.php';
require_once __DIR__ . '/includes/treatment_record.php';

$pdo = getDbConnection();
$param = fn(string $key): string => is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
$storeId = $param('id');
$correctsId = $param('corrects_id');

$actor = requireStoreAccess($pdo, $storeId);

$stmt = $pdo->prepare('SELECT * FROM ss_stores WHERE id = ?');
$stmt->execute([$storeId]);
$store = $stmt->fetch();
enforcePlanAccess($pdo, $store);

$original = null;
if ($correctsId !== '') {
    $original = findTreatmentRecord($pdo, $storeId, $correctsId);
    if (!$original) {
        http_response_code(404);
        die('기록지를 찾을 수 없습니다.');
    }
    if ($newId = findTreatmentCorrectionId($pdo, $storeId, $correctsId)) {
        header('Location: treatment-record-view.php?id=' . urlencode($storeId) . '&record_id=' . urlencode($newId));
        exit;
    }
}

$stmt = $pdo->prepare(
    'SELECT id, customer_id, DATE(COALESCE(signed_at, created_at)) AS signed_on, CURDATE() AS today
     FROM ss_consent_documents WHERE id = ? AND store_id = ?' . ($original ? '' : ' AND deleted_at IS NULL')
);
$stmt->execute([$original['consent_document_id'] ?? $param('document_id'), $storeId]);
$document = $stmt->fetch();
if (!$document) {
    http_response_code(404);
    die('서명된 동의서를 찾을 수 없습니다.');
}
$signedOn = $document['signed_on'];
$today = $document['today']; // 서명일과 같은 DB 시간대를 쓴다

$customerName = $original['customer_name'] ?? null;
if ($customerName === null) {
    $stmt = $pdo->prepare('SELECT name FROM ss_customers WHERE id = ? AND store_id = ? AND deleted_at IS NULL');
    $stmt->execute([$document['customer_id'], $storeId]);
    $customerName = $stmt->fetchColumn();
    if ($customerName === false) {
        http_response_code(404);
        die('고객 정보를 찾을 수 없습니다.');
    }
}

$_SESSION['csrf_token'] = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(32));
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$form, $errors] = validateTreatmentRecord($_POST, $signedOn, $today);
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        $errors = ['화면이 만료되었습니다. 다시 저장해주세요.'];
    }
    if (!$errors) {
        try {
            $recordId = Uuid::v4();
            $pdo->prepare(
                'INSERT INTO ss_treatment_records
                    (id, store_id, customer_id, consent_document_id, corrects_id, customer_name,
                     practitioner_name, practitioner_license, treated_on, treatment_type, body_area,
                     health_encrypted, products, created_by_type, created_by_id, created_by_name, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
            )->execute([
                $recordId, $storeId, $document['customer_id'], $document['id'], $original['id'] ?? null,
                $customerName,
                $form['practitioner_name'], $form['practitioner_license'] ?: null, $form['treated_on'],
                $form['treatment_type'], $form['body_area'], Crypto::encrypt($form['health']),
                json_encode($form['products'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                $actor['actor_type'], $actor['actor_id'], $actor['actor_name'],
            ]);
            logAccess($pdo, $storeId, $actor, $original ? 'correct_treatment_record' : 'create_treatment_record', 'treatment_record', $recordId);
            header('Location: treatment-record-view.php?id=' . urlencode($storeId) . '&record_id=' . urlencode($recordId) . '&saved=1');
            exit;
        } catch (Throwable $e) {
            error_log('[treatment record] ' . $e->getMessage());
            $errors[] = '저장 중 오류가 발생했습니다. 이미 정정된 기록인지 확인하고 다시 시도해주세요.';
        }
    }
} elseif ($original) {
    $form = $original;
    $form['health'] = Crypto::decrypt($original['health_encrypted']);
    $form['products'] = json_decode($original['products'], true);
} else {
    $form = ['practitioner_name' => $actor['actor_name'], 'treated_on' => $today];
}

$e = fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES);
$backUrl = 'consent-history.php?id=' . urlencode($storeId) . '&customer_id=' . urlencode($document['customer_id']);
$renderProduct = function ($index, array $product) use ($e): void { ?>
    <fieldset class="treatment-product">
        <?php foreach (TREATMENT_PRODUCT_FIELDS as $key => $field): ?>
            <label><?= $e($field['label']) ?><?= $field['required'] ? ' *' : '' ?>
                <input type="text" name="products[<?= $index ?>][<?= $key ?>]" value="<?= $e($product[$key] ?? '') ?>" maxlength="100">
            </label>
        <?php endforeach; ?>
        <button type="button" class="btn-remove-row" onclick="this.parentNode.remove()">삭제</button>
    </fieldset>
<?php };

$pageTitle = $original ? '기록지 정정' : '기록지 작성';
require_once __DIR__ . '/includes/flow_head.php';
?>
<div class="consent-flow-page">
    <div class="consent-flow-topbar">
        <a href="<?= $e($backUrl) ?>" class="btn-back">‹ 위로</a>
    </div>
    <div class="consent-flow-body">
        <h1 class="consent-flow-title"><?= $e($pageTitle) ?></h1>
        <p class="consent-flow-subtitle"><?= $e($customerName) ?>님 · 동의서 서명일 <?= $e($signedOn) ?></p>

        <?php if ($errors): ?>
            <div class="alert-error" role="alert"><?= implode('<br>', array_map($e, $errors)) ?></div>
        <?php endif; ?>
        <div class="alert-warning"><?= $original ? '정정본을 새로 저장합니다. 원본도 함께 보관됩니다.' : '저장한 기록은 수정하거나 삭제할 수 없습니다. 틀린 내용은 정정본으로 바로잡습니다.' ?></div>

        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_token']) ?>">
            <div class="form-group">
                <label for="treated_on">시술일 *</label>
                <input type="date" id="treated_on" name="treated_on" value="<?= $e($form['treated_on']) ?>" min="<?= $e($signedOn) ?>" max="<?= $e($today) ?>" required>
            </div>
            <div class="form-group">
                <label for="practitioner_name">시술자 이름 *</label>
                <input type="text" id="practitioner_name" name="practitioner_name" value="<?= $e($form['practitioner_name']) ?>" maxlength="50" required>
            </div>
            <div class="form-group">
                <label for="practitioner_license">면허번호 (있는 경우)</label>
                <input type="text" id="practitioner_license" name="practitioner_license" value="<?= $e($form['practitioner_license'] ?? '') ?>" maxlength="50">
            </div>
            <div class="form-group">
                <label for="treatment_type">문신 종류 *</label>
                <select id="treatment_type" name="treatment_type" required>
                    <option value="">선택</option>
                    <?php foreach (TREATMENT_TYPES as $type): ?>
                        <option <?= ($form['treatment_type'] ?? '') === $type ? 'selected' : '' ?>><?= $e($type) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="body_area">시술 부위와 범위 *</label>
                <input type="text" id="body_area" name="body_area" value="<?= $e($form['body_area'] ?? '') ?>" maxlength="200" placeholder="예: 왼쪽 팔 안쪽, 가로 5cm 세로 8cm" required>
            </div>
            <div class="form-group">
                <label for="health">고객 건강 상태 *</label>
                <textarea id="health" name="health" rows="3" maxlength="1000" placeholder="알레르기, 복용 약, 피부 질환 등. 없으면 '특이사항 없음'" required><?= $e($form['health'] ?? '') ?></textarea>
            </div>

            <h2 class="field-label">사용 제품 *</h2>
            <div id="products">
                <?php foreach (array_values(($form['products'] ?? []) ?: [[]]) as $i => $product) $renderProduct($i, $product); ?>
            </div>
            <template id="productTemplate"><?php $renderProduct('__INDEX__', []); ?></template>
            <button type="button" class="btn-mini" onclick="addProduct()">+ 제품 추가</button>

            <button type="submit" class="btn-primary btn-full"><?= $original ? '정정본 저장' : '기록지 저장' ?></button>
        </form>
    </div>
</div>
<script>
let nextProduct = document.querySelectorAll('#products .treatment-product').length;
function addProduct() {
    const html = document.getElementById('productTemplate').innerHTML.replaceAll('__INDEX__', nextProduct++);
    const list = document.getElementById('products');
    list.insertAdjacentHTML('beforeend', html);
    list.lastElementChild.querySelector('input').focus();
}
</script>
<?php require_once __DIR__ . '/includes/flow_foot.php'; ?>
