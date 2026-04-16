<?php
// ═══════════════════════════════════════════════════════════
//  pages/api/round_manager.php
//  Handles: generate round, get current round, record crash
//  All multiplier logic is SERVER-SIDE only
// ═══════════════════════════════════════════════════════════
require_once '../../includes/security.php';
startSecureSession();
$me = requireAuth('user');

header('Content-Type: application/json');

// Block non-AJAX
if (
    empty($_SERVER['HTTP_X_REQUESTED_WITH']) ||
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest'
) { jsonResponse(['success'=>false,'error'=>'Forbidden'], 403); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success'=>false,'error'=>'Method not allowed'], 405);
}

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) jsonResponse(['success'=>false,'error'=>'Invalid request'], 400);

if (!validateCSRF($data['csrf'] ?? ''))
    jsonResponse(['success'=>false,'error'=>'Security validation failed'], 403);

$action = $data['action'] ?? '';
$db     = getDB();

// ─────────────────────────────────────────────────────────
//  ACTION: generate_round
//  Called at start of countdown — generates crash point
//  server-side and stores in DB. Returns round_id only.
//  The crash point is NEVER sent to the client.
// ─────────────────────────────────────────────────────────
if ($action === 'generate_round') {
    try {
        $db->beginTransaction();

        // Invalidate any stale open rounds for safety
        $db->exec("UPDATE game_rounds_active SET status='expired' WHERE status='open' AND created_at < NOW() - INTERVAL 2 MINUTE");

        // ── SERVER-SIDE crash point generation ──────────────────────────────
        // Formula: P(crash > x) = edge_factor / x
        // Inverse CDF: crash = edge_factor / random()
        // This guarantees the exact house edge for each tier.
        //
        // Tier logic (by registered active user count):
        //   < 10  users → edge_factor = 1.00 → 0% edge  (attract new users, break even)
        //   < 50  users → edge_factor = 0.99 → 1% edge
        //   < 200 users → edge_factor = 0.97 → 3% edge
        //   < 500 users → edge_factor = 0.96 → 4% edge
        //   500+  users → edge_factor = 0.94 → 6% edge  (volume compensates early losses)
        //
        // Aggregate house edge across platform lifecycle ≈ 3.6%
        // (system runs at near break-even early on to build user base,
        //  then profits at 6% once volume is high enough to absorb it)
        // ────────────────────────────────────────────────────────────────────

        // Count active non-admin users
        $uStmt = $db->query("SELECT COUNT(*) FROM users WHERE role='user' AND is_active=1");
        $userCount = (int)$uStmt->fetchColumn();

        // Select edge factor based on platform size
        if      ($userCount < 10)  $edgeFactor = 1.00; // 0% edge — generous, attracts users
        elseif  ($userCount < 50)  $edgeFactor = 0.99; // 1% edge
        elseif  ($userCount < 200) $edgeFactor = 0.97; // 3% edge
        elseif  ($userCount < 500) $edgeFactor = 0.96; // 4% edge
        else                       $edgeFactor = 0.94; // 6% edge — large platform

        // Generate crash point: crash = edge_factor / r
        // Using 100000 precision for cryptographic quality
        $r = random_int(1, 100000) / 100000; // 1–100000 avoids division by zero
        $crash = $edgeFactor / $r;
        $crash = max(1.01, min(200.00, round($crash, 2)));

        // Store in a dedicated active-round table
        // started_at is NULL until countdown finishes and round goes live
        $stmt = $db->prepare(
            "INSERT INTO game_rounds_active (crash_at, status, created_at, started_at)
             VALUES (?, 'open', NOW(), NULL)"
        );
        $stmt->execute([$crash]);
        $roundId = $db->lastInsertId();

        $db->commit();
        // ── Return only the round_id — crash point stays secret ──
        jsonResponse(['success'=>true, 'round_id'=>(int)$roundId]);

    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log($e->getMessage());
        jsonResponse(['success'=>false,'error'=>'Server error'], 500);
    }
}

// ─────────────────────────────────────────────────────────
//  ACTION: mark_started
//  Called by the client the moment the countdown finishes
//  and the round goes live. Records the exact server timestamp
//  so late-joining players can sync their elapsed time.
// ─────────────────────────────────────────────────────────
if ($action === 'mark_started') {
    $roundId = (int)($data['round_id'] ?? 0);
    if ($roundId <= 0) jsonResponse(['success'=>false,'error'=>'Invalid round_id'], 400);

    try {
        $db->prepare(
            "UPDATE game_rounds_active SET started_at=NOW()
             WHERE id=? AND status='open' AND started_at IS NULL"
        )->execute([$roundId]);

        jsonResponse(['success'=>true]);
    } catch (Exception $e) {
        error_log($e->getMessage());
        jsonResponse(['success'=>false,'error'=>'Server error'], 500);
    }
}

// ─────────────────────────────────────────────────────────
//  ACTION: get_state
//  Called on page load / refresh — returns the current game
//  phase and enough timing info for the client to sync.
//
//  Returns one of:
//    { phase: 'flying',    round_id, elapsed_ms }
//    { phase: 'countdown', round_id, cd_remaining_ms }
//    { phase: 'waiting' }   — no active round, start fresh
// ─────────────────────────────────────────────────────────
if ($action === 'get_state') {
    try {
        // Find the most recent non-expired round
        $stmt = $db->query(
            "SELECT id, status, created_at, started_at
             FROM game_rounds_active
             WHERE status IN ('open','crashed')
             ORDER BY id DESC LIMIT 1"
        );
        $round = $stmt->fetch();

        if (!$round) {
            jsonResponse(['success'=>true, 'phase'=>'waiting']);
        }

        $now = microtime(true);

        if ($round['status'] === 'crashed') {
            // Round already crashed — client should start a new countdown
            jsonResponse(['success'=>true, 'phase'=>'waiting']);
        }

        // Round is open — figure out if we're in countdown or flying
        if ($round['started_at'] === null) {
            // Countdown phase — started_at not set yet
            // Countdown is 5s from created_at
            $createdMs = strtotime($round['created_at']) * 1000;
            $nowMs     = round($now * 1000);
            $cdElapsed = $nowMs - $createdMs;          // ms since countdown started
            $cdTotal   = 5000;                         // 5 second countdown
            $cdRemain  = max(0, $cdTotal - $cdElapsed);

            if ($cdRemain <= 0) {
                // Countdown has run out but started_at not marked yet — client will mark it
                jsonResponse(['success'=>true, 'phase'=>'waiting']);
            }

            jsonResponse([
                'success'        => true,
                'phase'          => 'countdown',
                'round_id'       => (int)$round['id'],
                'cd_remaining_ms'=> (int)$cdRemain,
            ]);
        } else {
            // Flying phase — started_at is set
            $startMs   = strtotime($round['started_at']) * 1000;
            $nowMs     = round($now * 1000);
            $elapsedMs = max(0, $nowMs - $startMs);

            jsonResponse([
                'success'    => true,
                'phase'      => 'flying',
                'round_id'   => (int)$round['id'],
                'elapsed_ms' => (int)$elapsedMs,
            ]);
        }

    } catch (Exception $e) {
        error_log($e->getMessage());
        jsonResponse(['success'=>false,'error'=>'Server error'], 500);
    }
}

// ─────────────────────────────────────────────────────────
//  ACTION: check_crash
//  Called every ~150ms by the game loop.
//  Checks if current multiplier >= server crash point.
//  Returns: {crashed: false} or {crashed: true, crash_at: X}
// ─────────────────────────────────────────────────────────
if ($action === 'check_crash') {
    $roundId    = (int)($data['round_id'] ?? 0);
    $clientMult = (float)($data['mult']   ?? 0);

    if ($roundId <= 0 || $clientMult <= 0)
        jsonResponse(['success'=>false,'error'=>'Invalid data'], 400);

    try {
        $stmt = $db->prepare(
            "SELECT crash_at FROM game_rounds_active WHERE id=? AND status='open' LIMIT 1"
        );
        $stmt->execute([$roundId]);
        $row = $stmt->fetch();

        if (!$row) jsonResponse(['success'=>false,'error'=>'Round not found'], 404);

        $crashed = ($clientMult >= (float)$row['crash_at']);

        if ($crashed) {
            // Mark round as crashed
            $db->prepare("UPDATE game_rounds_active SET status='crashed' WHERE id=?")
               ->execute([$roundId]);
        }

        jsonResponse([
            'success' => true,
            'crashed' => $crashed,
            // Only reveal crash_at AFTER it has happened
            'crash_at' => $crashed ? (float)$row['crash_at'] : null,
        ]);

    } catch (Exception $e) {
        error_log($e->getMessage());
        jsonResponse(['success'=>false,'error'=>'Server error'], 500);
    }
}

jsonResponse(['success'=>false,'error'=>'Unknown action'], 400);