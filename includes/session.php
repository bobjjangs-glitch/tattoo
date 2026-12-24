<?php
session_start();

function requireLogin(): array {
    if (!isset($_SESSION['user_id'])) {
        header('Location: index.php');
        exit;
    }
    return [
        'id' => $_SESSION['user_id'],
        'email' => $_SESSION['user_email'],
        'name' => $_SESSION['user_name'],
    ];
}

function redirectIfLoggedIn(): void {
    if (isset($_SESSION['user_id'])) {
        header('Location: dashboard.php');
        exit;
    }
}

function loginOwner(PDO $pdo, array $user): void {
    $pdo->prepare('UPDATE ss_users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
    // 이전에 남아있을 수 있는 직원(staff) 세션 값을 반드시 제거한다
    unset($_SESSION['staff_id'], $_SESSION['staff_store_id'], $_SESSION['staff_name']);
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_name'] = $user['name'];
}
