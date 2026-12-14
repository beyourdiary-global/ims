<?php
/**
 * TEMPORARY — delete after use.
 * Renders the real CSRF value that the forms on a page would embed, so a
 * scripted client can compare it against what the session holds at POST time.
 */
header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
require_once __DIR__ . '/init.php';

echo 'session_id=' . session_id() . "\n";
echo 'csrf_token=' . (isset($_SESSION['csrf_token']) ? $_SESSION['csrf_token'] : '(missing)') . "\n";
echo 'customer_follow_up_csrf=' . (isset($_SESSION['customer_follow_up_csrf']) ? $_SESSION['customer_follow_up_csrf'] : '(missing)') . "\n";
echo 'campaign_form_csrf_token=' . (isset($_SESSION['campaign_form_csrf_token']) ? $_SESSION['campaign_form_csrf_token'] : '(missing)') . "\n";
echo 'userid=' . (isset($_SESSION['userid']) ? $_SESSION['userid'] : '(missing)') . "\n";
