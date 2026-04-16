<?php
require_once '../../includes/security.php';
startSecureSession();
$me = requireAuth('user');

header('Content-Type: application/json');

if (
    empty($_SERVER['HTTP_X_REQUESTED_WITH']) ||
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest'
) { jsonResponse(['success'=>false,'error'=>'Forbidden'], 403); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST')
    jsonResponse(['success'=>false,'error'=>'Method not allowed'], 405);

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) jsonResponse(['success'=>false,'error'=>'Invalid request'], 400);

if (!validateCSRF($data['csrf'] ?? ''))
    jsonResponse(['success'=>false,'error'=>'Security validation failed'], 403);

// ── Check withdraw_enabled setting BEFORE processing (Issue #3 fix) ────────
$db = getDB();
try {
    $wEnabled = $db->query("SELECT setting_value FROM admin_settings WHERE setting_key='withdraw_enabled' LIMIT 1")->fetchColumn();
    if ($wEnabled !== '1') {
        jsonResponse(['success'=>false,'error'=>'Withdrawals are currently disabled'], 403);
    }
} catch (Exception $e) {
    jsonResponse(['success'=>false,'error'=>'Server error checking settings'], 500);
}
// ───────────────────────────────────────────────────────────────────────────

$amount = sanitizeFloat($data['amount'] ?? 0);
$phone  = sanitizePhone($data['phone']  ?? '');
$method = in_array($data['method'] ?? '', ['mpesa','airtel']) ? $data['method'] : 'mpesa';

if ($amount < 10)
    jsonResponse(['success'=>false,'error'=>'Minimum withdrawal is KES 10']);
if ($amount > 70000)
    jsonResponse(['success'=>false,'error'=>'Maximum withdrawal is KES 70,000']);
if (!validatePhone($phone))
    jsonResponse(['success'=>false,'error'=>'Invalid phone number']);

try {
    $db->beginTransaction();

    // Lock user row
    $stmt = $db->prepare("SELECT balance FROM users WHERE id=? LIMIT 1 FOR UPDATE");
    $stmt->execute([$me['id']]);
    $user = $stmt->fetch();

    if (!$user || $user['balance'] < $amount) {
        $db->rollBack();
        jsonResponse(['success'=>false,'error'=>'Insufficient balance']);
    }

    // Count completed withdrawals
    $wStmt = $db->prepare("SELECT COUNT(*) FROM withdrawals WHERE user_id=? AND status='completed'");
    $wStmt->execute([$me['id']]);
    $wCount       = (int)$wStmt->fetchColumn();
    $withdrawalNo = $wCount + 1;

    // ── Tiered fee by withdrawal amount ──────────────────────────────────────
    // >101 and <500  → 9.96%
    // >=500 and <1000 → 10%
    // >=1000          → 13%
    // <=101           → 0% (no fee)
    if ($amount > 101 && $amount < 500) {
        $feePct = 9.96;
    } elseif ($amount >= 500 && $amount < 1000) {
        $feePct = 10.00;
    } elseif ($amount >= 1000) {
        $feePct = 13.00;
    } else {
        $feePct = 0.00; // KES 10–101: no fee
    }

    $fee = round($amount * ($feePct / 100), 2);
    $net = round($amount - $fee, 2);

    if ($net <= 0) {
        $db->rollBack();
        jsonResponse(['success'=>false,'error'=>'Fee exceeds withdrawal amount']);
    }

    // Deduct from balance
    $db->prepare("UPDATE users SET balance=balance-? WHERE id=?")->execute([$amount, $me['id']]);

    // Record withdrawal
    $db->prepare("INSERT INTO withdrawals (user_id,amount,fee,net_amount,phone,method,withdrawal_no,status) VALUES (?,?,?,?,?,?,?,'pending')")
       ->execute([$me['id'], $amount, $fee, $net, $phone, $method, $withdrawalNo]);
    $wId = $db->lastInsertId();

    // If there's a fee, add to game fund
    if ($fee > 0) {
        $db->prepare("INSERT INTO game_fund (source,user_id,amount,note) VALUES ('withdrawal_fee',?,?,?)")
           ->execute([$me['id'], $fee, "Fee from withdrawal #{$withdrawalNo} by user {$me['id']}"]);
    }

    // ── M-PESA / AIRTEL SIMULATION ──────────────────────────────────────
    // Replace with real Daraja API or Airtel Money API in production
    $ref = strtoupper(bin2hex(random_bytes(5)));
    $db->prepare("UPDATE withdrawals SET status='completed', mpesa_ref=? WHERE id=?")->execute([$ref, $wId]);

    $db->commit();

    jsonResponse([
        'success'       => true,
        'net'           => $net,
        'fee'           => $fee,
        'fee_pct'       => $feePct,
        'withdrawal_no' => $withdrawalNo,
        'ref'           => $ref,
        'message'       => $fee > 0
            ? "KES {$net} sent to {$phone}. (KES {$fee} platform fee [{$feePct}%] deducted)"
            : "KES {$net} sent to {$phone}. No fee applies."
    ]);

} catch (Exception $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log($e->getMessage());
    jsonResponse(['success'=>false,'error'=>'Server error'], 500);
}