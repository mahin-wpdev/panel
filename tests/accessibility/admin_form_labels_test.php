<?php
declare(strict_types=1);
$header = file_get_contents(__DIR__ . '/../../ui/ui/admin/header.tpl');
$checks = [
    'Visible form labels are programmatically associated with their single control' => strpos($header, 'labels[0].htmlFor = control.id') !== false,
    'Unlabeled controls receive a useful accessible name fallback' => strpos($header, "control.setAttribute('aria-label', fallbackName)") !== false,
    'Reseller selector receives a meaningful accessible label' => strpos($header, "fallbackName === 'reseller_id' ? 'Reseller'") !== false,
    'Icon-only global search button receives an accessible name' => strpos($header, "setAttribute('aria-label', 'Open search')") !== false,
];
$failed = false;
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    $failed = $failed || !$passed;
}
exit($failed ? 1 : 0);
