<?php
/**
 * 매장 정기결제. 카드 등록, 승인, 재시도, 해지를 다룬다.
 *
 * 이중 결제를 막는 규칙
 *  1. 매장별 잠금을 잡고 처리한다.
 *  2. 승인 요청 전에 주문을 pending으로 남긴다.
 *  3. 결과를 모르는 주문이 있으면 새 주문을 만들지 않고 그 주문의 결과부터 확인한다.
 */
require_once __DIR__ . '/toss.php';
require_once __DIR__ . '/billing_history.php';
require_once __DIR__ . '/platform_settings.php';
require_once __DIR__ . '/../api/utils/Crypto.php';
require_once __DIR__ . '/../api/utils/Uuid.php';

const BILLING_MAX_ATTEMPTS = 3; // 하루 한 번씩 시도한다
const BILLING_GRACE_DAYS = 3;   // 결제일이 지나도 재시도하는 동안은 이용을 막지 않는다

function findSubscription(PDO $pdo, string $storeId): ?array {
    $stmt = $pdo->prepare('SELECT * FROM ss_subscriptions WHERE store_id = ?');
    $stmt->execute([$storeId]);
    return $stmt->fetch() ?: null;
}

function updateSubscription(PDO $pdo, string $storeId, array $values): void {
    $values['updated_at'] = date('Y-m-d H:i:s');
    $set = implode(', ', array_map(fn($column) => "$column = ?", array_keys($values)));
    $pdo->prepare("UPDATE ss_subscriptions SET $set WHERE store_id = ?")->execute([...array_values($values), $storeId]);
}

function findPendingOrder(PDO $pdo, string $storeId): ?array {
    $stmt = $pdo->prepare("SELECT * FROM ss_billing_orders WHERE store_id = ? AND status = 'pending' ORDER BY created_at LIMIT 1");
    $stmt->execute([$storeId]);
    return $stmt->fetch() ?: null;
}

/** 결제 화면을 열 때 구독을 준비한다. 화면에 보여준 요금이 곧 고객이 동의한 요금이다. */
function prepareSubscription(PDO $pdo, string $storeId, int $monthlyFee): array {
    $now = date('Y-m-d H:i:s');
    $pdo->prepare('INSERT IGNORE INTO ss_subscriptions (store_id, customer_key, amount, created_at, updated_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$storeId, Uuid::v4(), $monthlyFee, $now, $now]);
    $subscription = findSubscription($pdo, $storeId);
    if ($subscription['status'] !== 'active' && (int)$subscription['amount'] !== $monthlyFee) {
        updateSubscription($pdo, $storeId, ['amount' => $monthlyFee]);
        $subscription['amount'] = $monthlyFee;
    }
    return $subscription;
}

/** 이미 확보한 이용 기간(무료체험, 결제한 기간)이 끝나는 때. 없으면 지금. */
function firstBillingAt(array $store): string {
    $until = ['trial' => $store['trial_ends_at'], 'active' => $store['plan_expires_at']][$store['plan_status']] ?? null;
    return $until && strtotime($until) > time() ? $until : date('Y-m-d H:i:s');
}

function nextBillingAt(string $from, int $billingDay): string {
    $month = (new DateTimeImmutable($from))->modify('first day of next month');
    return $month->setDate((int)$month->format('Y'), (int)$month->format('n'), min($billingDay, (int)$month->format('t')))->format('Y-m-d H:i:s');
}

/** 자동 결제를 재시도하는 기간인지 */
function isInBillingGrace(PDO $pdo, string $storeId): bool {
    try {
        $subscription = findSubscription($pdo, $storeId);
        return $subscription && $subscription['status'] === 'active'
            && strtotime($subscription['next_billing_at']) > strtotime('-' . BILLING_GRACE_DAYS . ' days');
    } catch (Throwable $e) {
        error_log('[subscription] 유예 확인 실패: ' . $e->getMessage());
        return false;
    }
}

function withBillingLock(PDO $pdo, string $storeId, callable $work) {
    $stmt = $pdo->prepare('SELECT GET_LOCK(?, 3)');
    $stmt->execute(['billing_' . $storeId]);
    if ((int)$stmt->fetchColumn() !== 1) {
        return ['result' => 'unknown', 'message' => '결제를 처리하고 있습니다. 잠시 후 다시 확인해주세요.'];
    }
    try {
        return $work();
    } finally {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['billing_' . $storeId]);
    }
}

/** 카드를 등록하거나 바꾼다. 이미 낸 기간이 있으면 그 기간이 끝날 때 첫 결제를 한다. */
function registerCard(PDO $pdo, array $store, string $authKey, string $customerKey): array {
    $registered = withBillingLock($pdo, $store['id'], function () use ($pdo, $store, $authKey, $customerKey) {
        [$status, $billing] = tossRequest('POST', '/v1/billing/authorizations/issue', ['authKey' => $authKey, 'customerKey' => $customerKey]);
        if ($status !== 200 || empty($billing['billingKey'])) {
            return ['result' => 'failed', 'message' => $billing['message'] ?? '카드를 등록하지 못했습니다. 다시 시도해주세요.'];
        }

        $old = findSubscription($pdo, $store['id']);
        $isChange = $old['status'] === 'active';
        $billingAt = $isChange ? $old['next_billing_at'] : firstBillingAt($store);
        updateSubscription($pdo, $store['id'], [
            'billing_key_encrypted' => Crypto::encrypt($billing['billingKey']),
            'card_number'     => $billing['card']['number'] ?? $billing['cardNumber'] ?? null,
            'status'          => 'active',
            'billing_day'     => $isChange ? $old['billing_day'] : (int)date('j', strtotime($billingAt)),
            'next_billing_at' => $billingAt,
            'attempts'        => 0,
            'last_error'      => null,
        ]);
        deleteBillingKey($old['billing_key_encrypted']);
        return ['result' => 'registered', 'message' => '카드를 등록했습니다.'];
    });
    if ($registered['result'] !== 'registered') return $registered;

    $charged = chargeSubscription($pdo, $store['id'], true);
    return $charged['result'] === 'skipped' ? $registered : $charged;
}

/** 등록된 카드로 다시 결제한다. */
function retrySubscription(PDO $pdo, array $store): array {
    $subscription = findSubscription($pdo, $store['id']);
    if (!$subscription || !$subscription['billing_key_encrypted']) return ['result' => 'failed', 'message' => '등록된 카드가 없습니다.'];
    if ($subscription['status'] === 'failed') {
        $billingAt = firstBillingAt($store);
        updateSubscription($pdo, $store['id'], [
            'status' => 'active', 'attempts' => 0,
            'next_billing_at' => $billingAt, 'billing_day' => (int)date('j', strtotime($billingAt)),
        ]);
    }
    return chargeSubscription($pdo, $store['id'], true);
}

function cancelSubscription(PDO $pdo, string $storeId): array {
    return withBillingLock($pdo, $storeId, function () use ($pdo, $storeId) {
        $subscription = findSubscription($pdo, $storeId);
        if (!$subscription || !in_array($subscription['status'], ['active', 'failed'], true)) {
            return ['result' => 'failed', 'message' => '해지할 정기결제가 없습니다.'];
        }
        updateSubscription($pdo, $storeId, [
            'status' => 'canceled', 'billing_key_encrypted' => null, 'card_number' => null,
            'next_billing_at' => null, 'attempts' => 0, 'last_error' => null,
        ]);
        deleteBillingKey($subscription['billing_key_encrypted']);
        return ['result' => 'canceled', 'message' => '정기결제를 해지했습니다. 이미 결제한 기간까지는 계속 이용할 수 있습니다.'];
    });
}

/** 쓰지 않는 빌링키를 지운다. 실패해도 우리 쪽에는 키가 남지 않아 결제되지 않는다. */
function deleteBillingKey(?string $encrypted): void {
    if ($encrypted) tossRequest('DELETE', '/v1/billing/' . rawurlencode(Crypto::decrypt($encrypted)));
}

/**
 * 결제일이 된 구독을 승인한다. 결과는 paid, failed, unknown(확인 필요), skipped 중 하나다.
 * $byOwner: 대표가 화면에서 직접 요청했으면 하루 한 번 제한과 이용 중지 여부를 보지 않는다.
 */
function chargeSubscription(PDO $pdo, string $storeId, bool $byOwner = false): array {
    return withBillingLock($pdo, $storeId, function () use ($pdo, $storeId, $byOwner) {
        $skipped = ['result' => 'skipped', 'message' => '아직 결제일이 아닙니다.'];
        $stmt = $pdo->prepare('SELECT * FROM ss_stores WHERE id = ?');
        $stmt->execute([$storeId]);
        $store = $stmt->fetch();
        $subscription = findSubscription($pdo, $storeId);
        if (!$store || !$subscription) return $skipped;

        $now = date('Y-m-d H:i:s');
        $due = $subscription['status'] === 'active' && $subscription['next_billing_at'] <= $now
            && ($byOwner || in_array($store['plan_status'], ['trial', 'active'], true));

        if ($order = findPendingOrder($pdo, $storeId)) {
            [$status, $payment] = tossRequest('GET', '/v1/payments/orders/' . $order['order_id']);
            if ($status !== 404) return finishOrder($pdo, $store, $subscription, $order, $status, $payment, true);
            // 승인 기록이 없다. 하루가 지났거나 더 결제할 필요가 없으면 주문을 닫는다.
            if (!$due || strtotime($order['created_at']) < strtotime('-1 day')) {
                closeOrder($pdo, $order, 'failed', ['error_code' => 'NOT_REQUESTED', 'error_message' => '승인되지 않은 주문']);
                $order = null;
            }
        }
        if (!$due) return $skipped;

        if (!$order) {
            if (!$byOwner && $subscription['attempts'] > 0 && $subscription['last_attempt_at'] >= date('Y-m-d 00:00:00')) return $skipped;
            $order = ['order_id' => 'cf_' . bin2hex(random_bytes(16)), 'amount' => (int)$subscription['amount']];
            $pdo->prepare('INSERT INTO ss_billing_orders (order_id, store_id, amount, created_at, updated_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([$order['order_id'], $storeId, $order['amount'], $now, $now]);
        }
        updateSubscription($pdo, $storeId, ['last_attempt_at' => $now]);

        [$status, $payment] = tossRequest(
            'POST',
            '/v1/billing/' . rawurlencode(Crypto::decrypt($subscription['billing_key_encrypted'])),
            [
                'customerKey' => $subscription['customer_key'],
                'amount'      => (int)$order['amount'],
                'orderId'     => $order['order_id'],
                'orderName'   => mb_substr('CareForm ' . getPlatformSetting($pdo, 'plan_name', '스탠다드 플랜'), 0, 100),
            ],
            $order['order_id']
        );
        return finishOrder($pdo, $store, $subscription, $order, $status, $payment);
    });
}

/** 승인 또는 조회 응답으로 주문을 마무리한다. 확실한 성공과 실패만 반영하고 나머지는 pending으로 둔다. */
function finishOrder(PDO $pdo, array $store, array $subscription, array $order, int $status, array $payment, bool $isLookup = false): array {
    $paid = $status === 200 && ($payment['status'] ?? '') === 'DONE'
        && ($payment['orderId'] ?? '') === $order['order_id'] && (int)($payment['totalAmount'] ?? 0) === (int)$order['amount'];
    if ($paid) {
        settleOrder($pdo, $store, $subscription, $order, $payment);
        return ['result' => 'paid', 'message' => '결제가 완료되었습니다.'];
    }

    // 연동 설정 오류는 고객 카드 문제가 아니므로 실패로 세지 않는다.
    $code = $payment['code'] ?? '';
    $isOurFault = $status === 401 || in_array($code, ['INVALID_API_KEY', 'UNAUTHORIZED_KEY', 'FORBIDDEN_REQUEST', 'NOT_SUPPORTED_METHOD', 'DUPLICATED_ORDER_ID', 'ALREADY_PROCESSED_PAYMENT'], true);
    $rejected = $isLookup
        ? $status === 200 && in_array($payment['status'] ?? '', ['ABORTED', 'EXPIRED', 'CANCELED'], true)
        : $status >= 400 && $status < 500 && !in_array($status, [408, 409, 429], true) && $code !== '' && !$isOurFault;
    if (!$rejected) {
        error_log("[subscription] 결제 확인 필요: order={$order['order_id']} HTTP $status $code");
        return ['result' => 'unknown', 'message' => '결제 결과를 확인하고 있습니다. 잠시 후 결제 관리 화면에서 확인해주세요.'];
    }

    $message = mb_substr($payment['message'] ?? $payment['failure']['message'] ?? '카드 결제가 거절되었습니다.', 0, 255);
    closeOrder($pdo, $order, 'failed', ['error_code' => $code ?: $payment['status'], 'error_message' => $message]);
    recordBillingHistory($pdo, $store['id'], getPlatformSetting($pdo, 'plan_name', '스탠다드 플랜'), (int)$order['amount'], 'failed', $message);
    if ($subscription['status'] === 'active') {
        $attempts = (int)$subscription['attempts'] + 1;
        $stop = $attempts >= BILLING_MAX_ATTEMPTS || !in_array($store['plan_status'], ['trial', 'active'], true);
        updateSubscription($pdo, $store['id'], ['attempts' => $attempts, 'last_error' => $message, 'status' => $stop ? 'failed' : 'active']);
    }
    return ['result' => 'failed', 'message' => $message];
}

function closeOrder(PDO $pdo, array $order, string $status, array $values): bool {
    $values += ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')];
    $set = implode(', ', array_map(fn($column) => "$column = ?", array_keys($values)));
    $stmt = $pdo->prepare("UPDATE ss_billing_orders SET $set WHERE order_id = ? AND status = 'pending'");
    $stmt->execute([...array_values($values), $order['order_id']]);
    return $stmt->rowCount() === 1;
}

function settleOrder(PDO $pdo, array $store, array $subscription, array $order, array $payment): void {
    $billingAt = $subscription['next_billing_at'];
    // 유예 기간에 결제했으면 원래 결제일을 지키고, 중지된 뒤 다시 결제했으면 오늘부터 센다.
    $keepsCycle = $billingAt && strtotime($billingAt) > strtotime('-' . BILLING_GRACE_DAYS . ' days');
    $from = $keepsCycle ? $billingAt : date('Y-m-d H:i:s');
    $billingDay = $keepsCycle ? (int)$subscription['billing_day'] : (int)date('j');
    $expiresAt = nextBillingAt($from, $billingDay);

    $pdo->beginTransaction();
    try {
        if (closeOrder($pdo, $order, 'paid', ['payment_key' => $payment['paymentKey']])) {
            $pdo->prepare("UPDATE ss_stores SET plan = 'basic', plan_status = 'active', plan_expires_at = ?, renewal_notice_sent = 0 WHERE id = ?")
                ->execute([$expiresAt, $store['id']]);
            updateSubscription($pdo, $store['id'], ['attempts' => 0, 'last_error' => null]
                + ($subscription['status'] === 'active' ? ['next_billing_at' => $expiresAt, 'billing_day' => $billingDay] : []));
            recordBillingHistory($pdo, $store['id'], getPlatformSetting($pdo, 'plan_name', '스탠다드 플랜'), (int)$order['amount'], 'paid',
                '정기결제' . (tossTestMode() ? ' (테스트)' : ''));
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
