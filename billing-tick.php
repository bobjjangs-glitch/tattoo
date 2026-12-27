<?php
/**
 * 크론이 없는 호스팅에서 결제일이 된 정기결제를 처리한다. app.js가 화면을 열 때마다 부르고, 실제 실행은 10분에 한 번이다.
 * 이미 결제일이 된 건만 처리하고 결과를 보여주지 않으므로 누가 불러도 안전하다.
 */
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/toss.php';

http_response_code(204);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !tossConfigured()) exit;

$pdo = getDbConnection();
$pdo->prepare("INSERT IGNORE INTO ss_platform_settings (setting_key, setting_value) VALUES ('billing_tick_at', '0')")->execute();
$tick = $pdo->prepare("UPDATE ss_platform_settings SET setting_value = ? WHERE setting_key = 'billing_tick_at' AND CAST(setting_value AS UNSIGNED) < ?");
$tick->execute([time(), time() - 600]);
if ($tick->rowCount() !== 1) exit;

ignore_user_abort(true);
set_time_limit(300);
const CRON_WEB = true;
ob_start();
require __DIR__ . '/cron/charge_subscriptions.php';
ob_end_clean();
