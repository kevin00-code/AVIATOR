<?php
require_once '../includes/security.php';
startSecureSession();

if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php'); exit;
}

trackVisit('preview');

$db = getDB();
$liveWins = $db->query("
    SELECT u.username, g.bet_amount, g.multiplier, g.payout, g.played_at
    FROM game_rounds g JOIN users u ON g.user_id=u.id
    WHERE g.result='win'
    ORDER BY g.played_at DESC LIMIT 30
")->fetchAll();

$allRounds = $db->query("SELECT multiplier FROM game_rounds ORDER BY played_at DESC LIMIT 15")->fetchAll();
$avc = ['avc-r','avc-b','avc-g','avc-p','avc-o'];
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <link rel="stylesheet" href="../assets/css/styles.css">
  <meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0">
  <meta http-equiv="X-Frame-Options" content="DENY">
  <title>Bet Aviator — Kenya's #1 Crash Game | Play &amp; Win Real KES</title>
  <meta name="description" content="Play Bet Aviator — Kenya's most exciting crash game. Watch the plane fly live, cash out at the right moment and win real KES via M-Pesa. Register free today.">
  <meta name="robots" content="index, follow">
  <link rel="canonical" href="https://yourdomain.com/pages/preview.php">
  <meta property="og:title" content="Bet Aviator — Kenya's #1 Crash Game">
  <meta property="og:description" content="Watch live rounds and win real KES. Cash out before the plane crashes!">
  <meta property="og:type" content="website">
  <meta property="og:url" content="https://yourdomain.com/pages/preview.php">
  <meta property="og:image" content="https://yourdomain.com/assets/img/og-preview.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;700;900&family=Share+Tech+Mono&display=swap" rel="stylesheet">
</head>
<body class="page-preview">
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

<!-- TOPBAR -->
<div class="topbar">
  <div class="t-logo">
    <svg viewBox="0 0 24 24"><path d="M21 16v-2l-8-5V3.5c0-.83-.67-1.5-1.5-1.5S10 2.67 10 3.5V9l-8 5v2l8-2.5V19l-2 1.5V22l3.5-1 3.5 1v-1.5L13 19v-5.5l8 2.5z"/></svg>
    BET AVIATOR
  </div>
  <div class="t-right">
    <button class="mute-btn" id="muteBtn" onclick="toggleMute()">&#128266;</button>
    <a href="../index.php?login=1" class="btn-login">&#128274; LOGIN</a>
    <a href="register.php" class="btn-register">&#9733; REGISTER FREE</a>
  </div>
</div>

<!-- HISTORY STRIP -->
<div class="hist-strip" id="histStrip">
  <?php foreach(array_reverse($allRounds) as $r):
    $m=(float)$r['multiplier'];
    $c=$m<2?'low':($m<5?'mid':($m<20?'high':'mega'));
  ?><div class="hchip <?= $c ?>"><?= number_format($m,2) ?>x</div><?php endforeach;?>
  <?php if(empty($allRounds)):?><span style="color:rgba(255,255,255,.25);font-size:.68rem;font-family:monospace">Watching live...</span><?php endif;?>
</div>

<!-- MOBILE WIN TICKER -->
<div class="mobile-ticker"><div class="ticker-track" id="tickerTrack"></div></div>

<!-- MAIN BODY -->
<div class="main-body">

  <!-- LEFT: RECENT WINS -->
  <div class="side-panel left">
    <div class="side-title">&#127942; RECENT WINS</div>
    <div class="win-cards" id="winCards">
      <?php
      $smc=['low'=>'#ff6b6b','mid'=>'#ffc107','high'=>'#00e676','mega'=>'#00d4ff'];
      $dwins = array_slice($liveWins,0,8);
      if(empty($dwins)){
        $dwins=[
          ['username'=>'Kamau***',   'bet_amount'=>500,  'multiplier'=>8.45,  'payout'=>4225.00],
          ['username'=>'Wanjiru***', 'bet_amount'=>200,  'multiplier'=>3.20,  'payout'=>640.00],
          ['username'=>'Omondi***',  'bet_amount'=>300,  'multiplier'=>12.50, 'payout'=>3750.00],
          ['username'=>'Achieng***', 'bet_amount'=>100,  'multiplier'=>1.85,  'payout'=>185.00],
          ['username'=>'Mutua***',   'bet_amount'=>750,  'multiplier'=>5.30,  'payout'=>3975.00],
          ['username'=>'Njeri***',   'bet_amount'=>400,  'multiplier'=>22.10, 'payout'=>8840.00],
          ['username'=>'Otieno***',  'bet_amount'=>150,  'multiplier'=>2.75,  'payout'=>412.50],
          ['username'=>'Njoroge***', 'bet_amount'=>800,  'multiplier'=>18.50, 'payout'=>14800.00],
        ];
      }
      foreach($dwins as $w):
        $la=$avc[abs(crc32($w['username']))%5];
        $sm=(float)$w['multiplier'];
        $sc=$sm<2?'low':($sm<5?'mid':($sm<20?'high':'mega'));
        $masked=substr($w['username'],0,1).str_repeat('*',max(0,strlen($w['username'])-2)).substr($w['username'],-1);
      ?>
      <div class="wc">
        <div class="wc-top">
          <div class="wc-av <?= $la ?>"><?= strtoupper(substr($w['username'],0,1)) ?></div>
          <div class="wc-name"><?= htmlspecialchars($masked) ?></div>
          <div class="wc-mult hchip <?= $sc ?>" style="color:<?= $smc[$sc] ?>"><?= number_format($sm,2) ?>x</div>
        </div>
        <div class="wc-bot">KES <?= number_format((float)$w['bet_amount'],2) ?> &rarr; <strong>KES <?= number_format((float)$w['payout'],2) ?></strong></div>
      </div>
      <?php endforeach;?>
    </div>
  </div>

  <!-- CENTER: GAME -->
  <div class="center-col">
    <div class="game-area">
      <canvas id="gameCanvas"></canvas>
      <div class="canvas-status" id="cStatus">ROUND LIVE &mdash; CASH OUT BEFORE CRASH!</div>
      <div class="canvas-mult" id="cMult">1.00x</div>

    </div>
    <div class="cta-panel">
      <div class="live-badge">
        <div class="ldot"></div>
        WATCHING LIVE &nbsp;&bull;&nbsp; REGISTER TO PLAY &amp; WIN REAL KES
      </div>

    </div>
  </div>

  <!-- RIGHT: TOP WINNERS (preview — not logged in) -->
  <div class="side-panel right">
    <div class="side-title">&#127942; TOP WINNERS</div>
    <div class="live-feed" id="liveFeed">
      <?php
      // Show top all-time winners — no live win/loss data for guests
      $topWinners = [];
      try {
        $tw = $db->query("
          SELECT u.username, MAX(g.payout) as best_win, MAX(g.multiplier) as best_mult
          FROM game_rounds g JOIN users u ON g.user_id=u.id
          WHERE g.result='win'
          GROUP BY g.user_id ORDER BY best_win DESC LIMIT 10
        ");
        $topWinners = $tw->fetchAll();
      } catch(Exception $e){}
      // Bot fallback — impressive wins to entice registration
      if(empty($topWinners)){
        $topWinners=[
          ['username'=>'Kamau***',    'best_win'=>48200.00, 'best_mult'=>96.40],
          ['username'=>'Wanjiru***',  'best_win'=>22750.00, 'best_mult'=>45.50],
          ['username'=>'Otieno***',   'best_win'=>18400.00, 'best_mult'=>36.80],
          ['username'=>'Achieng***',  'best_win'=>14800.00, 'best_mult'=>29.60],
          ['username'=>'Mutua***',    'best_win'=>11250.00, 'best_mult'=>22.50],
          ['username'=>'Njeri***',    'best_win'=>8840.00,  'best_mult'=>22.10],
          ['username'=>'Omondi***',   'best_win'=>7500.00,  'best_mult'=>15.00],
          ['username'=>'Adhiambo***', 'best_win'=>5600.00,  'best_mult'=>14.00],
          ['username'=>'Kimani***',   'best_win'=>4320.00,  'best_mult'=>10.80],
          ['username'=>'Njoroge***',  'best_win'=>3200.00,  'best_mult'=>8.00],
        ];
      }
      foreach($topWinners as $i=>$w):
        $la=$avc[abs(crc32($w['username']))%5];
        $bm=(float)$w['best_mult'];
        $bc=$bm<5?'mid':($bm<20?'high':'mega');
        $bcc=['mid'=>'#ffc107','high'=>'#00e676','mega'=>'#00d4ff'];
        $masked=isset($w['played_at'])
          ? substr($w['username'],0,1).'***'.substr($w['username'],-1)
          : $w['username'];
        $medal=$i===0?'🥇':($i===1?'🥈':($i===2?'🥉':''));
      ?>
      <div class="lf-row tw-row">
        <div class="lf-av <?= $la ?>"><?= strtoupper(substr($w['username'],0,1)) ?></div>
        <div style="flex:1;min-width:0">
          <div class="lf-name"><?= $medal ? $medal.' ' : '' ?><?= htmlspecialchars($masked) ?></div>
          <div class="lf-info" style="color:<?= $bcc[$bc]??'#ffc107' ?>"><?= number_format($bm,2) ?>×</div>
        </div>
        <div class="lf-right">
          <div class="lf-pay">+<?= number_format((float)$w['best_win'],0) ?></div>
          <div class="lf-mult">best win</div>
        </div>
      </div>
      <?php endforeach;?>
    </div>
    <!-- Register CTA at bottom -->
    <div class="side-reg-cta">
      <div class="src-text">Win like them!</div>
      <a href="register.php" class="src-btn">&#9733; JOIN FREE</a>
    </div>
  </div>

</div>


<!-- MOBILE WINS & FEED STRIPS (visible below 1000px only) -->
<div class="mobile-wins-strip">
  <div class="strip-title">🏆 RECENT WINS</div>
  <div class="strip-scroll" id="mobileWinStrip">
    <?php
    $smc2=['low'=>'#ff6b6b','mid'=>'#ffc107','high'=>'#00e676','mega'=>'#00d4ff'];
    $swm = array_slice($liveWins,0,10);
    if(empty($swm)){
      $swm=[
        ['username'=>'Kamau***',   'bet_amount'=>500,  'multiplier'=>8.45,  'payout'=>4225.00],
        ['username'=>'Wanjiru***', 'bet_amount'=>200,  'multiplier'=>3.20,  'payout'=>640.00],
        ['username'=>'Omondi***',  'bet_amount'=>300,  'multiplier'=>12.50, 'payout'=>3750.00],
        ['username'=>'Achieng***', 'bet_amount'=>100,  'multiplier'=>1.85,  'payout'=>185.00],
        ['username'=>'Mutua***',   'bet_amount'=>750,  'multiplier'=>5.30,  'payout'=>3975.00],
        ['username'=>'Njeri***',   'bet_amount'=>400,  'multiplier'=>22.10, 'payout'=>8840.00],
        ['username'=>'Otieno***',  'bet_amount'=>150,  'multiplier'=>2.75,  'payout'=>412.50],
      ];
    }
    foreach($swm as $sw):
      $sm2=(float)$sw['multiplier'];
      $sc2=$sm2<2?'low':($sm2<5?'mid':($sm2<20?'high':'mega'));
      $smask=substr($sw['username'],0,1).str_repeat('*',max(0,strlen($sw['username'])-2)).substr($sw['username'],-1);
    ?>
    <div class="strip-wc">
      <div class="wc-top">
        <div class="wc-av <?= $avc[abs(crc32($sw['username']))%5] ?>"><?= strtoupper(substr($sw['username'],0,1)) ?></div>
        <div class="wc-name"><?= htmlspecialchars($smask) ?></div>
        <div class="wc-mult hchip <?= $sc2 ?>" style="color:<?= $smc2[$sc2] ?>"><?= number_format($sm2,2) ?>x</div>
      </div>
      <div class="wc-bot">KES <?= number_format((float)$sw['bet_amount'],2) ?> &rarr; <strong>KES <?= number_format((float)$sw['payout'],2) ?></strong></div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="mobile-feed-strip">
  <div class="strip-title">📡 LIVE WINS &amp; LOSSES</div>
  <div class="strip-scroll" id="mobileFeedStrip">
    <?php
    $lfm = array_slice($liveWins,0,10);
    if(empty($lfm)){
      $lfm=[
        ['username'=>'Ochieng***', 'bet_amount'=>300,  'multiplier'=>6.40,  'payout'=>1920.00, 'result'=>'win'],
        ['username'=>'Mwangi***',  'bet_amount'=>500,  'multiplier'=>0,     'payout'=>0,       'result'=>'loss'],
        ['username'=>'Auma***',    'bet_amount'=>200,  'multiplier'=>3.80,  'payout'=>760.00,  'result'=>'win'],
        ['username'=>'Karanja***', 'bet_amount'=>1000, 'multiplier'=>0,     'payout'=>0,       'result'=>'loss'],
        ['username'=>'Wambui***',  'bet_amount'=>250,  'multiplier'=>0,     'payout'=>0,       'result'=>'loss'],
        ['username'=>'Kimani***',  'bet_amount'=>400,  'multiplier'=>2.60,  'payout'=>1040.00, 'result'=>'win'],
        ['username'=>'Njoroge***', 'bet_amount'=>800,  'multiplier'=>18.50, 'payout'=>14800.00,'result'=>'win'],
      ];
    }
    foreach($lfm as $lfi):
      $lfa=$avc[abs(crc32($lfi['username']))%5];
      $lfm2=(float)($lfi['multiplier']??0);
      $isL=($lfi['result']??'')==='loss'||$lfm2==0;
      $lfc=$lfm2<2?'low':($lfm2<5?'mid':($lfm2<20?'high':'mega'));
      $lfcc=['low'=>'#ff6b6b','mid'=>'#ffc107','high'=>'#00e676','mega'=>'#00d4ff'];
      $lfmask=substr($lfi['username'],0,1).str_repeat('*',max(0,strlen($lfi['username'])-2)).substr($lfi['username'],-1);
    ?>
    <div class="strip-lf<?= $isL ? ' lt-loss' : '' ?>">
      <div class="wc-av <?= $lfa ?>"><?= strtoupper(substr($lfi['username'],0,1)) ?></div>
      <div style="flex:1;min-width:0">
        <div class="lf-name"><?= htmlspecialchars($lfmask) ?></div>
        <div class="lf-info"><?= $isL ? '💥 crashed' : 'cashed out' ?></div>
      </div>
      <div style="text-align:right;flex-shrink:0">
        <?php if($isL): ?>
          <div class="lt-lost" style="font-size:.7rem">-KES <?= number_format($lfi['bet_amount'],2) ?></div>
          <div style="font-size:.55rem;color:#ff4444">💥 0.00×</div>
        <?php else: ?>
          <div class="lf-pay">+<?= number_format((float)$lfi['payout'],2) ?></div>
          <div class="lf-mult" style="color:<?= $lfcc[$lfc] ?>"><?= number_format($lfm2,2) ?>×</div>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- BOTTOM NAV -->
<div class="bnav">
  <a href="../index.php?login=1" class="bnav-btn bn-login" style="flex:1">
    <span class="bnav-ico">&#128274;</span>LOGIN
  </a>
  <a href="register.php" class="bnav-btn bn-reg" style="flex:1">
    <span class="bnav-ico">&#9733;</span>REGISTER FREE
  </a>
</div>

<div id="toasts"></div>

<script>
/* STARS */
const sc=document.getElementById('stars');
for(let i=0;i<80;i++){const s=document.createElement('div');s.className='star';const sz=Math.random()*2.2+.3;s.style.cssText=`width:${sz}px;height:${sz}px;left:${Math.random()*100}%;top:${Math.random()*100}%;--d:${(Math.random()*4+2).toFixed(1)}s;--dl:-${(Math.random()*4).toFixed(1)}s`;sc.appendChild(s);}

/* ══ AUDIO — FLYBY / WHOOSH ENGINE ══
   Sound design:
   - Round start  → sharp rising whoosh (plane taking off)
   - Flying       → continuous air-rush that rises in pitch/volume as multiplier climbs
   - Win cashout  → quick upward ding
   - Crash        → doppler-down whoosh + impact thud
*/
const ACtx=window.AudioContext||window.webkitAudioContext;
let actx=null,bgNodes=[],audioOk=false,muted=false,curMult=1;

function initAudio(){if(audioOk||muted)return;actx=new ACtx();audioOk=true;playTakeoffWhoosh();}

/* ── Shared noise buffer (2s white noise, reused) ── */
function makeNoiseBuf(secs){
  const buf=actx.createBuffer(1,actx.sampleRate*secs,actx.sampleRate);
  const d=buf.getChannelData(0);
  for(let i=0;i<d.length;i++)d[i]=(Math.random()*2-1);
  return buf;
}

/* ── TAKEOFF WHOOSH — play once when round starts ── */
function playTakeoffWhoosh(){
  if(!actx||muted)return;
  const dur=1.4;
  const master=actx.createGain();
  master.gain.setValueAtTime(0,actx.currentTime);
  master.gain.linearRampToValueAtTime(0.22,actx.currentTime+0.05);
  master.gain.exponentialRampToValueAtTime(0.001,actx.currentTime+dur);
  master.connect(actx.destination);

  // Rising noise sweep — the "whoosh" body
  const src=actx.createBufferSource();
  src.buffer=makeNoiseBuf(2);
  const hp=actx.createBiquadFilter();hp.type='highpass';
  hp.frequency.setValueAtTime(80,actx.currentTime);
  hp.frequency.exponentialRampToValueAtTime(3200,actx.currentTime+dur);
  const bp=actx.createBiquadFilter();bp.type='bandpass';
  bp.frequency.setValueAtTime(200,actx.currentTime);
  bp.frequency.exponentialRampToValueAtTime(4000,actx.currentTime+dur);
  bp.Q.value=0.7;
  src.connect(hp);hp.connect(bp);bp.connect(master);src.start();src.stop(actx.currentTime+dur+0.1);

  // Tone sweep riding over the noise (the "whistle" of the wind)
  const osc=actx.createOscillator();osc.type='sine';
  const og=actx.createGain();
  osc.frequency.setValueAtTime(180,actx.currentTime);
  osc.frequency.exponentialRampToValueAtTime(1800,actx.currentTime+dur*0.85);
  og.gain.setValueAtTime(0,actx.currentTime);
  og.gain.linearRampToValueAtTime(0.12,actx.currentTime+0.06);
  og.gain.exponentialRampToValueAtTime(0.001,actx.currentTime+dur);
  osc.connect(og);og.connect(actx.destination);
  osc.start();osc.stop(actx.currentTime+dur+0.1);

  // After whoosh fades, start ambient air rush
  setTimeout(startAirRush, (dur*0.6)*1000);
}

/* ── CONTINUOUS AIR RUSH — plays while plane flies ── */
function startAirRush(){
  stopEngine();if(!actx||muted)return;
  const master=actx.createGain();
  master.gain.value=0.06;
  master.connect(actx.destination);
  bgNodes=[master];

  // Main wind layer — broadband noise through a resonant filter
  function windLayer(freq,q,vol){
    const src=actx.createBufferSource();
    src.buffer=makeNoiseBuf(3);src.loop=true;
    const bp=actx.createBiquadFilter();bp.type='bandpass';
    bp.frequency.value=freq;bp.Q.value=q;
    const g=actx.createGain();g.gain.value=vol;
    src.connect(bp);bp.connect(g);g.connect(master);
    src.start();bgNodes.push(src,bp,g);
  }

  // Low whoosh body
  windLayer(320, 0.6, 1.0);
  // Mid-air hiss
  windLayer(1400, 0.8, 0.5);
  // High frequency whistle
  windLayer(3500, 1.2, 0.25);

  // LFO modulation — subtle flutter, like turbulence
  const lfo=actx.createOscillator();lfo.type='sine';lfo.frequency.value=5.5;
  const lfoG=actx.createGain();lfoG.gain.value=0.018;
  lfo.connect(lfoG);lfoG.connect(master.gain);
  lfo.start();bgNodes.push(lfo,lfoG);
}

/* ── Set intensity as multiplier rises ── */
function setEngineIntensity(m){
  curMult=m;
  if(!actx||!bgNodes.length)return;
  const master=bgNodes[0];if(!master||!master.gain)return;
  // Volume: 0.06 at 1x → 0.18 at 10x → 0.28 at 50x
  const vol=Math.min(0.28, 0.06 + Math.log(m)*0.06);
  master.gain.setTargetAtTime(vol,actx.currentTime,0.4);
  // Also sweep filter frequency up as speed increases
  const bpNode=bgNodes[2]; // first bandpass
  if(bpNode&&bpNode.frequency){
    const freq=Math.min(2200, 320+Math.log(m)*380);
    bpNode.frequency.setTargetAtTime(freq,actx.currentTime,0.5);
  }
}

function stopEngine(){
  bgNodes.forEach(n=>{try{n.stop&&n.stop()}catch(e){}try{n.disconnect&&n.disconnect()}catch(e){}});
  bgNodes=[];
}

/* ── CRASH SOUND — Doppler-down whoosh + impact ── */
function crashSnd(){
  if(!actx)return;stopEngine();
  const now=actx.currentTime;

  // Doppler downshift — pitch drops fast (plane falling)
  const osc=actx.createOscillator();osc.type='sawtooth';
  const og=actx.createGain();
  osc.frequency.setValueAtTime(900,now);
  osc.frequency.exponentialRampToValueAtTime(55,now+0.9);
  og.gain.setValueAtTime(0,now);
  og.gain.linearRampToValueAtTime(0.28,now+0.04);
  og.gain.exponentialRampToValueAtTime(0.001,now+0.95);
  osc.connect(og);og.connect(actx.destination);osc.start();osc.stop(now+1.0);

  // Downward noise whoosh
  const src=actx.createBufferSource();
  src.buffer=makeNoiseBuf(2);
  const hp=actx.createBiquadFilter();hp.type='highpass';
  hp.frequency.setValueAtTime(3000,now);
  hp.frequency.exponentialRampToValueAtTime(60,now+0.85);
  const ng=actx.createGain();
  ng.gain.setValueAtTime(0.18,now);
  ng.gain.exponentialRampToValueAtTime(0.001,now+0.9);
  src.connect(hp);hp.connect(ng);ng.connect(actx.destination);
  src.start();src.stop(now+1.0);

  // Impact THUD
  const thud=actx.createOscillator();thud.type='sine';
  const tg=actx.createGain();
  thud.frequency.setValueAtTime(140,now+0.85);
  thud.frequency.exponentialRampToValueAtTime(28,now+1.25);
  tg.gain.setValueAtTime(0,now+0.82);
  tg.gain.linearRampToValueAtTime(0.55,now+0.87);
  tg.gain.exponentialRampToValueAtTime(0.001,now+1.3);
  thud.connect(tg);tg.connect(actx.destination);thud.start(now+0.82);thud.stop(now+1.35);

  setTimeout(()=>{if(audioOk&&!muted)playTakeoffWhoosh();},4800);
}

/* ── WIN DING — short upward chime when someone cashes out ── */
function winDing(){
  if(!actx||muted)return;
  const now=actx.currentTime;
  [523,659,784,1047].forEach((freq,i)=>{
    const o=actx.createOscillator(),g=actx.createGain();
    o.type='sine';o.frequency.value=freq;
    g.gain.setValueAtTime(0,now+i*0.07);
    g.gain.linearRampToValueAtTime(0.12,now+i*0.07+0.02);
    g.gain.exponentialRampToValueAtTime(0.001,now+i*0.07+0.35);
    o.connect(g);g.connect(actx.destination);o.start(now+i*0.07);o.stop(now+i*0.07+0.4);
  });
}

function toggleMute(){
  muted=!muted;
  if(muted){if(actx)actx.suspend();}
  else{if(actx)actx.resume();else{initAudio();return;}}
  document.getElementById('muteBtn').textContent=muted?'🔇':'🔊';
}
['click','touchstart'].forEach(ev=>document.addEventListener(ev,initAudio,{once:true}));
setTimeout(()=>{try{initAudio();}catch(e){}},1200);

/* ══ BOT SYSTEM — Realistic Kenyan players with personalities ══ */
const BOTS=[
  {n:'J***o',      a:'avc-r', bmin:50,   bmax:200,  type:'mid'},
  {n:'A***i',      a:'avc-b', bmin:100,  bmax:500,  type:'safe'},
  {n:'M***a',      a:'avc-g', bmin:200,  bmax:1000, type:'risky'},
  {n:'D***s',      a:'avc-p', bmin:500,  bmax:2000, type:'whale'},
  {n:'F***h',      a:'avc-o', bmin:50,   bmax:150,  type:'safe'},
  {n:'K***u',      a:'avc-r', bmin:100,  bmax:300,  type:'mid'},
  {n:'P***r',      a:'avc-b', bmin:300,  bmax:1500, type:'risky'},
  {n:'N***i',      a:'avc-g', bmin:50,   bmax:100,  type:'safe'},
  {n:'B***o',      a:'avc-p', bmin:1000, bmax:5000, type:'whale'},
  {n:'G***y',      a:'avc-o', bmin:200,  bmax:800,  type:'mid'},
  {n:'S***a',      a:'avc-r', bmin:100,  bmax:400,  type:'mid'},
  {n:'T***k',      a:'avc-b', bmin:50,   bmax:200,  type:'safe'},
  {n:'W***n',      a:'avc-g', bmin:500,  bmax:3000, type:'whale'},
  {n:'C***z',      a:'avc-p', bmin:150,  bmax:600,  type:'risky'},
  {n:'H***w',      a:'avc-o', bmin:200,  bmax:1000, type:'risky'},
  {n:'L***i',      a:'avc-r', bmin:50,   bmax:150,  type:'safe'},
  {n:'R***l',      a:'avc-b', bmin:300,  bmax:2000, type:'whale'},
  {n:'Wanjiru***', a:'avc-r', bmin:100,  bmax:500,  type:'mid'},
  {n:'Omondi***',  a:'avc-b', bmin:200,  bmax:1000, type:'risky'},
  {n:'Kamau***',   a:'avc-g', bmin:500,  bmax:5000, type:'whale'},
  {n:'Achieng***', a:'avc-p', bmin:50,   bmax:200,  type:'safe'},
  {n:'Mutua***',   a:'avc-o', bmin:100,  bmax:800,  type:'mid'},
  {n:'Njeri***',   a:'avc-r', bmin:50,   bmax:300,  type:'safe'},
  {n:'Otieno***',  a:'avc-b', bmin:200,  bmax:2000, type:'risky'},
  {n:'Mwangi***',  a:'avc-g', bmin:500,  bmax:5000, type:'whale'},
];
const AVC=['avc-r','avc-b','avc-g','avc-p','avc-o'];
const mclass=m=>m<2?'low':m<5?'mid':m<20?'high':'mega';
const mcolor={low:'#ff6b6b',mid:'#ffc107',high:'#00e676',mega:'#00d4ff'};

function botBet(b){ return Math.max(b.bmin,Math.round((b.bmin+Math.random()*(b.bmax-b.bmin))/50)*50); }
function botWinMult(type){
  let m;
  if(type==='safe')  m=1.2+Math.random()*0.8;
  else if(type==='mid')   m=1.5+Math.random()*1.5;
  else if(type==='risky') m=2.0+Math.random()*4.0;
  else                    m=1.5+Math.random()*8.5;
  return parseFloat(m.toFixed(2));
}
function botLoseMult(type){
  let m;
  if(type==='safe')  m=2.5+Math.random()*3.0;
  else if(type==='mid')   m=3.0+Math.random()*5.0;
  else if(type==='risky') m=5.0+Math.random()*10.0;
  else                    m=8.0+Math.random()*20.0;
  return parseFloat(m.toFixed(2));
}

const rn=()=>BOTS[Math.floor(Math.random()*BOTS.length)].n;
const ra=()=>AVC[Math.floor(Math.random()*AVC.length)];
const rb=()=>{const b=BOTS[Math.floor(Math.random()*BOTS.length)];return botBet(b);};

/* ── BOT ACTIVITY ENGINE ─────────────────────────────────────────────
   Cards lifecycle: BETTING (countdown) → IN FLIGHT (round live) → WIN 💰 / CRASH 💥
*/
let ghostPool=[];
let activeBotBets=[];
let pvCdTimers2=[];

function seedGhosts(){
  ghostPool=[];
  activeBotBets=[];
  const count=6+Math.floor(Math.random()*6);
  const shuffled=[...BOTS].sort(()=>Math.random()-0.5).slice(0,count);
  const half=Math.floor(count/2);
  const winSlots=new Set();
  while(winSlots.size<half){ winSlots.add(Math.floor(Math.random()*count)); }
  shuffled.forEach((b,i)=>{
    const willWin=winSlots.has(i);
    const bet=botBet(b);
    ghostPool.push({name:b.n,avc:b.a,bet});
    activeBotBets.push({bot:b,bet,cashAt:willWin ? botWinMult(b.type) : botLoseMult(b.type),willWin,cashed:false});
  });
  renderGhosts();
  // Stagger bet cards appearing during countdown
  pvCdTimers2.forEach(t=>clearTimeout(t)); pvCdTimers2=[];
  activeBotBets.forEach((ab,i)=>{
    const t=setTimeout(()=>{
      if(gState!=='countdown') return;
      showPvBetting(ab);
    }, 180+(i*320)+Math.random()*200);
    pvCdTimers2.push(t);
  });
}

function renderGhosts(){ return; } // ghostBets overlay removed
seedGhosts();

/* Show a bot card in BETTING state in left panel */
function showPvBetting(ab){
  const box=document.getElementById('winCards'); if(!box) return;
  const old=box.querySelector(`[data-bot="${ab.bot.n}"]`); if(old) old.remove();
  const d=document.createElement('div');
  d.className='wc wc-betting'; d.dataset.bot=ab.bot.n;
  d.innerHTML=`
    <div class="wc-top">
      <div class="wc-av ${ab.bot.a}">${ab.bot.n[0]}</div>
      <div class="wc-name">${ab.bot.n}</div>
      <span class="wc-badge-bet">🔴 BETTING</span>
    </div>
    <div class="wc-bot">KES ${parseFloat(ab.bet).toFixed(2)} <span style="color:rgba(255,255,255,.35)">· placing bet...</span></div>`;
  box.insertBefore(d,box.firstChild);
  const all=box.querySelectorAll('.wc'); if(all.length>10) all[all.length-1].remove();
}

/* When round goes live — transition all betting cards to IN FLIGHT */
function transitionPvToFlying(){
  document.querySelectorAll('#winCards .wc-betting').forEach(card=>{
    card.classList.remove('wc-betting');
    card.classList.add('wc-flying');
    const badge=card.querySelector('.wc-badge-bet');
    if(badge){badge.className='wc-badge-fly';badge.textContent='✈️ IN FLIGHT';}
    const bot=card.querySelector('.wc-bot');
    if(bot) bot.innerHTML=bot.innerHTML.replace(/·.*$/,'· <span class="wc-live-mult">1.00×</span>');
  });
}

/* Update live multiplier text on flying cards */
function updatePvFlyingCards(curMult){
  document.querySelectorAll('#winCards .wc-flying').forEach(card=>{
    const el=card.querySelector('.wc-live-mult');
    if(el) el.textContent=curMult.toFixed(2)+'×';
  });
}

/* Morph card to WIN */
function pvWinCard(ab,pay){
  const box=document.getElementById('winCards'); if(!box) return;
  const mc=mclass(ab.cashAt), mcol=mcolor[mc];
  const card=box.querySelector(`[data-bot="${ab.bot.n}"]`);
  if(card){
    card.classList.remove('wc-flying','wc-betting');
    card.classList.add('wc-won');
    card.innerHTML=`
      <div class="wc-top">
        <div class="wc-av ${ab.bot.a}">${ab.bot.n[0]}</div>
        <div class="wc-name">${ab.bot.n}</div>
        <div class="wc-mult hchip ${mc}" style="color:${mcol}">${ab.cashAt.toFixed(2)}×</div>
      </div>
      <div class="wc-bot">KES ${parseFloat(ab.bet).toFixed(2)} → <strong class="wc-win-amt">KES ${parseFloat(pay).toFixed(2)}</strong></div>`;
  } else {
    addWinCard(ab.bot.n,ab.bot.a,ab.bet,ab.cashAt,pay);
  }
}

/* Morph card to LOSS */
function pvLossCard(ab){
  const box=document.getElementById('winCards'); if(!box) return;
  const card=box.querySelector(`[data-bot="${ab.bot.n}"]`);
  if(card){
    card.classList.remove('wc-flying','wc-betting');
    card.classList.add('wc-lost');
    card.innerHTML=`
      <div class="wc-top">
        <div class="wc-av ${ab.bot.a}">${ab.bot.n[0]}</div>
        <div class="wc-name">${ab.bot.n}</div>
        <span class="wc-badge-loss">💥 CRASHED</span>
      </div>
      <div class="wc-bot" style="color:var(--red)">-KES ${parseFloat(ab.bet).toFixed(2)}</div>`;
    setTimeout(()=>{card.style.transition='opacity 0.8s';card.style.opacity='0.25';},2500);
  }
}

/* Tick bot cashouts — called from game loop */
function tickBotCashouts(curMult){
  updatePvFlyingCards(curMult);
  activeBotBets.forEach(ab=>{
    if(ab.cashed) return;
    if(!ab.willWin) return;
    if(curMult>=ab.cashAt){
      ab.cashed=true;
      const pay=(ab.bet*ab.cashAt);
      pvWinCard(ab,pay);
      addFeed(ab.bot.n,ab.bot.a,ab.bet,ab.cashAt,pay);
      showToast(ab.bot.n,ab.bot.a,ab.bet,ab.cashAt,pay);
      winDing();
      addHistChip(ab.cashAt);
      const idx=ghostPool.findIndex(g=>g.name===ab.bot.n);
      if(idx>=0) ghostPool.splice(idx,1);
      renderGhosts();
    }
  });
}

/* MOBILE TICKER */
(function(){
  const track=document.getElementById('tickerTrack');if(!track)return;
  const items=[];
  for(let i=0;i<14;i++){const b=rb(),m=parseFloat((1.2+Math.random()*9).toFixed(2));items.push({name:rn(),avc:ra(),bet:b,pay:b*m,mult:m});}
  let html='';
  [...items,...items].forEach(w=>{
    html+=`<span class="ti"><span style="display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;border-radius:50%;font-size:7px;font-weight:700;color:#fff;" class="${w.avc}">${w.name[0]}</span>&nbsp;${w.name} won <strong>KES ${w.pay.toFixed(0)}</strong>&nbsp;<em>${w.mult.toFixed(2)}x</em></span>`;
  });
  track.innerHTML=html;
})();

/* WIN TOAST */
function showToast(name,avc,bet,mult,pay){
  const mc=mclass(mult),mcol=mcolor[mc];
  const t=document.createElement('div');t.className='win-toast';
  t.innerHTML=`<div class="wt-top"><div class="wt-av ${avc}">${name[0]}</div><div><div class="wt-name">${name}</div><div class="wt-won">+KES ${pay.toFixed(2)}</div></div></div><div class="wt-row2"><span class="wt-bet">Bet KES ${bet}</span><span class="wt-mult hchip ${mc}" style="color:${mcol}">${mult.toFixed(2)}x</span></div>`;
  document.getElementById('toasts').appendChild(t);
  setTimeout(()=>{t.classList.add('toast-out');setTimeout(()=>t.remove(),450);},3500);
}

/* ADD WIN CARD (left panel + mobile strip) */
function addWinCard(name,avc,bet,mult,pay){
  const mc=mclass(mult);
  const html=`<div class="wc-top"><div class="wc-av ${avc}">${name[0]}</div><div class="wc-name">${name}</div><div class="wc-mult hchip ${mc}" style="color:${mcolor[mc]}">${mult.toFixed(2)}x</div></div><div class="wc-bot">KES ${bet} &rarr; <strong>KES ${pay.toFixed(2)}</strong></div>`;
  // Desktop left panel
  const box=document.getElementById('winCards');
  if(box){const d=document.createElement('div');d.className='wc';d.innerHTML=html;box.insertBefore(d,box.firstChild);const c=box.querySelectorAll('.wc');if(c.length>10)c[c.length-1].remove();}
  // Mobile strip
  const ms=document.getElementById('mobileWinStrip');
  if(ms){const d2=document.createElement('div');d2.className='strip-wc';d2.innerHTML=html;ms.insertBefore(d2,ms.firstChild);const c2=ms.querySelectorAll('.strip-wc');if(c2.length>12)c2[c2.length-1].remove();}
}

/* ADD LIVE FEED (right panel + mobile strip) */
function addFeed(name,avc,bet,mult,pay){
  const mc=mclass(mult);
  // Desktop right panel
  const box=document.getElementById('liveFeed');
  if(box){
    const d=document.createElement('div');d.className='lf-row';
    d.innerHTML=`<div class="lf-av ${avc}">${name[0]}</div><div><div class="lf-name">${name}</div><div class="lf-info">KES ${bet}</div></div><div class="lf-right"><div class="lf-pay">+${pay.toFixed(2)}</div><div class="lf-mult" style="color:${mcolor[mc]}">${mult.toFixed(2)}x</div></div>`;
    box.insertBefore(d,box.firstChild);const rows=box.querySelectorAll('.lf-row');if(rows.length>12)rows[rows.length-1].remove();
  }
  // Mobile feed strip
  const ms=document.getElementById('mobileFeedStrip');
  if(ms){
    const d2=document.createElement('div');d2.className='strip-lf';
    d2.innerHTML=`<div class="wc-av ${avc}">${name[0]}</div><div style="flex:1;min-width:0"><div class="lf-name">${name}</div><div class="lf-info">cashed out</div></div><div style="text-align:right;flex-shrink:0"><div class="lf-pay">+${pay.toFixed(2)}</div><div class="lf-mult" style="color:${mcolor[mc]}">${mult.toFixed(2)}x</div></div>`;
    ms.insertBefore(d2,ms.firstChild);const r2=ms.querySelectorAll('.strip-lf');if(r2.length>14)r2[r2.length-1].remove();
  }
}

/* ADD LOSS FEED — bots that crashed */
function addLossFeed(name,avc,bet){
  // Desktop right panel
  const box=document.getElementById('liveFeed');
  if(box){
    const d=document.createElement('div');d.className='lf-row lt-loss';
    d.innerHTML=`<div class="lf-av ${avc}">${name[0]}</div><div><div class="lf-name">${name}</div><div class="lf-info">💥 crashed</div></div><div class="lf-right"><div class="lt-lost" style="font-size:.7rem">-KES ${parseFloat(bet).toFixed(2)}</div><div style="font-size:.55rem;color:#ff4444">💥 0.00×</div></div>`;
    box.insertBefore(d,box.firstChild);const rows=box.querySelectorAll('.lf-row');if(rows.length>12)rows[rows.length-1].remove();
  }
  // Mobile feed strip
  const ms=document.getElementById('mobileFeedStrip');
  if(ms){
    const d2=document.createElement('div');d2.className='strip-lf lt-loss';
    d2.innerHTML=`<div class="wc-av ${avc}">${name[0]}</div><div style="flex:1;min-width:0"><div class="lf-name">${name}</div><div class="lf-info">💥 crashed</div></div><div style="text-align:right;flex-shrink:0"><div class="lt-lost" style="font-size:.7rem">-KES ${parseFloat(bet).toFixed(2)}</div><div style="font-size:.55rem;color:#ff4444">💥 0.00×</div></div>`;
    ms.insertBefore(d2,ms.firstChild);const r2=ms.querySelectorAll('.strip-lf');if(r2.length>14)r2[r2.length-1].remove();
  }
}

/* SPAWN WINNER from ghost pool */
function spawnWin(curMult){
  if(!ghostPool.length)return;
  const i=Math.floor(Math.random()*ghostPool.length);
  const p=ghostPool[i];
  const m=parseFloat((curMult*(.72+Math.random()*.25)).toFixed(2));
  if(m<1.05)return;
  const pay=p.bet*m;
  addWinCard(p.name,p.avc,p.bet,m,pay);
  addFeed(p.name,p.avc,p.bet,m,pay);
  showToast(p.name,p.avc,p.bet,m,pay);
  winDing();
  addHistChip(m);
  // Replace or remove ghost
  if(Math.random()>.45)ghostPool[i]={name:rn(),avc:ra(),bet:rb()};
  else ghostPool.splice(i,1);
  renderGhosts();
}

/* ══ MAIN GAME ENGINE ══ */
const gc=document.getElementById('gameCanvas'),gctx=gc.getContext('2d');
const pts=[],maxP=200;
let gState='waiting',mult=1,animF,cdAnimF;
let crashAt=genCrash(),elapsed=0,lastT=null,pAngle=0;
let flyAway=false,flyX=0,flyY=0,flyVX=0,flyVY=0;
let cdSec=3,cdInterval=null;
const PX=0.78;

function genCrash(){
  const r=Math.random();
  // Preview screen biased toward high multipliers — encourages registration
  if(r<.15)return+(2+Math.random()*2).toFixed(2);      // 15% crash at 2–4×
  if(r<.40)return+(4+Math.random()*6).toFixed(2);      // 25% crash at 4–10×
  if(r<.70)return+(10+Math.random()*20).toFixed(2);    // 30% crash at 10–30×
  if(r<.90)return+(30+Math.random()*40).toFixed(2);    // 20% crash at 30–70×
  return+(70+Math.random()*80).toFixed(2);              // 10% crash at 70–150×
}
function rCv(){gc.width=gc.offsetWidth;gc.height=gc.offsetHeight;}
rCv();window.addEventListener('resize',rCv);

// Wave parameters — randomised each round
let waveParams = [];
function genWaveParams(){
  waveParams = [];
  const count = 2 + Math.floor(Math.random()*2);
  for(let i=0;i<count;i++){
    waveParams.push({
      freq:  0.4 + Math.random()*1.2,  // slow gentle waves
      amp:   10  + Math.random()*16,   // small amplitude — just a wobble
      phase: Math.random()*Math.PI*2
    });
  }
}
genWaveParams();

// Wave wobble — small, fades as multiplier grows
function waveOffset(t){
  if(t<=0) return 0;
  let y=0;
  waveParams.forEach(w=>{ y += Math.sin(t*w.freq + w.phase)*w.amp; });
  const fade = Math.max(0, 1-(mult-1)/20);
  return y * fade;
}

// mY: maps multiplier to Y — keeps plane in safe zone (never above 15% from top, never below 85% from top)
function mY(m,H){
  const topMargin    = H * 0.15;  // plane never goes above this
  const bottomMargin = H * 0.88;  // plane starts here at 1x
  const progress = Math.sqrt((m-1) / Math.max(crashAt-1, 0.5));
  return bottomMargin - progress * (bottomMargin - topMargin);
}
function iX(i,W){
  if(pts.length<=1) return 0;
  return (i/(pts.length-1))*W*0.88;
}

function drawPlane(x,y,angle,alpha=1){
  gctx.save();
  gctx.globalAlpha=alpha;
  gctx.translate(x,y);
  gctx.rotate(angle);
  const S=1.45;
  gctx.scale(S,S);
  // Exhaust flame
  const fg=gctx.createLinearGradient(-38,0,-12,0);
  fg.addColorStop(0,'rgba(255,120,20,0)');fg.addColorStop(0.5,'rgba(255,100,0,0.6)');fg.addColorStop(1,'rgba(255,210,60,0.85)');
  gctx.fillStyle=fg;gctx.beginPath();gctx.moveTo(-12,-4);gctx.lineTo(-38,0);gctx.lineTo(-12,4);gctx.closePath();gctx.fill();
  // Red fuselage
  gctx.shadowColor='rgba(255,40,40,0.6)';gctx.shadowBlur=14;
  gctx.fillStyle='#CC1122';
  gctx.beginPath();gctx.moveTo(26,0);
  gctx.bezierCurveTo(20,-4,0,-7,-12,-5);gctx.lineTo(-18,-4);gctx.lineTo(-18,4);gctx.lineTo(-12,5);
  gctx.bezierCurveTo(0,7,20,4,26,0);gctx.closePath();gctx.fill();
  // White stripe
  gctx.shadowBlur=0;gctx.strokeStyle='rgba(255,255,255,0.55)';gctx.lineWidth=1.2;
  gctx.beginPath();gctx.moveTo(22,0);gctx.bezierCurveTo(12,-2.5,-2,-3,-14,-2.5);gctx.stroke();
  // Cockpit
  gctx.fillStyle='rgba(180,220,255,0.85)';gctx.strokeStyle='rgba(255,255,255,0.4)';gctx.lineWidth=0.8;
  gctx.beginPath();gctx.ellipse(10,-2,5,3.5,-0.2,0,Math.PI*2);gctx.fill();gctx.stroke();
  // Wings
  gctx.fillStyle='#AA0F1E';gctx.shadowColor='rgba(200,20,30,0.5)';gctx.shadowBlur=8;
  gctx.beginPath();gctx.moveTo(4,-5);gctx.lineTo(-4,-26);gctx.lineTo(-10,-24);gctx.lineTo(-7,-5);gctx.closePath();gctx.fill();
  gctx.beginPath();gctx.moveTo(4,5);gctx.lineTo(-4,26);gctx.lineTo(-10,24);gctx.lineTo(-7,5);gctx.closePath();gctx.fill();
  // Wingtip lights
  gctx.fillStyle='rgba(255,255,100,0.9)';gctx.shadowColor='rgba(255,255,0,0.8)';gctx.shadowBlur=6;
  gctx.beginPath();gctx.arc(-5,-26,1.5,0,Math.PI*2);gctx.fill();
  gctx.beginPath();gctx.arc(-5,26,1.5,0,Math.PI*2);gctx.fill();
  // Tail fin
  gctx.shadowBlur=0;gctx.fillStyle='#AA0F1E';
  gctx.beginPath();gctx.moveTo(-12,0);gctx.lineTo(-18,-11);gctx.lineTo(-18,0);gctx.closePath();gctx.fill();
  // Horizontal tails
  gctx.fillStyle='#BB1020';
  gctx.beginPath();gctx.moveTo(-13,-1);gctx.lineTo(-18,-8);gctx.lineTo(-20,-7);gctx.lineTo(-15,-1);gctx.closePath();gctx.fill();
  gctx.beginPath();gctx.moveTo(-13,1);gctx.lineTo(-18,8);gctx.lineTo(-20,7);gctx.lineTo(-15,1);gctx.closePath();gctx.fill();
  // Spinning propeller
  const propAngle=(Date.now()/80)%(Math.PI*2);
  gctx.save();gctx.translate(27,0);gctx.rotate(propAngle);
  gctx.fillStyle='rgba(255,255,255,0.9)';gctx.shadowColor='rgba(255,255,255,0.5)';gctx.shadowBlur=4;
  for(let b=0;b<3;b++){gctx.save();gctx.rotate((Math.PI*2/3)*b);gctx.beginPath();gctx.ellipse(0,-7,1.8,6,0,0,Math.PI*2);gctx.fill();gctx.restore();}
  gctx.fillStyle='#dddddd';gctx.shadowBlur=0;gctx.beginPath();gctx.arc(0,0,2.5,0,Math.PI*2);gctx.fill();
  gctx.restore();
  gctx.restore();
}

function drawGraph(){
  const W=gc.width, H=gc.height;
  gctx.clearRect(0,0,W,H);

  // If only the seed point exists, draw plane at corner and wait
  if(pts.length<2){
    if(pts.length===1 && gState==='flying') drawPlane(26, pts[0].y, 0);
    return;
  }

  const crashed = (gState==='crashed');
  const lineColor = crashed ? '#ff4444' : '#e8192c';
  const li = pts.length-1;

  // Map index → x: index 0 = left edge, grows right as more pts added
  // When pts is full (maxP) the curve fills drawW
  const PLANE_W = 65;
  const drawW = W - PLANE_W - 10;
  function sX(i){ return (i / (maxP-1)) * drawW; }

  const tipX = sX(li);
  const tipY = pts[li].y;

  // ── Smooth Catmull-Rom path — starts at bottom-left (0,H), grows right ──
  function buildSmoothPath(){
    gctx.moveTo(sX(0), H);           // anchor at bottom below first point
    gctx.lineTo(sX(0), pts[0].y);    // rise to first point
    for(let i=0;i<li;i++){
      const y0=pts[Math.max(i-1,0)].y, y1=pts[i].y,
            y2=pts[i+1].y,            y3=pts[Math.min(i+2,li)].y;
      const x1=sX(i), x2=sX(i+1);
      const cp1x=x1+(x2-sX(Math.max(i-1,0)))/6;
      const cp1y=y1+(y2-y0)/6;
      const cp2x=x2-(sX(Math.min(i+2,li))-x1)/6;
      const cp2y=y2-(y3-y1)/6;
      gctx.bezierCurveTo(cp1x,cp1y,cp2x,cp2y,x2,y2);
    }
  }

  // ── Fade fill ──
  const grad=gctx.createLinearGradient(0,H,0,0);
  if(crashed){
    grad.addColorStop(0,'rgba(255,50,50,0.7)');
    grad.addColorStop(0.5,'rgba(255,50,50,0.15)');
    grad.addColorStop(1,'rgba(255,50,50,0.0)');
  } else {
    grad.addColorStop(0,'rgba(210,10,30,0.85)');
    grad.addColorStop(0.4,'rgba(210,10,30,0.2)');
    grad.addColorStop(1,'rgba(210,10,30,0.0)');
  }
  gctx.beginPath();
  buildSmoothPath();
  gctx.lineTo(tipX, H);
  gctx.lineTo(sX(0), H);
  gctx.closePath();
  gctx.fillStyle=grad; gctx.fill();

  // ── Glowing curve line ──
  gctx.beginPath();
  buildSmoothPath();
  gctx.strokeStyle=lineColor; gctx.lineWidth=3;
  gctx.shadowColor=lineColor; gctx.shadowBlur=14;
  gctx.lineJoin='round'; gctx.lineCap='round';
  gctx.stroke(); gctx.shadowBlur=0;

  // ── Y-axis scale — multiplier labels on left ──
  const ySteps=[1,1.5,2,3,5,10,20,50,100,200];
  const topMargin=H*0.12, botMargin=H*0.92;
  // Compute what mult value maps to each Y position (inverse of mY)
  // mY(m,H) = botMargin - sqrt((m-1)/max(crashAt-1,0.5)) * (botMargin-topMargin)
  // We show a label if its Y is within the visible canvas
  gctx.save();
  gctx.font='bold 10px monospace';
  gctx.textAlign='right';
  gctx.textBaseline='middle';
  ySteps.forEach(v=>{
    if(v > mult*1.3+0.5) return; // don't show labels above current mult
    const progress=Math.sqrt((v-1)/Math.max(crashAt-1,0.5));
    const y=botMargin - progress*(botMargin-topMargin);
    if(y<8||y>H-8) return;
    // Dashed grid line
    gctx.setLineDash([3,6]);
    gctx.lineWidth=0.8;
    gctx.strokeStyle='rgba(255,255,255,0.08)';
    gctx.beginPath(); gctx.moveTo(32,y); gctx.lineTo(W,y); gctx.stroke();
    gctx.setLineDash([]);
    // Tick mark
    gctx.strokeStyle='rgba(255,255,255,0.3)';
    gctx.lineWidth=1;
    gctx.beginPath(); gctx.moveTo(28,y); gctx.lineTo(34,y); gctx.stroke();
    // Label
    gctx.fillStyle='rgba(255,255,255,0.45)';
    gctx.fillText(v+'×', 26, y);
  });

  // ── X-axis scale — time labels at bottom ──
  const totalSecs=Math.max(elapsed,0.5);
  const xStep=totalSecs>30?10:totalSecs>10?5:totalSecs>4?2:1;
  gctx.font='bold 9px monospace';
  gctx.textAlign='center';
  gctx.textBaseline='top';
  for(let s=0;s<=Math.ceil(totalSecs);s+=xStep){
    const frac=s/totalSecs;
    const x=frac*tipX; // scale time labels to match where the curve tip currently is
    if(x<10||x>W-10) continue;
    gctx.strokeStyle='rgba(255,255,255,0.05)';
    gctx.lineWidth=0.8;
    gctx.setLineDash([2,5]);
    gctx.beginPath(); gctx.moveTo(x,0); gctx.lineTo(x,H-14); gctx.stroke();
    gctx.setLineDash([]);
    gctx.strokeStyle='rgba(255,255,255,0.2)';
    gctx.lineWidth=1;
    gctx.beginPath(); gctx.moveTo(x,H-14); gctx.lineTo(x,H-8); gctx.stroke();
    gctx.fillStyle='rgba(255,255,255,0.3)';
    gctx.fillText(s+'s', x, H-12);
  }
  // Bottom baseline
  gctx.strokeStyle='rgba(255,255,255,0.1)';
  gctx.lineWidth=1;
  gctx.setLineDash([]);
  gctx.beginPath(); gctx.moveTo(0,H-14); gctx.lineTo(W,H-14); gctx.stroke();
  gctx.restore();

  // ── Plane — flat, tail exactly on curve tip, always visible ──
  if(flyAway){
    flyX+=flyVX; flyY+=flyVY; flyVY-=0.4; flyVX+=0.2;
    drawPlane(flyX,flyY,0);
  } else if(!crashed && pts.length>=2){
    drawPlane(tipX+26, tipY, 0);
  }
}

function setMult(t,c){const el=document.getElementById('cMult');el.textContent=t;el.className='canvas-mult'+(c?' crashed':'');}

function startCountdown(){
  gState='countdown';cdSec=3;
  document.getElementById('cStatus').textContent='NEXT ROUND STARTING...';
  setMult('',false);pts.length=0;flyAway=false;
  seedGhosts(); rCv();
  cdInterval=setInterval(()=>{cdSec--;if(cdSec<=0){clearInterval(cdInterval);cancelAnimationFrame(cdAnimF);startRound();}},1000);
  function cdDraw(){
    const W=gc.width,H=gc.height;gctx.clearRect(0,0,W,H);
    gctx.save();
    gctx.font='bold '+(Math.min(W,H)*.28)+'px monospace';
    gctx.fillStyle='rgba(232,25,44,.13)';gctx.textAlign='center';gctx.textBaseline='middle';
    gctx.fillText(cdSec>0?cdSec:'GO!',W/2,H/2);
    gctx.font='11px monospace';gctx.fillStyle='rgba(255,255,255,.2)';
    gctx.fillText('PLACING BETS...',W/2,H/2+Math.min(W,H)*.21);
    gctx.restore();
    cdAnimF=requestAnimationFrame(cdDraw);
  }
  cdDraw();
}

function startRound(){
  gState='flying';crashAt=genCrash();elapsed=0;mult=1;lastT=null;
  pAngle=0;
  flyAway=false;pts.length=0;
  genWaveParams();
  transitionPvToFlying();
  document.getElementById('cStatus').textContent='ROUND LIVE — CASH OUT BEFORE CRASH!';
  setMult('1.00x',false);
  if(audioOk&&!muted) playTakeoffWhoosh();

  // ── Takeoff: plane slides in from left edge to corner (0,H) over 700ms ──
  const TAKEOFF_MS=700;
  let tkStart=null;
  function takeoffAnim(ts){
    if(!tkStart) tkStart=ts;
    const prog=Math.min((ts-tkStart)/TAKEOFF_MS,1);
    const eased=1-Math.pow(1-prog,2);
    const W=gc.width,H=gc.height;
    gctx.clearRect(0,0,W,H);
    // Plane enters from left off-screen, stops at (26, H) — the exact corner start
    const px = -60 + eased*86;   // -60 → 26  (matches sX(0)+26 = 26)
    const py = H;                 // stays at bottom
    drawPlane(px, py, 0);
    if(prog<1){ requestAnimationFrame(takeoffAnim); return; }

    // ── Takeoff done — seed first point at bottom-left, start game loop ──
    pts.push({x:0, y:H});
    let lastDisplayT=0;
    function loop(ts){
      if(!lastT)lastT=ts;
      const dt=Math.min((ts-lastT)/1000,0.1);lastT=ts;
      elapsed+=dt;mult=parseFloat((1+elapsed*0.15).toFixed(2));
      if(mult<1)mult=1;
      if(mult>=crashAt){mult=crashAt;gState='crashed';doCrash();return;}
      if(ts-lastDisplayT>200){setMult(mult.toFixed(2)+'x',false);lastDisplayT=ts;}
      const W=gc.width,H=gc.height;
      const baseY=mY(mult,H);
      const rawY=baseY+waveOffset(elapsed);
      const safeY=Math.max(H*0.08,Math.min(H*0.92,rawY));
      const wx=pts[pts.length-1].x+1;
      pts.push({x:wx,y:safeY});
      if(pts.length>maxP)pts.shift();
      setEngineIntensity(mult);
      tickBotCashouts(mult);
      drawGraph();animF=requestAnimationFrame(loop);
    }
    animF=requestAnimationFrame(loop);
  }
  requestAnimationFrame(takeoffAnim);
}

function doCrash(){
  cancelAnimationFrame(animF);
  crashSnd();
  setMult(mult.toFixed(2)+'x CRASHED!',true);
  document.getElementById('cStatus').textContent='CRASHED!';
  addHistChip(mult);
  activeBotBets.forEach(ab=>{ if(!ab.cashed){ pvLossCard(ab); addLossFeed(ab.bot.n,ab.bot.a,ab.bet); } });
  activeBotBets=[];ghostPool=[];
  const li2=pts.length-1;
  const _drawW=gc.width-65-10;
  const crashTipX = li2>=0 ? (li2/(maxP-1))*_drawW + 26 : gc.width*0.5;
  const crashTipY = li2>=0 ? pts[li2].y : gc.height/2;
  flyX=crashTipX; flyY=crashTipY;
  flyAway=true; flyVX=9; flyVY=-6;
  function flyLoop(){drawGraph();if(flyX<gc.width+120&&flyY>-120)requestAnimationFrame(flyLoop);else{flyAway=false;drawGraph();}}
  requestAnimationFrame(flyLoop);
  setTimeout(()=>{flyAway=false;gctx.clearRect(0,0,gc.width,gc.height);startCountdown();},7000);
}

function addHistChip(m){
  const strip=document.getElementById('histStrip');
  const c=m<2?'low':m<5?'mid':m<20?'high':'mega';
  const chip=document.createElement('div');chip.className='hchip '+c;chip.textContent=m.toFixed(2)+'x';
  strip.appendChild(chip);strip.scrollLeft=strip.scrollWidth;
  const chips=strip.querySelectorAll('.hchip');if(chips.length>22)chips[0].remove();
}

setTimeout(()=>startCountdown(),800);
</script>
</body>
</html>