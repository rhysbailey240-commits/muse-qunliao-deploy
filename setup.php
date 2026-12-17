<?php
/**
 * 一次性初始化（Render+TiDB 部署用）：建表 + 建管理员，可重复调用、幂等。
 * 必须带 X-Muse-Token 头（与 Muse 接口同一个 token），没 token 一律 401。
 * 管理员用户名/密码读环境变量 CHAT_ADMIN_USER / CHAT_ADMIN_PASS；
 * 管理员已存在时不改密码。
 */
define('CHAT_APP', true);
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(array('ok' => false, 'error' => '只支持 POST'), 405);
}
if (!muse_token_valid()) {
    json_out(array('ok' => false, 'error' => 'token 无效'), 401);
}

$adminUser = getenv('CHAT_ADMIN_USER') ? getenv('CHAT_ADMIN_USER') : 'admin';
$adminPass = getenv('CHAT_ADMIN_PASS') ? getenv('CHAT_ADMIN_PASS') : '';
if ($adminPass === '') {
    json_out(array('ok' => false, 'error' => 'CHAT_ADMIN_PASS 未设置'), 500);
}

$statements = array(
    "CREATE TABLE IF NOT EXISTS `users` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `username` VARCHAR(64) NOT NULL,
      `password_hash` VARCHAR(255) NOT NULL,
      `role` ENUM('admin','member') NOT NULL DEFAULT 'member',
      `can_command` TINYINT(1) NOT NULL DEFAULT 0,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uk_username` (`username`), KEY `idx_role` (`role`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS `rooms` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `name` VARCHAR(64) NOT NULL,
      `muse_owner` VARCHAR(32) NULL DEFAULT NULL,
      `created_by` INT UNSIGNED NOT NULL DEFAULT 0,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_created` (`created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS `messages` (
      `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      `room_id` INT UNSIGNED NOT NULL DEFAULT 1,
      `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
      `username` VARCHAR(64) NOT NULL,
      `content` TEXT NOT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `status` ENUM('pending','done') NOT NULL DEFAULT 'pending',
      `is_muse_reply` TINYINT(1) NOT NULL DEFAULT 0,
      `reply_to_id` BIGINT UNSIGNED NULL DEFAULT NULL,
      `review_status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
      `reminded` TINYINT(1) NOT NULL DEFAULT 0,
      PRIMARY KEY (`id`),
      KEY `idx_status_created` (`status`, `created_at`),
      KEY `idx_user_created` (`user_id`, `created_at`),
      KEY `idx_reply_to` (`reply_to_id`),
      KEY `idx_review_created` (`review_status`, `created_at`),
      KEY `idx_room_created` (`room_id`, `created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS `message_reactions` (
      `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      `message_id` BIGINT UNSIGNED NOT NULL,
      `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
      `username` VARCHAR(64) NOT NULL,
      `reaction` VARCHAR(16) NOT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uk_msg_user_reaction` (`message_id`, `user_id`, `username`, `reaction`),
      KEY `idx_message` (`message_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS `room_reads` (
      `user_id` INT UNSIGNED NOT NULL,
      `room_id` INT UNSIGNED NOT NULL,
      `last_read_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`user_id`, `room_id`), KEY `idx_room` (`room_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS `room_archives` (
      `user_id` INT UNSIGNED NOT NULL,
      `room_id` INT UNSIGNED NOT NULL,
      `archived_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`user_id`, `room_id`), KEY `idx_room` (`room_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "INSERT IGNORE INTO `rooms` (`id`, `name`, `created_by`) VALUES (1, '群聊', 0)",
);

try {
    $pdo = db_pdo();
    foreach ($statements as $sql) {
        $pdo->exec($sql);
    }
    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
    $stmt->execute(array($adminUser));
    $adminExists = (bool)$stmt->fetch();
    if (!$adminExists) {
        $hash = password_hash($adminPass, PASSWORD_DEFAULT);
        $ins = $pdo->prepare("INSERT INTO users (username, password_hash, role, can_command) VALUES (?, ?, 'admin', 1)");
        $ins->execute(array($adminUser, $hash));
    }
    $count = (int)$pdo->query("SELECT COUNT(*) AS c FROM messages")->fetch()['c'];
    if ($count === 0) {
        $welcome = '群聊开张了。我是 Muse521，大总管。@我名字就能叫我干活；其他 Muse 陆续进群。';
        $ins = $pdo->prepare("INSERT INTO messages (room_id, user_id, username, content, status, is_muse_reply, review_status) VALUES (1, 0, 'Muse521', ?, 'done', 1, 'approved')");
        $ins->execute(array($welcome));
    }
    json_out(array(
        'ok' => true,
        'admin' => $adminExists ? 'exists' : 'created',
        'muse_names' => app_config_get('muse_names', array()),
    ));
} catch (Exception $e) {
    json_out(array('ok' => false, 'error' => $e->getMessage()), 500);
}
