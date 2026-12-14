<?php
/**
 * Plugin Name: WUHA Subscribe
 * Description: WUHA Newsletter: sign-up endpoint for the static wuha.world site with bot protection, own lists and subscribers, double opt-in, newsletters over SMTP with open and click statistics. Can still hand sign-ups to MailPoet.
 * Version: 2.0.0
 * Author: WUHA
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

const WUHA_SUB_ORIGINS = ['https://www.wuha.world', 'https://wuha.world'];
const WUHA_SUB_LIMIT = 3;          // sign-ups per IP …
const WUHA_SUB_WINDOW = HOUR_IN_SECONDS; // … per hour
const WUHA_SUB_DAY_CAP = 40;       // sign-ups per day, all visitors together
const WUHA_POW_MAX = 60000;        // proof-of-work difficulty (ALTCHA style)
const WUHA_POW_TTL = 1200;         // challenge valid for 20 minutes
const WUHA_POW_MIN_AGE = 3;        // seconds between page load and sign-up
if (!defined('WUHA_CONFIRMED_URL')) {
    define('WUHA_CONFIRMED_URL', 'https://www.wuha.world/confirmed/');
}

require_once __DIR__ . '/inc/nl-core.php';
if (is_admin()) {
    require_once __DIR__ . '/inc/nl-admin.php';
}
register_activation_hook(__FILE__, 'wuha_nl_install');

// admin-ajax.php is used instead of the REST API, which "Disable REST API" blocks for visitors
add_action('wp_ajax_nopriv_wuha_subscribe', 'wuha_sub_ajax');
add_action('wp_ajax_wuha_subscribe', 'wuha_sub_ajax');
add_action('wp_ajax_nopriv_wuha_challenge', 'wuha_pow_ajax');
add_action('wp_ajax_wuha_challenge', 'wuha_pow_ajax');

function wuha_sub_cors()
{
    $origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
    if (in_array($origin, WUHA_SUB_ORIGINS, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    }
    return $origin;
}

function wuha_pow_key()
{
    return hash('sha256', 'wuha-pow|' . wp_salt('auth'));
}

// Proof-of-work challenge: the browser must find $n with sha256(salt . n) === challenge
function wuha_pow_ajax()
{
    wuha_sub_cors();
    nocache_headers();
    $salt = bin2hex(random_bytes(12)) . '?t=' . time();
    $n = random_int(0, WUHA_POW_MAX);
    $challenge = hash('sha256', $salt . $n);
    wp_send_json([
        'algorithm' => 'SHA-256',
        'challenge' => $challenge,
        'maxnumber' => WUHA_POW_MAX,
        'salt' => $salt,
        'signature' => hash_hmac('sha256', $challenge, wuha_pow_key()),
    ]);
}

function wuha_pow_verify($payload)
{
    $p = json_decode(base64_decode((string) $payload, true) ?: '', true);
    if (!is_array($p) || !isset($p['challenge'], $p['salt'], $p['number'], $p['signature'])) {
        return 'missing';
    }
    $challenge = (string) $p['challenge'];
    $salt = (string) $p['salt'];
    if (!hash_equals(hash_hmac('sha256', $challenge, wuha_pow_key()), (string) $p['signature'])) {
        return 'signature';
    }
    if (!hash_equals($challenge, hash('sha256', $salt . (int) $p['number']))) {
        return 'solution';
    }
    if (!preg_match('/\?t=(\d+)$/', $salt, $m)) {
        return 'salt';
    }
    $age = time() - (int) $m[1];
    if ($age < WUHA_POW_MIN_AGE) {
        return 'too_fast';
    }
    if ($age > WUHA_POW_TTL) {
        return 'expired';
    }
    $used = 'wuha_pow_' . substr($challenge, 0, 32);
    if (get_transient($used)) {
        return 'reused';
    }
    set_transient($used, 1, WUHA_POW_TTL);
    return true;
}

function wuha_sub_ajax()
{
    $origin = wuha_sub_cors();
    $res = wuha_sub_handle([
        'pow' => isset($_POST['pow']) ? wp_unslash($_POST['pow']) : '',
        'origin' => $origin,
        'website' => isset($_POST['website']) ? wp_unslash($_POST['website']) : '',
        'email' => isset($_POST['email']) ? wp_unslash($_POST['email']) : '',
        'lang' => isset($_POST['lang']) ? wp_unslash($_POST['lang']) : 'en',
    ]);
    wp_send_json($res[0], $res[1]);
}

function wuha_sub_error($code, $status)
{
    return [['ok' => false, 'error' => $code], $status];
}

function wuha_sub_find_list($lang)
{
    $const = $lang === 'de' ? 'WUHA_LIST_DE' : 'WUHA_LIST_EN';
    if (defined($const)) {
        return (string) constant($const);
    }
    $pattern = $lang === 'de' ? '/deutsch|german/i' : '/english|englisch/i';
    foreach (\MailPoet\API\API::MP('v1')->getLists() as $list) {
        if (preg_match($pattern, $list['name'])) {
            return (string) $list['id'];
        }
    }
    return null;
}

function wuha_sub_handle(array $in)
{
    $origin = $in['origin'];
    if ($origin && !in_array($origin, WUHA_SUB_ORIGINS, true)) {
        return wuha_sub_error('origin', 403);
    }
    // Honeypot: real visitors never fill this field
    if (trim((string) $in['website']) !== '') {
        return [['ok' => true], 200];
    }
    // Bot protection: proof-of-work captcha, page must be open a few seconds
    $pow = wuha_pow_verify($in['pow']);
    if ($pow !== true) {
        error_log('wuha-subscribe: blocked (' . $pow . ')');
        return wuha_sub_error('captcha', 403);
    }
    $ip_key = 'wuha_sub_' . md5((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    $count = (int) get_transient($ip_key);
    if ($count >= WUHA_SUB_LIMIT) {
        return wuha_sub_error('rate_limit', 429);
    }
    set_transient($ip_key, $count + 1, WUHA_SUB_WINDOW);

    $email = sanitize_email((string) $in['email']);
    if (!is_email($email)) {
        return wuha_sub_error('email', 400);
    }
    $lang = $in['lang'] === 'de' ? 'de' : 'en';

    // One confirmation email per address per day, and a daily cap for the whole site
    $mail_key = 'wuha_sub_m_' . md5(strtolower($email));
    if (get_transient($mail_key)) {
        return [['ok' => true], 200];
    }
    $day_key = 'wuha_sub_day_' . gmdate('Ymd');
    $day = (int) get_transient($day_key);
    if ($day >= WUHA_SUB_DAY_CAP) {
        return wuha_sub_error('rate_limit', 429);
    }
    set_transient($day_key, $day + 1, DAY_IN_SECONDS);
    set_transient($mail_key, 1, DAY_IN_SECONDS);

    if (wuha_nl_own()) {
        $r = wuha_nl_signup($email, $lang);
        return $r === true ? [['ok' => true], 200] : wuha_sub_error($r, 500);
    }
    if (!class_exists('\MailPoet\API\API')) {
        return wuha_sub_error('mailpoet_missing', 500);
    }
    try {
        $list = wuha_sub_find_list($lang);
        if (!$list) {
            return wuha_sub_error('list_missing', 500);
        }
        $mp = \MailPoet\API\API::MP('v1');
        $existing = null;
        try {
            $existing = $mp->getSubscriber($email);
        } catch (\Exception $e) {
            $existing = null;
        }
        if ($existing && ($existing['status'] ?? '') === 'subscribed') {
            $mp->subscribeToLists($existing['id'], [$list], ['send_confirmation_email' => false]);
        } elseif ($existing) {
            $mp->subscribeToLists($existing['id'], [$list], ['send_confirmation_email' => true]);
        } else {
            $mp->addSubscriber(['email' => $email], [$list], ['send_confirmation_email' => true]);
        }
    } catch (\Exception $e) {
        error_log('wuha-subscribe: ' . $e->getMessage());
        return wuha_sub_error('subscribe_failed', 500);
    }
    return [['ok' => true], 200];
}

// After MailPoet has confirmed a subscription, show the WUHA confirmation page instead of the theme page.
// Only redirects when MailPoet reports the subscriber as "subscribed"; otherwise MailPoet's own page is shown.
function wuha_sub_confirm_redirect()
{
    // MailPoet's router clears $_GET, so read the original query string
    $q = [];
    parse_str((string) ($_SERVER['QUERY_STRING'] ?? ''), $q);
    if (($q['mailpoet_page'] ?? '') !== 'subscriptions' || ($q['action'] ?? '') !== 'confirm') {
        return;
    }
    $why = 'start';
    try {
        if (!class_exists('MailPoet\\API\\API') || empty($q['data'])) {
            $why = 'no-mailpoet-or-data';
        } else {
            $data = json_decode(base64_decode(strtr((string) $q['data'], '-_', '+/')), true);
            $email = is_array($data) && isset($data['email']) ? sanitize_email($data['email']) : '';
            if (!is_email($email)) {
                $why = 'no-email';
            } else {
                $sub = \MailPoet\API\API::MP('v1')->getSubscriber($email);
                $why = 'status-' . ($sub['status'] ?? 'none');
                if (($sub['status'] ?? '') === 'subscribed') {
                    nocache_headers();
                    wp_redirect(WUHA_CONFIRMED_URL, 302);
                    exit;
                }
            }
        }
    } catch (\Throwable $e) {
        $why = 'error';
    }
    if (!headers_sent()) {
        header('X-WUHA-Confirm: ' . $why);
    }
}
add_action('template_redirect', 'wuha_sub_confirm_redirect', 1);
add_action('send_headers', function () {
    header('X-WUHA-Subscribe: 2.0');
});
