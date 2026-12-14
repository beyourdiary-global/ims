<?php
/**
 * TEMPORARY DIAGNOSTIC — delete this file from the server as soon as the
 * session problem is understood. It prints session state and cache folder
 * permissions and changes nothing.
 *
 * Open it while logged in:  https://cms.beyourdiary.com/session_diag.php
 */

header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/init.php';

function diagLine($label, $value)
{
    echo str_pad($label, 34) . ': ' . $value . "\n";
}

function diagBool($value)
{
    return $value ? 'yes' : 'NO';
}

echo "=== session ===\n";
diagLine('session_status', (string) session_status());
diagLine('PHP_SESSION_ACTIVE=2', session_status() === PHP_SESSION_ACTIVE ? 'active' : 'NOT ACTIVE');
diagLine('session_id', session_id());
diagLine('session_name', session_name());
diagLine('session_save_path', (string) ini_get('session.save_path'));
diagLine('save_path is_dir', diagBool(is_dir((string) ini_get('session.save_path'))));
diagLine('save_path is_writable', diagBool(is_writable((string) ini_get('session.save_path'))));
diagLine('session file exists', diagBool(session_id() !== '' && is_file((string) ini_get('session.save_path') . '/sess_' . session_id())));
diagLine('gc_maxlifetime', (string) ini_get('session.gc_maxlifetime'));
diagLine('gc_probability/divisor', ini_get('session.gc_probability') . '/' . ini_get('session.gc_divisor'));
diagLine('cookie_lifetime', (string) ini_get('session.cookie_lifetime'));
diagLine('cookie_secure', (string) ini_get('session.cookie_secure'));
diagLine('cookie_samesite', (string) ini_get('session.cookie_samesite'));

echo "\n=== who am I ===\n";
diagLine('userid', isset($_SESSION['userid']) ? (string) $_SESSION['userid'] : '(missing)');
diagLine('user_name', isset($_SESSION['user_name']) ? (string) $_SESSION['user_name'] : '(missing)');
diagLine('user_group', isset($_SESSION['user_group']) ? (string) $_SESSION['user_group'] : '(missing)');

echo "\n=== csrf ===\n";
diagLine('csrf_token', isset($_SESSION['csrf_token']) ? substr((string) $_SESSION['csrf_token'], 0, 12) . '...' : '(missing)');
diagLine('csrf_token length', isset($_SESSION['csrf_token']) ? (string) strlen((string) $_SESSION['csrf_token']) : '0');
diagLine('customer_follow_up_csrf matches', diagBool(
    isset($_SESSION['customer_follow_up_csrf'], $_SESSION['csrf_token'])
    && $_SESSION['customer_follow_up_csrf'] === $_SESSION['csrf_token']
));
$csrfKeys = array();
foreach (array_keys($_SESSION) as $sessionKey) {
    if (stripos((string) $sessionKey, 'csrf') !== false) {
        $csrfKeys[] = $sessionKey;
    }
}
diagLine('csrf keys in session', (string) count($csrfKeys));
diagLine('csrf key names', implode(', ', $csrfKeys));

echo "\n=== session key count ===\n";
diagLine('total session keys', (string) count($_SESSION));

echo "\n=== runtime cache folder ===\n";
$cacheDir = __DIR__ . DIRECTORY_SEPARATOR . 'cache';
diagLine('cache dir', $cacheDir);
diagLine('cache dir exists', diagBool(is_dir($cacheDir)));
diagLine('cache dir writable', diagBool(is_writable($cacheDir)));
diagLine('label snapshot exists', diagBool(is_file($cacheDir . '/customer_label_assignment_dataset.json')));
if (is_file($cacheDir . '/customer_label_assignment_dataset.json')) {
    $payload = json_decode((string) @file_get_contents($cacheDir . '/customer_label_assignment_dataset.json'), true);
    $expiresAt = is_array($payload) && isset($payload['expires_at']) ? (int) $payload['expires_at'] : 0;
    diagLine('label snapshot expires_at', $expiresAt > 0 ? date('Y-m-d H:i:s', $expiresAt) . ($expiresAt > time() ? ' (valid)' : ' (stale)') : '(unreadable)');
}
$listDir = $cacheDir . '/shopee_customer_record_list';
diagLine('list cache dir exists', diagBool(is_dir($listDir)));
if (is_dir($listDir)) {
    $listFiles = glob($listDir . '/*.json');
    diagLine('list cache files', $listFiles === false ? 'glob failed' : (string) count($listFiles));
}

echo "\n=== app_sessions folder ===\n";
$sessionDir = __DIR__ . '/app_sessions';
diagLine('app_sessions exists', diagBool(is_dir($sessionDir)));
diagLine('app_sessions writable', diagBool(is_writable($sessionDir)));
diagLine('app_sessions perms', is_dir($sessionDir) ? substr(sprintf('%o', fileperms($sessionDir)), -4) : '-');

echo "\n=== upload / attachment writable (sanity) ===\n";
diagLine('attachment dir writable', diagBool(is_dir(__DIR__ . '/attachment') && is_writable(__DIR__ . '/attachment')));

echo "\n=== request ===\n";
diagLine('HTTP_HOST', isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '');
diagLine('SITEURL', defined('SITEURL') ? SITEURL : '');
diagLine('PHP version', PHP_VERSION);
diagLine('cookie header has PHPSESSID', isset($_COOKIE[session_name()]) ? 'yes' : 'NO');
