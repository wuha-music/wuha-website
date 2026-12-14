<?php
/**
 * WUHA Newsletter: own subscriber lists, double opt-in, sending over SMTP, open and click statistics.
 * Data model follows MailPoet: lists, subscribers with status
 * (subscribed, unconfirmed, unsubscribed, bounced, inactive), newsletters (campaigns), a send queue and events.
 */

if (!defined('ABSPATH')) {
    exit;
}

const WUHA_NL_DB_VERSION = '1';
const WUHA_NL_STATUSES = ['subscribed', 'unconfirmed', 'unsubscribed', 'bounced', 'inactive'];

function wuha_nl_t($name)
{
    global $wpdb;
    return $wpdb->prefix . 'wuha_nl_' . $name;
}

/* ---------- install ---------- */

function wuha_nl_install()
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $c = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE " . wuha_nl_t('lists') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL,
  lang varchar(5) NOT NULL DEFAULT 'en',
  description text NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id)
) $c;");
    dbDelta("CREATE TABLE " . wuha_nl_t('subscribers') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  email varchar(190) NOT NULL,
  first_name varchar(190) NOT NULL DEFAULT '',
  last_name varchar(190) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'unconfirmed',
  lang varchar(5) NOT NULL DEFAULT 'en',
  token char(32) NOT NULL,
  source varchar(40) NOT NULL DEFAULT 'form',
  ip varchar(64) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  confirmed_at datetime NULL,
  confirmed_ip varchar(64) NOT NULL DEFAULT '',
  unsubscribed_at datetime NULL,
  last_confirm_sent_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY email (email),
  UNIQUE KEY token (token),
  KEY status (status)
) $c;");
    dbDelta("CREATE TABLE " . wuha_nl_t('subscriber_lists') . " (
  subscriber_id bigint(20) unsigned NOT NULL,
  list_id bigint(20) unsigned NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (subscriber_id,list_id),
  KEY list_id (list_id)
) $c;");
    dbDelta("CREATE TABLE " . wuha_nl_t('campaigns') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  subject varchar(255) NOT NULL DEFAULT '',
  preheader varchar(255) NOT NULL DEFAULT '',
  body longtext NULL,
  list_ids varchar(255) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'draft',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  started_at datetime NULL,
  sent_at datetime NULL,
  total int(11) NOT NULL DEFAULT 0,
  sent int(11) NOT NULL DEFAULT 0,
  failed int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id)
) $c;");
    dbDelta("CREATE TABLE " . wuha_nl_t('queue') . " (
  campaign_id bigint(20) unsigned NOT NULL,
  subscriber_id bigint(20) unsigned NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'pending',
  sent_at datetime NULL,
  error varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (campaign_id,subscriber_id),
  KEY pending (campaign_id,status)
) $c;");
    dbDelta("CREATE TABLE " . wuha_nl_t('events') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  campaign_id bigint(20) unsigned NOT NULL,
  subscriber_id bigint(20) unsigned NOT NULL,
  type varchar(10) NOT NULL,
  url varchar(500) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY camp (campaign_id,type),
  KEY sub (subscriber_id)
) $c;");
    if (!(int) $wpdb->get_var("SELECT COUNT(*) FROM " . wuha_nl_t('lists'))) {
        $now = current_time('mysql', true);
        $wpdb->insert(wuha_nl_t('lists'), ['name' => 'English', 'lang' => 'en', 'created_at' => $now]);
        $wpdb->insert(wuha_nl_t('lists'), ['name' => 'Deutsch', 'lang' => 'de', 'created_at' => $now]);
    }
    update_option('wuha_nl_db_version', WUHA_NL_DB_VERSION, false);
}

add_action('plugins_loaded', function () {
    if (get_option('wuha_nl_db_version') !== WUHA_NL_DB_VERSION) {
        wuha_nl_install();
    }
});

/* ---------- settings ---------- */

function wuha_nl_opt($key = null)
{
    $o = wp_parse_args((array) get_option('wuha_nl_settings', []), [
        'engine' => 'mailpoet',
        'from_name' => 'WUHA',
        'from_email' => 'newsletter@wuha.world',
        'reply_to' => 'contact@wuha.world',
        'smtp_host' => 'smtp.world4you.com',
        'smtp_port' => 587,
        'smtp_secure' => 'tls',
        'smtp_user' => '',
        'smtp_pass' => '',
        'per_minute' => 20,
        'track' => 1,
        'address' => 'WUHA · Hasnerstraße 124A · 1160 Wien · Austria',
    ]);
    return $key === null ? $o : ($o[$key] ?? null);
}

function wuha_nl_own()
{
    return wuha_nl_opt('engine') === 'own';
}

/* ---------- lists & subscribers ---------- */

function wuha_nl_lists()
{
    global $wpdb;
    return $wpdb->get_results("SELECT * FROM " . wuha_nl_t('lists') . " ORDER BY id", ARRAY_A);
}

function wuha_nl_list_for_lang($lang)
{
    global $wpdb;
    $id = $wpdb->get_var($wpdb->prepare("SELECT id FROM " . wuha_nl_t('lists') . " WHERE lang=%s ORDER BY id LIMIT 1", $lang));
    return $id ? (int) $id : null;
}

function wuha_nl_get($field, $value)
{
    global $wpdb;
    $field = $field === 'token' ? 'token' : ($field === 'id' ? 'id' : 'email');
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM " . wuha_nl_t('subscribers') . " WHERE $field=%s", $value), ARRAY_A);
}

function wuha_nl_now()
{
    return current_time('mysql', true);
}

/** Create or update a subscriber and add them to the lists. Returns the subscriber row. */
function wuha_nl_upsert($email, $lang, array $list_ids, $status, $source = 'form', $extra = [])
{
    global $wpdb;
    $email = strtolower(trim($email));
    $row = wuha_nl_get('email', $email);
    $now = wuha_nl_now();
    if (!$row) {
        $data = array_merge([
            'email' => $email,
            'status' => $status,
            'lang' => $lang,
            'token' => bin2hex(random_bytes(16)),
            'source' => $source,
            'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            'created_at' => $now,
            'confirmed_at' => $status === 'subscribed' ? $now : null,
        ], $extra);
        $wpdb->insert(wuha_nl_t('subscribers'), $data);
        $row = wuha_nl_get('email', $email);
    } else {
        $upd = array_merge(['lang' => $lang], $extra);
        if ($status !== $row['status'] && !($row['status'] === 'subscribed' && $status === 'unconfirmed')) {
            $upd['status'] = $status;
            if ($status === 'subscribed' && !$row['confirmed_at']) {
                $upd['confirmed_at'] = $now;
            }
        }
        $wpdb->update(wuha_nl_t('subscribers'), $upd, ['id' => $row['id']]);
        $row = wuha_nl_get('id', $row['id']);
    }
    foreach ($list_ids as $lid) {
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO " . wuha_nl_t('subscriber_lists') . " (subscriber_id,list_id,created_at) VALUES (%d,%d,%s)", $row['id'], $lid, $now));
    }
    return $row;
}

function wuha_nl_set_status($id, $status)
{
    global $wpdb;
    if (!in_array($status, WUHA_NL_STATUSES, true)) {
        return;
    }
    $upd = ['status' => $status];
    if ($status === 'unsubscribed') {
        $upd['unsubscribed_at'] = wuha_nl_now();
    }
    if ($status === 'subscribed') {
        $row = wuha_nl_get('id', $id);
        if ($row && !$row['confirmed_at']) {
            $upd['confirmed_at'] = wuha_nl_now();
        }
    }
    $wpdb->update(wuha_nl_t('subscribers'), $upd, ['id' => (int) $id]);
}

function wuha_nl_delete($id)
{
    global $wpdb;
    $wpdb->delete(wuha_nl_t('subscribers'), ['id' => (int) $id]);
    $wpdb->delete(wuha_nl_t('subscriber_lists'), ['subscriber_id' => (int) $id]);
    $wpdb->delete(wuha_nl_t('queue'), ['subscriber_id' => (int) $id]);
}

/** Sign-up from the website form (own engine). */
function wuha_nl_signup($email, $lang)
{
    $list = wuha_nl_list_for_lang($lang);
    if (!$list) {
        return 'list_missing';
    }
    $row = wuha_nl_get('email', strtolower($email));
    if ($row && $row['status'] === 'subscribed') {
        wuha_nl_upsert($email, $lang, [$list], 'subscribed', 'form');
        return true;
    }
    if ($row && $row['status'] === 'bounced') {
        return true; // never mail bounced addresses again
    }
    $row = wuha_nl_upsert($email, $lang, [$list], 'unconfirmed', 'form', ['ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? '')]);
    return wuha_nl_send_confirm($row) ? true : 'send_failed';
}

/* ---------- links & tracking ---------- */

function wuha_nl_ajax_url($action, array $args = [])
{
    return add_query_arg(array_merge(['action' => $action], $args), admin_url('admin-ajax.php'));
}

function wuha_nl_sig($data)
{
    return substr(hash_hmac('sha256', $data, 'wuha-nl|' . wp_salt('auth')), 0, 20);
}

function wuha_nl_b64($s)
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function wuha_nl_unb64($s)
{
    return (string) base64_decode(strtr((string) $s, '-_', '+/'));
}

function wuha_nl_confirm_url($sub)
{
    return wuha_nl_ajax_url('wuha_nl_confirm', ['t' => $sub['token']]);
}

function wuha_nl_unsub_url($sub, $cid = 0)
{
    return wuha_nl_ajax_url('wuha_nl_unsub', ['t' => $sub['token'], 'c' => (int) $cid]);
}

function wuha_nl_track_click($cid, $sid, $url)
{
    $u = wuha_nl_b64($url);
    return wuha_nl_ajax_url('wuha_nl_c', ['c' => $cid, 's' => $sid, 'u' => $u, 'h' => wuha_nl_sig("c|$cid|$sid|$url")]);
}

function wuha_nl_log($cid, $sid, $type, $url = '')
{
    global $wpdb;
    $wpdb->insert(wuha_nl_t('events'), [
        'campaign_id' => (int) $cid,
        'subscriber_id' => (int) $sid,
        'type' => $type,
        'url' => substr($url, 0, 500),
        'created_at' => wuha_nl_now(),
    ]);
}

add_action('wp_ajax_nopriv_wuha_nl_o', 'wuha_nl_open');
add_action('wp_ajax_wuha_nl_o', 'wuha_nl_open');
function wuha_nl_open()
{
    $c = (int) ($_GET['c'] ?? 0);
    $s = (int) ($_GET['s'] ?? 0);
    if ($c && $s && hash_equals(wuha_nl_sig("o|$c|$s"), (string) ($_GET['h'] ?? ''))) {
        wuha_nl_log($c, $s, 'open');
    }
    nocache_headers();
    header('Content-Type: image/gif');
    echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
    exit;
}

add_action('wp_ajax_nopriv_wuha_nl_c', 'wuha_nl_click');
add_action('wp_ajax_wuha_nl_c', 'wuha_nl_click');
function wuha_nl_click()
{
    $c = (int) ($_GET['c'] ?? 0);
    $s = (int) ($_GET['s'] ?? 0);
    $url = wuha_nl_unb64($_GET['u'] ?? '');
    if (!preg_match('#^https?://#i', $url) || !hash_equals(wuha_nl_sig("c|$c|$s|$url"), (string) ($_GET['h'] ?? ''))) {
        wp_redirect('https://www.wuha.world/');
        exit;
    }
    wuha_nl_log($c, $s, 'click', $url);
    nocache_headers();
    wp_redirect($url, 302);
    exit;
}

/* ---------- confirm & unsubscribe ---------- */

add_action('wp_ajax_nopriv_wuha_nl_confirm', 'wuha_nl_confirm');
add_action('wp_ajax_wuha_nl_confirm', 'wuha_nl_confirm');
function wuha_nl_confirm()
{
    global $wpdb;
    $sub = wuha_nl_get('token', sanitize_text_field($_GET['t'] ?? ''));
    if (!$sub) {
        wuha_nl_page('en', 'Link not valid', 'This confirmation link is not valid any more. Please sign up again on www.wuha.world.');
    }
    if (in_array($sub['status'], ['unconfirmed', 'unsubscribed', 'inactive'], true)) {
        $wpdb->update(wuha_nl_t('subscribers'), [
            'status' => 'subscribed',
            'confirmed_at' => wuha_nl_now(),
            'confirmed_ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            'unsubscribed_at' => null,
        ], ['id' => $sub['id']]);
    }
    nocache_headers();
    wp_redirect(WUHA_CONFIRMED_URL, 302);
    exit;
}

add_action('wp_ajax_nopriv_wuha_nl_unsub', 'wuha_nl_unsub');
add_action('wp_ajax_wuha_nl_unsub', 'wuha_nl_unsub');
function wuha_nl_unsub()
{
    $tok = sanitize_text_field($_REQUEST['t'] ?? '');
    $cid = (int) ($_REQUEST['c'] ?? 0);
    $sub = wuha_nl_get('token', $tok);
    $de = $sub && $sub['lang'] === 'de';
    if (!$sub) {
        wuha_nl_page('en', 'Link not valid', 'This link is not valid. Write to contact@wuha.world and we will remove you by hand.');
    }
    $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    // One-click unsubscribe from mail apps (RFC 8058) or the button on the page
    if ($post) {
        if ($sub['status'] !== 'unsubscribed') {
            wuha_nl_set_status($sub['id'], 'unsubscribed');
            wuha_nl_log($cid, $sub['id'], 'unsub');
        }
        if (isset($_POST['List-Unsubscribe'])) {
            exit;
        }
        wuha_nl_page($de ? 'de' : 'en', $de ? 'Abgemeldet' : 'You are unsubscribed',
            $de ? 'Du bekommst keine Newsletter mehr von WUHA. Schade, dass du gehst!' : 'You will not get any more newsletters from WUHA. Sorry to see you go!');
    }
    $form = '<form method="post" action="' . esc_url(wuha_nl_ajax_url('wuha_nl_unsub')) . '"><input type="hidden" name="t" value="' . esc_attr($tok) . '"><input type="hidden" name="c" value="' . $cid . '">'
        . '<button type="submit" style="background:#FF2E88;color:#0A0A0A;border:0;padding:16px 30px;font:700 13px Arial,sans-serif;letter-spacing:3px;text-transform:uppercase;cursor:pointer">'
        . ($de ? 'Ja, abmelden' : 'Yes, unsubscribe') . '</button></form>';
    if ($sub['status'] === 'unsubscribed') {
        wuha_nl_page($de ? 'de' : 'en', $de ? 'Schon abgemeldet' : 'Already unsubscribed', esc_html($sub['email']) . ($de ? ' bekommt keine Newsletter mehr.' : ' does not get our newsletter any more.'));
    }
    wuha_nl_page($de ? 'de' : 'en', $de ? 'Newsletter abbestellen?' : 'Unsubscribe?',
        ($de ? 'Willst du ' : 'Do you want to remove ') . '<strong>' . esc_html($sub['email']) . '</strong>' . ($de ? ' vom WUHA-Newsletter abmelden?' : ' from the WUHA newsletter?'), $form);
}

/** Small WUHA styled page (unsubscribe, errors). */
function wuha_nl_page($lang, $title, $text, $extra = '')
{
    nocache_headers();
    status_header(200);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    echo '<!doctype html><html lang="' . esc_attr($lang) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html($title) . ' · WUHA</title>'
        . '<style>body{margin:0;background:#0A0A0A;color:#F5F5F5;font:16px/1.6 Inter,Arial,sans-serif;display:flex;min-height:100vh;align-items:center;justify-content:center;padding:24px;box-sizing:border-box;text-align:center}'
        . 'main{max-width:520px}img{height:34px;margin-bottom:36px}h1{font:400 clamp(32px,8vw,48px)/1.05 Anton,Impact,sans-serif;text-transform:uppercase;letter-spacing:1px;margin:0 0 18px}p{color:#D0D0D0;margin:0 0 28px}a{color:#FF2E88}</style></head><body><main>'
        . '<a href="https://www.wuha.world/"><img src="https://www.wuha.world/assets/email/wuha-logo-scanline.png" alt="WUHA"></a>'
        . '<h1>' . esc_html($title) . '</h1><p>' . $text . '</p>' . $extra
        . '<p style="margin-top:36px;font-size:13px"><a href="https://www.wuha.world/">www.wuha.world</a></p></main></body></html>';
    exit;
}

/* ---------- mail ---------- */

add_action('phpmailer_init', function ($m) {
    if (empty($GLOBALS['wuha_nl_mailing'])) {
        return;
    }
    $o = wuha_nl_opt();
    if ($o['smtp_host'] && $o['smtp_user']) {
        $m->isSMTP();
        $m->Host = $o['smtp_host'];
        $m->Port = (int) $o['smtp_port'];
        $m->SMTPAuth = true;
        $m->Username = $o['smtp_user'];
        $m->Password = $o['smtp_pass'];
        $m->SMTPSecure = $o['smtp_secure'] === 'none' ? '' : $o['smtp_secure'];
        $m->SMTPAutoTLS = $o['smtp_secure'] !== 'none';
    }
    $m->Sender = $o['from_email'];
    $m->CharSet = 'UTF-8';
    if (!empty($GLOBALS['wuha_nl_text'])) {
        $m->AltBody = $GLOBALS['wuha_nl_text'];
    }
});

function wuha_nl_mail($to, $subject, $html, $unsub_url = '', &$error = null)
{
    $o = wuha_nl_opt();
    $headers = [
        'Content-Type: text/html; charset=UTF-8',
        'From: ' . $o['from_name'] . ' <' . $o['from_email'] . '>',
        'Reply-To: ' . $o['reply_to'],
    ];
    if ($unsub_url) {
        $headers[] = 'List-Unsubscribe: <' . $unsub_url . '>, <mailto:' . $o['reply_to'] . '?subject=unsubscribe>';
        $headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
    }
    $err = null;
    $catch = function ($e) use (&$err) {
        $err = $e->get_error_message();
    };
    add_action('wp_mail_failed', $catch);
    $GLOBALS['wuha_nl_mailing'] = true;
    $GLOBALS['wuha_nl_text'] = wuha_nl_text($html);
    $ok = wp_mail($to, $subject, $html, $headers);
    $GLOBALS['wuha_nl_mailing'] = false;
    $GLOBALS['wuha_nl_text'] = '';
    remove_action('wp_mail_failed', $catch);
    $error = $err;
    return $ok;
}

function wuha_nl_text($html)
{
    $t = preg_replace('#<(style|head)[^>]*>.*?</\1>#si', '', $html);
    $t = preg_replace('#<div style="display:none[^>]*>.*?</div>#si', '', $t);
    $t = preg_replace_callback('#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#si', function ($m) {
        $label = trim(wp_strip_all_tags($m[2]));
        return $label . ($label ? ' ' : '') . '(' . html_entity_decode($m[1]) . ')';
    }, $t);
    $t = preg_replace('#<(br|/p|/h[1-6]|/tr|/li)[^>]*>#i', "\n", $t);
    $t = html_entity_decode(wp_strip_all_tags($t), ENT_QUOTES, 'UTF-8');
    return trim(preg_replace("/\n\s*\n\s*\n+/", "\n\n", preg_replace('/[ \t]+/', ' ', $t)));
}

function wuha_nl_send_confirm($sub)
{
    global $wpdb;
    $de = $sub['lang'] === 'de';
    $body = '<p style="margin:0 0 14px;font-size:11px;letter-spacing:4px;text-transform:uppercase;color:#9A9A9A;">' . ($de ? 'Noch ein Schritt' : 'One more step') . '</p>'
        . '<h1>' . ($de ? 'Bestätige dein Abo' : 'Confirm your subscription') . '</h1>'
        . '<p>' . ($de ? 'Danke für deine Anmeldung zum WUHA-Newsletter. Klick auf den Button, um deine E-Mail-Adresse zu bestätigen. Dann bekommst du neue Songs, Videos und Geschichten aus Wien.' : 'Thanks for joining the WUHA newsletter. Click the button to confirm your email, and we will send you new songs, videos and stories from Vienna.') . '</p>'
        . '[button url="' . esc_url(wuha_nl_confirm_url($sub)) . '"]' . ($de ? 'Ja, ich bin dabei' : 'Yes, subscribe me') . '[/button]'
        . '<p style="font-size:13px;color:#9A9A9A;">' . ($de ? 'Du hast dich nicht angemeldet? Dann ignoriere diese E-Mail einfach. Du wirst nicht in die Liste aufgenommen.' : 'If you did not sign up, just ignore this email. You will not be added to our list.') . '</p>';
    $html = wuha_nl_render($body, [
        'lang' => $sub['lang'],
        'title' => $de ? 'Bestätige dein WUHA-Abo' : 'Confirm your WUHA subscription',
        'preheader' => $de ? 'Ein Klick, und du bist dabei.' : "One click and you're in. New songs, videos and stories from Vienna.",
        'unsub' => '',
    ]);
    $ok = wuha_nl_mail($sub['email'], $de ? 'Bitte bestätige dein WUHA-Abo' : 'Please confirm your WUHA subscription', $html, '', $err);
    $wpdb->update(wuha_nl_t('subscribers'), ['last_confirm_sent_at' => wuha_nl_now()], ['id' => $sub['id']]);
    if (!$ok) {
        error_log('wuha-newsletter confirm mail failed: ' . $err);
    }
    return $ok;
}

/* ---------- template ---------- */

/** Inline the WUHA styles into editor HTML (mail clients ignore <style>). */
function wuha_nl_style_body($html)
{
    $html = preg_replace_callback('#\[button url="([^"]+)"\](.*?)\[/button\]#s', function ($m) {
        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:8px auto 30px;"><tr><td align="center" bgcolor="#FF2E88" style="border-radius:2px;">'
            . '<a href="' . $m[1] . '" style="display:inline-block;padding:17px 34px;font-family:Arial,Helvetica,sans-serif;font-size:14px;font-weight:bold;letter-spacing:3px;text-transform:uppercase;color:#0A0A0A;text-decoration:none;">' . $m[2] . '</a></td></tr></table>';
    }, $html);
    $font = "font-family:Arial,Helvetica,sans-serif;";
    $map = [
        'h1' => "margin:0 0 18px;font-family:Impact,'Arial Narrow Bold',Arial,sans-serif;font-weight:400;font-size:40px;line-height:1.05;letter-spacing:1px;text-transform:uppercase;color:#F5F5F5;",
        'h2' => "margin:28px 0 12px;font-family:Impact,'Arial Narrow Bold',Arial,sans-serif;font-weight:400;font-size:28px;line-height:1.1;letter-spacing:1px;text-transform:uppercase;color:#F5F5F5;",
        'h3' => "margin:22px 0 10px;{$font}font-size:13px;font-weight:bold;letter-spacing:3px;text-transform:uppercase;color:#FF2E88;",
        'p' => "margin:0 0 18px;{$font}font-size:16px;line-height:1.6;color:#D0D0D0;",
        'ul' => "margin:0 0 18px;padding-left:22px;{$font}font-size:16px;line-height:1.6;color:#D0D0D0;",
        'ol' => "margin:0 0 18px;padding-left:22px;{$font}font-size:16px;line-height:1.6;color:#D0D0D0;",
        'blockquote' => "margin:0 0 18px;padding:4px 0 4px 18px;border-left:3px solid #FF2E88;{$font}font-size:18px;font-style:italic;color:#F5F5F5;",
        'a' => 'color:#FF2E88;text-decoration:underline;',
        'img' => 'display:block;max-width:100%;height:auto;border:0;margin:0 auto 18px;',
        'strong' => 'color:#F5F5F5;',
    ];
    foreach ($map as $tag => $css) {
        // add style to tags without one; prepend to existing style attributes
        $html = preg_replace_callback('#<' . $tag . '(\s[^>]*)?>#i', function ($m) use ($css, $tag) {
            $attrs = preg_replace('#\s*/\s*$#', '', $m[1] ?? '');
            if (preg_match('#style="([^"]*)"#i', $attrs)) {
                $attrs = preg_replace('#style="([^"]*)"#i', 'style="' . $css . '$1"', $attrs, 1);
            } else {
                $attrs .= ' style="' . $css . '"';
            }
            return '<' . $tag . $attrs . '>';
        }, $html);
    }
    $html = preg_replace('#<img((?![^>]*width=)[^>]*)>#i', '<img width="536"$1>', $html);
    return $html;
}

/**
 * Full email. $o: lang, title, preheader, unsub (URL or ''), pixel (URL or '').
 */
function wuha_nl_render($body, array $o)
{
    $de = ($o['lang'] ?? 'en') === 'de';
    $body = wuha_nl_style_body(wpautop_if_needed($body));
    $unsub = $o['unsub'] ?? '';
    $foot = $unsub
        ? '<p style="margin:0 0 8px;font-size:12px;line-height:1.6;color:#8A8A8A;">' . ($de ? 'Du bekommst diese E-Mail, weil du den WUHA-Newsletter abonniert hast.' : 'You get this email because you subscribed to the WUHA newsletter.')
            . '<br><a href="' . esc_url($unsub) . '" style="color:#BDBDBD;text-decoration:underline;">' . ($de ? 'Newsletter abbestellen' : 'Unsubscribe') . '</a></p>'
        : '';
    return '<!doctype html><html lang="' . ($de ? 'de' : 'en') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="dark"><title>' . esc_html($o['title'] ?? 'WUHA') . '</title></head>'
        . '<body style="margin:0;padding:0;background:#0A0A0A;">'
        . '<div style="display:none;max-height:0;overflow:hidden;color:#0A0A0A;">' . esc_html($o['preheader'] ?? '') . str_repeat('&#8199;&#65279;&#847; ', 30) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#0A0A0A;"><tr><td align="center" style="padding:24px 12px;">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background:#0A0A0A;">'
        . '<tr><td><a href="https://www.wuha.world/"><img src="https://www.wuha.world/assets/email/wuha-email-header.png" width="600" alt="WUHA · Feel the Groove" style="display:block;width:100%;max-width:600px;height:auto;border:0;"></a></td></tr>'
        . '<tr><td style="padding:40px 32px 20px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:#D0D0D0;">' . $body . '</td></tr>'
        . '<tr><td style="padding:0 32px;"><div style="height:1px;background:#262626;line-height:1px;font-size:1px;">&nbsp;</div></td></tr>'
        . '<tr><td align="center" style="padding:28px 32px 12px;font-family:Arial,Helvetica,sans-serif;">'
        . '<p style="margin:0 0 14px;font-size:11px;font-weight:bold;letter-spacing:5px;text-transform:uppercase;color:#F5F5F5;">Feel the Groove</p>'
        . '<p style="margin:0 0 16px;font-size:12px;letter-spacing:2px;text-transform:uppercase;">'
        . '<a href="https://open.spotify.com/artist/2Xa5A0dIwmZt8OBZrTv4qQ" style="color:#FF2E88;text-decoration:none;">Spotify</a>&nbsp;&nbsp;·&nbsp;&nbsp;'
        . '<a href="https://www.instagram.com/wuha_music/" style="color:#BDBDBD;text-decoration:none;">Instagram</a>&nbsp;&nbsp;·&nbsp;&nbsp;'
        . '<a href="https://www.tiktok.com/@wuha_music" style="color:#BDBDBD;text-decoration:none;">TikTok</a>&nbsp;&nbsp;·&nbsp;&nbsp;'
        . '<a href="https://www.youtube.com/@wuha_music" style="color:#BDBDBD;text-decoration:none;">YouTube</a></p>'
        . '<p style="margin:0 0 16px;font-size:12px;line-height:1.6;color:#8A8A8A;">' . esc_html(wuha_nl_opt('address')) . '<br>contact@wuha.world · <a href="https://www.wuha.world/" style="color:#8A8A8A;">www.wuha.world</a></p>'
        . $foot
        . '</td></tr></table></td></tr></table>'
        . (!empty($o['pixel']) ? '<img src="' . esc_url($o['pixel']) . '" width="1" height="1" alt="" style="display:block;border:0;width:1px;height:1px;">' : '')
        . '</body></html>';
}

function wpautop_if_needed($html)
{
    return preg_match('#<(p|h[1-6]|table|ul|ol|div)[\s>]#i', $html) ? $html : wpautop($html);
}

/** Personal email for one subscriber: tracked links, UTM on wuha.world, unsubscribe link, open pixel. */
function wuha_nl_build($camp, $sub)
{
    $cid = (int) $camp['id'];
    $sid = (int) $sub['id'];
    $track = (int) wuha_nl_opt('track') && $sid;
    $slug = sanitize_title($camp['subject']) ?: 'newsletter-' . $cid;
    $body = (string) $camp['body'];
    $body = preg_replace_callback('#(href|url)="(https?://[^"]+)"#i', function ($m) use ($cid, $sid, $track, $slug) {
        $url = html_entity_decode($m[2]);
        if (preg_match('#^https?://(www\.)?wuha\.world#i', $url) && strpos($url, 'utm_') === false) {
            $url = add_query_arg(['utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => $slug], $url);
        }
        if ($track) {
            $url = wuha_nl_track_click($cid, $sid, $url);
        }
        return $m[1] . '="' . esc_url($url) . '"';
    }, $body);
    $unsub = $sid ? wuha_nl_unsub_url($sub, $cid) : '#';
    return wuha_nl_render($body, [
        'lang' => $sub['lang'] ?? 'en',
        'title' => $camp['subject'],
        'preheader' => $camp['preheader'],
        'unsub' => $unsub,
        'pixel' => $track ? wuha_nl_ajax_url('wuha_nl_o', ['c' => $cid, 's' => $sid, 'h' => wuha_nl_sig("o|$cid|$sid")]) : '',
    ]);
}

/* ---------- campaigns & queue ---------- */

function wuha_nl_campaign($id)
{
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM " . wuha_nl_t('campaigns') . " WHERE id=%d", $id), ARRAY_A);
}

function wuha_nl_recipient_ids(array $list_ids)
{
    global $wpdb;
    $list_ids = array_filter(array_map('intval', $list_ids));
    if (!$list_ids) {
        return [];
    }
    $in = implode(',', $list_ids);
    return array_map('intval', $wpdb->get_col("SELECT DISTINCT s.id FROM " . wuha_nl_t('subscribers') . " s JOIN " . wuha_nl_t('subscriber_lists') . " l ON l.subscriber_id=s.id WHERE s.status='subscribed' AND l.list_id IN ($in)"));
}

function wuha_nl_start($cid)
{
    global $wpdb;
    $camp = wuha_nl_campaign($cid);
    if (!$camp || $camp['status'] !== 'draft') {
        return false;
    }
    $ids = wuha_nl_recipient_ids(explode(',', $camp['list_ids']));
    foreach (array_chunk($ids, 500) as $chunk) {
        $vals = implode(',', array_map(function ($sid) use ($cid) {
            return '(' . (int) $cid . ',' . (int) $sid . ",'pending')";
        }, $chunk));
        $wpdb->query("INSERT IGNORE INTO " . wuha_nl_t('queue') . " (campaign_id,subscriber_id,status) VALUES $vals");
    }
    $wpdb->update(wuha_nl_t('campaigns'), ['status' => 'sending', 'total' => count($ids), 'started_at' => wuha_nl_now()], ['id' => $cid]);
    if (!wp_next_scheduled('wuha_nl_cron')) {
        wp_schedule_event(time() + 60, 'wuha_nl_minute', 'wuha_nl_cron');
    }
    return count($ids);
}

/** Send the next batch, within the per-minute limit. Returns number sent in this call. */
function wuha_nl_process($max = 10)
{
    global $wpdb;
    if (get_transient('wuha_nl_lock')) {
        return 0;
    }
    set_transient('wuha_nl_lock', 1, 55);
    $budget_key = 'wuha_nl_min_' . gmdate('YmdHi');
    $used = (int) get_transient($budget_key);
    $limit = max(1, (int) wuha_nl_opt('per_minute'));
    $n = min($max, $limit - $used);
    $done = 0;
    while ($n-- > 0) {
        $job = $wpdb->get_row("SELECT q.campaign_id, q.subscriber_id FROM " . wuha_nl_t('queue') . " q JOIN " . wuha_nl_t('campaigns') . " c ON c.id=q.campaign_id WHERE q.status='pending' AND c.status='sending' ORDER BY q.campaign_id LIMIT 1", ARRAY_A);
        if (!$job) {
            break;
        }
        $camp = wuha_nl_campaign($job['campaign_id']);
        $sub = wuha_nl_get('id', $job['subscriber_id']);
        $where = ['campaign_id' => $job['campaign_id'], 'subscriber_id' => $job['subscriber_id']];
        if (!$sub || $sub['status'] !== 'subscribed') {
            $wpdb->update(wuha_nl_t('queue'), ['status' => 'skipped'], $where);
            continue;
        }
        $ok = wuha_nl_mail($sub['email'], $camp['subject'], wuha_nl_build($camp, $sub), wuha_nl_unsub_url($sub, $camp['id']), $err);
        $wpdb->update(wuha_nl_t('queue'), ['status' => $ok ? 'sent' : 'failed', 'sent_at' => wuha_nl_now(), 'error' => substr((string) $err, 0, 255)], $where);
        $wpdb->query($wpdb->prepare("UPDATE " . wuha_nl_t('campaigns') . " SET " . ($ok ? 'sent=sent+1' : 'failed=failed+1') . " WHERE id=%d", $camp['id']));
        $used++;
        $done++;
        set_transient($budget_key, $used, 120);
    }
    // finish campaigns without pending jobs
    $wpdb->query("UPDATE " . wuha_nl_t('campaigns') . " c SET c.status='sent', c.sent_at='" . esc_sql(wuha_nl_now()) . "' WHERE c.status='sending' AND NOT EXISTS (SELECT 1 FROM " . wuha_nl_t('queue') . " q WHERE q.campaign_id=c.id AND q.status='pending')");
    delete_transient('wuha_nl_lock');
    return $done;
}

add_filter('cron_schedules', function ($s) {
    $s['wuha_nl_minute'] = ['interval' => 60, 'display' => 'WUHA Newsletter: every minute'];
    return $s;
});
add_action('wuha_nl_cron', function () {
    global $wpdb;
    wuha_nl_process(max(1, (int) wuha_nl_opt('per_minute')));
    if (!$wpdb->get_var("SELECT COUNT(*) FROM " . wuha_nl_t('campaigns') . " WHERE status='sending'")) {
        wp_clear_scheduled_hook('wuha_nl_cron');
    }
});

/* ---------- stats ---------- */

function wuha_nl_stats($cid)
{
    global $wpdb;
    $e = wuha_nl_t('events');
    return [
        'opens' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT subscriber_id) FROM $e WHERE campaign_id=%d AND type='open'", $cid)),
        'clicks' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT subscriber_id) FROM $e WHERE campaign_id=%d AND type='click'", $cid)),
        'unsubs' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT subscriber_id) FROM $e WHERE campaign_id=%d AND type='unsub'", $cid)),
    ];
}

/* ---------- MailPoet import ---------- */

function wuha_nl_import_mailpoet()
{
    global $wpdb;
    $ms = $wpdb->prefix . 'mailpoet_subscribers';
    $seg = $wpdb->prefix . 'mailpoet_segments';
    $ss = $wpdb->prefix . 'mailpoet_subscriber_segment';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ms)) !== $ms) {
        return new WP_Error('no_mailpoet', 'MailPoet-Tabellen nicht gefunden.');
    }
    $map = [];
    foreach ($wpdb->get_results("SELECT id,name FROM $seg WHERE type='default'", ARRAY_A) as $s) {
        $lang = preg_match('/deutsch|german/i', $s['name']) ? 'de' : 'en';
        $lid = $wpdb->get_var($wpdb->prepare("SELECT id FROM " . wuha_nl_t('lists') . " WHERE name=%s", $s['name']));
        if (!$lid) {
            $wpdb->insert(wuha_nl_t('lists'), ['name' => $s['name'], 'lang' => $lang, 'created_at' => wuha_nl_now()]);
            $lid = $wpdb->insert_id;
        }
        $map[(int) $s['id']] = [(int) $lid, $lang];
    }
    $n = 0;
    foreach ($wpdb->get_results("SELECT * FROM $ms WHERE deleted_at IS NULL", ARRAY_A) as $r) {
        $segs = $wpdb->get_results($wpdb->prepare("SELECT segment_id,status FROM $ss WHERE subscriber_id=%d", $r['id']), ARRAY_A);
        $lists = [];
        $lang = 'en';
        foreach ($segs as $sg) {
            if (isset($map[(int) $sg['segment_id']]) && ($sg['status'] === 'subscribed' || $r['status'] !== 'subscribed')) {
                $lists[] = $map[(int) $sg['segment_id']][0];
                $lang = $map[(int) $sg['segment_id']][1];
            }
        }
        $status = in_array($r['status'], WUHA_NL_STATUSES, true) ? $r['status'] : 'inactive';
        $exists = wuha_nl_get('email', strtolower($r['email']));
        $extra = [
            'first_name' => (string) $r['first_name'],
            'last_name' => (string) $r['last_name'],
        ];
        if (!$exists) {
            $extra += [
                'created_at' => $r['created_at'] ?: wuha_nl_now(),
                'confirmed_at' => $r['confirmed_at'] ?? null,
                'confirmed_ip' => (string) ($r['confirmed_ip'] ?? ''),
                'ip' => (string) ($r['subscribed_ip'] ?? ''),
                'source' => 'mailpoet',
            ];
        }
        wuha_nl_upsert($r['email'], $lang, $lists, $status, 'mailpoet', $extra);
        $n++;
    }
    return $n;
}
