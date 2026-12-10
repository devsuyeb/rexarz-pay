<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/helpers/response.php';
require_once __DIR__ . '/../../../includes/models/payment.php';

$expiredCount = expire_overdue_payments();

if (PHP_SAPI === 'cli') {
    echo "Expired to manual_review: {$expiredCount}\n";
    exit(0);
}

json_response(true, ['expired_to_manual_review' => $expiredCount]);
