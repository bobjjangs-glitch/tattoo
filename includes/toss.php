<?php
/**
 * 토스페이먼츠 API 호출.
 * .env의 TOSS_CLIENT_KEY, TOSS_SECRET_KEY에 "API 개별 연동 키"를 넣는다. (결제위젯 키는 안 된다)
 */
require_once __DIR__ . '/env.php';

/** 테스트 키로는 돈이 나가지 않는데 이용권은 열린다. 시험할 때만 TOSS_ALLOW_TEST=1을 넣는다. */
function tossConfigured(): bool {
    return (string)env('TOSS_CLIENT_KEY') !== '' && (string)env('TOSS_SECRET_KEY') !== ''
        && (!tossTestMode() || env('TOSS_ALLOW_TEST') === '1');
}

function tossTestMode(): bool {
    return str_starts_with((string)env('TOSS_SECRET_KEY'), 'test_');
}

/** [HTTP 상태, 응답 배열]을 돌려준다. 응답을 받지 못하면 상태는 0이다. */
function tossRequest(string $method, string $path, ?array $body = null, ?string $idempotencyKey = null): array {
    $headers = ['Content-Type: application/json'];
    if ($idempotencyKey !== null) $headers[] = 'Idempotency-Key: ' . $idempotencyKey;

    $curl = curl_init(env('TOSS_API_BASE', 'https://api.tosspayments.com') . $path);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_USERPWD        => env('TOSS_SECRET_KEY') . ':',
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => (int)env('TOSS_TIMEOUT', '65'), // 자동결제 승인은 최대 60초가 걸린다
    ]);
    if ($body !== null) curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

    $response = curl_exec($curl);
    $status = $response === false ? 0 : (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($status !== 200) {
        // 경로에는 빌링키가 들어갈 수 있어 남기지 않는다
        error_log("[toss] $method 실패: HTTP $status " . ($response === false ? curl_error($curl) : (json_decode($response, true)['code'] ?? '')));
    }
    return [$status, json_decode((string)$response, true) ?: []];
}

/** 토스가 확실히 거절했는지. 응답 유실, 처리 중, 연동 설정 오류는 결과를 알 수 없으므로 false다. */
function tossRejected(int $status, string $code): bool {
    return $status >= 400 && $status < 500 && !in_array($status, [401, 408, 409, 429], true) && $code !== ''
        && !in_array($code, ['INVALID_API_KEY', 'UNAUTHORIZED_KEY', 'FORBIDDEN_REQUEST', 'NOT_SUPPORTED_METHOD', 'DUPLICATED_ORDER_ID', 'ALREADY_PROCESSED_PAYMENT'], true);
}
