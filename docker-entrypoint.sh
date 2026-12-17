#!/bin/sh
set -e
PORT="${PORT:-10000}"
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:.*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# 从环境变量生成 config.local.php（根目录 + chat/ 两处），密钥不进镜像、不进仓库。
php -r '
$names = array_values(array_filter(array_map("trim", explode(",", getenv("CHAT_MUSE_NAMES") ?: "助手"))));
$cfg = array(
  "db_host" => getenv("CHAT_DB_HOST") ?: "localhost",
  "db_port" => (int)(getenv("CHAT_DB_PORT") ?: 3306),
  "db_ssl" => getenv("CHAT_DB_SSL") === "1",
  "db_name" => getenv("CHAT_DB_NAME") ?: "groupchat",
  "db_user" => getenv("CHAT_DB_USER") ?: "",
  "db_pass" => getenv("CHAT_DB_PASS") ?: "",
  "db_charset" => "utf8mb4",
  "muse_token" => getenv("CHAT_MUSE_TOKEN") ?: "",
  "site_name" => "群聊",
  "session_name" => "CHAT_SESSID",
  "muse_names" => $names,
);
$content = "<?php\nreturn " . var_export($cfg, true) . ";\n";
file_put_contents("/var/www/html/config.local.php", $content);
file_put_contents("/var/www/html/chat/config.local.php", $content);
'
chown www-data:www-data /var/www/html/config.local.php /var/www/html/chat/config.local.php
chmod 640 /var/www/html/config.local.php /var/www/html/chat/config.local.php

exec "$@"
