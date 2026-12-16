<?php
// Single source for the current session CSRF token.
// POST-only and authenticated: the session is resumed through init.php, and the
// token is only handed back to a signed-in user for their own session.

require_once __DIR__ . '/init.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(array('ok' => 0, 'message' => 'Method not allowed.'));
    exit;
}

if (empty($_SESSION['userid'])) {
    http_response_code(401);
    echo json_encode(array('ok' => 0, 'code' => 'CSRF_UNAUTHENTICATED', 'message' => 'Not signed in.'));
    exit;
}

echo json_encode(array(
    'ok' => 1,
    'csrf_token' => cmsGetCsrfToken(),
    'user_id' => (int) $_SESSION['userid'],
));
