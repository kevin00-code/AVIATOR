<?php
// ============================================================
// DATABASE — NEVER use root on a live server (Issue #9 fix)
// Run this SQL ONCE in phpMyAdmin → aviator_db → SQL tab:
//
//   CREATE USER 'aviator_user'@'localhost' IDENTIFIED BY 'YourStrongPass@99';
//   GRANT SELECT, INSERT, UPDATE, DELETE ON aviator_db.* TO 'aviator_user'@'localhost';
//   FLUSH PRIVILEGES;
//
// Then set DB_USER='aviator_user' and DB_PASS='YourStrongPass@99' below.
// This limits DB access to aviator_db only — protects all other databases.
// Then set DB_USER and DB_PASS below to those credentials.
// ============================================================
define('DB_HOST', 'localhost');
define('DB_NAME', 'aviator_db');
define('DB_USER', 'root');       // 🔴 CHANGE TO aviator_user ON LIVE — see SQL below
define('DB_PASS', '');           // 🔴 CHANGE TO strong password ON LIVE
define('DB_CHARSET', 'utf8mb4');

// App settings
define('APP_NAME', 'BET AVIATOR');
define('APP_URL',  'http://localhost/aviator-php');   // change on live -- must match your htdocs folder name
define('MIN_DEPOSIT', 20);  // KES

// Security
define('SESSION_LIFETIME', 7200);    // 2 hours
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_MINUTES', 15);
define('BCRYPT_COST', 12);

// Email (update with real SMTP on live)
define('MAIL_FROM', 'noreply@aviator.com');
define('MAIL_FROM_NAME', 'Aviator Game');

// Timezone
date_default_timezone_set('Africa/Nairobi');

// ── ENVIRONMENT ─────────────────────────────────────────────
// Set to false before deploying to live server
define('IS_DEV', false);

// Error reporting — NEVER show errors to users on live
ini_set('display_errors', IS_DEV ? 1 : 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

// Deposit limits
define('MAX_DEPOSIT', 50000);  // KES — max per single transaction

// ============================================================
// SECURITY HEADERS — applied on every page include
// ============================================================
header('X-Frame-Options: DENY');                                    // Clickjacking
header('X-Content-Type-Options: nosniff');                          // MIME sniff
header('X-XSS-Protection: 1; mode=block');                          // Legacy XSS filter
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), camera=(), microphone=()');
header("Content-Security-Policy: default-src 'self' https://fonts.googleapis.com https://fonts.gstatic.com https://cdn.jsdelivr.net; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; img-src 'self' data:;");

// ── HTTPS ENFORCEMENT (Issue #13 fix) ──────────────────────────────────────
// Force HTTPS on live server — redirect HTTP to HTTPS
if (!IS_DEV && empty($_SERVER['HTTPS']) && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') !== 'https') {
    $redirect = 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    header('Location: ' . $redirect, true, 301);
    exit;
}
// Add HSTS header on live (tells browser to always use HTTPS for 1 year)
if (!IS_DEV) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
// ────────────────────────────────────────────────────────────────────────────

// CORS — only allow own origin
if (isset($_SERVER['HTTP_ORIGIN'])) {
    $allowed = [APP_URL];
    if (in_array($_SERVER['HTTP_ORIGIN'], $allowed)) {
        header('Access-Control-Allow-Origin: ' . $_SERVER['HTTP_ORIGIN']);
    }
}