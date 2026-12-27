<?php
/**
 * 토스 카드 등록창에서 돌아오는 주소. 성공하면 customerKey, authKey가, 실패하면 code, message가 온다.
 */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/subscription.php';

if (!tossConfigured()) { header('Location: dashboard.php'); exit; }
$user = requireLogin();
$pdo = getDbConnection();
$param = fn(string $key): string => is_string($_GET[$key] ?? null) ? $_GET[$key] : '';

if ($param('authKey') === '') {
    $_SESSION['billing_flash'] = [
        'result' => 'failed',
        'message' => $param('code') === 'PAY_PROCESS_CANCELED' ? '카드 등록을 취소했습니다.' : '카드를 등록하지 못했습니다. 다시 시도해주세요.',
    ];
    header('Location: ' . (isset($_SESSION['checkout_store_id']) ? 'checkout.php?id=' . urlencode($_SESSION['checkout_store_id']) : 'dashboard.php'));
    exit;
}

$stmt = $pdo->prepare('SELECT store_id FROM ss_subscriptions WHERE customer_key = ?');
$stmt->execute([$param('customerKey')]);
$storeId = $stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT * FROM ss_stores WHERE id = ? AND owner_id = ?');
$stmt->execute([$storeId, $user['id']]);
$store = $stmt->fetch();
if (!$store) { http_response_code(404); die('매장을 찾을 수 없거나 접근 권한이 없습니다.'); }

// 승인 중에 창을 닫아도 끝까지 처리한다
ignore_user_abort(true);
set_time_limit(180);
$_SESSION['billing_flash'] = registerCard($pdo, $store, $param('authKey'), $param('customerKey'));
header('Location: ' . ($_SESSION['billing_flash']['result'] === 'failed' ? 'checkout.php' : 'billing.php') . '?id=' . urlencode($store['id']));
