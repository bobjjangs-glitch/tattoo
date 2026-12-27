<?php
if (php_sapi_name() !== 'cli' && !defined('CRON_WEB')) {
    http_response_code(403);
    exit('CLI에서만 실행 가능합니다.');
}

require_once __DIR__ . '/../api/config/database.php';
require_once __DIR__ . '/../includes/plan_guard.php';

try {
    $pdo = getDbConnection();

    // 결제 재시도 중인 매장은 syncStorePlanStatus가 남겨 둔다
    $stmt = $pdo->prepare(
        "SELECT * FROM ss_stores
         WHERE (plan_status = 'trial' AND trial_ends_at < ?) OR (plan_status = 'active' AND plan_expires_at < ?)"
    );
    $now = date('Y-m-d H:i:s');
    $stmt->execute([$now, $now]);

    $expired = ['trial' => 0, 'renewal' => 0];
    foreach ($stmt->fetchAll() as $store) {
        syncStorePlanStatus($pdo, $store);
        if (isset($store['_expire_reason'])) $expired[$store['_expire_reason']]++;
    }

    $log = sprintf(
        '[%s] [expire_trials] 체험 만료 처리: %d건, 재결제 필요 처리: %d건',
        date('Y-m-d H:i:s'), $expired['trial'], $expired['renewal']
    );
    error_log($log);
    echo $log . PHP_EOL;
} catch (Throwable $e) {
    error_log('[expire_trials] 배치 실행 중 오류: ' . $e->getMessage());
    echo '오류 발생: ' . $e->getMessage() . PHP_EOL;
    http_response_code(500);
    exit(1);
}
