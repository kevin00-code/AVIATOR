<?php
require_once __DIR__ . '/config.php';
// ============================================================
// PDO Database Connection
// ============================================================
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,    // Real prepared statements
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // Never leak DB errors to user
            error_log('DB Connection failed: ' . $e->getMessage());
            die(json_encode(['error' => 'Database unavailable. Please try again later.']));
        }
    }
    return $pdo;
}

// ============================================================
// RUN THIS ONCE TO CREATE TABLES — visit install.php
// ============================================================
function installDatabase(): void {
    $db = getDB();
    $db->exec("
        CREATE TABLE IF NOT EXISTS users (
            id          INT(11) AUTO_INCREMENT PRIMARY KEY,
            username    VARCHAR(50)  NOT NULL UNIQUE,
            email       VARCHAR(100) NOT NULL UNIQUE,
            phone       VARCHAR(20)  NOT NULL,
            password    VARCHAR(255) NOT NULL,
            role        ENUM('user','admin') NOT NULL DEFAULT 'user',
            is_active   TINYINT(1)   NOT NULL DEFAULT 1,
            balance     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            deposited   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            won         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            last_login  DATETIME     DEFAULT NULL,
            created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

        CREATE TABLE IF NOT EXISTS login_attempts (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            identifier  VARCHAR(100) NOT NULL,
            ip_address  VARCHAR(45)  NOT NULL,
            attempted_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_identifier (identifier),
            INDEX idx_ip (ip_address)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS password_resets (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            email       VARCHAR(100) NOT NULL,
            token       VARCHAR(64)  NOT NULL UNIQUE,
            expires_at  DATETIME     NOT NULL,
            used        TINYINT(1)   NOT NULL DEFAULT 0,
            created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_token (token),
            INDEX idx_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS deposits (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            user_id     INT          NOT NULL,
            amount      DECIMAL(12,2) NOT NULL,
            phone       VARCHAR(20)  NOT NULL,
            status      ENUM('pending','completed','failed') NOT NULL DEFAULT 'pending',
            mpesa_ref   VARCHAR(50)  DEFAULT NULL,
            created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_user (user_id),
            INDEX idx_status (status),
            INDEX idx_date (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS site_funds (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            admin_id    INT          NOT NULL,
            amount      DECIMAL(12,2) NOT NULL,
            note        VARCHAR(255) DEFAULT NULL,
            created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (admin_id) REFERENCES users(id),
            INDEX idx_date (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS page_visits (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            page        VARCHAR(50)  NOT NULL DEFAULT 'index',
            ip_address  VARCHAR(45)  NOT NULL,
            visited_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_page (page),
            INDEX idx_date (visited_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS game_rounds (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            user_id     INT          NOT NULL,
            bet_amount  DECIMAL(12,2) NOT NULL,
            multiplier  DECIMAL(8,2) NOT NULL DEFAULT 1.00,
            payout      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            result      ENUM('win','loss','crash') NOT NULL,
            played_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_user (user_id),
            INDEX idx_date (played_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        -- Withdrawal requests
        CREATE TABLE IF NOT EXISTS withdrawals (
            id            INT AUTO_INCREMENT PRIMARY KEY,
            user_id       INT           NOT NULL,
            amount        DECIMAL(12,2) NOT NULL,
            fee           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            net_amount    DECIMAL(12,2) NOT NULL,
            phone         VARCHAR(20)   NOT NULL,
            method        ENUM('mpesa','airtel') NOT NULL DEFAULT 'mpesa',
            status        ENUM('pending','completed','failed') NOT NULL DEFAULT 'pending',
            withdrawal_no INT           NOT NULL DEFAULT 1,
            mpesa_ref     VARCHAR(50)   DEFAULT NULL,
            created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_user (user_id),
            INDEX idx_status (status),
            INDEX idx_date (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        -- Game fund (fees collected from withdrawals)
        CREATE TABLE IF NOT EXISTS game_fund (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            source      ENUM('withdrawal_fee','admin_deposit','other') NOT NULL DEFAULT 'withdrawal_fee',
            user_id     INT          DEFAULT NULL,
            amount      DECIMAL(12,2) NOT NULL,
            note        VARCHAR(255) DEFAULT NULL,
            created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_date (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        -- Super admin withdrawal from game fund
        CREATE TABLE IF NOT EXISTS admin_withdrawals (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            admin_id    INT          NOT NULL,
            amount      DECIMAL(12,2) NOT NULL,
            phone       VARCHAR(20)  NOT NULL,
            method      ENUM('mpesa','airtel') NOT NULL DEFAULT 'mpesa',
            status      ENUM('pending','completed','failed') NOT NULL DEFAULT 'pending',
            mpesa_ref   VARCHAR(50)  DEFAULT NULL,
            note        VARCHAR(255) DEFAULT NULL,
            created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (admin_id) REFERENCES users(id),
            INDEX idx_date (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        -- 2. Create Pending Bets (The missing table with corrected types)
        CREATE TABLE IF NOT EXISTS pending_bets (
            id          INT(11) AUTO_INCREMENT PRIMARY KEY,
            user_id     INT(11) NOT NULL,
            round_id    INT(10) UNSIGNED NOT NULL,
            bet_amount  DECIMAL(12,2) NOT NULL,
            status      ENUM('pending','cashed','crashed') DEFAULT 'pending',
            created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY  uq_user_round (user_id, round_id),
            FOREIGN KEY (user_id)  REFERENCES users(id)              ON DELETE CASCADE,
            FOREIGN KEY (round_id) REFERENCES game_rounds_active(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
         
        -- Super admin settings (withdraw activation etc)
        CREATE TABLE IF NOT EXISTS admin_settings (
            setting_key   VARCHAR(50)  NOT NULL PRIMARY KEY,
            setting_value VARCHAR(255) NOT NULL DEFAULT '',
            updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        INSERT IGNORE INTO admin_settings (setting_key, setting_value) VALUES
            ('withdraw_enabled', '0'),
            ('withdraw_fee_pct', '10'),
            ('withdrawal_free_count', '2'),
            ('admin_withdraw_pct', '20');

        -- Insert default admin (password: Admin@1234)
        INSERT IGNORE INTO users (username, email, phone, password, role)
        VALUES ('admin', 'admin@aviator.com', '+254700000000',
                '\$2y\$12\$examplehashedpasswordXXXXXXXXXXXXXXXXXXXXXXXXXXXXX', 'admin');
    ");
}