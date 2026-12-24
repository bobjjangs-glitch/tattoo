<?php
/**
 * 문신행위 기록지 공용 정의와 입력 검증.
 * 법령 세부 기준이 확정되면 항목은 여기에서 바꾼다.
 */
const TREATMENT_TYPES = ['그림 문신', '미용 문신(눈썹·아이라인·입술 등)', '두피 문신', '기타'];
const TREATMENT_PRODUCT_FIELDS = [
    'name'   => ['label' => '염료·제품명', 'required' => true],
    'amount' => ['label' => '사용량', 'required' => true],
    'color'  => ['label' => '색상', 'required' => false],
    'maker'  => ['label' => '제조사', 'required' => false],
    'lot'    => ['label' => '제조번호(LOT)', 'required' => false],
];
const TREATMENT_MAX_PRODUCTS = 20;

/** 입력값을 정리하고 [값, 오류 목록]을 돌려준다. 시술일은 동의서 서명일부터 오늘까지만 허용한다. */
function validateTreatmentRecord(array $input, string $signedOn, string $today): array {
    $text = fn($v): string => is_string($v) ? trim($v) : '';
    $data = [];
    $errors = [];

    foreach ([
        'practitioner_name'    => ['시술자 이름', 50, true],
        'practitioner_license' => ['면허번호', 50, false],
        'body_area'            => ['시술 부위', 200, true],
        'health'               => ['건강 상태', 1000, true],
    ] as $key => [$label, $max, $required]) {
        $data[$key] = $text($input[$key] ?? '');
        if ($required && $data[$key] === '') $errors[] = "{$label}: 입력해주세요.";
        if (mb_strlen($data[$key]) > $max) $errors[] = "{$label}: {$max}자까지 입력할 수 있습니다.";
    }

    $data['treatment_type'] = $text($input['treatment_type'] ?? '');
    if (!in_array($data['treatment_type'], TREATMENT_TYPES, true)) $errors[] = '문신 종류: 선택해주세요.';

    $data['treated_on'] = $text($input['treated_on'] ?? '');
    $date = DateTime::createFromFormat('!Y-m-d', $data['treated_on']);
    if (!$date || $date->format('Y-m-d') !== $data['treated_on']) {
        $errors[] = '시술일: 날짜를 확인해주세요.';
    } elseif ($data['treated_on'] < $signedOn || $data['treated_on'] > $today) {
        $errors[] = '시술일: 동의서 서명일부터 오늘까지만 입력할 수 있습니다.';
    }

    $data['products'] = [];
    foreach (is_array($input['products'] ?? null) ? $input['products'] : [] as $row) {
        if (!is_array($row)) continue;
        $product = [];
        foreach (TREATMENT_PRODUCT_FIELDS as $key => $_) $product[$key] = $text($row[$key] ?? '');
        if (implode('', $product) === '') continue;
        $data['products'][] = $product;
    }
    if (!$data['products']) $errors[] = '사용 제품: 한 개 이상 입력해주세요.';
    if (count($data['products']) > TREATMENT_MAX_PRODUCTS) $errors[] = '사용 제품: ' . TREATMENT_MAX_PRODUCTS . '개까지 입력할 수 있습니다.';
    foreach ($data['products'] as $i => $product) {
        foreach (TREATMENT_PRODUCT_FIELDS as $key => $field) {
            if ($field['required'] && $product[$key] === '') $errors[] = '제품 ' . ($i + 1) . " {$field['label']}: 입력해주세요.";
            if (mb_strlen($product[$key]) > 100) $errors[] = '제품 ' . ($i + 1) . " {$field['label']}: 100자까지 입력할 수 있습니다.";
        }
    }

    return [$data, $errors];
}

function findTreatmentRecord(PDO $pdo, string $storeId, string $recordId): ?array {
    $stmt = $pdo->prepare('SELECT * FROM ss_treatment_records WHERE id = ? AND store_id = ?');
    $stmt->execute([$recordId, $storeId]);
    return $stmt->fetch() ?: null;
}

/** 이 기록을 정정한 새 기록의 id. 없으면 null */
function findTreatmentCorrectionId(PDO $pdo, string $storeId, string $recordId): ?string {
    $stmt = $pdo->prepare('SELECT id FROM ss_treatment_records WHERE corrects_id = ? AND store_id = ?');
    $stmt->execute([$recordId, $storeId]);
    return $stmt->fetchColumn() ?: null;
}
