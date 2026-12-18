<?php
declare(strict_types=1);

$root = realpath(__DIR__.'/../..');
if ($root === false) throw new RuntimeException('Repository root not found.');
$scanRoots = ['system', 'autorecharge', 'plugin'];
$patterns = [
    '/\bINSERT\s+(?:IGNORE\s+)?INTO\s+[`\"]?tbl_reseller_earnings\b/i',
    '/\bREPLACE\s+INTO\s+[`\"]?tbl_reseller_earnings\b/i',
    '/\bUPDATE\s+[`\"]?tbl_reseller_earnings\b/i',
    '/\bDELETE\s+FROM\s+[`\"]?tbl_reseller_earnings\b/i',
    '/ORM::for_table\s*\(\s*[\'\"]tbl_reseller_earnings[\'\"]\s*\)\s*->\s*(?:create|save|delete|set)/i',
];
$violations = [];
foreach ($scanRoots as $relative) {
    $directory = $root.'/'.$relative;
    if (!is_dir($directory)) continue;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') continue;
        $contents = file_get_contents($file->getPathname());
        if ($contents === false) continue;
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $contents)) {
                $violations[] = str_replace($root.'/', '', $file->getPathname());
                break;
            }
        }
    }
}
if ($violations) {
    $violations = array_values(array_unique($violations));
    throw new RuntimeException('Legacy reseller earnings writes detected in: '.implode(', ', $violations));
}
echo "PASS: no PHP write path to tbl_reseller_earnings found in system/autorecharge/plugin\n";
