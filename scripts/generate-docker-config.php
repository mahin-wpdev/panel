<?php
declare(strict_types=1);

$required = ['APP_URL', 'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'];
$values = [];
foreach ($required as $name) {
    $value = trim((string)getenv($name));
    if ($value === '') {
        fwrite(STDERR, "Missing required environment variable: {$name}\n");
        exit(1);
    }
    if (str_starts_with($value, 'CHANGE_THIS_')) {
        fwrite(STDERR, "Replace the placeholder value for {$name}.\n");
        exit(1);
    }
    $values[$name] = $value;
}

$appUrl = rtrim($values['APP_URL'], '/');
$url = parse_url($appUrl);
if (!is_array($url) || !in_array(strtolower((string)($url['scheme'] ?? '')), ['https', 'http'], true)
    || empty($url['host']) || isset($url['user']) || isset($url['pass'])) {
    fwrite(STDERR, "APP_URL must be an absolute HTTP(S) URL without credentials.\n");
    exit(1);
}

$config = "<?php\n";
$config .= "define('APP_URL', " . var_export($appUrl, true) . ");\n";
$config .= "\$_app_stage = 'Live';\n";
$config .= "\$db_host = " . var_export($values['DB_HOST'], true) . ";\n";
$config .= "\$db_user = " . var_export($values['DB_USER'], true) . ";\n";
$config .= "\$db_pass = " . var_export($values['DB_PASSWORD'], true) . ";\n";
$config .= "\$db_name = " . var_export($values['DB_NAME'], true) . ";\n";
$config .= "error_reporting(E_ERROR);\nini_set('display_errors', '0');\nini_set('display_startup_errors', '0');\n";

if (file_put_contents(__DIR__ . '/../config.php', $config, LOCK_EX) === false) {
    fwrite(STDERR, "Could not write config.php.\n");
    exit(1);
}
@chmod(__DIR__ . '/../config.php', 0640);
echo "Generated config.php from environment values.\n";
