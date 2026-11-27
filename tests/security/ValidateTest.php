<?php
/* Run: php tests/security/ValidateTest.php */
require __DIR__ . '/../../files/usr/share/grase/src/Grase/Validate.php';
use Grase\Validate;

$failures = 0;
function check($cond, $msg)
{
    global $failures;
    echo ($cond ? "PASS " : "FAIL ") . $msg . PHP_EOL;
    $failures += $cond ? 0 : 1;
}

// JSONP callback (automac.php)
foreach (array('chilliJSON.reply', 'jQuery1124012_1690000000000', 'cb', '$_x.y') as $ok) {
    check(Validate::jsonpCallback($ok), "callback accepted: $ok");
}
foreach (array('', 'alert(1)//', '<script>', 'a;b', 'x.y.z.w.v', '1abc', "cb\n", 'a b', str_repeat('a', 65)) as $bad) {
    check(!Validate::jsonpCallback($bad), 'callback rejected: ' . json_encode($bad));
}
check(!Validate::jsonpCallback(array('x')), 'callback rejected: array');

// Continue URL (hotspot.php userurl)
foreach (array('http://example.com/', 'https://example.com/a?b=c&d=e') as $ok) {
    check(Validate::continueUrl($ok), "url accepted: $ok");
}
foreach (array('javascript:alert(1)', 'JaVaScRiPt:alert(1)', 'data:text/html,<b>', 'http://x"><script>', 'http://a b', '//evil.com', '') as $bad) {
    check(!Validate::continueUrl($bad), 'url rejected: ' . json_encode($bad));
}

// CHAP challenge
check(Validate::chapChallenge('a1b2c3d4e5f60718293a4b5c6d7e8f90'), 'challenge accepted: hex');
check(Validate::chapChallenge(''), 'challenge accepted: empty');
check(!Validate::chapChallenge('"><script>'), 'challenge rejected: markup');

// Admin username
check(Validate::adminUsername('admin.user-1@site'), 'admin username accepted');
check(!Validate::adminUsername('<img src=x onerror=alert(1)>'), 'admin username rejected: markup');
check(!Validate::adminUsername(''), 'admin username rejected: empty');

echo $failures === 0 ? "ALL PASSED\n" : "$failures FAILED\n";
exit($failures === 0 ? 0 : 1);
