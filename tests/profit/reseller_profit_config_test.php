<?php
declare(strict_types=1);

$source = file_get_contents(__DIR__.'/../../system/autoload/ResellerProfit.php');
$migration = file_get_contents(__DIR__.'/../../database/migrations/2026101301_profit_events.sql');
if ($source === false || $migration === false) throw new RuntimeException('Unable to read reseller profit source or migration.');
if (strpos($migration, 'UNIQUE KEY uq_profit_event_recharge (recharge_id)') === false) {
    throw new RuntimeException('Canonical profit events must enforce one event per recharge.');
}

function extractMethodBody(string $source, string $method): string
{
    $tokens = token_get_all($source);
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) continue;
        $name = '';
        for ($j = $i + 1; $j < $count; $j++) {
            if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) { $name = $tokens[$j][1]; break; }
            if ($tokens[$j] === '(') break;
        }
        if ($name !== $method) continue;
        $depth = 0; $body = ''; $started = false;
        for ($j = $i; $j < $count; $j++) {
            $token = $tokens[$j];
            $text = is_array($token) ? $token[1] : $token;
            if ($text === '{') { $depth++; $started = true; }
            if ($started) $body .= $text;
            if ($text === '}') { $depth--; if ($started && $depth === 0) return $body; }
        }
    }
    throw new RuntimeException('Method not found: '.$method);
}

$record = extractMethodBody($source, 'record');
$branchStart = strpos($record, 'if ($resellerId > 0) {');
if ($branchStart === false) throw new RuntimeException('Reseller-owned recharge branch is missing.');
$depth = 0; $branch = ''; $started = false;
for ($i = $branchStart; $i < strlen($record); $i++) {
    $char = $record[$i];
    if ($char === '{') { $depth++; $started = true; }
    if ($started) $branch .= $char;
    if ($char === '}') { $depth--; if ($started && $depth === 0) break; }
}
$insertCount = preg_match_all('/INSERT INTO tbl_profit_events/i', $branch);
$zeroShareValues = '$amount, $amount, 0, \'direct\', 0, 0, 0, 0,';
if ($insertCount !== 1
    || strpos($branch, 'return true;') === false
    || strpos($branch, $zeroShareValues) === false
    || strpos($record, 'calculateSplit(') !== false
    || strpos($record, 'resolvePackageConfig(') !== false
    || strpos($record, 'tbl_reseller_earnings') !== false) {
    throw new RuntimeException('A reseller-owned recharge must create one zero-share canonical profit event and no legacy earning.');
}

if (strpos($source, '@deprecated Legacy commission helper') === false
    || strpos($source, '@deprecated Legacy helper retained') === false) {
    throw new RuntimeException('Unused commission split helpers must remain explicitly marked legacy.');
}

echo "PASS: reseller recharge uses canonical zero-share event; legacy commission helpers are unreachable from record()\n";
