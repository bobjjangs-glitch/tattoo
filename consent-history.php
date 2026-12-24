<?php
/**
 * consent-history.php
 * 특정 고객이 서명한 "모든" 동의서 목록을 최신순으로 보여주는 화면
 */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/staff_auth.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/treatment_record.php';

$pdo = getDbConnection();

$storeId    = $_GET['id'] ?? '';
$customerId = $_GET['customer_id'] ?? '';

if ($storeId === '' || $customerId === '') {
    http_response_code(400);
    die('필수 파라미터(id, customer_id)가 없습니다.');
}

$actor = requireStoreAccess($pdo, $storeId);
$canDelete = in_array($actor['role'], ['owner', 'admin'], true);

$stmt = $pdo->prepare('SELECT id, name FROM ss_stores WHERE id = ? LIMIT 1');
$stmt->execute([$storeId]);
$store = $stmt->fetch();
if (!$store) {
    http_response_code(404);
    die('매장을 찾을 수 없습니다.');
}

$stmt = $pdo->prepare('SELECT id, name, phone_masked FROM ss_customers WHERE id = ? AND store_id = ? AND deleted_at IS NULL LIMIT 1');
$stmt->execute([$customerId, $storeId]);
$customer = $stmt->fetch();
if (!$customer) {
    http_response_code(404);
    die('고객 정보를 찾을 수 없습니다.');
}

// 삭제된 동의서(deleted_at IS NOT NULL)는 목록에서 제외
$stmt = $pdo->prepare(
    'SELECT d.id, d.template_snapshot, d.signed_at, d.created_at, d.staff_id, s.name AS staff_name
     FROM ss_consent_documents d
     LEFT JOIN ss_store_staff s
        ON s.id COLLATE utf8mb4_unicode_ci = d.staff_id COLLATE utf8mb4_unicode_ci
     WHERE d.store_id = ? AND d.customer_id = ? AND d.deleted_at IS NULL
     ORDER BY d.signed_at DESC, d.created_at DESC'
);
$stmt->execute([$storeId, $customerId]);
$documents = $stmt->fetchAll();

// 정정된 이전 기록은 빼고 최신본만 보여준다. 이전 기록은 최신본 화면에서 볼 수 있다.
$stmt = $pdo->prepare(
    'SELECT r.id, r.treated_on, r.treatment_type, r.body_area, r.practitioner_name, r.corrects_id
     FROM ss_treatment_records r
     LEFT JOIN ss_treatment_records n ON n.corrects_id = r.id
     WHERE r.store_id = ? AND r.customer_id = ? AND n.id IS NULL
     ORDER BY r.treated_on DESC, r.created_at DESC'
);
$stmt->execute([$storeId, $customerId]);
$records = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT DISTINCT consent_document_id FROM ss_treatment_records WHERE store_id = ? AND customer_id = ?');
$stmt->execute([$storeId, $customerId]);
$recordedIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

// 문신·반영구 동의서에 기록지가 없으면 작성이 필요하다고 표시한다.
$neededCount = 0;
foreach ($documents as &$doc) {
    $doc['snapshot'] = json_decode($doc['template_snapshot'] ?? '{}', true) ?: [];
    $doc['needs_record'] = in_array($doc['snapshot']['industry'] ?? '', TREATMENT_INDUSTRIES, true) && !in_array($doc['id'], $recordedIds, true);
    $neededCount += (int)$doc['needs_record'];
}
unset($doc);

logAccess($pdo, $storeId, $actor, 'view_consent_history', 'customer', $customerId);

$pageTitle = htmlspecialchars($customer['name']) . '님 동의서 내역';
$pageStyles = ['treatment.css'];
require_once __DIR__ . '/includes/flow_head.php';
?>
<div class="consent-flow-page">
    <div class="consent-flow-topbar">
        <a href="store.php?id=<?= urlencode($storeId) ?>" class="btn-back">‹ 위로</a>
        <div class="consent-flow-topbar-right">
            <a href="store.php?id=<?= urlencode($storeId) ?>" class="btn-exit">↪ 나가기</a>
        </div>
    </div>

    <div class="consent-flow-body">
        <h1 class="consent-flow-title"><?= htmlspecialchars($customer['name']) ?>님 동의서 내역</h1>
        <p class="consent-flow-subtitle">
            <?= htmlspecialchars($customer['phone_masked'] ?? '') ?> · 총 <?= count($documents) ?>건 서명
        </p>

        <?php if (isset($_GET['doc_deleted'])): ?>
            <div class="alert-success">동의서가 삭제되었습니다.</div>
        <?php endif; ?>
        <?php if (isset($_GET['doc_delete_error'])): ?>
            <div class="alert-error">동의서를 찾을 수 없거나 삭제 중 오류가 발생했습니다.</div>
        <?php endif; ?>

        <div class="page-header" style="margin:20px 0;">
            <a href="consent-select.php?id=<?= urlencode($storeId) ?>&customer_id=<?= urlencode($customerId) ?>" class="btn-primary" style="width:auto;padding:11px 22px;">+ 새 동의서 작성</a>
        </div>

        <div class="record-section-head">
            <h2>서명된 동의서</h2>
            <?php if ($neededCount): ?><span class="record-badge is-needed">기록지 미작성 <?= $neededCount ?>건</span><?php endif; ?>
        </div>
        <?php if (empty($documents)): ?>
            <div class="record-empty">아직 서명된 동의서가 없습니다.</div>
        <?php else: ?>
            <div class="record-list">
                <?php foreach ($documents as $doc): ?>
                    <?php
                        $title = $doc['snapshot']['title'] ?? '(제목 없음)';
                        $signedAt = $doc['signed_at'] ?? $doc['created_at'];
                        $processedBy = $doc['staff_id'] ? htmlspecialchars($doc['staff_name'] ?? '탈퇴한 직원') : '대표';
                    ?>
                    <article class="record-item">
                        <div class="record-item-main">
                            <h3 class="record-item-title"><?= htmlspecialchars($title) ?><?php if ($doc['needs_record']): ?><span class="record-badge is-needed">기록지 필요</span><?php endif; ?></h3>
                            <p class="record-item-meta"><?= htmlspecialchars(date('Y.m.d H:i', strtotime($signedAt))) ?> 서명 · <?= $processedBy ?></p>
                        </div>
                        <div class="record-item-actions">
                            <a href="treatment-record.php?id=<?= urlencode($storeId) ?>&document_id=<?= urlencode($doc['id']) ?>" class="record-action<?= $doc['needs_record'] ? ' is-main' : '' ?>">기록지 작성</a>
                            <a href="consent-document-view.php?id=<?= urlencode($storeId) ?>&document_id=<?= urlencode($doc['id']) ?>" class="record-action">보기</a>
                            <?php if ($canDelete): ?>
                                <button type="button" class="record-action is-danger"
                                    onclick="openDocDeleteModal('<?= htmlspecialchars($doc['id'], ENT_QUOTES) ?>', <?= htmlspecialchars(json_encode($title), ENT_QUOTES) ?>)">삭제</button>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="record-section-head"><h2>문신행위 기록지 · <?= count($records) ?>건</h2></div>
        <?php if (!$records): ?>
            <div class="record-empty">아직 기록지가 없습니다. 서명된 동의서의 '기록지 작성'을 눌러 시작하세요.</div>
        <?php else: ?>
            <div class="record-list">
                <?php foreach ($records as $record): ?>
                    <article class="record-item">
                        <div class="record-item-main">
                            <h3 class="record-item-title"><?= htmlspecialchars($record['treatment_type'] . ' · ' . $record['body_area']) ?><?php if ($record['corrects_id']): ?><span class="record-badge">정정본</span><?php endif; ?></h3>
                            <p class="record-item-meta"><?= htmlspecialchars($record['treated_on']) ?> 시술 · <?= htmlspecialchars($record['practitioner_name']) ?></p>
                        </div>
                        <div class="record-item-actions">
                            <a href="treatment-record-view.php?id=<?= urlencode($storeId) ?>&record_id=<?= urlencode($record['id']) ?>" class="record-action">보기</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canDelete): ?>
<div class="modal-overlay" id="deleteDocModal" style="display:none;">
  <div class="modal-box">
    <h2 class="modal-title" style="color:var(--danger,#dc3545);">이 동의서를 삭제하시겠습니까?</h2>
    <p id="deleteDocDesc" style="font-size:13px;color:var(--text-sub);margin-bottom:16px;"></p>
    <form method="post" action="consent-document-delete.php">
      <input type="hidden" name="id" value="<?= htmlspecialchars($storeId) ?>">
      <input type="hidden" name="customer_id" value="<?= htmlspecialchars($customerId) ?>">
      <input type="hidden" name="document_id" id="deleteDocId" value="">
      <div class="modal-actions">
        <button type="button" class="btn-secondary" onclick="document.getElementById('deleteDocModal').style.display='none'">취소</button>
        <button type="submit" class="btn-danger-outline" style="flex:1;">삭제 확정</button>
      </div>
    </form>
  </div>
</div>
<script>
function openDocDeleteModal(docId, title) {
    document.getElementById('deleteDocId').value = docId;
    document.getElementById('deleteDocDesc').textContent = '"' + title + '" 서명 기록이 영구적으로 삭제됩니다. 이 작업은 되돌릴 수 없습니다.';
    document.getElementById('deleteDocModal').style.display = 'flex';
}
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/flow_foot.php'; ?>
