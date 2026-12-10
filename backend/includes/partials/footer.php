<?php
declare(strict_types=1);
?>
<script src="/assets/js/root.js?v=<?= filemtime(__DIR__ . '/../../assets/js/root.js') ?>" defer></script>
<?php if (!empty($page_js)): ?>
    <?php foreach ($page_js as $js): ?>
        <?php $jsPath = __DIR__ . '/../../assets/js/' . $js; ?>
        <?php if (file_exists($jsPath)): ?>
            <script src="/assets/js/<?= e($js) ?>?v=<?= filemtime($jsPath) ?>" defer></script>
        <?php endif; ?>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>
