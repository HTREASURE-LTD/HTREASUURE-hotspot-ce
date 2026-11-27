<?php
/*
 * Standalone regression test for admin password hashing (no PEAR needed).
 * Run: php tests/security/AdminPasswordHashTest.php
 */

// Minimal stand-ins for the PEAR Auth / MDB2 classes the container extends.
define('AUTH_LOG_DEBUG', 7);
define('AUTH_LOG_INFO', 6);
define('AUTH_LOG_ERR', 3);
class PEAR { public static function isError($x) { return false; } }
class MDB2 { public static function isError($x) { return false; } }
class Auth_Container_MDB2
{
    public $store = array();           // username => stored hash
    public $options = array('cryptType' => 'grasehash');
    public function __construct($dsn) {}
    public function log($m, $l) {}
    public function fetchData($username, $password, $isChallengeResponse = false)
    {
        if (!isset($this->store[$username])) {
            return false;
        }
        return $this->verifyPassword(trim($password, "\r\n"), $this->store[$username], $this->options['cryptType']);
    }
    public function changePassword($username, $password)
    {
        $fn = $this->options['cryptType'];
        $this->store[$username] = $fn($password);
        return true;
    }
}

require __DIR__ . '/../../files/usr/share/grase/www/radmin/Auth/Container/MDB2_Salt.php';

$failures = 0;
function check($cond, $msg)
{
    global $failures;
    echo ($cond ? "PASS " : "FAIL ") . $msg . PHP_EOL;
    if (!$cond) {
        $failures++;
    }
}

$c = new Auth_Container_MDB2_Salt('dsn');

// New hashes are bcrypt and fit the varchar(60) column
$h = grasehash('s3cret!');
check(strlen($h) === 60 && strpos($h, '$2y$') === 0, 'grasehash() produces a 60-char bcrypt hash');
check($c->verifyPassword('s3cret!', $h, 'grasehash'), 'bcrypt hash verifies');
check(!$c->verifyPassword('wrong', $h, 'grasehash'), 'bcrypt rejects wrong password');

// Legacy sha1salt hash is accepted and upgraded on login
$legacy = sha1salt('hotspot');
check(strlen($legacy) === 49, 'legacy sha1salt hash is 49 chars');
$c->store['admin'] = $legacy;
check($c->fetchData('admin', 'hotspot') === true, 'legacy hash logs in');
check(strpos($c->store['admin'], '$2y$') === 0, 'legacy hash upgraded to bcrypt after login');
check($c->fetchData('admin', 'hotspot') === true, 'upgraded hash still logs in');
check($c->fetchData('admin', 'nope') === false, 'upgraded hash rejects wrong password');

// Wrong password against a legacy hash does NOT trigger an upgrade
$c->store['bob'] = sha1salt('pw');
$before = $c->store['bob'];
check($c->fetchData('bob', 'bad') === false && $c->store['bob'] === $before, 'failed login leaves legacy hash untouched');

// Weak algorithms are no longer accepted
check(!$c->verifyPassword('x', md5('x'), 'md5'), 'md5 cryptType rejected');
check(!$c->verifyPassword('x', 'x', 'strrev'), 'arbitrary function cryptType rejected');

echo $failures === 0 ? "ALL PASSED\n" : "$failures FAILED\n";
exit($failures === 0 ? 0 : 1);
