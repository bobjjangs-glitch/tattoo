<?php
/**
 * 로그인 시도 제한(Brute-force 방어) 공통 로직
 * - 매장 직원 로그인: ss_login_attempts (store_id 기준)
 * - 대표자 로그인: ss_owner_login_attempts (email 기준)
 *
 * 정책: 최근 LOGIN_WINDOW_MINUTES 분 안의 실패가 아래 한도를 넘으면 잠근다.
 *       남이 일부러 틀려서 주인까지 잠그지 못하도록, 같은 대상은 IP별로 먼저 센다.
 */

const LOGIN_MAX_ATTEMPTS   = 5;   // 한 IP가 같은 대상에 허용되는 실패 횟수
const LOGIN_MAX_PER_IP     = 15;  // 한 IP가 여러 대상을 훑을 때의 한도
const LOGIN_MAX_PER_TARGET = 30;  // 여러 IP로 나눠 한 대상을 노릴 때의 한도
const LOGIN_WINDOW_MINUTES = 15;  // 실패 횟수를 세는 기준 시간
const LOGIN_LOCK_MINUTES   = 15;  // 잠금 유지 시간

/**
 * 클라이언트 IP를 반환한다.
 * 리버스 프록시(로드밸런서) 뒤에 있는 경우 X-Forwarded-For를 신뢰하도록
 * 인프라 구성에 맞춰 별도로 조정이 필요할 수 있다.
 */
function getClientIp(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/** 최근 실패가 한도를 넘었는지. $column은 로그인 대상을 구분하는 칸이다. */
function isLoginLocked(PDO $pdo, string $table, string $column, string $target, string $ip): bool
{
    $stmt = $pdo->prepare(
        "SELECT SUM($column = ? AND ip_address = ?) AS here, SUM($column = ?) AS target, SUM(ip_address = ?) AS ip
         FROM $table WHERE ($column = ? OR ip_address = ?) AND success = 0
           AND attempted_at >= (NOW() - INTERVAL " . LOGIN_WINDOW_MINUTES . " MINUTE)"
    );
    $stmt->execute([$target, $ip, $target, $ip, $target, $ip]);
    $fails = $stmt->fetch();
    return $fails['here'] >= LOGIN_MAX_ATTEMPTS || $fails['target'] >= LOGIN_MAX_PER_TARGET || $fails['ip'] >= LOGIN_MAX_PER_IP;
}

/**
 * 매장 직원 로그인이 잠겨 있는지 확인한다.
 */
function isStoreLoginLocked(PDO $pdo, string $storeId, string $ip): bool
{
    return isLoginLocked($pdo, 'ss_login_attempts', 'store_id', $storeId, $ip);
}

/**
 * 매장 직원 로그인 시도를 기록한다. (성공/실패 모두 기록)
 */
function recordStoreLoginAttempt(PDO $pdo, string $storeId, string $ip, bool $success): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO ss_login_attempts (store_id, ip_address, success)
         VALUES (?, ?, ?)'
    );
    $stmt->execute([$storeId, $ip, $success ? 1 : 0]);
}

/**
 * 대표자(오너) 로그인이 잠겨 있는지 확인한다.
 */
function isOwnerLoginLocked(PDO $pdo, string $email, string $ip): bool
{
    return isLoginLocked($pdo, 'ss_owner_login_attempts', 'email', $email, $ip);
}

/**
 * 대표자 로그인 시도를 기록한다. (성공/실패 모두 기록)
 */
function recordOwnerLoginAttempt(PDO $pdo, string $email, string $ip, bool $success): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO ss_owner_login_attempts (email, ip_address, success)
         VALUES (?, ?, ?)'
    );
    $stmt->execute([$email, $ip, $success ? 1 : 0]);
}
