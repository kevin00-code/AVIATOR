<?php
require_once 'includes/security.php';
startSecureSession();

// Already logged in?
if (!empty($_SESSION['user_id'])) {
    header('Location: ' . ($_SESSION['role'] === 'admin' ? 'pages/admin.php' : 'pages/dashboard.php'));
    exit;
}

// New visitor with no message — send to preview so they can watch the game first
// Direct login links (?login=1) and post-action messages bypass this
if (empty($_GET['msg']) && empty($_GET['login']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: pages/preview.php'); exit;
}

trackVisit('login');

$error = '';
$info  = '';

if (isset($_GET['msg'])) {
    $msgs = [
        'logged_out'      => ['info',    'You have been logged out.'],
        'session_expired'   => ['warning', 'Session expired. Please log in again.'],
        'account_disabled'  => ['error',   'Your account has been disabled. Please contact support.'],
        'registered'      => ['success', 'Registration successful! Please log in.'],
        'pw_reset'        => ['success', 'Password reset successful. Please log in.'],
    ];
    $m = $msgs[$_GET['msg']] ?? null;
    if ($m) $info = "<div class='alert alert-{$m[0]}'>" . ($m[0]==='info'?'ℹ️':($m[0]==='warning'?'⚠️':'✅')) . " " . htmlspecialchars($m[1]) . "</div>";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF check
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Security validation failed. Please refresh and try again.';
    } else {
        $username = sanitizeString($_POST['username'] ?? '', 50);
        $password = $_POST['password'] ?? '';   // raw — will be verified against hash

        if (empty($username) || empty($password)) {
            $error = 'Please fill in all fields.';
        } else {
            // Rate limiting
            $rl = checkRateLimit($username);
            if ($rl['limited']) {
                $mins = ceil($rl['remaining'] / 60);
                $error = "Too many failed attempts. Please wait {$mins} minute(s).";
            } else {
                try {
                    $db   = getDB();
                    $stmt = $db->prepare("SELECT * FROM users WHERE username = ? LIMIT 1");
                    $stmt->execute([$username]);
                    $user = $stmt->fetch();

                    if ($user && verifyPassword($password, $user['password'])) {
                        // Block deactivated accounts before doing anything else
                        if (!$user['is_active']) {
                            $error = 'Your account has been disabled. Please contact support.';
                        } else {
                            clearLoginAttempts($username);
                            // Update last_login — do NOT touch is_active here
                            $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")
                               ->execute([$user['id']]);
                            setUserSession($user);
                            header('Location: ' . ($user['role'] === 'admin' ? 'pages/admin.php' : 'pages/dashboard.php'));
                            exit;
                        }
                    } else {
                        recordFailedAttempt($username);
                        $rlNew = checkRateLimit($username);
                        $left  = MAX_LOGIN_ATTEMPTS - $rlNew['attempts'];
                        $error = $left > 0
                            ? "Invalid username or password. {$left} attempt(s) left."
                            : 'Account locked. Try again in ' . LOCKOUT_MINUTES . ' minutes.';
                    }
                } catch (Exception $e) {
                    error_log($e->getMessage());
                    $error = 'A server error occurred. Please try again.';
                }
            }
        }
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta http-equiv="X-Frame-Options" content="DENY">
  <meta http-equiv="X-Content-Type-Options" content="nosniff">
  <title>Bet Aviator &mdash; Login | Kenya's #1 Crash Game</title>
  <meta name="description" content="Login to Bet Aviator and start playing Kenya's most exciting crash game. Win real KES via M-Pesa.">
  <meta name="robots" content="index, follow">
  <link rel="canonical" href="https://yourdomain.com/index.php">
  <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body>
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

<!-- Rate limit overlay -->
<div class="rl-overlay" id="rlOverlay">
  <div class="rl-box">
    <div style="font-size:46px;margin-bottom:14px">🔒</div>
    <h3>ACCESS LOCKED</h3>
    <p style="color:var(--t3);margin:10px 0">Too many failed attempts. Try again in:</p>
    <div id="rl-timer">15:00</div>
  </div>
</div>

<div class="auth-wrap">
  <div class="auth-card">
    <div class="auth-logo">
      <span class="ico">✈️</span>
      <div class="title">BET AVIATOR</div>
      <div class="sub">Sky High Wins</div>
    </div>

    <?= $info ?>
    <?php if ($error): ?>
    <div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" id="loginForm" novalidate>
      <?= csrfField() ?>

      <div class="form-group">
        <label class="form-label" for="username">Username</label>
        <div class="input-wrap">
          <span class="input-ico">👤</span>
          <input class="form-input" type="text" id="username" name="username"
            placeholder="Enter your username" autocomplete="username"
            maxlength="50" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required>
        </div>
        <div class="field-err" id="errUser">Username is required</div>
      </div>

      <div class="form-group">
        <label class="form-label" for="password">Password</label>
        <div class="input-wrap">
          <span class="input-ico">🔒</span>
          <input class="form-input" type="password" id="password" name="password"
            placeholder="Enter your password" autocomplete="current-password" required>
          <button class="eye-btn" type="button" id="eyeBtn" aria-label="Toggle password">👁️</button>
        </div>
        <div class="field-err" id="errPw">Password is required</div>
      </div>

      <div style="text-align:right;margin-bottom:18px">
        <a href="pages/forgot-password.php" style="font-size:.85rem;color:var(--t3);transition:color .2s"
          onmouseover="this.style.color='var(--red)'" onmouseout="this.style.color='var(--t3)'">
          Forgot password?
        </a>
      </div>

      <button class="btn btn-primary" type="submit" id="loginBtn">
        <span id="btnTxt">🚀 LAUNCH IN</span>
      </button>
    </form>

    <div class="auth-footer">
      New to Bet Aviator? <a href="pages/register.php">Create Account →</a>
    </div>
  </div>
</div>

<script>
  // Stars
  const sc = document.getElementById('stars');
  for (let i = 0; i < 110; i++) {
    const s = document.createElement('div'); s.className = 'star';
    const sz = Math.random() * 2.4 + 0.4;
    s.style.cssText = `width:${sz}px;height:${sz}px;left:${Math.random()*100}%;top:${Math.random()*100}%;--d:${Math.random()*4+2}s;--dl:-${Math.random()*4}s`;
    sc.appendChild(s);
  }

  // Eye toggle
  let eyeOpen = false;
  const eye = document.getElementById('eyeBtn'), pw = document.getElementById('password');
  eye.addEventListener('click', () => {
    eyeOpen = !eyeOpen; pw.type = eyeOpen ? 'text' : 'password'; eye.textContent = eyeOpen ? '🙈' : '👁️';
  });

  // Client-side validation before submit
  document.getElementById('loginForm').addEventListener('submit', function(e) {
    let ok = true;
    const u = document.getElementById('username').value.trim();
    const p = document.getElementById('password').value;
    const eu = document.getElementById('errUser'), ep = document.getElementById('errPw');
    eu.classList.remove('show'); ep.classList.remove('show');
    if (!u) { eu.classList.add('show'); ok = false; }
    if (!p) { ep.classList.add('show'); ok = false; }
    if (!ok) { e.preventDefault(); return; }
    document.getElementById('btnTxt').innerHTML = '<span class="spinner"></span> AUTHENTICATING...';
    document.getElementById('loginBtn').disabled = true;
  });
</script>
</body>
</html>