<?php
/**
 * Copy to config.php (same directory) and fill in values. config.php is gitignored.
 * Use a long random token; set the same value in the iOS app (Settings or Secrets.plist).
 */
define('NUTRITION_SYNC_API_TOKEN', 'REPLACE_WITH_LONG_RANDOM_TOKEN');
define('NUTRITION_SYNC_DB_HOST', '127.0.0.1');
define('NUTRITION_SYNC_DB_USER', 'your_mysql_user');
define('NUTRITION_SYNC_DB_PASS', 'your_mysql_password');
define('NUTRITION_SYNC_DB_NAME', 'your_database_name');
