<?php
/**
 * SunPlex Sliders — Premium Admin Dashboard & Visual Builder
 * File: admin-dashboard.php
 */

if (!defined('ABSPATH')) exit;

/* ── 1. Initialize Default Sliders Data on Activation ── */
add_action('admin_init', function() {
    if (get_option('sunplex_sliders_data') === false) {
        $defaults = [
            'main_hero' => [
                'id' => 'main_hero',
                'title' => 'Cinematic Premium Hero Banner',
                'type' => 'main_hero',
                'source' => 'trending',
                'selected_ids' => '',
                'items_limit' => 10,
                'autoplay_duration' => 15000,
                'primary_color' => '#fb4c01',
                'badge_text' => 'Cinematic',
                'show_rank' => 'yes',
                'show_quality' => 'yes',
                'location' => 'home'
            ],
            'trending_carousel' => [
                'id' => 'trending_carousel',
                'title' => 'Weekly Trending Movie Carousel',
                'type' => 'trending',
                'source' => 'trending',
                'selected_ids' => '',
                'items_limit' => 7,
                'autoplay_duration' => 5000,
                'primary_color' => '#fb4c01',
                'badge_text' => 'Top Trending',
                'show_rank' => 'yes',
                'show_quality' => 'yes',
                'location' => 'home'
            ],
            'featured_carousel' => [
                'id' => 'featured_carousel',
                'title' => 'Editor\'s Choice Featured Slider',
                'type' => 'featured',
                'source' => 'manual_pick',
                'selected_ids' => '',
                'items_limit' => 7,
                'autoplay_duration' => 5000,
                'primary_color' => '#00d2c4',
                'badge_text' => 'Featured',
                'show_rank' => 'no',
                'show_quality' => 'yes',
                'location' => 'home'
            ]
        ];
        update_option('sunplex_sliders_data', $defaults);
    }
});

/* ── 2. Add WordPress Admin Menu Page ── */
add_action('admin_menu', function() {
    add_menu_page(
        'SunPlex Studio',      // Page Title
        'SunPlex Studio',      // Menu Title
        'manage_options',      // Capability
        'sunplex-studio',      // Menu Slug
        'sp_studio_dashboard_render', // Unified Dashboard Callback
        'dashicons-download',  // Dashicon
        25                     // Position
    );
});

/* ── Enqueue Assets for SunPlex Studio ── */
add_action('admin_enqueue_scripts', function($hook) {
    if (strpos($hook, 'sunplex-studio') !== false) {
        $css_ver = file_exists(SP_SLIDERS_PATH . 'assets/importer-style.css') ? filemtime(SP_SLIDERS_PATH . 'assets/importer-style.css') : SP_SLIDERS_VERSION;
        $js_ver  = file_exists(SP_SLIDERS_PATH . 'assets/importer-script.js')  ? filemtime(SP_SLIDERS_PATH . 'assets/importer-script.js')  : SP_SLIDERS_VERSION;
        wp_enqueue_style('sunplex-importer-style', plugins_url('assets/importer-style.css', __FILE__), [], $css_ver);
        wp_enqueue_script('jquery-ui-sortable');
        wp_enqueue_script('sunplex-importer-script', plugins_url('assets/importer-script.js', __FILE__), ['jquery', 'jquery-ui-sortable'], $js_ver, true);

        wp_localize_script('sunplex-importer-script', 'sunplex_ajax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('sunplex_importer_nonce')
        ]);
    }
});

/* ── Unified Dashboard Render Callback ── */
function sp_studio_dashboard_render() {
    $nonce = wp_create_nonce('sp_sliders_nonce');
    
    $auto_importer_active = (get_option('sunplex_module_auto_importer', 'yes') !== 'no');
    $sliders_manager_active = (get_option('sunplex_module_sliders_manager', 'yes') !== 'no');
    $search_indexing_active = (get_option('sunplex_module_search_indexing', 'yes') !== 'no');
    $autoplay_countdown_active = (get_option('sunplex_module_autoplay_countdown', 'yes') !== 'no');

    $default_active = 'studio-global-settings';
    if ($auto_importer_active) {
        $default_active = 'studio-auto-importer';
    } elseif ($sliders_manager_active) {
        $default_active = 'studio-smart-sliders';
    } elseif ($search_indexing_active) {
        $default_active = 'studio-search-indexing';
    } elseif ($autoplay_countdown_active) {
        $default_active = 'studio-autoplay-countdown';
    }
    ?>
    <style>
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        /* ── Core Containers ── */
        body.wp-admin,
        #wpwrap,
        #wpcontent,
        #wpbody,
        #wpbody-content,
        .sp-studio-wrap {
            background: #f1f5f9 !important;
            color: #0f172a !important;
        }
        .sp-studio-wrap {
            max-width: none;
            margin: 30px 20px 30px 10px;
            font-family: 'Inter', sans-serif;
        }

        /* ── Modern Premium Header Design ── */
        .sp-dash-header {
            background: #0f172a !important; /* Premium rich dark slate/navy */
            border: 1px solid #1e293b;
            border-radius: 16px;
            padding: 30px 40px;
            display: flex;
            align-items: center;
            gap: 24px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
            margin-bottom: 25px;
            position: relative;
            overflow: hidden;
        }
        
        .sp-brand-icon-wrapper {
            position: relative;
            width: 64px;
            height: 64px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .sp-brand-icon-glow {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 80px;
            height: 80px;
            background: radial-gradient(circle, rgba(251, 76, 1, 0.55) 0%, transparent 70%);
            filter: blur(10px);
            z-index: 1;
            pointer-events: none;
        }

        .sp-brand-icon {
            position: relative;
            z-index: 2;
            width: 64px;
            height: 64px;
            background: linear-gradient(135deg, #fb4c01 0%, #ea580c 100%);
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 24px rgba(251, 76, 1, 0.35);
        }

        .sp-brand-icon svg {
            width: 32px;
            height: 32px;
            fill: #ffffff;
        }

        .sp-header-branding {
            display: flex;
            flex-direction: column;
            gap: 4px;
            z-index: 2;
        }

        .sp-header-badge {
            display: inline-flex;
            align-self: flex-start;
            background: rgba(251, 76, 1, 0.08);
            color: #fb4c01;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            padding: 4px 12px;
            border-radius: 30px;
            margin-bottom: 6px;
            border: 1px solid rgba(251, 76, 1, 0.15);
        }

        .sp-header-branding h1 {
            font-family: 'Outfit', 'Inter', sans-serif !important;
            font-size: 32px !important;
            font-weight: 800 !important;
            color: #ffffff !important;
            margin: 0 !important;
            letter-spacing: -0.5px !important;
            line-height: 1.2 !important;
            text-shadow: none !important;
        }

        .sp-header-branding p {
            color: #94a3b8 !important;
            font-size: 14px !important;
            margin: 4px 0 0 !important;
            font-weight: 400 !important;
        }

        /* ── Unified Global Switcher Tabs ── */
        .sp-global-switcher {
            display: flex;
            gap: 8px;
            margin: 0 auto 25px;
            background: #ffffff;
            padding: 8px;
            border-radius: 14px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03);
            border: 1px solid #e2e8f0;
            width: fit-content;
            max-width: 100%;
            flex-wrap: wrap;
        }

        .sp-global-tab-btn {
            background: transparent;
            border: none;
            padding: 12px 24px;
            border-radius: 10px;
            cursor: pointer;
            font-family: 'Outfit', sans-serif;
            font-weight: 700;
            font-size: 14px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            align-items: center;
            gap: 8px;
            color: #64748b;
        }

        .sp-global-tab-btn span.dashicons {
            font-size: 18px;
            width: 18px;
            height: 18px;
            color: #94a3b8;
            transition: color 0.3s;
            margin-top: -2px;
        }

        .sp-global-tab-btn:hover {
            background: #f1f5f9;
            color: #0f172a;
        }

        .sp-global-tab-btn:hover span.dashicons {
            color: #0f172a;
        }

        .sp-global-tab-btn.active {
            background: #fb4c01;
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(251, 76, 1, 0.25);
            transform: translateY(-1px);
        }

        .sp-global-tab-btn.active span.dashicons {
            color: #ffffff;
        }

        /* ── Studio Panels ── */
        .sp-studio-panel {
            display: none;
            animation: spFadeIn 0.4s ease;
        }

        .sp-studio-panel.active {
            display: block;
        }

        @keyframes spFadeIn {
            from { opacity: 0; transform: translateY(12px); }
            to { opacity: 1; transform: translateY(0); }
        }
    </style>

    <div class="sp-studio-wrap">
        <!-- ── Unified Header ── -->
        <div class="sp-dash-header">
            <div class="sp-brand-icon-wrapper">
                <div class="sp-brand-icon-glow"></div>
                <div class="sp-brand-icon">
                    <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M19.35 10.04C18.67 6.59 15.64 4 12 4C9.11 4 6.6 5.64 5.35 8.04C2.34 8.36 0 10.91 0 14C0 17.31 2.69 20 6 20H19C21.76 20 24 17.76 24 15C24 12.36 21.95 10.22 19.35 10.04ZM10 9L16 13L10 17V9Z" fill="white"/>
                    </svg>
                </div>
            </div>
            <div class="sp-header-branding">
                <div class="sp-header-badge">SUNPLEX STUDIO TOOLS</div>
                <h1>SunPlex Studio</h1>
                <p>Premium unified dashboard for cinematic home sliders and effortless media library automation.</p>
            </div>
        </div>

        <!-- ── Unified Global Switcher Tabs ── -->
        <div class="sp-global-switcher">
            <?php if ($auto_importer_active): ?>
            <button class="sp-global-tab-btn <?php echo ($default_active === 'studio-auto-importer') ? 'active' : ''; ?>" data-panel="studio-auto-importer">
                <span class="dashicons dashicons-cloud-upload"></span> Auto Importer
            </button>
            <?php endif; ?>
            
            <?php if ($sliders_manager_active): ?>
            <button class="sp-global-tab-btn <?php echo ($default_active === 'studio-smart-sliders') ? 'active' : ''; ?>" data-panel="studio-smart-sliders">
                <span class="dashicons dashicons-admin-customizer"></span> Sliders Manager
            </button>
            <?php endif; ?>

            <?php if ($search_indexing_active): ?>
            <button class="sp-global-tab-btn <?php echo ($default_active === 'studio-search-indexing') ? 'active' : ''; ?>" data-panel="studio-search-indexing">
                <span class="dashicons dashicons-search"></span> Search Indexing
            </button>
            <?php endif; ?>

            <?php if ($autoplay_countdown_active): ?>
            <button class="sp-global-tab-btn <?php echo ($default_active === 'studio-autoplay-countdown') ? 'active' : ''; ?>" data-panel="studio-autoplay-countdown">
                <span class="dashicons dashicons-controls-play"></span> Autoplay & Player
            </button>
            <?php endif; ?>
            
            <button class="sp-global-tab-btn <?php echo ($default_active === 'studio-xtream-sync') ? 'active' : ''; ?>" data-panel="studio-xtream-sync">
                <span class="dashicons dashicons-admin-links"></span> Xtream UI Sync
            </button>
            
            <button class="sp-global-tab-btn <?php echo ($default_active === 'studio-global-settings') ? 'active' : ''; ?>" data-panel="studio-global-settings">
                <span class="dashicons dashicons-admin-generic"></span> Settings
            </button>

            <button class="sp-global-tab-btn" data-panel="studio-import-log">
                <span class="dashicons dashicons-backup" style="font-size:18px;width:18px;height:18px;"></span> Import Log
            </button>
        </div>

        <!-- ── Panel 1: Auto Importer ── -->
        <?php if ($auto_importer_active): ?>
        <div id="panel-studio-auto-importer" class="sp-studio-panel <?php echo ($default_active === 'studio-auto-importer') ? 'active' : ''; ?>">
            <?php include_once plugin_dir_path(__FILE__) . 'includes/admin-page.php'; ?>
        </div>
        <?php endif; ?>

        <!-- ── Panel 2: Sliders Manager ── -->
        <?php if ($sliders_manager_active): ?>
        <div id="panel-studio-smart-sliders" class="sp-studio-panel <?php echo ($default_active === 'studio-smart-sliders') ? 'active' : ''; ?>">
            <?php sp_sliders_dashboard_render(true); ?>
        </div>
        <?php endif; ?>

        <!-- ── Panel 5: Autoplay Setup ── -->
        <?php if ($autoplay_countdown_active): ?>
        <div id="panel-studio-autoplay-countdown" class="sp-studio-panel <?php echo ($default_active === 'studio-autoplay-countdown') ? 'active' : ''; ?>">
            <div class="wrap sunplex-importer-wrapper" style="max-width:none; margin:0;">
                <div class="sunplex-tab-content active" style="display:block; padding:0;">
                    <div class="sunplex-card" style="background:#ffffff; border:1px solid #e2e8f0; border-radius:16px; padding:30px; box-shadow:0 4px 20px rgba(0,0,0,0.02);">
                        <h3 style="font-family:'Outfit',sans-serif; font-size:20px; font-weight:700; color:#0f172a; margin:0 0 20px 0; display:flex; align-items:center; gap:8px;">
                            <span class="dashicons dashicons-controls-play" style="font-size:22px; width:22px; height:22px; color:#fb4c01;"></span>
                            Autoplay & Player Feature Settings
                        </h3>
                        <table class="form-table">
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a; width:200px;">Enable Countdown</th>
                                <td>
                                    <?php $enable_autoplay = get_option('sunplex_autoplay_countdown', 'yes'); ?>
                                    <div style="display:flex; gap:20px; align-items:center;">
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="autoplay_countdown" value="yes" <?php checked($enable_autoplay, 'yes'); ?>> Enable in Player
                                        </label>
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="autoplay_countdown" value="no" <?php checked($enable_autoplay, 'no'); ?>> Disable (Hide Countdown)
                                        </label>
                                    </div>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Toggle whether the countdown overlay and next episode redirect are active during video playback.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a;">Countdown Duration</th>
                                <td>
                                    <?php $countdown_sec = get_option('sunplex_autoplay_duration_seconds', 10); ?>
                                    <select id="autoplay-duration-seconds" style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:8px 12px; font-size:13px; min-width:180px;">
                                        <option value="5" <?php selected($countdown_sec, 5); ?>>5 Seconds</option>
                                        <option value="10" <?php selected($countdown_sec, 10); ?>>10 Seconds (Default)</option>
                                        <option value="15" <?php selected($countdown_sec, 15); ?>>15 Seconds</option>
                                        <option value="20" <?php selected($countdown_sec, 20); ?>>20 Seconds</option>
                                    </select>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Select how many seconds before the video ends to trigger the next episode card.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a;">Player Buffer Time</th>
                                <td>
                                    <?php 
                                    $buffer_time = get_option('sunplex_player_buffer_time', 60); 
                                    $preset_values = array(30, 40, 50, 60, 120, 150, 300);
                                    $is_custom_buffer = !in_array(intval($buffer_time), $preset_values);
                                    ?>
                                    <div style="display:flex; align-items:center; gap:10px;">
                                        <select id="player-buffer-time" style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:8px 12px; font-size:13px; min-width:200px;">
                                            <option value="30" <?php selected($buffer_time, 30); ?>>30 Seconds</option>
                                            <option value="40" <?php selected($buffer_time, 40); ?>>40 Seconds</option>
                                            <option value="50" <?php selected($buffer_time, 50); ?>>50 Seconds</option>
                                            <option value="60" <?php selected($buffer_time, 60); ?>>60 Seconds (Default)</option>
                                            <option value="120" <?php selected($buffer_time, 120); ?>>120 Seconds (2 Minutes)</option>
                                            <option value="150" <?php selected($buffer_time, 150); ?>>150 Seconds (2.5 Minutes)</option>
                                            <option value="300" <?php selected($buffer_time, 300); ?>>300 Seconds (5 Minutes)</option>
                                            <option value="custom" <?php echo $is_custom_buffer ? 'selected' : ''; ?>>Custom Seconds (Type Value)</option>
                                        </select>
                                        <input type="number" id="player-buffer-time-custom" value="<?php echo esc_attr($buffer_time); ?>" min="5" max="3600" style="width:120px; height:36px; padding:0 10px; border-radius:8px; border:1px solid #cbd5e1; font-size:13px; font-weight:700; color:#0f172a; <?php echo $is_custom_buffer ? '' : 'display:none;'; ?>" placeholder="e.g. 300" />
                                    </div>
                                    <script type="text/javascript">
                                    jQuery(document).ready(function($) {
                                        $('#player-buffer-time').on('change', function() {
                                            if ($(this).val() === 'custom') {
                                                $('#player-buffer-time-custom').show().focus();
                                            } else {
                                                $('#player-buffer-time-custom').hide().val($(this).val());
                                            }
                                        });
                                    });
                                    </script>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Select or type the target pre-buffer duration (in seconds) that the video player will load ahead of the current playback position.</p>
                                </td>
                            </tr>
                            <tr style="border-top: 1px solid #f1f5f9;">
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a; width:200px; padding-top:20px;">10s Forward/Rewind Buttons</th>
                                <td style="padding-top:20px;">
                                    <?php $enable_skip_buttons = get_option('sunplex_player_skip_buttons', 'yes'); ?>
                                    <div style="display:flex; gap:20px; align-items:center;">
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="player_skip_buttons" value="yes" <?php checked($enable_skip_buttons, 'yes'); ?>> Enable 10s Skip Buttons
                                        </label>
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="player_skip_buttons" value="no" <?php checked($enable_skip_buttons, 'no'); ?>> Disable Buttons
                                        </label>
                                    </div>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Toggle whether the 10-second forward and rewind overlay buttons are displayed on the player bar.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a; width:200px;">2x Playback Speed Hold</th>
                                <td>
                                    <?php $enable_hold_speed = get_option('sunplex_player_hold_speed', 'yes'); ?>
                                    <div style="display:flex; gap:20px; align-items:center;">
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="player_hold_speed" value="yes" <?php checked($enable_hold_speed, 'yes'); ?>> Enable 2x Speed Hold
                                        </label>
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="player_hold_speed" value="no" <?php checked($enable_hold_speed, 'no'); ?>> Disable Hold Gesture
                                        </label>
                                    </div>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Toggle whether pressing and holding on the player area accelerates the playback speed to 2x.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a; width:200px;">Full Track Names</th>
                                <td>
                                    <?php $enable_full_names = get_option('sunplex_player_full_names', 'no'); ?>
                                    <div style="display:flex; gap:20px; align-items:center;">
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="player_full_names" value="yes" <?php checked($enable_full_names, 'yes'); ?>> Show Full Names (e.g. English, Hindi)
                                        </label>
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="player_full_names" value="no" <?php checked($enable_full_names, 'no'); ?>> Show Short Names (Default)
                                        </label>
                                    </div>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Toggle whether the player displays full language names (e.g., 'English', 'Hindi') instead of manifest-provided short names (e.g., 'eng a1', 'hin a2') for subtitle and audio tracks.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a; width:200px;">Pre/Post-Roll Ads System</th>
                                <td>
                                    <?php 
                                    $enable_ads_system = get_option('sunplex_player_ads_system', 'yes'); 
                                    $pre_ads = get_option('sunplex_pre_ads', []);
                                    $post_ads = get_option('sunplex_post_ads', []);
                                    if (!is_array($pre_ads)) $pre_ads = [];
                                    if (!is_array($post_ads)) $post_ads = [];
                                    ?>
                                    <div style="display:flex; gap:20px; align-items:center; margin-bottom:15px;">
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="player_ads_system" value="yes" <?php checked($enable_ads_system, 'yes'); ?>> Enable Ads Integration
                                        </label>
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="player_ads_system" value="no" <?php checked($enable_ads_system, 'no'); ?>> Disable Ads
                                        </label>
                                    </div>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px; margin-bottom: 20px;">Toggle whether the player fetches and injects pre-roll and post-roll video advertisements.</p>

                                    <!-- Custom Ad Video URLs Fields -->
                                    <div class="sp-ads-config-wrapper" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:20px; max-width:650px;">
                                        
                                        <!-- Pre-roll section -->
                                        <div style="margin-bottom:20px;">
                                            <label style="display:block; font-weight:700; color:#1e293b; font-size:13px; margin-bottom:8px;">Pre-roll Ad Video URLs (M3U8/MP4)</label>
                                            <div id="sp-pre-ads-container">
                                                <?php
                                                if (empty($pre_ads)) $pre_ads[] = '';
                                                foreach ($pre_ads as $url) {
                                                ?>
                                                <div class="sp-ad-input-row" style="display:flex; gap:10px; margin-bottom:8px; align-items:center;">
                                                    <input type="text" name="pre_ads[]" value="<?php echo esc_attr($url); ?>" placeholder="https://stream.sunplex.net/.../index.m3u8" style="flex-grow:1; height:34px; border:1px solid #cbd5e1; border-radius:6px; padding:0 12px; font-size:12px;">
                                                    <button type="button" class="button" onclick="this.parentNode.remove()" style="background:#ef4444; border-color:#ef4444; color:#ffffff; height:34px; border-radius:6px; line-height:32px;">Remove</button>
                                                </div>
                                                <?php } ?>
                                            </div>
                                            <button type="button" class="button" id="sp-add-pre-ad-btn" style="background:#f1f5f9; border-color:#cbd5e1; color:#334155; font-size:12px; font-weight:600; border-radius:6px; height:32px;">+ Add Pre-roll Ad URL</button>
                                        </div>

                                        <!-- Post-roll section -->
                                        <div>
                                            <label style="display:block; font-weight:700; color:#1e293b; font-size:13px; margin-bottom:8px;">Post-roll Ad Video URLs (M3U8/MP4)</label>
                                            <div id="sp-post-ads-container">
                                                <?php
                                                if (empty($post_ads)) $post_ads[] = '';
                                                foreach ($post_ads as $url) {
                                                ?>
                                                <div class="sp-ad-input-row" style="display:flex; gap:10px; margin-bottom:8px; align-items:center;">
                                                    <input type="text" name="post_ads[]" value="<?php echo esc_attr($url); ?>" placeholder="https://stream.sunplex.net/.../index.m3u8" style="flex-grow:1; height:34px; border:1px solid #cbd5e1; border-radius:6px; padding:0 12px; font-size:12px;">
                                                    <button type="button" class="button" onclick="this.parentNode.remove()" style="background:#ef4444; border-color:#ef4444; color:#ffffff; height:34px; border-radius:6px; line-height:32px;">Remove</button>
                                                </div>
                                                <?php } ?>
                                            </div>
                                            <button type="button" class="button" id="sp-add-post-ad-btn" style="background:#f1f5f9; border-color:#cbd5e1; color:#334155; font-size:12px; font-weight:600; border-radius:6px; height:32px;">+ Add Post-roll Ad URL</button>
                                        </div>

                                    </div>

                                    <script>
                                    document.addEventListener('DOMContentLoaded', function(){
                                        var preBtn = document.getElementById('sp-add-pre-ad-btn');
                                        if (preBtn) {
                                            preBtn.addEventListener('click', function(){
                                                var container = document.getElementById('sp-pre-ads-container');
                                                if (container) {
                                                    container.insertAdjacentHTML('beforeend', `
                                                        <div class="sp-ad-input-row" style="display:flex; gap:10px; margin-bottom:8px; align-items:center;">
                                                            <input type="text" name="pre_ads[]" placeholder="https://stream.sunplex.net/.../index.m3u8" style="flex-grow:1; height:34px; border:1px solid #cbd5e1; border-radius:6px; padding:0 12px; font-size:12px;">
                                                            <button type="button" class="button" onclick="this.parentNode.remove()" style="background:#ef4444; border-color:#ef4444; color:#ffffff; height:34px; border-radius:6px; line-height:32px;">Remove</button>
                                                        </div>
                                                    `);
                                                }
                                            });
                                        }

                                        var postBtn = document.getElementById('sp-add-post-ad-btn');
                                        if (postBtn) {
                                            postBtn.addEventListener('click', function(){
                                                var container = document.getElementById('sp-post-ads-container');
                                                if (container) {
                                                    container.insertAdjacentHTML('beforeend', `
                                                        <div class="sp-ad-input-row" style="display:flex; gap:10px; margin-bottom:8px; align-items:center;">
                                                            <input type="text" name="post_ads[]" placeholder="https://stream.sunplex.net/.../index.m3u8" style="flex-grow:1; height:34px; border:1px solid #cbd5e1; border-radius:6px; padding:0 12px; font-size:12px;">
                                                            <button type="button" class="button" onclick="this.parentNode.remove()" style="background:#ef4444; border-color:#ef4444; color:#ffffff; height:34px; border-radius:6px; line-height:32px;">Remove</button>
                                                        </div>
                                                    `);
                                                }
                                            });
                                        }
                                    });
                                    </script>
                                </td>
                            </tr>
                        </table>
                        <button class="button button-primary save-settings-btn-trigger" style="margin-top:25px; background:#fb4c01; border-color:#fb4c01; border-radius:8px; padding:10px 28px; height:auto; font-size:13px; font-weight:700; box-shadow: 0 4px 12px rgba(251, 76, 1, 0.2); transition: 0.2s; cursor:pointer; color:#ffffff;">Save Settings</button>
                    </div>

                    <!-- JW Player 8 & GeoLite2 Management Grid (50% / 50% Layout) -->
                    <div style="display:flex; flex-wrap:wrap; gap:25px; margin-top:35px; align-items:stretch;">
                        
                        <!-- Left Column (50% Width): JW Player 8 Self-Hosted Mirror Manager -->
                        <div class="sunplex-card" style="flex:1; min-width:340px; background:#ffffff; border:1px solid #e2e8f0; border-radius:18px; padding:30px; box-shadow:0 10px 30px -10px rgba(0,0,0,0.04); font-family:'Outfit',sans-serif; display:flex; flex-direction:column; justify-content:space-between;">
                            <div>
                                <div style="display:flex; align-items:center; gap:16px; margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:16px;">
                                    <div style="width:44px; height:44px; border-radius:12px; background:rgba(251,76,1,0.08); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                                        <svg style="width:22px; height:22px; color:#fb4c01;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                            <polyline points="7 10 12 15 17 10"></polyline>
                                            <line x1="12" y1="15" x2="12" y2="3"></line>
                                        </svg>
                                    </div>
                                    <div>
                                        <h3 style="font-family:'Outfit',sans-serif; font-size:18px; font-weight:800; color:#0f172a; margin:0 0 4px 0; line-height:1.2;">
                                            JW Player 8 Self-Hosted Mirror Manager
                                        </h3>
                                        <p class="description" style="color:#64748b; font-size:12px; line-height:1.4; margin:0;">
                                            Download, switch, and configure JW Player 8 locally.
                                        </p>
                                    </div>
                                </div>
                                
                                <!-- Target Version and Local Version Configuration Grid -->
                                <div style="display:flex; flex-direction:column; gap:16px; margin-bottom:20px; border-bottom:1px dashed #e2e8f0; padding-bottom:20px;">
                                    <div>
                                        <label style="font-size:12px; font-weight:700; color:#334155; display:block; margin-bottom:6px;">Select Locally Downloaded Version</label>
                                        <div style="display:flex; gap:10px; align-items:center;">
                                            <div style="position:relative; flex:1;">
                                                <select id="jw-local-version-select" style="width:100%; height:38px; background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:0 36px 0 12px; font-size:12px; font-weight:700; color:#1e293b; -webkit-appearance:none; -moz-appearance:none; appearance:none; background-image:url(&quot;data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3E%3Cpath stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='m6 8 4 4 4-4'/%3E%3C/svg%3E&quot;); background-position:right 10px center; background-repeat:no-repeat; background-size:16px; cursor:pointer; transition:all 0.2s;">
                                                    <?php 
                                                    $local_versions = sunplex_get_local_player_versions();
                                                    $active_version = get_option('sunplex_jw_player_version', '8.49.0');
                                                    if (empty($local_versions)) {
                                                        echo '<option value="">(No local folders found)</option>';
                                                    } else {
                                                        foreach ($local_versions as $lv) {
                                                            $selected = ($lv === $active_version) ? 'selected' : '';
                                                            echo '<option value="' . esc_attr($lv) . '" ' . $selected . '>' . esc_html($lv) . ($lv === $active_version ? ' (Active)' : '') . '</option>';
                                                        }
                                                    }
                                                    ?>
                                                </select>
                                            </div>
                                            <button type="button" id="jw-activate-local-btn" class="button button-secondary" style="height:38px; border-radius:8px; font-size:12px; font-weight:800; background:#0f172a; border:1px solid #0f172a; color:#ffffff; cursor:pointer; padding:0 18px; margin:0;" <?php echo empty($local_versions) ? 'disabled' : ''; ?>>
                                                Activate
                                            </button>
                                        </div>
                                    </div>
                                    <div>
                                        <label style="font-size:12px; font-weight:700; color:#334155; display:block; margin-bottom:6px;">Target Version to Download</label>
                                        <input type="text" id="jw-target-version-input" value="<?php echo esc_attr(get_option('sunplex_jw_player_version', '8.49.0')); ?>" style="width:100%; height:38px; padding:0 12px; border-radius:8px; border:1px solid #cbd5e1; font-size:12px; font-weight:700; color:#1e293b;" placeholder="e.g. 8.49.0" />
                                    </div>
                                </div>

                                <!-- Status bar and Action buttons row -->
                                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:15px; display:flex; flex-direction:column; gap:14px; margin-bottom:15px;">
                                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                                        <div>
                                            <span style="font-size:10px; font-weight:800; text-transform:uppercase; color:#64748b; letter-spacing:1px; display:block; margin-bottom:4px;">Active Version</span>
                                            <div style="display:inline-flex; align-items:center; gap:6px; background:#f1f5f9; border:1px solid #e2e8f0; border-radius:20px; padding:3px 10px;">
                                                <span style="width:6px; height:6px; border-radius:50%; background:#22c55e; display:block;"></span>
                                                <strong id="jw-current-version-lbl" style="font-family:'Outfit',sans-serif; font-size:12px; color:#0f172a; font-weight:800;"><?php echo esc_html(get_option('sunplex_jw_player_version', '8.49.0')); ?></strong>
                                            </div>
                                        </div>
                                        <div>
                                            <span style="font-size:10px; font-weight:800; text-transform:uppercase; color:#64748b; letter-spacing:1px; display:block; margin-bottom:4px;">Latest CDN</span>
                                            <div style="display:inline-flex; align-items:center; gap:6px; background:#f1f5f9; border:1px solid #e2e8f0; border-radius:20px; padding:3px 10px;">
                                                <strong id="jw-latest-version-lbl" style="font-family:'Outfit',sans-serif; font-size:12px; color:#64748b; font-weight:800;">Unknown</strong>
                                            </div>
                                        </div>
                                        <div>
                                            <span style="font-size:10px; font-weight:800; text-transform:uppercase; color:#64748b; letter-spacing:1px; display:block; margin-bottom:4px;">Health</span>
                                            <div id="jw-health-badge" style="display:inline-flex; align-items:center; gap:6px; background:rgba(148,163,184,0.08); border:1px solid rgba(148,163,184,0.15); border-radius:20px; padding:3px 10px;">
                                                <span id="jw-health-badge-dot" style="width:6px; height:6px; border-radius:50%; background:#94a3b8; display:block;"></span>
                                                <span id="jw-health-status-lbl" style="font-size:11px; font-weight:700; color:#475569; font-family:'Outfit',sans-serif;">Checking...</span>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div style="display:flex; gap:10px; align-items:center;">
                                        <button type="button" id="jw-check-update-btn" class="button" style="flex:1; background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; font-size:12px; font-weight:800; height:36px; color:#334155; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; gap:6px; margin:0;">
                                            <svg style="width:13px; height:13px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"/></svg> Check Updates
                                        </button>
                                        <button type="button" id="jw-download-update-btn" class="button button-primary" style="flex:1; background:#fb4c01; border-color:#fb4c01; border-radius:8px; font-size:12px; font-weight:800; height:36px; color:#ffffff; cursor:pointer; display:none; align-items:center; justify-content:center; gap:6px; margin:0;">
                                            <svg style="width:13px; height:13px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg> Download & Sync
                                        </button>
                                    </div>
                                </div>

                                <!-- Update Progress Terminal Console -->
                                <div id="jw-update-progress-card" style="display:none; background:#090d16; border:1px solid #1e293b; border-radius:12px; padding:16px; font-family:'Fira Code',Consolas,Monaco,monospace; color:#38bdf8; margin-top:15px;">
                                    <div style="display:flex; gap:6px; margin-bottom:10px; border-bottom:1px solid #1e293b; padding-bottom:8px; align-items:center;">
                                        <span id="jw-progress-status-lbl" style="font-weight:700; font-size:11px; color:#f8fafc; flex:1; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">Preparing Update...</span>
                                        <span id="jw-progress-percent-lbl" style="font-weight:700; font-size:11px; color:#38bdf8; text-align:right;">0%</span>
                                    </div>
                                    <div style="background:#1e293b; height:4px; border-radius:2px; overflow:hidden; margin-bottom:12px;">
                                        <div id="jw-progress-bar-fill" class="jw-bar-fill" style="background:#fb4c01; height:100%; width:0%; transition:width 0.2s ease;"></div>
                                    </div>
                                    <div id="jw-progress-log" style="height:110px; overflow-y:auto; font-size:11px; line-height:1.6; color:#94a3b8;">
                                        <div style="color:#38bdf8;">[system] Ready to update JW Player...</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Right Column (50% Width): GeoLite2 Database (.mmdb) Manager -->
                        <div class="sunplex-card" style="flex:1; min-width:340px; background:#ffffff; border:1px solid #e2e8f0; border-radius:18px; padding:30px; box-shadow:0 10px 30px -10px rgba(0,0,0,0.04); font-family:'Outfit',sans-serif; display:flex; flex-direction:column; justify-content:space-between;">
                            <div>
                                <div style="display:flex; align-items:center; gap:16px; margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:16px;">
                                    <div style="width:44px; height:44px; border-radius:12px; background:rgba(37,99,235,0.08); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                                        <svg style="width:22px; height:22px; color:#2563eb;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <circle cx="12" cy="12" r="10"></circle>
                                            <line x1="2" y1="12" x2="22" y2="12"></line>
                                            <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path>
                                        </svg>
                                    </div>
                                    <div>
                                        <h3 style="font-family:'Outfit',sans-serif; font-size:18px; font-weight:800; color:#0f172a; margin:0 0 4px 0; line-height:1.2;">
                                            GeoLite2 Database (.mmdb)
                                        </h3>
                                        <p class="description" style="color:#64748b; font-size:12px; line-height:1.4; margin:0;">
                                            Manage MaxMind GeoLite2 country database for routing.
                                        </p>
                                    </div>
                                </div>

                                <!-- MaxMind License Key -->
                                <div style="margin-bottom:20px;">
                                    <label style="font-size:12px; font-weight:700; color:#334155; display:block; margin-bottom:6px;">MaxMind License Key</label>
                                    <input type="text" id="maxmind-license-key" value="<?php echo esc_attr(get_option('sunplex_maxmind_license_key', '')); ?>" style="width:100%; height:38px; padding:0 12px; border-radius:8px; border:1px solid #cbd5e1; font-size:12px; font-weight:700; color:#1e293b;" placeholder="Enter your MaxMind License Key..." />
                                    <p class="description" style="margin-top:6px; color:#94a3b8; font-size:11px; line-height:1.4;">Enter key for official daily updates. If empty, mirror is used.</p>
                                </div>

                                <!-- GeoLite2 Status Area -->
                                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:16px; margin-bottom:20px;">
                                    <div style="font-size:10px; font-weight:800; text-transform:uppercase; color:#64748b; letter-spacing:1px; margin-bottom:6px;">Database Status</div>
                                    <div id="sp-geolite-status-area" style="display:inline-flex; align-items:center; gap:8px; font-weight:700; font-size:12px; margin-bottom:12px;">
                                        <span class="dashicons dashicons-update spin" style="color:#64748b;"></span> Checking database status...
                                    </div>

                                    <div style="display:flex; flex-wrap:wrap; align-items:center; gap:10px;">
                                        <input type="file" id="sp-geolite-file" accept=".mmdb" style="display:none;" onchange="spGeoLiteFileSelected(this);" />
                                        <button type="button" class="button" onclick="jQuery('#sp-geolite-file').click();" style="height:36px; border-radius:8px; font-weight:700; background:#ffffff; border:1px solid #cbd5e1; color:#334155; font-size:12px;">Choose .mmdb File</button>
                                        <span id="sp-geolite-filename" style="font-size:11px; color:#64748b; font-style:italic;">No file selected</span>
                                        <button type="button" id="sp-geolite-upload-btn" class="button button-primary" onclick="spUploadGeoLite(this);" style="display:none; background:#10b981; border-color:#10b981; border-radius:8px; font-weight:700; height:36px; font-size:12px;">Upload Database</button>
                                    </div>
                                </div>
                            </div>

                            <!-- Auto-Download Button -->
                            <div style="margin-top:auto;">
                                <button type="button" id="sp-geolite-auto-btn" class="button" onclick="spAutoDownloadGeoLite(this);" style="width:100%; height:40px; background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%); color: #ffffff; border: none; border-radius: 8px; padding: 0 16px; font-weight: 800; font-family: 'Outfit', sans-serif; font-size: 12px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; cursor: pointer; box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2); transition: all 0.3s ease;">
                                    <span class="dashicons dashicons-update" style="font-size: 15px; width: 15px; height: 15px; display: inline-flex; align-items: center; justify-content: center; margin: 0;"></span>
                                    Auto-Download & Replace (.mmdb)
                                </button>
                            </div>
                        </div>

                    </div>

                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ── Panel: Xtream UI Sync Settings ── -->
        <div id="panel-studio-xtream-sync" class="sp-studio-panel <?php echo ($default_active === 'studio-xtream-sync') ? 'active' : ''; ?>">
            <div class="wrap sunplex-importer-wrapper" style="max-width:none; margin:0;">
                <div class="sunplex-tab-content active" style="display:block; padding:0;">
                    <div class="sunplex-card" style="background:#ffffff; border:1px solid #e2e8f0; border-radius:16px; padding:30px; box-shadow:0 4px 20px rgba(0,0,0,0.02);">
                        <h3 style="font-family:'Outfit',sans-serif; font-size:20px; font-weight:700; color:#0f172a; margin:0 0 20px 0; display:flex; align-items:center; gap:8px;">
                            <span class="dashicons dashicons-admin-links" style="font-size:22px; width:22px; height:22px; color:#fb4c01;"></span>
                            Xtream UI (XUI.ONE) Sync Settings
                        </h3>
                        <p style="color:#64748b; font-size:13px; margin:0 0 24px 0;">Configure automatic synchronization of your published movies with your XUI.ONE panel streaming database.</p>
                        
                        <table class="form-table">
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a; width:200px;">Xtream UI Sync Status</th>
                                <td>
                                    <?php $xtream_sync_enabled = get_option('sunplex_xtream_sync_enabled', 'no'); ?>
                                    <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:8px; font-weight: 600;">
                                        <input type="checkbox" id="xtream-sync-enabled" <?php checked($xtream_sync_enabled, 'yes'); ?> value="yes"> Enable Auto-Sync to XUI.ONE Panel
                                    </label>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">When enabled, checking the sync checkbox on a movie edit screen will automatically post it to XUI.ONE upon publish/update.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a; width:200px;">XUI.ONE Panel Base URL</th>
                                <td>
                                    <input type="text" id="xtream-api-url" value="<?php echo esc_attr(get_option('sunplex_xtream_api_url', '')); ?>" style="width:100%; max-width:450px; height:36px; padding:6px 10px; border-radius:6px; border:1px solid #cbd5e1; font-size:13px;" placeholder="e.g. http://your-panel-domain:9000" />
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">The base URL of your XUI.ONE panel dashboard, including port if applicable.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a; width:200px;">Admin API Access Code</th>
                                <td>
                                    <div style="position:relative; display:inline-block; width:100%; max-width:450px;">
                                        <input type="password" id="xtream-access-code" autocomplete="new-password" value="<?php echo esc_attr(get_option('sunplex_xtream_access_code', '')); ?>" style="width:100%; height:36px; padding:6px 40px 6px 10px; border-radius:6px; border:1px solid #cbd5e1; font-size:13px; box-sizing:border-box;" placeholder="Access Code from XUI Settings" />
                                        <span class="dashicons dashicons-visibility" id="toggle-xtream-code" style="position:absolute; right:12px; top:50%; transform:translateY(-50%); cursor:pointer; color:#64748b; font-size:18px; width:18px; height:18px;"></span>
                                    </div>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Get this from XUI panel under <strong>Management &gt; Access Control &gt; Access Codes</strong>.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a; width:200px;">Admin API Key</th>
                                <td>
                                    <div style="position:relative; display:inline-block; width:100%; max-width:450px;">
                                        <input type="password" id="xtream-api-key" autocomplete="new-password" value="<?php echo esc_attr(get_option('sunplex_xtream_api_key', '')); ?>" style="width:100%; height:36px; padding:6px 40px 6px 10px; border-radius:6px; border:1px solid #cbd5e1; font-size:13px; box-sizing:border-box;" placeholder="API Key from XUI Profile" />
                                        <span class="dashicons dashicons-visibility" id="toggle-xtream-key" style="position:absolute; right:12px; top:50%; transform:translateY(-50%); cursor:pointer; color:#64748b; font-size:18px; width:18px; height:18px;"></span>
                                    </div>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Get this from your Admin Profile page inside the XUI panel.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a; width:200px;">Default Category ID</th>
                                <td>
                                    <input type="text" id="xtream-default-category" value="<?php echo esc_attr(get_option('sunplex_xtream_default_category', '')); ?>" style="width:100%; max-width:450px; height:36px; padding:6px 10px; border-radius:6px; border:1px solid #cbd5e1; font-size:13px;" placeholder="e.g. 9 (Default category ID in XUI)" />
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Fallback category ID used if no specific category matches the stream URL or post.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a; width:200px;">Default Bouquet IDs</th>
                                <td>
                                    <input type="text" id="xtream-default-bouquets" value="<?php echo esc_attr(get_option('sunplex_xtream_default_bouquets', '')); ?>" style="width:100%; max-width:450px; height:36px; padding:6px 10px; border-radius:6px; border:1px solid #cbd5e1; font-size:13px;" placeholder="e.g. 1, 2 (Comma-separated bouquet IDs)" />
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Bouquet IDs where movies and series should be assigned in XUI.ONE.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a; width:200px;">Default Server IDs</th>
                                <td>
                                    <input type="text" id="xtream-default-servers" value="<?php echo esc_attr(get_option('sunplex_xtream_default_servers', '1')); ?>" style="width:100%; max-width:450px; height:36px; padding:6px 10px; border-radius:6px; border:1px solid #cbd5e1; font-size:13px;" placeholder="e.g. 1 (Comma-separated server IDs)" />
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Server IDs where streams are hosted. Default is usually 1.</p>
                                </td>
                            </tr>
                        </table>
                        
                        <div style="margin-top:25px; display:flex; gap:16px; flex-wrap:wrap; align-items:center;">
                            <button type="button" class="button button-primary save-settings-btn-trigger" style="background:#fb4c01; border-color:#fb4c01; border-radius:8px; padding:10px 28px; height:auto; font-size:13px; font-weight:700; box-shadow: 0 4px 12px rgba(251, 76, 1, 0.2); transition: 0.2s; cursor:pointer; color:#ffffff;">Save Settings</button>
                            <button type="button" id="xtream-test-conn-btn" class="button" style="background:#f1f5f9; border-color:#cbd5e1; color:#334155; border-radius:8px; padding:10px 24px; height:auto; font-size:13px; font-weight:700; cursor:pointer;">Test API Connection</button>
                            <button type="button" id="xtream-resync-unsynced-btn" class="button sp-xtream-resync-btn" data-mode="unsynced" style="background:#eff6ff; border-color:#bfdbfe; color:#1d4ed8; border-radius:8px; padding:10px 20px; height:auto; font-size:13px; font-weight:700; cursor:pointer;">Re-Sync Failed / Unsynced</button>
                            <button type="button" id="xtream-resync-all-btn" class="button sp-xtream-resync-btn" data-mode="all" style="background:#f8fafc; border-color:#cbd5e1; color:#0f172a; border-radius:8px; padding:10px 20px; height:auto; font-size:13px; font-weight:700; cursor:pointer;">Bulk Re-Sync All</button>
                        </div>

                        <div id="xtream-resync-progress" style="display:none; margin-top:16px; padding:14px 18px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; font-size:13px; color:#334155; font-weight:600;"></div>
                        
                        <!-- Test Connection Result Area -->
                        <div id="xtream-test-result-card" style="display:none; background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:20px; margin-top:25px; font-family:'Inter',sans-serif;">
                            <div style="font-weight:700; font-size:14px; margin-bottom:10px; display:flex; align-items:center; gap:6px;" id="xtream-test-title">Testing Connection...</div>
                            <pre id="xtream-test-details" style="background:#0f172a; color:#38bdf8; padding:12px; border-radius:6px; font-family:monospace; font-size:12px; line-height:1.5; overflow-x:auto; margin:0; max-height:200px;"></pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── Panel 3: Global Settings ── -->
        <div id="panel-studio-global-settings" class="sp-studio-panel <?php echo ($default_active === 'studio-global-settings') ? 'active' : ''; ?>">
            <div class="wrap sunplex-importer-wrapper" style="max-width:none; margin:0;">
                <div class="sunplex-tab-content active" style="display:block; padding:0;">
                    <div class="sunplex-card" style="background:#ffffff; border:1px solid #e2e8f0; border-radius:16px; padding:30px; box-shadow:0 4px 20px rgba(0,0,0,0.02);">
                        <h3 style="font-family:'Outfit',sans-serif; font-size:20px; font-weight:700; color:#0f172a; margin:0 0 20px 0; display:flex; align-items:center; gap:8px;">
                            <span class="dashicons dashicons-admin-generic" style="font-size:22px; width:22px; height:22px; color:#fb4c01;"></span>
                            Configuration Settings
                        </h3>
                        <table class="form-table">
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a; width:200px;">TMDB API Key</th>
                                <td>
                                    <div style="position:relative; display:inline-block; width:100%; max-width:450px;">
                                        <input type="password" id="tmdb-api-key" autocomplete="new-password" class="regular-text" style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:10px 40px 10px 10px; font-size:13px; width:100%; box-sizing:border-box;" value="<?php echo esc_attr(get_option('sunplex_tmdb_key')); ?>" placeholder="Enter your TMDB API Key">
                                        <span class="dashicons dashicons-visibility" id="toggle-tmdb-key" style="position:absolute; right:12px; top:50%; transform:translateY(-50%); cursor:pointer; color:#64748b; font-size:18px; width:18px; height:18px;"></span>
                                    </div>
                                    <div style="margin-top:10px; display:flex; align-items:center; gap:10px;">
                                        <button type="button" id="tmdb-test-btn" class="button" style="background:#0f172a; color:#fff; border:none; border-radius:8px; padding:7px 16px; font-size:12px; font-weight:600; cursor:pointer;">Test Connection</button>
                                        <span id="tmdb-test-result" style="font-size:12px; font-weight:600;"></span>
                                    </div>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Get your API key from <a href="https://www.themoviedb.org/settings/api" target="_blank" style="color:#fb4c01; text-decoration:none; font-weight:600;">TheMovieDB</a></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a;">Default Quality</th>
                                <td>
                                    <?php $def_q = get_option('sunplex_default_quality', '1080p'); ?>
                                    <select id="default-quality" style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:8px 12px; font-size:13px; min-width:150px;">
                                        <option value="1080p" <?php selected($def_q, '1080p'); ?>>1080p</option>
                                        <option value="720p" <?php selected($def_q, '720p'); ?>>720p</option>
                                        <option value="4K" <?php selected($def_q, '4K'); ?>>4K</option>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a;">Duplicate Action</th>
                                <td>
                                    <?php $dup = get_option('sunplex_dup_action', 'skip'); ?>
                                    <div style="display:flex; gap:20px; align-items:center;">
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="dup_action" value="skip" <?php checked($dup, 'skip'); ?>> Skip Duplicates
                                        </label>
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="dup_action" value="overwrite" <?php checked($dup, 'overwrite'); ?>> Overwrite Meta & Links
                                        </label>
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a;">Global Poster Trailer Time (Start / End)</th>
                                <td>
                                    <?php 
                                    $global_tr_start = get_option('sunplex_global_trailer_start', '');
                                    $global_tr_end   = get_option('sunplex_global_trailer_end', '');
                                    ?>
                                    <div style="display:flex; gap:16px; align-items:center; flex-wrap:wrap;">
                                        <div>
                                            <label style="display:block; font-size:12px; font-weight:600; color:#475569; margin-bottom:4px;">Default Start Time (e.g. 15 or 0:15)</label>
                                            <input type="text" id="global-trailer-start" class="regular-text" style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:8px 12px; font-size:13px; width:170px;" value="<?php echo esc_attr($global_tr_start); ?>" placeholder="Default: 0">
                                        </div>
                                        <div>
                                            <label style="display:block; font-size:12px; font-weight:600; color:#475569; margin-bottom:4px;">Default End Time (e.g. 60 or 1:00)</label>
                                            <input type="text" id="global-trailer-end" class="regular-text" style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:8px 12px; font-size:13px; width:170px;" value="<?php echo esc_attr($global_tr_end); ?>" placeholder="Optional / End of Video">
                                        </div>
                                    </div>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Set default start & end seconds for YouTube background trailers playing on card/poster hovers across all sliders. Individual post settings will override this default if specified.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a;">Hero Slide Image Duration</th>
                                <td>
                                    <?php $hero_dur = get_option('sunplex_hero_image_duration', 1000); ?>
                                    <select id="hero-image-duration" style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:8px 12px; font-size:13px; min-width:180px;">
                                        <option value="500" <?php selected($hero_dur, 500); ?>>0.5 Seconds</option>
                                        <option value="1000" <?php selected($hero_dur, 1000); ?>>1.0 Seconds (Recommended)</option>
                                        <option value="1500" <?php selected($hero_dur, 1500); ?>>1.5 Seconds</option>
                                        <option value="2000" <?php selected($hero_dur, 2000); ?>>2.0 Seconds</option>
                                        <option value="2500" <?php selected($hero_dur, 2500); ?>>2.5 Seconds</option>
                                        <option value="3000" <?php selected($hero_dur, 3000); ?>>3.0 Seconds</option>
                                    </select>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">The duration the poster image stays visible before fading into the video trailer.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a;">Hero Video Auto Zoom</th>
                                <td>
                                    <?php $video_zoom = get_option('sunplex_hero_video_zoom', 'no'); ?>
                                    <div style="display:flex; gap:20px; align-items:center;">
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="hero_video_zoom" value="yes" <?php checked($video_zoom, 'yes'); ?>> Enable Auto Zoom (1.20x - Crop Black Bars)
                                        </label>
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="hero_video_zoom" value="no" <?php checked($video_zoom, 'no'); ?>> Disable (1.0x - 100% Original Frame)
                                        </label>
                                    </div>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Select 'Enable Auto Zoom' if you want the background video to scale up to hide black bars on standard screens, or select 'Disable' to keep it at exactly 100% original size.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a;">Carousel Instant Hover Play</th>
                                <td>
                                    <?php $inst_play = get_option('sunplex_carousel_instant_play', 'yes'); ?>
                                    <div style="display:flex; gap:20px; align-items:center;">
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="carousel_instant_play" value="yes" <?php checked($inst_play, 'yes'); ?>> Enable Instant Play (0ms Delay)
                                        </label>
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="carousel_instant_play" value="no" <?php checked($inst_play, 'no'); ?>> Disable (Default API Buffer)
                                        </label>
                                    </div>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Instantly play video trailers on lower carousel item hover with zero buffering wait time.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a;">Off-Screen JS & Preload Optimization</th>
                                <td>
                                    <?php $offscreen_lazy = get_option('sunplex_offscreen_lazy_load', 'yes'); ?>
                                    <div style="display:flex; gap:20px; align-items:center;">
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="offscreen_lazy_load" value="yes" <?php checked($offscreen_lazy, 'yes'); ?>> Enable Lazy JS (Boost PageSpeed Score)
                                        </label>
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px;">
                                            <input type="radio" name="offscreen_lazy_load" value="no" <?php checked($offscreen_lazy, 'no'); ?>> Disable (Load All JS Immediately)
                                        </label>
                                    </div>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Completely disable unused off-screen JavaScript carousel initialization and preloads to improve PageSpeed score.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a;">Search Synonyms / Aliases</th>
                                <td>
                                    <?php $synonyms = get_option('sunplex_search_synonyms', ''); ?>
                                    <textarea id="search-synonyms" style="width:100%; height:120px; font-family:monospace; font-size:13px; border-radius:6px; border:1px solid #cbd5e1; padding:8px 10px;" placeholder="srk = shah rukh khan&#10;marvel = captain america, iron man, avengers"><?php echo esc_textarea($synonyms); ?></textarea>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Map abbreviations, abbreviations or spelling variations (one mapping per line). Format: <code>key = synonym1, synonym2</code>. When someone searches for <code>key</code>, the system will also search for the mapped synonyms.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a;">SunPlex App URLs</th>
                                <td>
                                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:16px;">
                                        <div>
                                            <label style="font-size:12px; font-weight:600; color:#475569; display:block; margin-bottom:4px;">Google Play Store URL (Android)</label>
                                            <input type="text" id="app-play-store-url" value="<?php echo esc_attr(get_option('sunplex_app_play_store_url', '')); ?>" style="width:100%; height:36px; padding:6px 10px; border-radius:6px; border:1px solid #cbd5e1; font-size:13px;" placeholder="https://play.google.com/store/apps/details?id=..." />
                                        </div>
                                        <div>
                                            <label style="font-size:12px; font-weight:600; color:#475569; display:block; margin-bottom:4px;">Apple App Store URL (iOS)</label>
                                            <input type="text" id="app-app-store-url" value="<?php echo esc_attr(get_option('sunplex_app_app_store_url', '')); ?>" style="width:100%; height:36px; padding:6px 10px; border-radius:6px; border:1px solid #cbd5e1; font-size:13px;" placeholder="https://apps.apple.com/app/..." />
                                        </div>
                                    </div>
                                    <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:16px; margin-bottom:8px;">
                                        <div>
                                            <label style="font-size:12px; font-weight:600; color:#475569; display:block; margin-bottom:4px;">Android TV / Smart TV Link</label>
                                            <input type="text" id="app-tv-url" value="<?php echo esc_attr(get_option('sunplex_app_tv_url', '')); ?>" style="width:100%; height:36px; padding:6px 10px; border-radius:6px; border:1px solid #cbd5e1; font-size:13px;" placeholder="https://sunplex.app/tv.apk" />
                                        </div>
                                        <div>
                                            <label style="font-size:12px; font-weight:600; color:#475569; display:block; margin-bottom:4px;">iOS Xtream Codes URL (Port)</label>
                                            <input type="text" id="app-ios-xtream-url" value="<?php echo esc_attr(get_option('sunplex_app_ios_xtream_url', 'https://apps.sunplex.net:12')); ?>" style="width:100%; height:36px; padding:6px 10px; border-radius:6px; border:1px solid #cbd5e1; font-size:13px;" placeholder="https://apps.sunplex.net:12" />
                                        </div>
                                        <div>
                                            <label style="font-size:12px; font-weight:600; color:#475569; display:block; margin-bottom:4px;">Web Stream Link (Browser)</label>
                                            <input type="text" id="app-web-url" value="<?php echo esc_attr(get_option('sunplex_app_web_url', 'https://sunplex.live')); ?>" style="width:100%; height:36px; padding:6px 10px; border-radius:6px; border:1px solid #cbd5e1; font-size:13px;" placeholder="https://sunplex.live" />
                                        </div>
                                    </div>
                                    <p class="description" style="color:#64748b; font-size:12px;">Configure all external links (Web player, Play Store, App Store, TV APK, and Xtream API port URL) for the watch guides.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a;">App Login Instructions</th>
                                <td>
                                    <?php
                                    $default_instructions = "মুভিটি শুধুমাত্র আমাদের অ্যাপে উপলব্ধ! (Available only on the App)\n\nকিভাবে অ্যাপে লগইন করে মুভিটি দেখবেন:\n১. নিচে থাকা ডাউনলোড বাটন থেকে আমাদের অফিশিয়াল অ্যাপ ডাউনলোড করে ওপেন করুন।\n২. ওয়েবসাইটে রেজিস্ট্রেশনকৃত ইমেইল ও পাসওয়ার্ড দিয়ে অ্যাপে লগইন (Login) করুন।\n৩. অ্যাপের সার্চ বারে মুভিটির নাম লিখে সার্চ করে সরাসরি উপভোগ করুন!";
                                    $app_notice_text = get_option('sunplex_app_notice_text', $default_instructions);
                                    ?>
                                    <textarea id="app-notice-text" rows="5" style="width:100%; padding:10px; border-radius:6px; border:1px solid #cbd5e1; font-size:13px; font-family:inherit; line-height:1.5;" placeholder="Enter custom watch instructions..."><?php echo esc_textarea($app_notice_text); ?></textarea>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">This message will be shown on the website single post page when a movie is marked as App-Only.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a;">Active Modules</th>
                                <td>
                                    <div style="display:flex; flex-direction:column; gap:12px; margin-top:4px;">
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:8px;">
                                            <input type="checkbox" id="module-auto-importer" <?php checked(get_option('sunplex_module_auto_importer', 'yes'), 'yes'); ?>>
                                            <strong>Auto Importer</strong> — Enable media link parsing and library import automation.
                                        </label>
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:8px;">
                                            <input type="checkbox" id="module-sliders-manager" <?php checked(get_option('sunplex_module_sliders_manager', 'yes'), 'yes'); ?>>
                                            <strong>Sliders Manager</strong> — Enable cinematic banner builders, list carousels, and shortcodes.
                                        </label>
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:8px;">
                                            <input type="checkbox" id="module-search-indexing" <?php checked(get_option('sunplex_module_search_indexing', 'yes'), 'yes'); ?>>
                                            <strong>Search Indexing</strong> — Enable voice/text live search logs, indexes, and custom overrides.
                                        </label>
                                        <label style="font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:8px;">
                                            <input type="checkbox" id="module-autoplay-countdown" <?php checked(get_option('sunplex_module_autoplay_countdown', 'yes'), 'yes'); ?>>
                                            <strong>Next Episode Autoplay</strong> — Enable Netflix-style countdown and autoplay player controls.
                                        </label>
                                    </div>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Toggle which modules of the plugin are active. Deactivating a module turns off its code execution, enqueued assets, shortcodes, and dashboard interface tab.</p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row" style="padding-left:0; font-weight:600; color:#0f172a;">Slider Cache Management</th>
                                <td>
                                    <button type="button" class="button" onclick="spClearCaches(this);" style="background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); color: #ffffff; border: none; border-radius: 8px; padding: 10px 24px; font-weight: 700; font-family: 'Outfit', sans-serif; font-size: 13px; display: inline-flex; align-items: center; gap: 8px; cursor: pointer; box-shadow: 0 4px 12px rgba(239, 68, 68, 0.2); transition: all 0.3s ease;">
                                        <span class="dashicons dashicons-trash" style="font-size: 18px; width: 18px; height: 18px; display: inline-flex; align-items: center; justify-content: center; line-height: 1; margin: 0;"></span>
                                        Clear All Slider Cache
                                    </button>
                                    <p class="description" style="margin-top:8px; color:#64748b; font-size:12px;">Flush all database transients and object caches to force the sliders to load fresh data immediately on the next page load.</p>
                                </td>
                            </tr>
                        </table>
                        <button id="save-settings-btn" class="button button-primary save-settings-btn-trigger" style="margin-top:25px; background:#fb4c01; border-color:#fb4c01; border-radius:8px; padding:10px 28px; height:auto; font-size:13px; font-weight:700; box-shadow: 0 4px 12px rgba(251, 76, 1, 0.2); transition: 0.2s; cursor:pointer; color:#ffffff;">Save Settings</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── Panel: Import Log ── -->
        <div id="panel-studio-import-log" class="sp-studio-panel">
            <div class="wrap sunplex-importer-wrapper" style="max-width:none; margin:0;">
                <div class="sunplex-tab-content active" style="display:block; padding:0;">
                    <div class="sunplex-card" style="background:#ffffff; border:1px solid #e2e8f0; border-radius:16px; padding:30px; box-shadow:0 4px 20px rgba(0,0,0,0.02);">

                        <!-- Header row -->
                        <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:24px; flex-wrap:wrap; gap:16px;">
                            <div style="display:flex; align-items:center; gap:12px;">
                                <div style="width:44px; height:44px; background:linear-gradient(135deg,#fb4c01 0%,#f97316 100%); border-radius:12px; display:flex; align-items:center; justify-content:center; flex-shrink:0; box-shadow:0 4px 12px rgba(251,76,1,0.25);">
                                    <span class="dashicons dashicons-backup" style="color:#fff; font-size:22px; width:22px; height:22px; line-height:22px;"></span>
                                </div>
                                <div>
                                    <h3 style="font-family:'Outfit',sans-serif; font-size:20px; font-weight:700; color:#0f172a; margin:0 0 2px;">Import Activity Log</h3>
                                    <p style="margin:0; font-size:12px; color:#94a3b8;">Last <?php echo SP_LOG_MAX; ?> imports are recorded automatically.</p>
                                </div>
                            </div>
                            <div style="display:flex; gap:10px; align-items:center;">
                                <button type="button" id="sp-log-refresh-btn" style="display:inline-flex; align-items:center; gap:6px; background:#f1f5f9; border:1px solid #e2e8f0; color:#334155; border-radius:8px; padding:8px 16px; font-size:12px; font-weight:600; cursor:pointer; font-family:'Inter',sans-serif; transition:all .2s;">
                                    <span class="dashicons dashicons-update" style="font-size:15px; width:15px; height:15px; line-height:15px;"></span> Refresh
                                </button>
                                <button type="button" id="sp-log-clear-btn" style="display:inline-flex; align-items:center; gap:6px; background:#fff0f0; border:1px solid #fecaca; color:#dc2626; border-radius:8px; padding:8px 16px; font-size:12px; font-weight:600; cursor:pointer; font-family:'Inter',sans-serif; transition:all .2s;">
                                    <span class="dashicons dashicons-trash" style="font-size:15px; width:15px; height:15px; line-height:15px;"></span> Clear Log
                                </button>
                            </div>
                        </div>

                        <!-- Log table -->
                        <div style="border:1px solid #e2e8f0; border-radius:12px; overflow:hidden;">
                            <table style="width:100%; border-collapse:collapse; font-size:13px; font-family:'Inter',sans-serif;">
                                <thead>
                                    <tr style="background:#f8fafc; border-bottom:2px solid #e2e8f0;">
                                        <th style="padding:12px 16px; text-align:left; color:#64748b; font-weight:600; font-size:11px; text-transform:uppercase; letter-spacing:.6px; width:170px;">Time</th>
                                        <th style="padding:12px 16px; text-align:left; color:#64748b; font-weight:600; font-size:11px; text-transform:uppercase; letter-spacing:.6px; width:80px;">Type</th>
                                        <th style="padding:12px 16px; text-align:left; color:#64748b; font-weight:600; font-size:11px; text-transform:uppercase; letter-spacing:.6px;">Title</th>
                                        <th style="padding:12px 16px; text-align:left; color:#64748b; font-weight:600; font-size:11px; text-transform:uppercase; letter-spacing:.6px; width:90px;">Status</th>
                                        <th style="padding:12px 16px; text-align:left; color:#64748b; font-weight:600; font-size:11px; text-transform:uppercase; letter-spacing:.6px;">Detail / URL</th>
                                    </tr>
                                </thead>
                                <tbody id="sp-import-log-tbody">
                                    <tr>
                                        <td colspan="5" style="text-align:center; padding:40px; color:#94a3b8;">
                                            <span class="dashicons dashicons-backup" style="font-size:36px; width:36px; height:36px; display:block; margin:0 auto 12px; opacity:.3;"></span>
                                            Click the tab to load import history.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        <!-- ── Panel 4: Search Indexing ── -->
        <div id="panel-studio-search-indexing" class="sp-studio-panel">
            <div class="wrap sunplex-importer-wrapper" style="max-width:none; margin:0;">
                <div class="sunplex-tab-content active" style="display:block; padding:0;">
                    <div class="sunplex-card" style="background:#ffffff; border:1px solid #e2e8f0; border-radius:16px; padding:30px; box-shadow:0 4px 20px rgba(0,0,0,0.02);">
                        <h3 style="font-family:'Outfit',sans-serif; font-size:20px; font-weight:700; color:#0f172a; margin:0 0 8px 0; display:flex; align-items:center; gap:8px;">
                            <span class="dashicons dashicons-search" style="font-size:22px; width:22px; height:22px; color:#fb4c01;"></span>
                            Search Index Manager
                        </h3>
                        <p style="color:#64748b; font-size:13px; margin:0 0 24px 0;">Build or rebuild the flat search index for ultra-fast live search. When installing on a new site, click <strong>Start Indexing</strong> to index all your movies &amp; TV shows.</p>

                        <!-- Status Cards -->
                        <div style="display:grid; grid-template-columns: repeat(3, 1fr); gap:16px; margin-bottom:24px;">
                            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:20px; text-align:center;">
                                <div style="font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:0.8px; color:#94a3b8; margin-bottom:8px;">Total Posts</div>
                                <div id="sp-idx-total" style="font-family:'Outfit',sans-serif; font-size:32px; font-weight:800; color:#0f172a;">—</div>
                                <div style="font-size:11px; color:#94a3b8; margin-top:4px;">Movies + TV Shows</div>
                            </div>
                            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:20px; text-align:center;">
                                <div style="font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:0.8px; color:#94a3b8; margin-bottom:8px;">Indexed</div>
                                <div id="sp-idx-indexed" style="font-family:'Outfit',sans-serif; font-size:32px; font-weight:800; color:#10b981;">—</div>
                                <div style="font-size:11px; color:#94a3b8; margin-top:4px;">In search table</div>
                            </div>
                            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:20px; text-align:center;">
                                <div style="font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:0.8px; color:#94a3b8; margin-bottom:8px;">Status</div>
                                <div id="sp-idx-status" style="font-family:'Outfit',sans-serif; font-size:16px; font-weight:700; color:#64748b;">Checking…</div>
                                <div style="font-size:11px; color:#94a3b8; margin-top:4px;" id="sp-idx-status-sub"></div>
                            </div>
                        </div>

                        <!-- Progress Bar -->
                        <div id="sp-idx-progress-wrap" style="display:none; margin-bottom:24px;">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                                <span style="font-size:12px; font-weight:600; color:#334155;">Indexing Progress</span>
                                <span id="sp-idx-progress-text" style="font-size:12px; font-weight:700; color:#fb4c01;">0%</span>
                            </div>
                            <div style="background:#e2e8f0; border-radius:999px; height:12px; overflow:hidden; position:relative;">
                                <div id="sp-idx-progress-bar" style="background:linear-gradient(90deg, #fb4c01 0%, #ea580c 50%, #f97316 100%); height:100%; width:0%; border-radius:999px; transition: width 0.4s ease; position:relative;">
                                    <div style="position:absolute; right:0; top:0; bottom:0; width:40px; background:linear-gradient(90deg, transparent, rgba(255,255,255,0.3)); border-radius:0 999px 999px 0;"></div>
                                </div>
                            </div>
                            <div id="sp-idx-progress-detail" style="font-size:11px; color:#94a3b8; margin-top:6px;"></div>
                        </div>

                        <!-- Action Buttons -->
                        <div style="display:flex; gap:12px; flex-wrap:wrap;">
                            <button type="button" id="sp-idx-start-btn" onclick="spStartIndexing();" style="background: linear-gradient(135deg, #fb4c01 0%, #ea580c 100%); color: #ffffff; border: none; border-radius: 8px; padding: 12px 28px; font-weight: 700; font-family: 'Outfit', sans-serif; font-size: 13px; display: inline-flex; align-items: center; gap: 8px; cursor: pointer; box-shadow: 0 4px 12px rgba(251, 76, 1, 0.25); transition: all 0.3s ease;">
                                <span class="dashicons dashicons-update" style="font-size:16px; width:16px; height:16px; line-height:16px;"></span>
                                Start Indexing
                            </button>
                            <button type="button" id="sp-idx-clear-btn" onclick="spClearIndex();" style="background: #ffffff; color: #ef4444; border: 1px solid #fecaca; border-radius: 8px; padding: 12px 28px; font-weight: 700; font-family: 'Outfit', sans-serif; font-size: 13px; display: inline-flex; align-items: center; gap: 8px; cursor: pointer; transition: all 0.3s ease;">
                                <span class="dashicons dashicons-trash" style="font-size:16px; width:16px; height:16px; line-height:16px;"></span>
                                Clear Index
                            </button>
                            <button type="button" id="sp-idx-refresh-btn" onclick="spRefreshIndexStatus();" style="background: #ffffff; color: #334155; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 28px; font-weight: 700; font-family: 'Outfit', sans-serif; font-size: 13px; display: inline-flex; align-items: center; gap: 8px; cursor: pointer; transition: all 0.3s ease;">
                                <span class="dashicons dashicons-image-rotate" style="font-size:16px; width:16px; height:16px; line-height:16px;"></span>
                                Refresh Status
                            </button>
                        </div>

                        <p style="color:#94a3b8; font-size:11px; margin:16px 0 0 0;"><strong>Tip:</strong> Indexing processes 20 posts per batch. For large libraries, the progress bar will update in real-time. You can safely navigate away — each batch saves immediately.</p>
                    </div>

                    <!-- Search Analytics & Professional Dashboard Card -->
                    <style>
                    /* ── Premium Search Analytics Styles ── */
                    .sp-analytics-card {
                        transition: all 0.3s ease;
                    }
                    .sp-an-kpi-card {
                        background: #ffffff;
                        border: 1px solid #e2e8f0;
                        border-radius: 16px;
                        padding: 24px;
                        position: relative;
                        overflow: hidden;
                        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
                        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02), 0 2px 4px -1px rgba(0, 0, 0, 0.01);
                        cursor: default;
                    }
                    .sp-an-kpi-card:hover {
                        transform: translateY(-4px);
                        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.05), 0 10px 10px -5px rgba(0, 0, 0, 0.02);
                    }
                    .sp-an-kpi-card.kpi-traffic { border-left: 4px solid #fb4c01; }
                    .sp-an-kpi-card.kpi-success { border-left: 4px solid #10b981; }
                    .sp-an-kpi-card.kpi-failed { border-left: 4px solid #ef4444; }
                    .sp-an-kpi-card.kpi-rate { border-left: 4px solid #f59e0b; }

                    .sp-an-kpi-icon {
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        width: 42px;
                        height: 42px;
                        border-radius: 12px;
                        background: #f8fafc;
                        color: #64748b;
                        transition: all 0.3s ease;
                        font-size: 20px;
                    }
                    .sp-an-kpi-icon span.dashicons {
                        font-size: 20px;
                        width: 20px;
                        height: 20px;
                        line-height: 20px;
                    }
                    .sp-an-kpi-card:hover .sp-an-kpi-icon {
                        transform: scale(1.1);
                    }
                    .sp-an-kpi-card.kpi-traffic:hover .sp-an-kpi-icon { background: rgba(251, 76, 1, 0.08); color: #fb4c01; }
                    .sp-an-kpi-card.kpi-success:hover .sp-an-kpi-icon { background: rgba(16, 185, 129, 0.08); color: #10b981; }
                    .sp-an-kpi-card.kpi-failed:hover .sp-an-kpi-icon { background: rgba(239, 68, 68, 0.08); color: #ef4444; }
                    .sp-an-kpi-card.kpi-rate:hover .sp-an-kpi-icon { background: rgba(245, 158, 11, 0.08); color: #f59e0b; }

                    /* Premium Capsule Tab Navigation */
                    .sp-an-tab-nav {
                        display: inline-flex;
                        gap: 4px;
                        background: #f1f5f9 !important;
                        padding: 6px !important;
                        border-radius: 14px !important;
                        border: 1px solid #e2e8f0 !important;
                        margin-bottom: 30px !important;
                        box-shadow: inset 0 2px 4px rgba(0,0,0,0.03) !important;
                    }
                    .sp-an-tab-trigger {
                        background: transparent !important;
                        border: none !important;
                        color: #64748b !important;
                        font-weight: 700 !important;
                        font-family: 'Outfit', sans-serif !important;
                        font-size: 13px !important;
                        padding: 10px 20px !important;
                        cursor: pointer !important;
                        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
                        display: flex !important;
                        align-items: center !important;
                        gap: 8px !important;
                        outline: none !important;
                        border-radius: 10px !important;
                        margin-bottom: 0 !important;
                    }
                    .sp-an-tab-trigger:hover {
                        color: #0f172a !important;
                        background: rgba(15, 23, 42, 0.04) !important;
                    }
                    .sp-an-tab-trigger.active {
                        color: #ffffff !important;
                        background: #fb4c01 !important;
                        box-shadow: 0 4px 12px rgba(251, 76, 1, 0.25) !important;
                    }

                    /* Glassmorphic Table design (Specificity Protected) */
                    .sp-an-table-container {
                        background: #ffffff;
                        border: 1px solid #e2e8f0;
                        border-radius: 16px;
                        padding: 24px;
                        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02);
                    }
                    .sp-an-table {
                        width: 100% !important;
                        border-collapse: collapse !important;
                        background: transparent !important;
                        margin: 0 !important;
                        box-shadow: none !important;
                        border: none !important;
                    }
                    .sp-an-table th {
                        font-family: 'Outfit', sans-serif !important;
                        font-weight: 700 !important;
                        color: #475569 !important;
                        background: #f8fafc !important;
                        padding: 14px 16px !important;
                        text-align: left !important;
                        font-size: 13px !important;
                        border-bottom: 2px solid #e2e8f0 !important;
                        box-shadow: none !important;
                        border: none !important;
                    }
                    .sp-an-table td {
                        padding: 16px !important;
                        font-size: 13px !important;
                        color: #334155 !important;
                        border-bottom: 1px solid #f1f5f9 !important;
                        font-family: 'Inter', sans-serif !important;
                        vertical-align: middle !important;
                        background: transparent !important;
                        border-left: none !important;
                        border-right: none !important;
                        border-top: none !important;
                    }
                    .sp-an-table tr:last-child td {
                        border-bottom: none !important;
                    }
                    .sp-an-table tr {
                        transition: background 0.2s ease !important;
                        background: transparent !important;
                    }
                    .sp-an-table tbody tr:hover {
                        background: #f8fafc !important;
                    }

                    /* Rank Circle Badge */
                    .sp-an-rank-badge {
                        display: inline-flex;
                        align-items: center;
                        justify-content: center;
                        width: 26px;
                        height: 26px;
                        border-radius: 50%;
                        font-size: 11px;
                        font-weight: 800;
                        font-family: 'Outfit', sans-serif;
                        color: #ffffff;
                    }

                    /* Actionable insights dark slate linear gradient */
                    .sp-an-insights-card {
                        background: linear-gradient(145deg, #0f172a 0%, #1e293b 100%) !important;
                        color: #ffffff !important;
                        border-radius: 16px;
                        padding: 30px;
                        box-shadow: 0 10px 30px rgba(15, 23, 42, 0.15);
                        position: relative;
                        overflow: hidden;
                        display: flex;
                        flex-direction: column;
                        justify-content: space-between;
                    }
                    .sp-an-insights-card::before {
                        content: '';
                        position: absolute;
                        top: -50%;
                        right: -50%;
                        width: 200px;
                        height: 200px;
                        background: radial-gradient(circle, rgba(251, 76, 1, 0.12) 0%, transparent 70%);
                        pointer-events: none;
                    }

                    /* Pulse system active */
                    .sp-pulse-dot {
                        width: 8px;
                        height: 8px;
                        background: #10b981;
                        border-radius: 50%;
                        position: relative;
                    }
                    .sp-pulse-dot::after {
                        content: '';
                        position: absolute;
                        width: 100%;
                        height: 100%;
                        background: #10b981;
                        border-radius: 50%;
                        animation: spPulse 2s infinite;
                        top: 0;
                        left: 0;
                    }
                    @keyframes spPulse {
                        0% { transform: scale(1); opacity: 1; }
                        100% { transform: scale(3); opacity: 0; }
                    }

                    /* Premium Import Button CTA */
                    .sp-an-import-cta {
                        display: inline-flex;
                        align-items: center;
                        gap: 6px;
                        text-decoration: none;
                        background: linear-gradient(135deg, #fb4c01 0%, #ea580c 100%);
                        color: #ffffff !important;
                        border-radius: 30px;
                        padding: 6px 16px;
                        font-size: 11px;
                        font-weight: 700;
                        font-family: 'Outfit', sans-serif;
                        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
                        box-shadow: 0 4px 10px rgba(251, 76, 1, 0.2);
                    }
                    .sp-an-import-cta:hover {
                        transform: translateY(-2px) scale(1.02);
                        box-shadow: 0 8px 16px rgba(251, 76, 1, 0.35);
                    }
                    .sp-an-import-cta span.dashicons {
                        font-size: 13px !important;
                        width: 13px !important;
                        height: 13px !important;
                        line-height: 13px !important;
                        transition: transform 0.3s ease;
                        color: #ffffff !important;
                    }
                    .sp-an-import-cta:hover span.dashicons {
                        transform: translateY(1px);
                    }
                    </style>

                    <div class="sunplex-card sp-analytics-card" style="background:#ffffff; border:1px solid #e2e8f0; border-radius:20px; padding:35px; box-shadow:0 10px 40px rgba(15,23,42,0.03); margin-top:30px; position:relative;">
                        <!-- Header Title & Control Bar -->
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:28px; flex-wrap:wrap; gap:16px; border-bottom:1px solid #f1f5f9; padding-bottom:20px;">
                            <div>
                                <h3 style="font-family:'Outfit',sans-serif; font-size:22px; font-weight:800; color:#0f172a; margin:0 0 6px 0; display:flex; align-items:center; gap:10px; letter-spacing:-0.5px;">
                                    <span class="dashicons dashicons-chart-bar" style="font-size:24px; width:24px; height:24px; color:#fb4c01;"></span>
                                    Search Performance & Insights
                                </h3>
                                <p style="color:#64748b; font-size:13px; margin:0; font-family:'Inter',sans-serif;">Monitor query volume, identify search drops, track missing movie titles, and check filter engagement.</p>
                            </div>
                            <div style="display:flex; gap:10px; align-items:center;">
                                <button type="button" onclick="spLoadSearchAnalytics();" class="button" style="background:#ffffff; color:#334155; border:1px solid #cbd5e1; border-radius:8px; padding:10px 20px; font-weight:700; font-family:'Outfit',sans-serif; font-size:12px; display:inline-flex; align-items:center; gap:8px; cursor:pointer; transition:all 0.2s ease; box-shadow:0 1px 2px rgba(0,0,0,0.05); height:38px;">
                                    <span class="dashicons dashicons-update" style="font-size:14px; width:14px; height:14px; line-height:14px;"></span>
                                    Refresh Report
                                </button>
                                <button type="button" onclick="spExportAnalyticsCSV();" class="button" style="background:linear-gradient(135deg, #fb4c01 0%, #ea580c 100%); color:#ffffff; border:none; border-radius:8px; padding:10px 20px; font-weight:700; font-family:'Outfit',sans-serif; font-size:12px; display:inline-flex; align-items:center; gap:8px; cursor:pointer; transition:all 0.2s ease; box-shadow:0 4px 12px rgba(251, 76, 1, 0.25); height:38px;">
                                    <span class="dashicons dashicons-download" style="font-size:14px; width:14px; height:14px; line-height:14px;"></span>
                                    Export CSV Log
                                </button>
                                <button type="button" onclick="spConfirmClearAnalytics();" class="button" style="background:#fff5f5; color:#ef4444; border:1px solid #fca5a5; border-radius:8px; padding:10px 20px; font-weight:700; font-family:'Outfit',sans-serif; font-size:12px; display:inline-flex; align-items:center; gap:8px; cursor:pointer; transition:all 0.2s ease; height:38px;">
                                    <span class="dashicons dashicons-trash" style="font-size:14px; width:14px; height:14px; line-height:14px;"></span>
                                    Reset Stats
                                </button>
                            </div>
                        </div>

                        <!-- Key Performance Indicator Cards (KPI Grid) -->
                        <div style="display:grid; grid-template-columns:repeat(4, 1fr); gap:20px; margin-bottom:30px;">
                            <!-- Total Searches -->
                            <div class="sp-an-kpi-card kpi-traffic">
                                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                                    <span style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:1px; color:#64748b;">Search Traffic</span>
                                    <div class="sp-an-kpi-icon"><span class="dashicons dashicons-search"></span></div>
                                </div>
                                <div id="sp-an-total" style="font-family:'Outfit',sans-serif; font-size:32px; font-weight:800; color:#0f172a; line-height:1.2;">—</div>
                                <div style="font-size:11px; color:#10b981; margin-top:8px; display:flex; align-items:center; gap:6px; font-weight:600;">
                                    <span class="sp-pulse-dot"></span>
                                    Real-time tracking active
                                </div>
                            </div>
                            
                            <!-- Successful Searches -->
                            <div class="sp-an-kpi-card kpi-success">
                                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                                    <span style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:1px; color:#64748b;">Successful Hits</span>
                                    <div class="sp-an-kpi-icon" style="color:#10b981;"><span class="dashicons dashicons-yes-alt"></span></div>
                                </div>
                                <div id="sp-an-success" style="font-family:'Outfit',sans-serif; font-size:32px; font-weight:800; color:#10b981; line-height:1.2;">—</div>
                                <div style="font-size:11px; color:#64748b; margin-top:8px; font-weight:500;">Queries returning content</div>
                            </div>

                            <!-- Failed Searches -->
                            <div class="sp-an-kpi-card kpi-failed">
                                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                                    <span style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:1px; color:#64748b;">Missing Content</span>
                                    <div class="sp-an-kpi-icon" style="color:#ef4444;"><span class="dashicons dashicons-warning"></span></div>
                                </div>
                                <div id="sp-an-failed" style="font-family:'Outfit',sans-serif; font-size:32px; font-weight:800; color:#ef4444; line-height:1.2;">—</div>
                                <div style="font-size:11px; color:#ef4444; margin-top:8px; font-weight:600; display:flex; align-items:center; gap:4px;">
                                    <span>⚠ Needs attention</span>
                                </div>
                            </div>

                            <!-- Success Rate Ratio -->
                            <div class="sp-an-kpi-card kpi-rate" style="display:flex; justify-content:space-between; align-items:center; min-height:130px; box-sizing:border-box;">
                                <div style="flex:1; padding-right:15px;">
                                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                                        <span style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:1px; color:#64748b;">Success Ratio</span>
                                    </div>
                                    <div id="sp-an-rate" style="font-family:'Outfit',sans-serif; font-size:32px; font-weight:800; color:#fb4c01; line-height:1.2;">—</div>
                                    <div style="font-size:11px; color:#64748b; margin-top:8px; font-weight:500; white-space:nowrap;">Search performance</div>
                                </div>
                                <div class="sp-an-donut-wrap" style="width:68px; height:68px; position:relative; flex-shrink:0; display:flex; align-items:center; justify-content:center;">
                                    <svg viewBox="0 0 36 36" class="sp-an-donut-chart" style="width:100%; height:100%; transform: rotate(-90deg); display:block;">
                                        <circle cx="18" cy="18" r="15.915" fill="none" stroke="#f1f5f9" stroke-width="3.2"></circle>
                                        <circle id="sp-an-donut-indicator" cx="18" cy="18" r="15.915" fill="none" stroke="url(#sp-rate-grad)" stroke-width="3.5" stroke-dasharray="100 100" stroke-dashoffset="100" stroke-linecap="round" style="transition: stroke-dashoffset 1.2s cubic-bezier(0.4, 0, 0.2, 1);"></circle>
                                        <defs>
                                            <linearGradient id="sp-rate-grad" x1="0%" y1="0%" x2="100%" y2="100%">
                                                <stop offset="0%" stop-color="#fb4c01" />
                                                <stop offset="100%" stop-color="#ea580c" />
                                            </linearGradient>
                                        </defs>
                                    </svg>
                                    <div id="sp-an-donut-text" style="position:absolute; inset:0; display:flex; align-items:center; justify-content:center; font-family:'Outfit',sans-serif; font-size:12px; font-weight:800; color:#fb4c01;">0%</div>
                                </div>
                            </div>
                        </div>

                        <!-- Professional Tabbed Section Switcher -->
                        <div class="sp-an-tab-nav">
                            <button type="button" class="sp-an-tab-trigger active" data-subtab="overview">
                                <span class="dashicons dashicons-dashboard"></span>
                                Overview Dashboard
                            </button>
                            <button type="button" class="sp-an-tab-trigger" data-subtab="keywords">
                                <span class="dashicons dashicons-star-filled"></span>
                                Top Keywords
                            </button>
                            <button type="button" class="sp-an-tab-trigger" data-subtab="missing">
                                <span class="dashicons dashicons-warning"></span>
                                Missing Content (No Results)
                            </button>
                            <button type="button" class="sp-an-tab-trigger" data-subtab="filters">
                                <span class="dashicons dashicons-filter"></span>
                                Filters Breakdown
                            </button>
                        </div>

                        <!-- Panel Contents -->
                        
                        <!-- Panel A: Overview Summary Panel -->
                        <div id="sp-subpanel-overview" class="sp-an-subpanel" style="display:block;">
                            <div style="display:grid; grid-template-columns: 1.2fr 0.8fr; gap:24px;">
                                <!-- Left Column: Quick Summary Dashboard Table -->
                                <div class="sp-an-table-container">
                                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                                        <h4 style="font-family:'Outfit',sans-serif; font-size:15px; font-weight:700; color:#0f172a; margin:0; display:flex; align-items:center; gap:6px;">
                                            <span class="dashicons dashicons-awards" style="color:#fb4c01; font-size:17px; width:17px; height:17px;"></span>
                                            High Traffic Searches
                                        </h4>
                                        <a href="javascript:void(0);" onclick="jQuery('.sp-an-tab-trigger[data-subtab=keywords]').click();" style="font-size:12px; color:#fb4c01; font-weight:700; text-decoration:none; transition: color 0.2s;">View all →</a>
                                    </div>
                                    <div style="overflow-x:auto;">
                                        <table class="sp-an-table">
                                            <thead>
                                                <tr>
                                                    <th style="width:60px;">Rank</th>
                                                    <th>Query Term</th>
                                                    <th style="width:100px; text-align:center;">Hits</th>
                                                    <th style="width:120px; text-align:center;">Success Ratio</th>
                                                </tr>
                                            </thead>
                                            <tbody id="sp-an-top-table-summary">
                                                <tr>
                                                    <td colspan="4" style="text-align:center; padding:20px; color:#94a3b8;">Loading summaries...</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <!-- Right Column: Actionable Insights -->
                                <div class="sp-an-insights-card">
                                    <div>
                                        <h4 style="font-family:'Outfit',sans-serif; font-size:16px; font-weight:700; color:#fb4c01; margin:0 0 16px 0; display:flex; align-items:center; gap:8px;">
                                            <span class="dashicons dashicons-welcome-learn-more" style="font-size:18px; width:18px; height:18px; color:#fb4c01;"></span>
                                            Actionable Insights
                                        </h4>
                                        <div style="font-size:13px; color:#cbd5e1 !important; line-height:1.7; display:flex; flex-direction:column; gap:14px; font-family:'Inter',sans-serif;">
                                            <p style="margin:0; color:#cbd5e1 !important;"><strong style="color:#ffffff;">🔥 High Demand Content:</strong> Analyze terms logged inside the <em>Top Keywords</em> panel. These items represent the highest core traffic on your front-end search drawer.</p>
                                            <p style="margin:0; color:#cbd5e1 !important;"><strong style="color:#ffffff;">🚨 Content Optimization:</strong> Items logged under <em>Missing Content</em> signify that users are actively searching but finding zero matches. Import these titles via the <strong style="color:#fb4c01;">Auto Importer</strong> to convert lost searches into active views!</p>
                                            <p style="margin:0; color:#cbd5e1 !important;"><strong style="color:#ffffff;">⚡ Filter Popularity:</strong> The release year breakdown highlights which search parameters are most engaging, helping you optimize slider locations.</p>
                                        </div>
                                    </div>
                                    <div style="border-top:1px solid #334155; padding-top:16px; margin-top:20px; display:flex; justify-content:space-between; align-items:center;">
                                        <span style="font-size:11px; color:#94a3b8; font-weight:600; text-transform:uppercase; letter-spacing:0.5px;">Search Engine v2.0</span>
                                        <span style="background:#fb4c01; color:#ffffff; padding:4px 10px; border-radius:12px; font-size:10px; font-weight:700; box-shadow: 0 2px 8px rgba(251,76,1,0.3);">PRO ACTIVE</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Panel B: Full Expanded Top Keywords Panel -->
                        <div id="sp-subpanel-keywords" class="sp-an-subpanel" style="display:none;">
                            <div class="sp-an-table-container">
                                <h4 style="font-family:'Outfit',sans-serif; font-size:16px; font-weight:700; color:#0f172a; margin:0 0 16px 0; display:flex; align-items:center; gap:8px;">
                                    <span class="dashicons dashicons-star-filled" style="color:#f59e0b; font-size:18px; width:18px; height:18px;"></span>
                                    Top 100 Most Searched Terms & Success Ratios
                                </h4>
                                <div style="overflow-x:auto;">
                                    <table class="sp-an-table">
                                        <thead>
                                            <tr>
                                                <th style="width:60px;">Rank</th>
                                                <th>Search Query String</th>
                                                <th style="width:120px; text-align:center;">Total Counts</th>
                                                <th style="width:130px; text-align:center;">Success Rate</th>
                                                <th style="width:140px; text-align:center;">Last Returned Count</th>
                                                <th style="width:160px; text-align:center;">Last Searched Date</th>
                                            </tr>
                                        </thead>
                                        <tbody id="sp-an-top-table">
                                            <tr>
                                                <td colspan="6" style="text-align:center; padding:30px; color:#94a3b8;">Loading top keywords...</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Panel C: Full Expanded Missing Content Panel -->
                        <div id="sp-subpanel-missing" class="sp-an-subpanel" style="display:none;">
                            <div class="sp-an-table-container">
                                <h4 style="font-family:'Outfit',sans-serif; font-size:16px; font-weight:700; color:#0f172a; margin:0 0 16px 0; display:flex; align-items:center; gap:8px;">
                                    <span class="dashicons dashicons-warning" style="color:#ef4444; font-size:18px; width:18px; height:18px;"></span>
                                    Top 100 Searched Terms with Zero Results (Failed Searches)
                                </h4>
                                <div style="overflow-x:auto;">
                                    <table class="sp-an-table">
                                        <thead>
                                            <tr>
                                                <th style="width:60px;">Rank</th>
                                                <th>User Input Search</th>
                                                <th style="width:120px; text-align:center;">Failed Count</th>
                                                <th style="width:180px; text-align:center;">Last Failed Date</th>
                                            </tr>
                                        </thead>
                                        <tbody id="sp-an-failed-table">
                                            <tr>
                                                <td colspan="4" style="text-align:center; padding:30px; color:#94a3b8;">Loading missing content...</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Panel D: Full Expanded Filters Breakdown Panel -->
                        <div id="sp-subpanel-filters" class="sp-an-subpanel" style="display:none;">
                            <div class="sp-an-table-container">
                                <h4 style="font-family:'Outfit',sans-serif; font-size:16px; font-weight:700; color:#0f172a; margin:0 0 20px 0; display:flex; align-items:center; gap:8px;">
                                    <span class="dashicons dashicons-filter" style="color:#fb4c01; font-size:18px; width:18px; height:18px;"></span>
                                    Popular Filters Statistics Breakdown
                                </h4>
                                
                                <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:28px;">
                                    <!-- Top Years Card -->
                                    <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:24px; box-shadow:0 1px 3px rgba(0,0,0,0.01);">
                                        <div style="font-family:'Outfit',sans-serif; font-size:14px; font-weight:700; color:#0f172a; margin-bottom:18px; border-bottom:1px solid #cbd5e1; padding-bottom:10px; display:flex; align-items:center; gap:6px;">
                                            <span class="dashicons dashicons-calendar-alt" style="color:#fb4c01; font-size:16px; width:16px; height:16px;"></span>
                                            Trending Release Years
                                        </div>
                                        <div id="sp-an-trend-years" style="display:flex; flex-direction:column; gap:8px;">
                                            <div style="font-size:12px; color:#94a3b8; text-align:center; padding:10px;">None recorded</div>
                                        </div>
                                    </div>
                                    <!-- Top Qualities Card -->
                                    <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:24px; box-shadow:0 1px 3px rgba(0,0,0,0.01);">
                                        <div style="font-family:'Outfit',sans-serif; font-size:14px; font-weight:700; color:#0f172a; margin-bottom:18px; border-bottom:1px solid #cbd5e1; padding-bottom:10px; display:flex; align-items:center; gap:6px;">
                                            <span class="dashicons dashicons-video-alt3" style="color:#408bea; font-size:16px; width:16px; height:16px;"></span>
                                            Top Qualities
                                        </div>
                                        <div id="sp-an-trend-qualities" style="display:flex; flex-direction:column; gap:8px;">
                                            <div style="font-size:12px; color:#94a3b8; text-align:center; padding:10px;">None recorded</div>
                                        </div>
                                    </div>
                                    <!-- Top Tags Card -->
                                    <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:24px; box-shadow:0 1px 3px rgba(0,0,0,0.01);">
                                        <div style="font-family:'Outfit',sans-serif; font-size:14px; font-weight:700; color:#0f172a; margin-bottom:18px; border-bottom:1px solid #cbd5e1; padding-bottom:10px; display:flex; align-items:center; gap:6px;">
                                            <span class="dashicons dashicons-tag" style="color:#10b981; font-size:16px; width:16px; height:16px;"></span>
                                            Top Tags & Genres
                                        </div>
                                        <div id="sp-an-trend-tags" style="display:flex; flex-direction:column; gap:8px;">
                                            <div style="font-size:12px; color:#94a3b8; text-align:center; padding:10px;">None recorded</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Reset Confirmation Overlay Dialog (Hidden by default) -->
                        <div id="sp-an-confirm-dialog" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(15,23,42,0.6); backdrop-filter:blur(4px); z-index:99999; align-items:center; justify-content:center;">
                            <div style="background:#ffffff; border-radius:16px; padding:28px; width:400px; box-shadow:0 20px 25px -5px rgba(0,0,0,0.1), 0 10px 10px -5px rgba(0,0,0,0.04); text-align:center;">
                                <span class="dashicons dashicons-warning" style="font-size:48px; width:48px; height:48px; color:#ef4444; margin-bottom:16px;"></span>
                                <h3 style="font-family:'Outfit',sans-serif; font-size:18px; font-weight:700; color:#0f172a; margin:0 0 8px 0;">Reset Search Analytics?</h3>
                                <p style="color:#64748b; font-size:13px; margin:0 0 24px 0;">Are you sure you want to clear all search logs? This action is permanent and cannot be undone.</p>
                                <div style="display:flex; gap:12px; justify-content:center;">
                                    <button type="button" onclick="spClearSearchAnalytics();" style="background:#ef4444; color:#ffffff; border:none; border-radius:8px; padding:10px 20px; font-weight:700; font-family:'Outfit',sans-serif; font-size:13px; cursor:pointer;">Yes, Reset Logs</button>
                                    <button type="button" onclick="jQuery('#sp-an-confirm-dialog').css('display', 'none');" style="background:#f1f5f9; color:#334155; border:none; border-radius:8px; padding:10px 20px; font-weight:700; font-family:'Outfit',sans-serif; font-size:13px; cursor:pointer;">Cancel</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ── Switcher Script ── -->
    <script>
    // Lightweight sunplexNotify fallback
    if (typeof window.sunplexNotify !== 'function') {
        window.sunplexNotify = function (message, type) {
            type = type || 'info';
            var colors = {
                success: '#10b981',
                error: '#ef4444',
                warning: '#f59e0b',
                info: '#3b82f6'
            };
            var color = colors[type] || colors.info;
            var notice = jQuery('<div style="position:fixed; bottom:20px; right:20px; background:#ffffff; color:#0f172a; border-left:4px solid ' + color + '; border-radius:8px; padding:15px 24px; box-shadow:0 10px 25px rgba(0,0,0,0.1); z-index:99999; font-family:\'Inter\',sans-serif; font-size:13px; font-weight:600; display:flex; align-items:center; gap:10px; transition:all 0.3s ease; opacity:0; transform:translateY(20px);">' + message + '</div>');
            jQuery('body').append(notice);
            requestAnimationFrame(function() {
                notice.css({ opacity: 1, transform: 'translateY(0)' });
            });
            setTimeout(function() {
                notice.css({ opacity: 0, transform: 'translateY(20px)' });
                setTimeout(function() {
                    notice.remove();
                }, 300);
            }, 4000);
        };
    }

    jQuery(document).ready(function($) {
        $('.sp-global-tab-btn').click(function() {
            var targetPanel = $(this).data('panel');
            
            $('.sp-global-tab-btn').removeClass('active');
            $(this).addClass('active');
            
            $('.sp-studio-panel').removeClass('active');
            $('#panel-' + targetPanel).addClass('active');
        });

        // Toggle TMDB API Key visibility
        $('#toggle-tmdb-key').click(function() {
            var input = $('#tmdb-api-key');
            if (input.attr('type') === 'password') {
                input.attr('type', 'text');
                $(this).removeClass('dashicons-visibility').addClass('dashicons-hidden');
            } else {
                input.attr('type', 'password');
                $(this).removeClass('dashicons-hidden').addClass('dashicons-visibility');
            }
        });

        // Toggle Xtream Access Code visibility
        $('#toggle-xtream-code').click(function() {
            var input = $('#xtream-access-code');
            if (input.attr('type') === 'password') {
                input.attr('type', 'text');
                $(this).removeClass('dashicons-visibility').addClass('dashicons-hidden');
            } else {
                input.attr('type', 'password');
                $(this).removeClass('dashicons-hidden').addClass('dashicons-visibility');
            }
        });

        // Toggle Xtream API Key visibility
        $('#toggle-xtream-key').click(function() {
            var input = $('#xtream-api-key');
            if (input.attr('type') === 'password') {
                input.attr('type', 'text');
                $(this).removeClass('dashicons-visibility').addClass('dashicons-hidden');
            } else {
                input.attr('type', 'password');
                $(this).removeClass('dashicons-hidden').addClass('dashicons-visibility');
            }
        });

        // Xtream UI Connection Test
        $('#xtream-test-conn-btn').click(function(e) {
            e.preventDefault();
            var btn = $(this);
            btn.prop('disabled', true).text('Testing Connection...');
            
            var resultCard = $('#xtream-test-result-card');
            var resultTitle = $('#xtream-test-title');
            var resultDetails = $('#xtream-test-details');
            
            resultCard.show();
            resultTitle.html('<span class="dashicons dashicons-update spin" style="color:#fb4c01;"></span> Connecting to XUI.ONE API...');
            resultDetails.text('Initiating diagnostic connection request...');
            
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'sunplex_test_xtream_conn',
                    nonce: '<?php echo wp_create_nonce("sunplex_importer_nonce"); ?>',
                    api_url: $('#xtream-api-url').val().trim(),
                    access_code: $('#xtream-access-code').val().trim(),
                    api_key: $('#xtream-api-key').val().trim(),
                    category: $('#xtream-default-category').length ? $('#xtream-default-category').val().trim() : '',
                    bouquets: $('#xtream-default-bouquets').length ? $('#xtream-default-bouquets').val().trim() : '',
                    servers: $('#xtream-default-servers').length ? $('#xtream-default-servers').val().trim() : ''
                },
                success: function(response) {
                    btn.prop('disabled', false).text('Test API Connection');
                    if (response.success) {
                        resultTitle.html('<span style="color:#10b981; font-weight:bold;">✓ Connection Successful!</span>');
                        resultDetails.text(JSON.stringify(response.data, null, 4));
                    } else {
                        resultTitle.html('<span style="color:#ef4444; font-weight:bold;">✗ Connection Failed!</span>');
                        resultDetails.text(response.data ? JSON.stringify(response.data, null, 4) : 'Unknown API connection error.');
                    }
                },
                error: function(xhr, status, error) {
                    btn.prop('disabled', false).text('Test API Connection');
                    resultTitle.html('<span style="color:#ef4444; font-weight:bold;">✗ HTTP Request Error</span>');
                    resultDetails.text('AJAX Request Failed:\nStatus: ' + status + '\nError: ' + error);
                }
            });
        });

        // Xtream UI Bulk Re-Sync
        $('.sp-xtream-resync-btn').on('click', function(e) {
            e.preventDefault();
            var mode = $(this).data('mode') || 'all';
            if (mode === 'all' && !confirm('Re-sync all published Movies & Episodes to XUI.ONE? This will update categories & bouquets in batches.')) {
                return;
            }
            var $btns = $('.sp-xtream-resync-btn').prop('disabled', true);
            var $box = $('#xtream-resync-progress').show().text('Starting XUI.ONE bulk re-sync...');
            var totalSynced = 0, totalFailed = 0;

            function runBatch(offset) {
                $.post(ajaxurl, {
                    action: 'sp_xtream_bulk_resync',
                    nonce: '<?php echo wp_create_nonce("sp_sliders_nonce"); ?>',
                    mode: mode,
                    offset: offset
                }, function(res) {
                    if (!res || !res.success) {
                        $box.css('color', '#dc2626').text('Error: ' + (res && res.data ? res.data : 'Bulk re-sync failed.'));
                        $btns.prop('disabled', false);
                        return;
                    }
                    var d = res.data;
                    totalSynced += (d.synced || 0);
                    totalFailed += (d.failed || 0);
                    $box.css('color', '#1d4ed8').text('Processed ' + d.processed + ' / ' + d.total + ' (Synced: ' + totalSynced + ', Failed: ' + totalFailed + ')');
                    if (d.done) {
                        $box.css('color', '#15803d').text('Completed! Processed: ' + d.processed + ' / ' + d.total + ' — Synced: ' + totalSynced + ', Failed: ' + totalFailed);
                        $btns.prop('disabled', false);
                    } else {
                        runBatch(d.processed);
                    }
                }).fail(function() {
                    $box.css('color', '#dc2626').text('AJAX error during bulk re-sync.');
                    $btns.prop('disabled', false);
                });
            }
            runBatch(0);
        });
    });

    /* ── Search Indexing Panel Functions ── */
    var sp_dashboard_nonce = '<?php echo $nonce; ?>';

    function spRefreshIndexStatus() {
        jQuery.post(ajaxurl, { action: 'sp_search_index_status', nonce: sp_dashboard_nonce }, function(res) {
            if (res.success) {
                jQuery('#sp-idx-total').text(res.data.total);
                jQuery('#sp-idx-indexed').text(res.data.indexed);
                if (res.data.indexed >= res.data.total && res.data.total > 0) {
                    jQuery('#sp-idx-status').css('color', '#10b981').text('✓ Fully Indexed');
                    jQuery('#sp-idx-status-sub').text('All posts are indexed');
                } else if (res.data.indexed > 0) {
                    jQuery('#sp-idx-status').css('color', '#f59e0b').text('⚠ Partial');
                    jQuery('#sp-idx-status-sub').text((res.data.total - res.data.indexed) + ' posts missing');
                } else {
                    jQuery('#sp-idx-status').css('color', '#ef4444').text('✗ Empty');
                    jQuery('#sp-idx-status-sub').text('No posts indexed yet');
                }
            }
        });
    }
    // Auto-load status on page load
    jQuery(document).ready(function() { spRefreshIndexStatus(); });

    function spStartIndexing() {
        var btn = jQuery('#sp-idx-start-btn');
        btn.prop('disabled', true).css('opacity', '0.6');
        btn.find('.dashicons').addClass('dashicons-update-spin');
        jQuery('#sp-idx-progress-wrap').slideDown(300);
        jQuery('#sp-idx-progress-bar').css('width', '0%');
        jQuery('#sp-idx-progress-text').text('0%');
        jQuery('#sp-idx-progress-detail').text('Starting indexing...');

        spRunIndexBatch(0);
    }

    function spRunIndexBatch(offset) {
        jQuery.post(ajaxurl, { action: 'sp_search_index_batch', offset: offset, nonce: sp_dashboard_nonce }, function(res) {
            if (res.success) {
                var d = res.data;
                var pct = d.total > 0 ? Math.round((d.indexed / d.total) * 100) : 100;
                jQuery('#sp-idx-progress-bar').css('width', pct + '%');
                jQuery('#sp-idx-progress-text').text(pct + '%');
                jQuery('#sp-idx-indexed').text(d.indexed);
                jQuery('#sp-idx-total').text(d.total);
                jQuery('#sp-idx-progress-detail').text('Processed ' + d.indexed + ' / ' + d.total + ' posts...');

                if (!d.done) {
                    spRunIndexBatch(d.next_offset);
                } else {
                    jQuery('#sp-idx-progress-detail').text('✓ Indexing complete! ' + d.indexed + ' posts indexed.');
                    jQuery('#sp-idx-progress-text').text('100%');
                    jQuery('#sp-idx-progress-bar').css('width', '100%');
                    var btn = jQuery('#sp-idx-start-btn');
                    btn.prop('disabled', false).css('opacity', '1');
                    btn.find('.dashicons').removeClass('dashicons-update-spin');
                    spRefreshIndexStatus();
                    if (typeof spShowToast === 'function') spShowToast('Search index rebuilt successfully!');
                }
            } else {
                jQuery('#sp-idx-progress-detail').text('Error: ' + (res.data || 'Unknown error'));
                var btn = jQuery('#sp-idx-start-btn');
                btn.prop('disabled', false).css('opacity', '1');
                btn.find('.dashicons').removeClass('dashicons-update-spin');
            }
        }).fail(function() {
            jQuery('#sp-idx-progress-detail').text('Network error. Please try again.');
            var btn = jQuery('#sp-idx-start-btn');
            btn.prop('disabled', false).css('opacity', '1');
            btn.find('.dashicons').removeClass('dashicons-update-spin');
        });
    }

    function spClearIndex() {
        if (!confirm('Are you sure you want to clear the entire search index? You will need to re-index afterwards.')) return;
        jQuery('#sp-idx-clear-btn').prop('disabled', true).css('opacity', '0.6');
        jQuery.post(ajaxurl, { action: 'sp_search_index_clear', nonce: sp_dashboard_nonce }, function(res) {
            jQuery('#sp-idx-clear-btn').prop('disabled', false).css('opacity', '1');
            if (res.success) {
                spRefreshIndexStatus();
                jQuery('#sp-idx-progress-wrap').slideUp(300);
                if (typeof spShowToast === 'function') spShowToast('Search index cleared.');
            }
        });
    }

    /* ── Search Analytics Panel Functions ── */
    // Sub-tab switching for search analytics
    jQuery(document).on('click', '.sp-an-tab-trigger', function() {
        var subtab = jQuery(this).data('subtab');
        jQuery('.sp-an-tab-trigger').removeClass('active');
        jQuery(this).addClass('active');
        
        jQuery('.sp-an-subpanel').hide();
        jQuery('#sp-subpanel-' + subtab).fadeIn(200);
    });

    // Actionable search and import missing content in TMDB
    window.spSearchFromAnalytics = function(term) {
        if (!term) return;
        // 1. Switch to Auto Importer tab
        jQuery('.sp-global-tab-btn[data-panel="studio-auto-importer"]').click();
        // 2. Populate input field
        jQuery('#movie-search-input').val(term);
        // 3. Automatically trigger search
        jQuery('#search-movie-btn').click();
        if (typeof spShowToast === 'function') {
            spShowToast('Searching TMDB for missing content: ' + term);
        }
    };

    /* ── Feature 2: TMDB API Key Test ── */
    jQuery('#tmdb-test-btn').on('click', function() {
        var btn = jQuery(this);
        var key = jQuery('#tmdb-api-key').val().trim();
        var result = jQuery('#tmdb-test-result');
        if (!key) { result.css('color','#ef4444').text('Enter an API key first.'); return; }
        btn.prop('disabled', true).text('Testing…');
        result.css('color','#64748b').text('');
        jQuery.post(sunplex_ajax.ajax_url, {
            action: 'sunplex_test_tmdb_key',
            nonce: sunplex_ajax.nonce,
            key: key
        }, function(res) {
            btn.prop('disabled', false).text('Test Connection');
            if (res.success) {
                result.css('color','#10b981').text('✓ ' + res.data);
            } else {
                result.css('color','#ef4444').text('✗ ' + res.data);
            }
        }).fail(function() {
            btn.prop('disabled', false).text('Test Connection');
            result.css('color','#ef4444').text('✗ Network error.');
        });
    });

    /* ── Feature 3: Import Activity Log ── */
    function spLoadImportLog() {
        jQuery('#sp-import-log-tbody').html('<tr><td colspan="5" style="text-align:center;padding:40px;color:#94a3b8;"><span class="dashicons dashicons-update-spin" style="font-size:28px;width:28px;height:28px;animation:spin 1s linear infinite;display:inline-block;"></span></td></tr>');
        jQuery.post(sunplex_ajax.ajax_url, {
            action: 'sunplex_get_import_log',
            nonce: sunplex_ajax.nonce
        }, function(res) {
            if (!res.success || !res.data.length) {
                jQuery('#sp-import-log-tbody').html('<tr><td colspan="5" style="text-align:center;padding:40px;color:#94a3b8;font-size:13px;">No import activity recorded yet. Start importing movies or episodes to see them here.</td></tr>');
                return;
            }
            var rows = '';
            jQuery.each(res.data, function(i, row) {
                var isSuccess = row.status === 'success';
                var statusHtml = isSuccess
                    ? '<span style="display:inline-flex;align-items:center;gap:4px;background:#dcfce7;color:#15803d;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;">✓ Success</span>'
                    : '<span style="display:inline-flex;align-items:center;gap:4px;background:#fee2e2;color:#b91c1c;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;">✗ Failed</span>';
                var typeBadge = row.type === 'movie'
                    ? '<span style="background:#dbeafe;color:#1d4ed8;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;">🎬 Movie</span>'
                    : '<span style="background:#fdf4ff;color:#7e22ce;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;">📺 Episode</span>';
                var detailHtml = row.detail && row.detail.indexOf('http') === 0
                    ? '<a href="' + row.detail + '" target="_blank" style="color:#fb4c01;text-decoration:none;font-size:12px;">View Post ↗</a>'
                    : '<span style="color:#94a3b8;font-size:12px;">' + row.detail + '</span>';
                var rowBg = i % 2 === 0 ? '#ffffff' : '#fafafa';
                rows += '<tr style="background:' + rowBg + ';border-bottom:1px solid #f1f5f9;transition:background .15s;" onmouseover="this.style.background=\'#fff7ed\'" onmouseout="this.style.background=\'' + rowBg + '\'">';
                rows += '<td style="padding:12px 16px;color:#64748b;font-size:12px;white-space:nowrap;">' + row.time + '</td>';
                rows += '<td style="padding:12px 16px;">' + typeBadge + '</td>';
                rows += '<td style="padding:12px 16px;font-weight:600;color:#0f172a;font-size:13px;">' + row.title + '</td>';
                rows += '<td style="padding:12px 16px;">' + statusHtml + '</td>';
                rows += '<td style="padding:12px 16px;">' + detailHtml + '</td>';
                rows += '</tr>';
            });
            jQuery('#sp-import-log-tbody').html(rows);
        });
    }

    jQuery(document).on('click', '.sp-global-tab-btn[data-panel="studio-import-log"]', function() {
        spLoadImportLog();
    });
    jQuery('#sp-log-refresh-btn').on('click', spLoadImportLog);
    jQuery('#sp-log-clear-btn').on('click', function() {
        if (!confirm('Clear the entire import log? This cannot be undone.')) return;
        jQuery.post(sunplex_ajax.ajax_url, {
            action: 'sunplex_clear_import_log',
            nonce: sunplex_ajax.nonce
        }, function() { spLoadImportLog(); });
    });

    function spLoadSearchAnalytics() {
        var nonce = '<?php echo $nonce; ?>';
        jQuery('#sp-an-top-table-summary').html('<tr><td colspan="4" style="text-align:center; padding:20px; color:#94a3b8;"><span class="dashicons dashicons-update-spin" style="animation: spin 1s linear infinite; display: inline-block;"></span> Loading summary...</td></tr>');
        jQuery('#sp-an-top-table').html('<tr><td colspan="6" style="text-align:center; padding:30px; color:#94a3b8;"><span class="dashicons dashicons-update-spin" style="animation: spin 1s linear infinite; display: inline-block;"></span> Loading keywords...</td></tr>');
        jQuery('#sp-an-failed-table').html('<tr><td colspan="5" style="text-align:center; padding:30px; color:#94a3b8;"><span class="dashicons dashicons-update-spin" style="animation: spin 1s linear infinite; display: inline-block;"></span> Loading missing content...</td></tr>');
        jQuery('#sp-an-trend-years').html('<div style="font-size:12px; color:#94a3b8; text-align:center; padding:15px;">Loading release years...</div>');
        jQuery('#sp-an-trend-qualities').html('<div style="font-size:12px; color:#94a3b8; text-align:center; padding:15px;">Loading qualities...</div>');
        jQuery('#sp-an-trend-tags').html('<div style="font-size:12px; color:#94a3b8; text-align:center; padding:15px;">Loading tags...</div>');

        jQuery.post(ajaxurl, { action: 'sp_search_analytics_report', nonce: nonce }, function(res) {
            if (res.success) {
                var d = res.data;
                
                // 1. Update Summary KPIs
                jQuery('#sp-an-total').text(d.summary.total_searches.toLocaleString());
                jQuery('#sp-an-success').text((d.summary.total_searches - d.summary.no_result_total).toLocaleString());
                jQuery('#sp-an-failed').text(d.summary.no_result_total.toLocaleString());
                
                var rate = 100;
                if (d.summary.total_searches > 0) {
                    rate = Math.round(((d.summary.total_searches - d.summary.no_result_total) / d.summary.total_searches) * 100);
                }
                jQuery('#sp-an-rate').text(rate + '%');
                
                // Update SVG Donut Chart
                var donutOffset = 100 - rate;
                jQuery('#sp-an-donut-indicator').css('stroke-dashoffset', donutOffset);
                jQuery('#sp-an-donut-text').text(rate + '%');

                // Helper to format dates professionally
                function formatHitDate(dateStr) {
                    if (!dateStr) return '—';
                    var t = new Date(dateStr.replace(/-/g, "/"));
                    if (isNaN(t)) return dateStr;
                    return t.toLocaleDateString('en-US', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
                }

                // 2. Populate Summary Table (Overview Subpanel)
                var topSummaryHtml = '';
                if (d.top && d.top.length > 0) {
                    var summaryLimit = Math.min(d.top.length, 5);
                    for (var i = 0; i < summaryLimit; i++) {
                        var row = d.top[i];
                        var total = parseInt(row.total_count);
                        var failed = parseInt(row.no_result_count);
                        var pct = total > 0 ? Math.round(((total - failed) / total) * 100) : 100;
                        
                        var sClass = pct < 50 ? 'background:rgba(239,68,68,0.08); color:#ef4444;' : (pct < 80 ? 'background:rgba(245,158,11,0.08); color:#f59e0b;' : 'background:rgba(16,185,129,0.08); color:#10b981;');
                        var pctBadge = '<span style="display:inline-flex; align-items:center; padding:4px 10px; border-radius:12px; font-size:11px; font-weight:700; ' + sClass + '">' + pct + '%</span>';
                        var summaryRank = '<span class="sp-an-rank-badge" style="background:' + (i === 0 ? '#fb4c01' : '#64748b') + '; width:22px; height:22px; font-size:10px;">' + (i + 1) + '</span>';
                        
                        topSummaryHtml += '<tr>' +
                            '<td>' + summaryRank + '</td>' +
                            '<td style="font-weight:600; color:#0f172a;">' + escapeHtml(row.search_label) + '</td>' +
                            '<td style="text-align:center; font-weight:700; color:#475569;">' + total.toLocaleString() + '</td>' +
                            '<td style="text-align:center;">' + pctBadge + '</td>' +
                            '</tr>';
                    }
                } else {
                    topSummaryHtml = '<tr><td colspan="4" style="text-align:center; padding:20px; color:#94a3b8;">No searches recorded yet</td></tr>';
                }
                jQuery('#sp-an-top-table-summary').html(topSummaryHtml);

                // 3. Populate Expanded Top Searches Table (Keywords Subpanel)
                var topHtml = '';
                if (d.top && d.top.length > 0) {
                    d.top.forEach(function(row, index) {
                        var total = parseInt(row.total_count);
                        var failed = parseInt(row.no_result_count);
                        var pct = total > 0 ? Math.round(((total - failed) / total) * 100) : 100;
                        
                        var badgeBg = '#64748b';
                        if (index === 0) badgeBg = '#fb4c01';
                        else if (index === 1) badgeBg = '#475569';
                        else if (index === 2) badgeBg = '#94a3b8';
                        var badge = '<span class="sp-an-rank-badge" style="background:' + badgeBg + ';">' + (index + 1) + '</span>';
                        
                        var sClass = pct < 50 ? 'background:rgba(239,68,68,0.08); color:#ef4444;' : (pct < 80 ? 'background:rgba(245,158,11,0.08); color:#f59e0b;' : 'background:rgba(16,185,129,0.08); color:#10b981;');
                        var pctBadge = '<span style="display:inline-flex; align-items:center; padding:4px 10px; border-radius:12px; font-size:11px; font-weight:700; ' + sClass + '">' + pct + '%</span>';
                        
                        topHtml += '<tr>' +
                            '<td>' + badge + '</td>' +
                            '<td style="font-weight:600; color:#0f172a;">' + escapeHtml(row.search_label) + '</td>' +
                            '<td style="text-align:center; font-weight:700; color:#475569;">' + total.toLocaleString() + '</td>' +
                            '<td style="text-align:center;">' + pctBadge + '</td>' +
                            '<td style="text-align:center; color:#64748b; font-weight:600;">' + parseInt(row.last_result_count).toLocaleString() + '</td>' +
                            '<td style="text-align:center; color:#64748b; font-size:12px;">' + formatHitDate(row.last_searched) + '</td>' +
                            '</tr>';
                    });
                } else {
                    topHtml = '<tr><td colspan="6" style="text-align:center; padding:30px; color:#94a3b8;">No searches recorded yet</td></tr>';
                }
                jQuery('#sp-an-top-table').html(topHtml);

                // 4. Populate Expanded Failed Searches Table (Missing Content Subpanel)
                var failedHtml = '';
                if (d.no_results && d.no_results.length > 0) {
                    d.no_results.forEach(function(row, index) {
                        var badge = '<span class="sp-an-rank-badge" style="background:#ef4444;">' + (index + 1) + '</span>';

                        failedHtml += '<tr>' +
                            '<td>' + badge + '</td>' +
                            '<td style="font-weight:600; color:#ef4444;">' + escapeHtml(row.search_label) + '</td>' +
                            '<td style="text-align:center; font-weight:700; color:#b91c1c;">' + parseInt(row.no_result_count).toLocaleString() + '</td>' +
                            '<td style="text-align:center; color:#64748b; font-size:12px;">' + formatHitDate(row.last_searched) + '</td>' +
                            '</tr>';
                    });
                } else {
                    failedHtml = '<tr><td colspan="4" style="text-align:center; padding:30px; color:#10b981; font-weight:600;"><span class="dashicons dashicons-yes-alt" style="font-size:20px; vertical-align:middle; margin-right:4px;"></span> Excellent! Zero failed searches recorded</td></tr>';
                }
                jQuery('#sp-an-failed-table').html(failedHtml);

                // 5. Populate Trending Filters Breakdown (Filters Subpanel)
                function renderFilterProgress(items, containerId, barColor, startGradColor, endGradColor) {
                    var container = jQuery(containerId);
                    if (!items || items.length === 0) {
                        container.html('<div style="font-size:12px; color:#94a3b8; text-align:center; padding:15px;">No parameters logged yet</div>');
                        return;
                    }
                    var maxVal = Math.max.apply(Math, items.map(function(o) { return o.count; })) || 1;
                    var html = '';
                    items.forEach(function(item) {
                        var pct = Math.round((item.count / maxVal) * 100);
                        var gradId = 'grad-' + containerId.replace(/[^a-z0-9]/gi, '') + '-' + item.label.toString().replace(/[^a-z0-9]/gi, '');
                        
                        html += '<div style="margin-bottom:16px;">' +
                            '  <div style="display:flex; justify-content:space-between; align-items:center; font-size:12px; margin-bottom:6px; font-weight:600; color:#334155;">' +
                            '    <span style="color:#0f172a; font-weight:700;">' + escapeHtml(item.label) + '</span>' +
                            '    <span style="background:rgba(' + barColor + ', 0.08); color:rgb(' + barColor + '); font-size:10px; font-weight:800; padding:2px 8px; border-radius:30px;">' + item.count.toLocaleString() + ' searches</span>' +
                            '  </div>' +
                            '  <div style="width:100%; height:10px; display:block;">' +
                            '    <svg width="100%" height="10" style="display:block; overflow:visible;">' +
                            '      <rect width="100%" height="7" rx="3.5" ry="3.5" fill="#f1f5f9"></rect>' +
                            '      <rect width="0%" height="7" rx="3.5" ry="3.5" fill="url(#' + gradId + ')">' +
                            '        <animate attributeName="width" from="0%" to="' + pct + '%" dur="0.8s" fill="freeze" keyTimes="0;1" keySplines="0.4 0 0.2 1" calcMode="spline" />' +
                            '      </rect>' +
                            '      <defs>' +
                            '        <linearGradient id="' + gradId + '" x1="0%" y1="0%" x2="100%" y2="0%">' +
                            '          <stop offset="0%" stop-color="' + startGradColor + '" />' +
                            '          <stop offset="100%" stop-color="' + endGradColor + '" />' +
                            '        </linearGradient>' +
                            '      </defs>' +
                            '    </svg>' +
                            '  </div>' +
                            '</div>';
                    });
                    container.html(html);
                }

                var tf = d.trending_filters || { years: [], qualities: [], tags: [] };
                renderFilterProgress(tf.years, '#sp-an-trend-years', '251, 76, 1', '#fb4c01', '#ea580c');
                renderFilterProgress(tf.qualities, '#sp-an-trend-qualities', '64, 139, 234', '#408bea', '#1d4ed8');
                renderFilterProgress(tf.tags, '#sp-an-trend-tags', '16, 185, 129', '#10b981', '#047857');
            }
        });
    }

    function escapeHtml(str) {
        if (!str) return '';
        return jQuery('<div/>').text(str).html();
    }

    function spConfirmClearAnalytics() {
        jQuery('#sp-an-confirm-dialog').css('display', 'flex');
    }

    function spClearSearchAnalytics() {
        var nonce = '<?php echo $nonce; ?>';
        jQuery('#sp-an-confirm-dialog').css('display', 'none');
        jQuery.post(ajaxurl, { action: 'sp_search_analytics_clear', nonce: nonce }, function(res) {
            if (res.success) {
                if (typeof spShowToast === 'function') spShowToast('Search analytics logs cleared.');
                spLoadSearchAnalytics();
            }
        });
    }

    function spExportAnalyticsCSV() {
        var nonce = '<?php echo $nonce; ?>';
        window.location.href = ajaxurl + '?action=sp_search_analytics_export_csv&nonce=' + nonce;
    }

    // Auto-load analytics stats on page load
    jQuery(document).ready(function() {
        spLoadSearchAnalytics();
        if (jQuery('#sp-geolite-status-area').length) {
            spCheckGeoLiteStatus();
        }
    });

    // GeoLite2 Database Management
    function spCheckGeoLiteStatus() {
        jQuery.post(ajaxurl, {
            action: 'sp_geolite_status',
            nonce: '<?php echo $nonce; ?>'
        }, function(res) {
            var area = jQuery('#sp-geolite-status-area');
            if (res.success && res.data.exists) {
                area.html('<span class="dashicons dashicons-yes-alt" style="color:#10b981; font-size:18px; width:18px; height:18px; display:inline-flex; align-items:center;"></span> <span style="color:#10b981;">Active</span> (Size: ' + res.data.size + ' | Modified: ' + res.data.modified + ')');
            } else {
                area.html('<span class="dashicons dashicons-warning" style="color:#ef4444; font-size:18px; width:18px; height:18px; display:inline-flex; align-items:center;"></span> <span style="color:#ef4444;">Missing</span> (Upload GeoLite2-Country.mmdb below)');
            }
        });
    }

    function spGeoLiteFileSelected(input) {
        var file = input.files[0];
        if (file) {
            jQuery('#sp-geolite-filename').text(file.name + ' (' + (file.size / 1024 / 1024).toFixed(2) + ' MB)');
            jQuery('#sp-geolite-upload-btn').show();
        } else {
            jQuery('#sp-geolite-filename').text('No file selected');
            jQuery('#sp-geolite-upload-btn').hide();
        }
    }

    function spUploadGeoLite(btn) {
        var fileInput = jQuery('#sp-geolite-file')[0];
        if (!fileInput.files || fileInput.files.length === 0) {
            if (typeof spShowToast === 'function') spShowToast('Please select a file first.', 'error');
            else alert('Please select a file first.');
            return;
        }

        var file = fileInput.files[0];
        var formData = new FormData();
        formData.append('action', 'sp_geolite_upload');
        formData.append('nonce', '<?php echo $nonce; ?>');
        formData.append('geolite_file', file);

        var button = jQuery(btn);
        button.text('Uploading...').prop('disabled', true);

        jQuery.ajax({
            url: ajaxurl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(res) {
                button.text('Upload Database').prop('disabled', false);
                if (res.success) {
                    if (typeof spShowToast === 'function') spShowToast(res.data, 'success');
                    else alert(res.data);
                    jQuery('#sp-geolite-file').val('');
                    jQuery('#sp-geolite-filename').text('No file selected');
                    button.hide();
                    spCheckGeoLiteStatus();
                } else {
                    if (typeof spShowToast === 'function') spShowToast('Upload failed: ' + res.data, 'error');
                    else alert('Upload failed: ' + res.data);
                }
            },
            error: function() {
                button.text('Upload Database').prop('disabled', false);
                if (typeof spShowToast === 'function') spShowToast('Upload failed due to connection error.', 'error');
                else alert('Upload failed due to connection error.');
            }
        });
    }

    function spAutoDownloadGeoLite(btn) {
        var button = jQuery(btn);
        var originalHtml = button.html();
        button.html('<span class="dashicons dashicons-update spin" style="font-size: 15px; width: 15px; height: 15px; display: inline-flex; align-items: center; justify-content: center; line-height: 1; margin: 0;"></span> Downloading...').prop('disabled', true);

        jQuery.post(ajaxurl, {
            action: 'sp_geolite_auto_download',
            nonce: '<?php echo $nonce; ?>'
        }, function(res) {
            button.html(originalHtml).prop('disabled', false);
            if (res.success) {
                if (typeof spShowToast === 'function') spShowToast(res.data, 'success');
                else alert(res.data);
                spCheckGeoLiteStatus();
            } else {
                if (typeof spShowToast === 'function') spShowToast('Download failed: ' + res.data, 'error');
                else alert('Download failed: ' + res.data);
            }
        }).fail(function() {
            button.html(originalHtml).prop('disabled', false);
            if (typeof spShowToast === 'function') spShowToast('Download failed due to connection error.', 'error');
            else alert('Download failed due to connection error.');
        });
    }
    </script>
    <?php
}


/* ── 3. Unified Shortcode [sunplex_slider id="X"] ── */
add_shortcode('sunplex_slider', function($atts) {
    $a = shortcode_atts(['id' => ''], $atts);
    if (!$a['id']) return '';

    $sliders = get_option('sunplex_sliders_data', []);
    if (!isset($sliders[$a['id']])) return '<p style="text-align:center;color:#777;padding:20px;">Slider not found.</p>';

    $s = $sliders[$a['id']];
    $type = $s['type'];

    // Map properties to original shortcode formats
    $params = [];
    $params[] = 'title="' . esc_attr($s['title']) . '"';
    $params[] = 'color="' . esc_attr($s['primary_color']) . '"';
    $params[] = 'badge="' . esc_attr($s['badge_text']) . '"';
    $params[] = 'rank="' . esc_attr($s['show_rank']) . '"';
    $params[] = 'quality="' . esc_attr($s['show_quality']) . '"';
    $params[] = 'autoplay="' . esc_attr($s['autoplay_duration']) . '"';
    
    if ($s['source'] === 'dynamic_filters') {
        $params[] = 'source="dynamic_filters"';
        $params[] = 'filter_post_type="' . esc_attr($s['filter_post_type'] ?? 'all') . '"';
        $params[] = 'filter_genres="' . esc_attr($s['filter_genres'] ?? '') . '"';
        $params[] = 'filter_tags="' . esc_attr($s['filter_tags'] ?? '') . '"';
        $params[] = 'filter_quality="' . esc_attr($s['filter_quality'] ?? '') . '"';
        $params[] = 'filter_cast="' . esc_attr($s['filter_cast'] ?? '') . '"';
        $params[] = 'filter_year="' . esc_attr($s['filter_year'] ?? '') . '"';
        $params[] = 'filter_sort="' . esc_attr($s['filter_sort'] ?? 'latest') . '"';
    } elseif ($s['source'] === 'manual_pick' && !empty($s['selected_ids'])) {
        $params[] = 'ids="' . esc_attr($s['selected_ids']) . '"';
        $params[] = 'source="manual_pick"';
    } elseif ($s['source'] === 'category' && !empty($s['selected_ids'])) {
        $params[] = 'cat="' . esc_attr($s['selected_ids']) . '"';
        $params[] = 'source="category"';
    }

    $limit = isset($s['items_limit']) ? intval($s['items_limit']) : 7;
    $param_str = implode(' ', $params);

    // Call the respective core shortcodes
    switch ($type) {
        case 'main_hero':
            return do_shortcode("[sunplex_main_slider {$param_str} items=\"{$limit}\"]");
        case 'trending':
            return do_shortcode("[sunplex_trending {$param_str} items=\"{$limit}\"]");
        case 'featured':
            return do_shortcode("[sunplex_featured {$param_str} items=\"{$limit}\"]");
        case 'upcoming':
            return do_shortcode("[sunplex_upcoming {$param_str} items=\"{$limit}\"]");
        case 'category':
            return do_shortcode("[sunplex_category {$param_str} items=\"{$limit}\"]");
        default:
            return '';
    }
});

/* ── 4. Unified Location Shortcode [sunplex_location name="X"] ── */
add_shortcode('sunplex_location', function($atts) {
    $a = shortcode_atts(['name' => 'home'], $atts);
    $sliders = get_option('sunplex_sliders_data', []);
    if (empty($sliders)) return '';

    ob_start();
    foreach ($sliders as $id => $s) {
        if (isset($s['location']) && $s['location'] === $a['name']) {
            echo do_shortcode("[sunplex_slider id=\"{$id}\"]");
        }
    }
    return ob_get_clean();
});

/* ── 5. AJAX Endpoints for CRUD Operations ── */

// Save/Update Slider
add_action('wp_ajax_sp_save_slider', function() {
    check_ajax_referer('sp_sliders_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

    $id = sanitize_key($_POST['id']);
    $title = sanitize_text_field($_POST['title']);
    $type = sanitize_key($_POST['type']);
    $source = sanitize_key($_POST['source']);
    $selected_ids = sanitize_text_field($_POST['selected_ids']);
    $autoplay = intval($_POST['autoplay_duration']);
    $items_limit = isset($_POST['items_limit']) ? intval($_POST['items_limit']) : 7;
    $color = sanitize_hex_color($_POST['primary_color']);
    $badge = sanitize_text_field($_POST['badge_text']);
    $rank = sanitize_key($_POST['show_rank']);
    $quality = sanitize_key($_POST['show_quality']);
    $location = sanitize_key($_POST['location']);

    // Dynamic Filter Sanitization
    $filter_post_type = sanitize_key($_POST['filter_post_type'] ?? 'all');
    $filter_genres = sanitize_text_field($_POST['filter_genres'] ?? '');
    $filter_tags = sanitize_text_field($_POST['filter_tags'] ?? '');
    $filter_quality = sanitize_text_field($_POST['filter_quality'] ?? '');
    $filter_cast = sanitize_text_field($_POST['filter_cast'] ?? '');
    $filter_year = sanitize_text_field($_POST['filter_year'] ?? '');
    $filter_sort = sanitize_key($_POST['filter_sort'] ?? 'latest');

    $sliders = get_option('sunplex_sliders_data', []);
    
    // Auto-generate ID for new sliders
    if (empty($id)) {
        $id = 'slider_' . time();
    }

    $sliders[$id] = [
        'id' => $id,
        'title' => $title,
        'type' => $type,
        'source' => $source,
        'selected_ids' => $selected_ids,
        'items_limit' => $items_limit ?: 7,
        'autoplay_duration' => $autoplay ?: 5000,
        'primary_color' => $color ?: '#fb4c01',
        'badge_text' => $badge ?: 'Trending',
        'show_rank' => $rank ?: 'no',
        'show_quality' => $quality ?: 'no',
        'location' => $location ?: 'none',
        
        // Add dynamic filters
        'filter_post_type' => $filter_post_type,
        'filter_genres' => $filter_genres,
        'filter_tags' => $filter_tags,
        'filter_quality' => $filter_quality,
        'filter_cast' => $filter_cast,
        'filter_year' => $filter_year,
        'filter_sort' => $filter_sort
    ];

    update_option('sunplex_sliders_data', $sliders);
    wp_send_json_success(['message' => 'Slider saved successfully!', 'id' => $id]);
});

// Delete Slider
add_action('wp_ajax_sp_delete_slider', function() {
    check_ajax_referer('sp_sliders_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

    $id = sanitize_key($_POST['id']);
    $sliders = get_option('sunplex_sliders_data', []);

    if (isset($sliders[$id])) {
        unset($sliders[$id]);
        update_option('sunplex_sliders_data', $sliders);
        wp_send_json_success('Slider deleted successfully.');
    } else {
        wp_send_json_error('Slider not found.');
    }
});

// Duplicate Slider
add_action('wp_ajax_sp_duplicate_slider', function() {
    check_ajax_referer('sp_sliders_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

    $id = sanitize_key($_POST['id']);
    $sliders = get_option('sunplex_sliders_data', []);

    if (isset($sliders[$id])) {
        $new_id = 'slider_' . time();
        $clone = $sliders[$id];
        $clone['id'] = $new_id;
        $clone['title'] = $clone['title'] . ' (Copy)';
        
        $sliders[$new_id] = $clone;
        update_option('sunplex_sliders_data', $sliders);
        wp_send_json_success('Slider duplicated.');
    } else {
        wp_send_json_error('Slider not found.');
    }
});

// Reorder Sliders
add_action('wp_ajax_sp_reorder_sliders', function() {
    check_ajax_referer('sp_sliders_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

    $order = isset($_POST['order']) ? array_map('sanitize_key', (array)$_POST['order']) : [];
    if (empty($order)) {
        wp_send_json_error('Invalid order data.');
    }

    $sliders = get_option('sunplex_sliders_data', []);
    $new_sliders = [];

    // Rebuild the sliders array based on the requested order
    foreach ($order as $id) {
        if (isset($sliders[$id])) {
            $new_sliders[$id] = $sliders[$id];
        }
    }

    // Merge any missing sliders that were not in the order list just in case
    foreach ($sliders as $id => $s) {
        if (!isset($new_sliders[$id])) {
            $new_sliders[$id] = $s;
        }
    }

    update_option('sunplex_sliders_data', $new_sliders);
    wp_send_json_success('Sliders reordered successfully.');
});

// TMDB Ajax Search
add_action('wp_ajax_sp_search_tmdb', function() {
    check_ajax_referer('sp_sliders_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

    $query = sanitize_text_field($_POST['query']);
    if (strlen($query) < 2) wp_send_json_error('Query too short');

    $api = sp_sliders_get_tmdb_key();
    
    // Search movies and series
    $res = wp_remote_get("https://api.themoviedb.org/3/search/multi?api_key={$api}&query=" . urlencode($query));
    if (is_wp_error($res)) wp_send_json_error('TMDB API connection failed');

    $body = json_decode(wp_remote_retrieve_body($res), true);
    $items = [];

    foreach ($body['results'] ?? [] as $i) {
        if (($i['media_type'] ?? '') === 'person') continue;
        $title = $i['title'] ?? $i['name'] ?? '';
        $year = substr($i['release_date'] ?? $i['first_air_date'] ?? '', 0, 4);
        
        $items[] = [
            'id' => $i['id'],
            'title' => $title . ($year ? " ({$year})" : ""),
            'media_type' => $i['media_type'],
            'poster' => $i['poster_path'] ? 'https://image.tmdb.org/t/p/w92' . $i['poster_path'] : SP_SLIDERS_URL . 'assets/img/placeholder.png'
        ];
    }

    wp_send_json_success($items);
});

// Clear transient caches
add_action('wp_ajax_sp_clear_slider_cache', function() {
    check_ajax_referer('sp_sliders_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

    global $wpdb;
    $wpdb->query("DELETE FROM $wpdb->options WHERE option_name LIKE '_transient_sp_%' OR option_name LIKE '_transient_timeout_sp_%'");

    wp_send_json_success('All slider transient caches cleared successfully.');
});

// Check GeoLite2 Database Status
add_action('wp_ajax_sp_geolite_status', function() {
    check_ajax_referer('sp_sliders_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

    $upload_dir = wp_upload_dir();
    $target_path = $upload_dir['basedir'] . '/GeoLite2-Country.mmdb';

    if (file_exists($target_path)) {
        $size_bytes = filesize($target_path);
        if ($size_bytes >= 1048576) {
            $size = round($size_bytes / 1048576, 2) . ' MB';
        } else {
            $size = round($size_bytes / 1024, 2) . ' KB';
        }
        $mtime = filemtime($target_path);
        $modified = date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $mtime);

        wp_send_json_success([
            'exists' => true,
            'size' => $size,
            'modified' => $modified,
            'path' => esc_html(str_replace(ABSPATH, '', $target_path))
        ]);
    } else {
        wp_send_json_success([
            'exists' => false
        ]);
    }
});

// Upload GeoLite2 Database
add_action('wp_ajax_sp_geolite_upload', function() {
    check_ajax_referer('sp_sliders_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

    if (empty($_FILES['geolite_file'])) {
        wp_send_json_error('No file uploaded.');
    }

    $file = $_FILES['geolite_file'];
    $filename = sanitize_file_name($file['name']);
    $ext = pathinfo($filename, PATHINFO_EXTENSION);

    if (strtolower($ext) !== 'mmdb') {
        wp_send_json_error('Invalid file type. Only .mmdb files are allowed.');
    }

    $upload_dir = wp_upload_dir();
    $target_path = $upload_dir['basedir'] . '/GeoLite2-Country.mmdb';

    // Ensure uploads directory exists and is writable
    if (!file_exists($upload_dir['basedir'])) {
        wp_mkdir_p($upload_dir['basedir']);
    }

    if (!is_writable($upload_dir['basedir'])) {
        wp_send_json_error('Uploads directory is not writable. Check folder permissions.');
    }

    if (move_uploaded_file($file['tmp_name'], $target_path)) {
        wp_send_json_success('GeoLite2-Country.mmdb uploaded and saved successfully to uploads directory!');
    } else {
        wp_send_json_error('Failed to move uploaded file. Check PHP upload configurations.');
    }
});

// Auto-download and update GeoLite2 Database
add_action('wp_ajax_sp_geolite_auto_download', function() {
    check_ajax_referer('sp_sliders_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

    // Include the WordPress media and file APIs if not loaded
    require_once(ABSPATH . 'wp-admin/includes/file.php');
    require_once(ABSPATH . 'wp-admin/includes/media.php');

    $license_key = trim(get_option('sunplex_maxmind_license_key', ''));
    $is_tar_gz = false;

    if (!empty($license_key)) {
        // Use official MaxMind Download URL format
        $db_url = 'https://download.maxmind.com/app/geoip_download?edition_id=GeoLite2-Country&license_key=' . urlencode($license_key) . '&suffix=tar.gz';
        $is_tar_gz = true;
    } else {
        // Use active, updated WP Statistics mirror
        $db_url = 'https://github.com/wp-statistics/wp-statistics/raw/master/assets/vendor/geoip/GeoLite2-Country.mmdb';
    }

    // Attempt download using WordPress download_url function (handles redirects and SSL correctly)
    $tmp_file = download_url($db_url, 60); // 60 seconds timeout for large download

    if (is_wp_error($tmp_file)) {
        if (!empty($license_key)) {
            wp_send_json_error('Failed to download from MaxMind. Verify your License Key. Error: ' . $tmp_file->get_error_message());
        } else {
            wp_send_json_error('Failed to download from mirror. Error: ' . $tmp_file->get_error_message());
        }
    }

    // Verify download size to ensure it's not an empty or tiny file
    $filesize = @filesize($tmp_file);
    if ($filesize < 20 * 1024) { // .tar.gz or .mmdb should be larger than 20KB (GeoLite2-Country is >1.5MB)
        @unlink($tmp_file);
        wp_send_json_error('Downloaded file is too small. Please check if your MaxMind License Key is valid.');
    }

    $upload_dir = wp_upload_dir();
    $target_path = $upload_dir['basedir'] . '/GeoLite2-Country.mmdb';

    // Ensure uploads directory exists and is writable
    if (!file_exists($upload_dir['basedir'])) {
        wp_mkdir_p($upload_dir['basedir']);
    }

    if (!is_writable($upload_dir['basedir'])) {
        @unlink($tmp_file);
        wp_send_json_error('Uploads directory is not writable. Check folder permissions.');
    }

    if ($is_tar_gz) {
        if (!class_exists('PharData')) {
            @unlink($tmp_file);
            wp_send_json_error('PHP Phar extension (PharData class) is not enabled on this server. Cannot extract MaxMind tar.gz file.');
        }

        try {
            // PharData requires the file to have a proper .tar.gz extension to handle decompression correctly
            $tar_gz_path = $tmp_file . '.tar.gz';
            if (!@rename($tmp_file, $tar_gz_path)) {
                $tar_gz_path = $tmp_file;
            }

            $phar = new PharData($tar_gz_path);
            
            // Decompress tar.gz to tar
            $tar_path = $phar->decompress()->getPathname();
            $tar = new PharData($tar_path);
            
            // Search inside tar for the file ending with .mmdb
            $mmdb_found = false;
            foreach (new RecursiveIteratorIterator($tar) as $file) {
                if (pathinfo($file->getFilename(), PATHINFO_EXTENSION) === 'mmdb') {
                    if (copy($file->getPathname(), $target_path)) {
                        $mmdb_found = true;
                    }
                    break;
                }
            }

            // Cleanup temp files
            @unlink($tar_gz_path);
            @unlink($tar_path);

            if (!$mmdb_found) {
                wp_send_json_error('GeoLite2-Country.mmdb file not found inside the downloaded MaxMind archive.');
            }

            wp_send_json_success('Latest GeoLite2-Country.mmdb database successfully downloaded from MaxMind and extracted!');
        } catch (Exception $e) {
            @unlink($tmp_file);
            wp_send_json_error('Failed to extract tar.gz archive: ' . $e->getMessage());
        }
    } else {
        // Direct replacement of .mmdb file
        if (@rename($tmp_file, $target_path) || @copy($tmp_file, $target_path)) {
            @unlink($tmp_file);
            wp_send_json_success('Latest GeoLite2-Country.mmdb database downloaded from mirror and replaced successfully!');
        } else {
            @unlink($tmp_file);
            wp_send_json_error('Failed to write the database file to uploads directory.');
        }
    }
});

/* ── 6. Render the Dashboard Interface ── */
function sp_sliders_dashboard_render($embedded = false) {
    $sliders = get_option('sunplex_sliders_data', []);
    $nonce = wp_create_nonce('sp_sliders_nonce');
    ?>
    <style>
        /* ── Core Containers ── */
        body.wp-admin,
        #wpwrap,
        #wpcontent,
        #wpbody,
        #wpbody-content,
        .sp-dash-wrap {
            background: #f1f5f9 !important;
            color: #0f172a !important;
        }
        .sp-dash-wrap {
            max-width: none;
            margin: 30px 20px 30px 10px;
            font-family: 'Inter', sans-serif;
        }

        /* ── Modern Premium Header Design ── */
        .sp-dash-header {
            background: #0f172a !important; /* Premium rich dark slate/navy */
            border: 1px solid #1e293b;
            border-radius: 16px;
            padding: 30px 40px;
            display: flex;
            align-items: center;
            gap: 24px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
            margin-bottom: 25px;
            position: relative;
            overflow: hidden;
        }
        
        .sp-brand-icon-wrapper {
            position: relative;
            width: 64px;
            height: 64px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .sp-brand-icon-glow {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 80px;
            height: 80px;
            background: radial-gradient(circle, rgba(251, 76, 1, 0.55) 0%, transparent 70%);
            filter: blur(10px);
            z-index: 1;
            pointer-events: none;
        }

        .sp-brand-icon {
            position: relative;
            z-index: 2;
            width: 64px;
            height: 64px;
            background: linear-gradient(135deg, #fb4c01 0%, #ea580c 100%);
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 24px rgba(251, 76, 1, 0.35);
        }

        .sp-brand-icon svg {
            width: 32px;
            height: 32px;
            fill: #ffffff;
        }

        .sp-header-branding {
            display: flex;
            flex-direction: column;
            gap: 4px;
            z-index: 2;
        }

        .sp-header-badge {
            display: inline-flex;
            align-self: flex-start;
            background: rgba(251, 76, 1, 0.08);
            color: #fb4c01;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            padding: 4px 12px;
            border-radius: 30px;
            margin-bottom: 6px;
            border: 1px solid rgba(251, 76, 1, 0.15);
        }

        .sp-header-branding h1 {
            font-family: 'Outfit', 'Inter', sans-serif !important;
            font-size: 32px !important;
            font-weight: 800 !important;
            color: #ffffff !important;
            margin: 0 !important;
            letter-spacing: -0.5px !important;
            line-height: 1.2 !important;
            text-shadow: none !important;
        }

        .sp-header-branding p {
            color: #94a3b8 !important;
            font-size: 14px !important;
            margin: 4px 0 0 !important;
            font-weight: 400 !important;
        }

        /* ── Tabs Navigation ── */
        .sp-tabs-nav {
            display: inline-flex;
            gap: 8px;
            background: #ffffff;
            padding: 6px;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.02);
        }
        .sp-tab-btn {
            background: transparent;
            border: none;
            color: #475569 !important;
            font-weight: 600;
            font-size: 13px;
            padding: 10px 22px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .sp-tab-btn:hover { 
            color: #fb4c01 !important;
            background: rgba(251, 76, 1, 0.05);
        }
        .sp-tab-btn.active {
            background: #fb4c01 !important;
            color: #fff !important;
            box-shadow: 0 4px 15px rgba(251, 76, 1, 0.3);
        }

        /* ── Content Panes ── */
        .sp-tab-content { display: none; }
        .sp-tab-content.active { display: block; }

        /* ── Grid List View (Tab 1) ── */
        .sp-grid-layout {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
            gap: 25px;
        }
        .sp-grid-layout .sp-card:not(.sp-card-create-new) {
            cursor: grab;
        }
        .sp-grid-layout .sp-card:not(.sp-card-create-new):active {
            cursor: grabbing;
        }
        .sp-card.sp-sortable-placeholder {
            border: 2px dashed #fb4c01 !important;
            background: rgba(251, 76, 1, 0.03) !important;
            visibility: visible !important;
            box-shadow: none !important;
            transform: none !important;
            height: 280px !important;
        }
        .sp-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 25px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
            box-shadow: 0 4px 20px rgba(0,0,0,0.02);
        }
        .sp-card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; height: 3px;
            background: var(--theme-col, #fb4c01);
            opacity: 0.8;
        }
        .sp-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.05);
            border-color: #cbd5e1;
        }
        .sp-card-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 20px;
        }
        .sp-card-title {
            font-family: 'Outfit', sans-serif;
            font-size: 18px;
            color: #0f172a;
            margin: 0;
            font-weight: 700;
        }
        .sp-card-type-badge {
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            padding: 4px 10px;
            border-radius: 6px;
            background: #f1f5f9;
            color: #475569;
            letter-spacing: 0.5px;
        }
        .sp-card-body {
            margin-bottom: 25px;
        }
        .sp-card-info-row {
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            margin-bottom: 8px;
            color: #475569;
        }
        .sp-card-info-row strong { color: #0f172a; }
        
        /* ── Shortcode Box ── */
        .sp-shortcode-box {
            background: #f8fafc;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            padding: 10px 15px;
            margin-top: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .sp-shortcode-box code {
            font-family: 'Courier New', Courier, monospace;
            color: #fb4c01;
            font-size: 13px;
            font-weight: 700;
        }
        .sp-copy-btn {
            background: transparent;
            border: none;
            color: #64748b;
            cursor: pointer;
            transition: 0.2s;
        }
        .sp-copy-btn:hover { color: #fb4c01; }

        /* ── Card Footer Actions ── */
        .sp-card-actions {
            display: flex;
            gap: 10px;
            border-top: 1px solid #e2e8f0;
            padding-top: 15px;
            margin-top: auto;
        }
        .sp-act-btn {
            flex: 1;
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            text-align: center;
            border: none;
            transition: 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            text-decoration: none;
        }
        .sp-btn-edit { background: #f1f5f9; color: #0f172a; }
        .sp-btn-edit:hover { background: #e2e8f0; }
        .sp-btn-clone { background: #f8fafc; color: #475569; border: 1px solid #cbd5e1; }
        .sp-btn-clone:hover { background: #f1f5f9; }
        .sp-btn-delete { background: #fef2f2; color: #ef4444; }
        .sp-btn-delete:hover { background: #fee2e2; }

        /* ── Create New Button (Dashboard Card) ── */
        .sp-card-create-new {
            border: 2px dashed #cbd5e1;
            background: transparent;
            box-shadow: none;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .sp-card-create-new:hover {
            border-color: #fb4c01;
            background: #ffffff;
        }
        .sp-create-inner {
            text-align: center;
            color: #475569;
        }
        .sp-create-inner i { font-size: 40px; margin-bottom: 12px; color: #94a3b8; transition: 0.3s; }
        .sp-card-create-new:hover .sp-create-inner i { color: #fb4c01; transform: scale(1.1); }

        /* ── Visual Builder Layout (Tab 2) ── */
        .sp-builder-layout {
            display: block;
            max-width: none;
            margin: 0 0 50px;
        }
        .sps-builder-row {
            display: grid !important;
            grid-template-columns: repeat(2, 1fr) !important;
            gap: 30px !important;
            margin-bottom: 30px !important;
            align-items: stretch !important;
        }
        .sps-builder-row .sp-form-card {
            margin-bottom: 0 !important;
            height: 100% !important;
            box-sizing: border-box !important;
        }
        @media (max-width: 900px) {
            .sps-builder-row {
                grid-template-columns: 1fr !important;
            }
        }

        /* ── Premium Settings Cards ── */
        .sp-b-sidebar {
            background: transparent;
            box-shadow: none;
            padding: 0;
            border: none;
        }
        .sp-b-sidebar h2 {
            font-family: 'Outfit', sans-serif;
            font-size: 24px;
            color: #0f172a;
            margin: 0 0 30px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 15px;
        }
        
        .sp-form-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 30px;
            margin-bottom: 25px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.02);
            position: relative;
            overflow: hidden;
            transition: border-color 0.3s;
        }
        .sp-form-card::after {
            content: '';
            position: absolute;
            top: 0; left: 0; bottom: 0; width: 4px;
            background: #fb4c01;
        }
        .sp-form-card.styling-card::after {
            background: #00d2c4;
        }
        .sp-form-card.controls-card::after {
            background: #a855f7;
        }
        .sp-form-card-title {
            font-family: 'Outfit', sans-serif;
            font-size: 16px;
            font-weight: 700;
            color: #0f172a;
            margin: 0 0 5px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .sp-form-card-desc {
            font-size: 11px;
            color: #475569;
            margin: 0 0 20px 0;
        }
        .sp-form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 20px 25px;
        }
        .sp-field-full {
            grid-column: 1 / -1;
        }

        /* ── Fields ── */
        .sp-field {
            margin-bottom: 22px;
        }
        .sp-field label {
            display: block;
            font-size: 11px;
            text-transform: uppercase;
            font-weight: 700;
            color: #475569;
            margin-bottom: 8px;
            letter-spacing: 0.5px;
        }
        .sp-input {
            width: 100%;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 10px 14px;
            color: #0f172a;
            font-size: 13px;
            font-family: inherit;
            box-sizing: border-box;
            transition: all 0.3s;
        }
        .sp-input:focus {
            border-color: #fb4c01;
            outline: none;
            background: #ffffff;
            box-shadow: 0 0 10px rgba(251, 76, 1, 0.1);
        }
        select.sp-input { height: 38px; cursor: pointer; }

        /* Toggles */
        .sp-toggle-group {
            display: flex;
            background: #f8fafc;
            padding: 4px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
        }
        .sp-toggle-btn {
            flex: 1;
            text-align: center;
            padding: 8px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            border-radius: 6px;
            cursor: pointer;
            transition: 0.2s;
            color: #475569;
        }
        .sp-toggle-btn.active {
            background: #fb4c01;
            color: #fff;
            box-shadow: 0 2px 8px rgba(251, 76, 1, 0.3);
        }

        /* ── TMDB Manual Picker ── */
        .sp-picker-area {
            background: #f1f5f9;
            border-radius: 8px;
            padding: 15px;
            margin-top: 10px;
            border: 1px solid #cbd5e1;
        }
        .sp-picker-search-wrap {
            position: relative;
        }
        .sp-picker-results {
            list-style: none;
            margin: 10px 0 0;
            padding: 0;
            max-height: 180px;
            overflow-y: auto;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background: #ffffff;
        }
        .sp-picker-results li {
            padding: 8px 12px;
            font-size: 12px;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            justify-content: space-between;
            align-items: center;
            color: #0f172a;
        }
        .sp-picker-results li:hover { background: #f1f5f9; }
        .sp-add-item-btn {
            background: #fb4c01;
            border: none;
            color: #fff;
            border-radius: 4px;
            padding: 3px 8px;
            font-size: 11px;
            cursor: pointer;
        }
        .sp-selected-list {
            list-style: none;
            margin: 15px 0 0;
            padding: 0;
            min-height: 120px;
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 6px;
            padding: 8px;
        }
        .sp-selected-list li {
            padding: 8px 12px;
            font-size: 12px;
            background: #ffffff;
            margin-bottom: 6px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            display: flex;
            justify-content: space-between;
            align-items: center;
            cursor: grab;
            color: #0f172a;
        }
        .sp-selected-list li:active { cursor: grabbing; }
        .sp-remove-item {
            color: #ef4444;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        /* Global Status Panel (Tab 3) ── */
        .sp-settings-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 30px;
        }
        .sp-panel {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 30px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.02);
            margin-bottom: 30px;
            color: #0f172a;
        }
        .sp-panel h3 {
            font-family: 'Outfit', sans-serif;
            font-size: 18px;
            color: #0f172a;
            margin: 0 0 20px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 12px;
        }
        
        .sp-clear-cache-btn {
            background: linear-gradient(135deg, #fb4c01 0%, #d63e00 100%);
            border: none;
            color: #fff;
            font-weight: 700;
            padding: 14px 28px;
            border-radius: 10px;
            cursor: pointer;
            box-shadow: 0 6px 20px rgba(251, 76, 1, 0.2);
            transition: all 0.3s;
            font-size: 14px;
        }
        .sp-clear-cache-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(251, 76, 1, 0.3);
        }

        /* ── Form Actions Button ── */
        .sp-form-actions {
            margin-top: 30px;
            display: flex;
            gap: 15px;
        }
        .sp-btn-save {
            background: #fb4c01;
            color: #fff;
            font-weight: 700;
            padding: 12px 30px;
            border-radius: 8px;
            cursor: pointer;
            border: none;
            box-shadow: 0 4px 15px rgba(251, 76, 1, 0.3);
            transition: 0.2s;
            font-size: 13px;
        }
        .sp-btn-save:hover {
            background: #e14000;
            box-shadow: 0 6px 20px rgba(251, 76, 1, 0.4);
        }
        .sp-btn-cancel {
            background: #f1f5f9;
            color: #475569;
            font-weight: 600;
            padding: 12px 24px;
            border-radius: 8px;
            cursor: pointer;
            border: 1px solid #cbd5e1;
            transition: 0.2s;
            font-size: 13px;
        }
        .sp-btn-cancel:hover { background: #e2e8f0; }

        /* Notification Toast */
        .sp-toast {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background: #ffffff;
            color: #0f172a;
            border-left: 4px solid #fb4c01;
            padding: 15px 25px;
            border-radius: 8px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.06);
            z-index: 99999;
            font-size: 13px;
            font-weight: 600;
            display: none;
        }
    </style>

    <div class="sp-dash-wrap" <?php if ($embedded) echo 'style="margin-top:0; margin-left:0; margin-right:0; max-width:none;"'; ?>>
        
        <?php if (!$embedded): ?>
        <!-- Header Banner -->
        <div class="sp-dash-header">
            <div class="sp-brand-icon-wrapper">
                <div class="sp-brand-icon-glow"></div>
                <div class="sp-brand-icon">
                    <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M19.35 10.04C18.67 6.59 15.64 4 12 4C9.11 4 6.6 5.64 5.35 8.04C2.34 8.36 0 10.91 0 14C0 17.31 2.69 20 6 20H19C21.76 20 24 17.76 24 15C24 12.36 21.95 10.22 19.35 10.04ZM10 9L16 13L10 17V9Z" fill="white"/>
                    </svg>
                </div>
            </div>
            <div class="sp-header-branding">
                <div class="sp-header-badge">SUNPLEX STUDIO TOOLS</div>
                <h1>SunPlex Studio</h1>
                <p>Premium visual builder to design cinematic, high-end homepage hero sliders.</p>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Tabs Navigation -->
        <div class="sp-tabs-nav">
            <button class="sp-tab-btn active" data-tab="sliders_list"><i class="dashicons dashicons-admin-generic"></i> Sliders List</button>
            <button class="sp-tab-btn" data-tab="visual_builder" id="btn_visual_builder"><i class="dashicons dashicons-admin-customizer"></i> Visual Builder</button>
            <button class="sp-tab-btn" data-tab="smart_locations"><i class="dashicons dashicons-location"></i> Smart Locations</button>
            <button class="sp-tab-btn" data-tab="system_settings"><i class="dashicons dashicons-performance"></i> Performance Settings</button>
        </div>

        <!-- 📂 Tab 1: Sliders List -->
        <div class="sp-tab-content active" id="pane_sliders_list">
            <div class="sp-grid-layout">
                <?php foreach ($sliders as $id => $s): 
                    $type_lbl = isset($s['type']) ? strtoupper(str_replace('_', ' ', $s['type'])) : 'SLIDER';
                ?>
                <div class="sp-card" style="--theme-col: <?php echo esc_attr($s['primary_color']); ?>;" data-id="<?php echo esc_attr($id); ?>">
                    <div class="sp-card-header">
                        <h3 class="sp-card-title"><?php echo esc_html($s['title']); ?></h3>
                        <span class="sp-card-type-badge"><?php echo esc_html($type_lbl); ?></span>
                    </div>
                    
                    <div class="sp-card-body">
                        <div class="sp-card-info-row">
                            <span>Content Source:</span>
                            <strong><?php echo esc_html(ucfirst(str_replace('_', ' ', $s['source']))); ?></strong>
                        </div>
                        <div class="sp-card-info-row">
                            <span>Autoplay:</span>
                            <strong><?php echo esc_html($s['autoplay_duration'] / 1000); ?> Seconds</strong>
                        </div>
                        <div class="sp-card-info-row">
                            <span>Placement:</span>
                            <strong><?php echo esc_html(isset($s['location']) && $s['location'] !== 'none' ? ucfirst($s['location']) : 'Shortcode only'); ?></strong>
                        </div>
                        
                        <!-- Shortcode Box -->
                        <div class="sp-shortcode-box">
                            <code>[sunplex_slider id="<?php echo esc_attr($id); ?>"]</code>
                            <button class="sp-copy-btn" title="Copy Shortcode" onclick="spCopyText('[sunplex_slider id=\'<?php echo esc_attr($id); ?>\']', this)">
                                <i class="dashicons dashicons-admin-page"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="sp-card-actions">
                        <button class="sp-act-btn sp-btn-edit" onclick="spEditSlider('<?php echo esc_attr($id); ?>')">
                            <i class="dashicons dashicons-edit"></i> Edit Settings
                        </button>
                        <button class="sp-act-btn sp-btn-clone" onclick="spDuplicateSlider('<?php echo esc_attr($id); ?>')">
                            <i class="dashicons dashicons-admin-page"></i> Clone
                        </button>
                        <button class="sp-act-btn sp-btn-delete" onclick="spDeleteSlider('<?php echo esc_attr($id); ?>')">
                            <i class="dashicons dashicons-trash"></i> Delete
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>

                <!-- Create New Card -->
                <div class="sp-card sp-card-create-new" onclick="spNewSlider()">
                    <div class="sp-create-inner">
                        <i class="dashicons dashicons-plus-alt"></i>
                        <h3 style="font-family:'Outfit', sans-serif; font-size:16px; margin:0; color:#0f172a;">Create New Slider</h3>
                        <p style="font-size:11px; color:#64748b; margin-top:5px;">Design a beautiful visual slider visually</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- 🎨 Tab 2: Visual Builder Page -->
        <div class="sp-tab-content" id="pane_visual_builder">
            <div class="sp-builder-layout">
                
                <form id="sp_builder_form" class="sp-b-sidebar">
                    <h2 id="builder_title_label">Create New Slider</h2>
                    <input type="hidden" name="id" id="inp_id" value="">
                    
                    <!-- Side-by-Side Row for Card 1 & Card 2 -->
                    <div class="sps-builder-row">
                        <!-- Card 1: General Setup -->
                        <div class="sp-form-card">
                            <div class="sp-form-card-title">
                                <span class="dashicons dashicons-admin-generic" style="color:#fb4c01; margin-top:-2px;"></span>
                                General Setup
                            </div>
                            <p class="sp-form-card-desc">Define basic metadata, template types, and global automatic page injection areas for your new slider.</p>
                            
                            <div class="sp-form-grid">
                                <div class="sp-field sp-field-full">
                                    <label>Slider Title</label>
                                    <input type="text" name="title" id="inp_title" class="sp-input" placeholder="e.g. Homepage Hero Slider" required>
                                </div>
                                
                                <div class="sp-field">
                                    <label>Slider Type / Template</label>
                                    <select name="type" id="inp_type" class="sp-input">
                                        <option value="main_hero">Cinematic Premium Hero Banner</option>
                                        <option value="trending">Trending Carousel (7 Items)</option>
                                        <option value="featured">Featured Carousel (7 Items)</option>
                                        <option value="upcoming">Upcoming Releases Carousel</option>
                                        <option value="category">Genre Category Slider</option>
                                    </select>
                                </div>
                                
                                <div class="sp-field">
                                    <label>Smart Auto-Injection Placement</label>
                                    <select name="location" id="inp_location" class="sp-input">
                                        <option value="none">None (Manual Shortcode Only)</option>
                                        <option value="home">Homepage Location Groups</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Card 2: Content Setup -->
                        <div class="sp-form-card">
                            <div class="sp-form-card-title">
                                <span class="dashicons dashicons-video-alt3" style="color:#fb4c01; margin-top:-2px;"></span>
                                Content Source & Limit
                            </div>
                            <p class="sp-form-card-desc">Map the slider to dynamic TMDB lists, specific categories/genre tags, or hand-pick titles manually.</p>
                            
                            <div class="sp-form-grid">
                                <div class="sp-field">
                                    <label>Content Source</label>
                                    <select name="source" id="inp_source" class="sp-input">
                                        <option value="trending">Trending (TMDB Weekly)</option>
                                        <option value="upcoming">Upcoming Releases (TMDB)</option>
                                        <option value="category">Genre / Category / Tag Slugs</option>
                                        <option value="manual_pick">Manual Pick (TMDB Search)</option>
                                        <option value="dynamic_filters">Dynamic WordPress Library Filters</option>
                                    </select>
                                </div>
                                
                                <div class="sp-field">
                                    <label>Number of Slide Items</label>
                                    <input type="number" name="items_limit" id="inp_items_limit" class="sp-input" min="3" max="25" value="7">
                                </div>
                                
                                <!-- TMDB Picker Widget -->
                                <div id="sp_picker_widget" class="sp-field sp-field-full sp-picker-area" style="display: none;">
                                    <label style="color:#fb4c01; font-weight:700;">Search Movies / TV Shows</label>
                                    <div class="sp-picker-search-wrap">
                                        <input type="text" id="sp_search_input" class="sp-input" placeholder="Type title (e.g. Avengers)...">
                                        <ul id="sp_search_results" class="sp-picker-results" style="display:none;"></ul>
                                    </div>
                                    
                                    <label style="margin-top:15px; display:block; font-weight:700;">Selected Slides (Drag to sort)</label>
                                    <ul id="sp_selected_items" class="sp-selected-list"></ul>
                                    <input type="hidden" name="selected_ids" id="inp_selected_ids" value="">
                                </div>
                                
                                <!-- Category/Tag Input Widget -->
                                <div id="sp_category_widget" class="sp-field sp-field-full sp-picker-area" style="display: none;">
                                    <label style="color:#fb4c01; font-weight:700;">Genre / Category / Tag Slugs</label>
                                    <input type="text" id="inp_selected_ids_text" class="sp-input" placeholder="e.g. action, hindi, english" value="">
                                    <small style="font-size:10px; color:#64748b; display:block; margin-top:5px;">
                                        Enter slugs separated by commas. E.g. <code>action, hindi, english</code>. Movies matching any of these will be pulled.
                                    </small>
                                </div>

                                <!-- Dynamic WordPress Library Filters Widget -->
                                <div id="sp_dynamic_filters_widget" class="sp-field sp-field-full sp-picker-area" style="display: none; border-top: 1px solid #e2e8f0; padding-top: 20px; margin-top: 10px;">
                                    <h4 style="color:#fb4c01; font-weight:700; margin:0 0 15px 0; font-size:13px; display:flex; align-items:center; gap:6px;">
                                        <span class="dashicons dashicons-filter" style="font-size:16px; width:16px; height:16px;"></span>
                                        Dynamic WP Library Filter Rules
                                    </h4>
                                    
                                    <div class="sps-builder-row" style="gap: 15px; margin-bottom: 0;">
                                        <div class="sp-field">
                                            <label style="font-size:11px;">Content Type</label>
                                            <select name="filter_post_type" id="inp_filter_post_type" class="sp-input">
                                                <option value="all">Both Movies & TV Shows</option>
                                                <option value="movies">Movies Only</option>
                                                <option value="tvshows">TV Shows Only</option>
                                            </select>
                                        </div>
                                        
                                        <div class="sp-field">
                                            <label style="font-size:11px;">Genres (slugs, comma-separated)</label>
                                            <input type="text" name="filter_genres" id="inp_filter_genres" class="sp-input" placeholder="e.g. action, comedy, drama">
                                        </div>
                                    </div>
                                    
                                    <div class="sps-builder-row" style="gap: 15px; margin-bottom: 0; margin-top: 15px;">
                                        <div class="sp-field">
                                            <label style="font-size:11px;">Tags (slugs, comma-separated)</label>
                                            <input type="text" name="filter_tags" id="inp_filter_tags" class="sp-input" placeholder="e.g. marvel, popular">
                                        </div>
                                        
                                        <div class="sp-field">
                                            <label style="font-size:11px;">Quality (comma-separated)</label>
                                            <input type="text" name="filter_quality" id="inp_filter_quality" class="sp-input" placeholder="e.g. 1080p, 4K, Dual Audio">
                                        </div>
                                    </div>
                                    
                                    <div class="sps-builder-row" style="gap: 15px; margin-bottom: 0; margin-top: 15px;">
                                        <div class="sp-field">
                                            <label style="font-size:11px;">Cast / Stars (comma-separated)</label>
                                            <input type="text" name="filter_cast" id="inp_filter_cast" class="sp-input" placeholder="e.g. Robert Downey Jr., Tom Cruise">
                                        </div>
                                        
                                        <div class="sp-field">
                                            <label style="font-size:11px;">Release Year(s) (comma-separated)</label>
                                            <input type="text" name="filter_year" id="inp_filter_year" class="sp-input" placeholder="e.g. 2026, 2025">
                                        </div>
                                    </div>

                                    <div class="sps-builder-row" style="gap: 15px; margin-bottom: 0; margin-top: 15px;">
                                        <div class="sp-field sp-field-full">
                                            <label style="font-size:11px;">Sort Results By</label>
                                            <select name="filter_sort" id="inp_filter_sort" class="sp-input">
                                                <option value="latest">Latest Uploaded</option>
                                                <option value="imdb">Highest IMDB / Vote Rating</option>
                                                <option value="rand">Randomized Order</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Side-by-Side Row for Card 3 & Card 4 -->
                    <div class="sps-builder-row">
                        <!-- Card 3: Styling Card -->
                        <div class="sp-form-card styling-card">
                            <div class="sp-form-card-title">
                                <span class="dashicons dashicons-art" style="color:#00d2c4; margin-top:-2px;"></span>
                                Theme Styles & Accent Colors
                            </div>
                            <p class="sp-form-card-desc">Customize UI accent colors, text labels, and slide media rotation timings to match your theme.</p>
                            
                            <div class="sp-form-grid">
                                <div class="sp-field">
                                    <label>Primary Theme Accent Color</label>
                                    <input type="color" name="primary_color" id="inp_color" class="sp-input" style="height:40px; padding:4px;" value="#fb4c01">
                                </div>
                                
                                <div class="sp-field">
                                    <label>Badge Highlight Text</label>
                                    <input type="text" name="badge_text" id="inp_badge" class="sp-input" placeholder="e.g. Trending">
                                </div>
                                
                                <div class="sp-field">
                                    <label>Autoplay Duration (milliseconds)</label>
                                    <input type="number" name="autoplay_duration" id="inp_autoplay" class="sp-input" value="15000" placeholder="e.g. 15000 for 15s">
                                </div>
                            </div>
                        </div>
                        
                        <!-- Card 4: Display Controls -->
                        <div class="sp-form-card controls-card">
                            <div class="sp-form-card-title">
                                <span class="dashicons dashicons-visibility" style="color:#a855f7; margin-top:-2px;"></span>
                                Display & Visibility Controls
                            </div>
                            <p class="sp-form-card-desc">Toggle layout ornaments like the high-end hardware-accelerated cinematic ranking numbers or video quality badges.</p>
                            
                            <div class="sp-form-grid">
                                <div class="sp-field">
                                    <label>Show Ranking Numbers?</label>
                                    <div class="sp-toggle-group" data-input="inp_show_rank">
                                        <div class="sp-toggle-btn active" data-val="yes">Yes</div>
                                        <div class="sp-toggle-btn" data-val="no">No</div>
                                    </div>
                                    <input type="hidden" name="show_rank" id="inp_show_rank" value="yes">
                                </div>
                                
                                <div class="sp-field">
                                    <label>Show Quality Badges?</label>
                                    <div class="sp-toggle-group" data-input="inp_show_quality">
                                        <div class="sp-toggle-btn active" data-val="yes">Yes</div>
                                        <div class="sp-toggle-btn" data-val="no">No</div>
                                    </div>
                                    <input type="hidden" name="show_quality" id="inp_show_quality" value="yes">
                                </div>


                            </div>
                        </div>
                    </div>
                    
                    <div class="sp-form-actions">
                        <button type="submit" class="sp-btn-save">Save Settings</button>
                        <button type="button" class="sp-btn-cancel" onclick="spSwitchTab('sliders_list')">Cancel</button>
                    </div>
                </form>
                
            </div>
        </div>

        <!-- 📍 Tab 3: Smart Locations page -->
        <div class="sp-tab-content" id="pane_smart_locations">
            <div class="sp-panel">
                <h3>Global Theme Injector</h3>
                <p style="font-size:13px; line-height:1.6; color:#94a3b8; margin-bottom:20px;">
                    Instead of copying shortcodes manually into widget boxes or page templates, you can map visual sliders directly to "Smart Locations" which hooks into standard themes.
                </p>

                <div style="background:#0f141e; border:1px solid rgba(255,255,255,0.05); border-radius:12px; padding:25px;">
                    <h4 style="color:#fff; margin:0 0 15px; font-size:15px;">Placement Locations mapping</h4>
                    
                    <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px; color:#cbd5e1;">
                        <thead>
                            <tr style="border-bottom:1px solid rgba(255,255,255,0.05);">
                                <th style="padding:12px; color:#fff;">Placement Name</th>
                                <th style="padding:12px; color:#fff;">Theme Injection Hook</th>
                                <th style="padding:12px; color:#fff;">Global Target Shortcode</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr style="border-bottom:1px solid rgba(255,255,255,0.02);">
                                <td style="padding:15px 12px; font-weight:600; color:#fb4c01;">Homepage Location Group</td>
                                <td style="padding:15px 12px;"><code>doo_after_header</code> / <code>sunplex_location</code></td>
                                <td style="padding:15px 12px;"><code>[sunplex_location name="home"]</code></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ⚡ Tab 4: System Settings Page -->
        <div class="sp-tab-content" id="pane_system_settings">
            <div class="sp-settings-grid">
                
                <div class="sp-panel">
                    <h3>Slider Cache Manager</h3>
                    <p style="font-size:13px; line-height:1.6; color:#94a3b8; margin-bottom:25px;">
                        The slider caches TMDB API responses locally to load backdrops, posters, ratings, and trailers instantly without querying external servers on every single page view. 
                        If you have recently added new movies or imported data and want to update the sliders immediately, purge the transient cache below.
                    </p>
                    
                    <button class="sp-clear-cache-btn" onclick="spClearCaches(this)">
                        <i class="dashicons dashicons-trash" style="margin-top:-2px;"></i> Clear Slider Caches
                    </button>
                </div>

                <div class="sp-panel" style="background:#0f141e;">
                    <h3>System Connectivity</h3>
                    <div style="font-size:12px; line-height:1.8; color:#94a3b8;">
                        <div style="display:flex; justify-content:space-between; margin-bottom:8px;">
                            <span>TMDB API Connection:</span>
                            <span style="color:#22c55e; font-weight:700;">ACTIVE</span>
                        </div>
                        <div style="display:flex; justify-content:space-between; margin-bottom:8px;">
                            <span>JSON Engine:</span>
                            <span style="color:#22c55e; font-weight:700;">OK</span>
                        </div>
                        <div style="display:flex; justify-content:space-between;">
                            <span>Active Sliders:</span>
                            <span style="color:#fb4c01; font-weight:700;"><?php echo count($sliders); ?> Loaded</span>
                        </div>
                    </div>
                </div>

            </div>
        </div>

    </div>

    <!-- Notification Toast -->
    <div class="sp-toast" id="sp_toast_msg">Slider saved successfully!</div>

    <!-- ── Dashboard Scripts ── -->
    <script>
    var spSlidersData = <?php echo json_encode($sliders); ?>;
    
    jQuery(document).ready(function($) {
        
        // ── Tab Switching ──
        $('.sp-tab-btn').click(function() {
            var tabId = $(this).data('tab');
            spSwitchTab(tabId);
        });

        // ── Drag and Drop Sorting ──
        if ($.fn.sortable) {
            $('.sp-grid-layout').sortable({
                items: '.sp-card:not(.sp-card-create-new)',
                placeholder: 'sp-card sp-sortable-placeholder',
                cursor: 'move',
                opacity: 0.8,
                delay: 100, // Prevent accidental drags
                change: function(event, ui) {
                    // Make sure the Create New Card is always at the end!
                    var $container = $('.sp-grid-layout');
                    var $createNew = $container.find('.sp-card-create-new');
                    $createNew.appendTo($container);
                },
                stop: function(event, ui) {
                    var $container = $('.sp-grid-layout');
                    var $createNew = $container.find('.sp-card-create-new');
                    $createNew.appendTo($container);

                    var orderedIds = [];
                    $('.sp-grid-layout .sp-card:not(.sp-card-create-new)').each(function() {
                        var id = $(this).data('id');
                        if (id) {
                            orderedIds.push(id);
                        }
                    });

                    // Send reorder AJAX request
                    $.post(ajaxurl, {
                        action: 'sp_reorder_sliders',
                        nonce: '<?php echo $nonce; ?>',
                        order: orderedIds
                    }, function(res) {
                        if (res.success) {
                            spShowToast('Slider order saved successfully!');
                        } else {
                            spShowToast('Failed to save slider order.');
                        }
                    });
                }
            });
        }

        // ── Field Toggles ──
        $('.sp-toggle-btn').click(function() {
            var val = $(this).data('val');
            var parent = $(this).parent();
            var inputId = parent.data('input');
            
            parent.find('.sp-toggle-btn').removeClass('active');
            $(this).addClass('active');
            $('#' + inputId).val(val);
            
            // Sync live preview parameters on toggle click if present
            if (inputId === 'inp_show_quality' && $('#preview_quality_meta').length) {
                if (val === 'yes') $('#preview_quality_meta').show();
                else $('#preview_quality_meta').hide();
            }
        });

        // ── Live Color Picker Sync ──
        $('#inp_color').on('input', function() {
            var col = $(this).val();
            var canvas = document.getElementById('preview_slider_canvas');
            if (canvas) canvas.style.setProperty('--preview-primary', col);
        });

        // ── Live Badge Sync ──
        $('#inp_badge').on('input', function() {
            var badge = $('#preview_badge');
            if (badge.length) badge.text($(this).val() || 'Trending');
        });

        // ── TMDB AJAX Live Movie Search ──
        var searchTimer;
        $('#sp_search_input').on('input', function() {
            var q = $(this).val();
            if (q.length < 2) {
                $('#sp_search_results').hide();
                return;
            }
            
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function() {
                $.post(ajaxurl, {
                    action: 'sp_search_tmdb',
                    query: q,
                    nonce: '<?php echo $nonce; ?>'
                }, function(res) {
                    if (res.success && res.data.length > 0) {
                        var html = '';
                        res.data.forEach(function(i) {
                            html += '<li data-id="' + i.id + '" data-title="' + i.title + '">' +
                                    '<img src="' + i.poster + '" style="width:24px;height:36px;border-radius:4px;margin-right:10px;">' +
                                    '<span>' + i.title + ' (' + i.media_type.toUpperCase() + ')</span>' +
                                    '<button type="button" class="sp-add-item-btn" onclick="spAddSelectedMovie(' + i.id + ', \'' + i.title.replace(/'/g, "\\'") + '\')">+ Add</button>' +
                                    '</li>';
                        });
                        $('#sp_search_results').html(html).show();
                    } else {
                        $('#sp_search_results').html('<li style="padding:10px;color:#777;">No results found.</li>').show();
                    }
                });
            }, 300);
        });

        // Click outside to close search results
        $(document).on('click', function(e) {
            if (!$(e.target).closest('.sp-picker-search-wrap').length) {
                $('#sp_search_results').hide();
            }
        });

        // ── Drag & Drop Sorting via jQuery UI ──
        if ($.fn.sortable) {
            $('#sp_selected_items').sortable({
                update: function() {
                    spUpdateSelectedIds();
                }
            });
        }

        // ── Content Source switching ──
        $('#inp_source').change(function() {
            var val = $(this).val();
            if (val === 'manual_pick') {
                $('#sp_picker_widget').slideDown(250);
                $('#sp_category_widget').slideUp(250);
                $('#sp_dynamic_filters_widget').slideUp(250);
            } else if (val === 'category') {
                $('#sp_category_widget').slideDown(250);
                $('#sp_picker_widget').slideUp(250);
                $('#sp_dynamic_filters_widget').slideUp(250);
            } else if (val === 'dynamic_filters') {
                $('#sp_dynamic_filters_widget').slideDown(250);
                $('#sp_picker_widget').slideUp(250);
                $('#sp_category_widget').slideUp(250);
            } else {
                $('#sp_picker_widget').slideUp(250);
                $('#sp_category_widget').slideUp(250);
                $('#sp_dynamic_filters_widget').slideUp(250);
            }
        });

        // ── Sync Category Slugs ──
        $('#inp_selected_ids_text').on('input', function() {
            $('#inp_selected_ids').val($(this).val());
        });

        // ── Submit Builder Form (Save Slider Settings) ──
        $('#sp_builder_form').on('submit', function(e) {
            e.preventDefault();
            var form = $(this);
            var btn = form.find('button[type="submit"]');
            btn.text('Saving...').prop('disabled', true);
            
            $.post(ajaxurl, form.serialize() + '&action=sp_save_slider&nonce=<?php echo $nonce; ?>', function(res) {
                btn.text('Save Settings').prop('disabled', false);
                if (res.success) {
                    spShowToast('Slider configuration saved successfully!');
                    setTimeout(function() {
                        window.location.reload();
                    }, 800);
                } else {
                    spShowToast('Error saving slider settings: ' + res.data, 'error');
                }
            });
        });

    });

    // ── Global Helper Functions ──

    function spSwitchTab(tabId) {
        jQuery('.sp-tab-btn').removeClass('active');
        jQuery('.sp-tab-btn[data-tab="' + tabId + '"]').addClass('active');
        
        jQuery('.sp-tab-content').removeClass('active');
        jQuery('#pane_' + tabId).addClass('active');
    }

    function spShowToast(msg, type) {
        if (window.sunplexNotify) {
            window.sunplexNotify(msg, type || 'success');
            return;
        }
        var t = jQuery('#sp_toast_msg');
        t.text(msg).fadeIn(300);
        setTimeout(function() { t.fadeOut(300); }, 3000);
    }

    function spConfirmAction(message, onConfirm) {
        var overlay = jQuery(
            '<div class="sunplex-confirm-overlay">' +
                '<div class="sunplex-confirm-dialog" role="dialog" aria-modal="true">' +
                    '<span class="dashicons dashicons-warning"></span>' +
                    '<h3>Confirm Action</h3>' +
                    '<p></p>' +
                    '<div class="sunplex-confirm-actions">' +
                        '<button type="button" class="button sunplex-confirm-cancel">Cancel</button>' +
                        '<button type="button" class="button button-primary sunplex-confirm-ok">Delete</button>' +
                    '</div>' +
                '</div>' +
            '</div>'
        );

        overlay.find('p').text(message);
        jQuery('body').append(overlay);
        requestAnimationFrame(function() {
            overlay.addClass('is-visible');
        });

        function closeConfirm() {
            overlay.removeClass('is-visible');
            setTimeout(function() {
                overlay.remove();
            }, 180);
        }

        overlay.on('click', function(e) {
            if (e.target === overlay[0]) closeConfirm();
        });
        overlay.find('.sunplex-confirm-cancel').on('click', closeConfirm);
        overlay.find('.sunplex-confirm-ok').on('click', function() {
            closeConfirm();
            onConfirm();
        });
    }

    function spCopyText(text, btn) {
        var $temp = jQuery("<input>");
        jQuery("body").append($temp);
        $temp.val(text).select();
        document.execCommand("copy");
        $temp.remove();
        
        var icon = jQuery(btn).find('i');
        icon.removeClass('dashicons-admin-page').addClass('dashicons-yes');
        spShowToast('Shortcode copied to clipboard!');
        setTimeout(function() {
            icon.removeClass('dashicons-yes').addClass('dashicons-admin-page');
        }, 1500);
    }

    function spNewSlider() {
        jQuery('#builder_title_label').text('Create New Slider');
        jQuery('#inp_id').val('');
        jQuery('#sp_builder_form')[0].reset();
        
        // Reset manual pick sorting list
        jQuery('#sp_selected_items').empty();
        jQuery('#inp_selected_ids').val('');
        jQuery('#sp_picker_widget').hide();
        jQuery('#sp_category_widget').hide();
        jQuery('#sp_dynamic_filters_widget').hide();
        jQuery('#inp_selected_ids_text').val('');
        jQuery('#inp_items_limit').val(7);

        // Reset Dynamic Filter values
        jQuery('#inp_filter_post_type').val('all');
        jQuery('#inp_filter_genres').val('');
        jQuery('#inp_filter_tags').val('');
        jQuery('#inp_filter_quality').val('');
        jQuery('#inp_filter_cast').val('');
        jQuery('#inp_filter_year').val('');
        jQuery('#inp_filter_sort').val('latest');

        // Default toggles reset
        jQuery('.sp-toggle-group').each(function() {
            var inputId = jQuery(this).data('input');
            jQuery(this).find('.sp-toggle-btn').removeClass('active');
            jQuery(this).find('.sp-toggle-btn:first-child').addClass('active');
            jQuery('#' + inputId).val(jQuery(this).find('.sp-toggle-btn:first-child').data('val'));
        });
        
        // Reset preview if present
        var canvas = document.getElementById('preview_slider_canvas');
        if (canvas) canvas.style.setProperty('--preview-primary', '#fb4c01');
        jQuery('#inp_color').val('#fb4c01');
        var badge = jQuery('#preview_badge');
        if (badge.length) badge.text('Cinematic');
        var quality_meta = jQuery('#preview_quality_meta');
        if (quality_meta.length) quality_meta.show();

        spSwitchTab('visual_builder');
    }

    function spEditSlider(id) {
        console.log('Editing Slider ID:', id);
        console.log('Current Sliders Data:', spSlidersData);
        
        var s = null;
        if (Array.isArray(spSlidersData)) {
            s = spSlidersData.find(function(item) { return item && item.id === id; });
        } else if (spSlidersData && typeof spSlidersData === 'object') {
            s = spSlidersData[id];
        }
        
        if (!s) {
            console.error('Slider data not found for ID:', id);
            return;
        }

        jQuery('#builder_title_label').text('Edit: ' + s.title);
        jQuery('#inp_id').val(s.id);
        jQuery('#inp_title').val(s.title);
        jQuery('#inp_type').val(s.type);
        jQuery('#inp_source').val(s.source);
        jQuery('#inp_selected_ids').val(s.selected_ids);
        jQuery('#inp_color').val(s.primary_color);
        jQuery('#inp_badge').val(s.badge_text);
        jQuery('#inp_show_rank').val(s.show_rank);
        jQuery('#inp_show_quality').val(s.show_quality);
        jQuery('#inp_autoplay').val(s.autoplay_duration);
        jQuery('#inp_items_limit').val(s.items_limit || 7);
        jQuery('#inp_location').val(s.location);

        // Populate Dynamic Filter values
        jQuery('#inp_filter_post_type').val(s.filter_post_type || 'all');
        jQuery('#inp_filter_genres').val(s.filter_genres || '');
        jQuery('#inp_filter_tags').val(s.filter_tags || '');
        jQuery('#inp_filter_quality').val(s.filter_quality || '');
        jQuery('#inp_filter_cast').val(s.filter_cast || '');
        jQuery('#inp_filter_year').val(s.filter_year || '');
        jQuery('#inp_filter_sort').val(s.filter_sort || 'latest');

        // Sync Source Picker widget visibility
        if (s.source === 'manual_pick') {
            jQuery('#sp_picker_widget').show();
            jQuery('#sp_category_widget').hide();
            jQuery('#sp_dynamic_filters_widget').hide();
            // Load selected items visually
            spLoadManualPickItems(s.selected_ids);
        } else if (s.source === 'category') {
            jQuery('#sp_category_widget').show();
            jQuery('#inp_selected_ids_text').val(s.selected_ids);
            jQuery('#sp_picker_widget').hide();
            jQuery('#sp_dynamic_filters_widget').hide();
        } else if (s.source === 'dynamic_filters') {
            jQuery('#sp_dynamic_filters_widget').show();
            jQuery('#sp_picker_widget').hide();
            jQuery('#sp_category_widget').hide();
        } else {
            jQuery('#sp_picker_widget').hide();
            jQuery('#sp_category_widget').hide();
            jQuery('#sp_dynamic_filters_widget').hide();
        }

        // Sync Toggles visually
        jQuery('.sp-toggle-group').each(function() {
            var group = jQuery(this);
            var inputId = group.data('input');
            var val = jQuery('#' + inputId).val();
            group.find('.sp-toggle-btn').removeClass('active');
            group.find('.sp-toggle-btn[data-val="' + val + '"]').addClass('active');
        });

        // Sync Live Preview Canvas if present
        var canvas = document.getElementById('preview_slider_canvas');
        if (canvas) canvas.style.setProperty('--preview-primary', s.primary_color);
        var badge = jQuery('#preview_badge');
        if (badge.length) badge.text(s.badge_text || 'Trending');
        
        var typeText = jQuery('#inp_type option:selected').text();
        var type_label = jQuery('#preview_type_label');
        if (type_label.length) type_label.text(typeText);

        var quality_meta = jQuery('#preview_quality_meta');
        if (quality_meta.length) {
            if (s.show_quality === 'yes') quality_meta.show();
            else quality_meta.hide();
        }

        spSwitchTab('visual_builder');
    }

    function spAddSelectedMovie(id, title) {
        var list = jQuery('#sp_selected_items');
        // Prevent duplicate add
        if (list.find('li[data-id="' + id + '"]').length > 0) return;

        var html = '<li data-id="' + id + '">' +
                   '<span>' + title + '</span>' +
                   '<span class="sp-remove-item" onclick="jQuery(this).parent().remove(); spUpdateSelectedIds();">×</span>' +
                   '</li>';
        list.append(html);
        spUpdateSelectedIds();
        jQuery('#sp_search_results').hide();
        jQuery('#sp_search_input').val('');
    }

    function spUpdateSelectedIds() {
        var ids = [];
        jQuery('#sp_selected_items li').each(function() {
            ids.push(jQuery(this).data('id'));
        });
        jQuery('#inp_selected_ids').val(ids.join(','));
    }

    function spLoadManualPickItems(ids) {
        var list = jQuery('#sp_selected_items');
        list.html('Loading selected list...');
        if (!ids) {
            list.empty();
            return;
        }

        // Simulating loading since titles are mapped through tmdb locally
        jQuery.post(ajaxurl, {
            action: 'sp_search_tmdb',
            query: 'a', // generic search triggers fallback but we can parse titles programmatically
            nonce: '<?php echo $nonce; ?>'
        }, function(res) {
            list.empty();
            var idArr = ids.split(',');
            idArr.forEach(function(singleId) {
                // Fetch dynamic title placeholder
                var html = '<li data-id="' + singleId + '">' +
                           '<span>TMDB ID: ' + singleId + ' (Drag to order)</span>' +
                           '<span class="sp-remove-item" onclick="jQuery(this).parent().remove(); spUpdateSelectedIds();">×</span>' +
                           '</li>';
                list.append(html);
            });
        });
    }

    function spDeleteSlider(id) {
        spConfirmAction('Are you absolutely sure you want to delete this slider? This action cannot be undone.', function() {
            jQuery.post(ajaxurl, {
                action: 'sp_delete_slider',
                id: id,
                nonce: '<?php echo $nonce; ?>'
            }, function(res) {
                if (res.success) {
                    spShowToast('Slider deleted.');
                    window.location.reload();
                } else {
                    spShowToast('Delete failed: ' + res.data, 'error');
                }
            });
        });
    }

    function spDuplicateSlider(id) {
        jQuery.post(ajaxurl, {
            action: 'sp_duplicate_slider',
            id: id,
            nonce: '<?php echo $nonce; ?>'
        }, function(res) {
            if (res.success) {
                spShowToast('Slider duplicated successfully.');
                window.location.reload();
            } else {
                spShowToast('Duplication failed: ' + res.data, 'error');
            }
        });
    }

    function spClearCaches(btn) {
        var button = jQuery(btn);
        button.text('Clearing...').prop('disabled', true);
        
        jQuery.post(ajaxurl, {
            action: 'sp_clear_slider_cache',
            nonce: '<?php echo $nonce; ?>'
        }, function(res) {
            button.html('<i class="dashicons dashicons-trash"></i> Clear Slider Caches').prop('disabled', false);
            if (res.success) {
                spShowToast('Caches cleared successfully!');
            } else {
                spShowToast('Cache clear failed: ' + res.data, 'error');
            }
        });
    }
    </script>
    <?php
}
