<?php
require_once __DIR__ . '/../classes/bootstrap.php';
try {
    new CashierAccessToken("kasir");
} catch (Error $e) {
    echo "1) " . $e->getMessage() . "<br>";
}
try {
    CashierAccessToken::issueForCashier("admin");
} catch (RuntimeException $e) {
    echo "2) " . $e->getMessage() . "<br>";
}
$token = CashierAccessToken::issueForCashier("kasir");
$auditor = new OrderAuditor($orders);
echo "3) Baris audit: " . count($auditor->audit($token));

