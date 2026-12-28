<?php
/** 고객·매출을 엑셀에서 열리는 CSV로 내려받는다. 전화번호 전체가 담기므로 대표만 쓸 수 있고 기록이 남는다. */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/staff_auth.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/api/utils/Crypto.php';

$param = fn(string $key): string => is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
$storeId = $param('id');
$pdo = getDbConnection();
$actor = requireStoreAccess($pdo, $storeId);
if ($actor['role'] !== 'owner') { header('Location: store.php?id=' . urlencode($storeId)); exit; }

// 하이픈이 있어야 엑셀이 전화번호 앞의 0을 지우지 않는다
$phone = fn(?string $value) => preg_replace('/^(02|\d{3})(\d{3,4})(\d{4})$/', '$1-$2-$3', (string)$value);
$exports = [
    'customers' => ['고객', ['이름', '전화번호', '성별', '메모', '등록일', '서명한 동의서'],
        'SELECT c.name, c.phone_encrypted, c.gender, c.memo, c.created_at,
                (SELECT COUNT(*) FROM ss_consent_documents d WHERE d.store_id = c.store_id AND d.customer_id = c.id AND d.deleted_at IS NULL) AS documents
         FROM ss_customers c WHERE c.store_id = ? AND c.deleted_at IS NULL ORDER BY c.created_at',
        fn(array $r) => [$r['name'], $phone(Crypto::decrypt((string)$r['phone_encrypted'])), ['female' => '여', 'male' => '남'][$r['gender']] ?? '',
            trim(html_entity_decode(strip_tags(preg_replace('#<(br|/p|/div|/li)[^>]*>#i', ' ', (string)$r['memo'])))), substr($r['created_at'], 0, 10), $r['documents']]],
    'sales' => ['매출', ['날짜', '금액', '고객', '담당 직원', '메모'],
        'SELECT s.sale_date, s.amount, c.name AS customer, t.name AS staff, s.memo FROM ss_sales s
         LEFT JOIN ss_customers c ON BINARY c.id = BINARY s.customer_id AND c.deleted_at IS NULL
         LEFT JOIN ss_store_staff t ON BINARY t.id = BINARY s.staff_id
         WHERE s.store_id = ? AND s.deleted_at IS NULL ORDER BY s.sale_date, s.created_at',
        fn(array $r) => [$r['sale_date'], $r['amount'], $r['customer'], $r['staff'], $r['memo']]],
];
if (!isset($exports[$param('type')])) { http_response_code(404); exit('받을 수 없는 자료입니다.'); }
[$title, $header, $sql, $toRow] = $exports[$param('type')];

$stmt = $pdo->prepare($sql);
$stmt->execute([$storeId]);
logAccess($pdo, $storeId, $actor, 'export_' . $param('type'));

header('Content-Type: text/csv; charset=UTF-8');
header("Content-Disposition: attachment; filename=\"careform.csv\"; filename*=UTF-8''" . rawurlencode("CareForm_{$title}_" . date('Ymd') . '.csv'));
header('Cache-Control: no-store');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // 엑셀이 한글을 바로 읽게 한다
// 엑셀은 = + - @ 로 시작하는 칸을 수식으로 실행하므로 앞에 '를 붙인다.
$safe = fn($value) => preg_match('/^[=+\-@\t\r]/', (string)$value) ? "'" . $value : (string)$value;
fputcsv($out, $header, escape: '');
foreach ($stmt as $row) fputcsv($out, array_map($safe, $toRow($row)), escape: '');
