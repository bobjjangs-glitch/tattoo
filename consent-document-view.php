<?php
/**
 * consent-document-view.php
 * 고객이 실제로 서명 완료한 동의서 1건을 조회하는 화면
 */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/staff_auth.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/consent_form.php';

$pdo = getDbConnection();

$storeId    = $_GET['id'] ?? '';
$documentId = $_GET['document_id'] ?? '';

if ($storeId === '' || $documentId === '') {
    http_response_code(400);
    die('필수 파라미터(id, document_id)가 없습니다.');
}

$actor = requireStoreAccess($pdo, $storeId);
$canDelete = in_array($actor['role'], ['owner', 'admin'], true); // 서명 기록 삭제는 되돌릴 수 없는 작업이라 대표/관리자만 허용

$stmt = $pdo->prepare('SELECT id, name FROM ss_stores WHERE id = ? LIMIT 1');
$stmt->execute([$storeId]);
$store = $stmt->fetch();
if (!$store) {
    http_response_code(404);
    die('매장을 찾을 수 없습니다.');
}

$stmt = $pdo->prepare('SELECT * FROM ss_consent_documents WHERE id = ? AND store_id = ? LIMIT 1');
$stmt->execute([$documentId, $storeId]);
$document = $stmt->fetch();
if (!$document) {
    http_response_code(404);
    die('동의서 기록을 찾을 수 없습니다.');
}

$stmt = $pdo->prepare('SELECT id, name, phone_masked FROM ss_customers WHERE id = ? LIMIT 1');
$stmt->execute([$document['customer_id']]);
$customer = $stmt->fetch();

// 서명 당시의 동의서 내용은 template_snapshot에 그대로 저장되어 있으므로,
// 이후에 템플릿이 수정/삭제되어도 서명 당시 그 내용 그대로 보여줄 수 있다.
$template = json_decode($document['template_snapshot'] ?? '{}', true) ?: [];
$checklistAnswers = json_decode($document['checklist_answers'] ?? '{}', true) ?: [];

// 예전 문서는 표시 좌표가 예전 그림 기준이라 예전 도해로 보여준다.
$legacyDiagram = !isset($checklistAnswers['_markers']) && !empty(array_filter($checklistAnswers['_body_markers'] ?? []));
$signedAt = strtotime($document['signed_at'] ?? $document['created_at']);

$hash = $checklistAnswers['_hash'] ?? '';
$signatureFile = __DIR__ . '/uploads/signatures/' . basename($document['signature_image_url'] ?? '');
$hashOk = $hash !== '' && is_file($signatureFile)
    && hash_equals($hash, consentHash($template, $checklistAnswers, file_get_contents($signatureFile)));

logAccess($pdo, $storeId, $actor, 'view_signed_consent', 'customer', $document['customer_id'], $template['title'] ?? '');

$pageTitle = ($template['title'] ?? '동의서') . '_' . ($customer['name'] ?? '고객') . '_' . date('Ymd', $signedAt);
require __DIR__ . '/includes/consent_page_head.php';
?>
<div class="cf-page">
    <nav class="cf-bar">
        <a class="cf-plain" href="consent-history.php?id=<?= urlencode($storeId) ?>&customer_id=<?= urlencode($document['customer_id']) ?>">동의서 내역</a>
        <button type="button" onclick="print()">PDF 저장·인쇄</button>
    </nav>

    <?php renderConsentForm(
        $legacyDiagram ? ['diagram_type' => 'none'] + $template : $template,
        ['매장' => $store['name'], '서명일시' => date('Y년 n월 j일 H:i', $signedAt), '고객' => $customer['name'] ?? '알 수 없음', '연락처' => $customer['phone_masked'] ?? ''],
        $checklistAnswers,
        consentSignatureData($document['signature_image_url'])
    ); ?>
    <?php if ($legacyDiagram):
        $diagramType = $template['diagram_type'] ?? 'none';
        $existingMarkers = $checklistAnswers['_body_markers'];
        $readOnly = true;
        echo '<div class="cf-paper">';
        include __DIR__ . '/includes/diagram_render.php';
        echo '</div>';
    endif; ?>

    <div class="cf-proof">
        문서 번호 <?= ch($document['id']) ?><?= ($checklistAnswers['_via'] ?? '') === 'link' ? ' · 고객 휴대폰에서 링크로 서명' : '' ?>
        <?php if ($hash !== ''): ?>
        <br>검증값(SHA-256) <?= ch($hash) ?>
        <br><?= $hashOk ? '<strong>서명한 뒤 내용이 바뀌지 않았습니다.</strong>' : '<strong class="is-bad">저장된 내용이나 서명 파일이 서명 당시와 다릅니다.</strong>' ?>
        <?php endif; ?>
        <?php if ($canDelete): ?>
            <div class="no-print" style="margin-top:32px;">
                <button type="button" class="btn-danger-outline" onclick="document.getElementById('deleteDocModal').style.display='flex'">
                    이 동의서 삭제
                </button>
                <p style="font-size:12px;color:var(--text-sub);margin-top:8px;">
                    삭제하면 법적 증빙 자료로서의 서명 기록이 영구적으로 사라집니다. 신중히 결정해주세요.
                </p>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canDelete): ?>
<div class="modal-overlay" id="deleteDocModal" style="display:none;">
  <div class="modal-box">
    <h2 class="modal-title" style="color:var(--danger,#dc3545);">이 동의서를 삭제하시겠습니까?</h2>
    <p style="font-size:13px;color:var(--text-sub);margin-bottom:16px;">
        <?= htmlspecialchars($customer['name'] ?? '고객') ?>님의 "<?= htmlspecialchars($template['title'] ?? '동의서') ?>" 서명 기록과 서명 이미지가 영구적으로 삭제됩니다.<br>
        <strong>이 작업은 되돌릴 수 없습니다.</strong>
    </p>
    <form method="post" action="consent-document-delete.php">
      <input type="hidden" name="id" value="<?= htmlspecialchars($storeId) ?>">
      <input type="hidden" name="document_id" value="<?= htmlspecialchars($documentId) ?>">
      <input type="hidden" name="customer_id" value="<?= htmlspecialchars($document['customer_id']) ?>">
      <div class="modal-actions">
        <button type="button" class="btn-secondary" onclick="document.getElementById('deleteDocModal').style.display='none'">취소</button>
        <button type="submit" class="btn-danger-outline" style="flex:1;">삭제 확정</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

</body>
</html>
