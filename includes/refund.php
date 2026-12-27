<?php
/**
 * 정기결제 환불. 실제로 환불된 금액은 항상 토스의 결제 조회 결과를 기준으로 맞춘다.
 */
require_once __DIR__ . '/subscription.php';

function findOrder(PDO $pdo, string $orderId): ?array {
    $stmt = $pdo->prepare(
        "SELECT o.*, (SELECT COALESCE(SUM(r.amount), 0) FROM ss_billing_refunds r WHERE r.order_id = o.order_id AND r.status = 'done') AS refunded_amount
         FROM ss_billing_orders o WHERE o.order_id = ?"
    );
    $stmt->execute([$orderId]);
    return $stmt->fetch() ?: null;
}

function findPendingRefund(PDO $pdo, string $orderId): ?array {
    $stmt = $pdo->prepare("SELECT * FROM ss_billing_refunds WHERE order_id = ? AND status = 'pending' LIMIT 1");
    $stmt->execute([$orderId]);
    return $stmt->fetch() ?: null;
}

function isLatestPaidOrder(PDO $pdo, array $order): bool {
    $stmt = $pdo->prepare("SELECT order_id FROM ss_billing_orders WHERE store_id = ? AND status = 'paid' ORDER BY updated_at DESC, created_at DESC LIMIT 1");
    $stmt->execute([$order['store_id']]);
    return $stmt->fetchColumn() === $order['order_id'];
}

/** 남은 이용일로 계산한 환불 금액. 지난 기간의 결제는 0원이다. */
function proratedRefund(array $order, array $store, bool $isLatest): int {
    $end = strtotime((string)$store['plan_expires_at']);
    if (!$isLatest || $end <= time()) return 0;
    $days = max(1, (int)round(($end - strtotime($order['updated_at'])) / 86400));
    $left = min($days, (int)floor(($end - time()) / 86400));
    return max(0, min((int)floor($order['amount'] * $left / $days), $order['amount'] - $order['refunded_amount']));
}

/** 환불을 요청한다. 결과를 모르는 요청이 남아 있으면 새로 요청하지 않고 그것부터 확인한다. */
function refundOrder(PDO $pdo, string $orderId, int $amount, string $reason, bool $endsService, ?string $adminId): array {
    $order = findOrder($pdo, $orderId);
    if (!$order || $order['status'] !== 'paid') return ['result' => 'failed', 'message' => '환불할 결제를 찾을 수 없습니다.'];

    return withBillingLock($pdo, $order['store_id'], function () use ($pdo, $orderId, $amount, $reason, $endsService, $adminId) {
        if ($pending = findPendingRefund($pdo, $orderId)) return sendRefund($pdo, $pending, true);

        $order = findOrder($pdo, $orderId);
        $refundable = $order['amount'] - $order['refunded_amount'];
        if ($amount < 1 || $amount > $refundable) return ['result' => 'failed', 'message' => '환불 금액은 1원부터 ' . number_format($refundable) . '원까지 입력할 수 있습니다.'];
        if ($reason === '' || mb_strlen($reason) > 200) return ['result' => 'failed', 'message' => '환불 사유를 200자 이내로 입력해주세요.'];

        return sendRefund($pdo, addRefund($pdo, $order, $amount, $refundable, $reason, $endsService, $adminId));
    });
}

/** 결과를 모르는 환불을 다시 확인한다. */
function resumeRefund(PDO $pdo, string $orderId): array {
    return withBillingLock($pdo, findOrder($pdo, $orderId)['store_id'], fn() =>
        ($pending = findPendingRefund($pdo, $orderId)) ? sendRefund($pdo, $pending, true) : ['result' => 'skipped', 'message' => '']);
}

/** 토스 관리자에서 한 환불을 반영한다. 웹훅 본문은 믿지 않고 토스에 다시 조회한다. */
function syncRefunds(PDO $pdo, string $orderId): bool {
    $order = findOrder($pdo, $orderId);
    if (!$order || $order['status'] !== 'paid') return true; // 우리 결제가 아니거나 승인 처리 중이다
    $synced = withBillingLock($pdo, $order['store_id'], function () use ($pdo, $orderId) {
        if ($pending = findPendingRefund($pdo, $orderId)) return sendRefund($pdo, $pending, true);
        $refunded = refundedAmount($pdo, $orderId);
        if ($refunded === null) return ['result' => 'unknown'];
        $order = findOrder($pdo, $orderId);
        $missing = $refunded - $order['refunded_amount'];
        if ($missing > 0) {
            $refundable = $order['amount'] - $order['refunded_amount'];
            $endsService = $refunded >= $order['amount'] && isLatestPaidOrder($pdo, $order);
            completeRefund($pdo, addRefund($pdo, $order, $missing, $refundable, '토스 관리자에서 환불', $endsService, null));
        }
        return ['result' => 'refunded'];
    });
    return $synced['result'] !== 'unknown';
}

/** 토스에 기록된 환불 누적액. 조회하지 못하면 null. */
function refundedAmount(PDO $pdo, string $orderId): ?int {
    [$status, $payment] = tossRequest('GET', '/v1/payments/orders/' . rawurlencode($orderId));
    return $status === 200 && isset($payment['totalAmount'], $payment['balanceAmount']) && ($payment['orderId'] ?? '') === $orderId
        ? $payment['totalAmount'] - $payment['balanceAmount'] : null;
}

function addRefund(PDO $pdo, array $order, int $amount, int $refundable, string $reason, bool $endsService, ?string $adminId): array {
    $now = date('Y-m-d H:i:s');
    $refund = [
        'refund_id' => 'rf_' . bin2hex(random_bytes(16)), 'order_id' => $order['order_id'], 'store_id' => $order['store_id'],
        'amount' => $amount, 'refundable_amount' => $refundable, 'reason' => $reason, 'ends_service' => (int)$endsService,
        'admin_id' => $adminId, 'created_at' => $now, 'updated_at' => $now,
    ];
    $pdo->prepare('INSERT INTO ss_billing_refunds (' . implode(', ', array_keys($refund)) . ') VALUES (' . implode(', ', array_fill(0, count($refund), '?')) . ')')
        ->execute(array_values($refund));
    return $refund;
}

function sendRefund(PDO $pdo, array $refund, bool $isRetry = false): array {
    $order = findOrder($pdo, $refund['order_id']);
    $unknown = ['result' => 'unknown', 'message' => '환불 결과를 확인하고 있습니다. 잠시 후 다시 확인해주세요.'];
    $done = ['result' => 'refunded', 'message' => number_format($refund['amount']) . '원을 환불했습니다.'];

    if ($isRetry) {
        $refunded = refundedAmount($pdo, $refund['order_id']);
        if ($refunded === null) return $unknown;
        if ($refunded >= $order['refunded_amount'] + $refund['amount']) {
            completeRefund($pdo, $refund);
            return $done;
        }
    }

    // refundableAmount가 토스의 잔액과 다르면 거절되므로, 다른 곳에서 먼저 환불했어도 더 나가지 않는다.
    [$status, $payment] = tossRequest('POST', '/v1/payments/' . rawurlencode($order['payment_key']) . '/cancel', [
        'cancelReason' => $refund['reason'], 'cancelAmount' => (int)$refund['amount'], 'refundableAmount' => (int)$refund['refundable_amount'],
    ], $refund['refund_id']);

    if ($status === 200 && isset($payment['balanceAmount'])
        && $payment['totalAmount'] - $payment['balanceAmount'] >= $order['refunded_amount'] + $refund['amount']) {
        completeRefund($pdo, $refund);
        return $done;
    }
    if (!tossRejected($status, $payment['code'] ?? '')) return $unknown;

    $message = mb_substr($payment['message'] ?? '환불이 거절되었습니다.', 0, 255);
    $pdo->prepare("UPDATE ss_billing_refunds SET status = 'failed', error_message = ?, updated_at = ? WHERE refund_id = ?")
        ->execute([$message, date('Y-m-d H:i:s'), $refund['refund_id']]);
    return ['result' => 'failed', 'message' => $message];
}

function completeRefund(PDO $pdo, array $refund): void {
    // 이용 종료를 먼저 한다. 중간에 멈춰도 환불은 pending으로 남아 크론이 이어서 처리한다.
    if ($refund['ends_service']) {
        cancelSubscription($pdo, $refund['store_id']);
        $pdo->prepare("UPDATE ss_stores SET plan_status = 'suspended', plan_expires_at = ? WHERE id = ?")
            ->execute([date('Y-m-d H:i:s'), $refund['store_id']]);
    }
    $stmt = $pdo->prepare("UPDATE ss_billing_refunds SET status = 'done', updated_at = ? WHERE refund_id = ? AND status = 'pending'");
    $stmt->execute([date('Y-m-d H:i:s'), $refund['refund_id']]);
    if ($stmt->rowCount() === 1) {
        recordBillingHistory($pdo, $refund['store_id'], getPlatformSetting($pdo, 'plan_name', '스탠다드 플랜'), (int)$refund['amount'], 'refunded', $refund['reason']);
    }
}
