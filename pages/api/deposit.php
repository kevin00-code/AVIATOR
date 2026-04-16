<?php
require_once '../../includes/security.php';
startSecureSession();
$me = requireAuth('user');

header('Content-Type: application/json');

// Block direct access from browser URL bar, console or external sites
if (
    empty($_SERVER['HTTP_X_REQUESTED_WITH']) ||
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest'
) {
    jsonResponse(['success'=>false,'error'=>'Forbidden'], 403);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success'=>false,'error'=>'Method not allowed'], 405);
}

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) jsonResponse(['success'=>false,'error'=>'Invalid request'], 400);

// CSRF
if (!validateCSRF($data['csrf'] ?? '')) {
    jsonResponse(['success'=>false,'error'=>'Security validation failed'], 403);
}

$phone  = sanitizePhone($data['phone'] ?? '');
$amount = sanitizeFloat($data['amount'] ?? 0);

if (!validatePhone($phone))
    jsonResponse(['success'=>false,'error'=>'Invalid phone number']);
if ($amount < MIN_DEPOSIT)
    jsonResponse(['success'=>false,'error'=>'Minimum deposit is KES ' . MIN_DEPOSIT]);
if ($amount > MAX_DEPOSIT)
    jsonResponse(['success'=>false,'error'=>'Maximum deposit is KES ' . number_format(MAX_DEPOSIT)]);

try {
    $db = getDB();

    $db->beginTransaction();

    // ── Check deposit count for transaction cost ──────────────────────────
    // After 5th deposit: KES 2 transaction cost if balance < KES 100
    $dStmt = $db->prepare("SELECT COUNT(*) FROM deposits WHERE user_id=? AND status='completed'");
    $dStmt->execute([$me['id']]);
    $depCount = (int)$dStmt->fetchColumn();

    // Get current balance
    $bStmt = $db->prepare("SELECT balance FROM users WHERE id=? LIMIT 1 FOR UPDATE");
    $bStmt->execute([$me['id']]);
    $userRow = $bStmt->fetch();
    $currentBalance = (float)($userRow['balance'] ?? 0);

    // Transaction cost: KES 2 charged if this is the 6th+ deposit AND balance < 100
    $transCost = 0;
    if ($depCount >= 5 && $currentBalance < 100) {
        $transCost = 2.00;
        // Deduct transaction cost from balance before crediting deposit
        if ($currentBalance < $transCost) {
            $db->rollBack();
            jsonResponse(['success'=>false,'error'=>'Insufficient balance to cover KES 2 transaction cost.']);
        }
        $db->prepare("UPDATE users SET balance=balance-? WHERE id=?")
           ->execute([$transCost, $me['id']]);
        // Log the transaction cost
        $db->prepare("INSERT INTO game_fund (source,user_id,amount,note) VALUES ('deposit_fee',?,?,'KES 2 transaction cost on deposit')")
           ->execute([$me['id'], $transCost]);
    }
    // ─────────────────────────────────────────────────────────────────────

    // Create pending deposit record
    $db->prepare("INSERT INTO deposits (user_id,amount,phone,status) VALUES (?,?,?,'pending')")
       ->execute([$me['id'], $amount, $phone]);
    $depositId = $db->lastInsertId();

    // ── M-PESA STK PUSH ─────────────────────────────────────────────────
    if (IS_DEV) {
        // ⚠️  LOCAL TESTING ONLY — auto-approve deposit with fake M-Pesa ref
        $mpesaRef = 'MP' . strtoupper(bin2hex(random_bytes(4)));
        $db->prepare("UPDATE deposits SET status='completed', mpesa_ref=? WHERE id=?")
           ->execute([$mpesaRef, $depositId]);
        $db->prepare("UPDATE users SET balance=balance+?, deposited=deposited+? WHERE id=?")
           ->execute([$amount, $amount, $me['id']]);
        $db->commit();
        $msg = 'Deposit successful';
        if ($transCost > 0) $msg .= ' (KES 2 transaction cost was applied — balance was below KES 100)';
        jsonResponse(['success'=>true,'message'=>$msg,'ref'=>$mpesaRef,'trans_cost'=>$transCost]);
    } else {
        // 🔴 PRODUCTION: integrate Safaricom Daraja STK Push here
        $db->prepare("UPDATE deposits SET status='failed', mpesa_ref='NOT_CONFIGURED' WHERE id=?")
           ->execute([$depositId]);
        $db->rollBack();
        jsonResponse(['success'=>false,'error'=>'M-Pesa integration not yet configured for production. Contact admin.'], 503);
    }
} catch (Exception $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log($e->getMessage());
    jsonResponse(['success'=>false,'error'=>'Server error'], 500);
}