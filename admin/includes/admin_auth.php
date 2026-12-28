<?php
require_once __DIR__ . '/../../includes/session.php';

function requireAdminLogin(): array {
    if (!hasValidAccount('admin')) {
        header('Location: index.php');
        exit;
    }
    return [
        'id' => $_SESSION['admin_id'],
        'email' => $_SESSION['admin_email'],
        'name' => $_SESSION['admin_name'],
    ];
}

function redirectIfAdminLoggedIn(): void {
    if (isset($_SESSION['admin_id'])) {
        header('Location: dashboard.php');
        exit;
    }
}
