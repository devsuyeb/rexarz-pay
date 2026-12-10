<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';

function get_payment_methods(bool $onlyEnabled = false): array
{
    $pdo = get_db();
    $sql = 'SELECT * FROM payment_methods';
    if ($onlyEnabled) {
        $sql .= ' WHERE is_enabled = 1';
    }
    $sql .= " ORDER BY FIELD(provider, 'bkash', 'nagad', 'rocket', 'upay')";
    return $pdo->query($sql)->fetchAll();
}

function get_payment_method(string $provider): ?array
{
    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT * FROM payment_methods WHERE provider = ? LIMIT 1');
    $stmt->execute([$provider]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function update_payment_method(
    string $provider,
    string $accountNumber,
    string $accountType,
    bool $isEnabled,
    string $instructionsSendMoney,
    string $instructionsPayment
): bool {
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'UPDATE payment_methods
         SET account_number = ?, account_type = ?, is_enabled = ?,
             instructions_send_money = ?, instructions_payment = ?
         WHERE provider = ?'
    );
    return $stmt->execute([
        $accountNumber,
        $accountType === 'payment' ? 'payment' : 'send_money',
        $isEnabled ? 1 : 0,
        $instructionsSendMoney,
        $instructionsPayment,
        $provider,
    ]);
}
