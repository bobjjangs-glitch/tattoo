<?php
/**
 * 계좌이체 결제. 대표가 입금을 알리면 관리자가 통장을 보고 확인하고, 그때 한 달 이용권이 열린다.
 * 계좌는 관리자 > 요금 설정에서 넣는다. 비어 있으면 계좌이체를 받지 않는다.
 */
require_once __DIR__ . '/subscription.php';
require_once __DIR__ . '/support.php';

/** 지금 받을 수 있는 결제 방법: card(토스 정기결제), bank(계좌이체), contact(문의) */
function billingMode(PDO $pdo): string {
    if (tossConfigured()) return 'card';
    return trim((string)getPlatformSetting($pdo, 'bank_account', '')) !== '' ? 'bank' : 'contact';
}

function findRequestedTransfer(PDO $pdo, string $storeId): ?array {
    $stmt = $pdo->prepare("SELECT * FROM ss_bank_transfers WHERE store_id = ? AND status = 'requested' LIMIT 1");
    $stmt->execute([$storeId]);
    return $stmt->fetch() ?: null;
}

function requestTransfer(PDO $pdo, array $store, string $depositor, int $amount): array {
    if ($depositor === '' || mb_strlen($depositor) > 50) return ['result' => 'failed', 'message' => '입금자 이름을 50자 이내로 입력해주세요.'];
    return withBillingLock($pdo, $store['id'], function () use ($pdo, $store, $depositor, $amount) {
        if (!findRequestedTransfer($pdo, $store['id'])) {
            $now = date('Y-m-d H:i:s');
            $pdo->prepare('INSERT INTO ss_bank_transfers (store_id, depositor, amount, created_at, updated_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([$store['id'], $depositor, $amount, $now, $now]);
            @mail(SUPPORT_EMAIL, '=?UTF-8?B?' . base64_encode('[CareForm] 입금 확인 요청') . '?=',
                "매장: {$store['name']}\n입금자: {$depositor}\n금액: " . number_format($amount) . "원\n\n통장을 확인한 뒤 관리자 > 결제 내역에서 처리해주세요.",
                "Content-Type: text/plain; charset=UTF-8\r\n");
        }
        return ['result' => 'requested', 'message' => '입금 확인을 요청했습니다. 확인되면 이용 기간이 한 달 늘어납니다.'];
    });
}

/** 관리자가 이용 기간을 늘린다. 남은 기간이 있으면 그 뒤에 붙인다. */
function extendStore(PDO $pdo, string $storeId, int $days): string {
    $stmt = $pdo->prepare('SELECT * FROM ss_stores WHERE id = ?');
    $stmt->execute([$storeId]);
    $store = $stmt->fetch() ?: throw new RuntimeException('매장이 없습니다.');
    // 중지된 매장도 남은 기간을 잃지 않게 저장된 만료일을 직접 본다
    $until = date('Y-m-d H:i:s', strtotime(max($store['plan_expires_at'] ?? $store['trial_ends_at'] ?? '', date('Y-m-d H:i:s')) . " +$days days"));
    $pdo->prepare("UPDATE ss_stores SET plan = 'basic', plan_status = 'active', plan_expires_at = ?, renewal_notice_sent = 0 WHERE id = ?")->execute([$until, $storeId]);
    recordBillingHistory($pdo, $storeId, getPlatformSetting($pdo, 'plan_name', '스탠다드 플랜'), 0, 'paid', "관리자 {$days}일 연장");
    return $until;
}

/** 입금을 확인하거나 반려한다. 남은 이용 기간이 있으면 그 뒤로 한 달을 붙인다. */
function resolveTransfer(PDO $pdo, int $id, bool $confirmed, string $adminId): bool {
    $pdo->beginTransaction();
    try {
        $now = date('Y-m-d H:i:s');
        $stmt = $pdo->prepare("UPDATE ss_bank_transfers SET status = ?, admin_id = ?, updated_at = ? WHERE id = ? AND status = 'requested'");
        $stmt->execute([$confirmed ? 'confirmed' : 'rejected', $adminId, $now, $id]);
        $resolved = $stmt->rowCount() === 1;
        if ($resolved && $confirmed) {
            $stmt = $pdo->prepare('SELECT * FROM ss_bank_transfers WHERE id = ?');
            $stmt->execute([$id]);
            $transfer = $stmt->fetch();
            $stmt = $pdo->prepare('SELECT * FROM ss_stores WHERE id = ? FOR UPDATE');
            $stmt->execute([$transfer['store_id']]);
            if (!$store = $stmt->fetch()) throw new RuntimeException('매장이 없습니다.');
            $from = firstBillingAt($store);
            $pdo->prepare("UPDATE ss_stores SET plan = 'basic', plan_status = 'active', plan_expires_at = ?, renewal_notice_sent = 0 WHERE id = ?")
                ->execute([nextBillingAt($from, (int)date('j', strtotime($from))), $store['id']]);
            recordBillingHistory($pdo, $store['id'], getPlatformSetting($pdo, 'plan_name', '스탠다드 플랜'), (int)$transfer['amount'], 'paid', '계좌이체 (' . $transfer['depositor'] . ')');
        }
        $pdo->commit();
        return $resolved;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
