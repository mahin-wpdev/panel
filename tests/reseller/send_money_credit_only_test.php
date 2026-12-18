<?php
declare(strict_types=1);
require_once __DIR__.'/../../system/autoload/ResellerCustomerWallet.php';
try {
    ResellerCustomerWallet::adjust(1,1,'debit','10.00',str_repeat('a',32),1);
    throw new RuntimeException('Send Money unexpectedly accepted a debit operation.');
} catch (InvalidArgumentException $expected) {
    echo "PASS: Send Money rejects customer-wallet debit\n";
}
try {
    ResellerCustomerWallet::adjust(1,1,'package','10.00',str_repeat('a',32),1);
    throw new RuntimeException('Send Money unexpectedly accepted a package operation.');
} catch (InvalidArgumentException $expected) {
    echo "PASS: Send Money rejects non-wallet operations\n";
}
try {
    ResellerCustomerWallet::adjust(1,1,'credit','0.00',str_repeat('a',32),1);
    throw new RuntimeException('Send Money unexpectedly accepted zero amount.');
} catch (InvalidArgumentException $expected) {
    echo "PASS: Send Money rejects zero amount\n";
}
echo "PASS: Send Money credit-only edge cases\n";
