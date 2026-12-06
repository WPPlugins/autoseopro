<?php
/**
 * Plugin Name: AutoSeoPro.ai
 * Description: Connects this site to AutoSeoPro.ai for one-click AI SEO content publishing.
 * Version: 1.24.5
 * Author: AutoSeoPro.ai
 * Author URI: https://autoseopro.ai
 * Requires at least: 5.7
 * Requires PHP: 7.2
 * License: GPLv2 or later
 * Text Domain: autoseopro
 */
if (!defined('ABSPATH')) { exit; }

// Prevent duplicate-install conflicts if a SECOND, DIFFERENT plugin file also
// defines this function name (re-uploaded under a different folder, or a
// stray leftover copy). Checking function_exists() alone is unreliable: a
// stale PHP opcode cache (very common on shared hosting) can keep an OLDER
// COPY OF THIS SAME FILE'S bytecode alive in memory for a request or two
// after a fresh upload replaces it on disk — that stale copy's own
// definition of this function then makes the guard fire against itself,
// permanently hiding the real plugin's menu/settings with no actual
// duplicate present. Cross-check against WordPress's own live plugin
// registry (never opcode-cached) before ever bailing out: only refuse to
// load if some OTHER active plugin file — not this one — defines the name.
if (function_exists('autoseopro_plugin_activate')) {
    $autoseopro_this_plugin = plugin_basename(__FILE__);
    $autoseopro_conflicting_plugin = null;
    if (function_exists('get_plugins') && function_exists('is_plugin_active')) {
        foreach (array_keys(get_plugins()) as $autoseopro_candidate) {
            if ($autoseopro_candidate !== $autoseopro_this_plugin && is_plugin_active($autoseopro_candidate)) {
                $autoseopro_plugin_file = trailingslashit(WP_PLUGIN_DIR) . $autoseopro_candidate;
                if (is_readable($autoseopro_plugin_file) && strpos((string) file_get_contents($autoseopro_plugin_file, false, null, 0, 8192), 'autoseopro_plugin_activate') !== false) {
                    $autoseopro_conflicting_plugin = $autoseopro_candidate;
                    break;
                }
            }
        }
    }
    if ($autoseopro_conflicting_plugin !== null) {
        add_action('admin_notices', function () use ($autoseopro_conflicting_plugin) {
            echo '<div class="notice notice-error"><p><strong>AutoSeoPro.ai</strong> conflicts with another active plugin (' . esc_html($autoseopro_conflicting_plugin) . ') that defines the same functions. Deactivate the other one first.</p></div>';
        });
        return;
    }
    // No other active plugin actually defines this — the function-table hit
    // was a stale cache of THIS file. Proceed; redefining the same functions
    // with the same bodies is harmless (PHP would fatal on a REAL redefinition
    // attempt, which cannot happen here since we're returning before that).
}


// Another copy of this plugin from its former folder (autoseopro)? Then this one waits.
$autoseopro_sibling_active = '';
$autoseopro_active_list = (array) get_option('active_plugins', array());
if (is_multisite()) { $autoseopro_active_list = array_merge($autoseopro_active_list, array_keys((array) get_site_option('active_sitewide_plugins', array()))); }
foreach (array('rankora-seo/rankora-seo.php', 'autoseopro/autoseopro.php') as $autoseopro_sibling) {
    if ($autoseopro_sibling !== plugin_basename(__FILE__) && in_array($autoseopro_sibling, $autoseopro_active_list, true)) { $autoseopro_sibling_active = $autoseopro_sibling; }
}
if ($autoseopro_sibling_active !== '') {
    add_action('admin_notices', function () use ($autoseopro_sibling_active) {
        if (!current_user_can('activate_plugins')) { return; }
        echo '<div class="notice notice-warning"><p><strong>AutoSeoPro.ai</strong> is installed twice. Deactivate the old AutoSeoPro.ai plugin first (' . esc_html($autoseopro_sibling_active) . '), then activate this one. Until then this new copy waits and does nothing, and the old one keeps working. Your connection and settings carry over, nothing needs to be reconnected. Once the new plugin is active you can delete the old one from the Plugins list; nothing is deleted automatically.</p></div>';
    });
} else {
define('AUTOSEOPRO_CONNECT_URL', 'https://autoseopro.ai/api/plugin/connect');
define('AUTOSEOPRO_PENDING_URL', 'https://autoseopro.ai/api/plugin/pending-articles');
define('AUTOSEOPRO_CALLBACK_URL', 'https://autoseopro.ai/api/plugin/publish-callback');
define('AUTOSEOPRO_EVENT_URL', 'https://autoseopro.ai/api/plugin/event');
define('AUTOSEOPRO_STATUS_URL', 'https://autoseopro.ai/api/plugin/wp-status');
define('AUTOSEOPRO_CONNECTIONS_URL', 'https://autoseopro.ai/connections');
define('AUTOSEOPRO_AUTHORIZE_URL', 'https://autoseopro.ai/api/plugin/authorize');
define('AUTOSEOPRO_PREPAIRED_CODE', '');
define('AUTOSEOPRO_PLUGIN_VERSION', '1.24.5');
define('AUTOSEOPRO_PLUGIN_SLUG', 'autoseopro');
define('AUTOSEOPRO_PLUGIN_NAME', 'AutoSeoPro.ai');
define('AUTOSEOPRO_PLUGIN_AUTHOR', 'AutoSeoPro.ai');

/* ============================================================
 * SECURE CONNECT — pair this site and exchange
 * with a one-time connection code generated in the AutoSeoPro.ai dashboard.
 * ============================================================ */
function autoseopro_plugin_activate() {
    // A download from the dashboard carries a one-time code for this site:
    // use it so the plugin connects itself. Never overwrite a live pairing.
    if (!get_option('autoseopro_connected_at') && trim((string) get_option('autoseopro_connection_code', '')) === '' && AUTOSEOPRO_PREPAIRED_CODE !== '') {
        update_option('autoseopro_connection_code', AUTOSEOPRO_PREPAIRED_CODE);
    }
    if (trim((string) get_option('autoseopro_connection_code', '')) !== '') {
        autoseopro_connect_site();
    }
}
register_activation_hook(__FILE__, 'autoseopro_plugin_activate');


function autoseopro_connect_site() {
    if (!current_user_can('manage_options')) { return; }
    $connection_code = trim((string) get_option('autoseopro_connection_code', ''));
    if ($connection_code === '') {
        set_transient('autoseopro_notice', array('type' => 'error', 'msg' => 'A one-time connection code from AutoSeoPro.ai is required.'), 30);
        return;
    }
    $user_id = get_current_user_id();
    $user = get_userdata($user_id);
    if (!$user) { return; }

    $response = wp_remote_post(AUTOSEOPRO_CONNECT_URL, array(
        'method'  => 'POST',
        'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
        'body'    => wp_json_encode(array(
            'user_name'       => $user->user_login,
            'gateway'         => true,
            'site_url'        => get_site_url(),
            'connection_code' => $connection_code,
        )),
        'data_format' => 'body',
        'timeout' => 15,
        'redirection' => 0,
        'limit_response_size' => 4096,
        'sslverify' => true,
    ));

    if (is_wp_error($response)) {
        set_transient('autoseopro_notice', array('type' => 'error', 'msg' => 'Could not reach AutoSeoPro.ai: ' . $response->get_error_message()), 30);
        return;
    }
    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (wp_remote_retrieve_response_code($response) !== 200 || !is_array($body) || !isset($body['ok']) || $body['ok'] !== true || !isset($body['site_id'], $body['plugin_token']) || !is_string($body['site_id']) || !is_string($body['plugin_token']) || $body['site_id'] === '' || $body['plugin_token'] === '' || !empty($body['domain_mismatch'])) {
        $err = isset($body['error']) ? $body['error'] : 'Unknown error';
        set_transient('autoseopro_notice', array('type' => 'error', 'msg' => 'AutoSeoPro.ai could not connect this site: ' . $err), 30);
        return;
    }

    update_option('autoseopro_connected_at', gmdate('Y-m-d H:i'));
    update_option('autoseopro_connected_site', isset($body['site']) ? $body['site'] : home_url());
    // Calls from AutoSeoPro.ai run as the administrator who connected the site (also used for cron publishing).
    update_option('autoseopro_default_author_id', (int) $user_id);
    update_option('autoseopro_plugin_token', sanitize_text_field($body['plugin_token']));
    update_option('autoseopro_site_id', sanitize_text_field($body['site_id']));
    if (isset($body['autofix_key'])) { autoseopro_af_store_key($body['autofix_key']); } // signs the app's calls from now on
    delete_transient('autoseopro_connection_health');
    delete_transient('autoseopro_connection_test_cooldown');
    delete_option('autoseopro_connection_code'); // consumed one-time code must not be reused
    set_transient('autoseopro_notice', array('type' => 'success', 'msg' => 'Connected to AutoSeoPro.ai as ' . (isset($body['site']) ? $body['site'] : home_url()) . '.'), 30);
}

function autoseopro_disconnect_site() {
    if (!current_user_can('manage_options')) { return; }
    delete_option('autoseopro_connected_at');
    delete_option('autoseopro_connected_site');
    delete_option('autoseopro_plugin_token');
    delete_option('autoseopro_site_id');
    delete_option('autoseopro_default_author_id');
    delete_option('autoseopro_connection_code');
    delete_option('autoseopro_indexnow_key');
    delete_option('autoseopro_autofix_key');
    if (function_exists('autoseopro_fx_forget')) { autoseopro_fx_forget(); }
    delete_transient('autoseopro_connection_health');
    delete_transient('autoseopro_connection_test_cooldown');
}
/** Non-publishing, bounded check of the saved site's current backend pairing. */
function autoseopro_check_connection($force = false) {
    if (!current_user_can('manage_options')) { return array('state' => 'unverified'); }
    $site_id = (string) get_option('autoseopro_site_id', '');
    $token = (string) get_option('autoseopro_plugin_token', '');
    $site_url = get_site_url();
    if ($site_id === '' || $token === '') { return array('state' => 'reconnect_required'); }
    $binding = hash('sha256', $site_id . '|' . $token . '|' . $site_url . '|' . AUTOSEOPRO_STATUS_URL);
    $cached = get_transient('autoseopro_connection_health');
    if (is_array($cached) && isset($cached['binding']) && hash_equals($binding, $cached['binding']) && (!$force || get_transient('autoseopro_connection_test_cooldown') === $binding)) {
        return $cached;
    }
    set_transient('autoseopro_connection_test_cooldown', $binding, 30);
    $response = wp_remote_post(AUTOSEOPRO_STATUS_URL, array(
        'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
        'body' => wp_json_encode(array('site_id' => $site_id, 'site_url' => $site_url, 'plugin_token' => $token)),
        'timeout' => 5,
        'redirection' => 0,
        'limit_response_size' => 4096,
        'sslverify' => true,
    ));
    $state = 'unreachable';
    if (!is_wp_error($response)) {
        $code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if ($code === 200 && is_array($body) && isset($body['connected'], $body['site_id']) && $body['connected'] === true && $body['site_id'] === $site_id) {
            $state = 'connected';
        } elseif (in_array($code, array(401, 403), true) && is_array($body) && isset($body['error']) && $body['error'] === 'reconnect_required') {
            $state = 'reconnect_required';
        }
    }
    $result = array('state' => $state, 'checked_at' => time(), 'binding' => $binding);
    set_transient('autoseopro_connection_health', $result, $state === 'connected' ? DAY_IN_SECONDS : 60);
    return $result;
}

// First administrator visit each day checks the pairing; cached thereafter.
// This never runs on public page views or submits articles for publication.
add_action('admin_init', function () {
    if (current_user_can('manage_options') && get_option('autoseopro_connected_at')) { autoseopro_check_connection(); }
});

// Existing connected installations gain a safe cron author after updating the
// plugin, without forcing a disconnect/reconnect. This runs only in wp-admin
// for an authenticated administrator and never changes the author afterward.
add_action('admin_init', function () {
    if (!current_user_can('manage_options')) { return; }
    if (trim((string) get_option('autoseopro_connected_at', '')) === '') { return; }
    if ((int) get_option('autoseopro_default_author_id', 0) > 0) { return; }
    $user_id = get_current_user_id();
    if ($user_id > 0 && user_can($user_id, 'edit_posts')) {
        update_option('autoseopro_default_author_id', (int) $user_id);
    }
});

/* ============================================================
 * SETTINGS PAGE — top-level "AutoSeoPro.ai" menu in the admin
 * sidebar (plus the classic Settings submenu as an alias), so the
 * connect screen is impossible to miss after activation.
 * ============================================================ */
add_action('admin_menu', function () {
    add_menu_page('AutoSeoPro.ai', 'AutoSeoPro.ai', 'manage_options', 'autoseopro-settings', 'autoseopro_settings_page_html', 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIyMCIgaGVpZ2h0PSIyMCIgdmlld0JveD0iMTQgMjAgOTIgODAiIGZpbGw9IiNhN2FhYWQiPjxwb2x5Z29uIHBvaW50cz0iMzIuOTggOTIuMzMgNjAuOTggMzIuMzMgNTEuMDIgMjcuNjcgMjMuMDIgODcuNjciLz48cG9seWdvbiBwb2ludHM9IjUxLjAyIDMyLjMzIDY1LjAyIDYyLjMzIDc0Ljk4IDU3LjY3IDYwLjk4IDI3LjY3Ii8+PHBvbHlnb24gcG9pbnRzPSI2MS42NSA3OC4xMSA3OS42NSA2Mi4xMSA3Mi4zNSA1My44OSA1NC4zNSA2OS44OSIvPjxwb2x5Z29uIHBvaW50cz0iODAuMTEgNjEuNjUgOTYuMTEgNDMuNjUgODcuODkgMzYuMzUgNzEuODkgNTQuMzUiLz48cG9seWdvbiBwb2ludHM9Ijc4IDQzLjUgOTQgNDMuNSA5NCAzMi41IDc4IDMyLjUiLz48cG9seWdvbiBwb2ludHM9Ijg4LjUgMzggODguNSA1NCA5OS41IDU0IDk5LjUgMzgiLz48Y2lyY2xlIGN4PSIyOCIgY3k9IjkwIiByPSI1LjUiLz48Y2lyY2xlIGN4PSI1NiIgY3k9IjMwIiByPSI1LjUiLz48Y2lyY2xlIGN4PSI3MCIgY3k9IjYwIiByPSI1LjUiLz48Y2lyY2xlIGN4PSI1OCIgY3k9Ijc0IiByPSI1LjUiLz48Y2lyY2xlIGN4PSI3NiIgY3k9IjU4IiByPSI1LjUiLz48Y2lyY2xlIGN4PSI5MiIgY3k9IjQwIiByPSI1LjUiLz48Y2lyY2xlIGN4PSI3OCIgY3k9IjM4IiByPSI1LjUiLz48Y2lyY2xlIGN4PSI5NCIgY3k9IjM4IiByPSI1LjUiLz48Y2lyY2xlIGN4PSI5NCIgY3k9IjU0IiByPSI1LjUiLz48L3N2Zz4=', 66);
    // Keep the old Settings -> entry working for anyone following older docs.
    add_options_page('AutoSeoPro.ai', 'AutoSeoPro.ai', 'manage_options', 'autoseopro-settings-alias', function () {
        wp_safe_redirect(admin_url('admin.php?page=autoseopro-settings'));
        exit;
    });
});

/* "Settings" action link on the Plugins list row. */
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=autoseopro-settings')) . '">' . esc_html__('Settings', 'autoseopro') . '</a>');
    return $links;
});



function autoseopro_settings_page_html() {
    if (!current_user_can('manage_options')) { return; }

    if (isset($_POST['autoseopro_settings_submitted'])) {
        check_admin_referer('autoseopro_settings');
        update_option('autoseopro_enable_meta_sync', isset($_POST['autoseopro_enable_meta_sync']) ? '1' : '0');
        echo '<div class="updated"><p>Settings saved.</p></div>';
    }
    // Back from "Connect automatically": accept the code only with the state
    // this admin was given, once, then forget the state.
    if (isset($_GET['autoseopro_state']) && (isset($_GET['autoseopro_code']) || isset($_GET['autoseopro_error']))) {
        $state_key = 'autoseopro_connect_state_' . get_current_user_id();
        $expected_state = (string) get_transient($state_key);
        $given_state = sanitize_text_field(wp_unslash($_GET['autoseopro_state']));
        $given_code = isset($_GET['autoseopro_code']) ? strtoupper(sanitize_text_field(wp_unslash($_GET['autoseopro_code']))) : '';
        if ($expected_state === '' || !hash_equals($expected_state, $given_state)) {
            set_transient('autoseopro_notice', array('type' => 'error', 'msg' => 'This connection link has expired. Click Connect automatically again.'), 30);
        } elseif (isset($_GET['autoseopro_error'])) {
            delete_transient($state_key);
            set_transient('autoseopro_notice', array('type' => 'warning', 'msg' => 'Connection cancelled.'), 30);
        } elseif (preg_match('/^RK-[A-F0-9]{4}-[A-F0-9]{4}-[A-F0-9]{4}$/', $given_code)) {
            delete_transient($state_key);
            update_option('autoseopro_connection_code', $given_code);
            autoseopro_connect_site();
        }
    }
    if (isset($_POST['autoseopro_connect'])) {
        check_admin_referer('autoseopro_connect');
        update_option('autoseopro_connection_code', sanitize_text_field(wp_unslash(isset($_POST['autoseopro_connection_code']) ? $_POST['autoseopro_connection_code'] : '')));
        autoseopro_connect_site();
    }
    if (isset($_POST['autoseopro_reconnect'])) {
        check_admin_referer('autoseopro_reconnect');
        autoseopro_connect_site();
    }
    if (isset($_POST['autoseopro_disconnect'])) {
        check_admin_referer('autoseopro_disconnect');
        autoseopro_disconnect_site();
        echo '<div class="updated"><p>' . esc_html__('Local connection removed. Disconnect this integration in the AutoSeoPro.ai dashboard too.', 'autoseopro') . '</p></div>';
    }
    if (isset($_POST['autoseopro_test_connection'])) {
        check_admin_referer('autoseopro_test_connection');
        autoseopro_check_connection(true);
    }

    $notice = get_transient('autoseopro_notice');
    delete_transient('autoseopro_notice');
    $connected_at = get_option('autoseopro_connected_at');
    $connected_site = get_option('autoseopro_connected_site');
    $health = $connected_at ? autoseopro_check_connection() : array('state' => 'unverified');
    $enable_meta_sync = get_option('autoseopro_enable_meta_sync', '1');
    ?>
    <div class="wrap">
        <h1><img src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIyMCIgaGVpZ2h0PSIyMCIgdmlld0JveD0iMTQgMjAgOTIgODAiIGZpbGw9IiM1QjRGRTkiPjxwb2x5Z29uIHBvaW50cz0iMzIuOTggOTIuMzMgNjAuOTggMzIuMzMgNTEuMDIgMjcuNjcgMjMuMDIgODcuNjciLz48cG9seWdvbiBwb2ludHM9IjUxLjAyIDMyLjMzIDY1LjAyIDYyLjMzIDc0Ljk4IDU3LjY3IDYwLjk4IDI3LjY3Ii8+PHBvbHlnb24gcG9pbnRzPSI2MS42NSA3OC4xMSA3OS42NSA2Mi4xMSA3Mi4zNSA1My44OSA1NC4zNSA2OS44OSIvPjxwb2x5Z29uIHBvaW50cz0iODAuMTEgNjEuNjUgOTYuMTEgNDMuNjUgODcuODkgMzYuMzUgNzEuODkgNTQuMzUiLz48cG9seWdvbiBwb2ludHM9Ijc4IDQzLjUgOTQgNDMuNSA5NCAzMi41IDc4IDMyLjUiLz48cG9seWdvbiBwb2ludHM9Ijg4LjUgMzggODguNSA1NCA5OS41IDU0IDk5LjUgMzgiLz48Y2lyY2xlIGN4PSIyOCIgY3k9IjkwIiByPSI1LjUiLz48Y2lyY2xlIGN4PSI1NiIgY3k9IjMwIiByPSI1LjUiLz48Y2lyY2xlIGN4PSI3MCIgY3k9IjYwIiByPSI1LjUiLz48Y2lyY2xlIGN4PSI1OCIgY3k9Ijc0IiByPSI1LjUiLz48Y2lyY2xlIGN4PSI3NiIgY3k9IjU4IiByPSI1LjUiLz48Y2lyY2xlIGN4PSI5MiIgY3k9IjQwIiByPSI1LjUiLz48Y2lyY2xlIGN4PSI3OCIgY3k9IjM4IiByPSI1LjUiLz48Y2lyY2xlIGN4PSI5NCIgY3k9IjM4IiByPSI1LjUiLz48Y2lyY2xlIGN4PSI5NCIgY3k9IjU0IiByPSI1LjUiLz48L3N2Zz4=" alt="" width="28" height="28" style="vertical-align:middle;margin-inline-end:8px"> AutoSeoPro.ai</h1>
        <?php if ($notice): ?>
            <div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible"><p><?php echo esc_html($notice['msg']); ?></p></div>
        <?php endif; ?>

        <?php if ($connected_at): ?>
            <div class="notice notice-<?php echo $health['state'] === 'connected' ? 'success' : 'warning'; ?>"><p>
                <?php if ($health['state'] === 'connected'): ?>
                    <strong><?php echo esc_html__('Backend pairing verified', 'autoseopro'); ?></strong>
                    <?php echo esc_html($connected_site); ?>.
                    <?php echo esc_html__('This checks the pairing, not a successful article publication.', 'autoseopro'); ?>
                <?php elseif ($health['state'] === 'reconnect_required'): ?>
                    <strong><?php echo esc_html__('Connection expired or removed. Re-pair this website using a new code from the correct AutoSeoPro.ai site.', 'autoseopro'); ?></strong>
                <?php else: ?>
                    <strong><?php echo esc_html__('Connection could not be verified. The server may be unavailable; your saved pairing has not been erased. Try testing again.', 'autoseopro'); ?></strong>
                <?php endif; ?>
                <?php if (isset($health['checked_at'])): ?>
                    <?php
                    // translators: %s: date and time in UTC of the last connection check.
                    echo esc_html(sprintf(__('Last checked: %s UTC. Results are cached for up to one day; manual tests are limited to once per 30 seconds.', 'autoseopro'), gmdate('Y-m-d H:i:s', $health['checked_at'])));
                    ?>
                <?php endif; ?>
            </p></div>
            <form method="POST">
                <?php wp_nonce_field('autoseopro_test_connection'); ?>
                <?php submit_button(__('Test connection', 'autoseopro'), 'secondary', 'autoseopro_test_connection', false); ?>
            </form>
            <form method="POST">
                <?php wp_nonce_field('autoseopro_disconnect'); ?>
                <?php submit_button('Disconnect', 'secondary', 'autoseopro_disconnect', false); ?>
            </form>
        <?php endif; ?>
        <?php if (!$connected_at || $health['state'] === 'reconnect_required'): ?>
            <?php
                // One click: the dashboard asks the admin to confirm and sends
                // them back here with a one-time code bound to this host.
                $state_key = 'autoseopro_connect_state_' . get_current_user_id();
                $autoseopro_state = (string) get_transient($state_key);
                if ($autoseopro_state === '') {
                    $autoseopro_state = wp_generate_password(32, false, false);
                    set_transient($state_key, $autoseopro_state, 20 * MINUTE_IN_SECONDS);
                }
                $autoseopro_authorize_link = add_query_arg(array(
                    'host'   => rawurlencode((string) wp_parse_url(home_url(), PHP_URL_HOST)),
                    'return' => rawurlencode(admin_url('admin.php?page=autoseopro-settings')),
                    'state'  => rawurlencode($autoseopro_state),
                ), AUTOSEOPRO_AUTHORIZE_URL);
                // Fallback: the page that mints a code to paste by hand.
                $autoseopro_connect_link = add_query_arg(
                    array('host' => rawurlencode(wp_parse_url(home_url(), PHP_URL_HOST)), 'from' => 'plugin'),
                    AUTOSEOPRO_CONNECTIONS_URL
                );
            ?>
            <p>
                <a class="button button-primary button-hero" href="<?php echo esc_url($autoseopro_authorize_link); ?>">
                    <?php echo esc_html__('Connect automatically', 'autoseopro'); ?>
                </a>
            </p>
            <p><?php echo esc_html__('Sign in to your dashboard if asked, click Connect, and you come straight back here connected. Nothing to copy.', 'autoseopro'); ?></p>
            <p><?php echo esc_html__('Prefer a code?', 'autoseopro'); ?>
                <a href="<?php echo esc_url($autoseopro_connect_link); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Get a connection code', 'autoseopro'); ?></a>
                <?php echo esc_html__('and paste it below.', 'autoseopro'); ?></p>
            <form method="POST">
                <?php wp_nonce_field('autoseopro_connect'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="autoseopro_connection_code">AutoSeoPro.ai connection code</label></th>
                        <td><input type="text" class="regular-text code" id="autoseopro_connection_code" name="autoseopro_connection_code" value="<?php echo esc_attr(get_option('autoseopro_connection_code', '')); ?>" placeholder="RK-XXXX-XXXX-XXXX"></td>
                    </tr>
                </table>
                <?php submit_button('Connect to AutoSeoPro.ai', 'primary', 'autoseopro_connect', false); ?>
            </form>
        <?php endif; ?>

        <h2>Meta Field Synchronization</h2>
        <form method="POST">
            <?php wp_nonce_field('autoseopro_settings'); ?>
            <input type="hidden" name="autoseopro_settings_submitted" value="1">
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="autoseopro_enable_meta_sync">Enable Meta Field Synchronization</label></th>
                    <td>
                        <input type="checkbox" id="autoseopro_enable_meta_sync" name="autoseopro_enable_meta_sync" <?php checked('1', $enable_meta_sync); ?>>
                        <p class="description">Sync SEO titles/descriptions to Yoast, RankMath, AIOSEO, and SEOPress meta fields automatically.</p>
                    </td>
                </tr>
            </table>
            <?php submit_button('Save Settings'); ?>
        </form>
        <?php autoseopro_fx_settings_section(); ?>
        <?php autoseopro_aiv_settings_section(); ?>
    </div>
    <?php
}

/* ============================================================
 * WRITE PRECONDITION (1.20.1) — a metadata write from AutoSeoPro.ai may carry
 * autoseopro_expected_modified_gmt: the post's modified_gmt as it was last read. If
 * the post has been saved since (a person edited it), the write is refused with
 * 409 instead of landing on top of their edit. Requests without it are untouched.
 * ============================================================ */
add_filter('rest_pre_insert_post', function ($prepared, $request) {
    $expected = $request->get_param('autoseopro_expected_modified_gmt');
    if (!is_string($expected) || $expected === '' || !is_object($prepared) || empty($prepared->ID)) { return $prepared; }
    $current = get_post((int) $prepared->ID);
    if (!$current) { return $prepared; }
    $actual = mysql2date('Y-m-d\TH:i:s', $current->post_modified_gmt, false);
    if ($actual !== $expected) {
        return new \WP_Error('autoseopro_modified_since_read', 'The post was saved after AutoSeoPro.ai read it.', array('status' => 409));
    }
    return $prepared;
}, 1, 2);

/* ============================================================
 * SEO META SYNC — writes to Yoast / RankMath / AIOSEO / SEOPress
 * meta keys so this works alongside whichever SEO plugin you use.
 * ============================================================ */
add_action('rest_insert_post', function (\WP_Post $post, $request, $creating) {
    if (get_option('autoseopro_enable_meta_sync', '1') !== '1') { return; }
    $meta_title = $request->get_param('autoseopro_meta_title');
    $meta_description = $request->get_param('autoseopro_meta_description');
    $focus_keyword = $request->get_param('autoseopro_focus_keyword');

    if ($meta_title) {
        update_post_meta($post->ID, '_yoast_wpseo_title', $meta_title);
        update_post_meta($post->ID, 'rank_math_title', $meta_title);
        update_post_meta($post->ID, '_aioseo_title', $meta_title);
        update_post_meta($post->ID, '_aioseo_og_title', $meta_title);
        update_post_meta($post->ID, '_aioseo_twitter_title', $meta_title);
        update_post_meta($post->ID, '_seopress_titles_title', $meta_title);
        update_post_meta($post->ID, '_seopress_social_fb_title', $meta_title);
        update_post_meta($post->ID, '_seopress_social_twitter_title', $meta_title);
    }
    if ($meta_description) {
        update_post_meta($post->ID, '_yoast_wpseo_metadesc', $meta_description);
        update_post_meta($post->ID, 'rank_math_description', $meta_description);
        update_post_meta($post->ID, '_aioseo_description', $meta_description);
        update_post_meta($post->ID, '_aioseo_og_description', $meta_description);
        update_post_meta($post->ID, '_aioseo_twitter_description', $meta_description);
        update_post_meta($post->ID, '_seopress_titles_desc', $meta_description);
        update_post_meta($post->ID, '_seopress_social_fb_desc', $meta_description);
        update_post_meta($post->ID, '_seopress_social_twitter_desc', $meta_description);
    }
    if ($focus_keyword) {
        update_post_meta($post->ID, '_yoast_wpseo_focuskw', $focus_keyword);
        update_post_meta($post->ID, 'rank_math_focus_keyword', $focus_keyword);
        update_post_meta($post->ID, '_seopress_analysis_target_kw', $focus_keyword);
    }
}, 10, 3);

/* ============================================================
 * WP-CRON FALLBACK PUBLISHING — if the direct push from AutoSeoPro.ai
 * fails (rate limiting, firewall, etc.), this plugin polls for
 * queued articles and publishes them locally every 15 minutes.
 * ============================================================ */
add_filter('cron_schedules', function ($schedules) {
    $schedules['autoseopro_fifteen_minutes'] = array('interval' => 900, 'display' => 'Every 15 Minutes (AutoSeoPro.ai)');
    return $schedules;
});

add_action('init', function () {
    if (!wp_next_scheduled('autoseopro_fallback_publish_hook')) {
        wp_schedule_event(time(), 'autoseopro_fifteen_minutes', 'autoseopro_fallback_publish_hook');
    }
});
register_deactivation_hook(__FILE__, function () {
    $timestamp = wp_next_scheduled('autoseopro_fallback_publish_hook');
    if ($timestamp) { wp_unschedule_event($timestamp, 'autoseopro_fallback_publish_hook'); }
});

add_action('autoseopro_fallback_publish_hook', 'autoseopro_process_pending_articles');

function autoseopro_process_pending_articles() {
    if ((string) get_option('autoseopro_plugin_token', '') === '') { return; }
    $response = wp_remote_post(AUTOSEOPRO_PENDING_URL, array(
        'method'  => 'POST',
        'headers' => array('Content-Type' => 'application/json'),
        'body'    => wp_json_encode(array_merge(array(
            'site_url'     => get_site_url(),
            'plugin_token' => get_option('autoseopro_plugin_token', ''),
        ), function_exists('autoseopro_fx_poll_fields') ? autoseopro_fx_poll_fields() : array())),
        'timeout' => 30,
    ));
    if (is_wp_error($response)) { return; }
    $body = json_decode(wp_remote_retrieve_body($response), true);
    // IndexNow ownership key for this website (see autoseopro_serve_indexnow_key).
    if (is_array($body) && isset($body['indexnow_key']) && is_string($body['indexnow_key']) && preg_match('/^[a-f0-9]{32}$/', $body['indexnow_key'])) {
        if (get_option('autoseopro_indexnow_key', '') !== $body['indexnow_key']) { update_option('autoseopro_indexnow_key', $body['indexnow_key']); }
    }
    // Auto-fix signing key for this pairing (see autoseopro_af_permission).
    if (is_array($body) && isset($body['autofix_key'])) { autoseopro_af_store_key($body['autofix_key']); }
    // Faster updates (1.23.2, updater section: the directory edition has none).
    if (function_exists('autoseopro_update_nudge')) { autoseopro_update_nudge($body); }
    // Plugin feature flags and their data (wp-plugin-features-php.ts); a missing flag stays off.
    if (function_exists('autoseopro_fx_receive')) { autoseopro_fx_receive($body); }
    // Delivered posts (1.14.0): mark older deliveries, retry unsent publish events.
    if (function_exists('autoseopro_dp_receive')) { autoseopro_dp_receive($body); }
    if (function_exists('autoseopro_dp_retry_unsent')) { autoseopro_dp_retry_unsent(); }
    if (empty($body['articles']) || !is_array($body['articles'])) { return; }

    foreach ($body['articles'] as $article) {
        autoseopro_publish_article_locally($article);
    }
}

/**
 * Best-effort category NAME extraction out of a free-text site instruction.
 *
 * A site's "Content category" setting is a plain instruction the owner typed
 * once (e.g. "File this under Marketing news, thanks!"), not a term name —
 * get_term_by('name', ...) on the whole sentence never matches. Try the
 * common case first: a quoted phrase (straight or curly quotes) is almost
 * always meant literally as the category name. Failing that, fall back to a
 * short bare-phrase heuristic (≤ 3 words, ≤ 60 chars) so a genuinely short
 * instruction like "Marketing news" still round-trips even with no quotes.
 * Returns null when nothing plausible can be extracted — the caller then
 * simply has no match, never a wrong guess.
 */
function autoseopro_extract_category_name($instruction) {
    $instruction = trim((string) $instruction);
    if ($instruction === '') { return null; }
    if (preg_match('/["\x{201C}\x{2018}]([^"\x{201D}\x{2019}]{1,60})["\x{201D}\x{2019}]/u', $instruction, $m)) {
        $quoted = trim($m[1]);
        if ($quoted !== '') { return $quoted; }
    }
    // A stray/unterminated quote character (no matching close) must never
    // flow into the bare-phrase fallback below — it would attach the quote
    // literally onto the "category name" and fail every real term match.
    if (strpos($instruction, '"') !== false) { return null; }
    $word_count = count(preg_split('/\s+/', $instruction, -1, PREG_SPLIT_NO_EMPTY));
    if ($word_count > 0 && $word_count <= 3 && strlen($instruction) <= 60) { return $instruction; }
    return null;
}

/**
 * Resolve a AutoSeoPro.ai author NAME to an existing WordPress user id.
 *
 * Tries login, then display name, then email. Requires the user to be able to
 * author posts, so a subscriber-level account can't be set as a post author.
 * Returns 0 when there is no match — the caller then leaves the default author
 * alone. Deliberately never creates a user.
 */
function autoseopro_resolve_author_id($name) {
    $name = trim((string) $name);
    if ($name === '') { return 0; }

    $user = get_user_by('login', $name);
    if (!$user && is_email($name)) { $user = get_user_by('email', $name); }
    if (!$user) {
        $found = get_users(array(
            'search'         => $name,
            'search_columns' => array('display_name', 'user_nicename', 'user_login'),
            'number'         => 1,
            'fields'         => array('ID'),
        ));
        if (!empty($found[0]->ID)) { $user = get_user_by('id', (int) $found[0]->ID); }
    }
    if (!$user) { return 0; }
    return user_can($user->ID, 'edit_posts') ? (int) $user->ID : 0;
}

/**
 * Pluggable trace point for the fallback-publish path. Does nothing by
 * default — a site owner or AutoSeoPro.ai support can hook the
 * 'autoseopro_debug_log' action (e.g. from a companion snippet or
 * functions.php) to capture exactly why a specific automated publish
 * succeeded or failed, without needing a code change to find out.
 */
function autoseopro_debug_log($message) {
    do_action('autoseopro_debug_log', '[' . AUTOSEOPRO_PLUGIN_AUTHOR . ' fallback] ' . $message);
}

function autoseopro_publish_article_locally($article) {
    if (!is_array($article) || empty($article['article_id']) || empty($article['title']) || !isset($article['content'])) {
        autoseopro_debug_log('rejected article payload: missing article_id, title, or content.');
        return;
    }
    // A successful insert followed by a lost callback must not create another
    // post on the next poll. The AutoSeoPro.ai article id is the durable idempotency
    // key; if a post already carries it, report that existing result again.
    $existing = get_posts(array(
        'post_type'      => 'post',
        'post_status'    => 'any',
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-post idempotency lookup by our own article id, never a listing.
        'meta_key'       => 'autoseopro_article_id',
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- same single-post lookup.
        'meta_value'     => sanitize_text_field($article['article_id']),
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'no_found_rows'  => true,
    ));
    $requested_status = isset($article['status']) ? sanitize_key($article['status']) : 'publish';
    // Scheduled publishing (1.12.0): an approved article may arrive as a future post.
    $future_date = $requested_status === 'future' ? autoseopro_fx_future_date(isset($article['date_gmt']) ? $article['date_gmt'] : '') : '';
    $schedule_sig = ($requested_status === 'future' && isset($article['schedule_sig']) && preg_match('/^[a-f0-9]{64}$/', (string) $article['schedule_sig'])) ? (string) $article['schedule_sig'] : '';
    if ($requested_status === 'future' && ($future_date === '' || $schedule_sig === '')) {
        autoseopro_debug_log('rejected scheduled article ' . $article['article_id'] . ': missing or past date.');
        return null;
    }
    if (!empty($existing[0])) {
        $existing_id = (int) $existing[0];
        $existing_status = (string) get_post_status($existing_id);
        $ours = (string) get_post_meta($existing_id, 'autoseopro_schedule_sig', true) !== '';
        if ($requested_status === 'future') {
            // Only a post this plugin scheduled (now future or withdrawn to draft) is rescheduled; anything else is left alone.
            if (!$ours || !in_array($existing_status, array('future', 'draft'), true)) { return null; }
            $updated = wp_update_post(array(
                'ID' => $existing_id,
                'post_title' => sanitize_text_field($article['title']),
                'post_content' => wp_kses_post($article['content']),
                'post_status' => 'future',
                'post_date_gmt' => $future_date,
                'post_date' => get_date_from_gmt($future_date),
                'edit_date' => true,
            ), true);
            if (is_wp_error($updated)) { return null; }
            update_post_meta($existing_id, 'autoseopro_schedule_sig', $schedule_sig);
            delete_post_meta($existing_id, 'autoseopro_schedule_withdrawn');
            return array('article_id' => (string) $article['article_id'], 'post_id' => $existing_id, 'sig' => $schedule_sig, 'state' => 'scheduled');
        }
        // The scheduled minute has come and AutoSeoPro.ai hands the article over: publish the post it scheduled.
        // The text is the one AutoSeoPro.ai hands over now (it may have been edited after scheduling).
        if ($requested_status === 'publish' && $ours && in_array($existing_status, array('future', 'draft'), true)) {
            $published = wp_update_post(array(
                'ID' => $existing_id,
                'post_title' => sanitize_text_field($article['title']),
                'post_content' => wp_kses_post($article['content']),
                'post_status' => 'publish',
                'post_date_gmt' => gmdate('Y-m-d H:i:s'),
                'post_date' => current_time('mysql'),
                'edit_date' => true,
            ), true);
            if (is_wp_error($published)) {
                autoseopro_send_publish_callback($article, 'failed', 0, '', $published->get_error_message());
                return null;
            }
            delete_post_meta($existing_id, 'autoseopro_schedule_withdrawn');
        }
        autoseopro_debug_log('replaying callback for article ' . $article['article_id'] . ' from existing post ' . $existing_id . '.');
        autoseopro_send_publish_callback($article, 'success', $existing_id, get_permalink($existing_id), '');
        return;
    }
    $post_status = in_array($requested_status, array('publish', 'draft', 'pending', 'future'), true) ? $requested_status : 'draft';
    $post_data = array(
        'post_title'   => sanitize_text_field($article['title']),
        'post_content' => wp_kses_post($article['content']),
        'post_status'  => $post_status,
        'post_type'    => 'post',
    );
    if ($post_status === 'future') {
        $post_data['post_date_gmt'] = $future_date;
        $post_data['post_date'] = get_date_from_gmt($future_date);
    }
    $default_author_id = (int) get_option('autoseopro_default_author_id', 0);
    if ($default_author_id > 0 && user_can($default_author_id, 'edit_posts')) {
        $post_data['post_author'] = $default_author_id;
    }
    if (!empty($article['excerpt'])) { $post_data['post_excerpt'] = sanitize_text_field($article['excerpt']); }
    if (!empty($article['slug'])) { $post_data['post_name'] = sanitize_title($article['slug']); }

    // POST AUTHOR. AutoSeoPro.ai sends the author name configured for the site; match
    // it to a REAL existing WordPress user so the byline is correct instead of
    // every article being attributed to whoever owns the API credential.
    // Matched by login, then display name, then email. We NEVER create a user —
    // an automated publisher must not add accounts to a customer's site — so an
    // unmatched name keeps the explicitly stored connection author in place.
    if (!empty($article['custom_author_name'])) {
        $author_id = autoseopro_resolve_author_id($article['custom_author_name']);
        if ($author_id) { $post_data['post_author'] = $author_id; }
        else { autoseopro_debug_log('no WordPress user matched author name "' . $article['custom_author_name'] . '" — using the stored connection author.'); }
    }

    $post_id = wp_insert_post($post_data, true);
    if (is_wp_error($post_id)) {
        autoseopro_debug_log('wp_insert_post failed for article ' . $article['article_id'] . ': ' . $post_id->get_error_message());
        // A scheduled delivery that failed is simply offered again; only a real publish reports a failure.
        if ($post_status !== 'future') { autoseopro_send_publish_callback($article, 'failed', 0, '', $post_id->get_error_message()); }
        return null;
    }
    update_post_meta($post_id, 'autoseopro_article_id', sanitize_text_field($article['article_id']));
    autoseopro_lv_save_meta($post_id, $article);
    autoseopro_debug_log('published article ' . $article['article_id'] . ' as post ' . $post_id . '.');

    $meta_title = !empty($article['meta_title']) ? sanitize_text_field($article['meta_title']) : sanitize_text_field($article['title']);
    $meta_description = !empty($article['meta_description']) ? sanitize_text_field($article['meta_description']) : '';
    $focus_keyword = !empty($article['focus_keyword']) ? sanitize_text_field($article['focus_keyword']) : '';

    // Written unconditionally for every SEO plugin's own meta keys — same
    // approach the direct-push rest_insert_post sync uses, and it costs
    // nothing on a site that doesn't have a given plugin active (an unknown
    // meta key is simply inert extra postmeta).
    update_post_meta($post_id, '_yoast_wpseo_title', $meta_title);
    update_post_meta($post_id, 'rank_math_title', $meta_title);
    update_post_meta($post_id, '_aioseo_title', $meta_title);
    update_post_meta($post_id, '_aioseo_og_title', $meta_title);
    update_post_meta($post_id, '_aioseo_twitter_title', $meta_title);
    update_post_meta($post_id, '_seopress_titles_title', $meta_title);
    update_post_meta($post_id, '_seopress_social_fb_title', $meta_title);
    update_post_meta($post_id, '_seopress_social_twitter_title', $meta_title);
    if ($meta_description) {
        update_post_meta($post_id, '_yoast_wpseo_metadesc', $meta_description);
        update_post_meta($post_id, 'rank_math_description', $meta_description);
        update_post_meta($post_id, '_aioseo_description', $meta_description);
        update_post_meta($post_id, '_aioseo_og_description', $meta_description);
        update_post_meta($post_id, '_aioseo_twitter_description', $meta_description);
        update_post_meta($post_id, '_seopress_titles_desc', $meta_description);
        update_post_meta($post_id, '_seopress_social_fb_desc', $meta_description);
        update_post_meta($post_id, '_seopress_social_twitter_desc', $meta_description);
    }
    if ($focus_keyword) {
        update_post_meta($post_id, '_yoast_wpseo_focuskw', $focus_keyword);
        update_post_meta($post_id, 'rank_math_focus_keyword', $focus_keyword);
        update_post_meta($post_id, '_seopress_analysis_target_kw', $focus_keyword);
    }

    // JSON-LD schema. AutoSeoPro.ai already validates + escapes this server-side
    // (src/lib/article-schema.ts), but we re-verify HERE too: never trust the
    // wire. It must parse as JSON and contain no angle brackets, or it is
    // dropped entirely rather than stored where a theme would echo it into a
    // <script> tag.
    if (!empty($article['schema_markup']) && is_string($article['schema_markup'])) {
        $schema = $article['schema_markup'];
        $decoded = json_decode($schema, true);
        $has_brackets = (strpos($schema, '<') !== false) || (strpos($schema, '>') !== false);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) && !$has_brackets && strlen($schema) <= 100000) {
            update_post_meta($post_id, 'autoseopro_schema_markup', wp_slash($schema));
            // Mirror into RankMath's own schema meta key too, so a site using
            // RankMath sees this markup in ITS schema UI/output, not just via
            // the wp_head hook below (which fires regardless of which SEO
            // plugin — if any — is active).
            update_post_meta($post_id, 'rank_math_schema_Article', wp_slash($schema));
        }
    }

    // Featured image: sideload from the URL AutoSeoPro.ai supplied and attach it.
    if (!empty($article['featured_image_url'])) {
        $image_url = esc_url_raw($article['featured_image_url']);
        $scheme = wp_parse_url($image_url, PHP_URL_SCHEME);
        if ($image_url && in_array($scheme, array('http', 'https'), true)) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $attachment_id = media_sideload_image($image_url, $post_id, null, 'id');
            if (!is_wp_error($attachment_id)) {
                set_post_thumbnail($post_id, $attachment_id);
                // Alt text is a real accessibility + image-SEO signal, not
                // decoration — fall back to the article title so it's never
                // left blank, matching every other CMS field's title fallback.
                $alt_text = !empty($article['featured_image_alt']) ? sanitize_text_field($article['featured_image_alt']) : sanitize_text_field($article['title']);
                update_post_meta($attachment_id, '_wp_attachment_image_alt', $alt_text);
            } else {
                autoseopro_debug_log('featured image sideload failed for ' . $image_url . ': ' . $attachment_id->get_error_message());
            }
        }
    }

    // Categories + tags, matched to EXISTING terms by name. Never creates new
    // taxonomy terms — an automated publisher should not reshape the site's
    // taxonomy on its own.
    if (!empty($article['categories']) && is_array($article['categories'])) {
        $category_ids = array();
        foreach (array_slice($article['categories'], 0, 10) as $raw_name) {
            // A category "name" here may be a plain term name (e.g. "News") OR
            // a full free-text instruction the site owner wrote in Settings
            // (e.g. "Please file this under Marketing news, thanks"). Try the
            // literal string first; only fall back to extracting a short name
            // out of the sentence when the literal match fails, so a genuinely
            // short/plain category name never pays the extraction cost.
            $name = sanitize_text_field($raw_name);
            $term = get_term_by('name', $name, 'category');
            if (!$term || is_wp_error($term)) {
                $extracted = autoseopro_extract_category_name($name);
                if ($extracted !== null && $extracted !== $name) {
                    $term = get_term_by('name', $extracted, 'category');
                }
            }
            if ($term && !is_wp_error($term)) { $category_ids[] = (int) $term->term_id; }
            else { autoseopro_debug_log('no existing category matched "' . $name . '" — skipped, no term created.'); }
        }
        if ($category_ids) { wp_set_post_categories($post_id, $category_ids); }
    }
    if (!empty($article['tags']) && is_array($article['tags'])) {
        $tag_names = array();
        foreach (array_slice($article['tags'], 0, 20) as $name) {
            $clean = sanitize_text_field($name);
            if ($clean !== '') { $tag_names[] = $clean; }
        }
        if ($tag_names) { wp_set_post_tags($post_id, $tag_names, false); }
    }

    if ($post_status === 'future') {
        update_post_meta($post_id, 'autoseopro_schedule_sig', $schedule_sig);
        autoseopro_debug_log('scheduled article ' . $article['article_id'] . ' as post ' . $post_id . ' for ' . $future_date . ' UTC.');
        return array('article_id' => (string) $article['article_id'], 'post_id' => (int) $post_id, 'sig' => $schedule_sig, 'state' => 'scheduled');
    }
    $post_url = get_permalink($post_id);
    autoseopro_send_publish_callback($article, 'success', $post_id, $post_url, '');
    return null;
}

/**
 * Keep SEO-plugin sitemaps current. Rank Math and Yoast cache their sitemaps and
 * normally refresh them when a post is published, but a stale cache was seen in
 * the field (2026-09-29: a Rank Math sitemap still ended in June after new posts
 * went live), which leaves new articles invisible to Google's sitemap reader.
 * Clearing the cache only makes the next sitemap request rebuild it.
 */
function autoseopro_flush_sitemap_caches() {
    if (class_exists('\RankMath\Sitemap\Cache') && method_exists('\RankMath\Sitemap\Cache', 'invalidate_storage')) {
        \RankMath\Sitemap\Cache::invalidate_storage();
    }
    if (class_exists('WPSEO_Sitemaps_Cache') && method_exists('WPSEO_Sitemaps_Cache', 'clear')) {
        WPSEO_Sitemaps_Cache::clear();
    }
}
add_action('transition_post_status', function ($new_status, $old_status, $post) {
    if ($new_status === 'publish' && $old_status !== 'publish' && is_object($post) && $post->post_type === 'post') {
        autoseopro_flush_sitemap_caches();
    }
}, 20, 3);
// Once per plugin version, so an update also repairs a sitemap that is already stale.
add_action('init', function () {
    if (get_option('autoseopro_sitemap_flushed_for', '') !== AUTOSEOPRO_PLUGIN_VERSION) {
        autoseopro_flush_sitemap_caches();
        update_option('autoseopro_sitemap_flushed_for', AUTOSEOPRO_PLUGIN_VERSION);
    }
}, 20);

/**
 * IndexNow key file. AutoSeoPro.ai tells Bing and the other IndexNow engines about each
 * new article; they confirm the site is ours by fetching /<key>.txt, which must
 * contain exactly the key. Served before anything else loads, and never indexed.
 */
function autoseopro_serve_indexnow_key() {
    $key = (string) get_option('autoseopro_indexnow_key', '');
    if (!preg_match('/^[a-f0-9]{32}$/', $key)) { return; }
    $path = isset($_SERVER['REQUEST_URI']) ? (string) wp_parse_url((string) esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])), PHP_URL_PATH) : '';
    if ($path !== '/' . $key . '.txt') { return; }
    status_header(200);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: public, max-age=86400');
    echo esc_html($key); // the key was checked against /^[a-f0-9]{32}$/ above, so escaping leaves it unchanged
    exit;
}
add_action('init', 'autoseopro_serve_indexnow_key', 0);

/**
 * Register the schema meta for the REST API so a DIRECT wp/v2/posts push (the
 * non-cron path) can set it via the post's "meta" object. The sanitize callback
 * is the same validation as the cron path: JSON-parseable, no angle brackets,
 * size-bounded -- anything else is stored as empty.
 */
add_action('init', function () {
    register_post_meta('post', 'autoseopro_schema_markup', array(
        'type'              => 'string',
        'single'            => true,
        'show_in_rest'      => true,
        'auth_callback'     => function () { return current_user_can('edit_posts'); },
        'sanitize_callback' => function ($value) {
            if (!is_string($value) || $value === '') { return ''; }
            if (strlen($value) > 100000) { return ''; }
            if (strpos($value, '<') !== false || strpos($value, '>') !== false) { return ''; }
            $decoded = json_decode($value, true);
            return (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $value : '';
        },
    ));
});

/**
 * Output the stored JSON-LD in the document head. The value was validated both
 * by AutoSeoPro.ai and again on save above; wp_specialchars_decode is NOT used --
 * the string is emitted exactly as stored, which cannot contain < or >.
 */
/**
 * Article author repair (1.24.4). A team or group typed as a Person ("Acme Packaging Team") is not an author Google
 * accepts ("author is not a person"). When the stored article schema names such an author as a Person, it is printed
 * as an Organization instead; this also corrects articles published before the fix. Real people are left alone.
 * Mirrors isOrganizationAuthor() in the app (same word list).
 */
function autoseopro_schema_author_is_group($name) {
    return (bool) preg_match('/\b(?:team|staff|editorial|editors|department|dept|desk|crew|agency|studio|group|newsroom|experts|specialists)\b/i', (string) $name);
}
function autoseopro_schema_author_fix($schema) {
    $data = json_decode($schema, true);
    if (!is_array($data)) { return $schema; }
    $graph = isset($data['@graph']) && is_array($data['@graph']);
    $nodes = $graph ? $data['@graph'] : array($data);
    $changed = false;
    foreach ($nodes as $i => $node) {
        if (!is_array($node) || !isset($node['author']) || !is_array($node['author'])) { continue; }
        $author = $node['author'];
        if (isset($author['@type'], $author['name']) && $author['@type'] === 'Person' && autoseopro_schema_author_is_group($author['name'])) {
            $fixed = array('@type' => 'Organization', 'name' => $author['name']);
            if (isset($author['url']) && is_string($author['url'])) { $fixed['url'] = $author['url']; }
            $nodes[$i]['author'] = $fixed;
            $changed = true;
        }
    }
    if (!$changed) { return $schema; }
    $out = wp_json_encode($graph ? array_merge($data, array('@graph' => $nodes)) : $nodes[0], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    return is_string($out) ? $out : $schema;
}

/**
 * One Article per page (1.24.4). An SEO plugin that is active (Yoast, Rank Math, All in One SEO, SEOPress, The SEO
 * Framework) already prints the page's Article with the real author, dates and publisher; a second Article from this
 * plugin is a duplicate entity with possibly different details. When one is active, only the non-Article parts of the
 * stored schema (the FAQPage) are printed, the same rule the social tags follow. Without an SEO plugin the whole
 * stored schema is printed as before. Filter: autoseopro_other_article_schema.
 */
function autoseopro_schema_other_article_plugin() {
    if (defined('WPSEO_VERSION') || class_exists('RankMath') || defined('AIOSEO_VERSION') || defined('SEOPRESS_VERSION') || defined('THE_SEO_FRAMEWORK_VERSION') || function_exists('the_seo_framework')) { return true; }
    return (bool) apply_filters('autoseopro_other_article_schema', false);
}
function autoseopro_schema_without_article($schema) {
    $data = json_decode($schema, true);
    if (!is_array($data)) { return $schema; }
    $is_article = function ($node) {
        return is_array($node) && isset($node['@type']) && array_intersect((array) $node['@type'], array('Article', 'BlogPosting', 'NewsArticle')) !== array();
    };
    if (isset($data['@graph']) && is_array($data['@graph'])) {
        $kept = array_values(array_filter($data['@graph'], function ($node) use ($is_article) { return !$is_article($node); }));
        if (!$kept) { return ''; }
        $data['@graph'] = $kept;
    } elseif ($is_article($data)) {
        return '';
    } else {
        return $schema;
    }
    $out = wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    return is_string($out) ? $out : '';
}

add_action('wp_head', function () {
    if (!is_singular('post')) { return; }
    $schema = get_post_meta(get_the_ID(), 'autoseopro_schema_markup', true);
    if (!is_string($schema) || $schema === '') { return; }
    if (strpos($schema, '<') !== false || strpos($schema, '>') !== false) { return; }
    $schema = autoseopro_schema_author_fix($schema);
    if (autoseopro_schema_other_article_plugin()) { $schema = autoseopro_schema_without_article($schema); }
    if ($schema === '' || strpos($schema, '<') !== false || strpos($schema, '>') !== false) { return; }
    wp_print_inline_script_tag($schema, array('type' => 'application/ld+json')); // JSON without angle brackets (checked above), printed by WordPress itself
}, 20);

function autoseopro_send_publish_callback($article, $status, $post_id, $post_url, $error_message) {
    wp_remote_post(AUTOSEOPRO_CALLBACK_URL, array(
        'method'  => 'POST',
        'headers' => array('Content-Type' => 'application/json'),
        'body'    => wp_json_encode(array(
            'site_url'      => get_site_url(),
            'plugin_token'  => get_option('autoseopro_plugin_token', ''),
            'article_id'    => $article['article_id'],
            'post_id'       => $post_id,
            'post_url'      => $post_url,
            'status'        => $status,
            'remote_state'  => isset($article['status']) && $article['status'] === 'draft' ? 'draft' : 'published',
            'error_message' => $error_message,
        )),
        'timeout' => 15,
    ));
}

/* ============================================================
 * WHITE-LABEL BRANDING — rename how this plugin appears in the
 * WordPress admin plugin list (agency name, not "AutoSeoPro.ai").
 * ============================================================ */
add_filter('all_plugins', function ($plugins) {
    $plugin_file = plugin_basename(__FILE__);
    if (isset($plugins[$plugin_file])) {
        $plugins[$plugin_file]['Name'] = 'AutoSeoPro.ai';
        $plugins[$plugin_file]['Title'] = 'AutoSeoPro.ai';
        $plugins[$plugin_file]['Author'] = 'AutoSeoPro.ai';
        $plugins[$plugin_file]['AuthorName'] = 'AutoSeoPro.ai';
    }
    return $plugins;
});


/**
 * 1.17.0: a page AutoSeoPro.ai changed (metadata, alt text, structured data)
 * gets a fresh "last modified" date, so the sitemap's lastmod tells search
 * engines to read it again. Written straight to the row: no save hooks run
 * and nothing else about the post changes. Cached sitemaps are cleared.
 */
function autoseopro_touch_lastmod($post_id) {
    global $wpdb;
    $post_id = (int) $post_id;
    if ($post_id > 0 && get_post($post_id)) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- writes the modified date only (no save hooks, by design); the post cache is cleaned on the next line.
        $wpdb->update($wpdb->posts, array('post_modified' => current_time('mysql'), 'post_modified_gmt' => current_time('mysql', 1)), array('ID' => $post_id));
        clean_post_cache($post_id);
    }
    autoseopro_flush_sitemap_caches();
}

/* Diagnostics endpoint — gated to admins only. Site name/URL/version are not
 * secret, but there is no reason to hand them to an unauthenticated caller
 * either; requiring manage_options costs nothing and closes an unnecessary
 * information-disclosure surface. */
add_action('rest_api_init', function () {
    register_rest_route('autoseopro/v1', '/info', array(
        'methods' => 'GET',
        'permission_callback' => function () { return current_user_can('manage_options'); },
        'callback' => function () {
            $health = autoseopro_check_connection();
            return array(
                'name' => get_bloginfo('name'),
                'url' => home_url(),
                'connected' => $health['state'] === 'connected',
                'connection_state' => $health['state'],
                'plugin_version' => AUTOSEOPRO_PLUGIN_VERSION,
                'wp_version' => get_bloginfo('version'),
                'php_version' => PHP_VERSION,
                'permalink_structure' => get_option('permalink_structure'),
                'is_multisite' => is_multisite(),
                // 1.21.0: what this build can do (metadataTerms, cachePurge, renderAlt, ...) and what the site runs (names only).
                'capabilities' => function_exists('autoseopro_capabilities') ? autoseopro_capabilities() : array(),
                'environment' => function_exists('autoseopro_environment') ? autoseopro_environment() : array(),
            );
        },
    ));
});

/* ============================================================
 * SIGNED CONTENT GATEWAY
 * ============================================================ */

define('AUTOSEOPRO_GW_MAX_BYTES', 14 * 1024 * 1024);

/** The REST bases that content may be written to: public post types and taxonomies shown in REST, and media. */
function autoseopro_gw_bases() {
    $bases = array('media' => 'media');
    foreach (get_post_types(array('show_in_rest' => true, 'public' => true), 'objects') as $type) {
        if ($type->name === 'attachment') { continue; }
        $bases[!empty($type->rest_base) ? $type->rest_base : $type->name] = 'post';
    }
    foreach (get_taxonomies(array('show_in_rest' => true, 'public' => true), 'objects') as $taxonomy) {
        $bases[!empty($taxonomy->rest_base) ? $taxonomy->rest_base : $taxonomy->name] = 'term';
    }
    return $bases;
}

/** Whether the gateway carries this method on this route. Anything not listed here is refused. */
function autoseopro_gw_route_allowed($route, $method) {
    if (!preg_match('#^/wp/v2/([a-z0-9_-]+)(?:/([A-Za-z0-9_-]+))?(?:/(autosaves))?$#', (string) $route, $m)) { return false; }
    $base = $m[1];
    $segment = isset($m[2]) ? $m[2] : '';
    $tail = isset($m[3]) ? $m[3] : '';
    if (in_array($base, array('types', 'taxonomies'), true)) {
        if ($method !== 'GET' || $tail !== '') { return false; }
        return true;
    }
    $bases = autoseopro_gw_bases();
    if (!isset($bases[$base])) { return false; }
    if ($segment !== '' && !ctype_digit($segment)) { return false; }
    if ($tail !== '') { return $bases[$base] === 'post' && $segment !== '' && in_array($method, array('GET', 'POST'), true); }
    if ($method === 'GET') { return true; }
    if (in_array($method, array('POST', 'PUT', 'PATCH'), true)) { return true; }
    if ($method === 'DELETE') { return $bases[$base] !== 'term' && $segment !== ''; }
    return false;
}

function autoseopro_gw_handle($request) {
    $payload = json_decode((string) $request->get_body(), true);
    if (!is_array($payload)) { return new WP_Error('gateway_bad_request', 'The request could not be read.', array('status' => 400)); }
    $method = strtoupper(isset($payload['method']) ? (string) $payload['method'] : 'GET');
    $route = isset($payload['route']) ? (string) $payload['route'] : '';
    if (!autoseopro_gw_route_allowed($route, $method)) { return new WP_Error('gateway_route_denied', 'This route is not available through the gateway.', array('status' => 403)); }

    $inner = new WP_REST_Request($method, $route);
    $query = isset($payload['query']) && is_array($payload['query']) ? $payload['query'] : array();
    $svc_bases = autoseopro_gw_bases();
    $svc_base = substr($route, 7);
    $svc_body = isset($payload['body']) && is_array($payload['body']) ? $payload['body'] : array();
    if ($method === 'POST' && isset($svc_bases[$svc_base]) && $svc_bases[$svc_base] !== 'term' && !isset($query['author']) && !isset($svc_body['author'])) {
        $svc_author = autoseopro_svc_default_author();
        if ($svc_author > 0) { $query['author'] = $svc_author; }
    }
    $inner->set_query_params($query);
    $body = isset($payload['body']) ? $payload['body'] : null;
    if (is_array($body) && isset($body['base64'])) {
        $bytes = base64_decode((string) $body['base64'], true);
        if ($bytes === false) { return new WP_Error('gateway_bad_request', 'The file could not be read.', array('status' => 400)); }
        if (strlen($bytes) > AUTOSEOPRO_GW_MAX_BYTES) { return new WP_Error('gateway_too_large', 'The file is too large.', array('status' => 413)); }
        $inner->set_body($bytes);
        $inner->set_header('content-type', isset($body['content_type']) ? (string) $body['content_type'] : 'application/octet-stream');
        if (!empty($body['content_disposition'])) { $inner->set_header('content-disposition', (string) $body['content_disposition']); }
    } elseif (is_array($body)) {
        $inner->set_header('content-type', 'application/json');
        $inner->set_body(wp_json_encode($body));
        $inner->set_body_params($body);
    }

    $response = rest_do_request($inner);
    $headers = array();
    $sent = $response->get_headers();
    foreach (array('X-WP-Total', 'X-WP-TotalPages') as $name) {
        if (isset($sent[$name])) { $headers[strtolower($name)] = (string) $sent[$name]; }
    }
    return new WP_REST_Response(array(
        'status'  => (int) $response->get_status(),
        'headers' => (object) $headers,
        'data'    => rest_get_server()->response_to_data($response, false),
    ), 200);
}

add_action('rest_api_init', function () {
    register_rest_route('autoseopro/v1', '/gateway', array(
        'methods'             => 'POST',
        'callback'            => 'autoseopro_gw_handle',
        'permission_callback' => 'autoseopro_af_permission', // signed: HMAC, timestamp window, single-use nonce, then the connecting administrator
    ));
});


/* ============================================================
 * ON-SITE AUTOPILOT (1.15.0) — lead counts, Core Web Vitals output fixes
 * and media optimisation, each switched on from the AutoSeoPro.ai portal.
 * ============================================================ */
define('AUTOSEOPRO_OS_DB_VERSION', '1');
define('AUTOSEOPRO_OS_LEAD_DAYS', 14);
define('AUTOSEOPRO_OS_LEAD_DAILY_CAP', 5000);
define('AUTOSEOPRO_OS_ABOVE_FOLD', 2);
define('AUTOSEOPRO_OS_JPEG_QUALITY', 82);
define('AUTOSEOPRO_OS_MEDIA_BATCH', 4);
define('AUTOSEOPRO_OS_MEDIA_SECONDS', 15);
define('AUTOSEOPRO_OS_MEDIA_MIN_BYTES', 60000);
define('AUTOSEOPRO_OS_MEDIA_MAX_BYTES', 15000000);

function autoseopro_os_lists() {
    $lists = json_decode('{"search":["google.","bing.com","duckduckgo.com","search.yahoo.com","yandex.","baidu.com","ecosia.org","search.brave.com","startpage.com","qwant.com","naver.com","seznam.cz"],"social":["facebook.com","fb.com","instagram.com","l.instagram.com","lm.facebook.com","m.facebook.com","t.co","x.com","twitter.com","linkedin.com","lnkd.in","pinterest.","tiktok.com","youtube.com","youtu.be","reddit.com","threads.net","snapchat.com","whatsapp.com","wa.me","telegram.org","t.me"],"ai":["chatgpt.com","chat.openai.com","perplexity.ai","gemini.google.com","bard.google.com","copilot.microsoft.com","copilot.cloud.microsoft","edgeservices.bing.com","claude.ai","chat.deepseek.com","deepseek.com","meta.ai","grok.com","chat.mistral.ai","you.com","phind.com"],"email":["mail.google.com","outlook.live.com","outlook.office.com","mail.yahoo.com","webmail."],"wa":["wa.me","wa.link","walink.co","api.whatsapp.com","web.whatsapp.com","chat.whatsapp.com","whatsapp.com"],"ids":{"gclid":"google-ads","gbraid":"google-ads","wbraid":"google-ads","dclid":"google-ads","msclkid":"microsoft-ads","ttclid":"tiktok-ads","li_fat_id":"linkedin-ads"},"src":[["^(google|adwords|googleads|google_ads|gads|youtube)","google-ads"],["^(bing|microsoft|msn)","microsoft-ads"],["^(facebook|fb|instagram|ig|meta)","meta-ads"],["^tiktok","tiktok-ads"],["^linkedin","linkedin-ads"]],"paid":["google-ads","microsoft-ads","meta-ads","tiktok-ads","linkedin-ads","other-ads"]}', true);
    return is_array($lists) ? $lists : array('search' => array(), 'social' => array(), 'ai' => array(), 'email' => array(), 'wa' => array(), 'ids' => array(), 'src' => array(), 'paid' => array());
}

function autoseopro_os_leads_table() { global $wpdb; return $wpdb->prefix . 'autoseopro_leads'; }
function autoseopro_os_ready() { return get_option('autoseopro_os_db_version', '') === AUTOSEOPRO_OS_DB_VERSION; }

function autoseopro_os_install() {
    global $wpdb;
    if (get_transient('autoseopro_os_install_backoff_' . AUTOSEOPRO_OS_DB_VERSION)) { return; }
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $table = autoseopro_os_leads_table();
    dbDelta("CREATE TABLE $table (
  day date NOT NULL,
  source varchar(24) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  channel varchar(16) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  path_hash char(32) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  path varchar(255) NOT NULL,
  ref_host varchar(253) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL DEFAULT '',
  n int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,source,channel,path_hash,ref_host)
) $charset;");
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check on the plugin's own table, run once after dbDelta.
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
        update_option('autoseopro_os_db_version', AUTOSEOPRO_OS_DB_VERSION);
    } else {
        set_transient('autoseopro_os_install_backoff_' . AUTOSEOPRO_OS_DB_VERSION, 1, HOUR_IN_SECONDS);
    }
}
register_activation_hook(__FILE__, 'autoseopro_os_install');
/* The table is made on the first request after an update too (an automatic update never fires the activation hook, and nobody may open wp-admin for weeks). The key columns are plain ASCII so the key fits the 1000-byte limit of hosts whose default engine is MyISAM. */
add_action('init', function () {
    if (!autoseopro_os_ready()) { autoseopro_os_install(); }
});
add_action('admin_init', function () {
    if (!autoseopro_os_ready()) { autoseopro_os_install(); }
});

/* ---------- 1. lead counts ---------- */

function autoseopro_os_channels() {
    return array('organic', 'ai', 'social', 'referral', 'email', 'paid', 'direct', 'internal', 'unknown');
}

function autoseopro_os_host_in($host, $patterns) {
    foreach ((array) $patterns as $pattern) {
        $pattern = (string) $pattern;
        if (substr($pattern, -1) === '.') {
            if (strpos($host, $pattern) === 0 || strpos($host, '.' . $pattern) !== false) { return true; }
        } elseif ($host === $pattern || substr($host, -strlen('.' . $pattern)) === '.' . $pattern) {
            return true;
        }
    }
    return false;
}

/** Same rules as the dashboard (src/lib/lead-roi-policy.ts classifyLeadChannel), for WooCommerce attribution. */
function autoseopro_os_classify($ref_host, $utm_medium, $utm_source) {
    $lists = autoseopro_os_lists();
    $medium = strtolower(trim((string) $utm_medium));
    $source = strtolower(trim((string) $utm_source));
    if ($medium !== '') {
        if (preg_match('/^(cpc|ppc|paid.*|display|cpm|banner|retargeting)$/', $medium)) { return 'paid'; }
        if (preg_match('/^(email|e-mail|e_mail|newsletter)$/', $medium)) { return 'email'; }
        if (preg_match('/^(social|social-network|social-media|sm|social_media)$/', $medium)) { return 'social'; }
        if ($medium === 'organic') { return 'organic'; }
        if ($medium === 'referral') { return 'referral'; }
    }
    if ($source !== '' && autoseopro_os_host_in($source, $lists['ai'])) { return 'ai'; }
    $host = strtolower(preg_replace('/^www[.]/', '', (string) $ref_host));
    if ($host === '' || !preg_match('/^[a-z0-9.-]{1,253}$/', $host)) { return 'direct'; }
    $site = autoseopro_fx_home_host();
    if ($host === $site || substr($host, -strlen('.' . $site)) === '.' . $site) { return 'internal'; }
    if (autoseopro_os_host_in($host, $lists['ai'])) { return 'ai'; }
    if (autoseopro_os_host_in($host, $lists['search'])) { return 'organic'; }
    if (autoseopro_os_host_in($host, $lists['social'])) { return 'social'; }
    if (autoseopro_os_host_in($host, $lists['email'])) { return 'email'; }
    return 'referral';
}

/** 1.18.0: the ad platform of a paid visit, from utm_source (same patterns as the dashboard). */
function autoseopro_os_paid_platform($utm_source, $fbclid) {
    $lists = autoseopro_os_lists();
    $source = strtolower(trim((string) $utm_source));
    foreach ((array) $lists['src'] as $pair) {
        if (is_array($pair) && isset($pair[0], $pair[1]) && preg_match('/' . str_replace('/', '', (string) $pair[0]) . '/', $source)) { return (string) $pair[1]; }
    }
    return $fbclid ? 'meta-ads' : 'other-ads';
}

function autoseopro_os_count($source, $channel, $path, $ref_host) {
    global $wpdb;
    if (!autoseopro_fx_on('lead_tracking') || !autoseopro_os_ready()) { return; }
    if (!preg_match('/^(form_cf7|form_wpforms|form_elementor|form_gravity|form_fluent|form_ninja|form_forminator|form_other|click_tel|click_whatsapp|click_email)$/', (string) $source)) { return; }
    if (!in_array($channel, autoseopro_os_channels(), true)) { $channel = 'unknown'; }
    // A referral keeps its referring host; a paid visit (1.18.0) keeps its ad platform; nothing else keeps anything.
    $lists = autoseopro_os_lists();
    if ($channel === 'referral') { $ref_host = strtolower(preg_replace('/^www[.]/', '', (string) $ref_host)); }
    elseif ($channel === 'paid') { $ref_host = in_array((string) $ref_host, (array) $lists['paid'], true) ? (string) $ref_host : ''; }
    else { $ref_host = ''; }
    if ($ref_host !== '' && !preg_match('/^[a-z0-9.-]{1,253}$/', $ref_host)) { $ref_host = ''; }
    $path = autoseopro_aiv_clean_path((string) $path);
    $day = gmdate('Y-m-d');
    $budget = get_option('autoseopro_os_lead_budget', array());
    if (!is_array($budget) || !isset($budget['day'], $budget['n']) || $budget['day'] !== $day) { $budget = array('day' => $day, 'n' => 0); }
    if ((int) $budget['n'] >= AUTOSEOPRO_OS_LEAD_DAILY_CAP) { return; }
    $suppress = $wpdb->suppress_errors(true);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own lead-count table; a counter that changes on every lead, so a cache would only be stale.
    $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->prefix}autoseopro_leads (day, source, channel, path_hash, path, ref_host, n) VALUES (%s, %s, %s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE n = n + 1", $day, $source, $channel, md5($path), $path, $ref_host));
    $wpdb->suppress_errors($suppress);
    $budget['n'] = (int) $budget['n'] + 1;
    update_option('autoseopro_os_lead_budget', $budget, false);
}

/** A form plugin reported a successful submission: count it on the page it was sent from (once per request). */
function autoseopro_os_form($source) {
    static $counted = array();
    if (!autoseopro_fx_on('lead_tracking') || isset($counted[$source])) { return; }
    $counted[$source] = true;
    $referer = wp_get_referer();
    $path = $referer ? (string) wp_parse_url($referer, PHP_URL_PATH) : '/';
    if ($referer && !autoseopro_fx_same_host($referer)) { $path = '/'; }
    $channel = 'unknown';
    $ref_host = '';
    // Runs inside the form plugin's own success hook, after that plugin verified its form; the value only picks a counter bucket from a fixed list.
    if (isset($_POST['autoseopro_ch']) && is_string($_POST['autoseopro_ch'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see the comment above
        $parts = explode('|', sanitize_text_field(wp_unslash($_POST['autoseopro_ch'])), 2); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see the comment above
        if (in_array($parts[0], autoseopro_os_channels(), true)) { $channel = $parts[0]; }
        if (isset($parts[1])) { $ref_host = $parts[1]; }
    }
    autoseopro_os_count($source, $channel, $path === '' ? '/' : $path, $ref_host);
}
add_action('wpcf7_mail_sent', function () { autoseopro_os_form('form_cf7'); });
add_action('wpforms_process_complete', function () { autoseopro_os_form('form_wpforms'); }, 10, 0);
add_action('elementor_pro/forms/new_record', function () { autoseopro_os_form('form_elementor'); }, 10, 0);
// 1.18.0: more form plugins, each on its own "saved / sent" hook.
add_action('gform_after_submission', function () { autoseopro_os_form('form_gravity'); }, 10, 0);
add_action('fluentform/submission_inserted', function () { autoseopro_os_form('form_fluent'); }, 10, 0);
add_action('fluentform_submission_inserted', function () { autoseopro_os_form('form_fluent'); }, 10, 0);
add_action('ninja_forms_after_submission', function () { autoseopro_os_form('form_ninja'); }, 10, 0);
add_action('forminator_form_after_save_entry', function () { autoseopro_os_form('form_forminator'); }, 10, 0);

/**
 * Contact clicks, the generic form catch and the form channel tag. Honours
 * Do-Not-Track and Global Privacy Control. 1.18.0: WhatsApp shorteners and
 * labels, ad click ids (paid + platform), and the visit's source kept in the
 * tab's sessionStorage (channel and platform/referring host only).
 */
add_action('wp_enqueue_scripts', function () {
    if (!autoseopro_fx_on('lead_tracking') || !autoseopro_os_ready() || is_admin() || is_feed()) { return; }
    $endpoint = esc_url_raw(rest_url('autoseopro/v1/lead'));
    $lists = autoseopro_os_lists();
    $js = "(function(){try{var n=navigator;if(n.doNotTrack==='1'||window.doNotTrack==='1'||n.msDoNotTrack==='1'||n.globalPrivacyControl===true)return;"
        . "var E=" . wp_json_encode($endpoint) . ",L=" . wp_json_encode($lists) . ",site=location.hostname.toLowerCase().replace(/^www[.]/,''),r='';"
        . "try{r=document.referrer?new URL(document.referrer).hostname.toLowerCase().replace(/^www[.]/,''):'';}catch(_){}"
        . "function m(h,l){for(var i=0;i<l.length;i++){var p=l[i];if(p.slice(-1)==='.'){if(h.indexOf(p)===0||h.indexOf('.'+p)>-1)return true;}else if(h===p||h.slice(-p.length-1)==='.'+p)return true;}return false;}"
        . "var q=new URLSearchParams(location.search),md=(q.get('utm_medium')||'').toLowerCase(),us=(q.get('utm_source')||'').toLowerCase();"
        . "function ch(){if(md){if(/^(cpc|ppc|paid.*|display|cpm|banner|retargeting)$/.test(md))return 'paid';if(/^(email|e-mail|e_mail|newsletter)$/.test(md))return 'email';if(/^(social|social-network|social-media|sm|social_media)$/.test(md))return 'social';if(md==='organic')return 'organic';if(md==='referral')return 'referral';}"
        . "if(us&&m(us,L.ai))return 'ai';if(!r)return 'direct';if(r===site||r.slice(-site.length-1)==='.'+site)return 'internal';if(m(r,L.ai))return 'ai';if(m(r,L.search))return 'organic';if(m(r,L.social))return 'social';if(m(r,L.email))return 'email';return 'referral';}"
        . "function pp(){for(var i=0;i<L.src.length;i++){if(new RegExp(L.src[i][0]).test(us))return L.src[i][1];}return q.get('fbclid')?'meta-ads':'other-ads';}"
        . "var c='',rh='';for(var k in L.ids){if(q.get(k)){c='paid';rh=L.ids[k];break;}}"
        . "if(!c){c=ch();rh=c==='referral'?r:c==='paid'?pp():'';}"
        . "var K='rk_lead_src',S=null,v=null;try{S=window.sessionStorage;v=JSON.parse(S.getItem(K)||'null');}catch(_){}"
        . "if((c==='internal'||c==='direct')&&v&&v.c){c=v.c;rh=v.r||'';}else{try{if(S)S.setItem(K,JSON.stringify({c:c,r:rh}));}catch(_){}}"
        . "function snd(s){var b=new URLSearchParams({s:s,c:c,p:location.pathname,r:rh});if(n.sendBeacon)n.sendBeacon(E,b);else fetch(E,{method:'POST',body:b,keepalive:true});}"
        . "function at(a,x){return a.getAttribute(x)||'';}"
        . "document.addEventListener('click',function(e){var t=e.target;if(!t||!t.closest)return;var a=t.closest('a[href],button,[role=button]');if(!a)return;"
        . "var h=at(a,'href').trim().toLowerCase(),lb=(at(a,'aria-label')+' '+at(a,'title')+' '+at(a,'class')+' '+at(a,'id')+' '+(a.textContent||'')).slice(0,500),s='';"
        . "if(h.indexOf('tel:')===0)s='click_tel';else if(h.indexOf('mailto:')===0)s='click_email';else if(h.indexOf('whatsapp:')===0||(h.indexOf('intent:')===0&&h.indexOf('com.whatsapp')>-1))s='click_whatsapp';"
        . "else{var x=/^(https?:)?[/][/]([^/?#:]+)/.exec(h),hh=x?x[2].replace(/^www[.]/,''):'';if((hh&&m(hh,L.wa))||/whats[ ]?app/i.test(lb))s='click_whatsapp';}"
        . "if(s)snd(s);},true);"
        . "document.addEventListener('submit',function(e){var f=e.target;if(!f||!f.querySelector)return;var fa=f.getAttribute('action')||'',own=true;if(fa){try{own=new URL(fa,location.href).hostname.toLowerCase().replace(/^www[.]/,'')===site;}catch(_){own=false;}}if(own){var i=f.querySelector('input[name=autoseopro_ch]');if(!i){i=document.createElement('input');i.type='hidden';i.name='autoseopro_ch';f.appendChild(i);}i.value=c+'|'+rh;}"
        . "if(f.getAttribute('data-rk-counted'))return;var k=(at(f,'class')+' '+at(f,'id')).toLowerCase(),ac=at(f,'action').toLowerCase();"
        . "if(/wpcf7-form|wpforms-form|elementor-form|gform_|frm-fluent-form|fluent_form|forminator-custom-form|nf-form/.test(k))return;"
        . "if(at(f,'role').toLowerCase()==='search'||/search|login|log-in|register|password|commentform|comment-form|woocommerce|cart|checkout/.test(k)||/wp-login[.]php|[?&]s=/.test(ac))return;"
        . "if(f.querySelector('input[type=password]')||!f.querySelector('input[type=email],input[type=tel],textarea'))return;"
        . "if(f.checkValidity&&!f.checkValidity())return;f.setAttribute('data-rk-counted','1');snd('form_other');},true);"
        . "}catch(_){}})();";
    wp_register_script('autoseopro-lead-tracking', false, array(), AUTOSEOPRO_PLUGIN_VERSION, true);
    wp_enqueue_script('autoseopro-lead-tracking');
    wp_add_inline_script('autoseopro-lead-tracking', $js);
}, 98);

function autoseopro_os_lead_endpoint($request) {
    $done = new WP_REST_Response(null, 204);
    if (!autoseopro_fx_on('lead_tracking') || !autoseopro_os_ready()) { return $done; }
    $origin = isset($_SERVER['HTTP_ORIGIN']) ? (string) esc_url_raw(wp_unslash($_SERVER['HTTP_ORIGIN'])) : '';
    if ($origin !== '' && strtolower(preg_replace('/^www[.]/', '', (string) wp_parse_url($origin, PHP_URL_HOST))) !== autoseopro_fx_home_host()) { return $done; }
    if (autoseopro_aiv_classify_ua(isset($_SERVER['HTTP_USER_AGENT']) ? (string) sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '') !== '') { return $done; }
    $source = (string) $request->get_param('s');
    if (!in_array($source, array('click_tel', 'click_whatsapp', 'click_email', 'form_other'), true)) { return $done; }
    $channel = (string) $request->get_param('c');
    $path = substr((string) $request->get_param('p'), 0, 512);
    autoseopro_os_count($source, in_array($channel, autoseopro_os_channels(), true) ? $channel : 'unknown', $path === '' ? '/' : $path, (string) $request->get_param('r'));
    return $done;
}

/** WooCommerce: orders per UTC day, channel and landing path, with revenue totals. No customer data. */
function autoseopro_os_woo_rows($days) {
    if (!function_exists('wc_get_orders') || !function_exists('wc_get_price_decimals')) { return array(); }
    $rows = array();
    $decimals = (int) wc_get_price_decimals();
    for ($i = 1; $i <= $days; $i++) {
        $start = strtotime(gmdate('Y-m-d', time() - $i * DAY_IN_SECONDS) . ' 00:00:00 UTC');
        $day = gmdate('Y-m-d', $start);
        $orders = wc_get_orders(array('type' => 'shop_order', 'status' => array('wc-processing', 'wc-completed', 'wc-on-hold'), 'date_created' => $start . '...' . ($start + DAY_IN_SECONDS - 1), 'limit' => 500, 'return' => 'objects'));
        foreach ((array) $orders as $order) {
            if (!is_object($order) || !method_exists($order, 'get_total')) { continue; }
            $type = (string) $order->get_meta('_wc_order_attribution_source_type');
            $referrer = (string) $order->get_meta('_wc_order_attribution_referrer');
            $ref_host = $referrer !== '' ? strtolower(preg_replace('/^www[.]/', '', (string) wp_parse_url($referrer, PHP_URL_HOST))) : '';
            $medium = (string) $order->get_meta('_wc_order_attribution_utm_medium');
            $utm_source = (string) $order->get_meta('_wc_order_attribution_utm_source');
            if ($type === 'organic') { $channel = autoseopro_os_host_in($ref_host, autoseopro_os_lists()['ai']) ? 'ai' : 'organic'; }
            elseif ($type === 'referral') { $channel = autoseopro_os_classify($ref_host, '', ''); }
            elseif ($type === 'utm') { $channel = autoseopro_os_classify($ref_host, $medium, $utm_source); }
            elseif ($type === 'typein' || $type === 'mobile_app') { $channel = 'direct'; }
            else { $channel = 'unknown'; }
            $entry = (string) $order->get_meta('_wc_order_attribution_session_entry');
            $path = $entry !== '' && autoseopro_fx_same_host($entry) ? autoseopro_aiv_clean_path((string) wp_parse_url($entry, PHP_URL_PATH)) : '/';
            $currency = strtoupper((string) $order->get_currency());
            if (!preg_match('/^[A-Z]{3}$/', $currency)) { continue; }
            $kept = $channel === 'referral' ? $ref_host : ($channel === 'paid' ? autoseopro_os_paid_platform($utm_source, false) : '');
            $key = $day . '|' . $channel . '|' . $path . '|' . $kept . '|' . $currency;
            if (!isset($rows[$key])) { $rows[$key] = array('day' => $day, 'source' => 'woo_order', 'channel' => $channel, 'path' => $path, 'referrer_host' => $kept, 'count' => 0, 'revenue_minor' => 0, 'currency' => $currency); }
            $rows[$key]['count']++;
            $rows[$key]['revenue_minor'] += (int) round(((float) $order->get_total()) * pow(10, $decimals));
        }
    }
    return array_values($rows);
}

/** The daily report's lead rows: the last complete days (the server replaces counts, so a resend is harmless). */
function autoseopro_os_lead_report() {
    global $wpdb;
    if (!autoseopro_fx_on('lead_tracking') || !autoseopro_os_ready()) { return array(); }
    $suppress = $wpdb->suppress_errors(true);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- retention clean-up of the plugin's own table.
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}autoseopro_leads WHERE day < %s", gmdate('Y-m-d', time() - (AUTOSEOPRO_OS_LEAD_DAYS + 2) * DAY_IN_SECONDS)));
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the daily report reads the live counts of the plugin's own table.
    $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT day, source, channel, path, ref_host, n FROM {$wpdb->prefix}autoseopro_leads WHERE day < %s AND day >= %s LIMIT 1000", gmdate('Y-m-d'), gmdate('Y-m-d', time() - AUTOSEOPRO_OS_LEAD_DAYS * DAY_IN_SECONDS)), ARRAY_A);
    $wpdb->suppress_errors($suppress);
    $out = array();
    foreach ($rows as $row) {
        $out[] = array('day' => (string) $row['day'], 'source' => (string) $row['source'], 'channel' => (string) $row['channel'], 'path' => (string) $row['path'], 'referrer_host' => (string) $row['ref_host'], 'count' => (int) $row['n']);
    }
    return array_merge($out, autoseopro_os_woo_rows(3));
}

/* ---------- 2. Core Web Vitals output fixes ---------- */

function autoseopro_os_featured_id() {
    if (!is_singular() || !function_exists('get_post_thumbnail_id')) { return 0; }
    return (int) get_post_thumbnail_id((int) get_queried_object_id());
}

/** Preload the featured image (the usual LCP element) with high priority. */
add_action('wp_head', function () {
    if (!autoseopro_fx_on('cwv_preload')) { return; }
    $id = autoseopro_os_featured_id();
    if ($id <= 0) { return; }
    $src = wp_get_attachment_image_src($id, 'large');
    if (!is_array($src) || empty($src[0])) { return; }
    $srcset = (string) wp_get_attachment_image_srcset($id, 'large');
    $sizes = (string) wp_get_attachment_image_sizes($id, 'large');
    echo '<link rel="preload" as="image" href="' . esc_url($src[0]) . '"' . ($srcset !== '' ? ' imagesrcset="' . esc_attr($srcset) . '"' : '') . ($sizes !== '' ? ' imagesizes="' . esc_attr($sizes) . '"' : '') . ' fetchpriority="high" data-asp="cwv">' . "\n";
}, 2);

add_filter('wp_get_attachment_image_attributes', function ($attr, $attachment) {
    if (!is_array($attr) || !is_object($attachment)) { return $attr; }
    if (autoseopro_fx_on('cwv_preload') && (int) $attachment->ID === autoseopro_os_featured_id() && !is_admin()) {
        $attr['fetchpriority'] = 'high';
        $attr['loading'] = 'eager';
    }
    return $attr;
}, 20, 2);

/** Path on disk of an uploads URL, or '' (never outside the uploads directory). */
function autoseopro_os_upload_path($url) {
    $uploads = wp_get_upload_dir();
    $base = (string) $uploads['baseurl'];
    $url = (string) preg_replace('/[?#].*$/', '', (string) $url);
    $url = preg_replace('/^https?:/', '', $url);
    $base = preg_replace('/^https?:/', '', $base);
    if ($base === '' || strpos($url, $base . '/') !== 0) { return ''; }
    $relative = substr($url, strlen($base) + 1);
    if (strpos($relative, '..') !== false) { return ''; }
    return trailingslashit((string) $uploads['basedir']) . rawurldecode($relative);
}

/** Lazy-load, dimensions and WebP for one content image; the first images of the page stay eager. */
function autoseopro_os_content_img($html, $context, $attachment_id) {
    static $seen = 0;
    if (!is_string($html) || is_admin() || is_feed() || !class_exists('WP_HTML_Tag_Processor')) { return $html; }
    $seen++;
    $tag = new WP_HTML_Tag_Processor($html);
    if (!$tag->next_tag('img')) { return $html; }
    $changed = false;
    if (autoseopro_fx_on('cwv_lazy') && $seen > AUTOSEOPRO_OS_ABOVE_FOLD && $tag->get_attribute('loading') === null && $tag->get_attribute('fetchpriority') !== 'high') {
        $tag->set_attribute('loading', 'lazy');
        if ($tag->get_attribute('decoding') === null) { $tag->set_attribute('decoding', 'async'); }
        $changed = true;
    }
    if (autoseopro_fx_on('cwv_dimensions') && ($tag->get_attribute('width') === null || $tag->get_attribute('height') === null)) {
        $id = (int) $attachment_id;
        if ($id <= 0) {
            $class = (string) $tag->get_attribute('class');
            if (preg_match('/wp-image-([0-9]+)/', $class, $match)) { $id = (int) $match[1]; }
        }
        $meta = $id > 0 ? wp_get_attachment_metadata($id) : false;
        if (is_array($meta) && !empty($meta['width']) && !empty($meta['height'])) {
            $width = (int) $meta['width'];
            $height = (int) $meta['height'];
            $src = (string) $tag->get_attribute('src');
            if (!empty($meta['sizes']) && is_array($meta['sizes'])) {
                foreach ($meta['sizes'] as $size) {
                    if (is_array($size) && !empty($size['file']) && strpos($src, '/' . $size['file']) !== false) { $width = (int) $size['width']; $height = (int) $size['height']; break; }
                }
            }
            if ($width > 0 && $height > 0) { $tag->set_attribute('width', (string) $width); $tag->set_attribute('height', (string) $height); $changed = true; }
        }
    }
    $html = $changed ? $tag->get_updated_html() : $html;
    return autoseopro_os_webp_picture($html);
}
add_filter('wp_content_img_tag', 'autoseopro_os_content_img', 20, 3);
add_filter('post_thumbnail_html', function ($html) { return is_string($html) && $html !== '' ? autoseopro_os_webp_picture($html) : $html; }, 20);

/** Wrap an <img> in <picture> with WebP copies, only when every candidate has one. */
function autoseopro_os_webp_picture($html) {
    if (!autoseopro_fx_on('media_optimize') || autoseopro_fx_on('media_restore') || strpos($html, '<picture') !== false || !class_exists('WP_HTML_Tag_Processor')) { return $html; }
    $tag = new WP_HTML_Tag_Processor($html);
    if (!$tag->next_tag('img')) { return $html; }
    $src = (string) $tag->get_attribute('src');
    $srcset = (string) $tag->get_attribute('srcset');
    if ($src === '' || !preg_match('/[.](jpe?g|png)$/i', (string) preg_replace('/[?#].*$/', '', $src))) { return $html; }
    $candidates = $srcset !== '' ? array_map('trim', explode(',', $srcset)) : array($src);
    $webp = array();
    foreach ($candidates as $candidate) {
        $parts = preg_split('/[ ]+/', trim($candidate), 2);
        $url = (string) $parts[0];
        $path = autoseopro_os_upload_path($url);
        if ($path === '' || !file_exists($path . '.webp')) { return $html; }
        $webp[] = $url . '.webp' . (isset($parts[1]) ? ' ' . $parts[1] : '');
    }
    $sizes = (string) $tag->get_attribute('sizes');
    return '<picture><source type="image/webp" srcset="' . esc_attr(implode(', ', $webp)) . '"' . ($sizes !== '' ? ' sizes="' . esc_attr($sizes) . '"' : '') . '>' . $html . '</picture>';
}

/* ---------- 3. media library: scan, optimise, restore ---------- */

add_action('init', function () {
    if (!wp_next_scheduled('autoseopro_os_media_hook')) { wp_schedule_event(time() + 900, 'hourly', 'autoseopro_os_media_hook'); }
});
register_deactivation_hook(__FILE__, function () {
    $timestamp = wp_next_scheduled('autoseopro_os_media_hook');
    if ($timestamp) { wp_unschedule_event($timestamp, 'autoseopro_os_media_hook'); }
});
add_action('autoseopro_os_media_hook', 'autoseopro_os_media_run');

function autoseopro_os_media_state() {
    $state = get_option('autoseopro_os_media', array());
    $defaults = array('scan_cursor' => 0, 'scan_done' => false, 'candidates' => 0, 'candidate_bytes' => 0, 'estimated' => 0, 'pass' => array('candidates' => 0, 'bytes' => 0, 'estimated' => 0), 'cursor' => 0, 'optimized' => 0, 'saved' => 0, 'webp' => 0, 'restored' => 0, 'failed' => 0);
    return is_array($state) ? array_merge($defaults, $state) : $defaults;
}

/** Every file of one attachment: the main file and its generated sizes, as absolute paths. */
function autoseopro_os_attachment_files($id) {
    $file = get_attached_file($id);
    if (!is_string($file) || $file === '' || !file_exists($file)) { return array(); }
    $files = array($file);
    $meta = wp_get_attachment_metadata($id);
    if (is_array($meta) && !empty($meta['sizes']) && is_array($meta['sizes'])) {
        $dir = trailingslashit(dirname($file));
        foreach ($meta['sizes'] as $size) {
            if (is_array($size) && !empty($size['file']) && file_exists($dir . $size['file'])) { $files[] = $dir . $size['file']; }
        }
    }
    return array_values(array_unique($files));
}

function autoseopro_os_relative($path) {
    $uploads = wp_get_upload_dir();
    $base = trailingslashit((string) $uploads['basedir']);
    return strpos($path, $base) === 0 ? substr($path, strlen($base)) : '';
}

/** Writes a WebP copy next to one image (the original is never changed); returns 0, or -1 on failure. */
function autoseopro_os_optimize_file($path, &$webp_created) {
    $size = (int) @filesize($path);
    if ($size <= 0 || $size > AUTOSEOPRO_OS_MEDIA_MAX_BYTES) { return 0; }
    $relative = autoseopro_os_relative($path);
    if ($relative === '') { return 0; }
    $saved = 0;
    if (!file_exists($path . '.webp') && wp_image_editor_supports(array('mime_type' => 'image/webp'))) {
        $editor = wp_get_image_editor($path);
        if (!is_wp_error($editor)) {
            $editor->set_quality(AUTOSEOPRO_OS_JPEG_QUALITY);
            $result = $editor->save($path . '.webp', 'image/webp');
            if (!is_wp_error($result) && file_exists($path . '.webp')) {
                if ((int) filesize($path . '.webp') >= (int) filesize($path)) { wp_delete_file($path . '.webp'); }
                else { $webp_created++; }
            }
        }
    }
    return $saved;
}

function autoseopro_os_media_run() {
    if (!autoseopro_fx_on('media_scan') && !autoseopro_fx_on('media_optimize') && !autoseopro_fx_on('media_restore')) { return; }
    if (get_transient('autoseopro_os_media_lock')) { return; }
    set_transient('autoseopro_os_media_lock', 1, 10 * MINUTE_IN_SECONDS);
    $deadline = time() + AUTOSEOPRO_OS_MEDIA_SECONDS;
    $state = autoseopro_os_media_state();
    global $wpdb;
    if (autoseopro_fx_on('media_restore')) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- batch walk over core tables using our own marker key; the rows change while it runs, so a cache would be wrong.
        $ids = $wpdb->get_col($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT %d", '_autoseopro_os_files', AUTOSEOPRO_OS_MEDIA_BATCH * 3));
        foreach ((array) $ids as $id) {
            if (time() > $deadline) { break; }
            $files = get_post_meta((int) $id, '_autoseopro_os_files', true);
            foreach ((array) $files as $relative) {
                if (!is_string($relative) || strpos($relative, '..') !== false) { continue; }
                $uploads = wp_get_upload_dir();
                $path = trailingslashit((string) $uploads['basedir']) . $relative;
                if (file_exists($path . '.webp')) { wp_delete_file($path . '.webp'); }
            }
            delete_post_meta((int) $id, '_autoseopro_os_files');
            delete_post_meta((int) $id, '_autoseopro_os_done');
            $state['restored']++;
        }
        $state['cursor'] = 0;
        $state['optimized'] = 0;
        $state['saved'] = 0;
        $state['webp'] = 0;
    } elseif (autoseopro_fx_on('media_optimize')) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- batch walk over the media library in small steps; the cursor moves on every run, so a cache would be wrong.
        $ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN ('image/jpeg', 'image/png') AND ID > %d ORDER BY ID ASC LIMIT %d", (int) $state['cursor'], AUTOSEOPRO_OS_MEDIA_BATCH));
        foreach ((array) $ids as $id) {
            if (time() > $deadline) { break; }
            $id = (int) $id;
            $state['cursor'] = $id;
            if (get_post_meta($id, '_autoseopro_os_done', true)) { continue; }
            $touched = array();
            $webp = 0;
            $saved = 0;
            $failed = false;
            foreach (autoseopro_os_attachment_files($id) as $path) {
                $result = autoseopro_os_optimize_file($path, $webp);
                if ($result < 0) { $failed = true; continue; }
                $saved += $result;
                $relative = autoseopro_os_relative($path);
                if ($relative !== '' && ($result > 0 || file_exists($path . '.webp'))) { $touched[] = $relative; }
            }
            if ($touched) { update_post_meta($id, '_autoseopro_os_files', $touched); }
            update_post_meta($id, '_autoseopro_os_done', 1);
            if ($failed) { $state['failed']++; } else { $state['optimized']++; }
            $state['saved'] += $saved;
            $state['webp'] += $webp;
        }
    }
    if (autoseopro_fx_on('media_scan') && !$state['scan_done'] && time() <= $deadline) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- batch walk over the media library in small steps; the cursor moves on every run, so a cache would be wrong.
        $ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN ('image/jpeg', 'image/png') AND ID > %d ORDER BY ID ASC LIMIT %d", (int) $state['scan_cursor'], 200));
        if (!$ids) {
            $state['candidates'] = (int) $state['pass']['candidates'];
            $state['candidate_bytes'] = (int) $state['pass']['bytes'];
            $state['estimated'] = (int) $state['pass']['estimated'];
            $state['pass'] = array('candidates' => 0, 'bytes' => 0, 'estimated' => 0);
            $state['scan_cursor'] = 0;
            $state['scan_done'] = true;
        }
        foreach ((array) $ids as $id) {
            $id = (int) $id;
            $state['scan_cursor'] = $id;
            if (get_post_meta($id, '_autoseopro_os_done', true)) { continue; }
            $file = get_attached_file($id);
            $size = is_string($file) && file_exists($file) ? (int) filesize($file) : 0;
            if ($size < AUTOSEOPRO_OS_MEDIA_MIN_BYTES) { continue; }
            $state['pass']['candidates']++;
            $state['pass']['bytes'] += $size;
            $state['pass']['estimated'] += (int) round($size * (preg_match('/[.]png$/i', (string) $file) ? 0.3 : 0.25));
        }
    }
    update_option('autoseopro_os_media', $state, false);
    delete_transient('autoseopro_os_media_lock');
}

/** The daily report's media section. A finished scan restarts weekly so new uploads are counted. */
function autoseopro_os_media_report() {
    if (!autoseopro_fx_on('media_scan') && !autoseopro_fx_on('media_optimize') && !autoseopro_fx_on('media_restore')) { return array(); }
    global $wpdb;
    $state = autoseopro_os_media_state();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- progress count for the daily report; it must be the live number.
    $remaining = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN ('image/jpeg', 'image/png') AND ID > %d", (int) $state['cursor']));
    $editor = class_exists('Imagick') ? 'imagick' : (function_exists('imagecreatefromjpeg') ? 'gd' : 'none');
    if ($state['scan_done'] && (int) gmdate('N') === 1) { $state['scan_done'] = false; update_option('autoseopro_os_media', $state, false); }
    return array(
        'candidates' => (int) $state['candidates'], 'candidate_bytes' => (int) $state['candidate_bytes'], 'estimated_savings_bytes' => (int) $state['estimated'],
        'optimized' => (int) $state['optimized'], 'saved_bytes' => (int) $state['saved'], 'webp_created' => (int) $state['webp'], 'restored' => (int) $state['restored'],
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- count of our own backup markers for the daily report; it must be the live number.
        'backups' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", '_autoseopro_os_files')),
        'remaining' => autoseopro_fx_on('media_optimize') ? $remaining : 0, 'failed' => (int) $state['failed'], 'scanned_all' => (bool) $state['scan_done'],
        'editor' => $editor, 'webp_supported' => wp_image_editor_supports(array('mime_type' => 'image/webp')),
    );
}

/* ---------- 4. site change signals (1.18.0) ---------- */

define('AUTOSEOPRO_CS_MAX', 40);

function autoseopro_cs_kinds() { return array('page_saved', 'page_removed', 'theme_switched', 'theme_updated', 'theme_edited', 'plugin_updated', 'plugin_activated', 'plugin_deactivated', 'plugin_edited', 'core_updated', 'menu_saved', 'customizer_saved', 'widgets_saved'); }

function autoseopro_cs_queue() {
    $queue = get_option('autoseopro_site_changes', array());
    if (!is_array($queue) || !isset($queue['seq'], $queue['items']) || !is_array($queue['items'])) { $queue = array('seq' => 0, 'items' => array()); }
    return $queue;
}

/**
 * Queue one change: its kind, the page address (page kinds) or the theme or
 * plugin name, and the time. Never who made it. The same change again only
 * moves to the end with a new time, so a page saved ten times is one entry.
 */
function autoseopro_cs_record($kind, $url = '', $name = '') {
    if (!autoseopro_fx_on('site_changes') || (string) get_option('autoseopro_plugin_token', '') === '' || !in_array($kind, autoseopro_cs_kinds(), true)) { return; }
    $url = $url !== '' ? (string) esc_url_raw((string) $url, array('http', 'https')) : '';
    $name = substr(sanitize_text_field((string) $name), 0, 80);
    $queue = autoseopro_cs_queue();
    foreach ($queue['items'] as $index => $item) {
        if (is_array($item) && isset($item['kind'], $item['url'], $item['name']) && $item['kind'] === $kind && $item['url'] === $url && $item['name'] === $name) { unset($queue['items'][$index]); }
    }
    $queue['seq'] = (int) $queue['seq'] + 1;
    $queue['items'][] = array('id' => (int) $queue['seq'], 'kind' => $kind, 'url' => $url, 'name' => $name, 'at' => time());
    $queue['items'] = array_slice(array_values($queue['items']), -AUTOSEOPRO_CS_MAX);
    update_option('autoseopro_site_changes', $queue, false);
    // Send it with a poll in about five minutes instead of waiting for the next one (WordPress drops a duplicate within ten).
    if (!wp_next_scheduled('autoseopro_fallback_publish_hook', array('changes'))) { wp_schedule_single_event(time() + 300, 'autoseopro_fallback_publish_hook', array('changes')); }
}

/** What the next poll sends. */
function autoseopro_cs_pending() {
    if (!autoseopro_fx_on('site_changes')) { delete_option('autoseopro_site_changes'); return array(); }
    $queue = autoseopro_cs_queue();
    return array_values($queue['items']);
}

/** AutoSeoPro.ai stored everything up to this id: drop it from the queue. */
function autoseopro_cs_ack($ack) {
    $ack = (int) $ack;
    if ($ack <= 0) { return; }
    $queue = autoseopro_cs_queue();
    $before = count($queue['items']);
    $queue['items'] = array_values(array_filter($queue['items'], function ($item) use ($ack) { return is_array($item) && isset($item['id']) && (int) $item['id'] > $ack; }));
    if (count($queue['items']) !== $before) { update_option('autoseopro_site_changes', $queue, false); }
}

function autoseopro_cs_own_plugin($plugin) {
    return (string) $plugin === plugin_basename(__FILE__);
}

function autoseopro_cs_plugin_name($plugin) {
    $plugin = (string) $plugin;
    $slug = strpos($plugin, '/') !== false ? substr($plugin, 0, strpos($plugin, '/')) : preg_replace('/[.]php$/', '', $plugin);
    return (string) $slug;
}

/** Pages and posts: published, changed or taken down. Block themes keep their templates as posts: a theme edit. */
add_action('transition_post_status', function ($new_status, $old_status, $post) {
    if (!is_object($post) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post) || wp_is_post_autosave($post)) { return; }
    if (in_array($post->post_type, array('wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation'), true)) {
        if ($new_status === 'publish') { autoseopro_cs_record('theme_edited', '', (string) get_stylesheet()); }
        return;
    }
    if ($new_status !== 'publish' && $old_status !== 'publish') { return; }
    if (!function_exists('is_post_type_viewable') || !is_post_type_viewable($post->post_type) || $post->post_type === 'attachment') { return; }
    $url = (string) get_permalink($post);
    if ($url === '') { return; }
    autoseopro_cs_record($new_status === 'publish' ? 'page_saved' : 'page_removed', $url);
}, 20, 3);

add_action('switch_theme', function ($new_name) { autoseopro_cs_record('theme_switched', '', (string) $new_name); }, 20, 1);

add_action('upgrader_process_complete', function ($upgrader, $options) {
    if (!is_array($options) || !isset($options['type'])) { return; }
    if ($options['type'] === 'theme') {
        $themes = isset($options['themes']) && is_array($options['themes']) ? $options['themes'] : array('');
        foreach (array_slice($themes, 0, 5) as $theme) { autoseopro_cs_record('theme_updated', '', (string) $theme); }
    } elseif ($options['type'] === 'plugin') {
        $plugins = isset($options['plugins']) && is_array($options['plugins']) ? $options['plugins'] : (isset($options['plugin']) ? array($options['plugin']) : array());
        foreach (array_slice($plugins, 0, 10) as $plugin) {
            if (!autoseopro_cs_own_plugin($plugin)) { autoseopro_cs_record('plugin_updated', '', autoseopro_cs_plugin_name($plugin)); }
        }
    } elseif ($options['type'] === 'core') {
        autoseopro_cs_record('core_updated', '', '');
    }
}, 20, 2);

add_action('activated_plugin', function ($plugin) { if (!autoseopro_cs_own_plugin($plugin)) { autoseopro_cs_record('plugin_activated', '', autoseopro_cs_plugin_name($plugin)); } }, 20, 1);
add_action('deactivated_plugin', function ($plugin) { if (!autoseopro_cs_own_plugin($plugin)) { autoseopro_cs_record('plugin_deactivated', '', autoseopro_cs_plugin_name($plugin)); } }, 20, 1);

add_action('wp_update_nav_menu', function () { autoseopro_cs_record('menu_saved', '', ''); }, 20, 0);
add_action('customize_save_after', function () { autoseopro_cs_record('customizer_saved', '', (string) get_stylesheet()); }, 20, 0);
add_action('update_option_sidebars_widgets', function () { autoseopro_cs_record('widgets_saved', '', ''); }, 20, 0);

add_action('rest_api_init', function () {
    register_rest_route('autoseopro/v1', '/lead', array(
        'methods' => 'POST',
        // Public on purpose: an anonymous visitor's browser sends this counter beacon. It stores no personal data, is limited to this site's own origin and a daily cap, and ignores crawlers.
        'permission_callback' => '__return_true',
        'callback' => 'autoseopro_os_lead_endpoint',
    ));
});


/* ============================================================
 * PLUGIN FEATURES (1.12.0) — each one switched on per website in the
 * AutoSeoPro.ai portal; the flags arrive with the regular poll. A flag that
 * was never received is OFF. Every change is logged and reversible.
 * ============================================================ */
define('AUTOSEOPRO_REPORT_URL', 'https://autoseopro.ai/api/plugin/daily-report');
define('AUTOSEOPRO_SCHEDULED_URL', 'https://autoseopro.ai/api/plugin/scheduled');
define('AUTOSEOPRO_FX_DB_VERSION', '1');
define('AUTOSEOPRO_FX_404_MAX_ROWS', 1000);
define('AUTOSEOPRO_FX_404_REPORT', 200);
define('AUTOSEOPRO_FX_REDIRECTS_MAX', 500);
define('AUTOSEOPRO_FX_LINKS_PER_POST', 3);
define('AUTOSEOPRO_FX_LLMS_MAX_BYTES', 65536);
define('AUTOSEOPRO_FX_NOTES_MAX', 20);
define('AUTOSEOPRO_FX_VITALS_SAMPLE', 0.1);
define('AUTOSEOPRO_FX_VITALS_DAYS', 7);
define('AUTOSEOPRO_FX_VITALS_DAILY_CAP', 5000);

/** metric => array(bucket width, bucket count); one overflow bucket follows. Same values as the dashboard. */
function autoseopro_fx_vital_buckets() {
    return array('lcp' => array(250, 40), 'inp' => array(25, 40), 'cls' => array(0.025, 40), 'ttfb' => array(100, 50));
}

/* ---------- feature switches: the site administrator's own settings ---------- */

/** name => array(label, description, sends data to the service, needs the connection). */
function autoseopro_fx_choices() {
    return array(
        'social_tags'          => array(__('Social sharing tags', 'autoseopro'), __('Prints Open Graph and Twitter card tags in the page head. Skipped when an SEO plugin already prints them.', 'autoseopro'), false, false),
        'faq_schema'           => array(__('FAQ rich results', 'autoseopro'), __('Adds FAQ structured data to posts made by this service that have a FAQ section.', 'autoseopro'), false, false),
        'alt_fill'             => array(__('Fill empty image alt text', 'autoseopro'), __('Shows the alt text a media item already has where a page prints the image with an empty alt. Nothing is stored.', 'autoseopro'), false, false),
        'x_default'            => array(__('Add the x-default language link', 'autoseopro'), __('On a page that already lists language alternates, adds the missing x-default link to your own site language. Nothing is added when the site language is unclear.', 'autoseopro'), false, false),
        'product_schema'       => array(__('Add product structured data', 'autoseopro'), __('Adds product data to WooCommerce product pages that have none, from the name, description, image, SKU and price the product already holds.', 'autoseopro'), false, false),
        'cache_headers'        => array(__('Browser and CDN cache headers', 'autoseopro'), __('Sends a cache header on public pages for logged-out visitors only, never on carts, checkouts, accounts or searches, and never over a header already sent.', 'autoseopro'), false, false),
        'security_headers'     => array(__('Basic security headers', 'autoseopro'), __('Adds X-Content-Type-Options, Referrer-Policy and X-Frame-Options when your server does not already send them.', 'autoseopro'), false, false),
        'cwv_lazy'             => array(__('Lazy-load images below the fold', 'autoseopro'), __('Adds loading="lazy" to images that are not near the top of the page.', 'autoseopro'), false, false),
        'cwv_preload'          => array(__('Preload the featured image', 'autoseopro'), __('Tells the browser to fetch the featured image early.', 'autoseopro'), false, false),
        'cwv_dimensions'       => array(__('Add missing image sizes', 'autoseopro'), __('Adds width and height to images that have none, so the page does not jump while loading.', 'autoseopro'), false, false),
        'media_scan'           => array(__('Scan the media library for large images', 'autoseopro'), __('Reads your media library in small batches and shows how much space optimised images would save. Changes nothing.', 'autoseopro'), false, false),
        'media_optimize'       => array(__('Optimise images', 'autoseopro'), __('Makes lighter WebP copies next to your images in the uploads folder and serves them to browsers that support them. Your original images are never changed or overwritten.', 'autoseopro'), false, false),
        'media_restore'        => array(__('Restore original images', 'autoseopro'), __('Deletes the WebP copies this plugin made and stops using them. Your original images are never changed.', 'autoseopro'), false, false),
        'redirects'            => array(__('Broken-link redirects and 404 counts', 'autoseopro'), __('Counts the addresses of pages that were not found (address and the referring site name only, no IP address, no user agent) and serves 301 redirects that you approved in AutoSeoPro.ai. The counts are sent to AutoSeoPro.ai once a day while the site is connected.', 'autoseopro'), true, true),
        'web_vitals'           => array(__('Page speed measurements', 'autoseopro'), __('A small script in the visitor\'s browser measures loading speed for about 10 percent of page views (it is skipped when the browser sends Do Not Track). Only daily totals are stored and sent to AutoSeoPro.ai while the site is connected. No IP address, no cookie.', 'autoseopro'), true, true),
        'lead_tracking'        => array(__('Lead counts by source', 'autoseopro'), __('Counts form submissions and contact clicks by source and landing page, as daily totals. On this website\'s own forms it adds a hidden field with the visit\'s channel and referring site name, so your own form notifications can show where a lead came from; it is never added to a form that sends to another website or service. With WooCommerce active it also counts orders per day, channel, landing page and referrer or ad platform, with the order revenue total and currency. No names, e-mail addresses, order contents or IP addresses. These totals are sent to AutoSeoPro.ai once a day while the site is connected.', 'autoseopro'), true, true),
        'old_post_links'       => array(__('Internal links in older posts', 'autoseopro'), __('Lets AutoSeoPro.ai add or remove one approved internal link in an older post (a marked link around text that is already there).', 'autoseopro'), false, true),
        'llms_txt'             => array(__('llms.txt file', 'autoseopro'), __('Serves /llms.txt from the copy AutoSeoPro.ai sends, when no real llms.txt file exists.', 'autoseopro'), false, true),
        'fact_notes'           => array(__('Claims-to-check box in the editor', 'autoseopro'), __('Shows a read-only box in the post editor with statements AutoSeoPro.ai could not match to a source.', 'autoseopro'), false, true),
        'scheduled_publishing' => array(__('Scheduled articles', 'autoseopro'), __('Lets articles you approved in AutoSeoPro.ai arrive as scheduled posts. At the scheduled minute the plugin asks AutoSeoPro.ai once more and moves the post back to draft unless the answer is yes.', 'autoseopro'), true, true),
        'site_changes'         => array(__('Share site changes with AutoSeoPro.ai', 'autoseopro'), __('Off unless you switch it on. While the site is connected, the regular check sends AutoSeoPro.ai a short list of changes made on this site so it can recheck the pages involved: the address of a page or post that was published, updated or taken down; the name of a theme or plugin that was activated, deactivated, switched or updated; that WordPress itself was updated; that a menu, the widgets or the Customizer were saved; each with its time. It also sends the names (never settings or content) of the active caching and security plugins. It never sends who made a change. Switching it off deletes the list that was not sent yet.', 'autoseopro'), true, true),
    );
}

function autoseopro_fx_settings_section() {
    if (!current_user_can('manage_options')) { return; }
    if (isset($_POST['autoseopro_fx_save'])) {
        check_admin_referer('autoseopro_fx_settings');
        $posted = isset($_POST['autoseopro_fx']) && is_array($_POST['autoseopro_fx']) ? array_map('sanitize_text_field', wp_unslash($_POST['autoseopro_fx'])) : array();
        $received = array();
        foreach (autoseopro_fx_feature_names() as $name) { $received[$name] = isset($posted[$name]); }
        autoseopro_fx_store_flags($received);
        if (!autoseopro_fx_on('site_changes')) { delete_option('autoseopro_site_changes'); }
        echo '<div class="updated"><p>' . esc_html__('Settings saved.', 'autoseopro') . '</p></div>';
    }
    $connected = (string) get_option('autoseopro_plugin_token', '') !== '';
    ?>
    <h2><?php echo esc_html__('Features', 'autoseopro'); ?></h2>
    <p><?php echo esc_html__('Every feature below is off until you switch it on. Nothing here is switched on or off by AutoSeoPro.ai. Features marked "uses the connection" only do something while this site is connected to your AutoSeoPro.ai account.', 'autoseopro'); ?></p>
    <form method="POST">
        <?php wp_nonce_field('autoseopro_fx_settings'); ?>
        <table class="form-table" role="presentation">
            <?php foreach (autoseopro_fx_choices() as $name => $choice) : ?>
                <tr>
                    <th scope="row"><label for="autoseopro_fx_<?php echo esc_attr($name); ?>"><?php echo esc_html($choice[0]); ?></label></th>
                    <td>
                        <input type="checkbox" id="autoseopro_fx_<?php echo esc_attr($name); ?>" name="autoseopro_fx[<?php echo esc_attr($name); ?>]" <?php checked(autoseopro_fx_on($name)); ?>>
                        <p class="description"><?php echo esc_html($choice[1]); ?>
                            <?php if ($choice[3] && !$connected) { echo ' ' . esc_html__('(Uses the connection: connect the site first.)', 'autoseopro'); } ?>
                        </p>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php submit_button(__('Save', 'autoseopro'), 'secondary', 'autoseopro_fx_save', false); ?>
    </form>
    <?php
}

function autoseopro_fx_feature_names() {
    return array('site_changes', 'redirects', 'old_post_links', 'social_tags', 'faq_schema', 'web_vitals', 'llms_txt', 'fact_notes', 'scheduled_publishing', 'lead_tracking', 'cwv_lazy', 'cwv_preload', 'cwv_dimensions', 'media_scan', 'media_optimize', 'media_restore', 'alt_fill', 'x_default', 'cache_headers', 'security_headers', 'product_schema');
}

function autoseopro_fx_on($name) {
    $flags = get_option('autoseopro_features', array());
    return is_array($flags) && isset($flags[$name]) && $flags[$name] === true;
}

function autoseopro_fx_home_host() {
    return strtolower(preg_replace('/^www[.]/', '', (string) wp_parse_url(home_url(), PHP_URL_HOST)));
}

/** A 301 to an address already checked to be on this site (www or not): WordPress's safe redirect, with that one host allowed. */
function autoseopro_fx_redirect($target) {
    $host = (string) wp_parse_url((string) $target, PHP_URL_HOST);
    if ($host !== '') {
        add_filter('allowed_redirect_hosts', function ($hosts) use ($host) { $hosts = (array) $hosts; $hosts[] = $host; return $hosts; });
    }
    wp_safe_redirect($target, 301, AUTOSEOPRO_PLUGIN_AUTHOR);
}

function autoseopro_fx_same_host($url) {
    $parts = wp_parse_url((string) $url);
    if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme']) || !in_array($parts['scheme'], array('http', 'https'), true)) { return false; }
    return strtolower(preg_replace('/^www[.]/', '', $parts['host'])) === autoseopro_fx_home_host();
}

/** Lower-case path without a trailing slash: the key both sides compare redirects on. */
function autoseopro_fx_path_key($path) {
    $path = strtolower((string) $path);
    $path = '/' . trim($path, '/');
    return $path;
}

/**
 * 1.17.0: addresses left by spam or a hacked site (/word/w1194..., /12345.htm,
 * shop-outlet words, CJK keyword pages; src/lib/spam-url-rules.ts, shared with spam detection and the top-country count) are
 * never redirected to a live page and never counted: they stay 404/410.
 */
function autoseopro_fx_is_spam_path($path) {
    $p = strtolower(rawurldecode((string) $path));
    return (bool) (preg_match('#/[a-z0-9]{1,20}/[a-z]{1,3}[0-9]{4,}#', $p) || preg_match('#(?:^|/)[a-z]{1,2}[0-9]{4,}[a-z0-9]*(?:\.(?:html?|php|aspx?))?(?:/|$)#', $p) || preg_match('#(?:^|/)(?=(?:[a-z]*[0-9]){4})(?=(?:[0-9]*[a-z]){2})[a-z0-9]{10,}(?:\.(?:html?|php|aspx?))?(?:/|$)#', $p) || preg_match('#(?:^|/)[0-9]{4,}\.(?:html?|php|aspx?)/?$#', $p) || preg_match('#(?:^|[^a-z])(?:outlet|cheap|replica|replicas|discount|discounts|knockoff|knockoffs|counterfeit|casino|casinos|betting|gambling|gacor|togel|viagra|cialis|porn|xxx|payday)(?:$|[^a-z])#', $p) || preg_match('/[\\p{Han}\\p{Hiragana}\\p{Katakana}\\p{Hangul}]/u', $p));
}

function autoseopro_fx_request_path() {
    $uri = isset($_SERVER['REQUEST_URI']) ? (string) esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
    $path = (string) wp_parse_url($uri, PHP_URL_PATH);
    return autoseopro_aiv_clean_path($path);
}

/* ---------- poll: what the plugin sends, and what it accepts back ---------- */

function autoseopro_fx_poll_fields() {
    return array(
        'plugin_version'   => AUTOSEOPRO_PLUGIN_VERSION,
        'redirects_sha256' => (string) get_option('autoseopro_redirects_sha', ''),
        'llms_built_at'    => (int) get_option('autoseopro_llms_built_at', 0),
        'scheduled_known'  => autoseopro_fx_scheduled_known(),
        'site_changes'     => function_exists('autoseopro_cs_pending') ? autoseopro_cs_pending() : array(),
        // 1.21.0: what this build can do and what the site runs (names only), so the platform never has to guess from the version number.
        'capabilities'     => function_exists('autoseopro_capabilities') ? autoseopro_capabilities() : array(),
        'environment'      => (autoseopro_fx_on('site_changes') && function_exists('autoseopro_environment')) ? autoseopro_environment() : array(),
    );
}

/** Switches whose change alters what pages print: a cached page would keep the old output. */
function autoseopro_fx_output_features() {
    return array('social_tags', 'faq_schema', 'web_vitals', 'lead_tracking', 'cwv_lazy', 'cwv_preload', 'cwv_dimensions', 'media_optimize', 'media_restore', 'alt_fill', 'x_default', 'product_schema');
}

/** Purge the page cache of the common caching plugins (each only when it is installed). */
function autoseopro_fx_purge_page_cache() {
    if (has_action('litespeed_purge_all')) { do_action('litespeed_purge_all'); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own public purge action
    if (function_exists('rocket_clean_domain')) { rocket_clean_domain(); }
    if (function_exists('w3tc_flush_all')) { w3tc_flush_all(); }
    if (function_exists('wp_cache_clear_cache')) { wp_cache_clear_cache(); }
    if (function_exists('wpfc_clear_all_cache')) { wpfc_clear_all_cache(true); }
    if (function_exists('sg_cachepress_purge_cache')) { sg_cachepress_purge_cache(); }
    if (function_exists('autoseopro_cache_purge_all_more')) { autoseopro_cache_purge_all_more(); }
    do_action('autoseopro_page_cache_purged');
}

/** Store the received switches; true when anything changed. A change to page output purges the page cache. */
function autoseopro_fx_store_flags($received) {
    $flags = array();
    foreach (autoseopro_fx_feature_names() as $name) {
        $flags[$name] = isset($received[$name]) && $received[$name] === true;
    }
    $before = get_option('autoseopro_features', array());
    if ($before === $flags) { return false; }
    update_option('autoseopro_features', $flags, true);
    foreach (autoseopro_fx_output_features() as $name) {
        $was = is_array($before) && isset($before[$name]) && $before[$name] === true;
        if ($was !== $flags[$name]) { autoseopro_fx_purge_page_cache(); break; }
    }
    return true;
}

function autoseopro_fx_receive($body) {
    if (!is_array($body)) { return; }
    // 1.18.0: AutoSeoPro.ai stored the queued site changes up to this id.
    if (isset($body['site_changes_ack']) && function_exists('autoseopro_cs_ack')) { autoseopro_cs_ack((int) $body['site_changes_ack']); }
    if (isset($body['redirects'], $body['redirects_sha256']) && is_array($body['redirects']) && is_string($body['redirects_sha256']) && preg_match('/^[a-f0-9]{64}$/', $body['redirects_sha256'])) {
        $map = array();
        foreach (array_slice($body['redirects'], 0, AUTOSEOPRO_FX_REDIRECTS_MAX) as $row) {
            if (!is_array($row) || !isset($row['source'], $row['target']) || !is_string($row['source']) || !is_string($row['target'])) { continue; }
            $source = autoseopro_fx_path_key(autoseopro_aiv_clean_path($row['source']));
            $target = esc_url_raw($row['target'], array('http', 'https'));
            if ($source === '/' || $target === '' || !autoseopro_fx_same_host($target) || autoseopro_fx_is_spam_path($source)) { continue; }
            if (autoseopro_fx_path_key((string) wp_parse_url($target, PHP_URL_PATH)) === $source) { continue; }
            $map[$source] = $target;
        }
        // One hop only: a target that is itself a source is dropped.
        foreach ($map as $source => $target) {
            if (isset($map[autoseopro_fx_path_key((string) wp_parse_url($target, PHP_URL_PATH))])) { unset($map[$source]); }
        }
        $redirects_before = get_option('autoseopro_redirects', array());
        update_option('autoseopro_redirects', $map, true);
        update_option('autoseopro_redirects_sha', $body['redirects_sha256'], false);
        // 1.22.2: a cached 404 at a new redirect's old address (or a cached redirect at a removed one) must not outlive the rule.
        if (function_exists('autoseopro_cache_redirect_sources')) { autoseopro_cache_purge_redirect_sources(autoseopro_cache_redirect_sources($redirects_before, $map)); }
    }
    if (isset($body['llms_txt']) && is_string($body['llms_txt']) && $body['llms_txt'] !== '' && strlen($body['llms_txt']) <= AUTOSEOPRO_FX_LLMS_MAX_BYTES) {
        update_option('autoseopro_llms_txt', wp_check_invalid_utf8($body['llms_txt']), false);
        update_option('autoseopro_llms_built_at', time(), false);
    }
    if (isset($body['review_notes']) && is_array($body['review_notes'])) {
        foreach (array_slice($body['review_notes'], 0, 25) as $row) { autoseopro_fx_store_notes($row); }
    }
    if (isset($body['scheduled_index']) && is_array($body['scheduled_index'])) {
        autoseopro_fx_reconcile_scheduled($body['scheduled_index'], isset($body['scheduled_articles']) && is_array($body['scheduled_articles']) ? $body['scheduled_articles'] : array());
    }
}

/** Disconnect forgets everything the features received. */
function autoseopro_fx_forget() {
    if (function_exists('autoseopro_cache_redirect_sources')) { autoseopro_cache_purge_redirect_sources(autoseopro_cache_redirect_sources(get_option('autoseopro_redirects', array()), array())); }
    foreach (array('autoseopro_redirects', 'autoseopro_redirects_sha', 'autoseopro_llms_txt', 'autoseopro_llms_built_at', 'autoseopro_site_changes') as $option) { delete_option($option); }
}

/* ---------- tables: 404 counts and web-vitals histograms ---------- */

function autoseopro_fx_404_table() { global $wpdb; return $wpdb->prefix . 'autoseopro_404'; }
function autoseopro_fx_vitals_table() { global $wpdb; return $wpdb->prefix . 'autoseopro_vitals'; }
function autoseopro_fx_ready() { return get_option('autoseopro_fx_db_version', '') === AUTOSEOPRO_FX_DB_VERSION; }

function autoseopro_fx_install() {
    global $wpdb;
    if (get_transient('autoseopro_fx_install_backoff')) { return; }
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $t404 = autoseopro_fx_404_table();
    $tvit = autoseopro_fx_vitals_table();
    dbDelta("CREATE TABLE $t404 (
  path_hash char(32) NOT NULL,
  path varchar(255) NOT NULL,
  hits int(10) unsigned NOT NULL DEFAULT 0,
  last_seen datetime NOT NULL,
  ref_host varchar(253) NOT NULL DEFAULT '',
  PRIMARY KEY  (path_hash)
) $charset;");
    dbDelta("CREATE TABLE $tvit (
  day date NOT NULL,
  device varchar(8) NOT NULL,
  metric varchar(8) NOT NULL,
  bucket smallint(5) unsigned NOT NULL,
  n int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,device,metric,bucket)
) $charset;");
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check on the plugin's own tables, run once after dbDelta.
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t404)) === $t404 && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tvit)) === $tvit) {
        update_option('autoseopro_fx_db_version', AUTOSEOPRO_FX_DB_VERSION);
    } else {
        set_transient('autoseopro_fx_install_backoff', 1, DAY_IN_SECONDS);
    }
}
register_activation_hook(__FILE__, 'autoseopro_fx_install');
add_action('admin_init', function () {
    if (!autoseopro_fx_ready()) { autoseopro_fx_install(); }
});

/* ---------- 1. broken-link redirects ---------- */

function autoseopro_fx_record_404($path) {
    global $wpdb;
    if (!autoseopro_fx_ready() || $path === '' || $path === '/') { return; }
    if (preg_match('/[.](php[0-9]?|asp|aspx|jsp|cgi|env|ini|sql|bak|zip|gz|js|css|map|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|xml|txt|json|log)$/i', $path)) { return; }
    if (preg_match('#^/(wp-admin|wp-login|wp-content/|wp-includes/|wp-json|xmlrpc)#i', $path)) { return; }
    $ref = isset($_SERVER['HTTP_REFERER']) ? strtolower((string) wp_parse_url((string) esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])), PHP_URL_HOST)) : '';
    if (!preg_match('/^[a-z0-9.-]{1,253}$/', $ref)) { $ref = ''; }
    $now = gmdate('Y-m-d H:i:s');
    $suppress = $wpdb->suppress_errors(true);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own 404 counter table, updated on every 404; a cache would only be stale.
    $updated = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}autoseopro_404 SET hits = hits + 1, last_seen = %s, ref_host = IF(%s = '', ref_host, %s) WHERE path_hash = %s", $now, $ref, $ref, md5($path)));
    if ($updated === 0 && (int) get_option('autoseopro_fx_404_rows', 0) < AUTOSEOPRO_FX_404_MAX_ROWS) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own 404 counter table.
        $inserted = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->prefix}autoseopro_404 (path_hash, path, hits, last_seen, ref_host) VALUES (%s, %s, 1, %s, %s)", md5($path), $path, $now, $ref));
        if ($inserted === 1) { update_option('autoseopro_fx_404_rows', (int) get_option('autoseopro_fx_404_rows', 0) + 1, false); }
    }
    $wpdb->suppress_errors($suppress);
}

/** Only where WordPress would answer 404: an active redirect (one hop, same site) or a counted 404. */
function autoseopro_fx_handle_404() {
    if (!is_404() || !autoseopro_fx_on('redirects')) { return; }
    $path = autoseopro_fx_request_path();
    if (autoseopro_fx_is_spam_path($path)) { return; }
    $key = autoseopro_fx_path_key($path);
    $map = get_option('autoseopro_redirects', array());
    if (is_array($map) && isset($map[$key]) && is_string($map[$key])) {
        $target = $map[$key];
        $target_key = autoseopro_fx_path_key((string) wp_parse_url($target, PHP_URL_PATH));
        if ($target_key !== $key && !isset($map[$target_key]) && autoseopro_fx_same_host($target)) {
            autoseopro_fx_redirect($target);
            exit;
        }
    }
    autoseopro_fx_record_404($path);
}
add_action('template_redirect', 'autoseopro_fx_handle_404', 1);

/* ---------- 5. real-visitor page speed ---------- */

add_action('wp_enqueue_scripts', function () {
    if (!autoseopro_fx_on('web_vitals') || !autoseopro_fx_ready() || is_admin() || is_feed()) { return; }
    $endpoint = esc_url_raw(rest_url('autoseopro/v1/vitals'));
    // 1.13.0: posts made by AutoSeoPro.ai are reported apart, so article pages can be compared with the rest of the site.
    $segment = (is_singular('post') && autoseopro_fx_is_autoseopro_post((int) get_queried_object_id())) ? 'a' : '';
    $js = "(function(){try{var n=navigator;if(n.doNotTrack==='1'||window.doNotTrack==='1'||n.msDoNotTrack==='1'||n.globalPrivacyControl===true)return;"
        . "if(Math.random()>=" . wp_json_encode(AUTOSEOPRO_FX_VITALS_SAMPLE) . "||!('PerformanceObserver' in window)||!n.sendBeacon)return;"
        . "var e=" . wp_json_encode($endpoint) . ",v={},c=0,x=false;"
        . "function o(t,f,p){try{var q={type:t,buffered:true};for(var k in p||{})q[k]=p[k];new PerformanceObserver(function(l){l.getEntries().forEach(f);}).observe(q);}catch(_){}}"
        . "o('largest-contentful-paint',function(i){v.lcp=i.startTime;});"
        . "o('layout-shift',function(i){if(!i.hadRecentInput){c+=i.value;v.cls=c;}});"
        . "o('event',function(i){if(i.interactionId&&(!v.inp||i.duration>v.inp))v.inp=i.duration;},{durationThreshold:40});"
        . "try{var g=performance.getEntriesByType('navigation')[0];if(g&&g.responseStart>0)v.ttfb=g.responseStart;}catch(_){}"
        . "var m=(n.userAgentData&&n.userAgentData.mobile)||(window.matchMedia&&matchMedia('(max-width: 767px)').matches);"
        . "function s(){if(x)return;x=true;var b=new URLSearchParams({d:" . wp_json_encode($segment) . "+(m?'mobile':'desktop')});for(var k in v)b.append(k,String(Math.round(v[k]*1000)/1000));n.sendBeacon(e,b);}"
        . "addEventListener('visibilitychange',function(){if(document.visibilityState==='hidden')s();});addEventListener('pagehide',s);}catch(_){}})();";
    wp_register_script('autoseopro-web-vitals', false, array(), AUTOSEOPRO_PLUGIN_VERSION, true);
    wp_enqueue_script('autoseopro-web-vitals');
    wp_add_inline_script('autoseopro-web-vitals', $js);
}, 99);

function autoseopro_fx_vitals_endpoint($request) {
    global $wpdb;
    $done = new WP_REST_Response(null, 204);
    if (!autoseopro_fx_on('web_vitals') || !autoseopro_fx_ready()) { return $done; }
    $origin = isset($_SERVER['HTTP_ORIGIN']) ? (string) esc_url_raw(wp_unslash($_SERVER['HTTP_ORIGIN'])) : '';
    if ($origin !== '' && strtolower(preg_replace('/^www[.]/', '', (string) wp_parse_url($origin, PHP_URL_HOST))) !== autoseopro_fx_home_host()) { return $done; }
    if (autoseopro_aiv_classify_ua(isset($_SERVER['HTTP_USER_AGENT']) ? (string) sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '') !== '') { return $done; }
    $device = (string) $request->get_param('d');
    if (!in_array($device, array('mobile', 'desktop', 'amobile', 'adesktop'), true)) { return $done; }
    $day = gmdate('Y-m-d');
    $budget = get_option('autoseopro_fx_vitals_budget', array());
    if (!is_array($budget) || !isset($budget['day'], $budget['n']) || $budget['day'] !== $day) { $budget = array('day' => $day, 'n' => 0); }
    if ((int) $budget['n'] >= AUTOSEOPRO_FX_VITALS_DAILY_CAP) { return $done; }
    $limits = array('lcp' => 120000, 'inp' => 60000, 'cls' => 50, 'ttfb' => 120000);
    $stored = 0;
    $suppress = $wpdb->suppress_errors(true);
    foreach (autoseopro_fx_vital_buckets() as $metric => $spec) {
        $raw = $request->get_param($metric);
        if ($raw === null || $raw === '' || !is_numeric($raw)) { continue; }
        $value = (float) $raw;
        if ($value < 0 || $value > $limits[$metric]) { continue; }
        $bucket = (int) min($spec[1], floor($value / $spec[0] + 1e-9));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own web-vitals histogram table; a counter that changes on every report.
        $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->prefix}autoseopro_vitals (day, device, metric, bucket, n) VALUES (%s, %s, %s, %d, 1) ON DUPLICATE KEY UPDATE n = n + 1", $day, $device, $metric, $bucket));
        $stored++;
    }
    $wpdb->suppress_errors($suppress);
    if ($stored > 0) {
        $budget['n'] = (int) $budget['n'] + 1;
        update_option('autoseopro_fx_vitals_budget', $budget, false);
    }
    return $done;
}

/* ---------- 6. llms.txt ---------- */

function autoseopro_fx_serve_llms() {
    if (!autoseopro_fx_on('llms_txt')) { return; }
    $path = isset($_SERVER['REQUEST_URI']) ? (string) wp_parse_url((string) esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])), PHP_URL_PATH) : '';
    if ($path !== '/llms.txt') { return; }
    $home_path = (string) wp_parse_url(home_url(), PHP_URL_PATH);
    if (trim($home_path, '/') !== '') { return; }
    // A real file in the web root always wins (the web server normally serves it before WordPress loads).
    $roots = array(ABSPATH);
    if (!empty($_SERVER['DOCUMENT_ROOT'])) { $roots[] = trailingslashit((string) sanitize_text_field(wp_unslash($_SERVER['DOCUMENT_ROOT']))); }
    foreach ($roots as $root) { if (file_exists(trailingslashit($root) . 'llms.txt')) { return; } }
    $text = (string) get_option('autoseopro_llms_txt', '');
    if ($text === '') { return; }
    status_header(200);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: public, max-age=86400');
    echo wp_kses($text, array()); // plain text (Content-Type text/plain, nosniff): kses removes any tag-like text
    exit;
}
add_action('init', 'autoseopro_fx_serve_llms', 0);

/* ---------- 9. alt text at render time (1.21.0) ---------- */

/** The alt text the media-library item itself carries ('' when it has none). */
function autoseopro_fx_attachment_alt($attachment_id) {
    $attachment_id = (int) $attachment_id;
    if ($attachment_id <= 0) { return ''; }
    return trim(wp_strip_all_tags((string) get_post_meta($attachment_id, '_wp_attachment_image_alt', true)));
}

/** An image the theme marked as decoration on purpose keeps its empty alt. */
function autoseopro_fx_alt_is_decorative($attr) {
    if (isset($attr['role']) && strtolower((string) $attr['role']) === 'presentation') { return true; }
    if (isset($attr['aria-hidden']) && strtolower((string) $attr['aria-hidden']) === 'true') { return true; }
    return false;
}

/** Image attributes printed by wp_get_attachment_image / the post thumbnail: fill only an empty alt. */
function autoseopro_fx_alt_fill_attributes($attr, $attachment, $size = '') {
    if (!autoseopro_fx_on('alt_fill') || !is_array($attr) || !is_object($attachment)) { return $attr; }
    if (isset($attr['alt']) && trim((string) $attr['alt']) !== '') { return $attr; }
    if (autoseopro_fx_alt_is_decorative($attr)) { return $attr; }
    $alt = autoseopro_fx_attachment_alt($attachment->ID);
    if ($alt !== '') { $attr['alt'] = $alt; }
    return $attr;
}
add_filter('wp_get_attachment_image_attributes', 'autoseopro_fx_alt_fill_attributes', 20, 3);

/** One <img> tag with an empty or missing alt and a known attachment: set the alt (nothing else changes). */
function autoseopro_fx_alt_fill_tag($html, $attachment_id) {
    if (!autoseopro_fx_on('alt_fill') || !class_exists('WP_HTML_Tag_Processor') || !is_string($html) || stripos($html, '<img') === false) { return $html; }
    $alt = autoseopro_fx_attachment_alt($attachment_id);
    if ($alt === '') { return $html; }
    $processor = new WP_HTML_Tag_Processor($html);
    if (!$processor->next_tag('img')) { return $html; }
    $current = $processor->get_attribute('alt');
    if (is_string($current) && trim($current) !== '') { return $html; }
    if (strtolower((string) $processor->get_attribute('role')) === 'presentation' || strtolower((string) $processor->get_attribute('aria-hidden')) === 'true') { return $html; }
    $processor->set_attribute('alt', $alt);
    return $processor->get_updated_html();
}

/** Theme-printed post thumbnails (related posts, archives): the thumbnail's own alt text. */
add_filter('post_thumbnail_html', function ($html, $post_id, $thumbnail_id) {
    return autoseopro_fx_alt_fill_tag($html, $thumbnail_id);
}, 20, 3);

/** Images in content that WordPress can tie to a media item (wp-image-ID class). */
add_filter('wp_content_img_tag', function ($image, $context, $attachment_id) {
    return autoseopro_fx_alt_fill_tag($image, $attachment_id);
}, 21, 3);

/* ---------- 3. social sharing tags ---------- */

/** An SEO or sharing plugin that already prints Open Graph tags: never print a second set. */
function autoseopro_fx_other_social_tags() {
    if (defined('WPSEO_VERSION') || class_exists('RankMath') || defined('AIOSEO_VERSION') || defined('SEOPRESS_VERSION')) { return true; }
    if (defined('THE_SEO_FRAMEWORK_VERSION') || function_exists('the_seo_framework') || defined('SLIM_SEO_VER') || class_exists('SmartCrawl_Loader')) { return true; }
    if (apply_filters('jetpack_enable_open_graph', false)) { return true; } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Jetpack's own public filter, read to avoid printing the same tags twice
    return (bool) apply_filters('autoseopro_other_social_tags', false);
}

function autoseopro_fx_meta_description($post_id) {
    foreach (array('_yoast_wpseo_metadesc', 'rank_math_description', '_aioseo_description', '_seopress_titles_desc') as $key) {
        $value = trim((string) get_post_meta($post_id, $key, true));
        if ($value !== '') { return $value; }
    }
    $post = get_post($post_id);
    if (!$post) { return ''; }
    if (has_excerpt($post_id)) { return wp_strip_all_tags(get_the_excerpt($post_id)); }
    return wp_trim_words(wp_strip_all_tags(strip_shortcodes((string) $post->post_content)), 30, '');
}

function autoseopro_fx_social_tags() {
    if (!autoseopro_fx_on('social_tags') || is_admin() || is_feed() || is_404() || autoseopro_fx_other_social_tags()) { return; }
    $image = '';
    if (is_singular()) {
        $id = (int) get_queried_object_id();
        if ($id <= 0 || post_password_required($id)) { return; }
        $title = wp_strip_all_tags(get_the_title($id));
        $description = autoseopro_fx_meta_description($id);
        $url = get_permalink($id);
        $type = is_singular('post') ? 'article' : 'website';
        if (has_post_thumbnail($id)) { $image = (string) get_the_post_thumbnail_url($id, 'large'); }
    } elseif (is_front_page() || is_home()) {
        $title = get_bloginfo('name');
        $description = get_bloginfo('description');
        $url = home_url('/');
        $type = 'website';
    } else {
        return;
    }
    if ($image === '' && function_exists('get_site_icon_url')) { $image = (string) get_site_icon_url(512); }
    $tags = array(
        'og:type' => $type,
        'og:title' => $title,
        'og:description' => wp_html_excerpt((string) $description, 300, ''),
        'og:url' => $url,
        'og:site_name' => get_bloginfo('name'),
    );
    if ($image !== '') { $tags['og:image'] = $image; }
    echo "\n<!-- " . esc_html(AUTOSEOPRO_PLUGIN_AUTHOR) . " social tags -->\n";
    foreach ($tags as $property => $content) {
        if ((string) $content === '') { continue; }
        echo '<meta property="' . esc_attr($property) . '" content="' . esc_attr($property === 'og:url' || $property === 'og:image' ? esc_url($content) : $content) . '">' . "\n";
    }
    echo '<meta name="twitter:card" content="' . ($image !== '' ? 'summary_large_image' : 'summary') . '">' . "\n";
}
add_action('wp_head', 'autoseopro_fx_social_tags', 5);

/* ---------- 4. FAQ rich results ---------- */

function autoseopro_fx_is_autoseopro_post($post_id) {
    return get_post_meta($post_id, 'autoseopro_article_id', true) !== '' || get_post_meta($post_id, 'autoseopro_schema_markup', true) !== '';
}

/** Question headings and their answers under the post's FAQ heading; nothing else. */
function autoseopro_fx_faq_pairs($html) {
    if (!preg_match_all('/<h([1-6])\b[^>]*>(.*?)<\/h\1>/is', (string) $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) { return array(); }
    $faq_level = 0;
    $pairs = array();
    $count = count($matches);
    for ($i = 0; $i < $count; $i++) {
        $level = (int) $matches[$i][1][0];
        $text = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($matches[$i][2][0])));
        if ($faq_level === 0) {
            if ($level <= 3 && preg_match('/(faq|frequently asked|preguntas frecuentes|questions fr\x{00e9}quentes|foire aux questions|h\x{00e4}ufig gestellte|fragen und antworten|\x{0627}\x{0644}\x{0623}\x{0633}\x{0626}\x{0644}\x{0629})/iu', $text)) { $faq_level = $level; }
            continue;
        }
        if ($level <= $faq_level) { break; }
        $start = $matches[$i][0][1] + strlen($matches[$i][0][0]);
        $end = $i + 1 < $count ? $matches[$i + 1][0][1] : strlen($html);
        $answer = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags(substr($html, $start, $end - $start))));
        if ($text === '' || $answer === '') { continue; }
        $pairs[] = array(
            '@type' => 'Question',
            'name' => mb_substr($text, 0, 300),
            'acceptedAnswer' => array('@type' => 'Answer', 'text' => mb_substr($answer, 0, 1000)),
        );
        if (count($pairs) >= 10) { break; }
    }
    return count($pairs) >= 2 ? $pairs : array();
}

function autoseopro_fx_faq_schema() {
    if (!autoseopro_fx_on('faq_schema') || !is_singular('post')) { return; }
    $id = (int) get_queried_object_id();
    if ($id <= 0 || post_password_required($id) || !autoseopro_fx_is_autoseopro_post($id)) { return; }
    $post = get_post($id);
    if (!$post) { return; }
    $content = (string) $post->post_content;
    // Already on the page: our own article schema, an auto-fix FAQPage, an SEO plugin FAQ block, or inline FAQPage markup.
    if (strpos((string) get_post_meta($id, 'autoseopro_schema_markup', true), 'FAQPage') !== false) { return; }
    if ((string) get_post_meta($id, 'autoseopro_af_schema_faqpage', true) !== '' || get_post_meta($id, 'rank_math_schema_FAQPage', true)) { return; }
    if (strpos($content, 'FAQPage') !== false) { return; }
    foreach (array('yoast/faq-block', 'rank-math/faq-block', 'aioseo/faq') as $block) { if (has_block($block, $post)) { return; } }
    if (apply_filters('autoseopro_other_faq_schema', false, $id)) { return; }
    $pairs = autoseopro_fx_faq_pairs($content);
    if (!$pairs) { return; }
    $json = wp_json_encode(array('@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $pairs), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    if (!is_string($json) || strpos($json, '<') !== false || strpos($json, '>') !== false) { return; }
    wp_print_inline_script_tag($json, array('type' => 'application/ld+json', 'class' => 'autoseopro-faq'));
}
add_action('wp_head', 'autoseopro_fx_faq_schema', 22);

/* ---------- 7. fact-check notes ---------- */

function autoseopro_fx_store_notes($row) {
    if (!is_array($row) || !isset($row['post_id'], $row['article_id'], $row['notes']) || !is_array($row['notes'])) { return; }
    $post_id = absint($row['post_id']);
    $article_id = (string) $row['article_id'];
    if ($post_id <= 0 || !preg_match('/^[a-f0-9-]{36}$/i', $article_id)) { return; }
    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'post' || !in_array($post->post_status, array('draft', 'pending', 'future', 'private'), true)) { return; }
    $owner = (string) get_post_meta($post_id, 'autoseopro_article_id', true);
    if ($owner !== '' && $owner !== $article_id) { return; }
    if ($owner === '') { update_post_meta($post_id, 'autoseopro_article_id', $article_id); }
    $notes = array();
    foreach (array_slice($row['notes'], 0, AUTOSEOPRO_FX_NOTES_MAX) as $note) {
        if (!is_array($note) || !isset($note['claim']) || !is_string($note['claim'])) { continue; }
        $reasons = array();
        if (isset($note['reasons']) && is_array($note['reasons'])) {
            foreach ($note['reasons'] as $reason) { if (is_string($reason) && preg_match('/^[a-z_]{1,40}$/', $reason)) { $reasons[] = $reason; } }
        }
        $notes[] = array('claim' => sanitize_text_field(mb_substr($note['claim'], 0, 500)), 'reasons' => array_slice($reasons, 0, 3));
    }
    update_post_meta($post_id, '_autoseopro_review_notes', wp_slash(wp_json_encode(array('notes' => $notes))));
}

function autoseopro_fx_notes_for($post_id) {
    $raw = (string) get_post_meta($post_id, '_autoseopro_review_notes', true);
    if ($raw === '') { return array(); }
    $decoded = json_decode($raw, true);
    return is_array($decoded) && isset($decoded['notes']) && is_array($decoded['notes']) ? $decoded['notes'] : array();
}

add_action('add_meta_boxes', function ($post_type, $post = null) {
    if ($post_type !== 'post' || !is_object($post) || !autoseopro_fx_on('fact_notes') || !current_user_can('edit_post', $post->ID)) { return; }
    if (!autoseopro_fx_notes_for($post->ID)) { return; }
    add_meta_box('autoseopro-fact-notes', sprintf(/* translators: %s: service name. */ __('%s: claims to check', 'autoseopro'), AUTOSEOPRO_PLUGIN_AUTHOR), 'autoseopro_fx_notes_box', 'post', 'side', 'high');
}, 10, 2);

function autoseopro_fx_notes_box($post) {
    $labels = array(
        'numeric_claim' => __('number or statistic', 'autoseopro'),
        'guarantee_or_absolute' => __('guarantee or absolute wording', 'autoseopro'),
        'credential_or_award' => __('credential or award', 'autoseopro'),
    );
    echo '<p>' . esc_html__('These statements have no matching source. Check each one before you publish. This box is read-only and is not shown to visitors.', 'autoseopro') . '</p><ol>';
    foreach (autoseopro_fx_notes_for($post->ID) as $note) {
        if (!is_array($note) || !isset($note['claim'])) { continue; }
        $why = array();
        if (isset($note['reasons']) && is_array($note['reasons'])) { foreach ($note['reasons'] as $reason) { if (isset($labels[$reason])) { $why[] = $labels[$reason]; } } }
        echo '<li>' . esc_html((string) $note['claim']) . ($why ? ' <em>(' . esc_html(implode(', ', $why)) . ')</em>' : '') . '</li>';
    }
    echo '</ol>';
}

/* ---------- 2. internal links in old posts (signed routes) ---------- */

function autoseopro_fx_link_permission($request) {
    if (!autoseopro_fx_on('old_post_links')) {
        return new WP_Error('feature_off', 'Internal links in old posts is switched off for this website.', array('status' => 409));
    }
    return autoseopro_af_permission($request);
}

/** First occurrence of the phrase in text outside headings, links, code, scripts and form controls. */
function autoseopro_fx_find_span($html, $phrase) {
    $parts = preg_split('/(<!--.*?-->|<[^>]*>)/s', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE);
    if (!is_array($parts)) { return null; }
    $blocked = array('a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'script', 'style', 'code', 'pre', 'button', 'textarea', 'select', 'option', 'label', 'figcaption', 'svg', 'title', 'kbd', 'samp');
    $depth = 0;
    $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($phrase, '/') . '(?![\p{L}\p{N}])/iu';
    foreach ($parts as $part) {
        $chunk = $part[0];
        if ($chunk === '') { continue; }
        if ($chunk[0] === '<') {
            if (strpos($chunk, '<!--') === 0) { continue; }
            if (preg_match('/^<\s*(\/)?\s*([a-zA-Z][a-zA-Z0-9]*)/', $chunk, $tag) && in_array(strtolower($tag[2]), $blocked, true)) {
                if ($tag[1] === '/') { $depth = max(0, $depth - 1); }
                elseif (substr(rtrim($chunk), -2) !== '/>') { $depth++; }
            }
            continue;
        }
        if ($depth > 0) { continue; }
        if (preg_match($pattern, $chunk, $found, PREG_OFFSET_CAPTURE)) {
            return array('offset' => $part[1] + $found[0][1], 'text' => $found[0][0]);
        }
    }
    return null;
}

function autoseopro_fx_link_post($url) {
    $url = esc_url_raw((string) $url, array('http', 'https'));
    if ($url === '' || !autoseopro_fx_same_host($url)) { return 0; }
    $post_id = (int) url_to_postid($url);
    if ($post_id <= 0) { return 0; }
    $post = get_post($post_id);
    if (!$post || !in_array($post->post_type, array('post', 'page'), true) || $post->post_status !== 'publish' || !current_user_can('edit_post', $post_id)) { return 0; }
    return $post_id;
}

function autoseopro_fx_links_find($request) {
    $phrase = sanitize_text_field((string) $request->get_param('phrase'));
    $target = esc_url_raw((string) $request->get_param('target_url'), array('http', 'https'));
    $candidates = $request->get_param('candidates');
    if (mb_strlen($phrase) < 4 || mb_strlen($phrase) > 80 || $target === '' || !autoseopro_fx_same_host($target) || !is_array($candidates)) {
        return new WP_Error('features_bad_request', 'A phrase, a target on this website and candidate pages are required.', array('status' => 400));
    }
    $target_id = (int) url_to_postid($target);
    $matches = array();
    foreach (array_slice($candidates, 0, 10) as $url) {
        $post_id = autoseopro_fx_link_post($url);
        if ($post_id <= 0 || $post_id === $target_id) { continue; }
        $content = (string) get_post_field('post_content', $post_id);
        if (strpos($content, $target) !== false || strpos($content, untrailingslashit($target)) !== false) { continue; }
        if (substr_count($content, 'data-autoseopro-link=') >= AUTOSEOPRO_FX_LINKS_PER_POST) { continue; }
        $span = autoseopro_fx_find_span($content, $phrase);
        if (!$span) { continue; }
        $matches[] = array('url' => get_permalink($post_id), 'requested_url' => (string) $url, 'post_id' => $post_id, 'text' => $span['text'], 'content_sha256' => hash('sha256', $content));
    }
    return array('ok' => true, 'matches' => $matches, 'plugin_version' => AUTOSEOPRO_PLUGIN_VERSION);
}

/** Replace one exact span with the same text linked; refuses when the post no longer qualifies. */
function autoseopro_fx_links_apply($request) {
    $post_id = absint($request->get_param('post_id'));
    $link_id = (string) $request->get_param('link_id');
    $text = (string) $request->get_param('text');
    $target = esc_url_raw((string) $request->get_param('target_url'), array('http', 'https'));
    if ($post_id <= 0 || !preg_match('/^[a-f0-9-]{36}$/i', $link_id) || mb_strlen($text) < 2 || mb_strlen($text) > 200 || $target === '' || !autoseopro_fx_same_host($target)) {
        return new WP_Error('features_bad_request', 'A post, a link id, the exact text and a target on this website are required.', array('status' => 400));
    }
    $post = get_post($post_id);
    if (!$post || $post->post_status !== 'publish' || !current_user_can('edit_post', $post_id)) {
        return new WP_Error('features_forbidden', 'This connection may not edit that post.', array('status' => 403));
    }
    $content = (string) $post->post_content;
    $before = hash('sha256', $content);
    if (strpos($content, 'data-autoseopro-link="' . $link_id . '"') !== false) {
        return array('ok' => true, 'unchanged' => true, 'previous_sha256' => $before, 'stored_sha256' => $before);
    }
    if (substr_count($content, 'data-autoseopro-link=') >= AUTOSEOPRO_FX_LINKS_PER_POST) { return new WP_Error('features_refused', 'post_link_limit', array('status' => 409)); }
    if (strpos($content, $target) !== false) { return new WP_Error('features_refused', 'already_linked', array('status' => 409)); }
    $span = autoseopro_fx_find_span($content, $text);
    if (!$span || $span['text'] !== $text) { return new WP_Error('features_refused', 'text_not_found', array('status' => 409)); }
    $link = '<a href="' . esc_url($target) . '" data-autoseopro-link="' . esc_attr(strtolower($link_id)) . '">' . $span['text'] . '</a>';
    $updated = substr_replace($content, $link, $span['offset'], strlen($span['text']));
    $result = wp_update_post(array('ID' => $post_id, 'post_content' => wp_slash($updated)), true);
    if (is_wp_error($result)) { return new WP_Error('features_write_failed', $result->get_error_message(), array('status' => 500)); }
    $stored = hash('sha256', (string) get_post_field('post_content', $post_id));
    return array('ok' => true, 'unchanged' => false, 'post_id' => $post_id, 'previous_sha256' => $before, 'stored_sha256' => $stored, 'text' => $span['text'], 'offset' => $span['offset']);
}

/** Unwrap exactly the link this id added; the text stays as it was. */
function autoseopro_fx_links_remove($request) {
    $post_id = absint($request->get_param('post_id'));
    $link_id = strtolower((string) $request->get_param('link_id'));
    if ($post_id <= 0 || !preg_match('/^[a-f0-9-]{36}$/', $link_id)) { return new WP_Error('features_bad_request', 'A post and a link id are required.', array('status' => 400)); }
    $post = get_post($post_id);
    if (!$post || !current_user_can('edit_post', $post_id)) { return new WP_Error('features_forbidden', 'This connection may not edit that post.', array('status' => 403)); }
    $content = (string) $post->post_content;
    $before = hash('sha256', $content);
    $pattern = '/<a\b[^>]*\bdata-autoseopro-link="' . preg_quote($link_id, '/') . '"[^>]*>(.*?)<\/a>/is';
    if (!preg_match($pattern, $content)) { return array('ok' => true, 'unchanged' => true, 'previous_sha256' => $before, 'stored_sha256' => $before); }
    $updated = preg_replace($pattern, '$1', $content, 1);
    $result = wp_update_post(array('ID' => $post_id, 'post_content' => wp_slash($updated)), true);
    if (is_wp_error($result)) { return new WP_Error('features_write_failed', $result->get_error_message(), array('status' => 500)); }
    return array('ok' => true, 'unchanged' => false, 'previous_sha256' => $before, 'stored_sha256' => hash('sha256', (string) get_post_field('post_content', $post_id)));
}

/* ---------- 1.24.0: merge duplicate pages (each pair approved by the customer in AutoSeoPro.ai; signed route) ---------- */

define('AUTOSEOPRO_FX_MERGES_MAX', 500);

/** path key => array('post_id', 'target', 'id'). Kept on disconnect: the customer chose these merges, and the old addresses must keep answering 301. */
function autoseopro_fx_merges() {
    $map = get_option('autoseopro_merges', array());
    return is_array($map) ? $map : array();
}

function autoseopro_fx_merge_key($url) {
    return autoseopro_fx_path_key(autoseopro_aiv_clean_path((string) wp_parse_url((string) $url, PHP_URL_PATH)));
}

/** The page that went answers 301 to the page that stayed, whatever the redirect switch, and only where WordPress would answer 404. */
function autoseopro_fx_handle_merge() {
    if (!is_404()) { return; }
    $map = autoseopro_fx_merges();
    if (!$map) { return; }
    $key = autoseopro_fx_path_key(autoseopro_fx_request_path());
    if (!isset($map[$key]) || !is_array($map[$key]) || empty($map[$key]['target'])) { return; }
    $target = (string) $map[$key]['target'];
    if (autoseopro_fx_merge_key($target) === $key || !autoseopro_fx_same_host($target)) { return; }
    autoseopro_fx_redirect($target);
    exit;
}
add_action('template_redirect', 'autoseopro_fx_handle_merge', 0);

function autoseopro_fx_merge_answer($unchanged, $post_id) {
    return array('ok' => true, 'unchanged' => (bool) $unchanged, 'post_id' => (int) $post_id, 'plugin_version' => AUTOSEOPRO_PLUGIN_VERSION);
}

/**
 * merge:   the page that goes (a published post or page) becomes a draft (nothing is deleted) and its address answers 301
 *          to the page that stays. Refused when either page is not published at that address any more.
 * restore: the draft is published again (only when it is still the draft this merge made) and the 301 is removed.
 */
function autoseopro_fx_merge($request) {
    $action = (string) $request->get_param('action');
    $merge_id = strtolower((string) $request->get_param('merge_id'));
    $source = esc_url_raw((string) $request->get_param('source_url'), array('http', 'https'));
    $target = esc_url_raw((string) $request->get_param('target_url'), array('http', 'https'));
    if (!in_array($action, array('merge', 'restore'), true) || !preg_match('/^[a-f0-9-]{36}$/', $merge_id) || $source === '' || $target === '' || !autoseopro_fx_same_host($source) || !autoseopro_fx_same_host($target)) {
        return new WP_Error('features_bad_request', 'An action, a merge id and two addresses on this website are required.', array('status' => 400));
    }
    $key = autoseopro_fx_merge_key($source);
    $target_key = autoseopro_fx_merge_key($target);
    if ($key === '/' || $key === $target_key) { return new WP_Error('features_refused', 'same_page', array('status' => 409)); }
    $map = autoseopro_fx_merges();
    $entry = isset($map[$key]) && is_array($map[$key]) ? $map[$key] : null;

    if ($action === 'restore') {
        if (!$entry || !isset($entry['id']) || $entry['id'] !== $merge_id) { return autoseopro_fx_merge_answer(true, 0); }
        $post_id = isset($entry['post_id']) ? absint($entry['post_id']) : 0;
        $post = $post_id > 0 ? get_post($post_id) : null;
        if ($post && !current_user_can('edit_post', $post_id)) { return new WP_Error('features_forbidden', 'This connection may not edit that post.', array('status' => 403)); }
        if ($post && $post->post_status === 'draft' && get_post_meta($post_id, '_autoseopro_merge_id', true) === $merge_id) {
            $result = wp_update_post(array('ID' => $post_id, 'post_status' => 'publish'), true);
            if (is_wp_error($result)) { return new WP_Error('features_write_failed', $result->get_error_message(), array('status' => 500)); }
        }
        if ($post) { delete_post_meta($post_id, '_autoseopro_merge_id'); }
        unset($map[$key]);
        update_option('autoseopro_merges', $map, true);
        if (function_exists('autoseopro_cache_purge_url')) { autoseopro_cache_purge_url($source); }
        return autoseopro_fx_merge_answer(false, $post_id);
    }

    if ($entry && isset($entry['id']) && $entry['id'] === $merge_id) { return autoseopro_fx_merge_answer(true, isset($entry['post_id']) ? absint($entry['post_id']) : 0); }
    if ($entry) { return new WP_Error('features_refused', 'already_merged', array('status' => 409)); }
    if (count($map) >= AUTOSEOPRO_FX_MERGES_MAX) { return new WP_Error('features_refused', 'merge_limit', array('status' => 409)); }
    // One hop only: the page that stays must not itself have been merged away.
    if (isset($map[$target_key])) { return new WP_Error('features_refused', 'target_merged', array('status' => 409)); }
    $post_id = (int) url_to_postid($source);
    $target_id = (int) url_to_postid($target);
    if ($post_id <= 0) { return new WP_Error('features_refused', 'source_not_found', array('status' => 409)); }
    if ($target_id <= 0 || $target_id === $post_id) { return new WP_Error('features_refused', 'target_not_found', array('status' => 409)); }
    $post = get_post($post_id);
    $kept = get_post($target_id);
    if (!$post || !in_array($post->post_type, array('post', 'page'), true) || $post->post_status !== 'publish') { return new WP_Error('features_refused', 'source_not_published', array('status' => 409)); }
    if (!$kept || $kept->post_status !== 'publish') { return new WP_Error('features_refused', 'target_not_published', array('status' => 409)); }
    if ((int) get_option('page_on_front') === $post_id || (int) get_option('page_for_posts') === $post_id) { return new WP_Error('features_refused', 'source_is_front_page', array('status' => 409)); }
    if (!current_user_can('edit_post', $post_id)) { return new WP_Error('features_forbidden', 'This connection may not edit that post.', array('status' => 403)); }
    $kept_url = get_permalink($target_id);
    $map[$key] = array('post_id' => $post_id, 'target' => is_string($kept_url) && $kept_url !== '' ? $kept_url : $target, 'id' => $merge_id);
    update_option('autoseopro_merges', $map, true);
    update_post_meta($post_id, '_autoseopro_merge_id', $merge_id);
    $result = wp_update_post(array('ID' => $post_id, 'post_status' => 'draft'), true);
    if (is_wp_error($result) || !$result) {
        unset($map[$key]);
        update_option('autoseopro_merges', $map, true);
        delete_post_meta($post_id, '_autoseopro_merge_id');
        return new WP_Error('features_write_failed', is_wp_error($result) ? $result->get_error_message() : 'The post could not be saved.', array('status' => 500));
    }
    if (function_exists('autoseopro_cache_purge_url')) { autoseopro_cache_purge_url($source); }
    return autoseopro_fx_merge_answer(false, $post_id);
}

add_action('rest_api_init', function () {
    foreach (array('links-find' => 'autoseopro_fx_links_find', 'links-apply' => 'autoseopro_fx_links_apply', 'links-remove' => 'autoseopro_fx_links_remove') as $route => $callback) {
        register_rest_route('autoseopro/v1', '/features/' . $route, array(
            'methods' => 'POST',
            'permission_callback' => 'autoseopro_fx_link_permission',
            'callback' => $callback,
        ));
    }
    // 1.24.0: merge duplicate pages; every pair is approved by the customer in AutoSeoPro.ai.
    register_rest_route('autoseopro/v1', '/features/merge', array(
        'methods' => 'POST',
        'permission_callback' => 'autoseopro_af_permission', // signed route: HMAC signature, timestamp window, single-use nonce and capability are checked there
        'callback' => 'autoseopro_fx_merge',
    ));
    register_rest_route('autoseopro/v1', '/vitals', array(
        'methods' => 'POST',
        // Public on purpose: an anonymous visitor's browser sends this counter beacon. It stores no personal data, is limited to this site's own origin and a daily cap, and ignores crawlers.
        'permission_callback' => '__return_true',
        'callback' => 'autoseopro_fx_vitals_endpoint',
    ));
});

/* ---------- 8. scheduled publishing ---------- */

/** article id => signature for every post this plugin scheduled (bounded). */
function autoseopro_fx_scheduled_known() {
    $known = array();
    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- at most 100 posts that carry our own schedule signature.
    $posts = get_posts(array('post_type' => 'post', 'post_status' => array('future', 'draft'), 'meta_key' => 'autoseopro_schedule_sig', 'posts_per_page' => 100, 'fields' => 'ids', 'no_found_rows' => true));
    foreach ($posts as $post_id) {
        if (get_post_status($post_id) !== 'future') { continue; }
        $article_id = (string) get_post_meta($post_id, 'autoseopro_article_id', true);
        $sig = (string) get_post_meta($post_id, 'autoseopro_schedule_sig', true);
        if ($article_id !== '' && preg_match('/^[a-f0-9]{64}$/', $sig)) { $known[$article_id] = $sig; }
    }
    return (object) $known;
}

function autoseopro_fx_report_scheduled($items) {
    $site_id = (string) get_option('autoseopro_site_id', '');
    $token = (string) get_option('autoseopro_plugin_token', '');
    if (!$items || $site_id === '' || $token === '') { return; }
    wp_remote_post(AUTOSEOPRO_SCHEDULED_URL, array(
        'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
        'body' => wp_json_encode(array('op' => 'report', 'site_id' => $site_id, 'site_url' => get_site_url(), 'plugin_token' => $token, 'items' => array_values($items))),
        'timeout' => 15,
        'redirection' => 0,
        'limit_response_size' => 4096,
        'sslverify' => true,
    ));
}

/** Back to draft (reversible, logged on the post) — never deleted. */
function autoseopro_fx_withdraw($post_id, $why) {
    $result = wp_update_post(array('ID' => $post_id, 'post_status' => 'draft'), true);
    if (is_wp_error($result)) { return false; }
    update_post_meta($post_id, 'autoseopro_schedule_withdrawn', wp_slash(wp_json_encode(array('at' => time(), 'why' => sanitize_key($why)))));
    autoseopro_debug_log('scheduled post ' . $post_id . ' moved back to draft: ' . $why . '.');
    return true;
}

function autoseopro_fx_reconcile_scheduled($index, $articles) {
    $allowed = array();
    foreach (array_slice($index, 0, 100) as $row) {
        if (is_array($row) && isset($row['article_id'], $row['sig']) && is_string($row['article_id']) && is_string($row['sig']) && preg_match('/^[a-f0-9]{64}$/', $row['sig'])) {
            $allowed[$row['article_id']] = $row['sig'];
        }
    }
    $report = array();
    $feature_on = autoseopro_fx_on('scheduled_publishing');
    // 1. Scheduled posts that are no longer approved for exactly this text and time go back to draft.
    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- at most 100 scheduled posts that carry our own schedule signature.
    $posts = get_posts(array('post_type' => 'post', 'post_status' => 'future', 'meta_key' => 'autoseopro_schedule_sig', 'posts_per_page' => 100, 'fields' => 'ids', 'no_found_rows' => true));
    foreach ($posts as $post_id) {
        $article_id = (string) get_post_meta($post_id, 'autoseopro_article_id', true);
        $sig = (string) get_post_meta($post_id, 'autoseopro_schedule_sig', true);
        if ($feature_on && isset($allowed[$article_id]) && hash_equals($allowed[$article_id], $sig)) { continue; }
        if (autoseopro_fx_withdraw($post_id, $feature_on ? 'no_longer_approved' : 'feature_off')) {
            $report[] = array('article_id' => $article_id, 'post_id' => (int) $post_id, 'sig' => $sig, 'state' => 'withdrawn');
        }
    }
    // 2. Approved articles not yet scheduled here arrive as future posts.
    if ($feature_on) {
        foreach (array_slice($articles, 0, 3) as $article) {
            if (!is_array($article) || empty($article['article_id']) || !isset($allowed[$article['article_id']]) || empty($article['schedule_sig']) || !hash_equals($allowed[$article['article_id']], (string) $article['schedule_sig'])) { continue; }
            $article['status'] = 'future';
            $done = autoseopro_publish_article_locally($article);
            if (is_array($done)) { $report[] = $done; }
        }
    }
    autoseopro_fx_report_scheduled($report);
}

/** The date for a future post: valid UTC "Y-m-d H:i:s", at least ten minutes ahead, or ''. */
function autoseopro_fx_future_date($value) {
    $value = (string) $value;
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/', $value)) { return ''; }
    $time = strtotime($value . ' UTC');
    return ($time !== false && $time > time() + 600) ? $value : '';
}

/** At the scheduled minute: publish only if AutoSeoPro.ai still says yes; otherwise back to draft. */
function autoseopro_fx_confirm_future($post_id) {
    $post_id = (int) $post_id;
    $sig = (string) get_post_meta($post_id, 'autoseopro_schedule_sig', true);
    if ($sig === '' || get_post_status($post_id) !== 'future') { return; }
    $article_id = (string) get_post_meta($post_id, 'autoseopro_article_id', true);
    $site_id = (string) get_option('autoseopro_site_id', '');
    $token = (string) get_option('autoseopro_plugin_token', '');
    $publish = false;
    if (autoseopro_fx_on('scheduled_publishing') && $site_id !== '' && $token !== '') {
        $response = wp_remote_post(AUTOSEOPRO_SCHEDULED_URL, array(
            'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
            'body' => wp_json_encode(array('op' => 'confirm', 'site_id' => $site_id, 'site_url' => get_site_url(), 'plugin_token' => $token, 'article_id' => $article_id, 'post_id' => $post_id, 'sig' => $sig)),
            'timeout' => 10,
            'redirection' => 0,
            'limit_response_size' => 4096,
            'sslverify' => true,
        ));
        if (!is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) === 200) {
            $body = json_decode(wp_remote_retrieve_body($response), true);
            $publish = is_array($body) && isset($body['publish']) && $body['publish'] === true;
        }
    }
    if (!$publish && autoseopro_fx_withdraw($post_id, 'not_confirmed')) {
        autoseopro_fx_report_scheduled(array(array('article_id' => $article_id, 'post_id' => $post_id, 'sig' => $sig, 'state' => 'withdrawn')));
    }
}
add_action('publish_future_post', 'autoseopro_fx_confirm_future', 1);

/* ---------- daily: prune, then send 404 counts and page-speed histograms ---------- */

add_action('init', function () {
    if (!wp_next_scheduled('autoseopro_features_daily_hook')) {
        wp_schedule_event(time() + 1800, 'daily', 'autoseopro_features_daily_hook');
    }
});
register_deactivation_hook(__FILE__, function () {
    $timestamp = wp_next_scheduled('autoseopro_features_daily_hook');
    if ($timestamp) { wp_unschedule_event($timestamp, 'autoseopro_features_daily_hook'); }
});
add_action('autoseopro_features_daily_hook', 'autoseopro_fx_daily');

function autoseopro_fx_daily() {
    global $wpdb;
    if (!autoseopro_fx_ready()) { autoseopro_fx_install(); }
    if (!autoseopro_fx_ready()) { return; }
    $suppress = $wpdb->suppress_errors(true);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- retention clean-up of the plugin's own table.
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}autoseopro_404 WHERE last_seen < %s", gmdate('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS)));
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- retention clean-up of the plugin's own table.
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}autoseopro_vitals WHERE day < %s", gmdate('Y-m-d', time() - (AUTOSEOPRO_FX_VITALS_DAYS + 3) * DAY_IN_SECONDS)));
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- row count of the plugin's own table (no variable in the query).
    update_option('autoseopro_fx_404_rows', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}autoseopro_404"), false);
    $not_found = array();
    if (autoseopro_fx_on('redirects')) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the daily report reads the live 404 counts of the plugin's own table.
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT path, hits, last_seen, ref_host FROM {$wpdb->prefix}autoseopro_404 ORDER BY hits DESC LIMIT %d", AUTOSEOPRO_FX_404_REPORT), ARRAY_A);
        foreach ($rows as $row) {
            $not_found[] = array('path' => autoseopro_aiv_clean_path($row['path']), 'hits' => (int) $row['hits'], 'last_seen' => (int) strtotime($row['last_seen'] . ' UTC'), 'referrer_host' => (string) $row['ref_host']);
        }
    }
    $vitals = array();
    if (autoseopro_fx_on('web_vitals')) {
        $buckets = autoseopro_fx_vital_buckets();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the daily report reads the live histogram of the plugin's own table.
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT day, device, metric, bucket, n FROM {$wpdb->prefix}autoseopro_vitals WHERE day >= %s", gmdate('Y-m-d', time() - (AUTOSEOPRO_FX_VITALS_DAYS - 1) * DAY_IN_SECONDS)), ARRAY_A);
        $grouped = array();
        foreach ($rows as $row) {
            $metric = (string) $row['metric'];
            if (!isset($buckets[$metric])) { continue; }
            $key = $row['day'] . '|' . $row['device'] . '|' . $metric;
            if (!isset($grouped[$key])) { $grouped[$key] = array('date' => (string) $row['day'], 'device' => (string) $row['device'], 'metric' => $metric, 'counts' => array_fill(0, $buckets[$metric][1] + 1, 0)); }
            $bucket = (int) $row['bucket'];
            if ($bucket >= 0 && $bucket <= $buckets[$metric][1]) { $grouped[$key]['counts'][$bucket] = (int) $row['n']; }
        }
        $vitals = array_values($grouped);
    }
    $wpdb->suppress_errors($suppress);
    $site_id = (string) get_option('autoseopro_site_id', '');
    $token = (string) get_option('autoseopro_plugin_token', '');
    // Delivered posts (1.14.0): the daily fallback for a missed publish / address event.
    $delivered = function_exists('autoseopro_dp_report_rows') ? autoseopro_dp_report_rows() : array();
    // On-site autopilot (1.15.0): anonymous lead counts and the media library state.
    $leads = function_exists('autoseopro_os_lead_report') ? autoseopro_os_lead_report() : array();
    $media = function_exists('autoseopro_os_media_report') ? autoseopro_os_media_report() : array();
    if ($site_id === '' || $token === '' || (!$not_found && !$vitals && !$delivered && !$leads && !$media)) { return; }
    wp_remote_post(AUTOSEOPRO_REPORT_URL, array(
        'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
        'body' => wp_json_encode(array('site_id' => $site_id, 'site_url' => get_site_url(), 'plugin_token' => $token, 'plugin_version' => AUTOSEOPRO_PLUGIN_VERSION, 'not_found' => $not_found, 'web_vitals' => $vitals, 'delivered_posts' => $delivered, 'leads' => $leads, 'media' => (object) $media)),
        'timeout' => 15,
        'redirection' => 0,
        'limit_response_size' => 4096,
        'sslverify' => true,
    ));
}

/* ---------- 1.22.3-next: Google Analytics tag and quote call-to-action blocks (both stay OFF until their option holds a value) ---------- */

/** The GA4 measurement ID the site owner entered (option autoseopro_ga4_id), or '' when none / not valid. */
function autoseopro_ga4_id() {
    $id = strtoupper(trim((string) get_option('autoseopro_ga4_id', '')));
    return preg_match('/^G-[A-Z0-9]{6,14}$/', $id) ? $id : '';
}

/** Another plugin already prints a Google tag: this one stays out of the way so visits are never counted twice. */
function autoseopro_ga4_other_tag_present() {
    return defined('GOOGLESITEKIT_VERSION') || class_exists('MonsterInsights') || function_exists('gtm4wp_the_gtm_tag') || defined('GA_GOOGLE_ANALYTICS_VERSION');
}



/**
 * Call-to-action blocks (option autoseopro_cta_rules: a list of {path, text, button, url}). Printed after the content of the page whose path matches;
 * nothing is written into the post, so removing the rule removes the block at once.
 */
function autoseopro_cta_rules() {
    $rules = get_option('autoseopro_cta_rules', array());
    return is_array($rules) ? array_slice($rules, 0, 20) : array();
}

function autoseopro_cta_html($rule) {
    $text = isset($rule['text']) ? trim(wp_strip_all_tags((string) $rule['text'])) : '';
    $url = isset($rule['url']) ? esc_url((string) $rule['url']) : '';
    if ($text === '' || $url === '') { return ''; }
    $button = isset($rule['button']) && trim((string) $rule['button']) !== '' ? trim(wp_strip_all_tags((string) $rule['button'])) : 'Get a quote';
    return '<aside class="autoseopro-cta" style="margin:2em 0;padding:1.2em 1.4em;border:1px solid #dddddd;border-radius:8px;background:#f8f8f8">'
        . '<p style="margin:0 0 .8em">' . esc_html($text) . '</p>'
        . '<a href="' . $url . '" style="display:inline-block;padding:.6em 1.3em;background:#111111;color:#ffffff;border-radius:6px;text-decoration:none">' . esc_html($button) . '</a>'
        . '</aside>';
}

add_filter('the_content', function ($content) {
    if (is_admin() || is_feed() || !is_singular() || !in_the_loop() || !is_main_query()) { return $content; }
    $rules = autoseopro_cta_rules();
    if (!$rules) { return $content; }
    $path = autoseopro_fx_path_key(autoseopro_fx_request_path());
    foreach ($rules as $rule) {
        if (!is_array($rule) || empty($rule['path']) || autoseopro_fx_path_key((string) $rule['path']) !== $path) { continue; }
        $html = autoseopro_cta_html($rule);
        if ($html !== '') { return $content . $html; }
    }
    return $content;
}, 20);

/* ---------- 1.22.5: a changed tag ID or call-to-action rule alters every cached page, so the page cache is cleared (once per request, after the change) ---------- */

function autoseopro_ga4_cta_changed() {
    static $queued = false;
    if ($queued) { return; }
    $queued = true;
    add_action('shutdown', 'autoseopro_fx_purge_page_cache');
}
foreach (array('autoseopro_ga4_id', 'autoseopro_cta_rules') as $autoseopro_opt) {
    add_action('add_option_' . $autoseopro_opt, 'autoseopro_ga4_cta_changed');
    add_action('update_option_' . $autoseopro_opt, 'autoseopro_ga4_cta_changed');
    add_action('delete_option_' . $autoseopro_opt, 'autoseopro_ga4_cta_changed');
}
unset($autoseopro_opt);


/* ---------- 1.23.7 page fixes: x-default, cache headers, security headers, product schema ---------- */

/** True for a public front-end request a visitor could see: not admin, ajax, REST, feed, cron, CLI or a non-GET. */
function autoseopro_pf_is_public_get() {
    if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST) || (defined('WP_CLI') && WP_CLI) || is_feed() || is_robots() || is_trackback()) { return false; }
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) : 'GET';
    return $method === 'GET' || $method === 'HEAD';
}

/** True when a response header with this name is already queued (any case). */
function autoseopro_pf_header_present($name) {
    $needle = strtolower((string) $name) . ':';
    foreach (headers_list() as $line) {
        if (strpos(strtolower((string) $line), $needle) === 0) { return true; }
    }
    return false;
}

/* --- shared page buffer (x-default and product schema) --- */

function autoseopro_pf_buffer_start() {
    if (!autoseopro_fx_on('x_default') && !autoseopro_fx_on('product_schema')) { return; }
    if (!autoseopro_pf_is_public_get() || is_customize_preview() || is_preview() || is_embed()) { return; }
    // WordPress 6.9+ owns the page buffer (it opens and closes it itself); older versions simply skip these two fixes.
    if (!function_exists('wp_should_output_buffer_template_for_enhancement')) { return; }
    add_filter('wp_template_enhancement_output_buffer', 'autoseopro_pf_buffer_filter');
}
add_action('template_redirect', 'autoseopro_pf_buffer_start', 1);

function autoseopro_pf_buffer_filter($html) {
    if (!is_string($html) || $html === '' || stripos($html, '</head>') === false || stripos($html, '<html') === false) { return $html; }
    $out = $html;
    if (autoseopro_fx_on('x_default')) { $out = autoseopro_pf_add_x_default($out); }
    if (autoseopro_fx_on('product_schema')) { $out = autoseopro_pf_add_product_schema($out); }
    return is_string($out) && $out !== '' ? $out : $html;
}

/** The hreflang alternates a head already declares: array of array(language, href, tag). */
function autoseopro_pf_hreflang_links($head) {
    $links = array();
    if (!preg_match_all('/<link\\b[^>]*>/i', $head, $tags)) { return $links; }
    foreach ($tags[0] as $tag) {
        if (!preg_match('/\\brel\\s*=\\s*["\']alternate["\']/i', $tag)) { continue; }
        if (!preg_match('/\\bhreflang\\s*=\\s*["\']([^"\']+)["\']/i', $tag, $lang) || !preg_match('/\\bhref\\s*=\\s*["\']([^"\']+)["\']/i', $tag, $href)) { continue; }
        $links[] = array(strtolower(trim($lang[1])), html_entity_decode(trim($href[1]), ENT_QUOTES), $tag);
    }
    return $links;
}

function autoseopro_pf_add_x_default($html) {
    $end = stripos($html, '</head>');
    $head = substr($html, 0, $end);
    if (stripos($head, 'hreflang') === false) { return $html; }
    $links = autoseopro_pf_hreflang_links($head);
    if (count($links) < 2) { return $html; }
    foreach ($links as $link) { if ($link[0] === 'x-default') { return $html; } }
    // The site's own language: the locale WordPress runs in, as an hreflang code (en_GB becomes en-gb).
    $locale = strtolower(str_replace('_', '-', (string) get_locale()));
    $primary = strtok($locale, '-');
    $exact = array();
    $same_language = array();
    foreach ($links as $link) {
        if ($link[0] === $locale) { $exact[] = $link; }
        if (strtok($link[0], '-') === $primary) { $same_language[] = $link; }
    }
    // Exactly one alternate must clearly be the site language; anything else is a guess and adds nothing.
    $chosen = count($exact) === 1 ? $exact[0] : (count($same_language) === 1 ? $same_language[0] : null);
    if ($chosen === null) { return $html; }
    $url = esc_url($chosen[1], array('http', 'https'));
    if ($url === '') { return $html; }
    $tag = '<link rel="alternate" hreflang="x-default" href="' . $url . '" />' . "\n";
    $last = end($links);
    $position = strripos($head, $last[2]);
    if ($position === false) { return $html; }
    $insert_at = $position + strlen($last[2]);
    return substr($html, 0, $insert_at) . "\n" . $tag . substr($html, $insert_at);
}

function autoseopro_pf_has_product_schema($html) {
    return (bool) preg_match('/"@type"\\s*:\\s*(?:\\[[^\\]]*)?"Product"/i', $html);
}

function autoseopro_pf_product_json() {
    if (!function_exists('wc_get_product') || !is_singular('product')) { return ''; }
    $id = (int) get_queried_object_id();
    if ($id <= 0 || post_password_required($id)) { return ''; }
    $product = wc_get_product($id);
    if (!is_object($product) || !method_exists($product, 'get_name')) { return ''; }
    $name = trim(wp_strip_all_tags((string) $product->get_name()));
    if ($name === '') { return ''; }
    $description = trim(preg_replace('/\\s+/u', ' ', wp_strip_all_tags((string) $product->get_short_description() !== '' ? (string) $product->get_short_description() : (string) $product->get_description())));
    $data = array('@context' => 'https://schema.org', '@type' => 'Product', '@id' => esc_url_raw(get_permalink($id)) . '#product', 'name' => mb_substr($name, 0, 150), 'url' => esc_url_raw(get_permalink($id)));
    if ($description !== '') { $data['description'] = mb_substr($description, 0, 500); }
    $image = get_the_post_thumbnail_url($id, 'full');
    if (is_string($image) && $image !== '') { $data['image'] = esc_url_raw($image); }
    $sku = method_exists($product, 'get_sku') ? trim((string) $product->get_sku()) : '';
    if ($sku !== '') { $data['sku'] = mb_substr($sku, 0, 80); }
    // An Offer only from a real price the shop already shows; a quote-only product has none and none is invented.
    $price = method_exists($product, 'get_price') ? (string) $product->get_price() : '';
    if ($price !== '' && is_numeric($price) && (float) $price > 0 && function_exists('get_woocommerce_currency')) {
        $stock = method_exists($product, 'is_in_stock') && !$product->is_in_stock() ? 'https://schema.org/OutOfStock' : 'https://schema.org/InStock';
        $data['offers'] = array('@type' => 'Offer', 'url' => esc_url_raw(get_permalink($id)), 'price' => (string) $price, 'priceCurrency' => (string) get_woocommerce_currency(), 'availability' => $stock);
    }
    // Google's rule: a Product record needs offers, review or aggregateRating. A quote-only product has none of them and none is invented,
    // so no record is printed (a record without them is flagged invalid in Search Console).
    if (!isset($data['offers'])) { return ''; }
    $json = wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    return is_string($json) && strpos($json, '<') === false && strpos($json, '>') === false ? $json : '';
}

function autoseopro_pf_add_product_schema($html) {
    if (!function_exists('is_singular') || !is_singular('product') || autoseopro_pf_has_product_schema($html)) { return $html; }
    $json = autoseopro_pf_product_json();
    if ($json === '') { return $html; }
    $end = stripos($html, '</head>');
    if ($end === false) { return $html; }
    $script = '<script type="application/ld+json" class="autoseopro-product">' . $json . '</script>' . "\n";
    return substr($html, 0, $end) . $script . substr($html, $end);
}

/* --- cache headers --- */

function autoseopro_pf_cache_headers() {
    if (!autoseopro_fx_on('cache_headers') || !autoseopro_pf_is_public_get() || headers_sent()) { return; }
    if (is_user_logged_in() || is_preview() || is_customize_preview() || is_search() || is_404() || is_embed() || post_password_required()) { return; }
    if (defined('DONOTCACHEPAGE') && DONOTCACHEPAGE) { return; }
    $query = isset($_SERVER['QUERY_STRING']) ? (string) sanitize_text_field(wp_unslash($_SERVER['QUERY_STRING'])) : '';
    if ($query !== '') { return; }
    if (function_exists('is_cart') && (is_cart() || is_checkout() || is_account_page())) { return; }
    foreach ($_COOKIE as $cookie_name => $unused) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- cookie NAMES only, to leave visitors with a basket or a comment form alone
        if (strpos((string) $cookie_name, 'woocommerce_items_in_cart') === 0 || strpos((string) $cookie_name, 'wp_woocommerce_session_') === 0 || strpos((string) $cookie_name, 'comment_author_') === 0 || strpos((string) $cookie_name, 'wordpress_logged_in_') === 0) { return; }
    }
    if (autoseopro_pf_header_present('Cache-Control')) { return; }
    header('Cache-Control: public, max-age=300, s-maxage=3600, stale-while-revalidate=86400');
}
add_action('template_redirect', 'autoseopro_pf_cache_headers', 98);

/* --- security headers --- */

function autoseopro_pf_security_headers() {
    if (!autoseopro_fx_on('security_headers') || is_admin() || headers_sent()) { return; }
    $wanted = array(
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'X-Frame-Options' => 'SAMEORIGIN',
    );
    foreach ($wanted as $name => $value) {
        if (!autoseopro_pf_header_present($name)) { header($name . ': ' . $value); }
    }
}
add_action('send_headers', 'autoseopro_pf_security_headers', 99);


/* ============================================================
 * PAGE-CACHE PURGE, CAPABILITIES AND ENVIRONMENT (1.21.0)
 * ============================================================ */
function autoseopro_cache_purge_url($url) {
    $url = (string) $url;
    if ($url === '') { return; }
    if (has_action('litespeed_purge_url')) { do_action('litespeed_purge_url', $url); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own public purge action
    if (function_exists('rocket_clean_files')) { rocket_clean_files(array($url)); }
    if (function_exists('w3tc_flush_url')) { w3tc_flush_url($url); }
    if (function_exists('sg_cachepress_purge_cache')) { sg_cachepress_purge_cache($url); }
    autoseopro_cache_purge_url_more($url);
    do_action('autoseopro_page_cache_url_purged', $url);
}

/** The page cache of one post, page or product, in every installed caching plugin. */
function autoseopro_cache_purge_post($post_id) {
    $post_id = (int) $post_id;
    if ($post_id <= 0) { return; }
    clean_post_cache($post_id);
    $url = (string) get_permalink($post_id);
    if (has_action('litespeed_purge_post')) { do_action('litespeed_purge_post', $post_id); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own public purge action
    if (function_exists('rocket_clean_post')) { rocket_clean_post($post_id); }
    if (function_exists('w3tc_flush_post')) { w3tc_flush_post($post_id); }
    if (function_exists('wp_cache_post_change')) { wp_cache_post_change($post_id); }
    global $wp_fastest_cache;
    if (isset($wp_fastest_cache) && is_object($wp_fastest_cache) && method_exists($wp_fastest_cache, 'singleDeleteCache')) { $wp_fastest_cache->singleDeleteCache(false, $post_id); }
    autoseopro_cache_purge_post_more($post_id);
    autoseopro_cache_purge_url($url);
    do_action('autoseopro_page_cache_purged_for', $post_id, $url);
}

/** The page cache of one category, tag or product category archive. */
function autoseopro_cache_purge_term($term_id, $taxonomy) {
    $term_id = (int) $term_id;
    $taxonomy = (string) $taxonomy;
    if ($term_id <= 0 || $taxonomy === '') { return; }
    clean_term_cache($term_id, $taxonomy);
    $link = get_term_link($term_id, $taxonomy);
    if (!is_wp_error($link)) { autoseopro_cache_purge_url((string) $link); }
    do_action('autoseopro_term_cache_purged_for', $term_id, $taxonomy);
}

/** The home page, for a write that has no post of its own (a posts-index home page). */
function autoseopro_cache_purge_home() {
    autoseopro_cache_purge_url(home_url('/'));
}

/** A media item's alt text appears on every page that shows the image: purge everything, but not more than once every ten minutes. */
function autoseopro_cache_purge_all_throttled() {
    if (get_transient('autoseopro_cache_all_recent')) { return false; }
    set_transient('autoseopro_cache_all_recent', 1, 10 * MINUTE_IN_SECONDS);
    if (function_exists('autoseopro_fx_purge_page_cache')) { autoseopro_fx_purge_page_cache(); }
    return true;
}

/**
 * 1.22.2: the addresses a redirect rule was added to, changed on or removed from. A page cache that stored the old answer there (a 404
 * for a new redirect, a 301 for a removed one) would keep it until it expires; the rule must take effect at once.
 */
function autoseopro_cache_redirect_sources($before, $after) {
    $before = is_array($before) ? $before : array();
    $after = is_array($after) ? $after : array();
    $sources = array();
    foreach ($after as $source => $target) {
        if (!isset($before[$source]) || $before[$source] !== $target) { $sources[] = (string) $source; }
    }
    foreach ($before as $source => $target) {
        if (!isset($after[$source])) { $sources[] = (string) $source; }
    }
    return array_values(array_unique($sources));
}

/**
 * Purge those addresses in every installed cache, with and without the trailing slash, on the site's own host with and without www.
 * More than 50 addresses: one whole-site purge instead. LiteSpeed Cache keeps a cached 404 so that a purge of its URL alone did not
 * clear it on a real site, so with LiteSpeed the whole-site purge runs too; it is throttled to once every ten minutes, and when it was
 * throttled a single follow-up purge is scheduled so the rule still takes effect.
 */
function autoseopro_cache_purge_redirect_sources($sources) {
    if (!is_array($sources) || !$sources) { return 0; }
    $sources = array_values($sources);
    if (count($sources) > 50) {
        autoseopro_cache_purge_all_throttled();
        return count($sources);
    }
    $parts = wp_parse_url(home_url('/'));
    $host = is_array($parts) && isset($parts['host']) ? strtolower((string) $parts['host']) : '';
    if ($host === '') { return 0; }
    $scheme = isset($parts['scheme']) && $parts['scheme'] === 'http' ? 'http' : 'https';
    $alt = strpos($host, 'www.') === 0 ? substr($host, 4) : 'www.' . $host;
    foreach ($sources as $source) {
        $path = '/' . trim((string) $source, '/');
        foreach (array($host, $alt) as $name) {
            autoseopro_cache_purge_url($scheme . '://' . $name . $path);
            autoseopro_cache_purge_url($scheme . '://' . $name . $path . '/');
        }
    }
    if (has_action('litespeed_purge_all') && !autoseopro_cache_purge_all_throttled() && !wp_next_scheduled('autoseopro_cache_redirects_later')) {
        wp_schedule_single_event(time() + 11 * MINUTE_IN_SECONDS, 'autoseopro_cache_redirects_later');
    }
    do_action('autoseopro_page_cache_redirects_purged', count($sources));
    return count($sources);
}
add_action('autoseopro_cache_redirects_later', 'autoseopro_cache_purge_all_throttled');

/* ---------- 1.23.9: more cache plugins and hosts; every autopilot change and every new plugin version shows at once ---------- */

/** Call a static purge method only when that plugin (and that method) is really there. */
function autoseopro_cache_call($class, $method, $args = array()) {
    if (!class_exists($class, false) || !is_callable(array($class, $method))) { return false; }
    call_user_func_array(array($class, $method), $args);
    return true;
}

/** The Kinsta host's own cache object, when the site runs on Kinsta. */
function autoseopro_cache_kinsta() {
    global $kinsta_cache;
    return isset($kinsta_cache) && is_object($kinsta_cache) && isset($kinsta_cache->kinsta_cache_purge) && is_object($kinsta_cache->kinsta_cache_purge) ? $kinsta_cache->kinsta_cache_purge : null;
}

/** One address in the cache plugins and hosts the 1.21.0 list did not cover (each only when installed). */
function autoseopro_cache_purge_url_more($url) {
    $url = (string) $url;
    if ($url === '') { return; }
    if (has_action('cache_enabler_clear_page_cache_by_url')) { do_action('cache_enabler_clear_page_cache_by_url', $url); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Cache Enabler's own public purge action
    if (function_exists('wpsc_delete_url_cache')) { wpsc_delete_url_cache($url); }
    autoseopro_cache_call('WPO_Page_Cache', 'delete_cache_by_url', array($url));
    global $nginx_purger;
    if (isset($nginx_purger) && is_object($nginx_purger) && method_exists($nginx_purger, 'purge_url')) { $nginx_purger->purge_url($url); }
    if (has_action('swcfpc_purge_cache')) { do_action('swcfpc_purge_cache', array($url)); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Super Page Cache for Cloudflare's own public purge action
    autoseopro_cache_call('FlyingPress\\Purge', 'purge_url', array($url));
    if (function_exists('nitropack_purge')) { nitropack_purge($url, null, 'AutoSeoPro.ai change'); }
    if (function_exists('pantheon_wp_clear_edge_paths')) {
        $path = wp_parse_url($url, PHP_URL_PATH);
        if (is_string($path) && $path !== '') { pantheon_wp_clear_edge_paths(array($path)); }
    }
}

/** One post in the cache plugins and hosts the 1.21.0 list did not cover (each only when installed). */
function autoseopro_cache_purge_post_more($post_id) {
    $post_id = (int) $post_id;
    if ($post_id <= 0) { return; }
    if (has_action('wphb_clear_page_cache')) { do_action('wphb_clear_page_cache', $post_id); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hummingbird's own public purge action
    if (has_action('cache_enabler_clear_page_cache_by_post')) { do_action('cache_enabler_clear_page_cache_by_post', $post_id); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Cache Enabler's own public purge action
    if (has_action('cloudflare_purge_by_url')) { do_action('cloudflare_purge_by_url', $post_id); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the Cloudflare plugin's own public purge action
    autoseopro_cache_call('WPO_Page_Cache', 'delete_single_post_cache', array($post_id));
    autoseopro_cache_call('comet_cache', 'clearPost', array($post_id));
    autoseopro_cache_call('Swift_Performance_Cache', 'clear_post_cache', array($post_id));
    autoseopro_cache_call('WpeCommon', 'purge_varnish_cache', array($post_id));
    if (function_exists('pantheon_wp_clear_edge_keys')) { pantheon_wp_clear_edge_keys(array('post-' . $post_id)); }
    if (function_exists('spinupwp_purge_post')) { spinupwp_purge_post($post_id); }
    $kinsta = autoseopro_cache_kinsta();
    if ($kinsta && method_exists($kinsta, 'initiate_purge')) { $kinsta->initiate_purge($post_id, 'post'); }
}

/** The whole site in the cache plugins and hosts the 1.21.0 list did not cover (each only when installed). */
function autoseopro_cache_purge_all_more() {
    if (has_action('breeze_clear_all_cache')) { do_action('breeze_clear_all_cache'); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Breeze's own public purge action
    if (has_action('wphb_clear_page_cache')) { do_action('wphb_clear_page_cache'); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hummingbird's own public purge action
    if (has_action('cache_enabler_clear_complete_cache')) { do_action('cache_enabler_clear_complete_cache'); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Cache Enabler's own public purge action
    if (has_action('rt_nginx_helper_purge_all')) { do_action('rt_nginx_helper_purge_all'); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Nginx Helper's own public purge action
    if (has_action('swcfpc_purge_cache')) { do_action('swcfpc_purge_cache'); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Super Page Cache for Cloudflare's own public purge action
    if (has_action('cloudflare_purge_everything')) { do_action('cloudflare_purge_everything'); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the Cloudflare plugin's own public purge action
    if (function_exists('wpo_cache_flush')) { wpo_cache_flush(); }
    autoseopro_cache_call('comet_cache', 'clear');
    autoseopro_cache_call('Swift_Performance_Cache', 'clear_all_cache');
    autoseopro_cache_call('FlyingPress\\Purge', 'purge_everything');
    autoseopro_cache_call('WpeCommon', 'purge_memcached');
    autoseopro_cache_call('WpeCommon', 'purge_varnish_cache');
    if (function_exists('nitropack_purge')) { nitropack_purge(null, null, 'AutoSeoPro.ai change'); }
    if (function_exists('pantheon_wp_clear_edge_all')) { pantheon_wp_clear_edge_all(); }
    if (function_exists('spinupwp_purge_site')) { spinupwp_purge_site(); }
    $kinsta = autoseopro_cache_kinsta();
    if ($kinsta && method_exists($kinsta, 'purge_complete_caches')) { $kinsta->purge_complete_caches(); }
}

/**
 * Every change AutoSeoPro.ai makes shows on the live site at once. While a request from AutoSeoPro.ai (its REST routes, or a
 * WordPress REST post save that carries its fields) or one of its own scheduled jobs runs, every post, page, product, image and
 * archive it changes is noted; when the request ends, the page cache of each is cleared once, with the home page (new articles are
 * listed there). An image is on many pages, so it clears the whole site (at most once every ten minutes); so do more than 40 pages.
 * Changes people make in wp-admin are left to the cache plugin, which already handles its own editor saves.
 */
function autoseopro_cache_track_start() {
    if (isset($GLOBALS['autoseopro_cache_changes'])) { return; }
    $GLOBALS['autoseopro_cache_changes'] = array('posts' => array(), 'terms' => array());
    add_action('shutdown', 'autoseopro_cache_track_flush', 1);
}

function autoseopro_cache_track_post($post_id) {
    $post_id = (int) $post_id;
    if ($post_id > 0 && isset($GLOBALS['autoseopro_cache_changes'])) { $GLOBALS['autoseopro_cache_changes']['posts'][$post_id] = true; }
}

function autoseopro_cache_track_meta($meta_id, $object_id, $meta_key = '') {
    if (in_array((string) $meta_key, array('_edit_lock', '_edit_last'), true)) { return; }
    autoseopro_cache_track_post($object_id);
}

function autoseopro_cache_track_term($term_id, $taxonomy = '') {
    $term_id = (int) $term_id;
    if ($term_id <= 0 || !isset($GLOBALS['autoseopro_cache_changes'])) { return; }
    if (!is_string($taxonomy) || $taxonomy === '') {
        $term = function_exists('get_term') ? get_term($term_id) : null;
        $taxonomy = is_object($term) && isset($term->taxonomy) ? (string) $term->taxonomy : '';
    }
    if ($taxonomy !== '') { $GLOBALS['autoseopro_cache_changes']['terms'][$term_id] = $taxonomy; }
}

/** Clear what this request changed. Returns how many pages were cleared one by one (-1: the whole site). */
function autoseopro_cache_track_flush() {
    if (!isset($GLOBALS['autoseopro_cache_changes'])) { return 0; }
    $changes = $GLOBALS['autoseopro_cache_changes'];
    unset($GLOBALS['autoseopro_cache_changes']);
    $ids = array_keys($changes['posts']);
    $cleared = 0;
    if (count($ids) > 40) {
        autoseopro_cache_purge_all_throttled();
        $cleared = -1;
    } else {
        foreach ($ids as $id) {
            $type = (string) get_post_type($id);
            if ($type === 'attachment') { autoseopro_cache_purge_all_throttled(); $cleared = -1; continue; }
            if ($type === '' || $type === 'revision' || $type === 'nav_menu_item') { continue; }
            autoseopro_cache_purge_post($id);
            if ($cleared >= 0) { $cleared++; }
        }
        foreach ($changes['terms'] as $term_id => $taxonomy) { autoseopro_cache_purge_term($term_id, $taxonomy); }
    }
    if ($cleared !== 0 || $changes['terms']) { autoseopro_cache_purge_home(); }
    do_action('autoseopro_page_cache_changes_flushed', $cleared);
    return $cleared;
}

add_filter('rest_pre_dispatch', function ($result, $server, $request) {
    if (!is_object($request) || !method_exists($request, 'get_route') || !method_exists($request, 'get_method')) { return $result; }
    if ($request->get_method() === 'GET') { return $result; }
    $ours = (bool) preg_match('#^/autoseopro/v1/|^/autoseopro/v1/#', (string) $request->get_route());
    if (!$ours && method_exists($request, 'get_param')) {
        $ours = $request->get_param('autoseopro_meta_title') !== null || $request->get_param('autoseopro_meta_description') !== null;
    }
    if ($ours) { autoseopro_cache_track_start(); }
    return $result;
}, 1, 3);
foreach (array('autoseopro_fallback_publish_hook', 'autoseopro_features_daily_hook', 'autoseopro_os_media_hook') as $autoseopro_job) {
    add_action($autoseopro_job, 'autoseopro_cache_track_start', 0);
}
unset($autoseopro_job);
add_action('save_post', 'autoseopro_cache_track_post', 99, 1);
add_action('set_object_terms', 'autoseopro_cache_track_post', 99, 1);
foreach (array('added_post_meta', 'updated_post_meta', 'deleted_post_meta') as $autoseopro_hook) {
    add_action($autoseopro_hook, 'autoseopro_cache_track_meta', 99, 3);
}
foreach (array('added_term_meta', 'updated_term_meta', 'deleted_term_meta') as $autoseopro_hook) {
    add_action($autoseopro_hook, function ($meta_id, $term_id) { autoseopro_cache_track_term($term_id); }, 99, 2);
}
unset($autoseopro_hook);
add_action('edited_term', function ($term_id, $tt_id, $taxonomy) { autoseopro_cache_track_term($term_id, $taxonomy); }, 99, 3);

/**
 * A new plugin version can change what every page prints (structured data, tags, links). The first time a version runs on the
 * site, the whole page cache is cleared once, so visitors and search engines get the new output without waiting for the cache to expire.
 */
function autoseopro_cache_new_version_purge() {
    if (get_option('autoseopro_cache_purged_for', '') === AUTOSEOPRO_PLUGIN_VERSION) { return false; }
    update_option('autoseopro_cache_purged_for', AUTOSEOPRO_PLUGIN_VERSION, false);
    if (function_exists('autoseopro_fx_purge_page_cache')) { autoseopro_fx_purge_page_cache(); }
    return true;
}
add_action('wp_loaded', 'autoseopro_cache_new_version_purge');

/** What this plugin build can do; the platform reads it from /info and the poll, and falls back to the version number. */
function autoseopro_capabilities() {
    return array(
        'metadataTerms' => true,
        'metadataTermTypes' => array('product_cat', 'category', 'post_tag'),
        'cachePurge' => true,
        'renderAlt' => true,
        'idempotentWrites' => true,
        'paginatedArchiveAnswer' => true,
        'bodyBlock' => true,
    );
}

/** The static llms.txt the plugin never replaces, if there is one. */
function autoseopro_llms_static_file() {
    $roots = array(ABSPATH);
    if (!empty($_SERVER['DOCUMENT_ROOT'])) { $roots[] = trailingslashit((string) sanitize_text_field(wp_unslash($_SERVER['DOCUMENT_ROOT']))); }
    foreach ($roots as $root) {
        $file = trailingslashit($root) . 'llms.txt';
        if (file_exists($file)) { return array('exists' => true, 'changed' => (int) @filemtime($file)); }
    }
    return array('exists' => false, 'changed' => 0);
}

/** Names only, never versions or settings: which SEO, cache and security plugins the site runs and whether the signing key is stored. */
function autoseopro_environment() {
    $caches = array();
    if (defined('LSCWP_V')) { $caches[] = 'litespeed'; }
    if (defined('WP_ROCKET_VERSION')) { $caches[] = 'wp_rocket'; }
    if (defined('W3TC')) { $caches[] = 'w3_total_cache'; }
    if (defined('WPCACHEHOME') || function_exists('wp_cache_clear_cache')) { $caches[] = 'wp_super_cache'; }
    if (class_exists('WpFastestCache')) { $caches[] = 'wp_fastest_cache'; }
    if (function_exists('sg_cachepress_purge_cache')) { $caches[] = 'siteground'; }
    if (defined('AUTOPTIMIZE_PLUGIN_VERSION')) { $caches[] = 'autoptimize'; }
    if (class_exists('CF\\WordPress\\Hooks') || defined('CLOUDFLARE_PLUGIN_DIR')) { $caches[] = 'cloudflare'; }
    // 1.23.9: the other cache plugins and hosts the purge now covers.
    if (defined('BREEZE_VERSION')) { $caches[] = 'breeze'; }
    if (defined('WPHB_VERSION')) { $caches[] = 'hummingbird'; }
    if (defined('CACHE_ENABLER_VERSION') || class_exists('Cache_Enabler', false)) { $caches[] = 'cache_enabler'; }
    if (class_exists('comet_cache', false)) { $caches[] = 'comet_cache'; }
    if (class_exists('WPO_Page_Cache', false)) { $caches[] = 'wp_optimize'; }
    if (defined('NGINX_HELPER_BASENAME')) { $caches[] = 'nginx_helper'; }
    if (class_exists('Swift_Performance_Cache', false)) { $caches[] = 'swift_performance'; }
    if (defined('FLYING_PRESS_VERSION')) { $caches[] = 'flyingpress'; }
    if (function_exists('nitropack_purge')) { $caches[] = 'nitropack'; }
    if (defined('SWCFPC_PLUGIN_PATH')) { $caches[] = 'super_page_cache'; }
    if (class_exists('WpeCommon', false)) { $caches[] = 'wp_engine'; }
    if (autoseopro_cache_kinsta()) { $caches[] = 'kinsta'; }
    if (function_exists('pantheon_wp_clear_edge_all')) { $caches[] = 'pantheon'; }
    if (function_exists('spinupwp_purge_site')) { $caches[] = 'spinupwp'; }
    $security = array();
    if (defined('WORDFENCE_VERSION')) { $security[] = 'wordfence'; }
    if (defined('SUCURISCAN') || defined('SUCURISCAN_VERSION')) { $security[] = 'sucuri'; }
    if (class_exists('ITSEC_Core')) { $security[] = 'solid_security'; }
    if (defined('AIO_WP_SECURITY_VERSION')) { $security[] = 'all_in_one_security'; }
    $seo = function_exists('autoseopro_md_seo_plugin') ? autoseopro_md_seo_plugin() : 'core';
    return array(
        'seo_plugin' => $seo,
        'cache_plugins' => $caches,
        'security_plugins' => $security,
        'signing_key' => function_exists('autoseopro_af_key') && autoseopro_af_key() !== '',
        'llms_static' => autoseopro_llms_static_file(),
    );
}


/* ============================================================
 * DELIVERED POSTS (1.14.0) — tell AutoSeoPro.ai when a post it delivered
 * as a draft is published in WordPress, or when its address changes.
 * ============================================================ */
define('AUTOSEOPRO_DP_MAX', 200);

function autoseopro_dp_valid_article_id($value) {
    return is_string($value) && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/', $value) === 1;
}

/** The AutoSeoPro.ai article id this post was delivered for, or ''. */
function autoseopro_dp_article_id($post_id) {
    $value = strtolower((string) get_post_meta((int) $post_id, 'autoseopro_article_id', true));
    return autoseopro_dp_valid_article_id($value) ? $value : '';
}

/** A direct REST push names its article; keep it on the post (never overwrite another id). */
add_action('rest_insert_post', function ($post, $request, $creating) {
    if (!is_object($post) || !is_object($request) || !method_exists($request, 'get_param')) { return; }
    $article_id = strtolower((string) $request->get_param('autoseopro_article_id'));
    if (!autoseopro_dp_valid_article_id($article_id) || autoseopro_dp_article_id($post->ID) !== '') { return; }
    update_post_meta($post->ID, 'autoseopro_article_id', $article_id);
}, 10, 3);

/** From the poll: mark posts AutoSeoPro.ai delivered before this version stored the id itself. */
function autoseopro_dp_receive($body) {
    if (!is_array($body) || !isset($body['delivered_posts']) || !is_array($body['delivered_posts'])) { return; }
    $rows = array_slice($body['delivered_posts'], 0, AUTOSEOPRO_DP_MAX);
    $sha = hash('sha256', (string) wp_json_encode($rows));
    if (get_option('autoseopro_dp_sha', '') === $sha) { return; }
    foreach ($rows as $row) {
        if (!is_array($row) || !isset($row['article_id'], $row['post_id'])) { continue; }
        $article_id = strtolower((string) $row['article_id']);
        $post_id = (int) $row['post_id'];
        if ($post_id <= 0 || !autoseopro_dp_valid_article_id($article_id)) { continue; }
        $post = get_post($post_id);
        if (!$post || $post->post_type !== 'post' || autoseopro_dp_article_id($post_id) !== '') { continue; }
        update_post_meta($post_id, 'autoseopro_article_id', $article_id);
    }
    update_option('autoseopro_dp_sha', $sha, false);
}

/** Collect events during the request; they are sent once it has done its work. */
function autoseopro_dp_queue($post_id, $event) {
    global $autoseopro_dp_queue;
    if (!is_array($autoseopro_dp_queue)) { $autoseopro_dp_queue = array(); }
    if (!isset($autoseopro_dp_queue[(int) $post_id]) || $event === 'post_published') { $autoseopro_dp_queue[(int) $post_id] = $event; }
    if (!has_action('shutdown', 'autoseopro_dp_flush')) { add_action('shutdown', 'autoseopro_dp_flush'); }
}

add_action('transition_post_status', function ($new_status, $old_status, $post) {
    if ($new_status !== 'publish' || $old_status === 'publish' || !is_object($post) || $post->post_type !== 'post') { return; }
    if (autoseopro_dp_article_id($post->ID) === '') { return; }
    autoseopro_dp_queue($post->ID, 'post_published');
}, 30, 3);

add_action('post_updated', function ($post_id, $after, $before) {
    if (!is_object($after) || !is_object($before) || $after->post_type !== 'post') { return; }
    if ($after->post_status !== 'publish' || $before->post_status !== 'publish') { return; }
    if ($after->post_name === $before->post_name && (int) $after->post_parent === (int) $before->post_parent && $after->post_date === $before->post_date) { return; }
    if (autoseopro_dp_article_id($post_id) === '') { return; }
    autoseopro_dp_queue($post_id, 'post_permalink_changed');
}, 30, 3);

/** One signed event; true when AutoSeoPro.ai answered 2xx. */
function autoseopro_dp_send($event, $post_id) {
    $site_id = (string) get_option('autoseopro_site_id', '');
    $token = (string) get_option('autoseopro_plugin_token', '');
    $article_id = autoseopro_dp_article_id($post_id);
    if ($site_id === '' || $token === '' || $article_id === '' || get_post_status($post_id) !== 'publish') { return true; }
    $response = wp_remote_post(AUTOSEOPRO_EVENT_URL, array(
        'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
        'body' => wp_json_encode(array(
            'event' => $event,
            'site_id' => $site_id,
            'site_url' => get_site_url(),
            'plugin_token' => $token,
            'plugin_version' => AUTOSEOPRO_PLUGIN_VERSION,
            'article_id' => $article_id,
            'post_id' => (int) $post_id,
            'post_url' => (string) get_permalink($post_id),
        )),
        'timeout' => 5,
        'redirection' => 0,
        'limit_response_size' => 4096,
        'sslverify' => true,
    ));
    $code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
    return $code >= 200 && $code < 300;
}

/** Remember an unsent event (bounded) for the next poll; the daily report is the last fallback. */
function autoseopro_dp_keep_unsent($post_id, $event) {
    $unsent = get_option('autoseopro_dp_unsent', array());
    if (!is_array($unsent)) { $unsent = array(); }
    $unsent[(string) (int) $post_id] = $event;
    update_option('autoseopro_dp_unsent', array_slice($unsent, -50, 50, true), false);
}

function autoseopro_dp_flush() {
    global $autoseopro_dp_queue;
    if (!is_array($autoseopro_dp_queue) || !$autoseopro_dp_queue) { return; }
    $queue = $autoseopro_dp_queue;
    $autoseopro_dp_queue = array();
    foreach (array_slice($queue, 0, 10, true) as $post_id => $event) {
        if (!autoseopro_dp_send($event, (int) $post_id)) { autoseopro_dp_keep_unsent((int) $post_id, $event); }
    }
}

/** Called on every poll: retry events that did not reach AutoSeoPro.ai. */
function autoseopro_dp_retry_unsent() {
    $unsent = get_option('autoseopro_dp_unsent', array());
    if (!is_array($unsent) || !$unsent) { return; }
    $left = array();
    foreach (array_slice($unsent, 0, 10, true) as $post_id => $event) {
        $event = in_array($event, array('post_published', 'post_permalink_changed'), true) ? $event : 'post_published';
        if (!autoseopro_dp_send($event, (int) $post_id)) { $left[(string) (int) $post_id] = $event; }
    }
    foreach (array_slice($unsent, 10, null, true) as $post_id => $event) { $left[(string) $post_id] = $event; }
    update_option('autoseopro_dp_unsent', $left, false);
}

/** For the daily report: status and address of every post AutoSeoPro.ai delivered, newest first. */
function autoseopro_dp_report_rows() {
    $ids = get_posts(array(
        'post_type' => 'post',
        'post_status' => array('publish', 'draft', 'pending', 'future', 'private'),
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- bounded to AUTOSEOPRO_DP_MAX posts that carry our own article id (the daily report).
        'meta_key' => 'autoseopro_article_id',
        'orderby' => 'modified',
        'order' => 'DESC',
        'posts_per_page' => AUTOSEOPRO_DP_MAX,
        'fields' => 'ids',
        'no_found_rows' => true,
    ));
    $rows = array();
    foreach ($ids as $post_id) {
        $article_id = autoseopro_dp_article_id($post_id);
        if ($article_id === '') { continue; }
        $status = (string) get_post_status($post_id);
        $rows[] = array(
            'article_id' => $article_id,
            'post_id' => (int) $post_id,
            'status' => $status,
            'post_url' => $status === 'publish' ? (string) get_permalink($post_id) : '',
        );
    }
    return $rows;
}


/* ============================================================
 * AUTO-FIX — image alt text and structured data proposed by AutoSeoPro.ai
 * and approved in the dashboard (or applied by its safe auto mode). Signed,
 * conditional writes only; every change returns the previous value.
 * ============================================================ */
define('AUTOSEOPRO_AF_SCHEMA_TYPES', 'organization,localbusiness,product,blogposting,faqpage,breadcrumblist,service');
define('AUTOSEOPRO_AF_SIGNATURE_WINDOW', 300);
define('AUTOSEOPRO_AF_SCHEMA_MAX_BYTES', 20000);

function autoseopro_af_key() {
    $key = (string) get_option('autoseopro_autofix_key', '');
    return preg_match('/^[a-f0-9]{64}$/', $key) ? $key : '';
}

/** Store the per-site signing key delivered over the plugin-token channel. */
function autoseopro_af_store_key($key) {
    if (is_string($key) && preg_match('/^[a-f0-9]{64}$/', $key) && get_option('autoseopro_autofix_key', '') !== $key) {
        update_option('autoseopro_autofix_key', $key, false);
    }
}

function autoseopro_af_schema_types() {
    return explode(',', AUTOSEOPRO_AF_SCHEMA_TYPES);
}

/** No price, offer or rating may ever be stored or printed. */
function autoseopro_af_has_forbidden_key($value, $depth) {
    if ($depth > 8) { return true; }
    if (!is_array($value)) { return false; }
    $forbidden = array('offers', 'aggregateRating', 'review', 'reviews', 'price', 'priceRange', 'priceCurrency', 'lowPrice', 'highPrice', 'ratingValue', 'reviewCount', 'ratingCount', 'bestRating', 'worstRating', 'priceSpecification');
    foreach ($value as $key => $child) {
        if (is_string($key) && in_array($key, $forbidden, true)) { return true; }
        if (is_array($child) && autoseopro_af_has_forbidden_key($child, $depth + 1)) { return true; }
    }
    return false;
}

function autoseopro_af_valid_schema($schema) {
    if (!is_string($schema) || $schema === '' || strlen($schema) > AUTOSEOPRO_AF_SCHEMA_MAX_BYTES) { return false; }
    if (strpos($schema, '<') !== false || strpos($schema, '>') !== false) { return false; }
    $decoded = json_decode($schema, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) { return false; }
    if (!isset($decoded['@context'], $decoded['@type']) || $decoded['@context'] !== 'https://schema.org' || !is_string($decoded['@type'])) { return false; }
    // v77s: a Product record needs offers, a review or a rating, all of which are forbidden here, so a stored Product block is never printed.
    if ($decoded['@type'] === 'Product') { return false; }
    return !autoseopro_af_has_forbidden_key($decoded, 0);
}

/** Host + path of an image, without the WordPress size suffix; matches the dashboard's identity. */
function autoseopro_af_image_identity($src) {
    $parts = wp_parse_url((string) $src);
    if (!is_array($parts) || empty($parts['path'])) { return ''; }
    $host = isset($parts['host']) ? $parts['host'] : (string) wp_parse_url(home_url(), PHP_URL_HOST);
    $host = strtolower(preg_replace('/^www[.]/', '', $host));
    $path = preg_replace('/-[0-9]{2,5}x[0-9]{2,5}([.][a-zA-Z0-9]{2,5})$/', '$1', $parts['path']);
    $path = preg_replace('/-scaled([.][a-zA-Z0-9]{2,5})$/', '$1', $path);
    return $host . $path;
}

/** Claims a request nonce atomically: add_option() is a single INSERT on a unique option name, so of two concurrent copies only one succeeds. The claim is removed after the signature window by a one-off cron event. */
function autoseopro_af_claim_nonce($nonce) {
    $name = 'autoseopro_af_n_' . $nonce;
    if (!add_option($name, '1', '', 'no')) { return false; }
    wp_schedule_single_event(time() + 2 * AUTOSEOPRO_AF_SIGNATURE_WINDOW, 'autoseopro_af_nonce_expire', array($nonce));
    return true;
}
add_action('autoseopro_af_nonce_expire', function ($nonce) {
    if (is_string($nonce) && preg_match('/^[a-f0-9]{32}$/', $nonce)) { delete_option('autoseopro_af_n_' . $nonce); }
});

/** Signature, timestamp window and single-use nonce, then the capability. */

/* ============================================================
 * SIGNED REQUESTS AND WHAT THEY MAY DO (WordPress.org edition)
 * A signed request is proven to come from AutoSeoPro.ai; nobody is logged in and no user is impersonated.
 * While it runs, only content capabilities exist (public post types, media, public taxonomies).
 * ============================================================ */

function autoseopro_svc_active($set = null) {
    static $on = false;
    if ($set !== null) { $on = (bool) $set; }
    return $on;
}

/** Capabilities a signed request never has, whatever a post type or taxonomy declares: anything about users, settings, plugins, themes, core, files, networks and unfiltered HTML. */
function autoseopro_svc_is_denied_cap($cap) {
    return (bool) preg_match('/(plugin|theme|user|option|core|unfiltered|files|network|sites|dashboard|link|customize|import|export)/i', (string) $cap);
}

/** The capability names of public, REST-visible post types and taxonomies, plus upload and read. */
function autoseopro_svc_content_caps() {
    $caps = array('read' => true, 'upload_files' => true);
    foreach (get_post_types(array('show_in_rest' => true, 'public' => true), 'objects') as $type) {
        foreach ((array) $type->cap as $cap) { if (is_string($cap) && $cap !== '') { $caps[$cap] = true; } }
    }
    foreach (get_taxonomies(array('show_in_rest' => true, 'public' => true), 'objects') as $taxonomy) {
        foreach ((array) $taxonomy->cap as $cap) { if (is_string($cap) && $cap !== '') { $caps[$cap] = true; } }
    }
    foreach (array_keys($caps) as $cap) { if (autoseopro_svc_is_denied_cap($cap)) { unset($caps[$cap]); } }
    $caps['read'] = true;
    $caps['upload_files'] = true;
    return $caps;
}

function autoseopro_svc_grant($allcaps, $caps) {
    if (!autoseopro_svc_active() || !is_array($caps)) { return $allcaps; }
    $allowed = autoseopro_svc_content_caps();
    foreach ($caps as $cap) {
        if (is_string($cap) && isset($allowed[$cap])) { $allcaps[$cap] = true; }
    }
    return $allcaps;
}

function autoseopro_svc_begin() {
    if (autoseopro_svc_active()) { return; }
    autoseopro_svc_active(true);
    add_filter('user_has_cap', 'autoseopro_svc_grant', 10, 2);
}

/** The byline for new content: the administrator who connected the site (a name on the post, not a login). */
function autoseopro_svc_default_author() {
    $author = (int) get_option('autoseopro_default_author_id', 0);
    return ($author > 0 && get_userdata($author)) ? $author : 0;
}

function autoseopro_af_permission($request) {
    $key = autoseopro_af_key();
    if ($key === '') {
        return new WP_Error('autofix_key_missing', 'Auto-fix is not enabled for this connection yet.', array('status' => 409));
    }
    $timestamp = (string) $request->get_header('x-autoseopro-timestamp');
    $nonce = (string) $request->get_header('x-autoseopro-nonce');
    $signature = (string) $request->get_header('x-autoseopro-signature');
    if (!preg_match('/^[0-9]{9,12}$/', $timestamp) || !preg_match('/^[a-f0-9]{32}$/', $nonce) || !preg_match('/^[a-f0-9]{64}$/', $signature)) {
        return new WP_Error('autofix_bad_signature', 'Missing or malformed signature.', array('status' => 401));
    }
    if (abs(time() - (int) $timestamp) > AUTOSEOPRO_AF_SIGNATURE_WINDOW) {
        return new WP_Error('autofix_stale_signature', 'The request is too old.', array('status' => 401));
    }
    $expected = hash_hmac('sha256', $timestamp . '.' . $nonce . '.' . $request->get_body(), $key);
    if (!hash_equals($expected, $signature)) {
        return new WP_Error('autofix_bad_signature', 'The signature does not match.', array('status' => 401));
    }
    if (!autoseopro_af_claim_nonce($nonce)) {
        return new WP_Error('autofix_replay', 'This request was already used.', array('status' => 409));
    }
    // Authenticated as AutoSeoPro.ai only. Nobody is logged in; content work only (autoseopro_svc_*).
    autoseopro_svc_begin();
    return true;
}

function autoseopro_af_schema_storage($post_id, $is_front, $type) {
    if ($post_id > 0) { return (string) get_post_meta($post_id, 'autoseopro_af_schema_' . $type, true); }
    if ($is_front) { return (string) get_option('autoseopro_af_schema_home_' . $type, ''); }
    return '';
}

function autoseopro_af_schema_state($post_id, $is_front) {
    $state = array();
    foreach (autoseopro_af_schema_types() as $type) {
        $stored = autoseopro_af_schema_storage($post_id, $is_front, $type);
        if ($stored !== '') { $state[$type] = hash('sha256', $stored); }
    }
    return $state;
}

function autoseopro_af_resolve($request) {
    $url = esc_url_raw((string) $request->get_param('url'));
    if ($url === '') { return new WP_Error('autofix_bad_request', 'A page URL is required.', array('status' => 400)); }
    $home_parts = wp_parse_url(home_url('/'));
    $url_parts = wp_parse_url($url);
    $home_host = isset($home_parts['host']) ? strtolower(preg_replace('/^www[.]/', '', $home_parts['host'])) : '';
    $url_host = isset($url_parts['host']) ? strtolower(preg_replace('/^www[.]/', '', $url_parts['host'])) : '';
    if ($home_host === '' || $home_host !== $url_host) { return new WP_Error('autofix_other_site', 'The URL is not on this website.', array('status' => 400)); }
    $home_path = isset($home_parts['path']) ? untrailingslashit($home_parts['path']) : '';
    $url_path = isset($url_parts['path']) ? untrailingslashit($url_parts['path']) : '';
    $is_front = $url_path === $home_path;
    $post_id = $is_front ? (get_option('show_on_front') === 'page' ? (int) get_option('page_on_front') : 0) : (int) url_to_postid($url);
    $editable = $post_id > 0 ? current_user_can('edit_post', $post_id) : ($is_front && (current_user_can('manage_options') || autoseopro_svc_active()));
    return array(
        'ok' => true,
        'post_id' => $post_id,
        'post_type' => $post_id > 0 ? (string) get_post_type($post_id) : '',
        'is_front_page' => $is_front,
        'editable' => (bool) $editable,
        'html_processor' => class_exists('WP_HTML_Tag_Processor'),
        'seo_plugins' => array(
            'yoast' => defined('WPSEO_VERSION'),
            'rank_math' => class_exists('RankMath'),
            'aioseo' => defined('AIOSEO_VERSION'),
            'seopress' => defined('SEOPRESS_VERSION'),
        ),
        'schema' => autoseopro_af_schema_state($post_id, $is_front),
        'plugin_version' => AUTOSEOPRO_PLUGIN_VERSION,
        'capabilities' => autoseopro_capabilities(),
    );
}

/**
 * Alt text on the media item and on the matching <img> tags in the post body.
 * Replaced only where the current alt equals the expected one (empty when
 * fixing a missing alt; the applied alt when rolling back).
 */
function autoseopro_af_alt($request) {
    $post_id = absint($request->get_param('post_id'));
    $src = esc_url_raw((string) $request->get_param('src'));
    $alt = sanitize_text_field((string) $request->get_param('alt'));
    $expected = sanitize_text_field((string) $request->get_param('expected'));
    $remove_when_empty = (bool) $request->get_param('remove_when_empty');
    if ($src === '' || strlen($alt) > 250) { return new WP_Error('autofix_bad_request', 'An image and an alt text of at most 250 characters are required.', array('status' => 400)); }
    if ($post_id > 0 && (!get_post($post_id) || !current_user_can('edit_post', $post_id))) {
        return new WP_Error('autofix_forbidden', 'This connection may not edit that page.', array('status' => 403));
    }
    $result = array('ok' => true, 'attachment' => null, 'content' => array('changed' => 0, 'supported' => class_exists('WP_HTML_Tag_Processor')));

    $attachment_id = absint($request->get_param('attachment_id'));
    if ($attachment_id <= 0) {
        $full = preg_replace('/-[0-9]{2,5}x[0-9]{2,5}([.][a-zA-Z0-9]{2,5})([?].*)?$/', '$1', $src);
        $attachment_id = (int) attachment_url_to_postid($full);
    }
    if ($attachment_id > 0 && get_post_type($attachment_id) === 'attachment' && current_user_can('edit_post', $attachment_id)) {
        $current = (string) get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
        $changed = false;
        // 1.21.0: a timed-out earlier write may have stored this alt text already; say so instead of "nothing to change".
        $already = ($current === $alt && $alt !== $expected);
        if ($current === $expected && $current !== $alt) {
            if ($alt === '') { delete_post_meta($attachment_id, '_wp_attachment_image_alt'); }
            else { update_post_meta($attachment_id, '_wp_attachment_image_alt', $alt); }
            $changed = true;
        }
        $result['attachment'] = array('id' => $attachment_id, 'previous' => $current, 'changed' => $changed, 'unchanged' => $current === $alt, 'already' => $already);
    }

    if ($post_id > 0 && class_exists('WP_HTML_Tag_Processor')) {
        $post = get_post($post_id);
        $target = autoseopro_af_image_identity($src);
        $processor = new WP_HTML_Tag_Processor((string) $post->post_content);
        $changed = 0;
        $already_tags = 0;
        while ($target !== '' && $processor->next_tag('img')) {
            if (autoseopro_af_image_identity((string) $processor->get_attribute('src')) !== $target) { continue; }
            $tag_alt = $processor->get_attribute('alt');
            $tag_alt = is_string($tag_alt) ? $tag_alt : '';
            if ($tag_alt === $alt && $tag_alt !== $expected) { $already_tags++; continue; }
            if ($tag_alt !== $expected || $tag_alt === $alt) { continue; }
            if ($alt === '' && $remove_when_empty) { $processor->remove_attribute('alt'); }
            else { $processor->set_attribute('alt', $alt); }
            $changed++;
        }
        if ($changed > 0) {
            $updated = wp_update_post(array('ID' => $post_id, 'post_content' => wp_slash($processor->get_updated_html())), true);
            if (is_wp_error($updated)) {
                return new WP_Error('autofix_write_failed', $updated->get_error_message(), array('status' => 500));
            }
        }
        $result['content']['changed'] = $changed;
        $result['content']['already'] = $already_tags;
    }
    // 1.17.0: the page's lastmod moves so search engines read it again (a content edit above already did).
    if (!empty($result['attachment']['changed']) && $result['content']['changed'] === 0) { autoseopro_touch_lastmod($post_id); }
    // 1.21.0: page caches. The page itself always; a media item's alt text shows on every page that prints the image (theme thumbnails), so a changed item purges the site cache (at most every ten minutes).
    if (!empty($result['attachment']['changed']) || $result['content']['changed'] > 0) {
        autoseopro_cache_purge_post($post_id);
        if (!empty($result['attachment']['changed'])) { autoseopro_cache_purge_all_throttled(); }
    }
    return $result;
}

/** Store, replace or remove one schema type for a page, only over the expected current value. */
function autoseopro_af_schema($request) {
    $type = sanitize_key((string) $request->get_param('type'));
    if (!in_array($type, autoseopro_af_schema_types(), true)) { return new WP_Error('autofix_bad_request', 'Unknown schema type.', array('status' => 400)); }
    $schema = (string) $request->get_param('schema');
    if ($schema !== '' && !autoseopro_af_valid_schema($schema)) { return new WP_Error('autofix_invalid_schema', 'The structured data did not pass validation.', array('status' => 400)); }
    $post_id = absint($request->get_param('post_id'));
    $is_front = (bool) $request->get_param('is_front_page');
    if ($post_id > 0) {
        if (!get_post($post_id) || !current_user_can('edit_post', $post_id)) { return new WP_Error('autofix_forbidden', 'This connection may not edit that page.', array('status' => 403)); }
    } elseif (!$is_front || !(current_user_can('manage_options') || autoseopro_svc_active())) {
        return new WP_Error('autofix_forbidden', 'This connection may not edit the home page.', array('status' => 403));
    }
    $current = autoseopro_af_schema_storage($post_id, $is_front, $type);
    $current_sha = $current === '' ? '' : hash('sha256', $current);
    if ($current === $schema) {
        return array('ok' => true, 'unchanged' => true, 'previous' => $current, 'previous_sha256' => $current_sha, 'stored_sha256' => $current_sha);
    }
    $expected = (string) $request->get_param('expected_sha256');
    if (!hash_equals($current_sha, $expected)) {
        return new WP_Error('autofix_conflict', 'The stored structured data changed since it was read.', array('status' => 409, 'current_sha256' => $current_sha));
    }
    if ($post_id > 0) {
        if ($schema === '') { delete_post_meta($post_id, 'autoseopro_af_schema_' . $type); }
        else { update_post_meta($post_id, 'autoseopro_af_schema_' . $type, wp_slash($schema)); }
    } else {
        if ($schema === '') { delete_option('autoseopro_af_schema_home_' . $type); }
        else { update_option('autoseopro_af_schema_home_' . $type, $schema, true); }
    }
    autoseopro_touch_lastmod($post_id > 0 ? $post_id : (int) get_option('page_on_front', 0));
    // 1.21.0: the structured data is printed in the page head, so a cached copy of the page is now out of date.
    if ($post_id > 0) { autoseopro_cache_purge_post($post_id); } else { autoseopro_cache_purge_home(); }
    return array('ok' => true, 'unchanged' => false, 'previous' => $current, 'previous_sha256' => $current_sha, 'stored_sha256' => $schema === '' ? '' : hash('sha256', $schema));
}

/**
 * 1.22.1: an href written without its scheme ("example.com", "example.com/page") is read by the browser as a path under the
 * current page. The app's broken-link check proposes the https address for it, so the plugin must recognise such an href
 * in the content as that address. Plain file names ("terms.html") are real relative links and are left alone.
 */
function autoseopro_af_scheme_less($href) {
    $href = trim((string) $href);
    if ($href === '' || preg_match('/\s/', $href) || preg_match('/^[a-z][a-z0-9+.-]*:/i', $href) || preg_match('/^[\/#?.]/', $href)) { return false; }
    if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+([a-z]{2,24})(?::\d+)?(?:[\/?#].*)?$/i', $href, $match)) { return false; }
    $files = array('html', 'htm', 'php', 'asp', 'aspx', 'jsp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'css', 'js', 'json', 'xml', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif', 'zip', 'rar', 'mp3', 'mp4', 'mov', 'csv', 'md', 'rtf');
    return !in_array(strtolower($match[1]), $files, true);
}

/** Absolute, comparable form of an href in post content (relative links resolve against the home URL). */
function autoseopro_af_href_key($href) {
    $href = trim(html_entity_decode((string) $href, ENT_QUOTES));
    if ($href === '') { return ''; }
    if (strpos($href, '//') === 0) { $href = 'https:' . $href; }
    elseif (strpos($href, '/') === 0) { $href = untrailingslashit(home_url()) . $href; }
    elseif (autoseopro_af_scheme_less($href)) { $href = 'https://' . $href; }
    $parts = wp_parse_url($href);
    if (!is_array($parts) || empty($parts['host'])) { return ''; }
    $host = strtolower(preg_replace('/^www[.]/', '', $parts['host']));
    $path = isset($parts['path']) ? untrailingslashit($parts['path']) : '';
    return $host . $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
}

/**
 * 1.15.0 broken-link fix in one post's content. "apply" points every link
 * whose href is the broken one at new_href (or, with an empty new_href,
 * removes the href so the words stay as plain text) and marks it with
 * data-asp-fix; "restore" puts the old href back, only on links that still
 * carry that mark and still have the value AutoSeoPro.ai wrote.
 */
function autoseopro_af_link($request) {
    $post_id = absint($request->get_param('post_id'));
    $old = esc_url_raw((string) $request->get_param('href'), array('http', 'https'));
    $new = (string) $request->get_param('new_href');
    $new = $new === '' ? '' : esc_url_raw($new, array('http', 'https'));
    $mark = (string) $request->get_param('mark');
    $mode = (string) $request->get_param('mode');
    if ($post_id <= 0 || $old === '' || strlen($old) > 2048 || strlen($new) > 2048 || !preg_match('/^[a-f0-9]{12}$/', $mark) || !in_array($mode, array('apply', 'restore'), true)) {
        return new WP_Error('autofix_bad_request', 'A post, the broken link, a mark and a mode are required.', array('status' => 400));
    }
    if ((string) $request->get_param('new_href') !== '' && $new === '') { return new WP_Error('autofix_bad_request', 'The new link is not a web address.', array('status' => 400)); }
    if (!get_post($post_id) || !current_user_can('edit_post', $post_id)) { return new WP_Error('autofix_forbidden', 'This connection may not edit that page.', array('status' => 403)); }
    if (!class_exists('WP_HTML_Tag_Processor')) { return new WP_Error('autofix_unsupported', 'This WordPress version cannot edit links safely.', array('status' => 409)); }
    $post = get_post($post_id);
    $before = (string) $post->post_content;
    $processor = new WP_HTML_Tag_Processor($before);
    $old_key = autoseopro_af_href_key($old);
    $new_key = $new === '' ? '' : autoseopro_af_href_key($new);
    $changed = 0;
    $skipped = 0;
    $already = 0;
    while ($processor->next_tag('a')) {
        if ($mode === 'apply') {
            $href = $processor->get_attribute('href');
            // 1.21.0: a timed-out earlier write already pointed this link at the new address with this mark.
            if ($new !== '' && is_string($href) && $processor->get_attribute('data-asp-fix') === $mark && autoseopro_af_href_key($href) === $new_key) { $already++; continue; }
            if (!is_string($href) || autoseopro_af_href_key($href) !== $old_key) { continue; }
            if ($new === '') { $processor->remove_attribute('href'); } else { $processor->set_attribute('href', $new); }
            $processor->set_attribute('data-asp-fix', $mark);
            $changed++;
        } else {
            if ($processor->get_attribute('data-asp-fix') !== $mark) { continue; }
            $href = $processor->get_attribute('href');
            $current = is_string($href) ? autoseopro_af_href_key($href) : '';
            if ($current !== $new_key) { $skipped++; continue; }
            $processor->set_attribute('href', $old);
            $processor->remove_attribute('data-asp-fix');
            $changed++;
        }
    }
    if ($changed > 0) {
        $after = $processor->get_updated_html();
        $updated = wp_update_post(array('ID' => $post_id, 'post_content' => wp_slash($after)), true);
        if (is_wp_error($updated)) { return new WP_Error('autofix_write_failed', $updated->get_error_message(), array('status' => 500)); }
        autoseopro_cache_purge_post($post_id);
        return array('ok' => true, 'changed' => $changed, 'skipped' => $skipped, 'already' => $already, 'previous_sha256' => hash('sha256', $before), 'stored_sha256' => hash('sha256', $after));
    }
    return array('ok' => true, 'changed' => 0, 'skipped' => $skipped, 'already' => $already, 'previous_sha256' => hash('sha256', $before), 'stored_sha256' => hash('sha256', $before));
}

add_action('rest_api_init', function () {
    foreach (array('resolve' => 'autoseopro_af_resolve', 'alt' => 'autoseopro_af_alt', 'schema' => 'autoseopro_af_schema', 'link' => 'autoseopro_af_link') as $route => $callback) {
        register_rest_route('autoseopro/v1', '/autofix/' . $route, array(
            'methods' => 'POST',
            'permission_callback' => 'autoseopro_af_permission',
            'callback' => $callback,
        ));
    }
});

/** Print the approved structured data for this page; re-validated on every render. */
function autoseopro_af_print_schema() {
    if (!apply_filters('autoseopro_autofix_print_schema', true)) { return; }
    $blocks = array();
    $post_id = is_singular() ? (int) get_queried_object_id() : 0;
    foreach (autoseopro_af_schema_types() as $type) {
        if ($post_id > 0) { $blocks[] = (string) get_post_meta($post_id, 'autoseopro_af_schema_' . $type, true); }
        if (is_front_page() && $post_id === 0) { $blocks[] = (string) get_option('autoseopro_af_schema_home_' . $type, ''); }
    }
    foreach ($blocks as $schema) {
        if ($schema === '' || !autoseopro_af_valid_schema($schema)) { continue; }
        wp_print_inline_script_tag($schema, array('type' => 'application/ld+json', 'class' => 'autoseopro-schema'));
    }
}
add_action('wp_head', 'autoseopro_af_print_schema', 21);


/* ============================================================
 * METADATA FOR PAGES, PRODUCTS AND PRODUCT CATEGORIES (1.14.0) —
 * signed, approved writes only; every write returns the previous value.
 * ============================================================ */
function autoseopro_md_seo_plugin() {
    if (defined('WPSEO_VERSION')) { return 'yoast'; }
    if (class_exists('RankMath')) { return 'rank_math'; }
    if (defined('AIOSEO_VERSION')) { return 'aioseo'; }
    if (defined('SEOPRESS_VERSION')) { return 'seopress'; }
    return 'core';
}

function autoseopro_md_post_types() {
    return array('page', 'product', 'post');
}

function autoseopro_md_taxonomies() {
    return array('product_cat', 'category', 'post_tag');
}

function autoseopro_md_table_exists($name) {
    global $wpdb;
    $table = $wpdb->prefix . $name;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check for another plugin's table; no WordPress API exists for it.
    return (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
}

/** The page, product or product category a public URL shows on this site. */
function autoseopro_md_target_for_url($url) {
    $home_parts = wp_parse_url(home_url('/'));
    $url_parts = wp_parse_url((string) $url);
    $home_host = isset($home_parts['host']) ? strtolower(preg_replace('/^www[.]/', '', $home_parts['host'])) : '';
    $url_host = isset($url_parts['host']) ? strtolower(preg_replace('/^www[.]/', '', $url_parts['host'])) : '';
    if ($home_host === '' || $home_host !== $url_host) { return new WP_Error('autofix_other_site', 'The URL is not on this website.', array('status' => 400)); }
    $home_path = isset($home_parts['path']) ? untrailingslashit($home_parts['path']) : '';
    $url_path = isset($url_parts['path']) ? untrailingslashit($url_parts['path']) : '';
    // 1.21.0: /page/N/ is a later page of an archive; page 1 is the archive itself.
    $paged = 0;
    if (preg_match('#/page/([0-9]+)$#', $url_path, $paged_match)) {
        $paged = (int) $paged_match[1];
        $url_path = substr($url_path, 0, -strlen($paged_match[0]));
    }
    if ($url_path === $home_path) {
        if ($paged > 1) { return new WP_Error('metadata_paginated_unsupported', 'Only the first page of an archive has its own title and description.', array('status' => 409)); }
        $front = get_option('show_on_front') === 'page' ? (int) get_option('page_on_front') : 0;
        if ($front <= 0) { return new WP_Error('metadata_not_found', 'The home page shows the latest posts; it has no page to write.', array('status' => 404)); }
        return array('kind' => 'post', 'type' => 'page', 'id' => $front, 'is_front' => true);
    }
    $post_id = $paged > 0 ? 0 : (int) url_to_postid((string) $url);
    if ($post_id > 0) {
        $type = (string) get_post_type($post_id);
        return array('kind' => 'post', 'type' => $type, 'id' => $post_id, 'is_front' => false);
    }
    $segments = array_values(array_filter(explode('/', $url_path), 'strlen'));
    $slug = $segments ? sanitize_title(rawurldecode((string) end($segments))) : '';
    foreach (autoseopro_md_taxonomies() as $taxonomy) {
        if ($slug === '' || !taxonomy_exists($taxonomy)) { continue; }
        $term = get_term_by('slug', $slug, $taxonomy);
        if (!$term || is_wp_error($term)) { continue; }
        $link = get_term_link($term);
        if (is_wp_error($link)) { continue; }
        $link_path = untrailingslashit((string) wp_parse_url($link, PHP_URL_PATH));
        if ($link_path === $url_path) {
            if ($paged > 1) { return new WP_Error('metadata_paginated_unsupported', 'Only the first page of an archive has its own title and description.', array('status' => 409)); }
            return array('kind' => 'term', 'type' => $taxonomy, 'id' => (int) $term->term_id, 'is_front' => false);
        }
    }
    return new WP_Error('metadata_not_found', 'No page, product or product category matches this URL.', array('status' => 404));
}

function autoseopro_md_editable($target) {
    if ($target['kind'] === 'term') { return current_user_can('edit_term', $target['id']) || current_user_can('manage_product_terms'); }
    return current_user_can('edit_post', $target['id']);
}

/** Keys for one field: title or description. */
function autoseopro_md_post_key($plugin, $field) {
    $keys = array(
        'yoast' => array('title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc'),
        'rank_math' => array('title' => 'rank_math_title', 'description' => 'rank_math_description'),
        'aioseo' => array('title' => '_aioseo_title', 'description' => '_aioseo_description'),
        'seopress' => array('title' => '_seopress_titles_title', 'description' => '_seopress_titles_desc'),
        'core' => array('title' => 'autoseopro_md_title', 'description' => 'autoseopro_md_description'),
    );
    return $keys[$plugin][$field];
}

function autoseopro_md_supported($plugin, $target) {
    if ($target['kind'] === 'term' && $plugin === 'aioseo') { return autoseopro_md_table_exists('aioseo_terms'); }
    return true;
}

function autoseopro_md_read_field($plugin, $target, $field) {
    global $wpdb;
    $id = (int) $target['id'];
    if ($target['kind'] === 'term') {
        if ($plugin === 'yoast') {
            $all = get_option('wpseo_taxonomy_meta', array());
            $row = is_array($all) && isset($all[$target['type']][$id]) && is_array($all[$target['type']][$id]) ? $all[$target['type']][$id] : array();
            $key = $field === 'title' ? 'wpseo_title' : 'wpseo_desc';
            return isset($row[$key]) ? (string) $row[$key] : '';
        }
        if ($plugin === 'aioseo') {
            // The column is one of two fixed words, never a request value.
            if ($field === 'title') {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- AIOSEO keeps these fields in its own table, which has no WordPress API; the value is read live so the write precondition compares the real current text.
                return (string) $wpdb->get_var($wpdb->prepare("SELECT title FROM {$wpdb->prefix}aioseo_terms WHERE term_id = %d", $id));
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- AIOSEO keeps these fields in its own table, which has no WordPress API; the value is read live so the write precondition compares the real current text.
            return (string) $wpdb->get_var($wpdb->prepare("SELECT description FROM {$wpdb->prefix}aioseo_terms WHERE term_id = %d", $id));
        }
        return (string) get_term_meta($id, autoseopro_md_post_key($plugin, $field), true);
    }
    if ($plugin === 'aioseo' && autoseopro_md_table_exists('aioseo_posts')) {
        // The column is one of two fixed words, never a request value.
        if ($field === 'title') {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- AIOSEO keeps these fields in its own table, which has no WordPress API; the value is read live so the write precondition compares the real current text.
            $value = $wpdb->get_var($wpdb->prepare("SELECT title FROM {$wpdb->prefix}aioseo_posts WHERE post_id = %d", $id));
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- AIOSEO keeps these fields in its own table, which has no WordPress API; the value is read live so the write precondition compares the real current text.
            $value = $wpdb->get_var($wpdb->prepare("SELECT description FROM {$wpdb->prefix}aioseo_posts WHERE post_id = %d", $id));
        }
        if ($value !== null) { return (string) $value; }
    }
    return (string) get_post_meta($id, autoseopro_md_post_key($plugin, $field), true);
}

function autoseopro_md_write_field($plugin, $target, $field, $value) {
    global $wpdb;
    $id = (int) $target['id'];
    if ($target['kind'] === 'term') {
        if ($plugin === 'yoast') {
            $all = get_option('wpseo_taxonomy_meta', array());
            if (!is_array($all)) { $all = array(); }
            if (!isset($all[$target['type']]) || !is_array($all[$target['type']])) { $all[$target['type']] = array(); }
            if (!isset($all[$target['type']][$id]) || !is_array($all[$target['type']][$id])) { $all[$target['type']][$id] = array(); }
            $key = $field === 'title' ? 'wpseo_title' : 'wpseo_desc';
            if ($value === '') { unset($all[$target['type']][$id][$key]); } else { $all[$target['type']][$id][$key] = $value; }
            update_option('wpseo_taxonomy_meta', $all);
            return;
        }
        if ($plugin === 'aioseo') {
            $column = $field === 'title' ? 'title' : 'description';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- AIOSEO keeps these fields in its own table, which has no WordPress API; written only for a page or term it owns, with the column limited to title or description.
            $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}aioseo_terms WHERE term_id = %d", $id));
            if ($exists) { $wpdb->update($wpdb->prefix . 'aioseo_terms', array($column => $value === '' ? null : $value, 'updated' => current_time('mysql', true)), array('term_id' => $id)); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- AIOSEO keeps these fields in its own table, which has no WordPress API; written only for a page or term it owns, with the column limited to title or description.
            else { $wpdb->insert($wpdb->prefix . 'aioseo_terms', array('term_id' => $id, $column => $value === '' ? null : $value, 'created' => current_time('mysql', true), 'updated' => current_time('mysql', true))); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- AIOSEO keeps these fields in its own table, which has no WordPress API; written only for a page or term it owns, with the column limited to title or description.
            return;
        }
        if ($value === '') { delete_term_meta($id, autoseopro_md_post_key($plugin, $field)); } else { update_term_meta($id, autoseopro_md_post_key($plugin, $field), $value); }
        return;
    }
    if ($value === '') { delete_post_meta($id, autoseopro_md_post_key($plugin, $field)); } else { update_post_meta($id, autoseopro_md_post_key($plugin, $field), wp_slash($value)); }
    if ($plugin === 'aioseo' && autoseopro_md_table_exists('aioseo_posts')) {
        $column = $field === 'title' ? 'title' : 'description';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- AIOSEO keeps these fields in its own table, which has no WordPress API; written only for a page or term it owns, with the column limited to title or description.
        $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}aioseo_posts WHERE post_id = %d", $id));
        if ($exists) { $wpdb->update($wpdb->prefix . 'aioseo_posts', array($column => $value === '' ? null : $value, 'updated' => current_time('mysql', true)), array('post_id' => $id)); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- AIOSEO keeps these fields in its own table, which has no WordPress API; written only for a page or term it owns, with the column limited to title or description.
        else { $wpdb->insert($wpdb->prefix . 'aioseo_posts', array('post_id' => $id, $column => $value === '' ? null : $value, 'created' => current_time('mysql', true), 'updated' => current_time('mysql', true))); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- AIOSEO keeps these fields in its own table, which has no WordPress API; written only for a page or term it owns, with the column limited to title or description.
    }
}

/** SEO plugins cache what they print (Yoast indexables): refresh the object the usual way. */
function autoseopro_md_refresh($target) {
    if ($target['kind'] === 'term') {
        clean_term_cache((int) $target['id'], $target['type']);
        $term = get_term((int) $target['id'], $target['type']);
        if ($term && !is_wp_error($term)) { wp_update_term((int) $target['id'], $target['type'], array()); }
        return;
    }
    clean_post_cache((int) $target['id']);
    if (autoseopro_md_seo_plugin() === 'yoast') { wp_update_post(array('ID' => (int) $target['id'])); }
}

function autoseopro_md_target_from_request($request) {
    $kind = (string) $request->get_param('kind');
    $type = sanitize_key((string) $request->get_param('type'));
    $id = absint($request->get_param('id'));
    if ($id <= 0) { return new WP_Error('autofix_bad_request', 'A target is required.', array('status' => 400)); }
    if ($kind === 'post' && in_array($type, autoseopro_md_post_types(), true) && get_post_type($id) === $type) { return array('kind' => 'post', 'type' => $type, 'id' => $id, 'is_front' => false); }
    if ($kind === 'term' && in_array($type, autoseopro_md_taxonomies(), true) && term_exists($id, $type)) { return array('kind' => 'term', 'type' => $type, 'id' => $id, 'is_front' => false); }
    return new WP_Error('metadata_not_found', 'That page, product or product category does not exist.', array('status' => 404));
}

function autoseopro_md_resolve($request) {
    $url = esc_url_raw((string) $request->get_param('url'));
    if ($url === '') { return new WP_Error('autofix_bad_request', 'A page URL is required.', array('status' => 400)); }
    $target = autoseopro_md_target_for_url($url);
    if (is_wp_error($target)) { return $target; }
    $plugin = autoseopro_md_seo_plugin();
    $writable_type = $target['kind'] === 'term' ? in_array($target['type'], autoseopro_md_taxonomies(), true) : in_array($target['type'], autoseopro_md_post_types(), true);
    $supported = $writable_type && autoseopro_md_supported($plugin, $target);
    return array(
        'ok' => true,
        'kind' => $target['kind'],
        'type' => $target['type'],
        'id' => (int) $target['id'],
        'is_front_page' => (bool) $target['is_front'],
        'editable' => (bool) autoseopro_md_editable($target),
        'supported' => (bool) $supported,
        'seo_plugin' => $plugin,
        'title_tag' => (bool) current_theme_supports('title-tag'),
        'title' => $supported ? autoseopro_md_read_field($plugin, $target, 'title') : '',
        'description' => $supported ? autoseopro_md_read_field($plugin, $target, 'description') : '',
        'plugin_version' => AUTOSEOPRO_PLUGIN_VERSION,
        'capabilities' => autoseopro_capabilities(),
    );
}

/** Title and/or description, each only over its expected current stored value. */
function autoseopro_md_write($request) {
    $target = autoseopro_md_target_from_request($request);
    if (is_wp_error($target)) { return $target; }
    if (!autoseopro_md_editable($target)) { return new WP_Error('autofix_forbidden', 'This connection may not edit that page.', array('status' => 403)); }
    $plugin = autoseopro_md_seo_plugin();
    if (!autoseopro_md_supported($plugin, $target)) { return new WP_Error('metadata_unsupported', 'The active SEO plugin cannot store metadata for this page type.', array('status' => 409)); }
    $fields = array();
    foreach (array('title' => 250, 'description' => 500) as $field => $max) {
        $value = $request->get_param($field);
        if ($value === null) { continue; }
        $value = sanitize_text_field((string) $value);
        if (strlen($value) > $max) { return new WP_Error('autofix_bad_request', 'The text is too long.', array('status' => 400)); }
        $fields[$field] = $value;
    }
    if (!$fields) { return new WP_Error('autofix_bad_request', 'Nothing to write.', array('status' => 400)); }
    $previous = array();
    $already = array();
    foreach ($fields as $field => $value) {
        $current = autoseopro_md_read_field($plugin, $target, $field);
        $expected = sanitize_text_field((string) $request->get_param('expected_' . $field));
        if ($current !== $expected) {
            // 1.21.0: the same write sent again after a timeout finds its own value stored: that is a success, not a conflict.
            if ($current === $value) { $previous[$field] = $expected; $already[$field] = true; continue; }
            return new WP_Error('autofix_conflict', 'The stored ' . $field . ' changed since it was read.', array('status' => 409));
        }
        $previous[$field] = $current;
    }
    foreach ($fields as $field => $value) {
        if (!empty($already[$field])) { continue; }
        if ($previous[$field] !== $value) { autoseopro_md_write_field($plugin, $target, $field, $value); }
    }
    autoseopro_md_refresh($target);
    // 1.21.0: the page cache of this post or archive, so visitors get the new text.
    if ($target['kind'] === 'term') { autoseopro_cache_purge_term((int) $target['id'], (string) $target['type']); }
    else { autoseopro_cache_purge_post((int) $target['id']); }
    // 1.17.0: the page's lastmod moves so search engines read it again (terms: the sitemap cache is cleared).
    autoseopro_touch_lastmod($target['kind'] === 'post' ? (int) $target['id'] : 0);
    $stored = array();
    foreach ($fields as $field => $value) { $stored[$field] = autoseopro_md_read_field($plugin, $target, $field); }
    return array('ok' => true, 'seo_plugin' => $plugin, 'previous' => $previous, 'stored' => $stored, 'already' => array_keys($already));
}

add_action('rest_api_init', function () {
    foreach (array('meta-resolve' => 'autoseopro_md_resolve', 'meta-write' => 'autoseopro_md_write') as $route => $callback) {
        register_rest_route('autoseopro/v1', '/autofix/' . $route, array(
            'methods' => 'POST',
            'permission_callback' => 'autoseopro_af_permission',
            'callback' => $callback,
        ));
    }
});

/** No SEO plugin: print the approved title and description stored by AutoSeoPro.ai for this page, product or category. */
function autoseopro_md_current_object() {
    if (is_front_page() && get_option('show_on_front') === 'page') { return array('kind' => 'post', 'id' => (int) get_option('page_on_front')); }
    if (is_singular(autoseopro_md_post_types())) { return array('kind' => 'post', 'id' => (int) get_queried_object_id()); }
    // A later page of an archive has no title or description of its own.
    if (is_paged()) { return null; }
    foreach (autoseopro_md_taxonomies() as $taxonomy) {
        if (!taxonomy_exists($taxonomy)) { continue; }
        $on_archive = $taxonomy === 'category' ? is_category() : ($taxonomy === 'post_tag' ? is_tag() : is_tax($taxonomy));
        if ($on_archive) { return array('kind' => 'term', 'id' => (int) get_queried_object_id()); }
    }
    return null;
}

function autoseopro_md_own_value($field) {
    if (autoseopro_md_seo_plugin() !== 'core') { return ''; }
    $object = autoseopro_md_current_object();
    if (!$object || $object['id'] <= 0) { return ''; }
    $key = autoseopro_md_post_key('core', $field);
    return $object['kind'] === 'term' ? (string) get_term_meta($object['id'], $key, true) : (string) get_post_meta($object['id'], $key, true);
}

add_filter('pre_get_document_title', function ($title) {
    $own = autoseopro_md_own_value('title');
    return $own !== '' ? $own : $title;
}, 20);

add_action('wp_head', function () {
    $own = autoseopro_md_own_value('description');
    if ($own === '') { return; }
    echo "\n" . '<meta name="description" content="' . esc_attr($own) . '" />' . "\n";
}, 1);


/* ============================================================
 * ADDITIVE CONTENT BLOCK FOR PAGES, PRODUCTS AND CATEGORIES (1.23.0) —
 * signed, approved writes only; one marked block, nothing else is touched.
 * ============================================================ */
function autoseopro_cb_post_types() {
    return array('page', 'product', 'post');
}

function autoseopro_cb_taxonomies() {
    return array('product_cat', 'category');
}

function autoseopro_cb_mark($value) {
    $mark = strtolower((string) $value);
    return preg_match('/^[a-f0-9-]{8,64}$/', $mark) ? $mark : '';
}

function autoseopro_cb_open($mark) { return '<!-- autoseopro-refresh:' . $mark . ' -->'; }
function autoseopro_cb_close($mark) { return '<!-- /autoseopro-refresh:' . $mark . ' -->'; }

/** The inner html of this refresh's block, or null when the content has none. */
function autoseopro_cb_find($content, $mark) {
    $open = autoseopro_cb_open($mark);
    $close = autoseopro_cb_close($mark);
    $start = strpos($content, $open);
    if ($start === false) { return null; }
    $end = strpos($content, $close, $start + strlen($open));
    if ($end === false) { return null; }
    return array('start' => $start, 'end' => $end + strlen($close), 'inner' => substr($content, $start + strlen($open), $end - $start - strlen($open)));
}

/**
 * Pure content change. $mode "apply": add the block, or replace this refresh's block only while its inner html still hashes to $expected_sha.
 * $mode "remove": take the block out, only while it still hashes to $expected_sha. Returns status ok | already | conflict and the new content.
 */
function autoseopro_cb_change($content, $mark, $mode, $html, $expected_sha) {
    $found = autoseopro_cb_find($content, $mark);
    if ($mode === 'remove') {
        if ($found === null) { return array('status' => 'already', 'content' => $content); }
        if (hash('sha256', $found['inner']) !== $expected_sha) { return array('status' => 'conflict', 'content' => $content); }
        $before = rtrim(substr($content, 0, $found['start']));
        $after = ltrim(substr($content, $found['end']));
        return array('status' => 'ok', 'content' => $before . ($before !== '' && $after !== '' ? "\n\n" : '') . $after);
    }
    $block = autoseopro_cb_open($mark) . "\n" . $html . "\n" . autoseopro_cb_close($mark);
    if ($found === null) {
        $base = rtrim($content);
        return array('status' => 'ok', 'content' => $base . ($base !== '' ? "\n\n" : '') . $block);
    }
    if ($found['inner'] === "\n" . $html . "\n") { return array('status' => 'already', 'content' => $content); }
    if (hash('sha256', $found['inner']) !== $expected_sha) { return array('status' => 'conflict', 'content' => $content); }
    return array('status' => 'ok', 'content' => substr($content, 0, $found['start']) . $block . substr($content, $found['end']));
}

function autoseopro_cb_builder($post_id) {
    if (get_post_meta($post_id, '_elementor_data', true)) { return 'elementor'; }
    $content = (string) get_post_field('post_content', $post_id);
    if (strpos($content, '[vc_row') !== false) { return 'wpbakery'; }
    if (strpos($content, '[et_pb_section') !== false) { return 'divi'; }
    if (strpos($content, '<!-- wp:') !== false) { return 'blocks'; }
    return 'classic';
}

function autoseopro_cb_read($target) {
    if ($target['kind'] === 'term') {
        $term = get_term((int) $target['id'], $target['type']);
        return ($term && !is_wp_error($term)) ? (string) $term->description : '';
    }
    return (string) get_post_field('post_content', (int) $target['id']);
}

function autoseopro_cb_target_from_request($request) {
    $kind = (string) $request->get_param('kind');
    $type = sanitize_key((string) $request->get_param('type'));
    $id = absint($request->get_param('id'));
    if ($id <= 0) { return new WP_Error('autofix_bad_request', 'A target is required.', array('status' => 400)); }
    if ($kind === 'post' && in_array($type, autoseopro_cb_post_types(), true) && get_post_type($id) === $type) { return array('kind' => 'post', 'type' => $type, 'id' => $id); }
    if ($kind === 'term' && in_array($type, autoseopro_cb_taxonomies(), true) && term_exists($id, $type)) { return array('kind' => 'term', 'type' => $type, 'id' => $id); }
    return new WP_Error('metadata_not_found', 'That page, product or category does not exist.', array('status' => 404));
}

function autoseopro_cb_resolve($request) {
    $url = esc_url_raw((string) $request->get_param('url'));
    if ($url === '') { return new WP_Error('autofix_bad_request', 'A page URL is required.', array('status' => 400)); }
    $target = autoseopro_md_target_for_url($url);
    if (is_wp_error($target)) { return $target; }
    $supported = $target['kind'] === 'term' ? in_array($target['type'], autoseopro_cb_taxonomies(), true) : in_array($target['type'], autoseopro_cb_post_types(), true);
    $builder = $target['kind'] === 'post' ? autoseopro_cb_builder((int) $target['id']) : 'terms';
    if ($builder === 'elementor') { $supported = false; }
    $mark = autoseopro_cb_mark($request->get_param('mark'));
    $found = ($supported && $mark !== '') ? autoseopro_cb_find(autoseopro_cb_read($target), $mark) : null;
    return array(
        'ok' => true,
        'kind' => $target['kind'],
        'type' => $target['type'],
        'id' => (int) $target['id'],
        'editable' => (bool) autoseopro_md_editable($target),
        'supported' => (bool) $supported,
        'builder' => $builder,
        'block_sha256' => $found === null ? '' : hash('sha256', $found['inner']),
        'plugin_version' => AUTOSEOPRO_PLUGIN_VERSION,
    );
}

function autoseopro_cb_write($request) {
    $target = autoseopro_cb_target_from_request($request);
    if (is_wp_error($target)) { return $target; }
    if (!autoseopro_md_editable($target)) { return new WP_Error('autofix_forbidden', 'This connection may not edit that page.', array('status' => 403)); }
    if ($target['kind'] === 'post' && autoseopro_cb_builder((int) $target['id']) === 'elementor') { return new WP_Error('metadata_unsupported', 'This page is built with Elementor.', array('status' => 409)); }
    $mark = autoseopro_cb_mark($request->get_param('mark'));
    if ($mark === '') { return new WP_Error('autofix_bad_request', 'A refresh mark is required.', array('status' => 400)); }
    $mode = (string) $request->get_param('mode') === 'remove' ? 'remove' : 'apply';
    $expected = strtolower(preg_replace('/[^a-f0-9]/i', '', (string) $request->get_param('expected_block_sha256')));
    $html = '';
    if ($mode === 'apply') {
        $html = trim(wp_kses_post((string) $request->get_param('html')));
        if ($html === '') { return new WP_Error('autofix_bad_request', 'Nothing to write.', array('status' => 400)); }
        if (strlen($html) > 40000) { return new WP_Error('autofix_bad_request', 'The text is too long.', array('status' => 400)); }
    }
    $content = autoseopro_cb_read($target);
    $before = autoseopro_cb_find($content, $mark);
    $change = autoseopro_cb_change($content, $mark, $mode, $html, $expected);
    if ($change['status'] === 'conflict') { return new WP_Error('autofix_conflict', 'The block changed since it was written.', array('status' => 409)); }
    if ($change['status'] === 'ok') {
        if ($target['kind'] === 'term') {
            $done = wp_update_term((int) $target['id'], $target['type'], array('description' => $change['content']));
        } else {
            $done = wp_update_post(array('ID' => (int) $target['id'], 'post_content' => wp_slash($change['content'])), true);
        }
        if (is_wp_error($done) || !$done) { return new WP_Error('autofix_write_failed', 'WordPress did not save the change.', array('status' => 500)); }
        if ($target['kind'] === 'term') { autoseopro_cache_purge_term((int) $target['id'], (string) $target['type']); }
        else { autoseopro_cache_purge_post((int) $target['id']); }
        autoseopro_touch_lastmod($target['kind'] === 'post' ? (int) $target['id'] : 0);
    }
    $after = autoseopro_cb_find(autoseopro_cb_read($target), $mark);
    return array(
        'ok' => true,
        'mode' => $mode,
        'already' => $change['status'] === 'already',
        'previous_block_sha256' => $before === null ? '' : hash('sha256', $before['inner']),
        'block_sha256' => $after === null ? '' : hash('sha256', $after['inner']),
    );
}

add_action('rest_api_init', function () {
    foreach (array('body-resolve' => 'autoseopro_cb_resolve', 'body-write' => 'autoseopro_cb_write') as $route => $callback) {
        register_rest_route('autoseopro/v1', '/autofix/' . $route, array(
            'methods' => 'POST',
            'permission_callback' => 'autoseopro_af_permission',
            'callback' => $callback,
        ));
    }
});


/* ---------- 1.23.8 language versions: hreflang + language switcher ---------- */

/** Keeps the language fields of a pulled article as post meta (only well-formed values). */
function autoseopro_lv_save_meta($post_id, $article) {
    $group = isset($article['language_group']) && is_string($article['language_group']) ? sanitize_text_field($article['language_group']) : '';
    $lang = isset($article['language']) && is_string($article['language']) ? strtolower(trim($article['language'])) : '';
    if ($group === '' || strlen($group) > 100 || !preg_match('/^[a-z]{2}$/', $lang)) { return; }
    update_post_meta($post_id, 'autoseopro_lang', $lang);
    update_post_meta($post_id, 'autoseopro_lang_group', $group);
    $source = isset($article['source_language']) && is_string($article['source_language']) ? strtolower(trim($article['source_language'])) : '';
    if (preg_match('/^[a-z]{2}$/', $source)) { update_post_meta($post_id, 'autoseopro_lang_source', $source); }
}

/** True when another plugin manages the site's languages. */
function autoseopro_lv_other_owner() {
    return defined('ICL_SITEPRESS_VERSION') || function_exists('pll_the_languages') || defined('TRP_PLUGIN_VERSION');
}

/** Native names for the language switcher; an unknown code is shown in capitals. */
function autoseopro_lv_label($code) {
    $names = array(
        'en' => 'English', 'de' => 'Deutsch', 'fr' => 'Fran' . chr(195) . chr(167) . 'ais', 'es' => 'Espa' . chr(195) . chr(177) . 'ol', 'it' => 'Italiano', 'pt' => 'Portugu' . chr(195) . chr(170) . 's',
        'nl' => 'Nederlands', 'pl' => 'Polski', 'sv' => 'Svenska', 'no' => 'Norsk', 'da' => 'Dansk', 'fi' => 'Suomi', 'cs' => 'Cestina', 'sk' => 'Slovencina', 'hu' => 'Magyar',
        'ro' => 'Romana', 'bg' => 'Bulgarian', 'el' => 'Greek', 'hr' => 'Hrvatski', 'sl' => 'Slovenscina', 'lt' => 'Lietuviu', 'lv' => 'Latviesu', 'et' => 'Eesti', 'ga' => 'Gaeilge',
        'mt' => 'Malti', 'is' => 'Islenska', 'tr' => 'Turkce', 'ru' => 'Russian', 'uk' => 'Ukrainian', 'ar' => 'Arabic', 'ur' => 'Urdu', 'hi' => 'Hindi',
    );
    return isset($names[$code]) ? $names[$code] : strtoupper((string) $code);
}

/**
 * The published versions of the article this post belongs to: array of array('lang' => 'en', 'url' => '...', 'id' => 1),
 * the original first. Empty when the post has no other published version.
 */
function autoseopro_lv_versions($post_id) {
    static $cache = array();
    $post_id = (int) $post_id;
    if (isset($cache[$post_id])) { return $cache[$post_id]; }
    $cache[$post_id] = array();
    $group = get_post_meta($post_id, 'autoseopro_lang_group', true);
    if (!is_string($group) || $group === '') { $group = get_post_meta($post_id, 'autoseopro_article_id', true); }
    if (!is_string($group) || $group === '') { return $cache[$post_id]; }
    $ids = get_posts(array(
        'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 40, 'fields' => 'ids', 'no_found_rows' => true,
        'meta_query' => array('relation' => 'OR', array('key' => 'autoseopro_lang_group', 'value' => $group), array('key' => 'autoseopro_article_id', 'value' => $group)), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one small lookup per article page, limited to 40 posts
    ));
    $original = null;
    $translations = array();
    $source_language = '';
    foreach ((array) $ids as $id) {
        $lang = get_post_meta($id, 'autoseopro_lang', true);
        $link = get_permalink($id);
        if (!is_string($link) || $link === '') { continue; }
        if (is_string($lang) && preg_match('/^[a-z]{2}$/', $lang) && get_post_meta($id, 'autoseopro_lang_group', true) === $group) {
            $translations[$lang] = array('lang' => $lang, 'url' => $link, 'id' => (int) $id);
            $declared = get_post_meta($id, 'autoseopro_lang_source', true);
            if ($source_language === '' && is_string($declared) && preg_match('/^[a-z]{2}$/', $declared)) { $source_language = $declared; }
        } elseif (get_post_meta($id, 'autoseopro_article_id', true) === $group) {
            $original = array('lang' => '', 'url' => $link, 'id' => (int) $id);
        }
    }
    if ($original === null || !$translations) { return $cache[$post_id]; }
    $original['lang'] = $source_language !== '' ? $source_language : strtolower((string) strtok((string) get_locale(), '_-'));
    unset($translations[$original['lang']]);
    if (!$translations) { return $cache[$post_id]; }
    ksort($translations);
    $cache[$post_id] = array_merge(array($original), array_values($translations));
    return $cache[$post_id];
}

function autoseopro_lv_head() {
    if (!is_singular('post') || autoseopro_lv_other_owner()) { return; }
    $versions = autoseopro_lv_versions(get_queried_object_id());
    if (count($versions) < 2) { return; }
    foreach ($versions as $version) {
        echo '<link rel="alternate" hreflang="' . esc_attr($version['lang']) . '" href="' . esc_url($version['url']) . '" />' . "\n";
    }
    echo '<link rel="alternate" hreflang="x-default" href="' . esc_url($versions[0]['url']) . '" />' . "\n";
}
add_action('wp_head', 'autoseopro_lv_head', 4);

function autoseopro_lv_switcher($content) {
    if (!is_singular('post') || !in_the_loop() || !is_main_query() || autoseopro_lv_other_owner()) { return $content; }
    $current = get_the_ID();
    $versions = autoseopro_lv_versions($current);
    if (count($versions) < 2) { return $content; }
    $items = array();
    foreach ($versions as $version) {
        $label = esc_html(autoseopro_lv_label($version['lang']));
        if ((int) $version['id'] === (int) $current) { $items[] = '<span lang="' . esc_attr($version['lang']) . '" aria-current="true">' . $label . '</span>'; }
        else { $items[] = '<a href="' . esc_url($version['url']) . '" hreflang="' . esc_attr($version['lang']) . '" lang="' . esc_attr($version['lang']) . '">' . $label . '</a>'; }
    }
    $nav = '<nav class="autoseopro-languages" aria-label="' . esc_attr__('Languages', 'autoseopro') . '"><small>' . esc_html__('Read this article in:', 'autoseopro') . ' ' . implode(' &middot; ', $items) . '</small></nav>';
    return $nav . $content;
}
add_filter('the_content', 'autoseopro_lv_switcher', 12);


/* ============================================================
 * AI CRAWLER VISITS — counts requests from AI and search crawlers (by
 * User-Agent) and visits referred by AI assistants, per day x source x path.
 * No IP address, no user-agent string and no query string is stored.
 * ============================================================ */
define('AUTOSEOPRO_AI_VISITS_URL', 'https://autoseopro.ai/api/plugin/ai-visits');
define('AUTOSEOPRO_AIV_DB_VERSION', '1');
define('AUTOSEOPRO_AIV_MAX_PATHS_PER_DAY', 500);
// 1.20.1: the unauthenticated referral endpoint has a small budget of its own, so it can never use up the crawler budget; watched article paths are exempt from both.
define('AUTOSEOPRO_AIV_MAX_REF_PATHS_PER_DAY', 100);
define('AUTOSEOPRO_AIV_RETENTION_DAYS', 90);
define('AUTOSEOPRO_AIV_PAGE_DAYS', 28);
define('AUTOSEOPRO_AIV_PAGES_PER_DAY', 20);
// 1.20.0: per-crawler page rows in the daily push: the last 3 days (busiest first) plus the watched article paths.
define('AUTOSEOPRO_AIV_BOT_DAYS', 3);
define('AUTOSEOPRO_AIV_BOT_ROWS', 1500);
define('AUTOSEOPRO_AIV_WATCH_DAYS', 31);
define('AUTOSEOPRO_AIV_WATCH_MAX', 50);
define('AUTOSEOPRO_AIV_WATCH_ROWS', 1500);
define('AUTOSEOPRO_AIV_MAX_BODY', 450000);

/** array(source id, case-insensitive User-Agent token); first match wins. */
function autoseopro_aiv_crawlers() {
    return array(array('chatgpt-user', 'ChatGPT-User'), array('oai-searchbot', 'OAI-SearchBot'), array('gptbot', 'GPTBot'), array('claude-user', 'Claude-User'), array('claude-searchbot', 'Claude-SearchBot'), array('claudebot', 'ClaudeBot'), array('perplexity-user', 'Perplexity-User'), array('perplexitybot', 'PerplexityBot'), array('googlebot', 'Googlebot'), array('bingbot', 'bingbot'), array('applebot', 'Applebot'), array('ccbot', 'CCBot'), array('bytespider', 'Bytespider'), array('amazonbot', 'Amazonbot'), array('meta-externalagent', 'meta-externalagent'));
}

/** Referrer host => assistant id (parent domains match subdomains). */
function autoseopro_aiv_assistant_hosts() {
    return array('chatgpt.com' => 'chatgpt', 'chat.openai.com' => 'chatgpt', 'perplexity.ai' => 'perplexity', 'gemini.google.com' => 'gemini', 'copilot.microsoft.com' => 'copilot', 'claude.ai' => 'claude');
}

function autoseopro_aiv_enabled() {
    return get_option('autoseopro_ai_visits_enabled', '0') === '1';
}

function autoseopro_aiv_table() {
    global $wpdb;
    return $wpdb->prefix . 'autoseopro_ai_visits';
}

function autoseopro_aiv_ready() {
    return get_option('autoseopro_aiv_db_version', '') === AUTOSEOPRO_AIV_DB_VERSION;
}

/** Create/upgrade the aggregate table. Retries at most once a day on failure. */
function autoseopro_aiv_install() {
    global $wpdb;
    if (get_transient('autoseopro_aiv_install_backoff')) { return; }
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = autoseopro_aiv_table();
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $table (
  day date NOT NULL,
  source varchar(32) NOT NULL,
  path_hash char(32) NOT NULL,
  path varchar(255) NOT NULL,
  hits int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,source,path_hash)
) $charset;");
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check on the plugin's own table, run once after dbDelta.
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
        update_option('autoseopro_aiv_db_version', AUTOSEOPRO_AIV_DB_VERSION);
    } else {
        set_transient('autoseopro_aiv_install_backoff', 1, DAY_IN_SECONDS);
    }
}
register_activation_hook(__FILE__, 'autoseopro_aiv_install');
// Plugin updates do not fire the activation hook: install on first admin load.
add_action('admin_init', function () {
    if (!autoseopro_aiv_ready()) { autoseopro_aiv_install(); }
});

function autoseopro_aiv_classify_ua($ua) {
    if (!is_string($ua) || $ua === '') { return ''; }
    $ua = substr($ua, 0, 512);
    foreach (autoseopro_aiv_crawlers() as $crawler) {
        if (stripos($ua, $crawler[1]) !== false) { return $crawler[0]; }
    }
    return '';
}

/** A URL path safe to store and send: printable ASCII, no query, bounded. */
function autoseopro_aiv_clean_path($path) {
    $path = (string) $path;
    $path = preg_replace_callback('/[^!-~]/', function ($m) { return rawurlencode($m[0]); }, $path);
    $path = str_replace(array(chr(92), '?', '#'), array('%5C', '%3F', '%23'), (string) $path);
    $path = '/' . ltrim($path, '/');
    return substr($path, 0, 255);
}

/** 1.20.1: is this path one of the article paths AutoSeoPro.ai asked to watch (at most 50)? */
function autoseopro_aiv_is_watched($path) {
    static $hashes = null;
    if ($hashes === null) {
        $hashes = array();
        $watch = get_option('autoseopro_aiv_watch', array());
        if (is_array($watch)) {
            foreach (array_slice($watch, 0, AUTOSEOPRO_AIV_WATCH_MAX) as $watch_path) {
                if (is_string($watch_path)) { $hashes[md5(autoseopro_aiv_clean_path($watch_path))] = true; }
            }
        }
    }
    return isset($hashes[md5((string) $path)]);
}

function autoseopro_aiv_record($source, $path) {
    global $wpdb;
    if (!autoseopro_aiv_ready() || !preg_match('/^[a-z0-9:-]{1,32}$/', $source)) { return; }
    $day = gmdate('Y-m-d');
    // Bound distinct rows per day: past the budget, new paths fold into one row. Crawler hits and AI-assistant referrals (an open endpoint
    // anyone can post to) have SEPARATE budgets; a watched article path never folds into "(other)".
    $is_ref = strpos($source, 'ref:') === 0;
    $key = $is_ref ? 'r' : 'n';
    $max = $is_ref ? AUTOSEOPRO_AIV_MAX_REF_PATHS_PER_DAY : AUTOSEOPRO_AIV_MAX_PATHS_PER_DAY;
    $budget = get_option('autoseopro_aiv_path_budget', array());
    if (!is_array($budget) || !isset($budget['day'], $budget['n']) || $budget['day'] !== $day) {
        $budget = array('day' => $day, 'n' => 0, 'r' => 0);
    }
    $watched = autoseopro_aiv_is_watched($path);
    if (!$watched && (int) (isset($budget[$key]) ? $budget[$key] : 0) >= $max) { $path = '(other)'; }
    $suppress = $wpdb->suppress_errors(true);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own aggregate table; a counter that changes on every crawler hit, so a cache would only be stale.
    $result = $wpdb->query($wpdb->prepare(
        "INSERT INTO {$wpdb->prefix}autoseopro_ai_visits (day, source, path_hash, path, hits) VALUES (%s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE hits = hits + 1",
        $day, $source, md5($path), $path
    ));
    $wpdb->suppress_errors($suppress);
    // MySQL reports 1 affected row for an insert, 2 for an update.
    if ($result === 1 && $path !== '(other)' && !$watched) {
        $budget[$key] = (int) (isset($budget[$key]) ? $budget[$key] : 0) + 1;
        update_option('autoseopro_aiv_path_budget', $budget, true);
    }
}

/** Crawler hits: front-end requests only; ordinary visitors cost one loop. */
function autoseopro_aiv_track_crawler() {
    if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('WP_CLI') && WP_CLI) || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)) { return; }
    if (isset($GLOBALS['pagenow']) && $GLOBALS['pagenow'] === 'wp-login.php') { return; }
    $source = autoseopro_aiv_classify_ua(isset($_SERVER['HTTP_USER_AGENT']) ? (string) sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '');
    if ($source === '' || !autoseopro_aiv_enabled()) { return; }
    $uri = isset($_SERVER['REQUEST_URI']) ? (string) esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
    $path = (string) wp_parse_url($uri, PHP_URL_PATH);
    $rest_prefix = '/' . trim(rest_get_url_prefix(), '/') . '/';
    if (strpos($path . '/', $rest_prefix) !== false) { return; }
    autoseopro_aiv_record($source, autoseopro_aiv_clean_path($path));
}
add_action('init', 'autoseopro_aiv_track_crawler', 1);

/**
 * AI-assistant referrals. Counted in the browser so pages served from a
 * full-page cache are included; crawlers do not run scripts. Sends nothing
 * unless the referrer (or utm_source) is an AI assistant, once per session.
 */
add_action('wp_enqueue_scripts', function () {
    if (!autoseopro_aiv_enabled() || !autoseopro_aiv_ready() || is_admin()) { return; }
    $endpoint = esc_url_raw(rest_url('autoseopro/v1/ai-referral'));
    $js = "(function(){try{var m=" . wp_json_encode(autoseopro_aiv_assistant_hosts()) . ",e=" . wp_json_encode($endpoint) . ";"
        . "function f(x){x=String(x||'').toLowerCase();for(var k in m){if(x===k||x.slice(-k.length-1)==='.'+k)return m[k];}return '';}"
        . "var h='',s='';try{h=document.referrer?new URL(document.referrer).hostname:'';}catch(_){}"
        . "if(h===location.hostname)return;s=f(h);"
        . "if(!s){try{s=f(new URLSearchParams(location.search).get('utm_source'));}catch(_){}}"
        . "if(!s||!navigator.sendBeacon||sessionStorage.getItem('rk_aiv'))return;sessionStorage.setItem('rk_aiv','1');"
        . "navigator.sendBeacon(e,new URLSearchParams({s:s,p:location.pathname}));}catch(_){}})();";
    wp_register_script('autoseopro-ai-referral', false, array(), AUTOSEOPRO_PLUGIN_VERSION, true);
    wp_enqueue_script('autoseopro-ai-referral');
    wp_add_inline_script('autoseopro-ai-referral', $js);
}, 99);

function autoseopro_aiv_referral_endpoint($request) {
    $done = new WP_REST_Response(null, 204);
    if (!autoseopro_aiv_enabled() || !autoseopro_aiv_ready()) { return $done; }
    // Browsers send Origin on a beacon POST; refuse other sites' pages.
    $origin = isset($_SERVER['HTTP_ORIGIN']) ? (string) esc_url_raw(wp_unslash($_SERVER['HTTP_ORIGIN'])) : '';
    if ($origin !== '' && strtolower((string) wp_parse_url($origin, PHP_URL_HOST)) !== strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST))) { return $done; }
    if (autoseopro_aiv_classify_ua(isset($_SERVER['HTTP_USER_AGENT']) ? (string) sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '') !== '') { return $done; }
    $source = (string) $request->get_param('s');
    if (!in_array($source, array_values(autoseopro_aiv_assistant_hosts()), true)) { return $done; }
    autoseopro_aiv_record('ref:' . $source, autoseopro_aiv_clean_path(substr((string) $request->get_param('p'), 0, 1024)));
    return $done;
}
add_action('rest_api_init', function () {
    register_rest_route('autoseopro/v1', '/ai-referral', array(
        'methods' => 'POST',
        // Public on purpose: an anonymous visitor's browser sends this counter beacon. It stores no personal data, is limited to this site's own origin and a daily cap, and ignores crawlers.
        'permission_callback' => '__return_true',
        'callback' => 'autoseopro_aiv_referral_endpoint',
    ));
});

/* Daily: prune to 90 days, then push the aggregates to AutoSeoPro.ai. */
add_action('init', function () {
    if (!wp_next_scheduled('autoseopro_ai_visits_sync_hook')) {
        wp_schedule_event(time() + 900, 'daily', 'autoseopro_ai_visits_sync_hook');
    }
});
register_deactivation_hook(__FILE__, function () {
    $timestamp = wp_next_scheduled('autoseopro_ai_visits_sync_hook');
    if ($timestamp) { wp_unschedule_event($timestamp, 'autoseopro_ai_visits_sync_hook'); }
});
add_action('autoseopro_ai_visits_sync_hook', 'autoseopro_aiv_sync');

/** Build the per-day payload from the table (counts: 90 days, pages: 28). */
function autoseopro_aiv_collect_days() {
    global $wpdb;
    $since = gmdate('Y-m-d', time() - (AUTOSEOPRO_AIV_RETENTION_DAYS - 1) * DAY_IN_SECONDS);
    $page_since = gmdate('Y-m-d', time() - (AUTOSEOPRO_AIV_PAGE_DAYS - 1) * DAY_IN_SECONDS);
    $days = array();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the daily report needs the live totals of the plugin's own table.
    $totals = $wpdb->get_results($wpdb->prepare("SELECT day, source, SUM(hits) AS hits FROM {$wpdb->prefix}autoseopro_ai_visits WHERE day >= %s GROUP BY day, source", $since), ARRAY_A);
    foreach ((array) $totals as $row) {
        $day = (string) $row['day'];
        if (!isset($days[$day])) { $days[$day] = array('date' => $day, 'crawlers' => new stdClass(), 'referrals' => new stdClass(), 'pages' => array()); }
        $source = (string) $row['source'];
        if (strpos($source, 'ref:') === 0) { $days[$day]['referrals']->{substr($source, 4)} = (int) $row['hits']; }
        else { $days[$day]['crawlers']->{$source} = (int) $row['hits']; }
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the daily report needs the live totals of the plugin's own table.
    $pages = $wpdb->get_results($wpdb->prepare(
        "SELECT day, path, SUM(hits) AS hits FROM {$wpdb->prefix}autoseopro_ai_visits WHERE day >= %s AND source NOT LIKE %s AND path <> %s GROUP BY day, path_hash, path ORDER BY day ASC, hits DESC",
        $page_since, $wpdb->esc_like('ref:') . '%', '(other)'
    ), ARRAY_A);
    foreach ((array) $pages as $row) {
        $day = (string) $row['day'];
        if (!isset($days[$day]) || count($days[$day]['pages']) >= AUTOSEOPRO_AIV_PAGES_PER_DAY) { continue; }
        $days[$day]['pages'][] = array('path' => autoseopro_aiv_clean_path($row['path']), 'hits' => (int) $row['hits']);
    }
    return array_values($days);
}

/**
 * 1.20.0: rows [date, crawler id, hits, path] for the daily push: how many requests each crawler made for each page on the last few days,
 * busiest first, plus every day (31) of the watched article paths. Counts only: no IP address, no user agent, no query string.
 */
function autoseopro_aiv_collect_bot_pages() {
    global $wpdb;
    $rows = array();
    $seen = array();
    $since = gmdate('Y-m-d', time() - (AUTOSEOPRO_AIV_BOT_DAYS - 1) * DAY_IN_SECONDS);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the daily report needs the live totals of the plugin's own table.
    $top = $wpdb->get_results($wpdb->prepare(
        "SELECT day, source, path, SUM(hits) AS hits FROM {$wpdb->prefix}autoseopro_ai_visits WHERE day >= %s AND source NOT LIKE %s AND path <> %s GROUP BY day, source, path_hash, path ORDER BY hits DESC LIMIT %d",
        $since, $wpdb->esc_like('ref:') . '%', '(other)', AUTOSEOPRO_AIV_BOT_ROWS
    ), ARRAY_A);
    $watch = get_option('autoseopro_aiv_watch', array());
    $watched = array();
    if (is_array($watch) && !empty($watch)) {
        $hashes = array();
        foreach (array_slice($watch, 0, AUTOSEOPRO_AIV_WATCH_MAX) as $watch_path) {
            if (is_string($watch_path)) { $hashes[] = md5(autoseopro_aiv_clean_path($watch_path)); }
        }
        if (!empty($hashes)) {
            $marks = implode(',', array_fill(0, count($hashes), '%s'));
            $args = array_merge(array(gmdate('Y-m-d', time() - (AUTOSEOPRO_AIV_WATCH_DAYS - 1) * DAY_IN_SECONDS), $wpdb->esc_like('ref:') . '%'), $hashes, array(AUTOSEOPRO_AIV_WATCH_ROWS));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the plugin's own table; one placeholder per value in $args (the count is built above).
            $watched = $wpdb->get_results($wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only a list of %s placeholders, one per hash.
                "SELECT day, source, path, SUM(hits) AS hits FROM {$wpdb->prefix}autoseopro_ai_visits WHERE day >= %s AND source NOT LIKE %s AND path_hash IN ($marks) GROUP BY day, source, path_hash, path ORDER BY day DESC LIMIT %d",
                $args
            ), ARRAY_A);
        }
    }
    foreach (array_merge((array) $watched, (array) $top) as $row) {
        $key = $row['day'] . '|' . $row['source'] . '|' . $row['path'];
        if (isset($seen[$key])) { continue; }
        $seen[$key] = true;
        $rows[] = array((string) $row['day'], (string) $row['source'], (int) $row['hits'], autoseopro_aiv_clean_path($row['path']));
    }
    return $rows;
}

/** 1.20.0: remember the article paths AutoSeoPro.ai asked to watch (its answer to the push). */
function autoseopro_aiv_remember_watch($response) {
    $decoded = json_decode((string) wp_remote_retrieve_body($response), true);
    if (!is_array($decoded) || !isset($decoded['watch']) || !is_array($decoded['watch'])) { return; }
    $watch = array();
    foreach ($decoded['watch'] as $watch_path) {
        if (is_string($watch_path) && $watch_path !== '' && $watch_path[0] === '/' && count($watch) < AUTOSEOPRO_AIV_WATCH_MAX) { $watch[] = autoseopro_aiv_clean_path($watch_path); }
    }
    update_option('autoseopro_aiv_watch', $watch, false);
}

function autoseopro_aiv_sync() {
    global $wpdb;
    // Background auto-updates never load wp-admin: install from the cron run too.
    if (!autoseopro_aiv_ready()) { autoseopro_aiv_install(); }
    if (!autoseopro_aiv_ready()) { return; }
    $suppress = $wpdb->suppress_errors(true);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- retention clean-up of the plugin's own table.
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}autoseopro_ai_visits WHERE day < %s", gmdate('Y-m-d', time() - AUTOSEOPRO_AIV_RETENTION_DAYS * DAY_IN_SECONDS)));
    $days = autoseopro_aiv_enabled() ? autoseopro_aiv_collect_days() : array();
    $wpdb->suppress_errors($suppress);
    $site_id = (string) get_option('autoseopro_site_id', '');
    $token = (string) get_option('autoseopro_plugin_token', '');
    if (!autoseopro_aiv_enabled() || $site_id === '' || $token === '') { return; }
    $suppress = $wpdb->suppress_errors(true);
    $bot_pages = autoseopro_aiv_collect_bot_pages();
    $wpdb->suppress_errors($suppress);
    $payload = array(
        'site_id' => $site_id,
        'site_url' => get_site_url(),
        'plugin_token' => $token,
        'plugin_version' => AUTOSEOPRO_PLUGIN_VERSION,
        'days' => $days,
        'bot_pages' => $bot_pages,
    );
    $body = wp_json_encode($payload);
    // Too large for AutoSeoPro.ai's limit: keep the front of the page rows (the watched article paths come first, then the busiest) and drop
    // the tail until the body fits, instead of dropping every row. The daily totals always go.
    $guard = 0;
    while ((!is_string($body) || strlen($body) > AUTOSEOPRO_AIV_MAX_BODY) && !empty($payload['bot_pages']) && $guard < 16) {
        $ratio = is_string($body) ? (AUTOSEOPRO_AIV_MAX_BODY / strlen($body)) : 0.5;
        $keep = (int) floor(count($payload['bot_pages']) * min(0.85, $ratio * 0.9));
        $payload['bot_pages'] = array_slice($payload['bot_pages'], 0, max(0, $keep));
        $body = wp_json_encode($payload);
        $guard++;
    }
    if (!is_string($body)) {
        $payload['bot_pages'] = array();
        $body = wp_json_encode($payload);
    }
    $response = wp_remote_post(AUTOSEOPRO_AI_VISITS_URL, array(
        'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
        'body' => $body,
        'timeout' => 15,
        'redirection' => 0,
        'limit_response_size' => 32768,
        'sslverify' => true,
    ));
    if (!is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) === 200) {
        update_option('autoseopro_aiv_last_sync', time(), false);
        autoseopro_aiv_remember_watch($response);
    }
}

/** Settings-screen section: on/off switch, what is measured, last 7 days. */
function autoseopro_aiv_settings_section() {
    global $wpdb;
    if (!current_user_can('manage_options')) { return; }
    if (isset($_POST['autoseopro_aiv_save'])) {
        check_admin_referer('autoseopro_aiv_settings');
        update_option('autoseopro_ai_visits_enabled', isset($_POST['autoseopro_ai_visits_enabled']) ? '1' : '0');
        echo '<div class="updated"><p>' . esc_html__('Settings saved.', 'autoseopro') . '</p></div>';
    }
    $enabled = autoseopro_aiv_enabled();
    $rows = array();
    if (autoseopro_aiv_ready()) {
        $suppress = $wpdb->suppress_errors(true);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the settings screen shows the live totals of the plugin's own table.
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT source, SUM(hits) AS hits FROM {$wpdb->prefix}autoseopro_ai_visits WHERE day >= %s GROUP BY source ORDER BY hits DESC", gmdate('Y-m-d', time() - 6 * DAY_IN_SECONDS)), ARRAY_A);
        $wpdb->suppress_errors($suppress);
    }
    $last_sync = (int) get_option('autoseopro_aiv_last_sync', 0);
    ?>
    <h2><?php echo esc_html__('AI crawler visits', 'autoseopro'); ?></h2>
    <form method="POST">
        <?php wp_nonce_field('autoseopro_aiv_settings'); ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="autoseopro_ai_visits_enabled"><?php echo esc_html__('Measure AI crawler visits', 'autoseopro'); ?></label></th>
                <td>
                    <input type="checkbox" id="autoseopro_ai_visits_enabled" name="autoseopro_ai_visits_enabled" <?php checked($enabled); ?>>
                    <p class="description"><?php echo esc_html__('Counts visits from AI and search crawlers (by user agent) and visitors referred by AI assistants, per day, crawler and page, and sends those counts to AutoSeoPro.ai. No IP address, user-agent string or personal data is stored or sent. Crawler requests answered by a full-page cache or CDN never reach WordPress and are not counted.', 'autoseopro'); ?></p>
                </td>
            </tr>
        </table>
        <?php submit_button(__('Save', 'autoseopro'), 'secondary', 'autoseopro_aiv_save', false); ?>
    </form>
    <?php if (!empty($rows)): ?>
        <p><strong><?php echo esc_html__('Last 7 days', 'autoseopro'); ?>:</strong>
        <?php foreach ($rows as $row): ?>
            <?php echo esc_html($row['source'] . ' ' . (int) $row['hits']); ?> &middot;
        <?php endforeach; ?>
        </p>
    <?php endif; ?>
    <p class="description"><?php echo $last_sync > 0 ? esc_html(sprintf(/* translators: 1: service name, 2: date and time in UTC. */ __('Last sent to %1$s: %2$s UTC.', 'autoseopro'), AUTOSEOPRO_PLUGIN_AUTHOR, gmdate('Y-m-d H:i', $last_sync))) : esc_html(sprintf(/* translators: %s: service name. */ __('Not sent to %s yet (sent once a day).', 'autoseopro'), AUTOSEOPRO_PLUGIN_AUTHOR)); ?></p>
    <?php
}

/* ---------- settings carried over from the former edition (runs once) ---------- */

function autoseopro_migrate_from_former_edition() {
    global $wpdb;
    if (get_option('autoseopro_migrated_names', '') !== '') { return; }
    $rows = (array) $wpdb->get_results("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'rankora\_%' OR option_name = 'rankora-seo-settings'"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one-time copy of the former edition's own names; no user input
    foreach ($rows as $row) {
        $old = (string) $row->option_name;
        if (substr($old, -11) === '_db_version') { continue; } // the data tables are made (and filled from the former edition's) by this edition, so their "installed" markers are not copied
        $new = $old === 'rankora-seo-settings' ? 'autoseopro-settings' : 'autoseopro_' . substr($old, 8);
        if (get_option($new, null) === null) { add_option($new, get_option($old)); }
    }
    $wpdb->query("UPDATE {$wpdb->postmeta} SET meta_key = CONCAT('autoseopro_', SUBSTRING(meta_key, 9)) WHERE meta_key LIKE 'rankora\_%'"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one-time copy of the former edition's own names; no user input
    $wpdb->query("UPDATE {$wpdb->usermeta} SET meta_key = CONCAT('autoseopro_', SUBSTRING(meta_key, 9)) WHERE meta_key LIKE 'rankora\_%'"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one-time copy of the former edition's own names; no user input
    update_option('autoseopro_migrated_names', gmdate('c'), false);
}
add_action('plugins_loaded', 'autoseopro_migrate_from_former_edition', 1);

/* ---------- data tables carried over from the former edition (copied in small batches, never deleted from) ---------- */

/** New table (without the site prefix) => former table, installer, columns, sort key. */
function autoseopro_former_tables() {
    return array(
        'autoseopro_404'       => array('rankora_404', 'autoseopro_fx_install', 'path_hash, path, hits, last_seen, ref_host', 'path_hash'),
        'autoseopro_vitals'    => array('rankora_vitals', 'autoseopro_fx_install', 'day, device, metric, bucket, n', 'day, device, metric, bucket'),
        'autoseopro_ai_visits' => array('rankora_ai_visits', 'autoseopro_aiv_install', 'day, source, path_hash, path, hits', 'day, source, path_hash'),
        'autoseopro_leads'     => array('rankora_leads', 'autoseopro_os_install', 'day, source, channel, path_hash, path, ref_host, n', 'day, source, channel, path_hash, ref_host'),
    );
}

function autoseopro_table_exists($table) {
    global $wpdb;
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check on the plugin's own tables.
}

function autoseopro_migrate_tables_from_former_edition() {
    global $wpdb;
    $state = get_option('autoseopro_migrated_tables', array());
    if (!is_array($state)) { $state = array(); }
    $budget = 20; // batches of 2000 rows per request, so a large table is finished over a few requests
    $changed = false;
    foreach (autoseopro_former_tables() as $suffix => $spec) {
        if (isset($state[$suffix]) && $state[$suffix] === 'done') { continue; }
        $old = esc_sql($wpdb->prefix . $spec[0]);
        $new = esc_sql($wpdb->prefix . $suffix);
        if (!autoseopro_table_exists($old)) { $state[$suffix] = 'done'; $changed = true; continue; }
        if (!autoseopro_table_exists($new) && function_exists($spec[1])) { call_user_func($spec[1]); }
        if (!autoseopro_table_exists($new)) { continue; } // not created yet: try again on a later request
        $columns = esc_sql($spec[2]);
        $order = esc_sql($spec[3]);
        $offset = isset($state[$suffix]) ? (int) $state[$suffix] : 0;
        if ($offset === 0 && $wpdb->get_var('SELECT 1 FROM ' . $new . ' LIMIT 1') !== null) { $state[$suffix] = 'done'; $changed = true; continue; } // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names are the site prefix plus fixed names; no user input
        $total = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . $old); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names are the site prefix plus fixed names; no user input
        $failed = false;
        while ($offset < $total && $budget > 0) {
            $copied = $wpdb->query('INSERT IGNORE INTO ' . $new . ' (' . $columns . ') SELECT ' . $columns . ' FROM ' . $old . ' ORDER BY ' . $order . ' LIMIT 2000 OFFSET ' . (int) $offset); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names and columns are fixed; the offset is an integer
            $budget--;
            if ($copied === false) { $failed = true; break; }
            $offset += 2000;
        }
        $state[$suffix] = ($failed || $offset >= $total) ? 'done' : $offset;
        $changed = true;
        if ($budget <= 0) { break; }
    }
    if ($changed) { update_option('autoseopro_migrated_tables', $state, false); }
}
add_action('init', 'autoseopro_migrate_tables_from_former_edition', 99);

}
