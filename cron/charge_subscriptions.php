<?php
/**
 * 결제일이 된 정기결제를 승인하고, 결과를 모르는 주문과 환불을 확인한다. billing-tick.php가 실행한다.
 * 크론이 있는 호스팅이면: 0 * * * * php /경로/tattoo/cron/charge_subscriptions.php
 */
if (php_sapi_name() !== 'cli' && !defined('CRON_WEB')) {
    http_response_code(403);
    exit('CLI에서만 실행 가능합니다.');
}

require_once __DIR__ . '/../api/config/database.php';
require_once __DIR__ . '/../includes/refund.php';
require_once __DIR__ . '/../includes/mailer.php';

if (!tossConfigured()) exit("TOSS_CLIENT_KEY, TOSS_SECRET_KEY가 .env에 없습니다.\n");

$pdo = getDbConnection();
ensureBillingSchema($pdo);
$stmt = $pdo->prepare(
    "SELECT store_id FROM ss_subscriptions WHERE status = 'active' AND next_billing_at <= ?
     UNION SELECT store_id FROM ss_billing_orders WHERE status = 'pending'"
);
$stmt->execute([date('Y-m-d H:i:s')]);

$counts = ['paid' => 0, 'failed' => 0, 'unknown' => 0, 'skipped' => 0];
foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $storeId) {
    try {
        $charged = chargeSubscription($pdo, $storeId);
        $counts[$charged['result']]++;
        if ($charged['result'] !== 'failed') continue;

        $owner = $pdo->prepare('SELECT u.email, s.name FROM ss_stores s JOIN ss_users u ON u.id = s.owner_id WHERE s.id = ?');
        $owner->execute([$storeId]);
        if ($row = $owner->fetch()) {
            sendBillingFailedMail($row['email'], $row['name'], $charged['message'], findSubscription($pdo, $storeId)['status'] === 'active', $storeId);
        }
    } catch (Throwable $e) {
        $counts['unknown']++;
        error_log("[charge_subscriptions] store=$storeId " . $e->getMessage());
    }
}
foreach ($pdo->query("SELECT order_id FROM ss_billing_refunds WHERE status = 'pending'")->fetchAll(PDO::FETCH_COLUMN) as $orderId) {
    try {
        resumeRefund($pdo, $orderId);
    } catch (Throwable $e) {
        error_log("[charge_subscriptions] refund order=$orderId " . $e->getMessage());
    }
}
echo date('[Y-m-d H:i:s] ') . "승인 {$counts['paid']}, 실패 {$counts['failed']}, 확인 필요 {$counts['unknown']}, 건너뜀 {$counts['skipped']}\n";
