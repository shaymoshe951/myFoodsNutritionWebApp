<?php
/**
 * Copy to config.php (same directory) and fill in values. config.php is gitignored.
 * Use double quotes for values (as below) so passwords with a single quote (') work.
 * If a value contains double quotes, escape them: \" inside the string.
 */
define('NUTRITION_SYNC_API_TOKEN', "REPLACE_WITH_LONG_RANDOM_TOKEN");
define('NUTRITION_SYNC_DB_HOST', "127.0.0.1");
define('NUTRITION_SYNC_DB_USER', "your_mysql_user");
define('NUTRITION_SYNC_DB_PASS', "your_mysql_password");
define('NUTRITION_SYNC_DB_NAME', "your_database_name");

// Do not add anything after the last define — a lone line containing just '); causes a parse error on the next line.
