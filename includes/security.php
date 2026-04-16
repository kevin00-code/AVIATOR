<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

// ============================================================
// SESSION MANAGEMENT
// ============================================================
function startSecureSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path'     => '/',
            'domain'   => '',
            'secure'   => isset($_SERVER['HTTPS']),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();
        if (!isset($_SESSION['last_regen']) || time() - $_SESSION['last_regen'] > 300) {
            session_regenerate_id(true);
            $_SESSION['last_regen'] = time();
        }
    }
}

// ============================================================
// CSRF TOKEN
// ============================================================
function generateCSRFToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCSRF(string $token): bool {
    return isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function regenerateCSRFToken(): string {
    // Issue #12 fix: call this after processing a sensitive POST to rotate the token
    // Prevents token reuse across multiple form submissions
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(generateCSRFToken()) . '">';
}

// ============================================================
// INPUT SANITIZATION & VALIDATION
// ============================================================
function sanitizeString(string $input, int $maxLen = 255): string {
    $clean = trim($input);
    $clean = strip_tags($clean);
    $clean = htmlspecialchars($clean, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $clean);
    return mb_substr($clean, 0, $maxLen, 'UTF-8');
}

function sanitizeEmail(string $email): string {
    $email = trim(strtolower($email));
    return filter_var($email, FILTER_SANITIZE_EMAIL) ?: '';
}

function sanitizePhone(string $phone): string {
    return preg_replace('/[^0-9+\-\s()]/', '', trim($phone));
}

function sanitizeInt($val): int {
    return (int) filter_var($val, FILTER_SANITIZE_NUMBER_INT);
}

function sanitizeFloat($val): float {
    return (float) filter_var($val, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
}

function validateEmail(string $email): bool {
    return (bool) filter_var($email, FILTER_VALIDATE_EMAIL)
        && strlen($email) <= 254
        && preg_match('/\.[a-zA-Z]{2,}$/', $email);
}

function validatePhone(string $phone): bool {
    $clean = preg_replace('/[\s\-()]/', '', $phone);
    return (bool) preg_match('/^\+?[0-9]{9,15}$/', $clean);
}

function validatePasswordStrength(string $password): array {
    $errors = [];
    if (strlen($password) < 8)
        $errors[] = 'At least 8 characters required';
    if (!preg_match('/[A-Z]/', $password))
        $errors[] = 'At least one uppercase letter';
    if (!preg_match('/[a-z]/', $password))
        $errors[] = 'At least one lowercase letter';
    if (!preg_match('/[0-9]/', $password))
        $errors[] = 'At least one number';
    if (!preg_match('/[^a-zA-Z0-9]/', $password))
        $errors[] = 'At least one special character';
    return $errors;
}

function hashPassword(string $password): string {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
}

function verifyPassword(string $plain, string $hash): bool {
    return password_verify($plain, $hash);
}

// ============================================================
// RATE LIMITING
// ============================================================
function getClientIP(): string {
    $headers = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_REAL_IP',
        'REMOTE_ADDR'
    ];
    foreach ($headers as $h) {
        if (!empty($_SERVER[$h])) {
            $ip = explode(',', $_SERVER[$h])[0];
            $ip = trim($ip);
            if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
        }
    }
    return '0.0.0.0';
}

function checkRateLimit(string $identifier): array {
    $db     = getDB();
    $ip     = getClientIP();
    $cutoff = date('Y-m-d H:i:s', time() - (LOCKOUT_MINUTES * 60));

    $stmt = $db->prepare("
        SELECT COUNT(*) as attempts FROM login_attempts
        WHERE (identifier = ? OR ip_address = ?) AND attempted_at > ?
    ");
    $stmt->execute([$identifier, $ip, $cutoff]);
    $row   = $stmt->fetch();
    $count = (int)$row['attempts'];

    if ($count >= MAX_LOGIN_ATTEMPTS) {
        $stmt2 = $db->prepare("
            SELECT attempted_at FROM login_attempts
            WHERE (identifier = ? OR ip_address = ?) AND attempted_at > ?
            ORDER BY attempted_at ASC LIMIT 1
        ");
        $stmt2->execute([$identifier, $ip, $cutoff]);
        $oldest   = $stmt2->fetchColumn();
        $unlockAt = strtotime($oldest) + (LOCKOUT_MINUTES * 60);
        $remaining = max(0, $unlockAt - time());
        return ['limited' => true, 'remaining' => $remaining, 'attempts' => $count];
    }
    return ['limited' => false, 'attempts' => $count];
}

function recordFailedAttempt(string $identifier): void {
    $db = getDB();
    $ip = getClientIP();
    $db->prepare("INSERT INTO login_attempts (identifier, ip_address) VALUES (?, ?)")
       ->execute([$identifier, $ip]);
}

function clearLoginAttempts(string $identifier): void {
    $db = getDB();
    $ip = getClientIP();
    $db->prepare("DELETE FROM login_attempts WHERE identifier = ? OR ip_address = ?")
       ->execute([$identifier, $ip]);
}

// ============================================================
// AUTHENTICATION
// ============================================================
function requireAuth(string $role = 'user'): array {
    startSecureSession();
    if (empty($_SESSION['user_id'])) {
        header('Location: ../index.php');
        exit;
    }
    if ($role === 'admin' && $_SESSION['role'] !== 'admin') {
        header('Location: ../index.php');
        exit;
    }
    if (isset($_SESSION['last_activity']) &&
        time() - $_SESSION['last_activity'] > SESSION_LIFETIME) {
        session_unset();
        session_destroy();
        header('Location: ../index.php?msg=session_expired');
        exit;
    }

    // ── Check is_active from DB on every request ──
    // Catches deactivation mid-session — no need to wait for session to expire
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT is_active FROM users WHERE id=? LIMIT 1");
        $stmt->execute([$_SESSION['user_id']]);
        $row = $stmt->fetch();
        if ($row && !$row['is_active']) {
            session_unset();
            session_destroy();
            header('Location: ../index.php?msg=account_disabled');
            exit;
        }
    } catch (Exception $e) {
        // DB error - do not block, let page handle it
    }

    $_SESSION['last_activity'] = time();
    return [
        'id'       => $_SESSION['user_id'],
        'username' => $_SESSION['username'],
        'email'    => $_SESSION['email'],
        'role'     => $_SESSION['role'],
    ];
}

function setUserSession(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id']       = $user['id'];
    $_SESSION['username']      = $user['username'];
    $_SESSION['email']         = $user['email'];
    $_SESSION['role']          = $user['role'];
    $_SESSION['last_activity'] = time();
    $_SESSION['last_regen']    = time();
}

function logout(): void {
    startSecureSession();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
    header('Location: ../index.php');
    exit;
}

// ============================================================
// TRACK PAGE VISITS
// ============================================================
function trackVisit(string $page = 'index'): void {
    try {
        $db = getDB();
        $ip = getClientIP();
        $db->prepare("INSERT INTO page_visits (page, ip_address) VALUES (?, ?)")
           ->execute([$page, $ip]);
    } catch (Exception $e) {
        // Non-fatal
    }
}

// ============================================================
// JSON RESPONSE HELPER
// ============================================================
function jsonResponse(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

// ============================================================
// XSS SAFE OUTPUT
// ============================================================
function e(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}