<?php

require_once('includes/site.inc.php');

load_templates(array('loginhelptext', 'belowloginhtml', 'termsandconditions', 'aboveloginhtml'));

if (isset($_GET['disablejs'])) {
    // Set cookie
    setcookie('grasenojs', 'javascriptdisabled', time() + 60 * 60 * 24 * 30);
    // Redirect via header to reload page?
    header("Location: http://$lanIP:3990/prelogin");
    exit;
}

if (isset($_GET['enablejs'])) {
    // Set cookie
    setcookie('grasenojs', '', time() - 60 * 60 * 24 * 30);
    // Redirect via header to reload page?
    header("Location: http://$lanIP:3990/prelogin");
    exit;
}

$res = isset($_GET['res']) ? (string) $_GET['res'] : null;
$userurl = isset($_GET['userurl']) ? (string) $_GET['userurl'] : '';
$challenge = isset($_GET['challenge']) ? (string) $_GET['challenge'] : '';

if ($userurl == 'http://logout/') {
    $userurl = '';
}
if ($userurl == 'http://1.0.0.0/') {
    $userurl = '';
}
// Only plain http(s) URLs may be offered as a "continue" link. This blocks
// javascript:, data: and other scheme-based injection via the userurl
// parameter (templates additionally HTML-escape the value).
if ($userurl !== '' && !\Grase\Validate::continueUrl($userurl)) {
    $userurl = '';
}
// The CHAP challenge is a hex string issued by CoovaChilli.
if (!\Grase\Validate::chapChallenge($challenge)) {
    $challenge = '';
}

if ($Settings->getSetting('disablejavascript') == 'TRUE') {
    $nojs = true;
    $smarty->assign("nojs", true);
    $smarty->assign("js", false);
    $smarty->assign("jsdisabled", true);
} elseif (isset($_COOKIE['grasenojs']) && $_COOKIE['grasenojs'] == 'javascriptdisabled') {
    $nojs = true;
    $smarty->assign("nojs", true);
    $smarty->assign("js", false);
} else {
    $nojs = false;
    $smarty->assign("nojs", false);
    $smarty->assign("js", true);
}

$smarty->assign("user_url", $userurl);
$smarty->assign("challenge", $challenge);
$smarty->assign("RealHostname", trim(file_get_contents('/etc/hostname')));
if ($Settings->getSetting('autocreategroup')) {
    $smarty->assign('automac', true);
}

/*
 * We need uamip and uamport to pass to jqchilli.js
 */
$uamIP = (empty($_GET['uamip']) || !filter_var($_GET['uamip'], FILTER_VALIDATE_IP))
    ? $lanIP
    : $_GET['uamip'];
$uamPort = filter_var(
    isset($_GET['uamport']) ? $_GET['uamport'] : null,
    FILTER_VALIDATE_INT,
    array('options' => array('min_range' => 1, 'max_range' => 65535))
);
if ($uamPort === false) {
    $uamPort = 3990;
}
$smarty->assign(
    'uamquery',
    http_build_query([
        'uamip' => $uamIP,
        'uamport' => $uamPort,
    ])
);

/* Important parts of uamopts
    * challenge
    * userurl
    * res
    
*/


// NB: This won't work when the local server isn't the coova-chilli device
if (!isset($_GET['res'])) {
    // Redirect to prelogin
    header("Location: http://$lanIP:3990/prelogin");
    exit;
}

// Already been through prelogin
require_once '../radmin/automacusers.php';
if (@$_GET['automac']) {
    /* TODO only if this is enabled? (Although the function will do that
     * anyway) so maybe only show the link if this is enabled?
     * TODO need to ensure we have a challenge otherwise we need a fresh one,
     *  maybe if we AJAX the call so we always have a challenge?
     */
    automacuser();
    exit;
}

switch ($res) {
    case 'already':
        //if ($userurl) header("Location: $userurl");
        // Fall through to welcome page?
        if ($nojs) {
            $smarty->display('loggedin.tpl');
            exit;
        }
        break;

    case 'failed':
        // Login failed? Show error and display login again
        $reply = array("Login Failed");
        if (!empty($_GET['reply'])) {
            // Reply-Message comes via the URL, so treat it as untrusted text.
            $reply = array(htmlspecialchars((string) $_GET['reply'], ENT_QUOTES, 'UTF-8'));
        }
        $smarty->assign("error", $reply);
        //break; // Fall through?

    case 'notyet':
    case 'logoff':
        // Display login
        setup_login_form();
        break;

    case 'success':
        //Logged in. Try popup and redirect to userurl
        // If this is an automac login (check UID vs MAC) then we skip the
        // normal success and go back to portal which should work better as
        // it's not a nojs login
        if (isset($_GET['uid'], $_GET['mac']) && $_GET['uid'] == mactoautousername($_GET['mac'])) {
            break;
        }

        load_templates(array('loggedinnojshtml'));
        $smarty->display('loggedin.tpl');
        exit;
        break;

}


function setup_login_form()
{
    global $smarty;
    $smarty->display('portal.tpl');
    exit;
}

$smarty->display('portal.tpl');
