<?php
require_once __DIR__ . '/includes/social_login.php';

redirectIfLoggedIn();
$provider = is_string($_GET['provider'] ?? null) ? $_GET['provider'] : '';
if (!isset(enabledSocialProviders()[$provider])) {
    header('Location: index.php');
    exit;
}
header('Location: ' . socialAuthorizeUrl($provider));
