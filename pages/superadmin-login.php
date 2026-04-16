<?php
require_once '../includes/security.php';
startSecureSession();

// ── IP RESTRICTION ───────────────────────────────────────────────────────────
$allowed_ips = ['127.0.0.1','::1' /*, 'YOUR.LIVE.IP.HERE' */];
$visitor_ip  = filter_var(
    $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '',
    FILTER_VALIDATE_IP
);
if ($visitor_ip && strpos($visitor_ip, ',') !== false) $visitor_ip = trim(explode(',', $visitor_ip)[0]);
if (!$visitor_ip || !in_array($visitor_ip, $allowed_ips, true)) {
    http_response_code(404); exit('<!DOCTYPE html><html><head><title>404 Not Found</title></head><body><h1>Not Found</h1></body></html>');
}
// ─────────────────────────────────────────────────────────────────────────────

// Lock/revoke super admin session
if (($_GET['lock'] ?? '') === '1') {
    unset($_SESSION['superadmin_verified'], $_SESSION['superadmin_verified_at']);
    header('Location: admin.php?tab=overview'); exit;
}

// Must already be logged in as admin to access this page
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: admin-login.php'); exit;
}

// Already verified this session — go straight to admin
if (!empty($_SESSION['superadmin_verified'])) {
    header('Location: admin.php?tab=admins'); exit;
}

$db = getDB();
$me = $db->prepare("SELECT * FROM users WHERE id=? AND role='admin' LIMIT 1");
$me->execute([$_SESSION['user_id']]);
$me = $me->fetch();

// Only the SUPERADMIN account can use this page
define('SUPERADMIN', 'admin');
if (!$me || $me['username'] !== SUPERADMIN) {
    http_response_code(403);
    exit('<!DOCTYPE html><html><head><title>403 Forbidden</title></head><body><h1>Access Denied</h1></body></html>');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Security validation failed. Please try again.';
    } else {
        $password = $_POST['sa_password'] ?? '';
        $rl = checkRateLimit('superadmin_' . $me['id']);
        if ($rl['limited']) {
            $error = 'Too many attempts. Wait ' . ceil($rl['remaining'] / 60) . ' min.';
        } elseif (empty($password)) {
            $error = 'Password required.';
        } elseif (!verifyPassword($password, $me['password'])) {
            recordFailedAttempt('superadmin_' . $me['id']);
            $error = 'Incorrect super admin password.';
        } else {
            clearLoginAttempts('superadmin_' . $me['id']);
            $_SESSION['superadmin_verified'] = true;
            $_SESSION['superadmin_verified_at'] = time();
            header('Location: admin.php?tab=admins'); exit;
        }
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta http-equiv="X-Frame-Options" content="DENY">
  <title>BET AVIATOR — Super Admin</title>
  <link rel="stylesheet" href="../assets/css/styles.css">
  <style>
    .sa-card{
      max-width:420px;width:100%;margin:0 auto;
      background:linear-gradient(145deg,rgba(10,0,20,.95),rgba(20,5,35,.95));
      border:1px solid rgba(124,58,237,.35);border-radius:20px;
      padding:40px 36px;box-shadow:0 0 60px rgba(124,58,237,.2);
    }
    .sa-logo{text-align:center;margin-bottom:32px}
    .sa-shield{font-size:3rem;display:block;margin-bottom:12px}
    .sa-title{
      font-family:'Orbitron',monospace;font-size:1.3rem;font-weight:900;
      letter-spacing:3px;
      background:linear-gradient(135deg,#7c3aed,#a855f7);
      -webkit-background-clip:text;background-clip:text;color:transparent;
    }
    .sa-sub{font-size:.75rem;color:rgba(255,255,255,.35);letter-spacing:2px;margin-top:4px;text-transform:uppercase}
    .sa-user{
      background:rgba(124,58,237,.1);border:1px solid rgba(124,58,237,.25);
      border-radius:10px;padding:10px 14px;margin-bottom:24px;
      display:flex;align-items:center;gap:10px;
    }
    .sa-av{
      width:36px;height:36px;border-radius:50%;
      background:linear-gradient(135deg,#7c3aed,#a855f7);
      display:flex;align-items:center;justify-content:center;
      font-family:'Orbitron',monospace;font-size:.9rem;font-weight:700;color:#fff;
    }
    .sa-uname{font-family:'Orbitron',monospace;font-size:.7rem;letter-spacing:1px;color:#a855f7}
    .sa-role{font-size:.58rem;color:rgba(255,255,255,.4);letter-spacing:1px}
    .sa-divider{height:1px;background:rgba(124,58,237,.2);margin:0 0 24px}
    .sa-info{
      font-size:.68rem;color:rgba(255,255,255,.35);text-align:center;
      margin-bottom:20px;line-height:1.6;
    }
    .btn-sa{
      background:linear-gradient(135deg,#7c3aed,#a855f7);
      color:#fff;border:none;border-radius:12px;padding:14px;
      font-family:'Orbitron',monospace;font-size:.78rem;font-weight:700;
      letter-spacing:2px;width:100%;cursor:pointer;margin-top:6px;
      transition:all .2s;
    }
    .btn-sa:hover{transform:translateY(-1px);box-shadow:0 6px 20px rgba(124,58,237,.4)}
    .sa-back{text-align:center;margin-top:18px}
    .sa-back a{font-size:.7rem;color:rgba(255,255,255,.3);text-decoration:none}
    .sa-back a:hover{color:rgba(255,255,255,.6)}
    .auth-wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px}
    .sa-lock-icon{
      width:56px;height:56px;border-radius:50%;margin:0 auto 8px;
      background:rgba(124,58,237,.15);border:2px solid rgba(124,58,237,.4);
      display:flex;align-items:center;justify-content:center;font-size:1.6rem;
    }
  </style>
</head>
<body>
<div class="space-bg"></div>
<div class="stars" id="stars"></div>
<div class="grid-overlay"></div>
<div class="plane-container">
  <div class="plane p1">✈️</div><div class="plane p2">✈️</div>
  <div class="plane p3">✈️</div>
</div>

<div class="auth-wrap">
  <div class="sa-card">
    <div class="sa-logo">
      <div class="sa-lock-icon">🔐</div>
      <div class="sa-title">SUPER ADMIN</div>
      <div class="sa-sub">Elevated Access Required</div>
    </div>

    <!-- Logged in as -->
    <div class="sa-user">
      <div class="sa-av"><?= strtoupper(substr($me['username'],0,1)) ?></div>
      <div>
        <div class="sa-uname"><?= htmlspecialchars($me['username']) ?></div>
        <div class="sa-role">⭐ SUPER ADMINISTRATOR</div>
      </div>
    </div>

    <div class="sa-divider"></div>

    <div class="sa-info">
      Enter your super admin password to access<br>
      <strong style="color:rgba(168,85,247,.8)">Fund Site</strong> and <strong style="color:rgba(168,85,247,.8)">Manage Admins</strong>
    </div>

    <?php if($error): ?>
    <div class="alert alert-error" style="margin-bottom:16px">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" id="saForm">
      <?= csrfField() ?>
      <div class="form-group">
        <label class="form-label">Super Admin Password</label>
        <div class="input-wrap">
          <span class="input-ico">🔐</span>
          <input class="form-input" type="password" id="sapw" name="sa_password"
            placeholder="Enter your password" maxlength="100"
            autocomplete="current-password" required autofocus>
          <button class="eye-btn" type="button" id="saeye">👁️</button>
        </div>
      </div>
      <button class="btn-sa" type="submit" id="saBtn">
        <span id="saTxt">🔐 VERIFY & ENTER</span>
      </button>
    </form>

    <div class="sa-back">
      <a href="admin.php">← Back to Admin Dashboard</a>
    </div>
  </div>
</div>

<script>
  // Stars
  const sc=document.getElementById('stars');
  for(let i=0;i<100;i++){const s=document.createElement('div');s.className='star';const sz=Math.random()*2+.4;s.style.cssText=`width:${sz}px;height:${sz}px;left:${Math.random()*100}%;top:${Math.random()*100}%;--d:${Math.random()*4+2}s;--dl:-${Math.random()*4}s`;sc.appendChild(s);}
  // Eye toggle
  let eo=false;
  document.getElementById('saeye').addEventListener('click',()=>{
    eo=!eo;
    document.getElementById('sapw').type=eo?'text':'password';
    document.getElementById('saeye').textContent=eo?'🙈':'👁️';
  });
  // Submit spinner
  document.getElementById('saForm').addEventListener('submit',()=>{
    document.getElementById('saTxt').innerHTML='<span class="spinner"></span> Verifying...';
    document.getElementById('saBtn').disabled=true;
  });
</script>
</body>
</html>