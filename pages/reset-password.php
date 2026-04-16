<?php
require_once '../includes/security.php';
startSecureSession();

$token  = sanitizeString($_GET['token'] ?? '', 64);
$error  = ''; $valid  = false;

if ($token) {
    try {
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM password_resets WHERE token=? AND used=0 AND expires_at > NOW() LIMIT 1");
        $stmt->execute([$token]);
        $reset = $stmt->fetch();
        $valid = (bool)$reset;
    } catch (Exception $e) { error_log($e->getMessage()); }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid) {
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Security validation failed.';
    } else {
        $pw1 = $_POST['password'] ?? '';
        $pw2 = $_POST['confirm']  ?? '';
        $errs = validatePasswordStrength($pw1);
        if ($errs) $error = implode(', ', $errs);
        elseif ($pw1 !== $pw2) $error = 'Passwords do not match.';
        else {
            try {
                $db   = getDB();
                $hash = hashPassword($pw1);
                $db->prepare("UPDATE users SET password=? WHERE email=?")->execute([$hash, $reset['email']]);
                $db->prepare("UPDATE password_resets SET used=1 WHERE token=?")->execute([$token]);
                header('Location: ../index.php?msg=pw_reset'); exit;
            } catch (Exception $e) {
                error_log($e->getMessage()); $error = 'Server error. Please try again.';
            }
        }
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta http-equiv="X-Frame-Options" content="DENY">
  <title>BET AVIATOR — Reset Password</title>
  <meta name="robots" content="noindex, nofollow">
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
      <span class="ico">🔓</span>
      <div class="title">BET AVIATOR</div>
      <div class="sub">Set New Password</div>
    </div>

    <?php if (!$token || !$valid): ?>
    <div class="alert alert-error">⚠️ This reset link is invalid or has expired.</div>
    <a href="forgot-password.php" class="btn btn-primary" style="display:flex;margin-top:8px">Request New Link</a>
    <?php else: ?>

    <?php if ($error): ?><div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST" id="rpForm" novalidate>
      <?= csrfField() ?>
      <div class="form-group">
        <label class="form-label">New Password</label>
        <div class="input-wrap">
          <span class="input-ico">🔒</span>
          <input class="form-input" type="password" id="password" name="password"
            placeholder="Min 8 chars, uppercase, number, symbol" maxlength="100" required>
          <button class="eye-btn" type="button" id="eye1">👁️</button>
        </div>
        <div class="pw-strength">
          <div class="pw-bar" id="b1"></div><div class="pw-bar" id="b2"></div>
          <div class="pw-bar" id="b3"></div><div class="pw-bar" id="b4"></div>
          <span class="pw-label" id="pwLabel">—</span>
        </div>
        <div class="field-err" id="errPw"></div>
      </div>
      <div class="form-group">
        <label class="form-label">Confirm Password</label>
        <div class="input-wrap">
          <span class="input-ico">🔐</span>
          <input class="form-input" type="password" id="confirm" name="confirm"
            placeholder="Repeat new password" maxlength="100" required>
          <button class="eye-btn" type="button" id="eye2">👁️</button>
        </div>
        <div class="field-err" id="errConfirm"></div>
      </div>
      <button class="btn btn-primary" type="submit" id="rpBtn">
        <span id="rpTxt">🔑 SET NEW PASSWORD</span>
      </button>
    </form>
    <?php endif; ?>

    <div class="auth-footer"><a href="../index.php">← Back to Login</a></div>
  </div>
</div>

<script>
  const sc=document.getElementById('stars');
  for(let i=0;i<110;i++){const s=document.createElement('div');s.className='star';const sz=Math.random()*2.4+.4;s.style.cssText=`width:${sz}px;height:${sz}px;left:${Math.random()*100}%;top:${Math.random()*100}%;--d:${Math.random()*4+2}s;--dl:-${Math.random()*4}s`;sc.appendChild(s);}
  [[eye1,'password'],[eye2,'confirm']].forEach(([btn,id])=>{let o=false;document.getElementById(btn.id).addEventListener('click',()=>{o=!o;document.getElementById(id).type=o?'text':'password';document.getElementById(btn.id).textContent=o?'🙈':'👁️';});});
  document.getElementById('password').addEventListener('input', function(){
    const v=this.value,bars=['b1','b2','b3','b4'];let sc=0;
    if(v.length>=8)sc++;if(/[A-Z]/.test(v))sc++;if(/[0-9]/.test(v))sc++;if(/[^a-zA-Z0-9]/.test(v))sc++;
    bars.forEach((id,i)=>{const el=document.getElementById(id);el.className='pw-bar';if(v&&i<sc)el.classList.add(sc<=1?'weak':sc<=2?'med':'strong');});
    const lbl=document.getElementById('pwLabel');lbl.textContent=v?(sc<=1?'WEAK':sc<=2?'MEDIUM':sc<=3?'GOOD':'STRONG'):'—';lbl.style.color=sc<=1?'var(--red)':sc<=2?'var(--gold)':'var(--green)';
  });
</script>
</body>
</html>