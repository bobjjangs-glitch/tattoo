<?php
/**
 * treatment-record-view.php
 * 문신행위 기록지 1건 조회와 인쇄(PDF 저장)
 */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/staff_auth.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/api/utils/Crypto.php';
require_once __DIR__ . '/includes/treatment_record.php';

$pdo = getDbConnection();
$param = fn(string $key): string => is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
$storeId = $param('id');

$actor = requireStoreAccess($pdo, $storeId);

$record = findTreatmentRecord($pdo, $storeId, $param('record_id'));
if (!$record) {
    http_response_code(404);
    die('기록지를 찾을 수 없습니다.');
}
$correctionId = findTreatmentCorrectionId($pdo, $storeId, $record['id']);

$stmt = $pdo->prepare('SELECT name FROM ss_stores WHERE id = ?');
$stmt->execute([$storeId]);
$storeName = $stmt->fetchColumn();

logAccess($pdo, $storeId, $actor, 'view_treatment_record', 'treatment_record', $record['id']);

$e = fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES);
$recordUrl = fn(string $id): string => $e('treatment-record-view.php?id=' . urlencode($storeId) . '&record_id=' . urlencode($id));

$pageTitle = '문신행위 기록지';
$pageStyles = ['treatment.css'];
require_once __DIR__ . '/includes/flow_head.php';
?>
<div class="consent-flow-page">
    <div class="consent-flow-topbar no-print">
        <a href="<?= $e('consent-history.php?id=' . urlencode($storeId) . '&customer_id=' . urlencode($record['customer_id'])) ?>" class="btn-back">‹ 위로</a>
        <div class="consent-flow-topbar-right">
            <?php if (!$correctionId): ?>
                <a href="<?= $e('treatment-record.php?id=' . urlencode($storeId) . '&corrects_id=' . urlencode($record['id'])) ?>" class="btn-info">정정하기</a>
            <?php endif; ?>
            <button type="button" class="btn-info" onclick="window.print()">인쇄 · PDF 저장</button>
        </div>
    </div>
    <div class="consent-flow-body">
        <?php if (isset($_GET['saved'])): ?>
            <div class="record-saved no-print" role="status">
                <svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="13" pathLength="1"/><path d="M10 16.5l4.5 4.5L22.5 12" pathLength="1"/></svg>
                기록지를 저장했습니다.
            </div>
            <script>history.replaceState(null, '', location.href.replace('&saved=1', ''));</script>
        <?php endif; ?>
        <?php if ($correctionId): ?>
            <div class="alert-warning">정정된 이전 기록입니다. <a href="<?= $recordUrl($correctionId) ?>"><u>정정본 보기</u></a></div>
        <?php elseif ($record['corrects_id']): ?>
            <div class="alert-warning">이전 기록을 정정한 기록입니다. <a href="<?= $recordUrl($record['corrects_id']) ?>"><u>원본 보기</u></a></div>
        <?php endif; ?>

        <h1 class="consent-flow-title">문신행위 기록지</h1>
        <p class="consent-flow-subtitle"><?= $e($storeName) ?></p>

        <section class="record-card">
            <dl class="record-detail">
                <?php foreach ([
                    '고객'      => $record['customer_name'],
                    '시술일'    => $record['treated_on'],
                    '시술자'    => $record['practitioner_name'],
                    '면허번호'  => $record['practitioner_license'] ?: '-',
                    '문신 종류' => $record['treatment_type'],
                    '시술 부위' => $record['body_area'],
                    '건강 상태' => Crypto::decrypt($record['health_encrypted']),
                    '작성'      => $record['created_by_name'] . ' · ' . $record['created_at'],
                    '기록 번호' => $record['id'],
                ] as $label => $value): ?>
                    <dt><?= $e($label) ?></dt><dd><?= nl2br($e($value)) ?></dd>
                <?php endforeach; ?>
            </dl>
        </section>

        <section class="record-card">
            <div class="record-card-head"><h2>사용 제품</h2></div>
            <div class="record-scroll" tabindex="0" role="region" aria-label="사용 제품 표">
            <table>
                <thead><tr><?php foreach (TREATMENT_PRODUCT_FIELDS as $field): ?><th scope="col"><?= $e($field['label']) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                    <?php foreach (json_decode($record['products'], true) as $product): ?>
                        <tr><?php foreach (TREATMENT_PRODUCT_FIELDS as $key => $field): ?><td><?= $e(($product[$key] ?? '') ?: '-') ?></td><?php endforeach; ?></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </section>
    </div>
</div>
<?php require_once __DIR__ . '/includes/flow_foot.php'; ?>
