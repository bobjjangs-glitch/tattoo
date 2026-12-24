<?php
/**
 * 크론이나 SSH가 없는 호스팅에서 GitHub Actions가 작업을 실행하는 주소.
 * POST cron/run.php?job=charge  (X-Cron-Token 헤더에 .env의 CRON_TOKEN)
 */
require_once __DIR__ . '/../includes/env.php';

$jobs = ['migrate' => 'migrate.php', 'charge' => 'charge_subscriptions.php', 'expire' => 'expire_trials.php'];
$token = (string)env('CRON_TOKEN');
$job = is_string($_GET['job'] ?? null) ? $_GET['job'] : '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || strlen($token) < 32 || !hash_equals($token, $_SERVER['HTTP_X_CRON_TOKEN'] ?? '') || !isset($jobs[$job])) {
    http_response_code(403);
    exit;
}

ignore_user_abort(true);
set_time_limit(0);
header('Content-Type: text/plain; charset=utf-8');
const CRON_WEB = true;
require __DIR__ . '/' . $jobs[$job];
