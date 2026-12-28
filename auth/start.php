<?php
require_once __DIR__ . '/../includes/social_login.php';
startSocialLogin(is_string($_GET['provider'] ?? null) ? $_GET['provider'] : '');
