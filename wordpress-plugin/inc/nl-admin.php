<?php
/** WUHA Newsletter admin (WordPress dashboard → WUHA Newsletter). */

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', function () {
    add_menu_page('WUHA Newsletter', 'WUHA Newsletter', 'manage_options', 'wuha-nl', 'wuha_nl_admin', 'dashicons-email-alt', 26);
    add_submenu_page('wuha-nl', 'Newsletter', 'Newsletter', 'manage_options', 'wuha-nl', 'wuha_nl_admin');
    add_submenu_page('wuha-nl', 'Abonnenten', 'Abonnenten', 'manage_options', 'wuha-nl-subs', 'wuha_nl_admin');
    add_submenu_page('wuha-nl', 'Listen', 'Listen', 'manage_options', 'wuha-nl-lists', 'wuha_nl_admin');
    add_submenu_page('wuha-nl', 'Einstellungen', 'Einstellungen', 'manage_options', 'wuha-nl-settings', 'wuha_nl_admin');
});

function wuha_nl_admin_url($page = 'wuha-nl', $args = [])
{
    return add_query_arg(array_merge(['page' => $page], $args), admin_url('admin.php'));
}

function wuha_nl_post_url($action, $args = [])
{
    return wp_nonce_url(add_query_arg(array_merge(['action' => $action], $args), admin_url('admin-post.php')), 'wuha_nl');
}

function wuha_nl_guard()
{
    if (!current_user_can('manage_options')) {
        wp_die('Keine Berechtigung.');
    }
    check_admin_referer('wuha_nl');
}

function wuha_nl_back($page, $args = [], $msg = '')
{
    if ($msg) {
        $args['msg'] = rawurlencode($msg);
    }
    wp_safe_redirect(wuha_nl_admin_url($page, $args));
    exit;
}

function wuha_nl_status_label($s)
{
    $l = ['subscribed' => 'Abonniert', 'unconfirmed' => 'Unbestätigt', 'unsubscribed' => 'Abgemeldet', 'bounced' => 'Unzustellbar', 'inactive' => 'Inaktiv',
        'draft' => 'Entwurf', 'sending' => 'Wird gesendet', 'sent' => 'Gesendet', 'paused' => 'Pausiert'];
    return $l[$s] ?? $s;
}

function wuha_nl_admin()
{
    $page = sanitize_key($_GET['page'] ?? 'wuha-nl');
    echo '<div class="wrap wuha-nl"><style>.wuha-nl .card{max-width:none}.wuha-nl .kpi{display:flex;gap:12px;flex-wrap:wrap;margin:12px 0}.wuha-nl .kpi div{background:#fff;border:1px solid #dcdcde;padding:12px 16px;min-width:120px}.wuha-nl .kpi b{display:block;font-size:24px;line-height:1.2}.wuha-nl .pink{color:#d4106a}.wuha-nl .tag{display:inline-block;padding:1px 8px;border-radius:9px;background:#f0f0f1;font-size:12px}.wuha-nl .tag.subscribed,.wuha-nl .tag.sent{background:#d8f5e0}.wuha-nl .tag.unconfirmed,.wuha-nl .tag.sending{background:#fff3c4}.wuha-nl .tag.unsubscribed,.wuha-nl .tag.bounced{background:#fde2e2}</style>';
    if (!empty($_GET['msg'])) {
        echo '<div class="notice notice-info is-dismissible"><p>' . esc_html(wp_unslash(rawurldecode($_GET['msg']))) . '</p></div>';
    }
    if (!wuha_nl_own() && $page !== 'wuha-nl-settings') {
        echo '<div class="notice notice-warning"><p><b>Website-Anmeldungen laufen noch über MailPoet.</b> Umschalten unter <a href="' . esc_url(wuha_nl_admin_url('wuha-nl-settings')) . '">Einstellungen</a>, wenn SMTP eingerichtet und getestet ist.</p></div>';
    }
    switch ($page) {
        case 'wuha-nl-subs':
            wuha_nl_page_subs();
            break;
        case 'wuha-nl-lists':
            wuha_nl_page_lists();
            break;
        case 'wuha-nl-settings':
            wuha_nl_page_settings();
            break;
        default:
            if (isset($_GET['edit'])) {
                wuha_nl_page_edit((int) $_GET['edit']);
            } elseif (isset($_GET['stats'])) {
                wuha_nl_page_stats((int) $_GET['stats']);
            } else {
                wuha_nl_page_campaigns();
            }
    }
    echo '</div>';
}

/* ---------- campaigns ---------- */

function wuha_nl_page_campaigns()
{
    global $wpdb;
    echo '<h1 class="wp-heading-inline">Newsletter</h1> <a class="page-title-action" href="' . esc_url(wuha_nl_admin_url('wuha-nl', ['edit' => 0])) . '">Neuer Newsletter</a><hr class="wp-header-end">';
    $rows = $wpdb->get_results("SELECT * FROM " . wuha_nl_t('campaigns') . " ORDER BY id DESC LIMIT 200", ARRAY_A);
    echo '<table class="widefat striped" style="margin-top:12px"><thead><tr><th>Betreff</th><th>Status</th><th>Listen</th><th>Gesendet</th><th>Geöffnet</th><th>Geklickt</th><th>Abgemeldet</th><th>Datum</th><th></th></tr></thead><tbody>';
    if (!$rows) {
        echo '<tr><td colspan="9">Noch keine Newsletter.</td></tr>';
    }
    $lists = wp_list_pluck(wuha_nl_lists(), 'name', 'id');
    foreach ($rows as $r) {
        $st = wuha_nl_stats($r['id']);
        $pct = function ($n) use ($r) {
            return $r['sent'] ? $n . ' <span class="description">(' . round(100 * $n / $r['sent']) . ' %)</span>' : '–';
        };
        $ln = implode(', ', array_filter(array_map(function ($id) use ($lists) {
            return $lists[$id] ?? '';
        }, explode(',', $r['list_ids']))));
        $link = $r['status'] === 'draft' ? wuha_nl_admin_url('wuha-nl', ['edit' => $r['id']]) : wuha_nl_admin_url('wuha-nl', ['stats' => $r['id']]);
        echo '<tr><td><a href="' . esc_url($link) . '"><b>' . esc_html($r['subject'] ?: '(ohne Betreff)') . '</b></a></td>'
            . '<td><span class="tag ' . esc_attr($r['status']) . '">' . esc_html(wuha_nl_status_label($r['status'])) . '</span></td>'
            . '<td>' . esc_html($ln) . '</td><td>' . (int) $r['sent'] . ($r['total'] ? ' / ' . (int) $r['total'] : '') . ($r['failed'] ? ' <span class="pink">(' . (int) $r['failed'] . ' Fehler)</span>' : '') . '</td>'
            . '<td>' . $pct($st['opens']) . '</td><td>' . $pct($st['clicks']) . '</td><td>' . ($r['sent'] ? $st['unsubs'] : '–') . '</td>'
            . '<td>' . esc_html(get_date_from_gmt($r['sent_at'] ?: $r['updated_at'], 'd.m.Y H:i')) . '</td>'
            . '<td style="white-space:nowrap"><a href="' . esc_url(wuha_nl_post_url('wuha_nl_preview', ['id' => $r['id']])) . '" target="_blank">Vorschau</a> · '
            . '<a href="' . esc_url(wuha_nl_post_url('wuha_nl_dup', ['id' => $r['id']])) . '">Duplizieren</a>'
            . ($r['status'] !== 'sending' ? ' · <a href="' . esc_url(wuha_nl_post_url('wuha_nl_cdel', ['id' => $r['id']])) . '" onclick="return confirm(\'Newsletter löschen?\')" class="pink">Löschen</a>' : '')
            . '</td></tr>';
    }
    echo '</tbody></table>';
}

function wuha_nl_page_edit($id)
{
    $c = $id ? wuha_nl_campaign($id) : null;
    if ($id && (!$c || $c['status'] !== 'draft')) {
        echo '<p>Dieser Newsletter ist schon verschickt. <a href="' . esc_url(wuha_nl_admin_url('wuha-nl', ['stats' => $id])) . '">Statistik ansehen</a></p>';
        return;
    }
    $c = $c ?: ['id' => 0, 'subject' => '', 'preheader' => '', 'body' => "<h1>Headline</h1>\n<p>Hi! …</p>\n[button url=\"https://www.wuha.world/\"]Listen now[/button]", 'list_ids' => ''];
    $sel = explode(',', $c['list_ids']);
    echo '<h1>' . ($c['id'] ? 'Newsletter bearbeiten' : 'Neuer Newsletter') . '</h1>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('wuha_nl');
    echo '<input type="hidden" name="action" value="wuha_nl_save"><input type="hidden" name="id" value="' . (int) $c['id'] . '">';
    echo '<table class="form-table"><tr><th>Betreff</th><td><input name="subject" class="large-text" required value="' . esc_attr($c['subject']) . '"></td></tr>'
        . '<tr><th>Vorschautext</th><td><input name="preheader" class="large-text" value="' . esc_attr($c['preheader']) . '"><p class="description">Erscheint im Posteingang neben dem Betreff.</p></td></tr><tr><th>Listen</th><td>';
    foreach (wuha_nl_lists() as $l) {
        $n = count(wuha_nl_recipient_ids([$l['id']]));
        echo '<label style="margin-right:18px"><input type="checkbox" name="lists[]" value="' . (int) $l['id'] . '"' . checked(in_array((string) $l['id'], $sel, true), true, false) . '> ' . esc_html($l['name']) . ' <span class="description">(' . $n . ' Abonnenten)</span></label>';
    }
    echo '</td></tr></table>';
    wp_editor($c['body'], 'wuha_nl_body', ['textarea_name' => 'body', 'textarea_rows' => 22, 'media_buttons' => true]);
    echo '<p class="description">Button: <code>[button url="https://…"]Text[/button]</code> · Überschrift 1 = große WUHA-Headline, Überschrift 3 = pinke Zwischenzeile. Links auf wuha.world bekommen automatisch UTM-Parameter.</p>';
    echo '<p class="submit"><button class="button button-primary" name="do" value="save">Speichern</button> '
        . '<button class="button" name="do" value="preview" formtarget="_blank">Vorschau</button> &nbsp; '
        . '<input type="email" name="test_to" placeholder="Test an E-Mail" value="' . esc_attr(wp_get_current_user()->user_email) . '"> <button class="button" name="do" value="test">Testmail senden</button></p>';
    echo '<hr><p><button class="button button-primary button-hero" name="do" value="send" onclick="return confirm(\'Newsletter jetzt an alle Abonnenten der gewählten Listen senden?\')">Jetzt senden</button></p></form>';
}

function wuha_nl_page_stats($id)
{
    global $wpdb;
    $c = wuha_nl_campaign($id);
    if (!$c) {
        echo '<p>Nicht gefunden.</p>';
        return;
    }
    $st = wuha_nl_stats($id);
    $p = function ($n) use ($c) {
        return $c['sent'] ? round(100 * $n / $c['sent']) . ' %' : '–';
    };
    echo '<h1>' . esc_html($c['subject']) . '</h1><p><span class="tag ' . esc_attr($c['status']) . '">' . esc_html(wuha_nl_status_label($c['status'])) . '</span> &nbsp; '
        . '<a href="' . esc_url(wuha_nl_post_url('wuha_nl_preview', ['id' => $id])) . '" target="_blank">Vorschau</a> · <a href="' . esc_url(wuha_nl_admin_url()) . '">Alle Newsletter</a></p>';
    echo '<div class="kpi"><div>Gesendet<b id="wnl-sent">' . (int) $c['sent'] . ' / ' . (int) $c['total'] . '</b></div><div>Fehler<b>' . (int) $c['failed'] . '</b></div>'
        . '<div>Geöffnet<b>' . $st['opens'] . '</b>' . $p($st['opens']) . '</div><div>Geklickt<b>' . $st['clicks'] . '</b>' . $p($st['clicks']) . '</div><div>Abgemeldet<b>' . $st['unsubs'] . '</b>' . $p($st['unsubs']) . '</div></div>';
    if ($c['status'] === 'sending') {
        echo '<p><b>Versand läuft.</b> Lass diese Seite offen, dann geht es schneller (' . (int) wuha_nl_opt('per_minute') . ' Mails pro Minute). Sonst sendet WordPress im Hintergrund weiter, sobald jemand das Dashboard oder die Seite aufruft. '
            . '<a href="' . esc_url(wuha_nl_post_url('wuha_nl_pause', ['id' => $id])) . '">Pausieren</a></p>';
        echo '<script>(function(){var n=' . wp_json_encode(wp_create_nonce('wuha_nl_tick')) . ';function t(){fetch(ajaxurl,{method:"POST",credentials:"same-origin",body:new URLSearchParams({action:"wuha_nl_tick",_n:n,id:"' . (int) $id . '"})}).then(function(r){return r.json()}).then(function(j){document.getElementById("wnl-sent").textContent=j.sent+" / "+j.total;if(j.status!=="sending")location.reload();else setTimeout(t,j.done?2000:8000);}).catch(function(){setTimeout(t,15000)});}t();})();</script>';
    }
    if ($c['status'] === 'paused') {
        echo '<p><b>Pausiert.</b> <a class="button" href="' . esc_url(wuha_nl_post_url('wuha_nl_resume', ['id' => $id])) . '">Weiter senden</a></p>';
    }
    $links = $wpdb->get_results($wpdb->prepare("SELECT url, COUNT(*) total, COUNT(DISTINCT subscriber_id) people FROM " . wuha_nl_t('events') . " WHERE campaign_id=%d AND type='click' GROUP BY url ORDER BY people DESC", $id), ARRAY_A);
    echo '<h2>Klicks pro Link</h2><table class="widefat striped"><thead><tr><th>Link</th><th>Personen</th><th>Klicks</th></tr></thead><tbody>';
    if (!$links) {
        echo '<tr><td colspan="3">Noch keine Klicks.</td></tr>';
    }
    foreach ($links as $l) {
        echo '<tr><td style="word-break:break-all">' . esc_html(remove_query_arg(['utm_source', 'utm_medium', 'utm_campaign'], $l['url'])) . '</td><td>' . (int) $l['people'] . '</td><td>' . (int) $l['total'] . '</td></tr>';
    }
    echo '</tbody></table>';
    $fails = $wpdb->get_results($wpdb->prepare("SELECT s.email, q.error FROM " . wuha_nl_t('queue') . " q JOIN " . wuha_nl_t('subscribers') . " s ON s.id=q.subscriber_id WHERE q.campaign_id=%d AND q.status='failed' LIMIT 100", $id), ARRAY_A);
    if ($fails) {
        echo '<h2>Fehler beim Senden</h2><table class="widefat striped"><tbody>';
        foreach ($fails as $f) {
            echo '<tr><td>' . esc_html($f['email']) . '</td><td>' . esc_html($f['error']) . '</td></tr>';
        }
        echo '</tbody></table><p><a class="button" href="' . esc_url(wuha_nl_post_url('wuha_nl_retry', ['id' => $id])) . '">Fehlgeschlagene erneut senden</a></p>';
    }
    echo '<p class="description" style="margin-top:16px">Öffnungen werden über ein unsichtbares Bild gezählt. Apple Mail lädt Bilder oft automatisch, Gmail-Nutzer mit blockierten Bildern zählen nicht. Die Zahl ist ein Richtwert.</p>';
}

/* ---------- subscribers ---------- */

function wuha_nl_page_subs()
{
    global $wpdb;
    $S = wuha_nl_t('subscribers');
    $SL = wuha_nl_t('subscriber_lists');
    $status = sanitize_key($_GET['status'] ?? '');
    $list = (int) ($_GET['list'] ?? 0);
    $q = sanitize_text_field(wp_unslash($_GET['s'] ?? ''));
    $paged = max(1, (int) ($_GET['paged'] ?? 1));
    $where = ['1=1'];
    if (in_array($status, WUHA_NL_STATUSES, true)) {
        $where[] = $wpdb->prepare('s.status=%s', $status);
    }
    if ($list) {
        $where[] = $wpdb->prepare("EXISTS (SELECT 1 FROM $SL l WHERE l.subscriber_id=s.id AND l.list_id=%d)", $list);
    }
    if ($q !== '') {
        $where[] = $wpdb->prepare('s.email LIKE %s', '%' . $wpdb->esc_like($q) . '%');
    }
    $w = implode(' AND ', $where);
    $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM $S s WHERE $w");
    $rows = $wpdb->get_results("SELECT s.* FROM $S s WHERE $w ORDER BY s.id DESC LIMIT 50 OFFSET " . (($paged - 1) * 50), ARRAY_A);
    $counts = wp_list_pluck($wpdb->get_results("SELECT status, COUNT(*) n FROM $S GROUP BY status", ARRAY_A), 'n', 'status');
    $lists = wuha_nl_lists();
    $lname = wp_list_pluck($lists, 'name', 'id');

    echo '<h1 class="wp-heading-inline">Abonnenten</h1> <a class="page-title-action" href="' . esc_url(wuha_nl_post_url('wuha_nl_export', ['status' => $status, 'list' => $list])) . '">CSV exportieren</a><hr class="wp-header-end">';
    echo '<ul class="subsubsub"><li><a href="' . esc_url(wuha_nl_admin_url('wuha-nl-subs')) . '"' . ($status ? '' : ' class="current"') . '>Alle <span class="count">(' . array_sum($counts) . ')</span></a></li>';
    foreach (WUHA_NL_STATUSES as $s) {
        echo '<li> | <a href="' . esc_url(wuha_nl_admin_url('wuha-nl-subs', ['status' => $s])) . '"' . ($status === $s ? ' class="current"' : '') . '>' . wuha_nl_status_label($s) . ' <span class="count">(' . (int) ($counts[$s] ?? 0) . ')</span></a></li>';
    }
    echo '</ul><form method="get" style="clear:both;padding-top:8px"><input type="hidden" name="page" value="wuha-nl-subs"><input type="hidden" name="status" value="' . esc_attr($status) . '">'
        . '<select name="list"><option value="0">Alle Listen</option>';
    foreach ($lists as $l) {
        echo '<option value="' . (int) $l['id'] . '"' . selected($list, (int) $l['id'], false) . '>' . esc_html($l['name']) . '</option>';
    }
    echo '</select> <input type="search" name="s" value="' . esc_attr($q) . '" placeholder="E-Mail suchen"> <button class="button">Filtern</button></form>';

    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('wuha_nl');
    echo '<input type="hidden" name="action" value="wuha_nl_bulk"><p><select name="bulk"><option value="">Aktion für Auswahl …</option><option value="subscribed">Status: Abonniert</option><option value="unsubscribed">Status: Abgemeldet</option><option value="bounced">Status: Unzustellbar</option><option value="resend">Bestätigungsmail erneut senden</option><option value="delete">Löschen</option></select> <button class="button" onclick="return confirm(\'Aktion ausführen?\')">Anwenden</button></p>';
    echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" onclick="document.querySelectorAll(\'.wnl-cb\').forEach(c=>c.checked=this.checked)"></td><th>E-Mail</th><th>Status</th><th>Listen</th><th>Sprache</th><th>Quelle</th><th>Angemeldet</th><th>Bestätigt</th></tr></thead><tbody>';
    if (!$rows) {
        echo '<tr><td colspan="8">Keine Abonnenten gefunden.</td></tr>';
    }
    foreach ($rows as $r) {
        $ls = $wpdb->get_col($wpdb->prepare("SELECT list_id FROM $SL WHERE subscriber_id=%d", $r['id']));
        echo '<tr><th class="check-column"><input type="checkbox" class="wnl-cb" name="ids[]" value="' . (int) $r['id'] . '"></th><td><b>' . esc_html($r['email']) . '</b>' . ($r['first_name'] ? '<br>' . esc_html(trim($r['first_name'] . ' ' . $r['last_name'])) : '') . '</td>'
            . '<td><span class="tag ' . esc_attr($r['status']) . '">' . esc_html(wuha_nl_status_label($r['status'])) . '</span></td>'
            . '<td>' . esc_html(implode(', ', array_map(function ($i) use ($lname) {
                return $lname[$i] ?? $i;
            }, $ls))) . '</td><td>' . esc_html(strtoupper($r['lang'])) . '</td><td>' . esc_html($r['source']) . '</td>'
            . '<td>' . esc_html(get_date_from_gmt($r['created_at'], 'd.m.Y H:i')) . '</td><td>' . ($r['confirmed_at'] ? esc_html(get_date_from_gmt($r['confirmed_at'], 'd.m.Y H:i')) : '–') . '</td></tr>';
    }
    echo '</tbody></table></form>';
    $pages = (int) ceil($total / 50);
    if ($pages > 1) {
        echo '<p>Seite: ';
        for ($i = 1; $i <= $pages; $i++) {
            echo $i === $paged ? "<b>$i</b> " : '<a href="' . esc_url(add_query_arg('paged', $i)) . '">' . $i . '</a> ';
        }
        echo '</p>';
    }

    echo '<div class="card"><h2>Aufräumen</h2><p>Unbestätigte Anmeldungen, die nach 7 Tagen nicht bestätigt wurden, sind fast immer Bots oder Tippfehler.</p>'
        . '<a class="button" href="' . esc_url(wuha_nl_post_url('wuha_nl_cleanup')) . '" onclick="return confirm(\'Alle Unbestätigten älter als 7 Tage löschen?\')">Unbestätigte älter als 7 Tage löschen</a></div>';

    echo '<div class="card"><h2>Abonnent hinzufügen</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('wuha_nl');
    echo '<input type="hidden" name="action" value="wuha_nl_add"><p><input type="email" name="email" required placeholder="E-Mail" class="regular-text"> <select name="list">';
    foreach ($lists as $l) {
        echo '<option value="' . (int) $l['id'] . '">' . esc_html($l['name']) . '</option>';
    }
    echo '</select> <select name="mode"><option value="confirm">Bestätigungsmail senden (empfohlen)</option><option value="direct">Direkt abonniert (Einwilligung liegt vor)</option></select> <button class="button button-primary">Hinzufügen</button></p></form></div>';

    echo '<div class="card"><h2>Import</h2><form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('wuha_nl');
    echo '<input type="hidden" name="action" value="wuha_nl_import"><p>CSV mit Spalte <code>email</code> (optional <code>first_name</code>, <code>last_name</code>, <code>status</code>, <code>lang</code>): <input type="file" name="csv" accept=".csv,text/csv"> in Liste <select name="list">';
    foreach ($lists as $l) {
        echo '<option value="' . (int) $l['id'] . '">' . esc_html($l['name']) . '</option>';
    }
    echo '</select> <button class="button">CSV importieren</button></p><p class="description">Nur Adressen importieren, die nachweislich eingewilligt haben. Ohne Spalte status gelten sie als „Abonniert“.</p></form>';
    echo '<p><a class="button button-primary" href="' . esc_url(wuha_nl_post_url('wuha_nl_mpimport')) . '" onclick="return confirm(\'Alle Abonnenten und Listen aus MailPoet übernehmen? Vorhandene Adressen werden aktualisiert.\')">Alles aus MailPoet übernehmen</a> <span class="description">Listen, Status, Anmelde- und Bestätigungsdaten werden 1:1 übernommen.</span></p></div>';
}

/* ---------- lists ---------- */

function wuha_nl_page_lists()
{
    global $wpdb;
    echo '<h1>Listen</h1><table class="widefat striped" style="max-width:800px"><thead><tr><th>Name</th><th>Sprache</th><th>Abonniert</th><th>Alle</th><th></th></tr></thead><tbody>';
    foreach (wuha_nl_lists() as $l) {
        $all = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . wuha_nl_t('subscriber_lists') . " WHERE list_id=%d", $l['id']));
        echo '<tr><td><a href="' . esc_url(wuha_nl_admin_url('wuha-nl-subs', ['list' => $l['id']])) . '"><b>' . esc_html($l['name']) . '</b></a></td><td>' . esc_html(strtoupper($l['lang'])) . '</td><td>' . count(wuha_nl_recipient_ids([$l['id']])) . '</td><td>' . $all . '</td>'
            . '<td>' . ($all ? '' : '<a class="pink" href="' . esc_url(wuha_nl_post_url('wuha_nl_ldel', ['id' => $l['id']])) . '" onclick="return confirm(\'Liste löschen?\')">Löschen</a>') . '</td></tr>';
    }
    echo '</tbody></table><p class="description">Website-Anmeldungen landen in der ersten Liste der gewählten Sprache (EN → English, DE → Deutsch).</p>';
    echo '<h2>Neue Liste</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('wuha_nl');
    echo '<input type="hidden" name="action" value="wuha_nl_ladd"><input name="name" required placeholder="Name, z.B. Presse" class="regular-text"> <select name="lang"><option value="en">EN</option><option value="de">DE</option></select> <button class="button button-primary">Anlegen</button></form>';
}

/* ---------- settings ---------- */

function wuha_nl_page_settings()
{
    $o = wuha_nl_opt();
    echo '<h1>Einstellungen</h1><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('wuha_nl');
    echo '<input type="hidden" name="action" value="wuha_nl_settings"><table class="form-table">'
        . '<tr><th>Anmeldungen von der Website</th><td><label><input type="radio" name="engine" value="mailpoet"' . checked($o['engine'], 'mailpoet', false) . '> über MailPoet</label><br><label><input type="radio" name="engine" value="own"' . checked($o['engine'], 'own', false) . '> <b>über WUHA Newsletter</b> (eigenes System)</label><p class="description">Erst umschalten, wenn die Testmail unten ankommt und die Abonnenten aus MailPoet übernommen sind.</p></td></tr>'
        . '<tr><th>Absender-Name</th><td><input name="from_name" value="' . esc_attr($o['from_name']) . '" class="regular-text"></td></tr>'
        . '<tr><th>Absender-E-Mail</th><td><input type="email" name="from_email" value="' . esc_attr($o['from_email']) . '" class="regular-text"><p class="description">Muss ein echtes Postfach bei world4you sein (gleich wie SMTP-Benutzer).</p></td></tr>'
        . '<tr><th>Antwort an</th><td><input type="email" name="reply_to" value="' . esc_attr($o['reply_to']) . '" class="regular-text"></td></tr>'
        . '<tr><th>Adresse im Footer</th><td><input name="address" value="' . esc_attr($o['address']) . '" class="large-text"><p class="description">Pflichtangabe (Impressum) in jeder Mail.</p></td></tr>'
        . '<tr><th colspan="2"><h2 style="margin:0">SMTP (world4you)</h2></th></tr>'
        . '<tr><th>Server</th><td><input name="smtp_host" value="' . esc_attr($o['smtp_host']) . '" class="regular-text"> Port <input name="smtp_port" value="' . (int) $o['smtp_port'] . '" size="4"> <select name="smtp_secure">'
        . '<option value="tls"' . selected($o['smtp_secure'], 'tls', false) . '>STARTTLS (587)</option><option value="ssl"' . selected($o['smtp_secure'], 'ssl', false) . '>SSL (465)</option><option value="none"' . selected($o['smtp_secure'], 'none', false) . '>keine</option></select></td></tr>'
        . '<tr><th>Benutzer</th><td><input name="smtp_user" value="' . esc_attr($o['smtp_user']) . '" class="regular-text" autocomplete="off"></td></tr>'
        . '<tr><th>Passwort</th><td><input type="password" name="smtp_pass" value="" placeholder="' . ($o['smtp_pass'] ? '•••••••• (gespeichert, leer lassen = behalten)' : '') . '" class="regular-text" autocomplete="new-password"></td></tr>'
        . '<tr><th>Mails pro Minute</th><td><input type="number" name="per_minute" min="1" max="200" value="' . (int) $o['per_minute'] . '"> <p class="description">world4you drosselt bei zu vielen Mails. 20 pro Minute = 1.200 pro Stunde ist sicher.</p></td></tr>'
        . '<tr><th>Öffnungen und Klicks messen</th><td><label><input type="checkbox" name="track" value="1"' . checked((int) $o['track'], 1, false) . '> ja (steht in der Datenschutzerklärung)</label></td></tr>'
        . '</table><p class="submit"><button class="button button-primary">Speichern</button></p></form>';
    echo '<div class="card"><h2>Testmail</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('wuha_nl');
    echo '<input type="hidden" name="action" value="wuha_nl_testsmtp"><input type="email" name="to" value="' . esc_attr(wp_get_current_user()->user_email) . '" class="regular-text"> <select name="lang"><option value="en">EN</option><option value="de">DE</option></select> <button class="button">Senden</button></form>'
        . '<p class="description">Sendet eine Muster-Mail im WUHA-Design über SMTP.</p></div>';
    echo '<div class="card"><h2>Zustellbarkeit</h2><p>Damit Mails nicht im Spam landen, im world4you-Kundenbereich für wuha.world prüfen: <b>SPF</b> (TXT-Eintrag mit world4you), <b>DKIM</b> aktiv, <b>DMARC</b> z.B. <code>v=DMARC1; p=none; rua=mailto:contact@wuha.world</code>. Bounces (unzustellbare Mails) kommen ins Absender-Postfach. Diese Adressen hier auf „Unzustellbar“ setzen.</p></div>';
}

/* ---------- handlers ---------- */

add_action('admin_post_wuha_nl_save', function () {
    global $wpdb;
    wuha_nl_guard();
    $id = (int) ($_POST['id'] ?? 0);
    $data = [
        'subject' => sanitize_text_field(wp_unslash($_POST['subject'] ?? '')),
        'preheader' => sanitize_text_field(wp_unslash($_POST['preheader'] ?? '')),
        'body' => wp_unslash($_POST['body'] ?? ''),
        'list_ids' => implode(',', array_map('intval', (array) ($_POST['lists'] ?? []))),
        'updated_at' => wuha_nl_now(),
    ];
    if ($id) {
        $c = wuha_nl_campaign($id);
        if (!$c || $c['status'] !== 'draft') {
            wuha_nl_back('wuha-nl', [], 'Newsletter ist schon verschickt.');
        }
        $wpdb->update(wuha_nl_t('campaigns'), $data, ['id' => $id]);
    } else {
        $wpdb->insert(wuha_nl_t('campaigns'), $data + ['created_at' => wuha_nl_now(), 'status' => 'draft']);
        $id = (int) $wpdb->insert_id;
    }
    $do = sanitize_key($_POST['do'] ?? 'save');
    if ($do === 'preview') {
        wuha_nl_preview_out($id);
    }
    if ($do === 'test') {
        $to = sanitize_email(wp_unslash($_POST['test_to'] ?? ''));
        $c = wuha_nl_campaign($id);
        $lang = 'en';
        foreach (wuha_nl_lists() as $l) {
            if (in_array((string) $l['id'], explode(',', $c['list_ids']), true)) {
                $lang = $l['lang'];
            }
        }
        $ok = is_email($to) && wuha_nl_mail($to, '[TEST] ' . $c['subject'], wuha_nl_build($c, ['id' => 0, 'lang' => $lang]), '', $err);
        wuha_nl_back('wuha-nl', ['edit' => $id], $ok ? "Testmail an $to gesendet." : 'Testmail fehlgeschlagen: ' . ($err ?: 'ungültige Adresse'));
    }
    if ($do === 'send') {
        if (!$data['list_ids']) {
            wuha_nl_back('wuha-nl', ['edit' => $id], 'Bitte mindestens eine Liste wählen.');
        }
        if (!wuha_nl_opt('smtp_user')) {
            wuha_nl_back('wuha-nl', ['edit' => $id], 'Erst SMTP unter Einstellungen einrichten.');
        }
        $n = wuha_nl_start($id);
        wuha_nl_process(5);
        wuha_nl_back('wuha-nl', ['stats' => $id], "Versand gestartet an $n Abonnenten.");
    }
    wuha_nl_back('wuha-nl', ['edit' => $id], 'Gespeichert.');
});

function wuha_nl_preview_out($id)
{
    $c = wuha_nl_campaign($id);
    if (!$c) {
        wp_die('Nicht gefunden.');
    }
    header('Content-Type: text/html; charset=utf-8');
    echo wuha_nl_build($c, ['id' => 0, 'lang' => 'en']);
    exit;
}

add_action('admin_post_wuha_nl_preview', function () {
    wuha_nl_guard();
    wuha_nl_preview_out((int) $_GET['id']);
});

add_action('admin_post_wuha_nl_dup', function () {
    global $wpdb;
    wuha_nl_guard();
    $c = wuha_nl_campaign((int) $_GET['id']);
    if ($c) {
        $wpdb->insert(wuha_nl_t('campaigns'), ['subject' => $c['subject'] . ' (Kopie)', 'preheader' => $c['preheader'], 'body' => $c['body'], 'list_ids' => $c['list_ids'], 'status' => 'draft', 'created_at' => wuha_nl_now(), 'updated_at' => wuha_nl_now()]);
        wuha_nl_back('wuha-nl', ['edit' => $wpdb->insert_id], 'Kopie angelegt.');
    }
    wuha_nl_back('wuha-nl');
});

add_action('admin_post_wuha_nl_cdel', function () {
    global $wpdb;
    wuha_nl_guard();
    $id = (int) $_GET['id'];
    $wpdb->delete(wuha_nl_t('campaigns'), ['id' => $id]);
    $wpdb->delete(wuha_nl_t('queue'), ['campaign_id' => $id]);
    $wpdb->delete(wuha_nl_t('events'), ['campaign_id' => $id]);
    wuha_nl_back('wuha-nl', [], 'Gelöscht.');
});

foreach (['pause' => 'paused', 'resume' => 'sending'] as $a => $st) {
    add_action('admin_post_wuha_nl_' . $a, function () use ($st) {
        global $wpdb;
        wuha_nl_guard();
        $id = (int) $_GET['id'];
        $wpdb->update(wuha_nl_t('campaigns'), ['status' => $st], ['id' => $id]);
        if ($st === 'sending' && !wp_next_scheduled('wuha_nl_cron')) {
            wp_schedule_event(time() + 60, 'wuha_nl_minute', 'wuha_nl_cron');
        }
        wuha_nl_back('wuha-nl', ['stats' => $id]);
    });
}

add_action('admin_post_wuha_nl_retry', function () {
    global $wpdb;
    wuha_nl_guard();
    $id = (int) $_GET['id'];
    $n = (int) $wpdb->query($wpdb->prepare("UPDATE " . wuha_nl_t('queue') . " SET status='pending', error='' WHERE campaign_id=%d AND status='failed'", $id));
    $wpdb->query($wpdb->prepare("UPDATE " . wuha_nl_t('campaigns') . " SET status='sending', failed=GREATEST(0,failed-%d) WHERE id=%d", $n, $id));
    if (!wp_next_scheduled('wuha_nl_cron')) {
        wp_schedule_event(time() + 60, 'wuha_nl_minute', 'wuha_nl_cron');
    }
    wuha_nl_back('wuha-nl', ['stats' => $id]);
});

add_action('wp_ajax_wuha_nl_tick', function () {
    if (!current_user_can('manage_options') || !wp_verify_nonce($_POST['_n'] ?? '', 'wuha_nl_tick')) {
        wp_send_json_error(null, 403);
    }
    $done = wuha_nl_process(10);
    $c = wuha_nl_campaign((int) $_POST['id']);
    wp_send_json(['done' => $done, 'sent' => (int) $c['sent'], 'total' => (int) $c['total'], 'status' => $c['status']]);
});

add_action('admin_post_wuha_nl_bulk', function () {
    wuha_nl_guard();
    $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
    $act = sanitize_key($_POST['bulk'] ?? '');
    $n = 0;
    foreach ($ids as $id) {
        if ($act === 'delete') {
            wuha_nl_delete($id);
        } elseif ($act === 'resend') {
            $s = wuha_nl_get('id', $id);
            if ($s && $s['status'] === 'unconfirmed') {
                wuha_nl_send_confirm($s);
            }
        } else {
            wuha_nl_set_status($id, $act);
        }
        $n++;
    }
    wp_safe_redirect(add_query_arg('msg', rawurlencode("$n Abonnenten bearbeitet."), wp_get_referer() ?: wuha_nl_admin_url('wuha-nl-subs')));
    exit;
});

add_action('admin_post_wuha_nl_cleanup', function () {
    global $wpdb;
    wuha_nl_guard();
    $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM " . wuha_nl_t('subscribers') . " WHERE status='unconfirmed' AND created_at < %s", gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS)));
    foreach ($ids as $id) {
        wuha_nl_delete($id);
    }
    wuha_nl_back('wuha-nl-subs', [], count($ids) . ' unbestätigte Anmeldungen gelöscht.');
});

add_action('admin_post_wuha_nl_add', function () {
    global $wpdb;
    wuha_nl_guard();
    $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
    $lid = (int) ($_POST['list'] ?? 0);
    if (!is_email($email)) {
        wuha_nl_back('wuha-nl-subs', [], 'Ungültige E-Mail.');
    }
    $lang = $wpdb->get_var($wpdb->prepare("SELECT lang FROM " . wuha_nl_t('lists') . " WHERE id=%d", $lid)) ?: 'en';
    $direct = ($_POST['mode'] ?? '') === 'direct';
    $row = wuha_nl_upsert($email, $lang, [$lid], $direct ? 'subscribed' : 'unconfirmed', 'admin');
    if (!$direct && $row['status'] === 'unconfirmed') {
        wuha_nl_send_confirm($row);
    }
    wuha_nl_back('wuha-nl-subs', [], $direct ? "$email hinzugefügt." : "Bestätigungsmail an $email gesendet.");
});

add_action('admin_post_wuha_nl_export', function () {
    global $wpdb;
    wuha_nl_guard();
    $S = wuha_nl_t('subscribers');
    $where = '1=1';
    $status = sanitize_key($_GET['status'] ?? '');
    if (in_array($status, WUHA_NL_STATUSES, true)) {
        $where .= $wpdb->prepare(' AND s.status=%s', $status);
    }
    if (!empty($_GET['list'])) {
        $where .= $wpdb->prepare(' AND EXISTS (SELECT 1 FROM ' . wuha_nl_t('subscriber_lists') . ' l WHERE l.subscriber_id=s.id AND l.list_id=%d)', (int) $_GET['list']);
    }
    $lname = wp_list_pluck(wuha_nl_lists(), 'name', 'id');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="wuha-newsletter-' . gmdate('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['email', 'first_name', 'last_name', 'status', 'lang', 'lists', 'source', 'created_at', 'confirmed_at', 'confirmed_ip', 'unsubscribed_at']);
    foreach ($wpdb->get_results("SELECT s.* FROM $S s WHERE $where ORDER BY s.id", ARRAY_A) as $r) {
        $ls = $wpdb->get_col($wpdb->prepare("SELECT list_id FROM " . wuha_nl_t('subscriber_lists') . " WHERE subscriber_id=%d", $r['id']));
        fputcsv($out, [$r['email'], $r['first_name'], $r['last_name'], $r['status'], $r['lang'], implode('|', array_map(function ($i) use ($lname) {
            return $lname[$i] ?? $i;
        }, $ls)), $r['source'], $r['created_at'], $r['confirmed_at'], $r['confirmed_ip'], $r['unsubscribed_at']]);
    }
    exit;
});

add_action('admin_post_wuha_nl_import', function () {
    global $wpdb;
    wuha_nl_guard();
    $lid = (int) ($_POST['list'] ?? 0);
    $lang = $wpdb->get_var($wpdb->prepare("SELECT lang FROM " . wuha_nl_t('lists') . " WHERE id=%d", $lid)) ?: 'en';
    $f = $_FILES['csv']['tmp_name'] ?? '';
    if (!$f || !is_uploaded_file($f)) {
        wuha_nl_back('wuha-nl-subs', [], 'Keine Datei.');
    }
    $h = fopen($f, 'r');
    $first = fgets($h);
    $sep = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
    $head = array_map(function ($x) {
        return strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $x), " \"'"));
    }, str_getcsv(trim($first), $sep));
    $ei = array_search('email', $head, true);
    if ($ei === false) {
        $ei = 0;
        rewind($h);
    }
    $n = 0;
    while (($row = fgetcsv($h, 0, $sep)) !== false) {
        $email = sanitize_email($row[$ei] ?? '');
        if (!is_email($email)) {
            continue;
        }
        $get = function ($k) use ($head, $row) {
            $i = array_search($k, $head, true);
            return $i === false ? '' : trim((string) ($row[$i] ?? ''));
        };
        $st = $get('status');
        $st = in_array($st, WUHA_NL_STATUSES, true) ? $st : 'subscribed';
        $lg = in_array($get('lang'), ['en', 'de'], true) ? $get('lang') : $lang;
        wuha_nl_upsert($email, $lg, [$lid], $st, 'import', array_filter(['first_name' => $get('first_name'), 'last_name' => $get('last_name')]));
        $n++;
    }
    wuha_nl_back('wuha-nl-subs', [], "$n Adressen importiert.");
});

add_action('admin_post_wuha_nl_mpimport', function () {
    wuha_nl_guard();
    $n = wuha_nl_import_mailpoet();
    wuha_nl_back('wuha-nl-subs', [], is_wp_error($n) ? $n->get_error_message() : "$n Abonnenten aus MailPoet übernommen.");
});

add_action('admin_post_wuha_nl_ladd', function () {
    global $wpdb;
    wuha_nl_guard();
    $wpdb->insert(wuha_nl_t('lists'), ['name' => sanitize_text_field(wp_unslash($_POST['name'] ?? 'Liste')), 'lang' => ($_POST['lang'] ?? '') === 'de' ? 'de' : 'en', 'created_at' => wuha_nl_now()]);
    wuha_nl_back('wuha-nl-lists', [], 'Liste angelegt.');
});

add_action('admin_post_wuha_nl_ldel', function () {
    global $wpdb;
    wuha_nl_guard();
    $id = (int) $_GET['id'];
    if (!(int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . wuha_nl_t('subscriber_lists') . " WHERE list_id=%d", $id))) {
        $wpdb->delete(wuha_nl_t('lists'), ['id' => $id]);
    }
    wuha_nl_back('wuha-nl-lists', [], 'Liste gelöscht.');
});

add_action('admin_post_wuha_nl_settings', function () {
    wuha_nl_guard();
    $o = wuha_nl_opt();
    $p = wp_unslash($_POST);
    $new = [
        'engine' => ($p['engine'] ?? '') === 'own' ? 'own' : 'mailpoet',
        'from_name' => sanitize_text_field($p['from_name'] ?? 'WUHA'),
        'from_email' => sanitize_email($p['from_email'] ?? ''),
        'reply_to' => sanitize_email($p['reply_to'] ?? ''),
        'address' => sanitize_text_field($p['address'] ?? ''),
        'smtp_host' => sanitize_text_field($p['smtp_host'] ?? ''),
        'smtp_port' => (int) ($p['smtp_port'] ?? 587),
        'smtp_secure' => in_array($p['smtp_secure'] ?? '', ['tls', 'ssl', 'none'], true) ? $p['smtp_secure'] : 'tls',
        'smtp_user' => sanitize_text_field($p['smtp_user'] ?? ''),
        'smtp_pass' => ($p['smtp_pass'] ?? '') !== '' ? (string) $p['smtp_pass'] : $o['smtp_pass'],
        'per_minute' => max(1, min(200, (int) ($p['per_minute'] ?? 20))),
        'track' => empty($p['track']) ? 0 : 1,
    ];
    update_option('wuha_nl_settings', $new, false);
    wuha_nl_back('wuha-nl-settings', [], 'Gespeichert.');
});

add_action('admin_post_wuha_nl_testsmtp', function () {
    wuha_nl_guard();
    $to = sanitize_email(wp_unslash($_POST['to'] ?? ''));
    $sub = ['id' => 0, 'email' => $to, 'lang' => ($_POST['lang'] ?? '') === 'de' ? 'de' : 'en', 'token' => str_repeat('0', 32)];
    // send the sample without touching the database
    $de = $sub['lang'] === 'de';
    $html = wuha_nl_render('<h1>' . ($de ? 'Testmail' : 'Test email') . '</h1><p>' . ($de ? 'SMTP funktioniert. So sieht eine WUHA-Mail aus.' : 'SMTP works. This is how a WUHA email looks.') . '</p>[button url="https://www.wuha.world/"]www.wuha.world[/button]', ['lang' => $sub['lang'], 'title' => 'Test', 'preheader' => 'SMTP test', 'unsub' => '']);
    $ok = is_email($to) && wuha_nl_mail($to, 'WUHA Newsletter: Testmail', $html, '', $err);
    wuha_nl_back('wuha-nl-settings', [], $ok ? "Testmail an $to gesendet. Kommt sie an (auch Spam-Ordner prüfen)?" : 'Fehler: ' . ($err ?: 'ungültige Adresse'));
});
