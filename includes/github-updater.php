<?php
if (!defined('ABSPATH')) exit;

/**
 * Lightweight GitHub One-Click Plugin Updater for SunPlex Studio.
 * Checks releases / main branch on GitHub and integrates with WordPress Plugins page.
 */
class SP_GitHub_Updater {
    private $repo = 'rayhanvision-a11y/Dooplay-theme-auto-post';
    private $slug = 'SunPlex-Smart-Slider';
    private $plugin_file;
    private $cache_key = 'sp_github_update_info';

    public function __construct($main_plugin_file) {
        $this->plugin_file = plugin_basename($main_plugin_file);
        add_filter('pre_set_site_transient_update_plugins', array($this, 'check_for_update'));
        add_filter('plugins_api', array($this, 'plugin_info'), 20, 3);
        add_filter('upgrader_source_selection', array($this, 'fix_extracted_folder'), 10, 4);
        add_action('upgrader_process_complete', array($this, 'purge_cache'), 10, 2);
        add_filter('plugin_action_links_' . $this->plugin_file, array($this, 'add_check_update_link'));
        add_action('admin_init', array($this, 'handle_manual_check'));
    }

    public function add_check_update_link($links) {
        $url = wp_nonce_url(admin_url('plugins.php?sp_check_update=1'), 'sp_check_update_nonce');
        $links[] = '<a href="' . esc_url($url) . '">Check for Updates</a>';
        return $links;
    }

    public function handle_manual_check() {
        if (!empty($_GET['sp_check_update']) && current_user_can('update_plugins') && check_admin_referer('sp_check_update_nonce')) {
            delete_transient($this->cache_key);
            delete_site_transient('update_plugins');
            wp_safe_redirect(admin_url('plugins.php'));
            exit;
        }
        if (!empty($_GET['force-check'])) {
            delete_transient($this->cache_key);
        }
    }

    private function get_local_version() {
        if (!function_exists('get_plugin_data')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $data = get_plugin_data(SP_SLIDERS_PATH . 'sunplex-premium-sliders.php', false, false);
        return !empty($data['Version']) ? $data['Version'] : '1.0.1';
    }

    private function get_remote_info() {
        $cached = get_transient($this->cache_key);
        if (is_array($cached) && !empty($cached['version'])) {
            return $cached;
        }

        $headers = array(
            'User-Agent' => 'WordPress/' . get_bloginfo('version') . '; ' . home_url(),
            'Accept'     => 'application/vnd.github.v3+json',
        );

        // 1. Try latest GitHub Release first
        $rel_url = 'https://api.github.com/repos/' . $this->repo . '/releases/latest';
        $resp = wp_remote_get($rel_url, array('timeout' => 10, 'headers' => $headers));
        if (!is_wp_error($resp) && wp_remote_retrieve_response_code($resp) === 200) {
            $body = json_decode(wp_remote_retrieve_body($resp), true);
            if (!empty($body['tag_name'])) {
                $info = array(
                    'version'     => ltrim($body['tag_name'], 'vV'),
                    'package'     => !empty($body['zipball_url']) ? $body['zipball_url'] : 'https://github.com/' . $this->repo . '/archive/refs/heads/main.zip',
                    'url'         => !empty($body['html_url']) ? $body['html_url'] : 'https://github.com/' . $this->repo,
                    'changelog'   => !empty($body['body']) ? wp_kses_post($body['body']) : 'Latest GitHub release.',
                );
                set_transient($this->cache_key, $info, 6 * HOUR_IN_SECONDS);
                return $info;
            }
        }

        // 2. Fallback: parse Version header from main branch
        $raw_url = 'https://raw.githubusercontent.com/' . $this->repo . '/main/sunplex-premium-sliders.php';
        $raw_resp = wp_remote_get($raw_url, array('timeout' => 10, 'headers' => $headers));
        if (!is_wp_error($raw_resp) && wp_remote_retrieve_response_code($raw_resp) === 200) {
            $head = substr(wp_remote_retrieve_body($raw_resp), 0, 2048);
            if (preg_match('/^\s*\*\s*Version:\s*([0-9]+\.[0-9]+(?:\.[0-9]+)*)/mi', $head, $m)) {
                $info = array(
                    'version'   => trim($m[1]),
                    'package'   => 'https://github.com/' . $this->repo . '/archive/refs/heads/main.zip',
                    'url'       => 'https://github.com/' . $this->repo,
                    'changelog' => 'Latest update from GitHub main branch.',
                );
                set_transient($this->cache_key, $info, 6 * HOUR_IN_SECONDS);
                return $info;
            }
        }

        return false;
    }

    public function check_for_update($transient) {
        if (empty($transient->checked)) {
            return $transient;
        }

        $remote = $this->get_remote_info();
        if (!$remote || empty($remote['version'])) {
            return $transient;
        }

        $local_version = $this->get_local_version();
        if (version_compare($remote['version'], $local_version, '>')) {
            $obj = new stdClass();
            $obj->slug        = $this->slug;
            $obj->plugin      = $this->plugin_file;
            $obj->new_version = $remote['version'];
            $obj->url         = $remote['url'];
            $obj->package     = $remote['package'];
            $transient->response[$this->plugin_file] = $obj;
        }

        return $transient;
    }

    public function plugin_info($result, $action, $args) {
        if ($action !== 'plugin_information' || empty($args->slug) || $args->slug !== $this->slug) {
            return $result;
        }

        $remote = $this->get_remote_info();
        if (!$remote) {
            return $result;
        }

        $info = new stdClass();
        $info->name          = 'SunPlex Studio - Auto Importer & Premium Sliders';
        $info->slug          = $this->slug;
        $info->version       = $remote['version'];
        $info->author        = '<a href="https://github.com/rayhanvision-a11y">SunPlex Developer</a>';
        $info->homepage      = $remote['url'];
        $info->download_link = $remote['package'];
        $info->sections      = array(
            'description' => 'Automated Content Importer, Premium Sliders, Live Search, JW Player 8, and XUI.ONE Sync for SunPlex.',
            'changelog'   => nl2br(esc_html($remote['changelog'])),
        );
        return $info;
    }

    public function fix_extracted_folder($source, $remote_source, $upgrader, $hook_extra) {
        global $wp_filesystem;
        if (empty($hook_extra['plugin']) || $hook_extra['plugin'] !== $this->plugin_file) {
            return $source;
        }
        $corrected = trailingslashit($remote_source) . $this->slug . '/';
        if ($wp_filesystem && $source !== $corrected && $wp_filesystem->move($source, $corrected)) {
            return $corrected;
        }
        return $source;
    }

    public function purge_cache($upgrader, $options) {
        if (!empty($options['action']) && $options['action'] === 'update' && !empty($options['type']) && $options['type'] === 'plugin') {
            delete_transient($this->cache_key);
        }
    }
}

new SP_GitHub_Updater(SP_SLIDERS_PATH . 'sunplex-premium-sliders.php');
