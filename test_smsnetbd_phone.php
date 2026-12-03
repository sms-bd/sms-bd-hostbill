<?php
// Run with: php -n test_smsnetbd_phone.php (curl is stubbed; no network calls).
if (function_exists('curl_init')) {
    fwrite(STDERR, "Run this test with php -n so curl is disabled.\n");
    exit(1);
}
foreach (['CURLOPT_URL', 'CURLOPT_RETURNTRANSFER', 'CURLOPT_POSTFIELDS', 'CURLOPT_TIMEOUT'] as $i => $name) define($name, $i);
class NotificationModule { public function addError($message) {} }
class HBLoader {
    public static $person;
    public static function LoadModel($name) { return new self; }
    public function getClient($id) { return self::$person; }
    public function getAdminDetails($id) { return self::$person; }
}
function hbm_log_system($message, $module) {}
if (!function_exists('curl_init')) {
    function curl_init() { return true; }
    function curl_setopt($ch, $option, $value) { if ($option === CURLOPT_POSTFIELDS) $GLOBALS['sent'][] = $value['to']; }
    function curl_exec($ch) { return '{"error":0}'; }
    function curl_error($ch) { return ''; }
    function curl_close($ch) {}
}
require __DIR__ . '/class.smsnetbd_sms.php';
class PhoneTestModule extends smsnetbd_sms {
    public function __construct() { $this->configuration['API Key']['value'] = 'test'; }
}
function check($condition, $message) { if (!$condition) { fwrite(STDERR, $message . "\n"); exit(1); } }
$m = new PhoneTestModule;
$GLOBALS['sent'] = [];
foreach (['01312345678', '+880 1412345678', '880-1512345678', '01612345678', '01712345678', '01812345678', '01912345678'] as $number) {
    check($m->notify($number, 'test', []), "Valid number rejected: $number");
}
check($GLOBALS['sent'] === ['8801312345678', '8801412345678', '8801512345678', '8801612345678', '8801712345678', '8801812345678', '8801912345678'], 'Normalization failed');
foreach (['01212345678', '01112345678', '0131234567', '013123456789', '01312345678 ext 2', '0013012345678', '+01312345678', ''] as $number) {
    check(!$m->sendClientSMS($number, '', 'test'), "Invalid number accepted: $number");
}
check(count($GLOBALS['sent']) === 7, 'Invalid number reached curl');
HBLoader::$person = ['mobilephone' => '01712345678', 'phonenumber' => '01812345678'];
check($m->notifyClient(1, '', 'test') && end($GLOBALS['sent']) === '8801712345678', 'Client mobile not preferred');
HBLoader::$person['mobilephone'] = '  ';
check($m->notifyClient(1, '', 'test') && end($GLOBALS['sent']) === '8801812345678', 'Client fallback failed');
check($m->getClientAddress(HBLoader::$person) === '01812345678', 'Normal dispatch fallback failed');
check(!$m->notifyAdmin(1, '', 'test'), 'Empty admin mobile must not use client fallback');
HBLoader::$person['mobilephone'] = 'invalid';
$count = count($GLOBALS['sent']);
check(!$m->notifyClient(1, '', 'test') && !$m->notifyAdmin(1, '', 'test') && count($GLOBALS['sent']) === $count, 'Invalid mobile must not fall back');
echo "Phone tests passed; no SMS sent.\n";
