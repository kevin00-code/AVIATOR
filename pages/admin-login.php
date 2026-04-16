<?php
require_once '../includes/security.php';
startSecureSession();

// ── IP RESTRICTION ───────────────────────────────────────────────────────────
// Add YOUR IP address(es) here. To find your IP visit: https://whatismyip.com
// On live server also add your static hosting/VPN IP.
$allowed_ips = [
    '127.0.0.1',   // localhost IPv4
    '::1',         // localhost IPv6
    // 'YOUR.LIVE.IP.HERE',  // ← add your real IP before going live
];
$visitor_ip = filter_var(
    $_SERVER['HTTP_CF_CONNECTING_IP'] ??   // Cloudflare real IP
    $_SERVER['HTTP_X_FORWARDED_FOR'] ??    // Proxy
    $_SERVER['REMOTE_ADDR'] ?? '',
    FILTER_VALIDATE_IP
);
// Extract first IP if comma-separated
if ($visitor_ip && strpos($visitor_ip, ',') !== false) {
    $visitor_ip = trim(explode(',', $visitor_ip)[0]);
}
if (!$visitor_ip || !in_array($visitor_ip, $allowed_ips, true)) {
    http_response_code(404);
    // Return a generic 404 — never reveal that an admin page exists
    exit('<!DOCTYPE html><html><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL was not found on this server.</p></body></html>');
}
// ─────────────────────────────────────────────────────────────────────────────

if (!empty($_SESSION['user_id']) && $_SESSION['role']==='admin') { header('Location: admin.php'); exit; }
trackVisit('admin-login');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Security validation failed.';
    } else {
        $username = sanitizeString($_POST['username'] ?? '', 50);
        $password = $_POST['password'] ?? '';
        $rl = checkRateLimit('admin_' . $username);
        if ($rl['limited']) {
            $error = 'Too many failed attempts. Wait ' . ceil($rl['remaining']/60) . ' min.';
        } elseif (empty($username) || empty($password)) {
            $error = 'All fields required.';
        } else {
            try {
                $db = getDB();
                $stmt = $db->prepare("SELECT * FROM users WHERE username=? AND role='admin' LIMIT 1");
                $stmt->execute([$username]);
                $user = $stmt->fetch();
                if ($user && verifyPassword($password, $user['password'])) {
                    clearLoginAttempts('admin_'.$username);
                    $db->prepare("UPDATE users SET last_login=NOW() WHERE id=?")->execute([$user['id']]);
                    setUserSession($user);
                    header('Location: admin.php'); exit;
                } else {
                    recordFailedAttempt('admin_'.$username);
                    $error = 'Invalid admin credentials.';
                }
            } catch (Exception $e) { error_log($e->getMessage()); $error = 'Server error.'; }
        }
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta http-equiv="X-Frame-Options" content="DENY">
  <title>BET AVIATOR — Admin Login</title>
  <link rel="stylesheet" href="../assets/css/styles.css">
</head>
<body>
<div class="space-bg"></div><div class="stars" id="stars"></div><div class="grid-overlay"></div>
<div class="plane-container">
  <div class="plane p1">✈️</div><div class="plane p2">✈️</div><div class="plane p3">✈️</div>
  <div class="plane p4">✈️</div><div class="plane p5">✈️</div>
</div>

<div class="auth-wrap">
  <div class="auth-card">
    <div class="auth-logo">
      <span class="ico">🛡️</span>
      <div class="title" style="background:linear-gradient(135deg,#7c3aed,#e8192c);-webkit-background-clip:text;background-clip:text">ADMIN</div>
      <div class="sub">Restricted Access</div>
    </div>

    <?php if($error): ?><div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST" id="aForm">
      <?= csrfField() ?>
      <div class="form-group">
        <label class="form-label">Admin Username</label>
        <div class="input-wrap">
          <span class="input-ico">👤</span>
          <input class="form-input" type="text" name="username" placeholder="Admin username"
            maxlength="50" autocomplete="username" required>
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Admin Password</label>
        <div class="input-wrap">
          <span class="input-ico">🔒</span>
          <input class="form-input" type="password" id="apw" name="password" placeholder="Admin password"
            maxlength="100" autocomplete="current-password" required>
          <button class="eye-btn" type="button" id="aeye">👁️</button>
        </div>
      </div>
      <button class="btn btn-admin w-full" type="submit" id="aBtn">
        <span id="aTxt">🛡️ ADMIN LOGIN</span>
      </button>
    </form>
    <div class="auth-footer"><a href="../index.php">← User Login</a></div>
  </div>
</div>

<script>
  const sc=document.getElementById('stars');
  for(let i=0;i<110;i++){const s=document.createElement('div');s.className='star';const sz=Math.random()*2.4+.4;s.style.cssText=`width:${sz}px;height:${sz}px;left:${Math.random()*100}%;top:${Math.random()*100}%;--d:${Math.random()*4+2}s;--dl:-${Math.random()*4}s`;sc.appendChild(s);}
  let eo=false;
  document.getElementById('aeye').addEventListener('click',()=>{eo=!eo;document.getElementById('apw').type=eo?'text':'password';document.getElementById('aeye').textContent=eo?'🙈':'👁️';});
  document.getElementById('aForm').addEventListener('submit',()=>{document.getElementById('aTxt').innerHTML='<span class="spinner"></span>';document.getElementById('aBtn').disabled=true;});
</script>
</body>
</html>