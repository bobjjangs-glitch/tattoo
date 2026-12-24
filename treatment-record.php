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
    // 저장 요청은 아래에서 중복을 처리한다
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $newId = findTreatmentCorrectionId($pdo, $storeId, $correctsId)) {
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

// 화면을 열 때 기록 번호를 정해 두 번 눌러도 한 건만 저장되게 한다.
$postedId = $_POST['record_id'] ?? '';
$recordId = is_string($postedId) && preg_match('/^[0-9a-f-]{28,36}$/D', $postedId) ? $postedId : Uuid::v4();
$viewUrl = fn(string $id): string => 'treatment-record-view.php?id=' . urlencode($storeId) . '&record_id=' . urlencode($id);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$form, $errors] = validateTreatmentRecord($_POST, $signedOn, $today);
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        $errors = ['form' => '화면이 만료되었습니다. 다시 저장해주세요.'];
    }
    if (!$errors) {
        try {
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
            header('Location: ' . $viewUrl($recordId) . '&saved=1');
            exit;
        } catch (Throwable $e) {
            // 이미 저장됐거나 다른 화면에서 먼저 정정했으면 그 기록으로 보낸다.
            $savedId = findTreatmentRecord($pdo, $storeId, $recordId)['id']
                ?? ($original ? findTreatmentCorrectionId($pdo, $storeId, $original['id']) : null);
            if ($savedId) {
                header('Location: ' . $viewUrl($savedId) . ($savedId === $recordId ? '&saved=1' : ''));
                exit;
            }
            error_log('[treatment record] ' . $e->getMessage());
            $errors['form'] = '저장 중 오류가 발생했습니다. 다시 시도해주세요.';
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

/** 라벨, 입력칸, 오류를 한 묶음으로 출력한다. */
$field = function (string $name, string $label, $value, array $attrs = [], string $tag = 'input') use ($e, $errors): void {
    $id = trim(preg_replace('/\W+/', '_', $name), '_');
    $error = $errors[$name] ?? null;
    $wide = !empty($attrs['wide']);
    unset($attrs['wide']);
    $attrs = ['id' => $id, 'name' => $name] + $attrs + ($error ? ['aria-invalid' => 'true', 'aria-describedby' => $id . '_error'] : []);
    if ($tag === 'input') $attrs += ['type' => 'text', 'value' => $value];
    $html = '';
    foreach ($attrs as $key => $attr) $html .= $attr === true ? " $key" : ' ' . $key . '="' . $e($attr) . '"';
    ?>
    <div class="record-field<?= $wide ? ' is-wide' : '' ?>">
        <label for="<?= $e($id) ?>"><?= $e($label) ?><?= isset($attrs['required']) ? ' *' : '' ?></label>
        <?php if ($tag === 'textarea'): ?>
            <textarea<?= $html ?>><?= $e($value) ?></textarea>
        <?php elseif ($tag === 'select'): ?>
            <select<?= $html ?>>
                <option value="">선택</option>
                <?php foreach (TREATMENT_TYPES as $type): ?><option <?= $value === $type ? 'selected' : '' ?>><?= $e($type) ?></option><?php endforeach; ?>
            </select>
        <?php else: ?>
            <input<?= $html ?>>
        <?php endif; ?>
        <?php if ($error): ?><p class="record-error" id="<?= $e($id) ?>_error"><?= $e($error) ?></p><?php endif; ?>
    </div>
<?php };
$renderProduct = function ($index, array $product) use ($field): void { ?>
    <div class="record-product" role="group" aria-label="사용 제품">
        <div class="record-fields">
            <?php foreach (TREATMENT_PRODUCT_FIELDS as $key => $def) {
                $field("products[$index][$key]", $def['label'], $product[$key] ?? '', ['maxlength' => 100, 'autocomplete' => 'off'] + ($def['required'] ? ['required' => true] : []));
            } ?>
        </div>
        <button type="button" class="record-remove" aria-label="이 제품 삭제">삭제</button>
    </div>
<?php };
$cardHead = function (int $step, string $title) use ($e): void { ?>
    <div class="record-card-head">
        <div class="record-step" aria-hidden="true"><span><?= $step ?></span><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8.5l3.5 3.5L13 5"/></svg></div>
        <h2><?= $e($title) ?></h2>
    </div>
<?php };
$recentProducts = recentTreatmentProducts($pdo, $storeId);

$pageTitle = $original ? '기록지 정정' : '기록지 작성';
$pageStyles = ['treatment.css'];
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
            <div class="alert-error" role="alert"><?= $e($errors['form'] ?? '입력하지 않았거나 잘못된 항목이 있습니다. 표시된 곳을 확인해주세요.') ?></div>
        <?php endif; ?>
        <div class="alert-warning"><?= $original ? '정정본을 새로 저장합니다. 원본도 함께 보관됩니다.' : '저장한 기록은 수정하거나 삭제할 수 없습니다. 틀린 내용은 정정본으로 바로잡습니다.' ?></div>

        <form method="post" id="treatmentForm">
            <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="record_id" value="<?= $e($recordId) ?>">

            <section class="record-card record-enter">
                <?php $cardHead(1, '시술 정보'); ?>
                <div class="record-fields">
                    <?php
                    $field('treated_on', '시술일', $form['treated_on'], ['type' => 'date', 'min' => $signedOn, 'max' => $today, 'required' => true]);
                    $field('treatment_type', '문신 종류', $form['treatment_type'] ?? '', ['required' => true], 'select');
                    $field('practitioner_name', '시술자 이름', $form['practitioner_name'], ['maxlength' => 50, 'required' => true]);
                    $field('practitioner_license', '면허번호 (있는 경우)', $form['practitioner_license'] ?? '', ['maxlength' => 50, 'autocomplete' => 'off']);
                    $field('body_area', '시술 부위와 범위', $form['body_area'] ?? '', ['maxlength' => 200, 'placeholder' => '예: 왼쪽 팔 안쪽, 가로 5cm 세로 8cm', 'required' => true, 'wide' => true]);
                    ?>
                </div>
            </section>

            <section class="record-card record-enter">
                <?php $cardHead(2, '고객 건강 상태'); ?>
                <?php $field('health', '시술 전 확인한 내용', $form['health'] ?? '', ['rows' => 3, 'maxlength' => 1000, 'placeholder' => '알레르기, 복용 약, 피부 질환 등', 'required' => true], 'textarea'); ?>
                <div class="record-chips"><button type="button" class="record-chip" data-health="특이사항 없음">특이사항 없음</button></div>
            </section>

            <section class="record-card record-enter">
                <?php $cardHead(3, '사용 제품'); ?>
                <?php if (isset($errors['products'])): ?><p class="record-error" role="alert"><?= $e($errors['products']) ?></p><?php endif; ?>
                <?php if ($recentProducts): ?>
                    <p class="record-hint" id="recentLabel">최근 사용한 제품을 누르면 자동으로 채워집니다.</p>
                    <div class="record-chips" role="group" aria-labelledby="recentLabel">
                        <?php foreach ($recentProducts as $product): ?>
                            <button type="button" class="record-chip" data-product="<?= $e(json_encode($product, JSON_UNESCAPED_UNICODE)) ?>"><?= $e(implode(' · ', array_filter([$product['name'], $product['color'], $product['lot']]))) ?></button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div id="products"><?php foreach (($form['products'] ?? []) ?: [[]] as $i => $product) $renderProduct($i, $product); ?></div>
                <button type="button" class="record-action" id="addProduct">+ 제품 추가</button>
            </section>

            <div class="record-save">
                <div class="record-progress">
                    <span class="record-progress-text"></span>
                    <div class="record-progress-track" aria-hidden="true"><div class="record-progress-fill"></div></div>
                </div>
                <button type="submit" class="btn-primary"><?= $original ? '정정본 저장' : '기록지 저장' ?></button>
            </div>
        </form>
        <template id="productTemplate"><?php $renderProduct('__INDEX__', []); ?></template>
    </div>
</div>
<script src="/tattoo/assets/js/treatment.js?v=<?= filemtime(__DIR__ . '/assets/js/treatment.js') ?>"></script>
<?php require_once __DIR__ . '/includes/flow_foot.php'; ?>
