<?php
require_once '../includes/security.php';
startSecureSession();
trackVisit('forgot-password');

$sent = false; $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Security validation failed.';
    } else {
        $email = sanitizeEmail($_POST['email'] ?? '');
        if (!validateEmail($email)) {
            $error = 'Please enter a valid email address.';
        } else {
            try {
                $db   = getDB();
                $stmt = $db->prepare("SELECT id, username FROM users WHERE email = ? LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch();
                // Always show success to prevent email enumeration
                if ($user) {
                    $token   = bin2hex(random_bytes(32));
                    $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
                    // Invalidate old tokens
                    $db->prepare("UPDATE password_resets SET used=1 WHERE email=?")->execute([$email]);
                    $db->prepare("INSERT INTO password_resets (email,token,expires_at) VALUES (?,?,?)")
                       ->execute([$email, $token, $expires]);
                    $resetLink = APP_URL . '/pages/reset-password.php?token=' . urlencode($token);
                    // ── SEND EMAIL ───────────────────────────────────────
                    $subject = 'Aviator PLUS — Reset Your Password';
                    $body    = "Hello {$user['username']},\n\nClick the link below to reset your password (valid 1 hour):\n\n{$resetLink}\n\nIf you didn't request this, ignore this email.\n\n— Aviator PLUS Team";
                    $headers = "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM . ">\r\nContent-Type: text/plain; charset=UTF-8";
                    // mail() works on localhost with XAMPP + configured sendmail
                    // For live use: replace with PHPMailer + SMTP
                    @mail($email, $subject, $body, $headers);
                }
                $sent = true;
            } catch (Exception $e) {
                error_log($e->getMessage());
                $error = 'Server error. Please try again.';
            }
        }
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta http-equiv="X-Frame-Options" content="DENY">
  <title>AVIATOR PLUS — Forgot Password</title>
  <meta name="robots" content="noindex, nofollow">
  <link rel="stylesheet" href="../assets/css/styles.css">
</head>
<body>
<div class="space-bg"></div><div class="stars" id="stars"></div><div class="grid-overlay"></div>
<div class="plane-container">
  <div class="plane p1">✈️</div><div class="plane p2">✈️</div>
  <div class="plane p3">✈️</div><div class="plane p4">✈️</div><div class="plane p5">✈️</div>
</div>

<div class="auth-wrap">
  <div class="auth-card">
    <div class="auth-logo">
      <span class="ico">🔑</span>
      <div class="title">AVIATOR PLUS</div>
      <div class="sub">Password Recovery</div>
    </div>

    <?php if ($sent): ?>
    <div class="alert alert-success">
      ✅ If that email is registered, a reset link has been sent. Check your inbox.
    </div>
    <a href="../index.php" class="btn btn-primary" style="display:flex;margin-top:8px">← Back to Login</a>
    <?php else: ?>

    <?php if ($error): ?><div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>

    <p class="auth-sub">Enter your email and we'll send you a link to reset your password.</p>

    <form method="POST" id="fpForm" novalidate>
      <?= csrfField() ?>
      <div class="form-group">
        <label class="form-label" for="email">Email Address</label>
        <div class="input-wrap">
          <span class="input-ico">📧</span>
          <input class="form-input" type="email" id="email" name="email"
            placeholder="your@email.com" maxlength="100" required>
        </div>
        <div class="field-err" id="errEmail">Please enter a valid email</div>
      </div>
      <button class="btn btn-primary" type="submit" id="fpBtn">
        <span id="fpTxt">📨 SEND RESET LINK</span>
      </button>
    </form>

    <?php endif; ?>

    <div class="auth-footer"><a href="../index.php">← Back to Login</a></div>
  </div>
</div>

<script>
  const sc=document.getElementById('stars');
  for(let i=0;i<110;i++){const s=document.createElement('div');s.className='star';const sz=Math.random()*2.4+.4;s.style.cssText=`width:${sz}px;height:${sz}px;left:${Math.random()*100}%;top:${Math.random()*100}%;--d:${Math.random()*4+2}s;--dl:-${Math.random()*4}s`;sc.appendChild(s);}
  document.getElementById('fpForm')?.addEventListener('submit',function(e){
    const em=document.getElementById('email').value;
    const err=document.getElementById('errEmail');
    if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em)){err.classList.add('show');e.preventDefault();return;}
    err.classList.remove('show');
    document.getElementById('fpTxt').innerHTML='<span class="spinner"></span> SENDING...';
    document.getElementById('fpBtn').disabled=true;
  });
</script>
</body>
</html>