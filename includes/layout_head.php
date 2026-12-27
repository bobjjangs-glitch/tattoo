<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/ui.php';
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title><?php echo isset($pageTitle) ? htmlspecialchars($pageTitle) . ' - CareForm' : 'CareForm'; ?></title>
<link rel="manifest" href="/tattoo/manifest.webmanifest">
<link rel="icon" type="image/png" sizes="32x32" href="/tattoo/assets/images/icons/favicon-32.png">
<link rel="apple-touch-icon" sizes="180x180" href="/tattoo/assets/images/icons/apple-touch-icon.png">
<meta name="theme-color" content="#55705C">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="CareForm">
<link rel="stylesheet" href="/tattoo/assets/css/common.css">
<link rel="stylesheet" href="/tattoo/assets/css/theme-brand.css">
<link rel="stylesheet" href="/tattoo/assets/css/app-shell.css?v=<?= filemtime(__DIR__ . '/../assets/css/app-shell.css') ?>">
</head>
<body>
