<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/helpers/auth.php';
require_once __DIR__ . '/../../includes/helpers/sanitize.php';
require_admin();

$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($admin_title) ? e($admin_title) . ' - Admin' : 'Admin' ?> - <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/rexarz-pay-icon.svg">
    <link rel="stylesheet" href="/assets/css/root.css?v=<?= filemtime(__DIR__ . '/../../assets/css/root.css') ?>">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= filemtime(__DIR__ . '/../assets/css/admin.css') ?>">
</head>
<body>
<header class="admin-topbar">
    <div class="admin-topbar-inner">
        <a href="/admin/index.php" class="admin-brand" style="display:inline-flex;align-items:center;gap:8px;">
            <img src="/assets/img/rexarz-pay-icon.svg" alt="<?= e(APP_NAME) ?>" width="26" height="26" style="border-radius:6px;">
            <span><?= e(APP_NAME) ?></span>
        </a>
        <nav class="admin-nav">
            <a href="/admin/index.php" class="<?= $currentPage === 'index.php' ? 'is-active' : '' ?>">Payments</a>
            <a href="/admin/methods.php" class="<?= $currentPage === 'methods.php' ? 'is-active' : '' ?>">Methods</a>
            <a href="/admin/sms-logs.php" class="<?= $currentPage === 'sms-logs.php' ? 'is-active' : '' ?>">SMS Logs</a>
            <a href="/admin/settings.php" class="<?= $currentPage === 'settings.php' ? 'is-active' : '' ?>">API &amp; App</a>
            <a href="/admin/logout.php">Logout</a>
        </nav>
    </div>
</header>
<main class="admin-container">
