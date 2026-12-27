<?php
/** 사진 한 장을 보낸다. 그 매장에 로그인한 사람만 볼 수 있다. */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/staff_auth.php';
require_once __DIR__ . '/api/config/database.php';
require_once __DIR__ . '/includes/customer_photo.php';

$pdo = getDbConnection();
$param = fn(string $key): string => is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
requireStoreAccess($pdo, $param('id'));
session_write_close();

$photo = findPhoto($pdo, $param('id'), $param('photo'));
if (!$photo || !is_file(photoPath($photo))) { http_response_code(404); exit; }

header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize(photoPath($photo)));
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');
readfile(photoPath($photo));
