<?php

/* Copyright 2008 Timothy White */

/*  This file is part of GRASE Hotspot.

    http://grasehotspot.org/

    GRASE Hotspot is free software: you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation, either version 3 of the License, or
    (at your option) any later version.

    GRASE Hotspot is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with GRASE Hotspot.  If not, see <http://www.gnu.org/licenses/>.
*/
$PAGE = 'sessions';
require_once 'includes/pageaccess.inc.php';
require_once 'includes/session.inc.php';
require_once 'includes/misc_functions.inc.php';

if (isset($_POST['logout_mac'])) {
    // Logout a specific MAC address
    if (\Grase\Util::logoutChilliSession($_POST['logout_mac'])) {
        $templateEngine->successMessage(T_("Logged out: ") . Grase\Clean::text($_POST['logout_mac']));
    } else {
        $templateEngine->errorMessage(
            T_("Unable to find active session for: ") . Grase\Clean::text($_POST['logout_mac'])
        );
    }
}

if (isset($_GET['username'])) {
    $templateEngine->assign(
        "sessions",
        DatabaseFunctions::getInstance()->getRadiusUserSessionsDetails($_GET['username'])
    );
    $templateEngine->assign("username", htmlspecialchars((string) $_GET['username'], ENT_QUOTES, 'UTF-8'));
} elseif (isset($_GET['allsessions'])) {
    $sessions = DatabaseFunctions::getInstance()->getRadiusUserSessionsDetails();
    $totalRows = sizeof($sessions);
    $numPerPage = !empty($_GET['items']) ? max(1, min(1000, abs((int) $_GET['items']))) : 25;
    $page = !empty($_GET['page']) ? abs((int) $_GET['page']) : 0;

    $pages = floor($totalRows / $numPerPage);
    if ($page > $pages) {
        $page = $pages;
    }
    $currentStartItem = $page * $numPerPage;

    $displaySessions = array_slice($sessions, $currentStartItem, $numPerPage, true);
    $templateEngine->assign("sessions", $displaySessions);
    $templateEngine->assign("pages", $pages);
    $templateEngine->assign("perpage", $numPerPage);
    $templateEngine->assign("currentpage", $page);
} else {
    $templateEngine->assign("activesessions", DatabaseFunctions::getInstance()->getActiveRadiusSessionsDetails());
    if ($_GET['refresh']) {
        $refresh = clean_int($_GET['refresh']) * 60;
        if ($refresh < 60) {
            $refresh = 60;
        }
        $templateEngine->assign("autorefresh", $refresh);
    }
}

$templateEngine->assign('usercomments', DatabaseFunctions::getInstance()->getAllUsersComments());
$templateEngine->displayPage('sessions.tpl');

// TODO: Data usage over "forever"
