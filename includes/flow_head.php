<?php
// includes/flow_head.php
// 사이드바 없는 "진행형(flow)" 화면 전용 공용 헤더
// consent-select.php, consent-sign.php 에서만 사용
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title><?= isset($pageTitle) ? htmlspecialchars($pageTitle) . ' - CareForm' : 'CareForm' ?></title>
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
<body class="flow-body">
