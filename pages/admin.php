<?php
require_once '../includes/security.php';
startSecureSession();

// ── IP RESTRICTION — must match admin-login.php ──────────────────────────────
$allowed_ips = ['127.0.0.1', '::1' /*, 'YOUR.LIVE.IP.HERE' */];
$visitor_ip  = filter_var(
    $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '',
    FILTER_VALIDATE_IP
);
if ($visitor_ip && strpos($visitor_ip, ',') !== false) $visitor_ip = trim(explode(',', $visitor_ip)[0]);
if (!$visitor_ip || !in_array($visitor_ip, $allowed_ips, true)) {
    http_response_code(404); exit('<!DOCTYPE html><html><head><title>404 Not Found</title></head><body><h1>Not Found</h1></body></html>');
}
// ─────────────────────────────────────────────────────────────────────────────

$me = requireAuth('admin');
trackVisit('admin');

$db = getDB();

// ── Define SUPERADMIN username — this admin CANNOT be removed ────────────
define('SUPERADMIN', 'admin');
$isSuperAdmin = ($me['username'] === SUPERADMIN);

// ── Super Admin elevated session — expires after 2 hours ─────────────────
$saVerified = false;
if ($isSuperAdmin) {
    $saVerifiedAt = $_SESSION['superadmin_verified_at'] ?? 0;
    if (!empty($_SESSION['superadmin_verified']) && (time() - $saVerifiedAt) < 7200) {
        $saVerified = true;
    }
}

// ── If superadmin tries to access restricted tabs without verification ───
$restrictedTabs = ['admins', 'funds', 'reports', 'cleardata'];
if ($isSuperAdmin && in_array($tab ?? 'overview', $restrictedTabs) && !$saVerified) {
    header('Location: superadmin-login.php'); exit;
}
// Non-superadmin cannot access restricted tabs at all
if (!$isSuperAdmin && in_array($tab ?? 'overview', $restrictedTabs)) {
    header('Location: admin.php?tab=overview'); exit;
}

// ── Handle POST actions ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCSRF($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';

    // Fund site
    if ($action === 'fund_site') {
        $amount = sanitizeFloat($_POST['amount'] ?? 0);
        $note   = sanitizeString($_POST['note'] ?? '', 255);
        if ($amount > 0) {
            $db->prepare("INSERT INTO site_funds (admin_id,amount,note) VALUES (?,?,?)")
               ->execute([$me['id'], $amount, $note]);
            header('Location: admin.php?tab=funds&msg=funded'); exit;
        }
    }

    // Toggle user active/inactive
    if ($action === 'toggle_user') {
        $uid = sanitizeInt($_POST['uid'] ?? 0);
        $db->prepare("UPDATE users SET is_active = NOT is_active WHERE id=? AND role='user'")
           ->execute([$uid]);
        header('Location: admin.php?tab=users&msg=done'); exit;
    }

    // Add new admin — only superadmin can do this
    if ($action === 'add_admin' && $isSuperAdmin) {
        $adminCount = (int)$db->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
        if ($adminCount >= 6) { // 1 superadmin + 5 others = 6 max
            $adminError = 'Maximum of 5 admins reached (excluding you).';
        } else {
            $uname = sanitizeString($_POST['a_username'] ?? '', 50);
            $email = sanitizeEmail($_POST['a_email'] ?? '');
            $phone = sanitizePhone($_POST['a_phone'] ?? '');
            $pw    = $_POST['a_password'] ?? '';
            $pwErr = validatePasswordStrength($pw);
            if (!$uname || !validateEmail($email) || !validatePhone($phone)) {
                $adminError = 'Please fill all fields correctly.';
            } elseif ($pwErr) {
                $adminError = implode(', ', $pwErr);
            } else {
                $exists = $db->prepare("SELECT id FROM users WHERE username=? OR email=? LIMIT 1");
                $exists->execute([$uname, $email]);
                if ($exists->fetch()) {
                    $adminError = 'Username or email already exists.';
                } else {
                    $hash = hashPassword($pw);
                    $db->prepare("INSERT INTO users (username,email,phone,password,role,is_active) VALUES (?,?,?,?,'admin',1)")
                       ->execute([$uname, $email, $phone, $hash]);
                    header('Location: admin.php?tab=admins&msg=admin_added'); exit;
                }
            }
        }
    }

    // Remove admin — only superadmin can do this, cannot remove superadmin
    if ($action === 'remove_admin' && $isSuperAdmin) {
        $uid   = sanitizeInt($_POST['uid'] ?? 0);
        $check = $db->prepare("SELECT username FROM users WHERE id=? AND role='admin' LIMIT 1");
        $check->execute([$uid]);
        $target = $check->fetch();
        if ($target && $target['username'] !== SUPERADMIN) {
            $db->prepare("DELETE FROM users WHERE id=? AND role='admin' AND username != ?")->execute([$uid, SUPERADMIN]);
            header('Location: admin.php?tab=admins&msg=admin_removed'); exit;
        }
    }

    // Reset admin password — only superadmin can do this
    if ($action === 'reset_admin_pw' && $isSuperAdmin) {
        $uid  = sanitizeInt($_POST['uid'] ?? 0);
        $npw  = $_POST['new_pw'] ?? '';
        $pwErr = validatePasswordStrength($npw);
        if ($pwErr) {
            $adminError = implode(', ', $pwErr);
        } else {
            $check = $db->prepare("SELECT username FROM users WHERE id=? AND role='admin' LIMIT 1");
            $check->execute([$uid]);
            $target = $check->fetch();
            if ($target) {
                $hash = hashPassword($npw);
                $db->prepare("UPDATE users SET password=? WHERE id=?")->execute([$hash, $uid]);
                header('Location: admin.php?tab=admins&msg=pw_reset'); exit;
            }
        }
    }


    // ── Clear data records — superadmin only ─────────────────────────────
    if ($action === 'clear_data' && $isSuperAdmin && $saVerified) {
        $target = sanitizeString($_POST['target'] ?? '', 50);
        $allowed = ['game_rounds','deposits','withdrawals','page_visits','login_attempts','site_funds','game_fund','admin_withdrawals'];
        if (in_array($target, $allowed)) {
            $db->exec("DELETE FROM `$target`");
            // Reset auto-increment
            $db->exec("ALTER TABLE `$target` AUTO_INCREMENT = 1");
        }
        header('Location: admin.php?tab=cleardata&msg=cleared'); exit;
    }

    // Toggle admin active status — only superadmin, cannot deactivate superadmin
    if ($action === 'toggle_admin' && $isSuperAdmin) {
        $uid  = sanitizeInt($_POST['uid'] ?? 0);
        $check = $db->prepare("SELECT username FROM users WHERE id=? AND role='admin' LIMIT 1");
        $check->execute([$uid]);
        $target = $check->fetch();
        if ($target && $target['username'] !== SUPERADMIN) {
            $db->prepare("UPDATE users SET is_active = NOT is_active WHERE id=? AND role='admin'")->execute([$uid]);
            header('Location: admin.php?tab=admins&msg=status_changed'); exit;
        }
    }
}

// ── Aggregate stats ───────────────────────────────────────────────────────
$totalUsers    = $db->query("SELECT COUNT(*) FROM users WHERE role='user'")->fetchColumn();
$activeUsers   = $db->query("SELECT COUNT(*) FROM users WHERE role='user' AND is_active=1")->fetchColumn();
$inactiveUsers = $totalUsers - $activeUsers;
$totalDeposits = $db->query("SELECT COALESCE(SUM(amount),0) FROM deposits WHERE status='completed'")->fetchColumn();
$totalWon      = $db->query("SELECT COALESCE(SUM(won),0) FROM users WHERE role='user'")->fetchColumn();
$siteFunds     = $db->query("SELECT COALESCE(SUM(amount),0) FROM site_funds")->fetchColumn();

// Game fund (from withdrawal fees)
try {
    $gameFund = $db->query("SELECT COALESCE(SUM(amount),0) FROM game_fund")->fetchColumn();
    $gameFundWithdrawn = $db->query("SELECT COALESCE(SUM(amount),0) FROM admin_withdrawals WHERE status='completed'")->fetchColumn();
    $gameFundAvailable = max(0, (float)$gameFund - (float)$gameFundWithdrawn);
    $withdrawEnabled = (bool)((int)($db->query("SELECT setting_value FROM admin_settings WHERE setting_key='withdraw_enabled'")->fetchColumn() ?? 0));
    $adminWithdrawPct = (float)($db->query("SELECT setting_value FROM admin_settings WHERE setting_key='admin_withdraw_pct'")->fetchColumn() ?? 20);
} catch(Exception $e) {
    $gameFund = 0; $gameFundAvailable = 0; $gameFundWithdrawn = 0;
    $withdrawEnabled = false; $adminWithdrawPct = 20;
}

// Hourly activity (last 24h) for Online Now chart
try {
    $hourlyActivity = array_fill(0, 24, 0);
    $hRows = $db->query("
        SELECT HOUR(last_login) AS hr, COUNT(*) AS cnt
        FROM users WHERE last_login >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND role='user'
        GROUP BY hr
    ")->fetchAll();
    foreach($hRows as $hr) $hourlyActivity[(int)$hr['hr']] = (int)$hr['cnt'];
} catch(Exception $e) { $hourlyActivity = array_fill(0,24,0); }

// ── Handle super admin withdraw AJAX ──────────────────────────────────────
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest' &&
    ($_GET['action'] ?? '') === 'admin_withdraw' &&
    $isSuperAdmin
) {
    header('Content-Type: application/json');
    $jd = json_decode(file_get_contents('php://input'), true);
    if (!$jd || !validateCSRF($jd['csrf'] ?? '')) {
        echo json_encode(['success'=>false,'error'=>'Security check failed']); exit;
    }
    if (!$withdrawEnabled) {
        echo json_encode(['success'=>false,'error'=>'Withdraw feature is not activated yet']); exit;
    }
    // Verify super admin password
    $adminRow = $db->prepare("SELECT password FROM users WHERE id=? LIMIT 1");
    $adminRow->execute([$me['id']]);
    $ar = $adminRow->fetch();
    if (!$ar || !password_verify($jd['pwd'] ?? '', $ar['password'])) {
        echo json_encode(['success'=>false,'error'=>'Incorrect password']); exit;
    }
    $amount = sanitizeFloat($jd['amount'] ?? 0);
    $phone  = sanitizePhone($jd['phone']  ?? '');
    $method = in_array($jd['method'] ?? '', ['mpesa','airtel']) ? $jd['method'] : 'mpesa';
    $maxAllowed = round($gameFundAvailable * ($adminWithdrawPct / 100), 2);
    if ($amount <= 0 || $amount > $maxAllowed) {
        echo json_encode(['success'=>false,'error'=>"Max allowed: KES ".number_format($maxAllowed,2)." ({$adminWithdrawPct}% of game fund)"]); exit;
    }
    if (!validatePhone($phone)) {
        echo json_encode(['success'=>false,'error'=>'Invalid phone number']); exit;
    }
    $ref = strtoupper(bin2hex(random_bytes(5)));
    $db->prepare("INSERT INTO admin_withdrawals (admin_id,amount,phone,method,status,mpesa_ref,note) VALUES (?,?,?,?,'completed',?,?)")
       ->execute([$me['id'], $amount, $phone, $method, $ref, 'Super admin fund withdrawal']);
    echo json_encode(['success'=>true,'net'=>$amount,'ref'=>$ref]);
    exit;
}

// Handle toggle withdraw feature
if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCSRF($_POST['csrf_token'] ?? '') && ($_POST['action'] ?? '') === 'toggle_withdraw' && $isSuperAdmin) {
    $newVal = $withdrawEnabled ? '0' : '1';
    try { $db->prepare("UPDATE admin_settings SET setting_value=? WHERE setting_key='withdraw_enabled'")->execute([$newVal]); } catch(Exception $e) {}
    header('Location: admin.php?tab=admins&msg=done'); exit;
}

// ── Online admins (active session in last 10 minutes) ────────────────────
// We track by last_login — within 10 min = online
$onlineAdmins = $db->query("
    SELECT id, username, email, last_login,
           CASE WHEN username = '" . SUPERADMIN . "' THEN 1 ELSE 0 END as is_super
    FROM users
    WHERE role='admin' AND last_login >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
    ORDER BY is_super DESC, last_login DESC
")->fetchAll();

// ── All admins list ───────────────────────────────────────────────────────
$allAdmins = $db->query("
    SELECT id, username, email, phone, is_active, created_at, last_login,
           CASE WHEN username = '" . SUPERADMIN . "' THEN 1 ELSE 0 END as is_super
    FROM users WHERE role='admin' ORDER BY is_super DESC, created_at ASC
")->fetchAll();
$adminCount = count($allAdmins);

// ── Active users list (online in last 10 minutes) ────────────────────────
$onlineUsers = $db->query("
    SELECT id, username, email, balance, last_login
    FROM users
    WHERE role='user' AND last_login >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
    ORDER BY last_login DESC
")->fetchAll();

// ── All users ─────────────────────────────────────────────────────────────
$users = $db->query("
    SELECT id,username,email,phone,is_active,balance,deposited,won,created_at,last_login
    FROM users WHERE role='user' ORDER BY
    CASE WHEN last_login >= DATE_SUB(NOW(), INTERVAL 10 MINUTE) THEN 0 ELSE 1 END,
    last_login DESC LIMIT 200
")->fetchAll();

// ── Deposit history with date filter ─────────────────────────────────────
$fromDate = sanitizeString($_GET['from'] ?? date('Y-m-d', strtotime('-30 days')), 10);
$toDate   = sanitizeString($_GET['to']   ?? date('Y-m-d'), 10);
$dStmt = $db->prepare("SELECT d.*,u.username FROM deposits d JOIN users u ON d.user_id=u.id WHERE d.created_at BETWEEN ? AND ? ORDER BY d.created_at DESC LIMIT 500");
$dStmt->execute([$fromDate . ' 00:00:00', $toDate . ' 23:59:59']);
$depHistory = $dStmt->fetchAll();

// ── Chart data ────────────────────────────────────────────────────────────
function chartData(PDO $db, string $sql): array {
    $stmt = $db->prepare($sql); $stmt->execute();
    $rows = $stmt->fetchAll(); $map = [];
    foreach ($rows as $r) $map[$r['d']] = (float)$r['c'];
    $result = ['labels'=>[],'data'=>[]];
    for ($i=29; $i>=0; $i--) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $result['labels'][] = date('M j', strtotime($d));
        $result['data'][]   = $map[$d] ?? 0;
    }
    return $result;
}
$regChart = chartData($db, "SELECT DATE(created_at) d, COUNT(*) c FROM users WHERE role='user' AND created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) GROUP BY d");
$actChart = chartData($db, "SELECT DATE(last_login) d, COUNT(*) c FROM users WHERE role='user' AND last_login>=DATE_SUB(NOW(),INTERVAL 30 DAY) GROUP BY d");
$monChart = chartData($db, "SELECT DATE(created_at) d, COALESCE(SUM(amount),0) c FROM deposits WHERE status='completed' AND created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) GROUP BY d");
$visChart = chartData($db, "SELECT DATE(visited_at) d, COUNT(*) c FROM page_visits WHERE visited_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) GROUP BY d");

// ── Performance score ─────────────────────────────────────────────────────
$perfScore = min(100, round(
    ($activeUsers / max($totalUsers,1)) * 40 +
    ($totalDeposits / max($totalDeposits + (float)$totalWon, 1)) * 40 +
    min(20, ($totalUsers / 10))
));

$tab   = sanitizeString($_GET['tab'] ?? 'overview', 20);
$msgOk = $_GET['msg'] ?? '';
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
  <meta http-equiv="X-Frame-Options" content="DENY">
  <title>BET AVIATOR — Admin Dashboard</title>
  <link rel="stylesheet" href="../assets/css/styles.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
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

<!-- Mobile sidebar overlay -->
<div class="sidebar-overlay" id="sideOverlay" onclick="closeSidebar()"></div>

<div class="admin-layout">
  <!-- ── SIDEBAR ─────────────────────────────────────────────── -->
  <nav class="sidebar" id="sidebar">
    <div class="sidebar-logo">
      <span class="ico">✈️</span>
      <span class="txt">BET AVIATOR</span>
      <span class="sidebar-badge">ADMIN</span>
      <button class="sidebar-toggle" id="sideToggle" title="Collapse sidebar">‹</button>
    </div>

    <span class="nav-sec">Main</span>
    <a class="nav-item <?= $tab==='overview'?'active':'' ?>" href="?tab=overview" onclick="closeSidebar()">
      <span class="nav-ico">📊</span> Overview
    </a>
    <a class="nav-item <?= $tab==='users'?'active':'' ?>" href="?tab=users" onclick="closeSidebar()">
      <span class="nav-ico">👥</span> Users
      <span class="nav-badge"><?= $totalUsers ?></span>
    </a>
    <a class="nav-item <?= $tab==='online'?'active':'' ?>" href="?tab=online" onclick="closeSidebar()">
      <span class="nav-ico">🟢</span> Online Now
      <span class="nav-badge" style="background:var(--green)"><?= count($onlineUsers)+count($onlineAdmins) ?></span>
    </a>

    <span class="nav-sec">Finance</span>
    <a class="nav-item <?= $tab==='deposits'?'active':'' ?>" href="?tab=deposits" onclick="closeSidebar()">
      <span class="nav-ico">💳</span> Deposits
    </a>
    <span class="nav-sec">Analytics</span>
    <a class="nav-item <?= $tab==='charts'?'active':'' ?>" href="?tab=charts" onclick="closeSidebar()">
      <span class="nav-ico">📈</span> Charts
    </a>
    <a class="nav-item <?= $tab==='performance'?'active':'' ?>" href="?tab=performance" onclick="closeSidebar()">
      <span class="nav-ico">⚡</span> Performance
    </a>

    <?php if($isSuperAdmin): ?>
    <span class="nav-sec">Super Admin</span>
    <?php if($saVerified): ?>
    <a class="nav-item <?= $tab==='funds'?'active':'' ?>" href="?tab=funds" onclick="closeSidebar()">
      <span class="nav-ico">💰</span> Fund Site
    </a>
    <a class="nav-item <?= $tab==='admins'?'active':'' ?>" href="?tab=admins" onclick="closeSidebar()">
      <span class="nav-ico">🛡️</span> Manage Admins
      <span class="nav-badge" style="background:var(--gold);color:#000"><?= $adminCount ?>/6</span>
    </a>
    <a class="nav-item <?= $tab==='reports'?'active':'' ?>" href="?tab=reports" onclick="closeSidebar()">
      <span class="nav-ico">📋</span> Reports
    </a>
    <a class="nav-item <?= $tab==='cleardata'?'active':'' ?>" href="?tab=cleardata" onclick="closeSidebar()">
      <span class="nav-ico">🗑️</span> Clear Data
    </a>
    <a class="nav-item" href="superadmin-login.php?lock=1" style="opacity:.6">
      <span class="nav-ico">🔓</span> <span>Lock Super Admin</span>
    </a>
    <?php else: ?>
    <a class="nav-item sa-locked-item" href="superadmin-login.php" onclick="closeSidebar()">
      <span class="nav-ico">🔐</span> Super Admin Panel
      <span class="nav-badge" style="background:linear-gradient(135deg,#7c3aed,#a855f7);color:#fff">LOCKED</span>
    </a>
    <?php endif; ?>
    <?php endif; ?>

    <div style="margin-top:auto;padding:22px 22px 30px">
      <!-- Current admin info -->
      <div style="background:rgba(255,255,255,.04);border:1px solid var(--border);border-radius:var(--r-sm);
        padding:12px;margin-bottom:14px;font-size:.82rem">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px">
          <div style="width:30px;height:30px;border-radius:50%;background:linear-gradient(135deg,var(--red),var(--orange));
            display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px">
            <?= strtoupper(substr($me['username'],0,1)) ?>
          </div>
          <div>
            <div style="font-weight:600;color:var(--t1)"><?= htmlspecialchars($me['username']) ?>
              <?php if($isSuperAdmin): ?><span class="crown">👑</span><?php endif; ?>
            </div>
            <div style="font-size:.7rem;color:var(--t3)"><?= $isSuperAdmin ? 'Super Admin' : 'Admin' ?></div>
          </div>
        </div>
      </div>
      <a href="logout.php" class="btn btn-outline w-full" style="display:flex;justify-content:center">🚪 Logout</a>
    </div>
  </nav>

  <!-- ── MAIN CONTENT ────────────────────────────────────────── -->
  <div class="admin-content">
    <!-- Topbar -->
    <div class="admin-topbar">
      <div style="display:flex;align-items:center;gap:12px">
        <button class="mob-menu-btn" onclick="openSidebar()">☰</button>
        <div class="admin-page-title">
          <?php
          $titles = [
            'overview'    => '📊 OVERVIEW',
            'users'       => '👥 USERS',
            'online'      => '🟢 ONLINE NOW',
            'deposits'    => '💳 DEPOSITS',
            'funds'       => '💰 FUND SITE',
            'charts'      => '📈 CHARTS',
            'performance' => '⚡ PERFORMANCE',
            'admins'      => '🛡️ MANAGE ADMINS',
            'reports'     => '📋 REPORTS',
            'cleardata'   => '🗑️ CLEAR DATA',
          ];
          echo htmlspecialchars($titles[$tab] ?? 'DASHBOARD');
          ?>
        </div>
      </div>
      <div style="display:flex;align-items:center;gap:10px">
        <span style="font-family:var(--font-mono);font-size:.78rem;color:var(--t3);display:flex;align-items:center;gap:5px">
          <span class="online-dot"></span>
          <?= htmlspecialchars($me['username']) ?>
          <?php if($isSuperAdmin): ?><span>👑</span><?php endif; ?>
        </span>
        <a href="logout.php" class="btn btn-outline btn-sm">🚪</a>
      </div>
    </div>

    <!-- Admin main area -->
    <div class="admin-main">

      <?php if($msgOk): ?>
      <?php $msgMap = [
        'funded'        => '✅ Funds added successfully.',
        'done'          => '✅ User status updated.',
        'admin_added'   => '✅ New admin created successfully.',
        'admin_removed' => '✅ Admin removed.',
      ]; ?>
      <div class="alert alert-success" style="margin-bottom:20px">
        <?= htmlspecialchars($msgMap[$msgOk] ?? '✅ Done.') ?>
      </div>
      <?php endif; ?>

      <?php if(isset($adminError)): ?>
      <div class="alert alert-error" style="margin-bottom:20px">⚠️ <?= htmlspecialchars($adminError) ?></div>
      <?php endif; ?>

      <!-- Online admins strip — shows on every tab -->
      <?php if(!empty($onlineAdmins)): ?>
      <div class="online-panel">
        <div class="online-panel-title">
          <span class="online-dot"></span> ADMINS ONLINE NOW
        </div>
        <div class="online-list">
          <?php foreach($onlineAdmins as $oa): ?>
          <div class="online-chip is-admin">
            <div class="chip-avatar"><?= strtoupper(substr($oa['username'],0,1)) ?></div>
            <span><?= htmlspecialchars($oa['username']) ?></span>
            <?php if($oa['username'] === SUPERADMIN): ?><span>👑</span><?php endif; ?>
            <?php if($oa['username'] === $me['username']): ?>
              <span class="you-badge">YOU</span>
            <?php endif; ?>
            <span style="font-size:.7rem;color:var(--t3);font-family:var(--font-mono)">
              <?= date('H:i', strtotime($oa['last_login'])) ?>
            </span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- ═══════════════════════════════════════════════════════ -->
      <!-- OVERVIEW TAB                                            -->
      <!-- ═══════════════════════════════════════════════════════ -->
      <?php if($tab === 'overview'): ?>

      <div class="stats-grid">
        <div class="stat-card" style="--acc:var(--cyan)">
          <span class="stat-ico">👥</span>
          <div class="stat-val"><?= number_format($totalUsers) ?></div>
          <div class="stat-lbl">Total Users</div>
        </div>
        <div class="stat-card" style="--acc:var(--green)">
          <span class="stat-ico">🟢</span>
          <div class="stat-val"><?= number_format($activeUsers) ?></div>
          <div class="stat-lbl">Active Users</div>
        </div>
        <div class="stat-card" style="--acc:var(--red)">
          <span class="stat-ico">🔴</span>
          <div class="stat-val"><?= number_format($inactiveUsers) ?></div>
          <div class="stat-lbl">Inactive Users</div>
        </div>
        <div class="stat-card" style="--acc:var(--green)">
          <span class="stat-ico">👁️</span>
          <div class="stat-val"><?= count($onlineUsers) ?></div>
          <div class="stat-lbl">Online Right Now</div>
        </div>
        <div class="stat-card" style="--acc:var(--gold)">
          <span class="stat-ico">💳</span>
          <div class="stat-val">KES <?= number_format($totalDeposits, 0) ?></div>
          <div class="stat-lbl">Total Deposited</div>
        </div>
        <div class="stat-card" style="--acc:var(--orange)">
          <span class="stat-ico">🏆</span>
          <div class="stat-val">KES <?= number_format($totalWon, 0) ?></div>
          <div class="stat-lbl">Total Won</div>
        </div>
        <div class="stat-card" style="--acc:var(--purple)">
          <span class="stat-ico">🏦</span>
          <div class="stat-val">KES <?= number_format($siteFunds, 0) ?></div>
          <div class="stat-lbl">Site Funds</div>
        </div>
        <div class="stat-card" style="--acc:var(--cyan)">
          <span class="stat-ico">💹</span>
          <div class="stat-val">KES <?= number_format(max(0,$totalDeposits+$siteFunds-$totalWon), 0) ?></div>
          <div class="stat-lbl">Net Balance</div>
        </div>
      </div>

      <!-- Online users strip -->
      <?php if(!empty($onlineUsers)): ?>
      <div class="online-panel" style="border-color:rgba(0,212,255,.2);background:rgba(0,212,255,.04)">
        <div class="online-panel-title" style="color:var(--cyan)">
          <span class="online-dot" style="background:var(--cyan);box-shadow:0 0 6px var(--cyan)"></span>
          USERS ONLINE NOW (<?= count($onlineUsers) ?>)
        </div>
        <div class="online-list">
          <?php foreach(array_slice($onlineUsers,0,12) as $ou): ?>
          <div class="online-chip">
            <div class="chip-avatar"><?= strtoupper(substr($ou['username'],0,1)) ?></div>
            <span><?= htmlspecialchars($ou['username']) ?></span>
            <span style="font-size:.72rem;color:var(--green);font-family:var(--font-mono)">
              KES <?= number_format($ou['balance'],0) ?>
            </span>
          </div>
          <?php endforeach; ?>
          <?php if(count($onlineUsers) > 12): ?>
          <div class="online-chip" style="color:var(--t3)">+<?= count($onlineUsers)-12 ?> more</div>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>

      <div class="charts-grid">
        <div class="chart-card">
          <div class="chart-header"><div class="chart-title">📈 REGISTRATIONS (30 DAYS)</div></div>
          <div class="chart-wrap"><canvas id="cReg"></canvas></div>
        </div>
        <div class="chart-card">
          <div class="chart-header"><div class="chart-title">👥 ACTIVE USERS (30 DAYS)</div></div>
          <div class="chart-wrap"><canvas id="cAct"></canvas></div>
        </div>
        <div class="chart-card">
          <div class="chart-header"><div class="chart-title">💰 MONEY FLOW (30 DAYS)</div></div>
          <div class="chart-wrap"><canvas id="cMon"></canvas></div>
        </div>
        <div class="chart-card">
          <div class="chart-header"><div class="chart-title">👁️ SITE VISITS (30 DAYS)</div></div>
          <div class="chart-wrap"><canvas id="cVis"></canvas></div>
        </div>
      </div>

      <!-- ═══════════════════════════════════════════════════════ -->
      <!-- ONLINE NOW TAB                                          -->
      <!-- ═══════════════════════════════════════════════════════ -->
      <?php elseif($tab === 'online'): ?>

      <!-- Activity Graph -->
      <div class="chart-card" style="margin-bottom:22px">
        <div class="chart-header">
          <div class="chart-title">📊 USER ACTIVITY — LAST 24 HOURS</div>
          <div style="font-size:.72rem;color:var(--t3);font-family:var(--font-mono)">Auto-refreshes every 60s</div>
        </div>
        <div style="height:200px"><canvas id="onlineActivityChart"></canvas></div>
      </div>

      <!-- Live summary stats -->
      <div class="stats-grid" style="margin-bottom:22px">
        <div class="stat-card" style="--acc:var(--green)">
          <span class="stat-ico">🟢</span>
          <div class="stat-val"><?= count($onlineUsers) ?></div>
          <div class="stat-lbl">Users Online Now</div>
        </div>
        <div class="stat-card" style="--acc:var(--gold)">
          <span class="stat-ico">🛡️</span>
          <div class="stat-val"><?= count($onlineAdmins) ?></div>
          <div class="stat-lbl">Admins Online</div>
        </div>
        <div class="stat-card" style="--acc:var(--cyan)">
          <span class="stat-ico">👥</span>
          <div class="stat-val"><?= $totalUsers ?></div>
          <div class="stat-lbl">Total Users</div>
        </div>
        <div class="stat-card" style="--acc:var(--red)">
          <span class="stat-ico">📈</span>
          <div class="stat-val"><?= $totalUsers > 0 ? round(($activeUsers/$totalUsers)*100) : 0 ?>%</div>
          <div class="stat-lbl">Active Rate</div>
        </div>
      </div>

      <!-- Admins online -->
      <div class="section-title">🛡️ ADMINS ONLINE</div>
      <?php if(empty($onlineAdmins)): ?>
      <div class="alert alert-info" style="margin-bottom:22px">ℹ️ No admins currently online.</div>
      <?php else: ?>
      <div class="table-card" style="margin-bottom:24px">
        <table class="data-table">
          <thead><tr><th>Admin</th><th>Email</th><th>Role</th><th>Last Seen</th></tr></thead>
          <tbody>
            <?php foreach($onlineAdmins as $oa): ?>
            <tr class="<?= $oa['is_super'] ? 'admin-row-super' : '' ?>">
              <td>
                <div style="display:flex;align-items:center;gap:8px">
                  <span class="online-dot"></span>
                  <strong><?= htmlspecialchars($oa['username']) ?></strong>
                  <?php if($oa['is_super']): ?><span>👑</span><?php endif; ?>
                  <?php if($oa['username'] === $me['username']): ?>
                    <span class="you-badge">YOU</span>
                  <?php endif; ?>
                </div>
              </td>
              <td><?= htmlspecialchars($oa['email']) ?></td>
              <td><?php if($oa['is_super']): ?>
                <span class="super-badge">⭐ SUPER ADMIN</span>
              <?php else: ?>
                <span class="badge badge-active">Admin</span>
              <?php endif; ?></td>
              <td style="font-family:var(--font-mono);font-size:.8rem"><?= date('H:i:s', strtotime($oa['last_login'])) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>

      <!-- Users online -->
      <div class="section-title">👥 USERS ONLINE NOW</div>
      <?php if(empty($onlineUsers)): ?>
      <div class="alert alert-info">ℹ️ No users currently online.</div>
      <?php else: ?>
      <div class="table-card">
        <table class="data-table">
          <thead><tr><th>User</th><th>Email</th><th class="hide-mob">Balance (KES)</th><th>Last Seen</th></tr></thead>
          <tbody>
            <?php foreach($onlineUsers as $ou): ?>
            <tr>
              <td><div style="display:flex;align-items:center;gap:7px"><span class="online-dot"></span><?= htmlspecialchars($ou['username']) ?></div></td>
              <td><?= htmlspecialchars($ou['email']) ?></td>
              <td class="hide-mob"><?= number_format($ou['balance'],2) ?></td>
              <td style="font-family:var(--font-mono);font-size:.8rem"><?= date('H:i:s', strtotime($ou['last_login'])) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>

      <!-- ═══════════════════════════════════════════════════════ -->
      <!-- USERS TAB                                               -->
      <!-- ═══════════════════════════════════════════════════════ -->
      <?php elseif($tab === 'users'): ?>

      <div class="table-card">
        <div style="padding:14px 16px;border-bottom:1px solid var(--border);font-size:.78rem;color:var(--t3);font-family:var(--font-mono)">
          🟢 Green dot = online in last 10 minutes
        </div>
        <div>
        <table class="data-table">
          <thead>
            <tr>
              <th>#</th>
              <th>User</th>
              <th class="hide-mob">Email</th>
              <th class="hide-mob">Phone</th>
              <th>Balance</th>
              <th class="hide-mob">Deposited</th>
              <th class="hide-mob">Won</th>
              <th>Status</th>
              <th class="hide-mob">Joined</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach($users as $i => $u):
              $isOnline = ($u['last_login'] && strtotime($u['last_login']) >= time() - 600);
            ?>
            <tr>
              <td style="color:var(--t3)"><?= $i+1 ?></td>
              <td>
                <div style="display:flex;align-items:center;gap:6px">
                  <?php if($isOnline): ?><span class="online-dot"></span><?php endif; ?>
                  <?= htmlspecialchars($u['username']) ?>
                </div>
              </td>
              <td class="hide-mob"><?= htmlspecialchars($u['email']) ?></td>
              <td class="hide-mob"><?= htmlspecialchars($u['phone']) ?></td>
              <td style="font-family:var(--font-mono)">KES <?= number_format($u['balance'],2) ?></td>
              <td class="hide-mob" style="font-family:var(--font-mono)">KES <?= number_format($u['deposited'],2) ?></td>
              <td class="hide-mob" style="font-family:var(--font-mono)">KES <?= number_format($u['won'],2) ?></td>
              <td>
                <span class="badge <?= $u['is_active']?'badge-active':'badge-inactive' ?>">
                  <?= $u['is_active']?'Active':'Inactive' ?>
                </span>
              </td>
              <td class="hide-mob"><?= date('M j, Y', strtotime($u['created_at'])) ?></td>
              <td>
                <form method="POST" style="display:inline">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="toggle_user">
                  <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
                  <button class="btn btn-sm <?= $u['is_active']?'btn-outline':'btn-success' ?>" type="submit">
                    <?= $u['is_active']?'Deactivate':'Activate' ?>
                  </button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      </div>

      <!-- ═══════════════════════════════════════════════════════ -->
      <!-- DEPOSITS TAB                                            -->
      <!-- ═══════════════════════════════════════════════════════ -->
      <?php elseif($tab === 'deposits'): ?>

      <form method="GET" class="date-bar">
        <input type="hidden" name="tab" value="deposits">
        <label>FROM</label>
        <input type="date" class="date-input" name="from" value="<?= htmlspecialchars($fromDate) ?>">
        <label>TO</label>
        <input type="date" class="date-input" name="to" value="<?= htmlspecialchars($toDate) ?>">
        <button class="btn btn-primary btn-sm" type="submit">🔍 FILTER</button>
        <span style="font-family:var(--font-mono);font-size:.82rem;color:var(--t3);margin-left:auto">
          Total: KES <?= number_format(array_sum(array_column($depHistory,'amount')), 2) ?>
        </span>
      </form>
      <div class="table-card"><div>
        <table class="data-table">
          <thead>
            <tr><th>Date</th><th>User</th><th class="hide-mob">Phone</th><th>Amount</th><th>Status</th><th class="hide-mob">Ref</th></tr>
          </thead>
          <tbody>
            <?php if(empty($depHistory)): ?>
            <tr><td colspan="6" style="text-align:center;color:var(--t3);padding:28px">No deposits in this period</td></tr>
            <?php else: foreach($depHistory as $d): ?>
            <tr>
              <td><?= date('M j, Y H:i', strtotime($d['created_at'])) ?></td>
              <td><?= htmlspecialchars($d['username']) ?></td>
              <td class="hide-mob"><?= htmlspecialchars($d['phone']) ?></td>
              <td style="font-family:var(--font-mono)">KES <?= number_format($d['amount'],2) ?></td>
              <td><span class="badge <?= $d['status']==='completed'?'badge-active':'badge-inactive' ?>"><?= $d['status'] ?></span></td>
              <td class="hide-mob" style="font-family:var(--font-mono);font-size:.75rem;color:var(--t3)"><?= htmlspecialchars($d['mpesa_ref']??'—') ?></td>
            </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div></div>

      <!-- ═══════════════════════════════════════════════════════ -->
      <!-- FUND SITE TAB                                           -->
      <!-- ═══════════════════════════════════════════════════════ -->
      <?php elseif($tab === 'funds'): ?>

      <div class="fund-grid">
        <div class="chart-card">
          <div class="modal-title" style="margin-bottom:20px">💰 ADD FUNDS TO SITE</div>
          <form method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="fund_site">
            <div class="form-group">
              <label class="form-label">Amount (KES)</label>
              <div class="input-wrap">
                <span class="input-ico">💵</span>
                <input class="form-input" type="number" name="amount" placeholder="Enter amount" min="1" step="0.01" required>
              </div>
            </div>
            <div class="form-group">
              <label class="form-label">Note (optional)</label>
              <div class="input-wrap">
                <span class="input-ico">📝</span>
                <input class="form-input" type="text" name="note" placeholder="Reason / reference" maxlength="255">
              </div>
            </div>
            <button class="btn btn-success w-full" type="submit">💰 ADD FUNDS</button>
          </form>
        </div>
        <div class="chart-card">
          <div class="modal-title" style="margin-bottom:20px">📊 FUND SUMMARY</div>
          <div class="stats-grid" style="grid-template-columns:1fr">
            <div class="stat-card" style="--acc:var(--green)">
              <span class="stat-ico">🏦</span>
              <div class="stat-val">KES <?= number_format($siteFunds,2) ?></div>
              <div class="stat-lbl">Total Site Funds</div>
            </div>
            <div class="stat-card" style="--acc:var(--gold)">
              <span class="stat-ico">💳</span>
              <div class="stat-val">KES <?= number_format($totalDeposits,2) ?></div>
              <div class="stat-lbl">Deposited by Users</div>
            </div>
            <div class="stat-card" style="--acc:var(--red)">
              <span class="stat-ico">🏆</span>
              <div class="stat-val">KES <?= number_format($totalWon,2) ?></div>
              <div class="stat-lbl">Won by Users</div>
            </div>
          </div>
        </div>
      </div>
      <?php
      $fHist = $db->query("SELECT sf.*,u.username FROM site_funds sf JOIN users u ON sf.admin_id=u.id ORDER BY sf.created_at DESC LIMIT 50")->fetchAll();
      ?>
      <div class="section-title">📋 FUND HISTORY</div>
      <div class="table-card"><div>
        <table class="data-table">
          <thead><tr><th>Date</th><th>Admin</th><th>Amount (KES)</th><th class="hide-mob">Note</th></tr></thead>
          <tbody>
            <?php if(empty($fHist)): ?>
            <tr><td colspan="4" style="text-align:center;color:var(--t3);padding:24px">No funding records</td></tr>
            <?php else: foreach($fHist as $f): ?>
            <tr>
              <td><?= date('M j, Y H:i', strtotime($f['created_at'])) ?></td>
              <td><?= htmlspecialchars($f['username']) ?></td>
              <td style="font-family:var(--font-mono)">KES <?= number_format($f['amount'],2) ?></td>
              <td class="hide-mob"><?= htmlspecialchars($f['note']??'—') ?></td>
            </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div></div>

      <!-- ═══════════════════════════════════════════════════════ -->
      <!-- CHARTS TAB                                              -->
      <!-- ═══════════════════════════════════════════════════════ -->
      <?php elseif($tab === 'reports' && $isSuperAdmin): ?>
      <?php
      // ── Reports data ─────────────────────────────────────────────────────
      $repPeriod = sanitizeString($_GET['period'] ?? '7', 10);
      $repDays   = in_array($repPeriod, ['1','7','30','90']) ? (int)$repPeriod : 7;

      try {
        $repDeposits  = $db->query("SELECT COALESCE(SUM(amount),0) FROM deposits WHERE status='completed' AND created_at >= DATE_SUB(NOW(),INTERVAL {$repDays} DAY)")->fetchColumn();
        $repWon       = $db->query("SELECT COALESCE(SUM(payout),0) FROM game_rounds WHERE result='win' AND played_at >= DATE_SUB(NOW(),INTERVAL {$repDays} DAY)")->fetchColumn();
        $repBets      = $db->query("SELECT COUNT(*) FROM game_rounds WHERE bet_amount>0 AND played_at >= DATE_SUB(NOW(),INTERVAL {$repDays} DAY)")->fetchColumn();
        $repNewUsers  = $db->query("SELECT COUNT(*) FROM users WHERE role='user' AND created_at >= DATE_SUB(NOW(),INTERVAL {$repDays} DAY)")->fetchColumn();
        $repWins      = $db->query("SELECT COUNT(*) FROM game_rounds WHERE result='win' AND played_at >= DATE_SUB(NOW(),INTERVAL {$repDays} DAY)")->fetchColumn();
        $repLosses    = $db->query("SELECT COUNT(*) FROM game_rounds WHERE result='crash' OR (result<>'win' AND bet_amount>0) AND played_at >= DATE_SUB(NOW(),INTERVAL {$repDays} DAY)")->fetchColumn();
        $repRevenue   = max(0, (float)$repDeposits - (float)$repWon);
        $repTopUsers  = $db->query("SELECT u.username, SUM(g.payout) as total_won, COUNT(*) as rounds FROM game_rounds g JOIN users u ON g.user_id=u.id WHERE g.result='win' AND g.played_at >= DATE_SUB(NOW(),INTERVAL {$repDays} DAY) GROUP BY g.user_id ORDER BY total_won DESC LIMIT 10")->fetchAll();
        $repDailyDeps = $db->query("SELECT DATE(created_at) as day, SUM(amount) as total FROM deposits WHERE status='completed' AND created_at >= DATE_SUB(NOW(),INTERVAL {$repDays} DAY) GROUP BY day ORDER BY day ASC")->fetchAll();
        $repHighMult  = $db->query("SELECT u.username, g.multiplier, g.payout, g.bet_amount, g.played_at FROM game_rounds g JOIN users u ON g.user_id=u.id WHERE g.result='win' ORDER BY g.multiplier DESC LIMIT 10")->fetchAll();
      } catch(Exception $e) {
        $repDeposits=$repWon=$repBets=$repNewUsers=$repWins=$repLosses=$repRevenue=0;
        $repTopUsers=$repDailyDeps=$repHighMult=[];
      }
      ?>
      <!-- Period selector -->
      <div style="display:flex;align-items:center;gap:10px;margin-bottom:24px;flex-wrap:wrap">
        <span style="font-family:var(--font-hd);font-size:.7rem;color:var(--t3);letter-spacing:2px">PERIOD:</span>
        <?php foreach(['1'=>'Today','7'=>'7 Days','30'=>'30 Days','90'=>'90 Days'] as $d=>$l): ?>
        <a href="?tab=reports&period=<?= $d ?>" class="btn btn-sm <?= $repPeriod==$d?'btn-primary':'btn-outline' ?>"><?= $l ?></a>
        <?php endforeach; ?>
      </div>
      <!-- Summary stats -->
      <div class="stats-grid" style="margin-bottom:24px">
        <div class="stat-card" style="--acc:var(--green)">
          <span class="stat-ico">💰</span>
          <div class="stat-val">KES <?= number_format($repDeposits,2) ?></div>
          <div class="stat-lbl">Deposits</div>
          <div class="stat-chg" style="color:var(--green)">Last <?= $repDays ?> days</div>
        </div>
        <div class="stat-card" style="--acc:var(--red)">
          <span class="stat-ico">🏆</span>
          <div class="stat-val">KES <?= number_format($repWon,2) ?></div>
          <div class="stat-lbl">Paid Out</div>
          <div class="stat-chg" style="color:var(--t3)">Won by players</div>
        </div>
        <div class="stat-card" style="--acc:var(--gold)">
          <span class="stat-ico">📈</span>
          <div class="stat-val">KES <?= number_format($repRevenue,2) ?></div>
          <div class="stat-lbl">Net Revenue</div>
          <div class="stat-chg" style="color:<?= $repRevenue>=0?'var(--green)':'var(--red)' ?>"><?= $repRevenue>=0?'Profit':'Loss' ?></div>
        </div>
        <div class="stat-card" style="--acc:var(--cyan)">
          <span class="stat-ico">👤</span>
          <div class="stat-val"><?= $repNewUsers ?></div>
          <div class="stat-lbl">New Users</div>
          <div class="stat-chg" style="color:var(--t3)">Registered</div>
        </div>
        <div class="stat-card" style="--acc:var(--purple)">
          <span class="stat-ico">🎮</span>
          <div class="stat-val"><?= number_format($repBets) ?></div>
          <div class="stat-lbl">Total Bets</div>
          <div class="stat-chg" style="color:var(--t3)"><?= $repWins ?> wins / <?= $repLosses ?> crashes</div>
        </div>
        <div class="stat-card" style="--acc:var(--orange)">
          <span class="stat-ico">📊</span>
          <div class="stat-val"><?= $repBets>0?number_format(($repWins/$repBets)*100,1).'%':'—' ?></div>
          <div class="stat-lbl">Win Rate</div>
          <div class="stat-chg" style="color:var(--t3)">Players cashing out</div>
        </div>
      </div>
      <!-- Daily deposits chart data -->
      <?php if(!empty($repDailyDeps)): ?>
      <div class="section-title">📅 DAILY DEPOSITS</div>
      <div class="chart-card" style="margin-bottom:24px">
        <canvas id="repDepsChart" height="80"></canvas>
      </div>
      <?php endif; ?>
      <!-- Top winners -->
      <div class="section-title">🏆 TOP WINNERS (Last <?= $repDays ?> Days)</div>
      <div class="table-card" style="margin-bottom:24px"><div>
        <table class="data-table">
          <thead><tr><th>#</th><th>Player</th><th>Total Won</th><th>Rounds</th></tr></thead>
          <tbody>
            <?php if(empty($repTopUsers)): ?>
            <tr><td colspan="4" style="text-align:center;color:var(--t3);padding:20px">No data yet</td></tr>
            <?php else: foreach($repTopUsers as $i=>$u): ?>
            <tr>
              <td style="font-family:var(--font-mono);color:var(--t3)">#<?= $i+1 ?></td>
              <td style="font-weight:600"><?= htmlspecialchars($u['username']) ?></td>
              <td style="font-family:var(--font-mono);color:var(--green)">KES <?= number_format($u['total_won'],2) ?></td>
              <td style="color:var(--t3)"><?= $u['rounds'] ?></td>
            </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div></div>
      <!-- Highest multipliers ever -->
      <div class="section-title">🚀 HIGHEST MULTIPLIERS EVER</div>
      <div class="table-card" style="margin-bottom:24px"><div>
        <table class="data-table">
          <thead><tr><th>#</th><th>Player</th><th>Multiplier</th><th>Bet</th><th>Payout</th><th class="hide-mob">Date</th></tr></thead>
          <tbody>
            <?php if(empty($repHighMult)): ?>
            <tr><td colspan="6" style="text-align:center;color:var(--t3);padding:20px">No wins yet</td></tr>
            <?php else: foreach($repHighMult as $i=>$r): ?>
            <?php $mc=(float)$r['multiplier']<2?'low':((float)$r['multiplier']<5?'mid':((float)$r['multiplier']<20?'high':'mega')); ?>
            <tr>
              <td style="font-family:var(--font-mono);color:var(--t3)">#<?= $i+1 ?></td>
              <td style="font-weight:600"><?= htmlspecialchars($r['username']) ?></td>
              <td><span class="hchip <?= $mc ?>"><?= number_format($r['multiplier'],2) ?>×</span></td>
              <td style="font-family:var(--font-mono)">KES <?= number_format($r['bet_amount'],2) ?></td>
              <td style="font-family:var(--font-mono);color:var(--green)">KES <?= number_format($r['payout'],2) ?></td>
              <td class="hide-mob" style="color:var(--t3);font-size:.78rem"><?= date('M j, Y H:i',strtotime($r['played_at'])) ?></td>
            </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div></div>
      <?php if(!empty($repDailyDeps)): ?>
      <script>
      (function(){
        const ctx=document.getElementById('repDepsChart');
        if(!ctx) return;
        const labels=<?= json_encode(array_column($repDailyDeps,'day')) ?>;
        const data=<?= json_encode(array_map(fn($r)=>(float)$r['total'], $repDailyDeps)) ?>;
        new Chart(ctx,{type:'bar',data:{labels,datasets:[{label:'Deposits (KES)',data,backgroundColor:'rgba(0,230,118,.45)',borderColor:'rgba(0,230,118,.8)',borderWidth:2,borderRadius:6}]},options:{responsive:true,plugins:{legend:{display:false}},scales:{x:{ticks:{color:'rgba(255,255,255,.4)',font:{size:10}}},y:{ticks:{color:'rgba(255,255,255,.4)',callback:v=>'KES '+v.toLocaleString()},grid:{color:'rgba(255,255,255,.05)'}}}}});
      })();
      </script>
      <?php endif; ?>

      <?php elseif($tab === 'cleardata' && $isSuperAdmin): ?>
      <div class="alert alert-warning" style="margin-bottom:24px">
        ⚠️ <strong>Danger Zone.</strong> Clearing data is permanent and cannot be undone. Only clear records you no longer need.
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px">
        <?php
        $clearItems = [
          ['table'=>'game_rounds',      'label'=>'Game Rounds',       'ico'=>'🎮', 'desc'=>'All bet history — wins, losses, crashes',  'color'=>'var(--red)'],
          ['table'=>'deposits',         'label'=>'Deposit Records',   'ico'=>'💳', 'desc'=>'All M-Pesa deposit transaction records',   'color'=>'var(--gold)'],
          ['table'=>'withdrawals',      'label'=>'Withdrawal Records','ico'=>'💸', 'desc'=>'All player withdrawal request records',    'color'=>'var(--orange)'],
          ['table'=>'page_visits',      'label'=>'Page Visits',       'ico'=>'👣', 'desc'=>'Visitor tracking and session logs',        'color'=>'var(--cyan)'],
          ['table'=>'login_attempts',   'label'=>'Login Attempts',    'ico'=>'🔐', 'desc'=>'Failed login and lockout records',         'color'=>'var(--purple)'],
          ['table'=>'site_funds',       'label'=>'Site Funds Log',    'ico'=>'🏦', 'desc'=>'Admin fund injection history',             'color'=>'var(--green)'],
          ['table'=>'game_fund',        'label'=>'Game Fund Log',     'ico'=>'🎯', 'desc'=>'Fee collection records',                   'color'=>'var(--green)'],
          ['table'=>'admin_withdrawals','label'=>'Admin Withdrawals', 'ico'=>'📤', 'desc'=>'Super admin withdrawal history',           'color'=>'var(--red)'],
        ];
        foreach($clearItems as $ci):
        try { $cnt = (int)$db->query("SELECT COUNT(*) FROM `{$ci['table']}`")->fetchColumn(); } catch(Exception $e) { $cnt = 0; }
        ?>
        <div style="background:var(--card);border:1px solid var(--border);border-radius:var(--r);padding:20px;position:relative;overflow:hidden">
          <div style="position:absolute;top:0;left:0;right:0;height:3px;background:<?= $ci['color'] ?>"></div>
          <div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:12px">
            <div>
              <div style="font-size:24px;margin-bottom:6px"><?= $ci['ico'] ?></div>
              <div style="font-family:var(--font-hd);font-size:.82rem;font-weight:700;color:var(--t1)"><?= $ci['label'] ?></div>
              <div style="font-size:.72rem;color:var(--t3);margin-top:3px"><?= $ci['desc'] ?></div>
            </div>
            <div style="font-family:var(--font-mono);font-size:1.1rem;font-weight:700;color:<?= $cnt>0?'var(--t1)':'var(--t3)' ?>;text-align:right;flex-shrink:0;margin-left:10px">
              <?= number_format($cnt) ?>
              <div style="font-size:.6rem;color:var(--t3);font-weight:400">records</div>
            </div>
          </div>
          <?php if($cnt > 0): ?>
          <button class="btn btn-sm" style="background:rgba(232,25,44,.12);border-color:rgba(232,25,44,.3);color:var(--red);width:100%"
            onclick="confirmClear('<?= $ci['table'] ?>','<?= addslashes($ci['label']) ?>',<?= $cnt ?>)">
            🗑️ Clear <?= number_format($cnt) ?> Records
          </button>
          <?php else: ?>
          <div style="text-align:center;padding:8px;font-size:.75rem;color:var(--t3);font-family:var(--font-mono)">✓ Already empty</div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <!-- Confirm modal -->
      <div id="clearModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.75);z-index:9999;display:none;align-items:center;justify-content:center;padding:20px">
        <div style="background:#0a1028;border:1px solid var(--border-hi);border-radius:var(--r);padding:32px;max-width:400px;width:100%;box-shadow:0 0 60px rgba(232,25,44,.2)">
          <div style="font-size:2.5rem;text-align:center;margin-bottom:12px">⚠️</div>
          <div style="font-family:var(--font-hd);font-size:1rem;text-align:center;margin-bottom:8px;color:var(--red)" id="clearModalTitle"></div>
          <div style="font-size:.82rem;color:var(--t3);text-align:center;margin-bottom:24px" id="clearModalDesc"></div>
          <form method="POST" id="clearForm">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="clear_data">
            <input type="hidden" name="target" id="clearTarget">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
              <button type="button" class="btn btn-outline" onclick="closeClearModal()">Cancel</button>
              <button type="submit" class="btn" style="background:var(--red);color:#fff;border:none">🗑️ Yes, Clear</button>
            </div>
          </form>
        </div>
      </div>
      <script>
      function confirmClear(table, label, count){
        document.getElementById('clearModalTitle').textContent='Clear '+label+'?';
        document.getElementById('clearModalDesc').textContent='This will permanently delete '+count.toLocaleString()+' records. This cannot be undone.';
        document.getElementById('clearTarget').value=table;
        document.getElementById('clearModal').style.display='flex';
      }
      function closeClearModal(){ document.getElementById('clearModal').style.display='none'; }
      document.getElementById('clearModal').addEventListener('click',function(e){ if(e.target===this) closeClearModal(); });
      </script>

      <?php elseif($tab === 'charts'): ?>

      <!-- Summary stats row -->
      <div class="stats-grid" style="margin-bottom:20px">
        <div class="stat-card" style="--acc:var(--green)">
          <span class="stat-ico">👥</span>
          <div class="stat-val"><?= $totalUsers ?></div>
          <div class="stat-lbl">Total Users</div>
        </div>
        <div class="stat-card" style="--acc:var(--cyan)">
          <span class="stat-ico">💳</span>
          <div class="stat-val">KES <?= number_format($totalDeposits,0) ?></div>
          <div class="stat-lbl">Total Deposits</div>
        </div>
        <div class="stat-card" style="--acc:var(--gold)">
          <span class="stat-ico">🏆</span>
          <div class="stat-val">KES <?= number_format($totalWon,0) ?></div>
          <div class="stat-lbl">Total Won</div>
        </div>
        <div class="stat-card" style="--acc:var(--purple,#7c3aed)">
          <span class="stat-ico">🎮</span>
          <div class="stat-val">KES <?= number_format($gameFund,0) ?></div>
          <div class="stat-lbl">Game Fund</div>
        </div>
      </div>

      <div class="charts-grid">
        <div class="chart-card">
          <div class="chart-header">
            <div class="chart-title">📈 NEW REGISTRATIONS — 30 DAYS</div>
            <div style="font-size:.7rem;color:var(--t3);font-family:var(--font-mono)">Total: <?= array_sum($regChart['data'] ?? []) ?> users</div>
          </div>
          <div style="height:220px"><canvas id="bigReg"></canvas></div>
        </div>
        <div class="chart-card">
          <div class="chart-header">
            <div class="chart-title">👥 DAILY ACTIVE USERS — 30 DAYS</div>
            <div style="font-size:.7rem;color:var(--t3);font-family:var(--font-mono)">Peak: <?= max($actChart['data'] ?? [0]) ?> users</div>
          </div>
          <div style="height:220px"><canvas id="bigAct"></canvas></div>
        </div>
        <div class="chart-card">
          <div class="chart-header">
            <div class="chart-title">💰 DEPOSIT FLOW — 30 DAYS (KES)</div>
            <div style="font-size:.7rem;color:var(--t3);font-family:var(--font-mono)">30-day total: KES <?= number_format(array_sum($monChart['data'] ?? []),0) ?></div>
          </div>
          <div style="height:220px"><canvas id="bigMon"></canvas></div>
        </div>
        <div class="chart-card">
          <div class="chart-header">
            <div class="chart-title">👁️ PAGE VISITS — 30 DAYS</div>
            <div style="font-size:.7rem;color:var(--t3);font-family:var(--font-mono)">Total: <?= number_format(array_sum($visChart['data'] ?? [])) ?> visits</div>
          </div>
          <div style="height:220px"><canvas id="bigVis"></canvas></div>
        </div>
      </div>

      <!-- ═══════════════════════════════════════════════════════ -->
      <!-- PERFORMANCE TAB                                         -->
      <!-- ═══════════════════════════════════════════════════════ -->
      <?php elseif($tab === 'performance'): ?>

      <div class="charts-grid">
        <div class="chart-card" style="text-align:center">
          <div class="chart-title" style="margin-bottom:20px">⚡ OVERALL SYSTEM PERFORMANCE</div>
          <div style="height:260px;display:flex;align-items:center;justify-content:center">
            <canvas id="gaugeChart" style="max-width:260px;max-height:260px"></canvas>
          </div>
          <div style="font-family:var(--font-hd);font-size:2.5rem;font-weight:700;color:<?= $perfScore>=70?'var(--green)':($perfScore>=40?'var(--gold)':'var(--red)') ?>;margin-top:10px">
            <?= $perfScore ?>%
          </div>
          <div style="font-size:.8rem;color:var(--t3);letter-spacing:2px;font-family:var(--font-hd)">
            <?= $perfScore>=70?'EXCELLENT':($perfScore>=40?'MODERATE':'NEEDS ATTENTION') ?>
          </div>
        </div>
        <div class="chart-card">
          <div class="chart-title" style="margin-bottom:20px">📊 KEY METRICS</div>
          <div style="height:260px"><canvas id="perfBar"></canvas></div>
        </div>
      </div>
      <div class="stats-grid">
        <div class="stat-card" style="--acc:var(--green)">
          <span class="stat-ico">📊</span>
          <div class="stat-val"><?= $totalUsers ?>/<span style="color:var(--green)"><?= $activeUsers ?></span></div>
          <div class="stat-lbl">Total / Active Users</div>
        </div>
        <div class="stat-card" style="--acc:var(--gold)">
          <span class="stat-ico">💰</span>
          <div class="stat-val"><?= $totalUsers>0?number_format($totalDeposits/max($totalUsers,1),0):'0' ?></div>
          <div class="stat-lbl">Avg Deposit/User (KES)</div>
        </div>
        <div class="stat-card" style="--acc:var(--red)">
          <span class="stat-ico">📉</span>
          <div class="stat-val"><?= $totalDeposits>0?round(($totalWon/$totalDeposits)*100,1).'%':'0%' ?></div>
          <div class="stat-lbl">Payout Rate</div>
        </div>
        <div class="stat-card" style="--acc:var(--cyan)">
          <span class="stat-ico">🏦</span>
          <div class="stat-val">KES <?= number_format(max(0,$totalDeposits+$siteFunds-$totalWon),0) ?></div>
          <div class="stat-lbl">Net Site Balance</div>
        </div>
      </div>

      <!-- ═══════════════════════════════════════════════════════ -->
      <!-- MANAGE ADMINS TAB (superadmin only)                     -->
      <!-- ═══════════════════════════════════════════════════════ -->
      <?php elseif($tab === 'admins' && $isSuperAdmin): ?>

      <div class="fund-grid">
        <!-- Add new admin -->
        <div class="chart-card">
          <div class="modal-title" style="margin-bottom:6px">➕ ADD NEW ADMIN</div>
          <p style="font-size:.82rem;color:var(--t3);margin-bottom:18px">
            <?= $adminCount-1 ?>/5 admin slots used
            <?php if($adminCount >= 6): ?>
            <span style="color:var(--red)"> — Maximum reached</span>
            <?php endif; ?>
          </p>

          <?php if($adminCount < 6): ?>
          <form method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="add_admin">
            <div class="form-group">
              <label class="form-label">Username</label>
              <div class="input-wrap">
                <span class="input-ico">👤</span>
                <input class="form-input" type="text" name="a_username" placeholder="Admin username" maxlength="50" required>
              </div>
            </div>
            <div class="form-group">
              <label class="form-label">Email</label>
              <div class="input-wrap">
                <span class="input-ico">📧</span>
                <input class="form-input" type="email" name="a_email" placeholder="admin@email.com" maxlength="100" required>
              </div>
            </div>
            <div class="form-group">
              <label class="form-label">Phone</label>
              <div class="input-wrap">
                <span class="input-ico">📱</span>
                <input class="form-input" type="tel" name="a_phone" placeholder="+254712345678" maxlength="15" required>
              </div>
            </div>
            <div class="form-group">
              <label class="form-label">Password</label>
              <div class="input-wrap">
                <span class="input-ico">🔒</span>
                <input class="form-input" type="password" id="newAdminPw" name="a_password"
                  placeholder="Min 8 chars, uppercase, number, symbol" maxlength="100" required>
                <button class="eye-btn" type="button" id="eyeAdmin">👁️</button>
              </div>
            </div>
            <button class="btn btn-success w-full" type="submit">➕ CREATE ADMIN</button>
          </form>
          <?php else: ?>
          <div class="alert alert-warning">⚠️ Maximum of 5 admins reached. Remove one to add another.</div>
          <?php endif; ?>
        </div>

        <!-- Game Fund Withdrawal Card — Super Admin Only -->
        <div class="chart-card" style="border:1px solid rgba(124,58,237,.3);background:rgba(124,58,237,.04)">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:16px">
            <span style="font-size:1.5rem">👑</span>
            <div>
              <div class="modal-title" style="margin-bottom:2px">GAME FUND WITHDRAWAL</div>
              <div style="font-size:.72rem;color:var(--t3);font-family:var(--font-mono)">Super admin privilege</div>
            </div>
          </div>
          <div class="stats-grid" style="grid-template-columns:1fr 1fr;margin-bottom:16px">
            <div class="stat-card" style="--acc:#7c3aed;padding:12px">
              <span class="stat-ico" style="font-size:1.2rem">🎮</span>
              <div class="stat-val" style="font-size:1.1rem">KES <?= number_format($gameFund,2) ?></div>
              <div class="stat-lbl">Total Game Fund</div>
            </div>
            <div class="stat-card" style="--acc:var(--green);padding:12px">
              <span class="stat-ico" style="font-size:1.2rem">💵</span>
              <div class="stat-val" style="font-size:1.1rem">KES <?= number_format($gameFundAvailable,2) ?></div>
              <div class="stat-lbl">Available Now</div>
            </div>
          </div>
          <div style="background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.07);border-radius:10px;padding:12px;margin-bottom:16px;font-size:.75rem;font-family:var(--font-mono);color:rgba(255,255,255,.55);line-height:1.8">
            Max per withdrawal: <strong style="color:#a78bfa"><?= $adminWithdrawPct ?>%</strong> of available = <strong style="color:var(--gold)">KES <?= number_format($gameFundAvailable * ($adminWithdrawPct/100), 2) ?></strong><br>
            Already withdrawn: <span style="color:var(--red)">KES <?= number_format($gameFundWithdrawn,2) ?></span><br>
            Status: <?php if($withdrawEnabled): ?>
              <span style="color:var(--green)">🟢 ENABLED</span>
            <?php else: ?>
              <span style="color:var(--red)">🔴 DISABLED</span>
            <?php endif; ?>
          </div>
          <!-- Enable/Disable toggle -->
          <form method="POST" style="margin-bottom:12px" onsubmit="return confirm('<?= $withdrawEnabled ? 'Disable withdrawal feature?' : 'Enable withdrawal feature? Make sure you are ready.' ?>')">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="toggle_withdraw">
            <button type="submit" class="btn w-full <?= $withdrawEnabled ? 'btn-danger' : 'btn-success' ?>" style="font-family:var(--font-hd);font-size:.72rem;letter-spacing:1px">
              <?= $withdrawEnabled ? '🔒 DISABLE WITHDRAWALS' : '🔓 ACTIVATE WITHDRAWALS' ?>
            </button>
          </form>
          <!-- Withdraw button — only active when enabled -->
          <button onclick="openAdminWithdraw()" class="btn w-full" style="background:<?= $withdrawEnabled ? 'linear-gradient(135deg,#7c3aed,#a855f7)' : 'rgba(255,255,255,.06)' ?>;color:<?= $withdrawEnabled ? '#fff' : 'rgba(255,255,255,.3)' ?>;border:none;padding:12px;font-family:var(--font-hd);font-weight:700;letter-spacing:2px;border-radius:10px;font-size:.78rem;cursor:<?= $withdrawEnabled ? 'pointer' : 'not-allowed' ?>">
            💸 WITHDRAW FUNDS
          </button>
        </div>

      </div><!-- /fund-grid -->

        <!-- Current admins list -->
        <div class="chart-card" style="margin-top:0">
          <div class="chart-title" style="margin-bottom:18px">🛡️ ALL ADMINS (<?= $adminCount ?>)</div>

          <?php if(isset($_GET['msg'])): ?>
          <div class="alert <?= $_GET['msg']==='pw_reset'?'alert-success':($_GET['msg']==='status_changed'?'alert-info':'alert-success') ?>" style="margin-bottom:14px">
            <?php
              $msgs = ['admin_added'=>'✅ Admin added.','admin_removed'=>'✅ Admin removed.',
                       'pw_reset'=>'✅ Password reset successfully.','status_changed'=>'✅ Status updated.'];
              echo $msgs[$_GET['msg']] ?? '✅ Done.';
            ?>
          </div>
          <?php endif; ?>

          <div class="table-card" style="margin-bottom:0">
            <table class="data-table">
              <thead>
                <tr>
                  <th>ADMIN</th>
                  <th>PHONE</th>
                  <th>STATUS</th>
                  <th>ACTIONS</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach($allAdmins as $a): $isMe=($a['username']===$me['username']); ?>
                <tr style="<?= $a['is_super']?'background:rgba(255,193,7,.03)':'' ?>">

                  <!-- Name + crown -->
                  <td>
                    <div style="display:flex;align-items:center;gap:9px">
                      <div style="width:34px;height:34px;border-radius:50%;flex-shrink:0;
                        background:linear-gradient(135deg,<?= $a['is_super']?'var(--gold),var(--orange)':'var(--red),#6b0000' ?>);
                        display:flex;align-items:center;justify-content:center;
                        font-weight:700;font-size:13px">
                        <?= strtoupper(substr($a['username'],0,1)) ?>
                      </div>
                      <div>
                        <div style="font-weight:600;display:flex;align-items:center;gap:5px">
                          <?= htmlspecialchars($a['username']) ?>
                          <?php if($a['is_super']): ?><span title="Super Admin">👑</span><?php endif; ?>
                          <?php if($isMe): ?><span class="you-badge">YOU</span><?php endif; ?>
                        </div>
                        <div style="font-size:.68rem;color:var(--t3);font-family:var(--font-mono)">
                          <?= htmlspecialchars($a['email']) ?>
                        </div>
                      </div>
                    </div>
                  </td>

                  <!-- Phone -->
                  <td style="font-family:var(--font-mono);font-size:.82rem">
                    <?= htmlspecialchars($a['phone'] ?: '—') ?>
                  </td>

                  <!-- Status badge -->
                  <td>
                    <?php if($a['is_super']): ?>
                      <span class="badge badge-active">🔒 LOCKED</span>
                    <?php elseif($a['is_active']): ?>
                      <span class="badge badge-active">● Active</span>
                    <?php else: ?>
                      <span class="badge badge-inactive">● Inactive</span>
                    <?php endif; ?>
                  </td>

                  <!-- Actions -->
                  <td>
                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">

                      <?php if(!$a['is_super']): ?>
                      <!-- Toggle active/inactive -->
                      <form method="POST" style="display:inline">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="toggle_admin">
                        <input type="hidden" name="uid" value="<?= (int)$a['id'] ?>">
                        <button class="btn btn-sm <?= $a['is_active']?'btn-outline':'btn-success' ?>" type="submit"
                          title="<?= $a['is_active']?'Deactivate':'Activate' ?>"
                          onclick="return confirm('<?= $a['is_active']?'Deactivate':'Activate' ?> admin <?= htmlspecialchars($a['username']) ?>?')">
                          <?= $a['is_active']?'⏸ Deactivate':'▶ Activate' ?>
                        </button>
                      </form>
                      <?php endif; ?>

                      <!-- Reset password (for any admin including superadmin themselves) -->
                      <button class="btn btn-sm btn-warning"
                        onclick="openResetPw(<?= (int)$a['id'] ?>,'<?= htmlspecialchars($a['username']) ?>')"
                        title="Reset Password">
                        🔑 Reset PW
                      </button>

                      <?php if(!$a['is_super'] && !$isMe): ?>
                      <!-- Remove -->
                      <form method="POST" style="display:inline"
                        onsubmit="return confirm('Remove admin <?= htmlspecialchars($a['username']) ?>? Cannot be undone.')">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="remove_admin">
                        <input type="hidden" name="uid" value="<?= (int)$a['id'] ?>">
                        <button class="btn btn-sm btn-danger" type="submit">🗑 Remove</button>
                      </form>
                      <?php endif; ?>

                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Reset Password Modal -->
        <div id="resetPwModal" style="display:none;position:fixed;inset:0;z-index:600;
          background:rgba(0,0,0,.8);backdrop-filter:blur(6px);
          align-items:center;justify-content:center">
          <div style="background:#0f1020;border:1px solid var(--border);border-radius:16px;
            padding:28px 24px;width:100%;max-width:420px;margin:16px">
            <div style="font-family:var(--font-hd);font-size:.9rem;font-weight:700;
              letter-spacing:2px;margin-bottom:6px">🔑 RESET PASSWORD</div>
            <div style="font-size:.8rem;color:var(--t3);margin-bottom:20px">
              Resetting password for: <strong id="resetPwName" style="color:var(--t1)"></strong>
            </div>
            <form method="POST" id="resetPwForm">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="reset_admin_pw">
              <input type="hidden" name="uid" id="resetPwUid">
              <div class="form-group">
                <label class="form-label">New Password</label>
                <div class="input-wrap">
                  <span class="input-ico">🔒</span>
                  <input class="form-input" type="password" name="new_pw" id="resetPwInput"
                    placeholder="Min 8 chars, upper, lower, number, symbol" required>
                  <button type="button" class="eye-btn" onclick="toggleResetPwEye()" id="resetEye">👁</button>
                </div>
              </div>
              <div style="display:flex;gap:10px;margin-top:4px">
                <button class="btn btn-success" type="submit" style="flex:1">✅ Reset Password</button>
                <button class="btn btn-outline" type="button" onclick="closeResetPw()" style="flex:1">Cancel</button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <?php endif; ?>

    </div><!-- /admin-main -->
  </div><!-- /admin-content -->
</div><!-- /admin-layout -->

<!-- ══ SUPER ADMIN WITHDRAW MODAL ══════════════════════════════════════════ -->
<?php if($isSuperAdmin): ?>
<div id="adminWithdrawModal" style="display:none;position:fixed;inset:0;z-index:700;background:rgba(0,0,0,.88);backdrop-filter:blur(8px);align-items:center;justify-content:center">
  <div style="background:#0b0e22;border:1px solid rgba(124,58,237,.35);border-radius:18px;padding:30px 26px;width:100%;max-width:440px;margin:16px;box-shadow:0 0 60px rgba(124,58,237,.25)">
    <div style="text-align:center;margin-bottom:22px">
      <div style="font-size:2rem;margin-bottom:6px">👑</div>
      <div style="font-family:var(--font-hd);font-size:.95rem;font-weight:700;letter-spacing:3px;color:#c4b5fd">SUPER ADMIN WITHDRAWAL</div>
      <div style="font-size:.75rem;color:var(--t3);margin-top:6px;font-family:var(--font-mono)">Game Fund: <strong style="color:#a78bfa">KES <?= number_format($gameFundAvailable,2) ?></strong> available — Max <?= $adminWithdrawPct ?>% = <strong style="color:var(--gold)">KES <?= number_format($gameFundAvailable*($adminWithdrawPct/100),2) ?></strong></div>
    </div>
    <?php if(!$withdrawEnabled): ?>
    <div style="background:rgba(255,68,68,.1);border:1px solid rgba(255,68,68,.25);border-radius:10px;padding:14px;text-align:center;font-size:.8rem;color:rgba(255,120,120,.9);margin-bottom:18px">
      🔒 Withdrawal feature is currently <strong>DISABLED</strong>.<br>
      <span style="font-size:.72rem;color:rgba(255,255,255,.35)">Enable it in the settings below before withdrawing.</span>
    </div>
    <?php endif; ?>
    <div class="form-group" style="margin-bottom:14px">
      <label class="form-label" style="font-size:.65rem;color:#c4b5fd">AMOUNT (KES) — max <?= $adminWithdrawPct ?>%</label>
      <div class="input-wrap">
        <span class="input-ico">💵</span>
        <input class="form-input" type="number" id="awAmt" placeholder="Max KES <?= number_format($gameFundAvailable*($adminWithdrawPct/100),2) ?>" min="1" step="0.01" <?= !$withdrawEnabled ? 'disabled' : '' ?>>
      </div>
    </div>
    <div class="form-group" style="margin-bottom:14px">
      <label class="form-label" style="font-size:.65rem;color:#c4b5fd">SEND TO PHONE</label>
      <div class="input-wrap">
        <span class="input-ico">📱</span>
        <input class="form-input" type="tel" id="awPhone" value="<?= htmlspecialchars($me['phone'] ?? '') ?>" placeholder="+254 7XX XXX XXX" <?= !$withdrawEnabled ? 'disabled' : '' ?>>
      </div>
    </div>
    <div class="form-group" style="margin-bottom:14px">
      <label class="form-label" style="font-size:.65rem;color:#c4b5fd">METHOD</label>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
        <label style="display:flex;align-items:center;gap:8px;padding:10px 14px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);border-radius:8px;cursor:pointer;font-size:.78rem">
          <input type="radio" name="awMethod" value="mpesa" checked> 📱 M-PESA
        </label>
        <label style="display:flex;align-items:center;gap:8px;padding:10px 14px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);border-radius:8px;cursor:pointer;font-size:.78rem">
          <input type="radio" name="awMethod" value="airtel"> 📶 AIRTEL
        </label>
      </div>
    </div>
    <div class="form-group" style="margin-bottom:18px">
      <label class="form-label" style="font-size:.65rem;color:#c4b5fd">CONFIRM YOUR PASSWORD</label>
      <div class="input-wrap">
        <span class="input-ico">🔒</span>
        <input class="form-input" type="password" id="awPwd" placeholder="Your admin password" <?= !$withdrawEnabled ? 'disabled' : '' ?>>
      </div>
    </div>
    <button id="awBtn" onclick="doAdminWithdraw()" class="btn w-full" style="background:linear-gradient(135deg,#7c3aed,#a855f7);color:#fff;border:none;padding:13px;font-family:var(--font-hd);font-weight:700;letter-spacing:2px;cursor:pointer;border-radius:10px;font-size:.82rem" <?= !$withdrawEnabled ? 'disabled style="opacity:.4;cursor:not-allowed"' : '' ?>>
      💸 WITHDRAW FUNDS
    </button>
    <div id="awMsg" style="text-align:center;padding:10px;font-size:.75rem;font-family:var(--font-mono);min-height:28px"></div>
    <button onclick="closeAdminWithdraw()" style="background:none;border:none;color:rgba(255,255,255,.25);font-size:.72rem;cursor:pointer;width:100%;margin-top:4px">✕ Close</button>
  </div>
</div>
<?php endif; ?>

<script>
// Stars
const sc=document.getElementById('stars');
for(let i=0;i<60;i++){const s=document.createElement('div');s.className='star';const sz=Math.random()*2+.4;s.style.cssText=`width:${sz}px;height:${sz}px;left:${Math.random()*100}%;top:${Math.random()*100}%;--d:${Math.random()*4+2}s;--dl:-${Math.random()*4}s`;sc.appendChild(s);}

// ── Sidebar collapse/expand ───────────────────────────────────────────────
const sidebar = document.getElementById('sidebar');
const sideToggle = document.getElementById('sideToggle');
let sidebarMini = localStorage.getItem('sidebarMini') === '1';

function applySidebarState(){
  if(sidebarMini){
    sidebar.classList.add('mini');
    if(sideToggle){ sideToggle.textContent='›'; sideToggle.title='Expand sidebar'; }
  } else {
    sidebar.classList.remove('mini');
    if(sideToggle){ sideToggle.textContent='‹'; sideToggle.title='Collapse sidebar'; }
  }
}
applySidebarState();

if(sideToggle){
  sideToggle.addEventListener('click',()=>{
    sidebarMini=!sidebarMini;
    localStorage.setItem('sidebarMini', sidebarMini?'1':'0');
    applySidebarState();
  });
}

// Mobile sidebar open/close (on small screens sidebar is off-canvas)
function openSidebar(){
  sidebar.classList.add('open');
  document.getElementById('sideOverlay').classList.add('show');
  document.body.style.overflow='hidden';
}
function closeSidebar(){
  sidebar.classList.remove('open');
  document.getElementById('sideOverlay').classList.remove('show');
  document.body.style.overflow='';
}
// Close sidebar when tapping overlay on mobile
document.getElementById('sideOverlay').addEventListener('click', closeSidebar);
// Close sidebar on nav item click on mobile
if(window.innerWidth <= 900){
  sidebar.querySelectorAll('.nav-item').forEach(item=>{
    item.addEventListener('click', ()=>{ setTimeout(closeSidebar, 80); });
  });
}

// Eye toggle for new admin password
const eyeAdmin=document.getElementById('eyeAdmin');
if(eyeAdmin){
  let eo=false;
  eyeAdmin.addEventListener('click',()=>{
    eo=!eo;
    document.getElementById('newAdminPw').type=eo?'text':'password';
    eyeAdmin.textContent=eo?'🙈':'👁️';
  });
}

// ── RESET PASSWORD MODAL ──────────────────────────────────
function openResetPw(uid, username){
  document.getElementById('resetPwUid').value=uid;
  document.getElementById('resetPwName').textContent=username;
  document.getElementById('resetPwInput').value='';
  const m=document.getElementById('resetPwModal');
  m.style.display='flex';
}
function closeResetPw(){
  document.getElementById('resetPwModal').style.display='none';
}
function toggleResetPwEye(){
  const inp=document.getElementById('resetPwInput');
  const btn=document.getElementById('resetEye');
  if(inp.type==='password'){ inp.type='text'; btn.textContent='🙈'; }
  else { inp.type='password'; btn.textContent='👁'; }
}
const resetModal=document.getElementById('resetPwModal');
if(resetModal) resetModal.addEventListener('click',function(e){ if(e.target===this) closeResetPw(); });

// ── SUPER ADMIN WITHDRAW MODAL ──────────────────────────────
function openAdminWithdraw(){
  const m=document.getElementById('adminWithdrawModal');
  if(m){ m.style.display='flex'; document.getElementById('awMsg').textContent=''; }
}
function closeAdminWithdraw(){
  const m=document.getElementById('adminWithdrawModal');
  if(m) m.style.display='none';
}
const awModal=document.getElementById('adminWithdrawModal');
if(awModal) awModal.addEventListener('click',function(e){ if(e.target===this) closeAdminWithdraw(); });

function doAdminWithdraw(){
  const pwd   = document.getElementById('awPwd').value;
  const amt   = parseFloat(document.getElementById('awAmt').value);
  const phone = document.getElementById('awPhone').value.trim();
  const method= document.querySelector('input[name="awMethod"]:checked')?.value || 'mpesa';
  const btn   = document.getElementById('awBtn');
  const msg   = document.getElementById('awMsg');
  if(!pwd || isNaN(amt) || amt<1 || !phone){
    msg.style.color='#ff4444'; msg.textContent='⚠️ Fill all fields.'; return;
  }
  btn.disabled=true; btn.textContent='Processing...'; msg.textContent='';
  fetch('?tab=admins&action=admin_withdraw',{
    method:'POST',
    headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
    body:JSON.stringify({pwd,amount:amt,phone,method,csrf:'<?= generateCSRFToken() ?>'})
  }).then(r=>r.json()).then(d=>{
    btn.disabled=false; btn.textContent='💸 WITHDRAW';
    if(d.success){
      msg.style.color='#00e676';
      msg.textContent='✅ KES '+d.net+' sent to '+phone+'. Ref: '+d.ref;
      document.getElementById('awAmt').value='';
      document.getElementById('awPwd').value='';
      setTimeout(()=>location.reload(),2500);
    } else {
      msg.style.color='#ff4444'; msg.textContent='❌ '+d.error;
    }
  }).catch(()=>{ btn.disabled=false; btn.textContent='💸 WITHDRAW'; msg.style.color='#ff4444'; msg.textContent='Network error.'; });
}

// Chart config helper
const cfg=(label,labels,data,color,type='line')=>({
  type,
  data:{labels,datasets:[{label,data,borderColor:color,backgroundColor:color+'33',fill:true,
    tension:.4,pointRadius:2,pointHoverRadius:5,
    ...(type==='bar'?{borderRadius:4,borderSkipped:false}:{})}]},
  options:{responsive:true,maintainAspectRatio:false,
    plugins:{legend:{display:false},
      tooltip:{backgroundColor:'#0a1028',borderColor:color,borderWidth:1,
        titleColor:'#fff',bodyColor:'rgba(255,255,255,.7)'}},
    scales:{
      x:{grid:{color:'rgba(255,255,255,.04)'},ticks:{color:'rgba(255,255,255,.4)',font:{size:9},maxRotation:45}},
      y:{grid:{color:'rgba(255,255,255,.04)'},ticks:{color:'rgba(255,255,255,.4)',font:{size:9}}}
    }}
});

const reg=<?= json_encode($regChart) ?>;
const act=<?= json_encode($actChart) ?>;
const mon=<?= json_encode($monChart) ?>;
const vis=<?= json_encode($visChart) ?>;

// Overview mini charts
[['cReg','Registrations',reg,'#e8192c'],
 ['cAct','Active Users',act,'#00d4ff'],
 ['cMon','Deposits (KES)',mon,'#ffc107'],
 ['cVis','Visits',vis,'#00e676']
].forEach(([id,label,d,color])=>{
  const el=document.getElementById(id); if(!el)return;
  new Chart(el,cfg(label,d.labels,d.data,color));
});

// Big charts tab
[['bigReg','Registrations',reg,'#e8192c'],
 ['bigAct','Active Users',act,'#00d4ff'],
 ['bigMon','Deposits (KES)',mon,'#ffc107'],
 ['bigVis','Visits',vis,'#00e676']
].forEach(([id,label,d,color])=>{
  const el=document.getElementById(id); if(!el)return;
  new Chart(el,cfg(label,d.labels,d.data,color));
});

// Online Now live chart — hourly activity for last 24h
const onlineCanvas=document.getElementById('onlineActivityChart');
if(onlineCanvas){
  const hourLabels=<?= json_encode(array_map(fn($h)=>date('H:i',strtotime("-{$h} hours")),array_reverse(range(0,23)))) ?>;
  const hourData=<?= json_encode($hourlyActivity ?? array_fill(0,24,0)) ?>;
  new Chart(onlineCanvas,{
    type:'bar',
    data:{labels:hourLabels,datasets:[{
      label:'Active users',data:hourData,
      backgroundColor:'rgba(0,230,118,.35)',borderColor:'#00e676',
      borderWidth:1,borderRadius:3,borderSkipped:false
    }]},
    options:{responsive:true,maintainAspectRatio:false,
      plugins:{legend:{display:false},tooltip:{backgroundColor:'#0a1028',borderColor:'#00e676',borderWidth:1,titleColor:'#fff',bodyColor:'rgba(255,255,255,.7)'}},
      scales:{
        x:{grid:{color:'rgba(255,255,255,.04)'},ticks:{color:'rgba(255,255,255,.35)',font:{size:8},maxTicksLimit:12}},
        y:{grid:{color:'rgba(255,255,255,.04)'},ticks:{color:'rgba(255,255,255,.4)',font:{size:9},precision:0},beginAtZero:true}
      }}
  });
}

// Performance gauge
const gc=document.getElementById('gaugeChart');
if(gc){
  const score=<?= $perfScore ?>;
  new Chart(gc,{type:'doughnut',data:{
    labels:['Score','Remaining'],
    datasets:[{data:[score,100-score],
      backgroundColor:[score>=70?'#00e676':score>=40?'#ffc107':'#e8192c','rgba(255,255,255,.05)'],
      borderWidth:0,circumference:270,rotation:225}]},
    options:{responsive:true,maintainAspectRatio:false,
      plugins:{legend:{display:false},tooltip:{enabled:false}},cutout:'72%'}});
}

// Performance bar
const pb=document.getElementById('perfBar');
if(pb){
  new Chart(pb,{type:'bar',
    data:{
      labels:['Active %','Avg Deposit','Won','Game Fund','Net Balance'],
      datasets:[{label:'Value',
        data:[
          <?= $totalUsers>0?round(($activeUsers/$totalUsers)*100,1):0 ?>,
          <?= $totalUsers>0?round((float)$totalDeposits/max($totalUsers,1),0):0 ?>,
          <?= min((float)$totalWon,9999999) ?>,
          <?= min((float)$gameFund,9999999) ?>,
          <?= min(max(0,(float)$totalDeposits+(float)$siteFunds+(float)$gameFund-(float)$totalWon),9999999) ?>
        ],
        backgroundColor:['#00e676','#00d4ff','#ffc107','#7c3aed','#e8192c'],
        borderRadius:5,borderSkipped:false}]},
    options:{responsive:true,maintainAspectRatio:false,
      plugins:{legend:{display:false},tooltip:{callbacks:{label:ctx=>'KES '+ctx.raw.toLocaleString()}}},
      scales:{
        x:{grid:{color:'rgba(255,255,255,.04)'},ticks:{color:'rgba(255,255,255,.4)',font:{size:9}}},
        y:{grid:{color:'rgba(255,255,255,.04)'},ticks:{color:'rgba(255,255,255,.4)',font:{size:9}}}
      }}});
}

// Auto-refresh online counts every 60 seconds
setTimeout(()=>location.reload(), 60000);
</script>
</body>
</html>