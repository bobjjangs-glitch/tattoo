<?php
/** 사업자등록증 파일. 매장 대표만 볼 수 있다. */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/api/config/database.php';

$user = requireLogin();
$stmt = getDbConnection()->prepare('SELECT business_cert_path FROM ss_stores WHERE id = ? AND owner_id = ?');
$stmt->execute([is_string($_GET['id'] ?? null) ? $_GET['id'] : '', $user['id']]);
$path = __DIR__ . '/' . $stmt->fetchColumn();
$type = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'][strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
if (!$type || !is_file($path)) { http_response_code(404); exit('등록된 사업자등록증이 없습니다.'); }

header('Content-Type: ' . $type);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="business-certificate"');
header('Cache-Control: private, no-store');
readfile($path);
