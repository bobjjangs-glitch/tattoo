<?php
/** 동의서 공용 엔진: 서명·미리보기·보관본이 모두 이 파일로 그려진다. */
require_once __DIR__ . '/support.php';

const CONSENT_MODES = [
    'pick'     => '하나 이상 선택',
    'notice'   => '해당 항목 체크 (없으면 해당 없음)',
    'agree'    => '모두 동의해야 제출',
    'optional' => '선택 사항',
];

const CONSENT_DIAGRAMS = [
    'none'       => ['label' => '도해 없음',      'images' => []],
    'scalp'      => ['label' => '두피·모발',      'images' => ['hair' => '옆면과 뒷면']],
    'face'       => ['label' => '얼굴',           'images' => ['face' => '얼굴 정면']],
    'hands_feet' => ['label' => '손·발',          'images' => ['hands' => '양손과 양발']],
    'front_back' => ['label' => '신체 앞면·뒷면', 'images' => ['body' => '신체 앞면과 뒷면']],
    'face_body'  => ['label' => '얼굴+신체',      'images' => ['face' => '얼굴 정면', 'body' => '신체 앞면과 뒷면']],
];
const CONSENT_MAX_MARKERS = 6;

function ch($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES);
}

/** 정적 파일 주소. 파일이 바뀌면 v 값도 바뀌어 예전 캐시가 남지 않는다. */
function consentAsset(string $path): string
{
    return '/tattoo/assets/' . $path . '?v=' . @filemtime(__DIR__ . '/../assets/' . $path);
}

/** 저장 형식(신규·구버전)을 하나로 맞춘다. mode가 없는 예전 양식은 required_all로 판단한다. */
function consentGroups(?string $json): array
{
    $data = json_decode($json ?? '', true);
    $groups = [];
    foreach (is_array($data) ? ($data['groups'] ?? $data) : [] as $g) {
        if (!is_array($g)) continue;
        $mode = $g['mode'] ?? '';
        $groups[] = [
            'title' => $g['group_title'] ?? $g['title'] ?? '',
            'note'  => $g['group_note'] ?? $g['note'] ?? '',
            'mode'  => isset(CONSENT_MODES[$mode]) ? $mode : (!empty($g['required_all']) ? 'agree' : 'optional'),
            'items' => array_values(array_filter(
                array_map(fn($i) => trim((string)(is_array($i) ? ($i['text'] ?? '') : $i)), $g['items'] ?? []),
                fn($i) => $i !== ''
            )),
        ];
    }
    return $groups;
}

function consentFinalText(array $template): string
{
    $clauses = json_decode($template['agreement_clauses'] ?? '', true);
    return trim((string)($clauses['final_text'] ?? $template['final_agree_text'] ?? ''));
}

/** 제출값 검증. [오류 목록, 저장할 응답] */
function consentReadAnswers(array $template, array $post): array
{
    $errors = [];
    $answers = ['_none' => [], '_detail' => []];

    foreach (consentGroups($template['checklist_items'] ?? null) as $i => $g) {
        $picked = array_values(array_intersect($g['items'], (array)($post["checklist_g$i"] ?? [])));
        $none = $g['mode'] === 'notice' && !empty($post["none_g$i"]);
        $answers[$i] = $none ? [] : $picked;
        if ($none) $answers['_none'][] = $i;

        $detail = $post["detail_g$i"] ?? '';
        if ($g['mode'] === 'notice' && $picked && !$none && is_string($detail) && trim($detail) !== '') {
            $answers['_detail'][$i] = mb_substr(trim($detail), 0, 300);
        }

        $missing = match ($g['mode']) {
            'pick'   => $g['items'] && !$picked,
            'notice' => $g['items'] && !$picked && !$none,
            'agree'  => count($picked) < count(array_unique($g['items'])),
            default  => false,
        };
        if ($missing) $errors[] = "'{$g['title']}' 항목을 확인해 주세요.";
    }

    $answers['_final_agree'] = !empty($post['final_agree']);
    if (consentFinalText($template) !== '' && !$answers['_final_agree']) {
        $errors[] = '최종 동의에 체크해 주세요.';
    }

    $images = array_keys(CONSENT_DIAGRAMS[$template['diagram_type'] ?? 'none']['images'] ?? []);
    $markers = json_decode(is_string($post['markers'] ?? null) ? $post['markers'] : '[]', true) ?: [];
    $answers['_markers'] = [];
    foreach (array_slice(array_filter($markers, 'is_array'), 0, CONSENT_MAX_MARKERS) as $m) {
        if (!in_array($m['p'] ?? null, $images, true)) continue;
        $answers['_markers'][] = [
            'p' => $m['p'],
            'x' => (string)round(max(0, min(100, (float)($m['x'] ?? 0))), 2),
            'y' => (string)round(max(0, min(100, (float)($m['y'] ?? 0))), 2),
            't' => mb_substr(trim(is_string($m['t'] ?? null) ? $m['t'] : ''), 0, 40),
        ];
    }
    return [$errors, $answers];
}

/** 서명 데이터가 실제 PNG일 때만 바이너리를 돌려준다. */
function consentSignaturePng($dataUrl): ?string
{
    $prefix = 'data:image/png;base64,';
    if (!is_string($dataUrl) || !str_starts_with($dataUrl, $prefix) || strlen($dataUrl) > 2000000) return null;
    $png = base64_decode(substr($dataUrl, strlen($prefix)), true);
    $info = $png ? @getimagesizefromstring($png) : false;
    return $info && $info[2] === IMAGETYPE_PNG ? $png : null;
}

/** 서명 이미지를 화면에 바로 넣을 수 있는 형태로 읽는다. 파일 주소로는 열 수 없다. */
function consentSignatureData(?string $url): string
{
    $png = @file_get_contents(__DIR__ . '/../uploads/signatures/' . basename((string)$url));
    return $png ? 'data:image/png;base64,' . base64_encode($png) : '';
}

/** 양식·응답·서명을 묶은 SHA-256. DB가 JSON 키 순서를 바꿔도 같은 값이 나오도록 정렬한 뒤 계산한다. */
function consentHash(array $template, array $answers, string $signaturePng): string
{
    unset($answers['_hash']);
    $data = [$template, $answers, hash('sha256', $signaturePng)];
    $sort = function (&$value) use (&$sort) {
        if (!is_array($value)) {
            $value = $value === null ? null : (string)$value;
            return;
        }
        ksort($value, SORT_STRING);
        foreach ($value as &$child) $sort($child);
    };
    $sort($data);
    return hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE));
}

/** 서명 이미지를 파일로 남기고 동의서를 저장한다. 문서 ID를 돌려준다. */
function consentSaveDocument(PDO $pdo, array $template, string $customerId, ?string $staffId, array $answers, string $signature): string
{
    $dir = __DIR__ . '/../uploads/signatures/';
    $file = bin2hex(random_bytes(16)) . '.png';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    try {
        if (file_put_contents($dir . $file, $signature) !== strlen($signature)) throw new RuntimeException('서명 파일 저장 실패');
        $answers['_hash'] = consentHash($template, $answers, $signature);
        $documentId = Uuid::v4();
        $pdo->prepare('INSERT INTO ss_consent_documents
            (id, store_id, customer_id, template_id, staff_id, template_snapshot, checklist_answers, signature_image_url, signed_at, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())')->execute([
            $documentId, $template['store_id'], $customerId, $template['id'], $staffId,
            json_encode($template, JSON_UNESCAPED_UNICODE), json_encode($answers, JSON_UNESCAPED_UNICODE),
            '/tattoo/uploads/signatures/' . $file,
        ]);
        return $documentId;
    } catch (Throwable $e) {
        @unlink($dir . $file);
        throw $e;
    }
}

/** 업종 기본 양식을 매장에 추가하고 추가한 개수를 돌려준다. 같은 제목이 있으면 건너뛴다. */
function consentAddPresets(PDO $pdo, string $storeId, array $keys): int
{
    $presets = require __DIR__ . '/consent_presets.php';
    $exists = $pdo->prepare('SELECT 1 FROM ss_consent_templates WHERE store_id = ? AND title = ? LIMIT 1');
    $insert = $pdo->prepare('INSERT INTO ss_consent_templates
        (id, store_id, industry, title, content, checklist_items, agreement_clauses, refund_policy, diagram_type, version, is_active, created_at)
        VALUES (UUID(), ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, NOW())');
    $added = 0;
    foreach (array_intersect_key($presets, array_flip($keys)) as $p) {
        $exists->execute([$storeId, $p['title']]);
        if ($exists->fetchColumn()) continue;
        $insert->execute([$storeId, $p['industry'], $p['title'], $p['content'], $p['checklist_items'],
            $p['agreement_clauses'], $p['refund_policy'], $p['diagram_type']]);
        $added++;
    }
    return $added;
}

/**
 * 동의서 한 장을 그린다.
 * $info    : 상단 표 [항목 => 값]
 * $answers : null이면 작성 화면, 배열이면 보관본
 */
function renderConsentForm(array $template, array $info, ?array $answers = null, string $signatureUrl = ''): void
{
    $readOnly = $answers !== null;
    $off = $readOnly ? ' disabled' : '';
    $groups = consentGroups($template['checklist_items'] ?? null);
    $before = array_filter($groups, fn($g) => in_array($g['mode'], ['pick', 'notice'], true));
    $after = array_diff_key($groups, $before);
    $images = CONSENT_DIAGRAMS[$template['diagram_type'] ?? 'none']['images'] ?? [];
    $markers = $answers['_markers'] ?? [];
    $no = 0;

    $heading = function (string $title, string $note = '', string $tag = '') use (&$no) {
        $no++;
        echo '<header class="cf-head"><span class="cf-no">' . $no . '</span><div><h2>' . ch($title)
            . ($tag !== '' ? '<em>' . ch($tag) . '</em>' : '') . '</h2>'
            . ($note !== '' ? '<p>' . ch($note) . '</p>' : '') . '</div></header>';
    };

    $group = function (int $i, array $g) use ($heading, $answers, $off, $readOnly) {
        if (!$g['items'] && $g['title'] === '') return;
        $picked = $answers[$i] ?? [];
        $none = in_array($i, $answers['_none'] ?? [], true);
        echo '<section class="cf-section" data-mode="' . $g['mode'] . '" data-title="' . ch($g['title']) . '">';
        $heading($g['title'], $g['note'], $g['mode'] === 'optional' ? '선택' : '');
        echo '<div class="' . ($g['mode'] === 'pick' ? 'cf-chips' : 'cf-list') . '">';
        foreach ($g['items'] as $item) {
            echo '<label class="cf-check"><input type="checkbox" name="checklist_g' . $i . '[]" value="' . ch($item) . '"'
                . (in_array($item, $picked, true) ? ' checked' : '') . $off . '><span>' . ch($item) . '</span></label>';
        }
        if ($g['mode'] === 'notice') {
            echo '<label class="cf-check cf-none"><input type="checkbox" name="none_g' . $i . '" value="1"'
                . ($none ? ' checked' : '') . $off . '><span>해당하는 항목이 없습니다</span></label>';
        }
        echo '</div>';
        if ($g['mode'] === 'notice') {
            $detail = $answers['_detail'][$i] ?? '';
            if (!$readOnly) {
                echo '<label class="cf-detail" hidden>담당자가 알아야 할 내용<textarea name="detail_g' . $i
                    . '" rows="2" maxlength="300" placeholder="예) 작년에 염색약으로 두피가 부은 적이 있어요"></textarea></label>';
            } elseif ($detail !== '') {
                echo '<p class="cf-detail-text">' . nl2br(ch($detail)) . '</p>';
            }
        }
        echo '</section>';
    };
    ?>
<article class="cf-paper">
  <header class="cf-title">
    <h1><?= ch($template['title'] ?? '동의서') ?></h1>
    <p><?= $readOnly ? '고객이 서명한 동의서입니다.' : '내용을 천천히 읽고 해당하는 곳에 표시해 주세요. 궁금한 점은 서명 전에 담당자에게 물어보세요.' ?></p>
  </header>
  <dl class="cf-info">
    <?php foreach ($info as $label => $value): ?><div><dt><?= ch($label) ?></dt><dd><?= ch($value) ?></dd></div><?php endforeach; ?>
  </dl>

  <?php foreach ($before as $i => $g) $group($i, $g); ?>

  <?php if ($images): ?>
  <section class="cf-section" data-diagram>
    <?php $heading('시술 부위', $readOnly ? '' : '시술받을 곳을 눌러 표시하고 필요한 내용을 적어 주세요. 최대 ' . CONSENT_MAX_MARKERS . '곳', '선택'); ?>
    <div class="cf-figures">
      <?php foreach ($images as $key => $alt): ?>
      <div class="cf-figure" data-panel="<?= $key ?>">
        <img src="<?= consentAsset("images/diagram/$key.webp") ?>" alt="<?= ch($alt) ?> 그림" <?= @getimagesize(__DIR__ . "/../assets/images/diagram/$key.webp")[3] ?? '' ?> draggable="false">
        <?php foreach ($markers as $n => $m): if ($m['p'] !== $key) continue; ?>
        <span class="cf-dot" style="left:<?= (float)$m['x'] ?>%;top:<?= (float)$m['y'] ?>%"><?= $n + 1 ?></span>
        <?php endforeach; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <ol class="cf-marks"><?php foreach ($markers as $n => $m): ?><li><b><?= $n + 1 ?></b><?= ch($m['t'] !== '' ? $m['t'] : '표시한 부위') ?></li><?php endforeach; ?></ol>
    <?php if ($readOnly && !$markers): ?><p class="cf-empty">표시한 부위가 없습니다.</p><?php endif; ?>
    <?php if (!$readOnly): ?><input type="hidden" name="markers" value="[]"><?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if (trim(strip_tags($template['content'] ?? '')) !== ''): ?>
  <section class="cf-section">
    <?php $heading('시술 안내', $readOnly ? '' : '서명하기 전에 꼭 읽어 주세요.'); ?>
    <div class="cf-text"><?= cleanHtml($template['content']) ?></div>
  </section>
  <?php endif; ?>

  <?php if (trim($template['refund_policy'] ?? '') !== ''): ?>
  <section class="cf-section">
    <?php $heading('취소와 환불'); ?>
    <div class="cf-text"><p><?= nl2br(ch(trim(strip_tags($template['refund_policy'])))) ?></p></div>
  </section>
  <?php endif; ?>

  <?php foreach ($after as $i => $g) $group($i, $g); ?>

  <section class="cf-section cf-sign" data-sign data-title="서명">
    <?php $heading('서명'); ?>
    <?php if (($final = consentFinalText($template)) !== ''): ?>
    <label class="cf-check cf-final"><input type="checkbox" name="final_agree" value="1"<?= !empty($answers['_final_agree']) ? ' checked' : '' ?><?= $off ?>><span><?= ch($final) ?></span></label>
    <?php endif; ?>
    <?php if ($readOnly): ?>
      <?php if ($signatureUrl !== ''): ?><img class="cf-signature" src="<?= ch($signatureUrl) ?>" alt="고객 서명"><?php else: ?><p class="cf-empty">저장된 서명이 없습니다.</p><?php endif; ?>
    <?php else: ?>
    <div class="cf-pad"><canvas aria-label="서명란"></canvas><span>여기에 손가락이나 펜으로 서명해 주세요</span><button type="button" hidden>다시 쓰기</button></div>
    <input type="hidden" name="signature_data">
    <?php endif; ?>
  </section>
</article>
<?php
}
