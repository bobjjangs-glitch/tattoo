<?php
/**
 * migrations/*.sql 중 아직 실행하지 않은 파일을 이름순으로 실행한다.
 */
if (php_sapi_name() !== 'cli' && !defined('CRON_WEB')) {
    http_response_code(403);
    exit('CLI에서만 실행 가능합니다.');
}

require_once __DIR__ . '/../api/config/database.php';

try {
    $pdo = getDbConnection();
    $pdo->exec('CREATE TABLE IF NOT EXISTS ss_migrations (name VARCHAR(190) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL) DEFAULT CHARSET=utf8mb4');
    $applied = $pdo->query('SELECT name FROM ss_migrations')->fetchAll(PDO::FETCH_COLUMN);

    foreach (glob(__DIR__ . '/../migrations/*.sql') as $file) {
        $name = basename($file);
        if (in_array($name, $applied, true)) continue;
        foreach (preg_split('/;\s*(?:\R|$)/', file_get_contents($file)) as $sql) {
            if (trim(preg_replace('/^\s*--.*$/m', '', $sql)) !== '') $pdo->exec($sql);
        }
        $pdo->prepare('INSERT INTO ss_migrations (name, applied_at) VALUES (?, ?)')->execute([$name, date('Y-m-d H:i:s')]);
        echo "적용: $name\n";
    }
    echo "마이그레이션 완료\n";
} catch (Throwable $e) {
    error_log('[migrate] ' . $e->getMessage());
    http_response_code(500);
    echo "마이그레이션 실패. 서버 오류 로그를 확인하세요.\n";
    exit(1);
}
