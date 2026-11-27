<?php
require_once('includes/site.inc.php');
require_once('../radmin/automacusers.php');

/*
 * JSONP endpoint. The callback name is reflected into a JavaScript response,
 * so it must be restricted to a safe JavaScript identifier (optionally
 * dotted, e.g. "chilliJSON.reply" or jQuery's generated "jQuery123_456").
 * Anything else is rejected to prevent reflected XSS / content injection.
 */
$callback = isset($_GET['callback']) ? (string) $_GET['callback'] : '';

header('Content-Type: application/javascript; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (!\Grase\Validate::jsonpCallback($callback)) {
    http_response_code(400);
    echo '/* invalid callback */';
    exit;
}

echo $callback . '(' . automacuser(true) . ')';
