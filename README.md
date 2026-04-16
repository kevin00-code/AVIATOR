# ✈️ AVIATOR — PHP/MySQL Game System
## Setup Guide for XAMPP & Live Hosting

---

## 📁 FILE STRUCTURE
```
aviator/
├── index.php               ← Login page
├── install.php             ← Run ONCE to create DB, then DELETE
├── .htaccess               ← Apache security rules
├── includes/
│   ├── config.php          ← DB credentials & app settings
│   ├── db.php              ← PDO connection + DB installer
│   └── security.php        ← All security functions
├── assets/
│   └── css/styles.css      ← ONE CSS file for ALL pages
└── pages/
    ├── register.php
    ├── forgot-password.php
    ├── reset-password.php
    ├── dashboard.php
    ├── admin-login.php
    ├── admin.php
    ├── logout.php
    └── api/
        ├── deposit.php
        └── cashout.php
```

---

## 🚀 XAMPP SETUP

1. **Copy folder** to `C:/xampp/htdocs/aviator/`
2. **Start** Apache + MySQL in XAMPP Control Panel
3. **Create database** in phpMyAdmin:
   - Name: `aviator_db`
   - Collation: `utf8mb4_unicode_ci`
4. **Edit** `includes/config.php`:
   - Set `DB_USER`, `DB_PASS` (default: root / blank)
   - Set `APP_URL` to `http://localhost/aviator`
5. **Visit** `http://localhost/aviator/install.php`
6. Click **"Install Database"**
7. **DELETE** `install.php` after installation!
8. Login at `http://localhost/aviator/`

### Default Credentials
| Role  | Username   | Password    |
|-------|------------|-------------|
| Admin | `admin`    | `Admin@1234` |
| Demo  | `demouser` | `Demo@1234`  |

---

## 🌐 LIVE HOSTING SETUP

1. Upload all files via FTP/cPanel File Manager
2. Create MySQL database in cPanel
3. Update `includes/config.php`:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_NAME', 'your_db_name');
   define('DB_USER', 'your_db_user');
   define('DB_PASS', 'your_db_password');
   define('APP_URL', 'https://yourdomain.com/aviator');
   ```
4. Uncomment HTTPS redirect in `.htaccess`
5. For real M-Pesa: integrate Safaricom Daraja API in `pages/api/deposit.php`
6. For real emails: replace `mail()` with PHPMailer + SMTP in `pages/forgot-password.php`

---

## 🔒 SECURITY FEATURES IMPLEMENTED

| Feature | Implementation |
|---------|---------------|
| CSRF Tokens | `validateCSRF()` on every POST |
| XSS Prevention | `htmlspecialchars()` on all output, `e()` helper |
| Input Sanitization | `sanitizeString/Email/Phone/Int/Float()` |
| SQL Injection | PDO prepared statements everywhere |
| Password Hashing | `bcrypt` via `password_hash()` (cost=12) |
| Password Strength | Server + client-side validation |
| Rate Limiting | DB-backed, per-username + per-IP |
| Session Security | HttpOnly, SameSite=Strict, HTTPS flag, regeneration |
| Clickjacking | `X-Frame-Options: DENY` header |
| CORS | Restricted to APP_URL |
| Content Security Policy | Restrictive CSP header |
| Role Validation | `requireAuth('admin')` on admin pages |
| Email Enumeration | Password reset shows same message regardless |
| Session Timeout | 2-hour idle timeout |
| Error Leakage | `display_errors=Off`, `error_log` only |

---

## 📧 EMAIL (Forgot Password)

For XAMPP testing, use **Fake Sendmail** or **MailHog**.

For production, replace `mail()` in `forgot-password.php` with:
```bash
composer require phpmailer/phpmailer
```
Then configure SMTP credentials.

---

## 💳 M-PESA INTEGRATION (Live)

Edit `pages/api/deposit.php` and replace the simulation block with:
```php
// Daraja STK Push
$consumerKey    = 'your_consumer_key';
$consumerSecret = 'your_consumer_secret';
$shortcode      = 'your_shortcode';
$passkey        = 'your_passkey';
// ... full Daraja API integration
```
Register at: https://developer.safaricom.co.ke/

---

## 🎮 GAME NOTE

The Aviator game engine is front-end only (canvas animation).
For a real money game, implement server-side round generation with
provably fair cryptographic seeds and verify all cashout requests
server-side against active rounds.
