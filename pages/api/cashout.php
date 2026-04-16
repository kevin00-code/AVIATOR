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

if (!validateCSRF($data['csrf'] ?? ''))
    jsonResponse(['success'=>false,'error'=>'Security validation failed'], 403);

$bet        = sanitizeFloat($data['bet']        ?? 0);
$multiplier = sanitizeFloat($data['multiplier'] ?? 0);
$payout     = sanitizeFloat($data['payout']     ?? 0);
$roundId    = (int)($data['round_id']           ?? 0);

// ── Basic range checks ──
if ($multiplier > 200 || $multiplier < 1.00)
    jsonResponse(['success'=>false,'error'=>'Invalid multiplier'], 400);
if ($bet < 10 || $bet > 100000)
    jsonResponse(['success'=>false,'error'=>'Invalid bet amount'], 400);
if ($roundId <= 0)
    jsonResponse(['success'=>false,'error'=>'Missing round ID'], 400);

// Verify payout matches bet x multiplier (allow tiny float difference)
$expectedPayout = round($bet * $multiplier, 2);
if (abs($expectedPayout - $payout) > 0.10)
    jsonResponse(['success'=>false,'error'=>'Payout mismatch detected'], 400);

try {
    $db = getDB();

    // ── VERIFY MULTIPLIER AGAINST SERVER CRASH POINT ─────────────────────────
    // Fetch the actual crash point for this round from the DB
    $rStmt = $db->prepare(
        "SELECT crash_at, status FROM game_rounds_active WHERE id=? LIMIT 1"
    );
    $rStmt->execute([$roundId]);
    $round = $rStmt->fetch();

    if (!$round)
        jsonResponse(['success'=>false,'error'=>'Round not found'], 400);

    // Round must still be open (not already crashed/expired)
    if ($round['status'] !== 'open')
        jsonResponse(['success'=>false,'error'=>'Round already ended'], 400);

    // The cashout multiplier must be LESS than the crash point
    // If someone submits multiplier=50 on a round that crashed at 1.5, reject it
    if ($multiplier >= (float)$round['crash_at'])
        jsonResponse(['success'=>false,'error'=>'Cashout after crash — rejected'], 400);

    // ─────────────────────────────────────────────────────────────────────────

    // ── VERIFY USER PLACED A BET IN THIS ROUND (Issue #4 fix) ───────────────
    // Without this check any logged-in user could cashout with no bet placed
    $bStmt = $db->prepare(
        "SELECT bet_amount, status FROM pending_bets WHERE user_id=? AND round_id=? LIMIT 1"
    );
    $bStmt->execute([$me['id'], $roundId]);
    $pendingBet = $bStmt->fetch();

    if (!$pendingBet)
        jsonResponse(['success'=>false,'error'=>'No bet found for this round'], 400);
    if ($pendingBet['status'] !== 'pending')
        jsonResponse(['success'=>false,'error'=>'Bet already settled'], 400);

    // Use server-recorded bet amount — never trust client-submitted value
    $bet = (float)$pendingBet['bet_amount'];
    // Recalculate payout with verified server bet amount
    $payout = round($bet * $multiplier, 2);
    // ─────────────────────────────────────────────────────────────────────────

    // ── ATOMIC TRANSACTION — prevents double cashout race condition ──────────
    $db->beginTransaction();

    // ── MARK BET AS CASHED FIRST (Issue #5 fix) ─────────────────────────────
    // The UNIQUE KEY on (user_id, round_id) in pending_bets makes this atomic.
    // A second simultaneous cashout request will find status != 'pending' and fail.
    $markStmt = $db->prepare(
        "UPDATE pending_bets SET status='cashed' WHERE user_id=? AND round_id=? AND status='pending'"
    );
    $markStmt->execute([$me['id'], $roundId]);

    if ($markStmt->rowCount() === 0) {
        $db->rollBack();
        jsonResponse(['success'=>false,'error'=>'Already cashed out'], 400);
    }
    // ─────────────────────────────────────────────────────────────────────────

    // Lock this user's row exclusively — any second simultaneous request
    // will block here until the first transaction completes
    $stmt = $db->prepare("SELECT balance FROM users WHERE id=? LIMIT 1 FOR UPDATE");
    $stmt->execute([$me['id']]);
    $user = $stmt->fetch();

    if (!$user || $user['balance'] < $bet) {
        $db->rollBack();
        jsonResponse(['success'=>false,'error'=>'Insufficient balance']);
    }

    // Bet was already deducted from user at place_bet time.
    // On win: only credit the PROFIT (payout - bet). The bet is already gone.
    $profit = round($payout - $bet, 2);

    $db->prepare("UPDATE users SET balance=balance+?, won=won+? WHERE id=?")
       ->execute([$payout, $payout, $me['id']]);

    // Record game round
    $db->prepare("INSERT INTO game_rounds (user_id,bet_amount,multiplier,payout,result) VALUES (?,?,?,?,'win')")
       ->execute([$me['id'], $bet, $multiplier, $payout]);

    // System fund: debit the profit it owes to the player (win = system loss)
    $db->prepare(
        "INSERT INTO game_fund (source, user_id, amount, note) VALUES ('cashout_win',?,?,?)"
    )->execute([
        $me['id'],
        -$profit,
        "System paid KES {$profit} profit to user #{$me['id']} at {$multiplier}×"
    ]);

    $db->commit();

    // Return updated balance so UI stays in sync
    $balStmt = $db->prepare("SELECT balance FROM users WHERE id=? LIMIT 1");
    $balStmt->execute([$me['id']]);
    $newBal = (float)$balStmt->fetchColumn();

    jsonResponse(['success'=>true, 'payout'=>$payout, 'balance'=>$newBal]);
} catch (Exception $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log($e->getMessage());
    jsonResponse(['success'=>false,'error'=>'Server error'], 500);
}