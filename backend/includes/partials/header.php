<?php
declare(strict_types=1);
require_once __DIR__ . '/../helpers/sanitize.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($page_title) ? e($page_title) . ' - ' . e(APP_NAME) : e(APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/rexarz-pay-icon.svg">
    <link rel="stylesheet" href="/assets/css/root.css?v=<?= filemtime(__DIR__ . '/../../assets/css/root.css') ?>">
    <?php if (!empty($page_css)): ?>
        <?php foreach ($page_css as $css): ?>
            <?php $cssPath = __DIR__ . '/../../assets/css/' . $css; ?>
            <?php if (file_exists($cssPath)): ?>
                <link rel="stylesheet" href="/assets/css/<?= e($css) ?>?v=<?= filemtime($cssPath) ?>">
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>
</head>
<body>
