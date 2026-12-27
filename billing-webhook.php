<?php
/**
 * 토스 웹훅(PAYMENT_STATUS_CHANGED). 토스 관리자에서 환불하면 결제 이력과 이용 기간에 반영한다.
 * 본문에서는 주문번호만 쓰고, 금액은 토스에 다시 조회한다. 200이 아니면 토스가 다시 보낸다.
 */
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/refund.php';

$event = json_decode((string)file_get_contents('php://input'), true);
$orderId = $event['data']['orderId'] ?? null;
if (($event['eventType'] ?? '') !== 'PAYMENT_STATUS_CHANGED' || !is_string($orderId)) exit;

try {
    $pdo = getDbConnection();
    ensureBillingSchema($pdo);
    http_response_code(syncRefunds($pdo, $orderId) ? 200 : 503);
} catch (Throwable $e) {
    error_log('[billing-webhook] ' . $e->getMessage());
    http_response_code(500);
}
