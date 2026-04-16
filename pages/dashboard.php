<?php
require_once '../includes/security.php';
startSecureSession();
$me = requireAuth('user');
trackVisit('dashboard');

$db   = getDB();

// ── AJAX: save round result (crash) ──────────────────────────────────────────
if (
  $_SERVER['REQUEST_METHOD'] === 'POST' &&
  !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
  strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
) {
  header('Content-Type: application/json');
  $data = json_decode(file_get_contents('php://input'), true);

  if (!$data || !validateCSRF($data['csrf'] ?? '')) {
    echo json_encode(['success'=>false,'error'=>'Security validation failed']); exit;
  }

  $multiplier = sanitizeFloat($data['multiplier'] ?? 0);
  if ($multiplier < 1.00 || $multiplier > 200) {
    echo json_encode(['success'=>false,'error'=>'Invalid multiplier']); exit;
  }

  try {
    $db->prepare("INSERT INTO game_rounds (user_id, bet_amount, multiplier, payout, result) VALUES (?, 0, ?, 0, 'crash')")
       ->execute([$me['id'], $multiplier]);
    $rounds = $db->query("SELECT multiplier FROM game_rounds ORDER BY played_at DESC LIMIT 20")->fetchAll(PDO::FETCH_COLUMN);
    echo json_encode(['success'=>true, 'rounds'=> array_reverse($rounds)]);
  } catch (Exception $e) {
    echo json_encode(['success'=>false,'error'=>'Server error']);
  }
  exit;
}
// ─────────────────────────────────────────────────────────────────────────────
$stmt = $db->prepare("SELECT * FROM users WHERE id=? LIMIT 1");
$stmt->execute([$me['id']]);
$user = $stmt->fetch();

$deposits = []; $myBetsData = []; $liveWins = []; $allRounds = [];
try {
    $deps = $db->prepare("SELECT * FROM deposits WHERE user_id=? ORDER BY created_at DESC LIMIT 20");
    $deps->execute([$user['id']]);
    $deposits = $deps->fetchAll();
} catch(Exception $e) {}

try {
    $myBets = $db->prepare("SELECT bet_amount,multiplier,payout,result,played_at FROM game_rounds WHERE user_id=? AND bet_amount > 0 ORDER BY played_at DESC LIMIT 30");
    $myBets->execute([$user['id']]);
    $myBetsData = $myBets->fetchAll();
} catch(Exception $e) {}

try {
    $liveWins = $db->query("
        SELECT u.username, g.bet_amount, g.multiplier, g.payout, g.played_at
        FROM game_rounds g JOIN users u ON g.user_id=u.id
        WHERE g.result='win'
        ORDER BY g.played_at DESC LIMIT 30
    ")->fetchAll();
    $allRounds = $db->query("SELECT multiplier FROM game_rounds ORDER BY played_at DESC LIMIT 15")->fetchAll();
} catch(Exception $e) {}

$avatarLetter = strtoupper(substr($user['username'],0,1));
$avatarClass  = ['avc-r','avc-b','avc-g','avc-p','avc-o'][crc32($user['username'])%5];

// ── Withdrawal settings (safe - new tables may not exist yet) ──
$wCount = 0; $nextWNo = 1; $thisFee = 0; $feePct = 0; $settings = [];
try {
    $wStmt = $db->prepare("SELECT COUNT(*) FROM withdrawals WHERE user_id=? AND status='completed'");
    $wStmt->execute([$user['id']]);
    $wCount  = (int)$wStmt->fetchColumn();
    $nextWNo = $wCount + 1;
    $sRows   = $db->query("SELECT setting_key,setting_value FROM admin_settings")->fetchAll();
    foreach($sRows as $sr) $settings[$sr['setting_key']] = $sr['setting_value'];
    // Tiered fee by amount — fee shown to user is a placeholder until they enter amount
    // Actual fee is computed in withdraw.php using the same tiers
    $thisFee = 0; // will be calculated per-amount in JS fee preview
} catch(Exception $e) { /* tables may not exist yet - withdrawals feature disabled */ }
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0">
<meta http-equiv="X-Frame-Options" content="DENY">
<title>BET AVIATOR — Play</title>
<meta name="robots" content="noindex, nofollow">
<link rel="stylesheet" href="../assets/css/styles.css">
</head>
<body class="page-dashboard">

<!-- BACKGROUND ATMOSPHERE -->
<div class="space-bg"></div>
<div class="stars" id="stars"></div>
<div class="grid-overlay"></div>
<div class="plane-container">
  <div class="plane p1">✈️</div>
  <div class="plane p2">✈️</div>
  <div class="plane p3">✈️</div>
  <div class="plane p4">✈️</div>
  <div class="plane p5">✈️</div>
</div>

<!-- DEPOSIT MODAL -->
<div class="modal-bg" id="depModal">
  <div class="modal-sheet">
    <div class="sheet-handle"></div>
    <div class="sheet-title">💰 DEPOSIT FUNDS</div>
    <form id="depForm">
      <?= csrfField() ?>
      <div class="form-group">
        <label class="form-label">M-Pesa Phone</label>
        <div class="input-wrap"><span class="input-ico">📱</span>
          <input class="form-input" type="tel" id="depPhone" placeholder="+254 7XX XXX XXX" maxlength="15">
        </div>
        <div class="field-err" id="errPhone">Enter a valid phone number</div>
      </div>
      <div class="form-group">
        <label class="form-label">Amount (KES) — Min <?= MIN_DEPOSIT ?></label>
        <div class="input-wrap"><span class="input-ico">💵</span>
          <input class="form-input" type="number" id="depAmt" placeholder="Enter amount" min="<?= MIN_DEPOSIT ?>" step="1">
        </div>
        <div class="field-err" id="errAmt">Minimum KES <?= MIN_DEPOSIT ?></div>
      </div>
      <button class="btn btn-success w-full" type="button" id="depBtn" onclick="submitDeposit()">
        <span id="depBtnTxt">📲 SEND M-PESA REQUEST</span>
      </button>
    </form>
    <div id="depProc" style="display:none;text-align:center;padding:10px 0">
      <div style="font-size:50px;margin-bottom:12px">📲</div>
      <p style="font-family:var(--font-hd);letter-spacing:2px;font-size:.9rem;color:var(--t1)">CHECK YOUR PHONE</p>
      <p style="color:var(--t3);font-size:.82rem;margin-top:6px">Enter M-Pesa PIN to confirm</p>
      <div class="dots" style="margin-top:14px"><div class="dot"></div><div class="dot"></div><div class="dot"></div></div>
    </div>
    <button class="btn btn-outline w-full" style="margin-top:10px" onclick="closeModal('depModal')">Cancel</button>
  </div>
</div>

<!-- PROFILE MODAL -->
<div class="modal-bg" id="profModal">
  <div class="modal-sheet">
    <div class="sheet-handle"></div>
    <div style="text-align:center;margin-bottom:16px">
      <div style="width:64px;height:64px;border-radius:50%;background:linear-gradient(135deg,var(--red),var(--orange));display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:700;margin:0 auto 10px"><?= htmlspecialchars($avatarLetter) ?></div>
      <div style="font-family:var(--font-hd);font-size:1.1rem;font-weight:700"><?= htmlspecialchars($user['username']) ?></div>
      <div style="color:var(--t3);font-size:.8rem;margin-top:3px">📧 <?= htmlspecialchars($user['email']) ?></div>
      <div style="color:var(--t3);font-size:.8rem;margin-top:2px">📱 <?= htmlspecialchars($user['phone']) ?></div>
    </div>
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:18px">
      <div style="background:rgba(255,255,255,.04);border-radius:10px;padding:12px;text-align:center">
        <div style="font-family:var(--font-hd);font-size:.85rem;font-weight:700">KES <?= number_format($user['balance'],2) ?></div>
        <div style="font-size:.58rem;color:var(--t3);margin-top:3px;letter-spacing:1px">BALANCE</div>
      </div>
      <div style="background:rgba(255,255,255,.04);border-radius:10px;padding:12px;text-align:center">
        <div style="font-family:var(--font-hd);font-size:.85rem;font-weight:700;color:var(--cyan)">KES <?= number_format($user['deposited'],2) ?></div>
        <div style="font-size:.58rem;color:var(--t3);margin-top:3px;letter-spacing:1px">DEPOSITED</div>
      </div>
      <div style="background:rgba(255,255,255,.04);border-radius:10px;padding:12px;text-align:center">
        <div style="font-family:var(--font-hd);font-size:.85rem;font-weight:700;color:var(--gold)">KES <?= number_format($user['won'],2) ?></div>
        <div style="font-size:.58rem;color:var(--t3);margin-top:3px;letter-spacing:1px">WON</div>
      </div>
    </div>
    <button class="btn btn-success w-full" onclick="openModal('depModal');closeModal('profModal')">💰 Deposit</button>
    <a href="logout.php" class="btn btn-outline w-full" style="display:flex;justify-content:center;margin-top:8px">🚪 Logout</a>
    <button class="btn btn-outline w-full" style="margin-top:8px" onclick="closeModal('profModal')">✕ Close</button>
  </div>
</div>

<!-- ══════════════════════════════════════════════════ -->
<!-- PAGE                                              -->
<!-- ══════════════════════════════════════════════════ -->

<!-- TOPBAR (full width, outside layout) -->
<div class="topbar">
  <div class="t-logo">
    <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
      <path d="M21 16v-2l-8-5V3.5c0-.83-.67-1.5-1.5-1.5S10 2.67 10 3.5V9l-8 5v2l8-2.5V19l-2 1.5V22l3.5-1 3.5 1v-1.5L13 19v-5.5l8 2.5z"/>
    </svg>
    BET AVIATOR
  </div>
  <div class="t-right">
    <div class="t-bal"><span>KES</span> <strong id="balDisplay"><?= number_format($user['balance'],2) ?></strong></div>
    <button class="t-dep" onclick="openModal('depModal')">+ DEPOSIT</button>
    <button id="muteBtn" onclick="toggleMute()" style="background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.12);color:var(--t1);border-radius:50%;width:34px;height:34px;font-size:16px;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:var(--trans)" title="Mute/Unmute">🔊</button>
    <div class="t-avatar" onclick="openModal('profModal')"><?= htmlspecialchars($avatarLetter) ?></div>
  </div>
</div>

<!-- HISTORY CHIPS (full width) -->
<div class="hist-strip" id="histStrip">
  <?php
  foreach(array_reverse($allRounds) as $r):
    $m=(float)$r['multiplier'];
    $c=$m<2?'low':($m<5?'mid':($m<20?'high':'mega'));
  ?><div class="hchip <?= $c ?>"><?= number_format($m,2) ?>×</div><?php endforeach; ?>
  <?php if(empty($allRounds)): ?><span style="color:var(--t3);font-size:.72rem;font-family:var(--font-mono)">No rounds yet</span><?php endif; ?>
</div>

<!-- PAGE LAYOUT -->
<div class="page-layout">

  <!-- ══ LEFT SIDE PANEL ══ -->
  <div class="side-col left" id="leftCol">
    <div class="side-inner left-inner">
      <div class="side-sect-title">🏆 RECENT WINS</div>
      <div class="side-wins" id="leftWins">
        <?php
        $sw = array_slice($liveWins, 0, 6);
        $avc = ['avc-r','avc-b','avc-g','avc-p','avc-o'];
        $dels = ['0s','0.7s','1.4s','2.1s','2.8s','3.5s'];
        $durs = ['3.6s','4.1s','3.3s','4.4s','3.8s','4.2s'];

        // If no real wins yet, show realistic bot wins so panel is never empty
        if(empty($sw)){
          $sw = [
            ['username'=>'Kamau***',    'bet_amount'=>500,  'multiplier'=>8.45, 'payout'=>4225.00],
            ['username'=>'Wanjiru***',  'bet_amount'=>200,  'multiplier'=>3.20, 'payout'=>640.00],
            ['username'=>'B***o',       'bet_amount'=>1000, 'multiplier'=>2.15, 'payout'=>2150.00],
            ['username'=>'Abel***',    'bet_amount'=>10,  'multiplier'=>1.30, 'payout'=>100.00],
            ['username'=>'Omondi***',   'bet_amount'=>300,  'multiplier'=>12.50,'payout'=>3750.00],
            ['username'=>'P**p',        'bet_amount'=>10,  'multiplier'=>1.00, 'payout'=>40.00],
            ['username'=>'Mutua***',    'bet_amount'=>30,  'multiplier'=>3.00, 'payout'=>100.00],
            ['username'=>'Achieng***',  'bet_amount'=>100,  'multiplier'=>1.85, 'payout'=>185.00],
            ['username'=>'Mutua***',    'bet_amount'=>750,  'multiplier'=>5.30, 'payout'=>3975.00],
            ['username'=>'Jane***',    'bet_amount'=>10,  'multiplier'=>1.30, 'payout'=>100.00],
          ];
        }
        foreach($sw as $i=>$w):
          $sm=(float)$w['multiplier'];
          $sc=$sm<2?'low':($sm<5?'mid':($sm<20?'high':'mega'));
          $smc=['low'=>'#ff6b6b','mid'=>'#ffc107','high'=>'#00e676','mega'=>'#00d4ff'];
          $uname = isset($w['played_at'])
            ? htmlspecialchars(substr($w['username'],0,1).'***'.substr($w['username'],-1))
            : htmlspecialchars($w['username']);
        ?>
        <div class="sw-card" style="--dur:<?= $durs[$i] ?>;--del:<?= $dels[$i] ?>">
          <div class="sw-top">
            <span class="sw-user"><?= $uname ?></span>
            <span class="sw-mult hchip <?= $sc ?>" style="color:<?= $smc[$sc] ?>;font-size:.62rem"><?= number_format($sm,2) ?>×</span>
          </div>
          <div class="sw-payout">KES <?= number_format($w['payout'],2) ?></div>
          <div class="sw-bet">Bet KES <?= number_format($w['bet_amount'],2) ?></div>
        </div>
        <?php endforeach; ?>
      </div>
      <!-- Animated planes canvas -->
      <div class="side-canvas-box">
        <canvas id="leftSideCanvas"></canvas>
      </div>
    </div>
  </div>

  <!-- ══ CENTER COLUMN ══ -->
  <div class="center-col">

    <!-- GAME CANVAS -->
    <div class="game-area">
      <canvas id="gameCanvas" height="240"></canvas>
      <div class="canvas-status" id="cStatus">WAITING FOR NEXT ROUND...</div>
      <div class="canvas-mult" id="cMult"></div>
    </div>

    <!-- BET PANEL -->
    <div class="bet-panel">
      <div class="mode-row">
        <button class="mode-btn active" id="modeAuto" onclick="setMode('auto')">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
          AUTO <span class="mode-dot"></span>
        </button>
        <div class="cash-target">
          <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="flex-shrink:0;color:var(--t3)"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>
          <span style="font-size:.65rem;color:var(--t3);font-family:var(--font-hd);letter-spacing:1px;flex-shrink:0">CASH @</span>
          <input type="number" id="autoCashout" value="2.00" min="1.01" step="0.01">
          <span style="color:var(--t3);font-size:.75rem">×</span>
          <button class="cash-x" onclick="document.getElementById('autoCashout').value=''">✕</button>
        </div>
      </div>
      <div class="bet-row">
        <div class="bet-stepper">
          <button class="step-btn" onclick="adjBet(-10)">−</button>
          <input type="number" id="betAmount" value="50" min="10" step="10">
          <button class="step-btn" onclick="adjBet(10)">+</button>
        </div>
      </div>
      <div class="action-row">
        <button class="main-btn bet" id="mainBtn" onclick="handleMain()">BET</button>
        <button class="cashout-btn" id="cashoutBtn" onclick="cashOut()" style="display:none">
          💰 CASH OUT
        </button>
      </div>
      <div class="quick-row">
        <button class="q-btn" onclick="setBet(10)">10</button>
        <button class="q-btn" onclick="setBet(20)">20</button>
        <button class="q-btn" onclick="setBet(50)">50</button>
        <button class="q-btn" onclick="setBet(100)">100</button>
      </div>
    </div>
    <div class="bet-msg" id="betMsg"></div>

    <!-- TAB PANELS OVERLAY -->
    <div class="tab-panels-overlay" id="tabOverlay" onclick="closeTabOverlay(event)">
      <div class="tab-panels">
        <div class="tab-panel-handle" onclick="switchTab('game')"></div>
        <div class="t-panel active" id="panel-game"></div>

      <!-- BETS -->
      <div class="t-panel" id="panel-bets">
        <div class="panel-tabs">
          <button class="p-tab active" onclick="subTab('bets',0)">ALL BETS</button>
          <button class="p-tab" onclick="subTab('bets',1)">MY BETS</button>
        </div>
        <div class="p-sub active" id="bets-0">
          <div class="wins-feed" id="allBetsFeed">
            <?php if(empty($liveWins)): ?>
            <div style="text-align:center;color:var(--t3);padding:30px;font-size:.85rem">No wins yet — be the first!</div>
            <?php else: foreach($liveWins as $w):
              $avc2=['avc-r','avc-b','avc-g','avc-p','avc-o'];
              $ac=$avc2[crc32($w['username'])%5];
              $wm=(float)$w['multiplier'];
              $wc=$wm<2?'low':($wm<5?'mid':($wm<20?'high':'mega'));
              $wcc=['low'=>'#ff6b6b','mid'=>'#ffc107','high'=>'#00e676','mega'=>'#00d4ff'];
            ?>
            <div class="win-row">
              <div class="win-left">
                <div class="win-av <?= $ac ?>"><?= strtoupper(substr($w['username'],0,1)) ?></div>
                <div>
                  <div class="win-name"><?= htmlspecialchars(substr($w['username'],0,1).str_repeat('*',max(1,strlen($w['username'])-2)).substr($w['username'],-1)) ?></div>
                  <div class="win-info">KES <?= number_format($w['bet_amount'],2) ?> · <?= date('H:i',strtotime($w['played_at'])) ?></div>
                </div>
              </div>
              <div class="win-right">
                <div class="hchip <?= $wc ?>" style="color:<?= $wcc[$wc] ?>;font-size:.65rem;margin-bottom:3px"><?= number_format($wm,2) ?>×</div>
                <div class="win-payout">KES <?= number_format($w['payout'],2) ?></div>
              </div>
            </div>
            <?php endforeach; endif; ?>
          </div>
        </div>
        <div class="p-sub" id="bets-1">
          <?php if(empty($myBetsData)): ?>
          <div class="my-bets-ph">
            <div style="font-size:2rem;opacity:.3">🎮</div>
            <div style="font-family:var(--font-hd);font-size:.65rem;letter-spacing:2px;color:rgba(255,255,255,.25);margin-top:6px">NO BETS YET</div>
            <div style="font-size:.72rem;color:var(--t3);margin-top:4px">Place a bet to see your history</div>
          </div>
          <?php else: ?>
          <div class="my-bets-list">
            <?php foreach($myBetsData as $b):
              $bm=(float)$b['multiplier'];
              $isWin=$b['result']==='win';
              $bc=$bm<2?'low':($bm<5?'mid':($bm<20?'high':'mega'));
              $bcc=['low'=>'#ff6b6b','mid'=>'#ffc107','high'=>'#00e676','mega'=>'#00d4ff'];
            ?>
            <div class="mb-row <?= $isWin?'mb-win':'mb-loss' ?>">
              <div class="mb-left">
                <div class="mb-result-icon"><?= $isWin?'✅':'💥' ?></div>
                <div>
                  <div class="mb-label"><?= $isWin?'CASHED OUT':'CRASHED' ?></div>
                  <div class="mb-time"><?= isset($b['played_at'])?date('d M · H:i',strtotime($b['played_at'])):'' ?></div>
                </div>
              </div>
              <div class="mb-mid">
                <div class="mb-bet">Bet: <strong>KES <?= number_format($b['bet_amount'],2) ?></strong></div>
                <?php if($isWin): ?>
                <span class="hchip <?= $bc ?>" style="color:<?= $bcc[$bc] ?>;font-size:.58rem"><?= number_format($bm,2) ?>×</span>
                <?php endif; ?>
              </div>
              <div class="mb-right">
                <div class="mb-payout <?= $isWin?'mb-payout-win':'mb-payout-loss' ?>">
                  <?= $isWin?'+':'-' ?>KES <?= $isWin?number_format($b['payout'],2):number_format($b['bet_amount'],2) ?>
                </div>
                <?php if($isWin): ?>
                <div class="mb-profit">profit: KES <?= number_format($b['payout']-$b['bet_amount'],2) ?></div>
                <?php endif; ?>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- WALLET -->
      <div class="t-panel" id="panel-wallet">
        <div class="wal-card">
          <div style="font-family:var(--font-hd);font-size:.6rem;letter-spacing:2px;color:var(--t3)">MY BALANCE</div>
          <div class="wal-bal">KES <span id="walBalDisplay"><?= number_format($user['balance'],2) ?></span></div>
          <div class="wal-stats">
            <div class="ws"><div class="ws-v" style="color:var(--cyan)">KES <?= number_format($user['deposited'],2) ?></div><div class="ws-l">Total Deposited</div></div>
            <div class="ws"><div class="ws-v" style="color:var(--gold)">KES <?= number_format($user['won'],2) ?></div><div class="ws-l">Total Won</div></div>
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:12px">
            <button class="btn btn-success" onclick="openModal('depModal')">+ DEPOSIT</button>
            <button class="btn" style="background:linear-gradient(135deg,#7c3aed,#a855f7);color:#fff;border:none;border-radius:10px;padding:10px;font-family:var(--font-hd);font-size:.7rem;font-weight:700;letter-spacing:1px;cursor:pointer" onclick="openWithdrawPanel()">💸 WITHDRAW</button>
          </div>
        </div>

        <!-- WITHDRAW FORM -->
        <div id="withdrawPanel" style="display:none">
          <div class="s-title">WITHDRAW FUNDS</div>

          <div style="background:rgba(<?= $thisFee > 0 ? '255,193,7' : '0,230,118' ?>,.08);border:1px solid rgba(<?= $thisFee > 0 ? '255,193,7' : '0,230,118' ?>,.2);border-radius:10px;padding:12px 14px;margin-bottom:14px;font-size:.72rem;font-family:var(--font-mono);color:rgba(255,255,255,.6);line-height:1.7">
            <?php if(true): // Fee info always shown — tiered by amount ?>
            ℹ️ This is your <strong style="color:var(--gold)">#<?= $nextWNo ?></strong> withdrawal.<br>
            Platform fee is <strong style="color:var(--gold)">tiered by amount:</strong><br>
            KES 101–499 → <strong style="color:var(--gold)">9.96%</strong> &nbsp;|&nbsp;
            KES 500–999 → <strong style="color:var(--gold)">10%</strong> &nbsp;|&nbsp;
            KES 1,000+ → <strong style="color:var(--gold)">13%</strong><br>
            <span style="font-size:.68rem;color:rgba(255,255,255,.35)">Fee goes to the game prize fund.</span>
            <?php else: ?>
            ✅ <strong style="color:var(--green)">No fee</strong> on this withdrawal (#<?= $nextWNo ?> of <?= $freeCount ?> free).
            <?php endif; ?>
          </div>
          <div class="form-group" style="margin-bottom:12px">
            <label class="form-label" style="font-size:.65rem">AMOUNT (KES)</label>
            <input class="form-input" type="number" id="wAmount" placeholder="Min KES 10" min="10" step="1">
            <?php if($thisFee > 0): ?>
            <div id="wFeePreview" style="font-size:.68rem;color:var(--gold);margin-top:5px;font-family:var(--font-mono)"></div>
            <?php endif; ?>
          </div>
          <div class="form-group" style="margin-bottom:12px">
            <label class="form-label" style="font-size:.65rem">PHONE NUMBER</label>
            <input class="form-input" type="tel" id="wPhone" value="<?= htmlspecialchars($user['phone']) ?>" placeholder="+254 7XX XXX XXX">
          </div>
          <div class="form-group" style="margin-bottom:14px">
            <label class="form-label" style="font-size:.65rem">METHOD</label>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
              <button class="method-btn active" id="wMpesa" onclick="setMethod('mpesa')">📱 M-PESA</button>
              <button class="method-btn" id="wAirtel" onclick="setMethod('airtel')">📶 AIRTEL</button>
            </div>
          </div>
          <button class="btn btn-primary w-full" id="wBtn" onclick="doWithdraw()">💸 WITHDRAW NOW</button>
          <div id="wMsg" style="text-align:center;padding:8px;font-size:.75rem;font-family:var(--font-mono);min-height:28px;color:var(--t3)"></div>
          <button onclick="document.getElementById('withdrawPanel').style.display='none';document.getElementById('withdrawBtn').style.display='block'" style="background:none;border:none;color:rgba(255,255,255,.3);font-size:.7rem;cursor:pointer;width:100%;margin-top:4px">✕ Cancel</button>
        </div>

        <div class="s-title" style="margin-top:8px">DEPOSIT HISTORY</div>
        <?php if(empty($deposits)): ?>
        <div style="text-align:center;color:var(--t3);padding:24px;font-size:.85rem">No deposits yet.</div>
        <?php else: foreach($deposits as $d): ?>
        <div class="dep-row">
          <div>
            <div style="font-size:.88rem;font-weight:600;color:var(--t1)">KES <?= number_format($d['amount'],2) ?></div>
            <div style="font-size:.7rem;color:var(--t3);margin-top:2px;font-family:var(--font-mono)"><?= date('M j Y H:i',strtotime($d['created_at'])) ?> · <?= htmlspecialchars($d['phone']) ?></div>
          </div>
          <span class="badge <?= $d['status']==='completed'?'badge-active':'badge-inactive' ?>"><?= $d['status'] ?></span>
        </div>
        <?php endforeach; endif; ?>
      </div>

      <!-- MENU -->
      <div class="t-panel" id="panel-menu">
        <div onclick="openModal('profModal')" class="menu-row">
          <div class="menu-row-left">
            <div class="menu-ico avc-r"><?= htmlspecialchars($avatarLetter) ?></div>
            <div><div class="menu-title"><?= htmlspecialchars($user['username']) ?></div><div class="menu-sub">View Profile</div></div>
          </div>
          <span style="color:var(--t3);font-size:18px">›</span>
        </div>
        <div onclick="openModal('depModal')" class="menu-row">
          <div class="menu-row-left">
            <div class="menu-ico avc-g" style="font-size:18px">💰</div>
            <div><div class="menu-title">Deposit</div><div class="menu-sub">Add funds via M-Pesa</div></div>
          </div>
          <span style="color:var(--t3);font-size:18px">›</span>
        </div>
        <a href="logout.php" style="text-decoration:none" class="menu-row">
          <div class="menu-row-left">
            <div class="menu-ico" style="background:rgba(255,68,68,.15);border:1px solid rgba(255,68,68,.25);font-size:18px">🚪</div>
            <div><div class="menu-title" style="color:var(--red)">Logout</div><div class="menu-sub">Sign out of account</div></div>
          </div>
          <span style="color:var(--t3);font-size:18px">›</span>
        </a>
      </div>
    </div><!-- /tab-panels -->
    </div><!-- /tab-panels-overlay -->

  </div><!-- /center-col -->

  <!-- ══ RIGHT SIDE PANEL ══ -->
  <div class="side-col right" id="rightCol">
    <div class="side-inner right-inner">
      <div class="side-sect-title">📊 MY WINS &amp; LOSSES</div>
      <!-- User's own bet history -->
      <div class="live-ticker" id="liveTicker">
        <?php
        // Show the logged-in user's own recent bets
        $myRecentBets = array_slice($myBetsData, 0, 15);
        $avc_colors = ['avc-r','avc-b','avc-g','avc-p','avc-o'];
        $uav = $avc_colors[crc32($user['username']) % 5];
        $uinitial = strtoupper(substr($user['username'], 0, 1));

        if(empty($myRecentBets)): ?>
        <div class="my-bets-empty">
          <div class="mbe-icon">🎮</div>
          <div class="mbe-text">No bets yet</div>
          <div class="mbe-sub">Place a bet to see your history here</div>
        </div>
        <?php else:
          foreach($myRecentBets as $b):
            $bm = (float)$b['multiplier'];
            $isLoss = $b['result'] === 'loss' || $bm == 0;
            $bc = $bm<2?'low':($bm<5?'mid':($bm<20?'high':'mega'));
            $bcc = ['low'=>'#ff6b6b','mid'=>'#ffc107','high'=>'#00e676','mega'=>'#00d4ff'];
            $btime = isset($b['played_at']) ? date('H:i', strtotime($b['played_at'])) : '';
        ?>
        <div class="lt-row my-bet-row<?= $isLoss ? ' lt-loss' : ' lt-win-row' ?>">
          <div class="lt-avatar <?= $uav ?>"><?= $uinitial ?></div>
          <div>
            <div class="lt-name"><?= htmlspecialchars($user['username']) ?></div>
            <div class="lt-info"><?= $isLoss ? '💥 crashed' : '✅ cashed out' ?><?= $btime ? ' · '.$btime : '' ?></div>
          </div>
          <div class="lt-right">
            <?php if($isLoss): ?>
              <div class="lt-payout lt-lost">-KES <?= number_format($b['bet_amount'],2) ?></div>
              <div class="lt-mult" style="color:#ff4444">💥 0.00×</div>
            <?php else: ?>
              <div class="lt-payout">+KES <?= number_format($b['payout'],2) ?></div>
              <div class="lt-mult" style="color:<?= $bcc[$bc] ?>"><?= number_format($bm,2) ?>×</div>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; endif; ?>
      </div>
      <!-- Animated plane canvas -->
      <div class="side-canvas-box">
        <canvas id="rightSideCanvas"></canvas>
      </div>
    </div>
  </div>

</div><!-- /page-layout -->

<!-- BOTTOM NAV -->
<div class="bnav">
  <button class="bnav-btn active" id="nav-game" onclick="switchTab('game')"><span class="bnav-ico">🎮</span>GAME</button>
  <button class="bnav-btn" id="nav-bets" onclick="switchTab('bets')"><span class="bnav-ico">📋</span>BETS</button>
  <button class="bnav-btn" id="nav-wallet" onclick="switchTab('wallet')"><span class="bnav-ico">💳</span>WALLET</button>
  <button class="bnav-btn" id="nav-menu" onclick="switchTab('menu')"><span class="bnav-ico">☰</span>MENU</button>
</div>

<script>
/* PHP → JS data bridge — only place PHP touches JS */
window.GAME_CFG = {
  csrf:           <?= json_encode(generateCSRFToken()) ?>,
  username:       <?= json_encode($user['username']) ?>,
  avatarClass:    <?= json_encode($avatarClass) ?>,
  avatarLetter:   <?= json_encode($avatarLetter) ?>,
  balance:        <?= json_encode((float)$user['balance']) ?>,
  minDeposit:     <?= json_encode((int)MIN_DEPOSIT) ?>,
  withdrawFeePct: <?= json_encode((int)($thisFee ?? 0)) ?>
};
</script>
<script src="../assets/js/game_logic.js"></script>
</body>
</html>