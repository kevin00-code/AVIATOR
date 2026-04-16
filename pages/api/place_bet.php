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
if (!$data || !validateCSRF($data['csrf'] ?? ''))
    jsonResponse(['success'=>false,'error'=>'Security validation failed'], 403);

$action   = $data['action']   ?? 'place';
$bet      = sanitizeFloat($data['bet']      ?? 0);
$round_id = (int)($data['round_id']         ?? 0);

$db = getDB();

// ─────────────────────────────────────────────────────────────
//  CANCEL BET — user cancels before round goes live
// ─────────────────────────────────────────────────────────────
if ($action === 'cancel') {
    if ($round_id < 1)
        jsonResponse(['success'=>false,'error'=>'Invalid round'], 400);
    try {
        $db->beginTransaction();

        // Only allow cancel if bet is still pending (not flying/settled)
        $stmt = $db->prepare(
            "SELECT id, bet_amount, status FROM pending_bets
             WHERE user_id=? AND round_id=? LIMIT 1 FOR UPDATE"
        );
        $stmt->execute([$me['id'], $round_id]);
        $pb = $stmt->fetch();

        if (!$pb || $pb['status'] !== 'pending') {
            $db->rollBack();
            jsonResponse(['success'=>false,'error'=>'No cancellable bet found']);
        }

        // Check round is still in countdown (not flying)
        $rStmt = $db->prepare("SELECT status, started_at FROM game_rounds_active WHERE id=? LIMIT 1");
        $rStmt->execute([$round_id]);
        $round = $rStmt->fetch();

        if (!$round || ($round['status'] === 'open' && $round['started_at'] !== null)) {
            $db->rollBack();
            jsonResponse(['success'=>false,'error'=>'Round already live — cannot cancel']);
        }

        // Refund the bet
        $db->prepare("UPDATE users SET balance=balance+? WHERE id=?")
           ->execute([$pb['bet_amount'], $me['id']]);

        // Mark bet cancelled
        $db->prepare("UPDATE pending_bets SET status='cancelled' WHERE id=?")
           ->execute([$pb['id']]);

        $db->commit();

        $balStmt = $db->prepare("SELECT balance FROM users WHERE id=? LIMIT 1");
        $balStmt->execute([$me['id']]);
        $newBal = (float)$balStmt->fetchColumn();

        jsonResponse(['success'=>true, 'balance'=>$newBal, 'message'=>'Bet cancelled and refunded']);

    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('cancel_bet: '.$e->getMessage());
        jsonResponse(['success'=>false,'error'=>'Server error'], 500);
    }
}

// ─────────────────────────────────────────────────────────────
//  PLACE BET — during countdown OR queued for next round
// ─────────────────────────────────────────────────────────────
if ($bet < 10 || $bet > 100000)
    jsonResponse(['success'=>false,'error'=>'Invalid bet amount'], 400);
if ($round_id < 1)
    jsonResponse(['success'=>false,'error'=>'Invalid round'], 400);

try {
    $db->beginTransaction();

    // Lock user row
    $stmt = $db->prepare("SELECT balance FROM users WHERE id=? LIMIT 1 FOR UPDATE");
    $stmt->execute([$me['id']]);
    $user = $stmt->fetch();

    if (!$user) {
        $db->rollBack();
        jsonResponse(['success'=>false,'error'=>'User not found'], 400);
    }

    if ($user['balance'] <= 0) {
        $db->rollBack();
        jsonResponse(['success'=>false,'error'=>'fund_required','message'=>'Your balance is zero. Please deposit to continue playing.'], 402);
    }

    if ($user['balance'] < $bet) {
        $db->rollBack();
        jsonResponse(['success'=>false,'error'=>'fund_required','message'=>'Insufficient balance. Please deposit KES '.number_format($bet - $user['balance'], 2).' more to place this bet.'], 402);
    }

    // No duplicate bets per round
    $chk = $db->prepare("SELECT id FROM pending_bets WHERE user_id=? AND round_id=? AND status IN ('pending','queued') LIMIT 1");
    $chk->execute([$me['id'], $round_id]);
    if ($chk->fetch()) {
        $db->rollBack();
        jsonResponse(['success'=>false,'error'=>'Bet already placed for this round']);
    }

    // Check round status — countdown = place now, flying = queue for next round
    $rnd = $db->prepare("SELECT status, started_at FROM game_rounds_active WHERE id=? LIMIT 1");
    $rnd->execute([$round_id]);
    $round = $rnd->fetch();

    // Round is 'flying' if started_at is set AND status is still 'open'
    $isQueued = false;
    if (!$round || $round['status'] !== 'open') {
        $isQueued = true; // round ended, queue for next
    } elseif (!empty($round['started_at'])) {
        $isQueued = true; // round already live, queue for next
    }

    // Deduct balance immediately
    $db->prepare("UPDATE users SET balance=balance-? WHERE id=?")->execute([$bet, $me['id']]);

    // status='pending' if countdown (will be active this round)
    // status='queued'  if flying (will activate next round)
    $betStatus = $isQueued ? 'queued' : 'pending';
    $db->prepare("INSERT INTO pending_bets (user_id, round_id, bet_amount, status) VALUES (?,?,?,?)")
       ->execute([$me['id'], $round_id, $bet, $betStatus]);

    $db->commit();

    $balStmt = $db->prepare("SELECT balance FROM users WHERE id=? LIMIT 1");
    $balStmt->execute([$me['id']]);
    $newBal = (float)$balStmt->fetchColumn();

    jsonResponse([
        'success' => true,
        'balance' => $newBal,
        'queued'  => $isQueued,
        'message' => $isQueued ? 'Bet queued for next round' : 'Bet placed'
    ]);

} catch (Exception $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('place_bet: '.$e->getMessage());
    jsonResponse(['success'=>false,'error'=>'Server error'], 500);
}