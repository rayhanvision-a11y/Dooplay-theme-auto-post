<?php
/**
 * Plugin Name: SunPlex Studio
 * Plugin URI: https://sunplex.net
 * Description: Ultimate Auto Importer, Premium Sliders, and Live Search engine for Sunplex.
 * Version: 1.0.0
 * Author: SunPlex Developer
 * Text Domain: SunPlex Studio
 */

if (!defined('ABSPATH')) exit;

// Define Plugin Constants
define('SP_SLIDERS_PATH', plugin_dir_path(__FILE__));
define('SP_SLIDERS_URL', plugin_dir_url(__FILE__));
// Plugin version based on main file modification time (helps cache-busting in dev)
define('SP_SLIDERS_VERSION', file_exists(__FILE__) ? filemtime(__FILE__) : time());

function sp_get_supported_post_types() {
    return ['movies', 'tvshows', 'games', 'softwares', 'tutorials'];
}

/**
 * Cache wrapper: prefer persistent object cache (wp_cache_*) and fall back to transients.
 * Using wrapper keeps code portable: if WP_REDIS or similar is present, wp_cache_* will be persistent.
 */
function sp_cache_get($key) {
    // Try object cache first
    $val = wp_cache_get($key, 'sp_sliders');
    if ($val !== false) return $val;
    // Fallback to transient
    return get_transient($key);
}

function sp_cache_set($key, $value, $ttl = 0) {
    // Store in object cache
    wp_cache_set($key, $value, 'sp_sliders', $ttl ?: 0);
    // Also set transient for compatibility / non-persistent caches
    if ($ttl > 0) {
        set_transient($key, $value, $ttl);
    } else {
        // store non-expiring transient for compatibility
        set_transient($key, $value, DAY_IN_SECONDS);
    }
}

/**
 * Delete a cache entry from both object cache and transient storage.
 */
function sp_cache_delete($key) {
    wp_cache_delete($key, 'sp_sliders');
    // remove transient if it exists
    delete_transient($key);
}

// One-time flush of legacy SunPlex transients only (does NOT flush the entire object cache)
add_action('init', function() {
    if (!get_transient('sp_cache_flushed_v45')) {
        global $wpdb;
        // Delete only our own transients — never call wp_cache_flush() which wipes Redis/Memcached for the whole site
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_sp_%' OR option_name LIKE '_transient_timeout_sp_%'");
        // wp_cache_delete_group() requires WP 6.1+; use individual deletes for compatibility
        foreach ( array('sp_tr_v20_day','sp_tr_v20_week','sp_up_v26_movie','sp_up_v26_tv') as $_ck ) {
            wp_cache_delete( $_ck, 'sp_sliders' );
        }
        set_transient('sp_cache_flushed_v45', 'yes', YEAR_IN_SECONDS);
    }
});

function sp_sliders_get_language_switcher_html() {
    return '';
}

/**
 * Track recently viewed movies/tvshows in client-side localStorage.
 */
add_action('wp_footer', function() {
    if (is_singular(['movies', 'tvshows', 'games', 'softwares', 'tutorials'])) {
        ?>
        <script type="text/javascript">
        (function() {
            try {
                var titleText = <?php echo wp_json_encode(get_the_title()); ?>;
                var permalink = <?php echo wp_json_encode(get_permalink()); ?>;
                var recent = JSON.parse(localStorage.getItem('sp_recently_viewed') || '[]');
                recent = recent.filter(function(item) {
                    return item.title !== titleText;
                });
                recent.unshift({ title: titleText, link: permalink });
                if (recent.length > 5) {
                    recent = recent.slice(0, 5);
                }
                localStorage.setItem('sp_recently_viewed', JSON.stringify(recent));
            } catch(e) {}
        })();
        </script>
        <?php
    }
});

/**
 * Prevent Google Translate or browser built-in translators from translating the WP Admin Dashboard.
 */
add_filter('admin_body_class', function($classes) {
    return $classes . ' notranslate';
});

/**
 * Prevent FOUC (Flash of Untranslated Content) when page loads in Bangla.
 * This sets body opacity to 0 immediately inside the head if Bangla is selected,
 * preventing the English text from flashing before translation completes.
 */
add_action('wp_head', function() {
    if (get_option('sunplex_show_language_switcher', 'no') !== 'yes') {
        return;
    }
}, 1);

/* ── Core Functions ── */
function sp_sliders_get_tmdb_key() {
    $key = (string) get_option('sunplex_tmdb_key', '');
    if (empty($key)) {
        $key = (string) get_option('sunplex_tmdb_api_key', '');
    }
    if (empty($key)) {
        $key = (string) get_option('db_api_key', '');
    }
    if (empty($key)) {
        $key = (string) get_option('dt_api_key', '');
    }
    return (string) $key;
}

/**
 * Robust HTTP GET helper for TMDB API to bypass cURL SSL 35 / IPv6 / TLS handshake drops
 */
function sunplex_remote_get_tmdb( $url, $args = array() ) {
    $defaults = array(
        'timeout'   => 15,
        'sslverify' => false,
        'headers'   => array(
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            'Accept'     => 'application/json'
        )
    );
    $parsed_args = wp_parse_args( $args, $defaults );

    $tmdb_curl_fix = function( $handle ) {
        if ( defined( 'CURLOPT_IPRESOLVE' ) && defined( 'CURL_IPRESOLVE_V4' ) ) {
            curl_setopt( $handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4 );
        }
        if ( defined( 'CURLOPT_SSL_VERIFYPEER' ) ) {
            curl_setopt( $handle, CURLOPT_SSL_VERIFYPEER, false );
        }
        if ( defined( 'CURLOPT_SSL_VERIFYHOST' ) ) {
            curl_setopt( $handle, CURLOPT_SSL_VERIFYHOST, 0 );
        }
    };

    add_action( 'http_api_curl', $tmdb_curl_fix );
    $response = wp_remote_get( $url, $parsed_args );
    remove_action( 'http_api_curl', $tmdb_curl_fix );

    if ( is_wp_error( $response ) ) {
        // Fallback retry using file_get_contents stream context if cURL SSL handshake drops
        $context = stream_context_create(array(
            'ssl' => array(
                'verify_peer'      => false,
                'verify_peer_name' => false,
            ),
            'http' => array(
                'timeout' => 15,
                'header'  => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64)\r\nAccept: application/json\r\n"
            )
        ));
        $body = @file_get_contents($url, false, $context);
        if ($body !== false && !empty($body)) {
            return array(
                'response' => array('code' => 200),
                'body'     => $body
            );
        }
    }

    return $response;
}

// Show admin notice if TMDB API key is not configured
add_action('admin_notices', function() {
    if ( ! current_user_can('manage_options') ) return;
    if ( get_option('sunplex_tmdb_key') ) return;
    echo '<div class="notice notice-warning is-dismissible"><p><strong>SunPlex Studio:</strong> Your TMDB API key is not set. The Auto Importer will not work. <a href="' . esc_url(admin_url('admin.php?page=sunplex-studio')) . '">Configure it here</a>.</p></div>';
});

function sp_get_raw_site_url() {
    global $wpdb;
    $siteurl = $wpdb->get_var("SELECT option_value FROM $wpdb->options WHERE option_name = 'siteurl'");
    if (empty($siteurl)) {
        $siteurl = get_option('siteurl');
    }
    return rtrim($siteurl, '/');
}

function sp_get_image_url($path) {
    if (empty($path)) return '';
    $path = trim($path);
    if (strpos($path, 'http') === 0) return sp_normalize_generated_url($path);

    // If the path already includes wp-content, normalize and use site_url
    if (strpos($path, 'wp-content') !== false) {
        $url = site_url('/' . ltrim($path, '/'));
    } else {
        // Otherwise assume it's a path relative to uploads
        $url = site_url('/wp-content/uploads/' . ltrim($path, '/'));
    }

    // Fix malformed URLs (e.g. in CLI context where REQUEST_SCHEME or HTTP_HOST is missing)
    if (strpos($url, ':/') === 0 || strpos($url, ':/:') === 0) {
        $raw_site_url = sp_get_raw_site_url();
        $url = $raw_site_url . '/' . ltrim(preg_replace('/^[:\/]+/', '', $url), '/');
    }
    return $url;
}

function sp_get_fresh_poster_url($post_id, $stored_url = '') {
    $stored_url = sp_normalize_generated_url((string) $stored_url);
    if ($stored_url && strpos($stored_url, 'assets/img/placeholder.png') === false) {
        return $stored_url;
    }

    $is_episode = (get_post_type($post_id) === 'episodes');
    $poster = get_the_post_thumbnail_url($post_id, $is_episode ? 'dt_episode_a' : 'dt_poster');
    if (!$poster) {
        $poster = get_the_post_thumbnail_url($post_id, 'full');
    }
    if (!$poster) {
        $poster = get_post_meta($post_id, $is_episode ? 'dt_backdrop' : 'dt_poster', true);
    }

    $poster_url = sp_get_image_url($poster);
    return $poster_url ?: $stored_url;
}

function sp_get_fresh_rating($post_id, $stored_rating = '') {
    $stored_rating = trim((string) $stored_rating);
    if ($stored_rating !== '' && (float) $stored_rating > 0) {
        return number_format((float) $stored_rating, 1);
    }

    $rating = get_post_meta($post_id, 'imdb_rating', true);
    if (!$rating) {
        $rating = get_post_meta($post_id, 'vote_average', true);
    }
    if (!$rating) {
        $rating = get_post_meta($post_id, 'imdbRating', true);
    }

    return $rating ? number_format((float) $rating, 1) : '0.0';
}

function sp_sliders_genre_map() {
    return [
        28=>'Action',12=>'Adventure',16=>'Animation',35=>'Comedy',
        80=>'Crime',99=>'Documentary',18=>'Drama',10751=>'Family',
        14=>'Fantasy',36=>'History',27=>'Horror',10402=>'Music',
        9648=>'Mystery',10749=>'Romance',878=>'Sci-Fi',
        10770=>'TV Movie',53=>'Thriller',10752=>'War',37=>'Western',
        10759=>'Action',10762=>'Kids',10763=>'News',10764=>'Reality',
        10765=>'Sci-Fi',10766=>'Soap',10767=>'Talk',10768=>'War & Politics',
    ];
}

function sp_sliders_build_wp_query_args($a) {
    $post_types = ['movies', 'tvshows'];
    if (!empty($a['filter_post_type'])) {
        if ($a['filter_post_type'] === 'movies') $post_types = ['movies'];
        elseif ($a['filter_post_type'] === 'tvshows') $post_types = ['tvshows'];
    } elseif (!empty($a['type']) && $a['type'] !== 'all') {
        $post_types = [$a['type']];
    }

    $limit = !empty($a['items']) ? intval($a['items']) : 7;

    $args = [
        'post_type'      => $post_types,
        'posts_per_page' => $limit * 2, // fetch slightly more to filter/sort safely
        'post_status'    => 'publish'
    ];

    // Taxonomy Query
    $tax_query = [];

    // Genres
    if (!empty($a['filter_genres'])) {
        $genres = array_filter(array_map('trim', explode(',', $a['filter_genres'])));
        $tax_query[] = [
            'taxonomy' => 'genres',
            'field'    => 'slug',
            'terms'    => $genres,
            'operator' => 'IN'
        ];
    }

    // Tags
    if (!empty($a['filter_tags'])) {
        $tags = array_filter(array_map('trim', explode(',', $a['filter_tags'])));
        $tax_query[] = [
            'taxonomy' => 'post_tag',
            'field'    => 'slug',
            'terms'    => $tags,
            'operator' => 'IN'
        ];
    }

    // Cast / Stars
    if (!empty($a['filter_cast'])) {
        $cast = array_filter(array_map('trim', explode(',', $a['filter_cast'])));
        $tax_query[] = [
            'taxonomy' => 'dtcast',
            'field'    => 'name',
            'terms'    => $cast,
            'operator' => 'IN'
        ];
    }

    // Year
    if (!empty($a['filter_year'])) {
        $years = array_filter(array_map('trim', explode(',', $a['filter_year'])));
        $tax_query[] = [
            'taxonomy' => 'dtyear',
            'field'    => 'slug',
            'terms'    => $years,
            'operator' => 'IN'
        ];
    }

    if (count($tax_query) > 1) {
        $tax_query['relation'] = 'AND';
    }
    if (!empty($tax_query)) {
        $args['tax_query'] = $tax_query;
    }

    // Meta Query (Quality)
    $meta_query = [];

    if (!empty($a['filter_quality'])) {
        $qualities = array_filter(array_map('trim', explode(',', $a['filter_quality'])));
        $meta_query[] = [
            'relation' => 'OR',
            [
                'key'     => 'quality',
                'value'   => $qualities,
                'compare' => 'IN'
            ],
            [
                'key'     => 'dt_quality',
                'value'   => $qualities,
                'compare' => 'IN'
            ]
        ];
    }

    if (count($meta_query) > 1) {
        $meta_query['relation'] = 'AND';
    }
    if (!empty($meta_query)) {
        $args['meta_query'] = $meta_query;
    }

    // Order By
    $sort = !empty($a['filter_sort']) ? $a['filter_sort'] : 'latest';
    if ($sort === 'imdb') {
        $args['meta_key'] = 'imdb_rating';
        $args['orderby'] = 'meta_value_num';
        $args['order'] = 'DESC';
    } elseif ($sort === 'rand') {
        $args['orderby'] = 'rand';
    } else {
        $args['orderby'] = 'date';
        $args['order'] = 'DESC';
    }

    return $args;
}

/* ── Asset Enqueueing ── */
// Intercept player template loading
add_filter('template_include', function($template) {
    if (basename($template) === 'jwplayer.php') {
        $module_active = (get_option('sunplex_module_autoplay_countdown', 'yes') !== 'no');
        $autoplay_enabled = (get_option('sunplex_autoplay_countdown', 'yes') === 'yes');
        if ($module_active && $autoplay_enabled) {
            if (defined('SP_SLIDERS_PATH') && file_exists(SP_SLIDERS_PATH . 'templates/jwplayer.php')) {
                return SP_SLIDERS_PATH . 'templates/jwplayer.php';
            }
        }
    }
    return $template;
}, 9999);

// Enqueue next-episode autoplay script on frontend
add_action('wp_enqueue_scripts', function() {
    if (is_singular(array('movies', 'episodes'))) {
        $module_active = (get_option('sunplex_module_autoplay_countdown', 'yes') !== 'no');
        $autoplay_enabled = (get_option('sunplex_autoplay_countdown', 'yes') === 'yes');
        
        $script_path = SP_SLIDERS_PATH . 'assets/custom.scripts.js';
        $ver = file_exists($script_path) ? filemtime($script_path) : SP_SLIDERS_VERSION;
        
        wp_enqueue_script('sunplex-autoplay-js', SP_SLIDERS_URL . 'assets/custom.scripts.js', ['jquery'], $ver, true);
        wp_localize_script('sunplex-autoplay-js', 'sunplex_settings', [
            'autoplay_countdown' => $autoplay_enabled ? 'yes' : 'no',
            'module_autoplay_countdown' => $module_active ? 'yes' : 'no'
        ]);
    }
}, 999);

add_action('wp_enqueue_scripts', function() {
    // Always enqueue styling and script assets to ensure global components (like translation switcher & general layout overrides) remain active and do not break the design.
    $css_ver = file_exists(SP_SLIDERS_PATH . 'assets/style.css') ? filemtime(SP_SLIDERS_PATH . 'assets/style.css') : SP_SLIDERS_VERSION;
    $js_ver = file_exists(SP_SLIDERS_PATH . 'assets/script.js') ? filemtime(SP_SLIDERS_PATH . 'assets/script.js') : SP_SLIDERS_VERSION;

    wp_enqueue_style('sp-sliders-main', SP_SLIDERS_URL . 'assets/style.css', [], $css_ver);
    wp_enqueue_script('sp-sliders-carousel', SP_SLIDERS_URL . 'assets/js/sunplex-carousel.js', ['jquery'], $js_ver, true);
    wp_enqueue_script('sp-sliders-main', SP_SLIDERS_URL . 'assets/script.js', ['jquery', 'sp-sliders-carousel'], $js_ver, true);
    
    wp_localize_script('sp-sliders-main', 'spSliders', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('sp_sliders_nonce'),
        'isLoggedIn' => is_user_logged_in(),
        'instantPlay' => get_option('sunplex_carousel_instant_play', 'yes'),
        'lazyLoad' => get_option('sunplex_offscreen_lazy_load', 'yes'),
        'cache_ver' => (int) get_option('sp_search_cache_version', 1)
    ]);
});

add_action('wp_head', function() {
    echo '    <link rel="preconnect" href="https://www.youtube.com" crossorigin>' . "\n";
    echo '    <link rel="preconnect" href="https://s.ytimg.com" crossorigin>' . "\n";
    echo '    <link rel="preconnect" href="https://i.ytimg.com" crossorigin>' . "\n";
    echo '    <link rel="dns-prefetch" href="https://www.youtube.com">' . "\n";
    echo '    <link rel="dns-prefetch" href="https://s.ytimg.com">' . "\n";
    echo '    <link rel="dns-prefetch" href="https://i.ytimg.com">' . "\n";
});

// Prevent SpCore / Dooplay theme's default livesearch script from loading and conflicting with our premium search
add_action('wp_enqueue_scripts', function() {
    wp_dequeue_script('live_search');
    wp_deregister_script('live_search');
    
    // Since we dequeued/deregistered 'live_search', the global javascript variable 'dtGonza'
    // (which is localized on 'live_search' by the theme) is no longer loaded.
    // This breaks the Ajax video player loading and autoplay functionality on the site
    // because it throws "dtGonza is not defined" error when clicking a player option.
    // We re-localize 'dtGonza' onto another active script (like 'dt_main_ajax') to restore functionality.
    if (function_exists('dooplay_get_option')) {
        wp_localize_script('dt_main_ajax', 'dtGonza', array(
            'api'              => function_exists('dooplay_url_search') ? dooplay_url_search() : '',
            'glossary'         => function_exists('dooplay_url_glossary') ? dooplay_url_glossary() : '',
            'nonce'            => function_exists('dooplay_create_nonce') ? dooplay_create_nonce('dooplay-search-nonce') : '',
            'area'             => ".live-search",
            'button'           => ".search-button",
            'more'             => function_exists('__d') ? __d('View all results') : 'View all results',
            'mobile'           => function_exists('doo_mobile') ? doo_mobile() : '',
            'reset_all'        => function_exists('__d') ? __d('Really you want to restart all data?') : 'Really you want to restart all data?',
            'manually_content' => function_exists('__d') ? __d('They sure have added content manually?') : 'They sure have added content manually?',
            'loading'          => function_exists('__d') ? __d('Loading..') : 'Loading..',
            'loadingplayer'    => function_exists('__d') ? __d('Loading player..') : 'Loading player..',
            'selectaplayer'    => function_exists('__d') ? __d('Select a video player') : 'Select a video player',
            'playeradstime'    => dooplay_get_option('playwait'),
            'autoplayer'       => dooplay_get_option('playautoload'),
            'livesearchactive' => function_exists('doo_is_true') ? doo_is_true('permits','enls') : false,
        ));
    }
}, 9999);


/* ── Data Fetching ── */
function sp_clean_youtube_id($raw) {
    if (empty($raw)) return '';
    $raw = trim((string)$raw, " \t\n\r\0\x0B[]");
    if (empty($raw)) return '';
    if (preg_match('%(?:youtube(?:-nocookie)?\.com/(?:[^/]+/.+/|(?:v|e(?:mbed)?)/|.*[?&]v=)|youtu\.be/)([^"&?/ ]{11})%i', $raw, $match)) {
        return $match[1];
    }
    if (preg_match('/^([a-zA-Z0-9_-]{11})$/', $raw, $match)) {
        return $match[1];
    }
    return preg_replace('/[^a-zA-Z0-9_-]/', '', $raw);
}

function sp_sliders_get_trailer_key($id, $type) {
    $cache_key = 'sp_tr_key_' . $id;
    $cached = sp_cache_get($cache_key);
    if ($cached !== false) return $cached;

    $api = sp_sliders_get_tmdb_key();
    $ep = ($type === 'movie' || $type === 'movies') ? "movie/{$id}" : "tv/{$id}";
    $res = wp_remote_get("https://api.themoviedb.org/3/{$ep}/videos?api_key={$api}&language=en-US", [
        'timeout' => 10,
        'sslverify' => true
    ]);
    $key = '';
    if (!is_wp_error($res)) {
        $vid = json_decode(wp_remote_retrieve_body($res), true);
        foreach ($vid['results'] ?? [] as $v) {
            if (($v['site'] ?? '') === 'YouTube' && in_array($v['type'] ?? '', ['Trailer', 'Teaser'], true)) {
                $key = sp_clean_youtube_id($v['key'] ?? '');
                break;
            }
        }
    }
    // Cache the trailer key for 30 days
    sp_cache_set($cache_key, $key, DAY_IN_SECONDS * 30);
    return $key;
}

function sp_sliders_get_upcoming($type = 'movie') {
    $cache_key = 'sp_up_v26_' . $type;
    $cached = sp_cache_get($cache_key);
    if ($cached !== false) return $cached;

    $api = sp_sliders_get_tmdb_key();
    $today = date('Y-m-d');
    $future = date('Y-m-d', strtotime('+90 days'));
    $url = ($type === 'movie')
        ? "https://api.themoviedb.org/3/discover/movie?api_key={$api}&primary_release_date.gte={$today}&primary_release_date.lte={$future}&sort_by=popularity.desc"
        : "https://api.themoviedb.org/3/discover/tv?api_key={$api}&first_air_date.gte={$today}&first_air_date.lte={$future}&sort_by=popularity.desc";

    $res = wp_remote_get($url, [
        'timeout' => 10,
        'sslverify' => true
    ]);
    if (is_wp_error($res)) {
        sp_cache_set($cache_key, [], 300); // Cache empty for 5 minutes to prevent hammering
        return [];
    }
    $body = wp_remote_retrieve_body($res);
    $items = json_decode($body, true)['results'] ?? [];
    foreach ($items as &$i) {
        $i['media_type'] = $type;
        $i['trailer_key'] = sp_sliders_get_trailer_key($i['id'], $type);
    }

    sp_cache_set($cache_key, $items, DAY_IN_SECONDS);
    return $items;
}

function sp_sliders_get_trending($window = 'day', $limit = 20) {
    $cache_key = 'sp_tr_v25_' . $window;
    $cached = sp_cache_get($cache_key);
    if ($cached !== false) return $cached;

    $api = sp_sliders_get_tmdb_key();
    $items = [];
    $seen = [];
    global $wpdb;

    // 1. Fetch trending items directly from TMDB API (pages 1 to 2 = 40 items max for speed)
    $api_results = [];
    for ($p = 1; $p <= 2; $p++) {
        $res = wp_remote_get("https://api.themoviedb.org/3/trending/all/{$window}?api_key={$api}&page={$p}", [
            'timeout' => 3,
            'sslverify' => true
        ]);
        if (is_wp_error($res)) continue;
        $body = json_decode(wp_remote_retrieve_body($res), true);
        if (!empty($body['results'])) {
            $api_results = array_merge($api_results, $body['results']);
        }
    }

    if (!empty($api_results)) {
        // 2. Extract unique TMDB IDs from API results
        $tmdb_ids = [];
        foreach ($api_results as $i) {
            if (isset($i['id']) && ($i['media_type'] ?? '') !== 'person') {
                $tmdb_ids[] = sanitize_text_field($i['id']);
            }
        }
        $tmdb_ids = array_unique($tmdb_ids);

        $movie_map = [];
        $tv_map = [];

        if (!empty($tmdb_ids)) {
            $placeholders = implode(',', array_fill(0, count($tmdb_ids), '%s'));

            // Query matching movies in local WP DB (EXCLUSIVELY post_type = 'movies' AND post_status = 'publish')
            $movie_query = $wpdb->prepare(
                "SELECT pm.post_id, pm.meta_value 
                 FROM {$wpdb->postmeta} pm 
                 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id 
                 WHERE pm.meta_key = 'idtmdb' AND pm.meta_value IN ($placeholders) 
                 AND p.post_type = 'movies' AND p.post_status = 'publish'",
                ...$tmdb_ids
            );
            $movie_results = $wpdb->get_results($movie_query);
            foreach ($movie_results as $row) {
                if (!empty($row->meta_value)) {
                    $movie_map[trim($row->meta_value)] = intval($row->post_id);
                }
            }

            // Query matching TV shows in local WP DB (EXCLUSIVELY post_type = 'tvshows' AND post_status = 'publish')
            $tv_query = $wpdb->prepare(
                "SELECT pm.post_id, pm.meta_value 
                 FROM {$wpdb->postmeta} pm 
                 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id 
                 WHERE pm.meta_key = 'ids' AND pm.meta_value IN ($placeholders) 
                 AND p.post_type = 'tvshows' AND p.post_status = 'publish'",
                ...$tmdb_ids
            );
            $tv_results = $wpdb->get_results($tv_query);
            foreach ($tv_results as $row) {
                if (!empty($row->meta_value)) {
                    $tv_map[trim($row->meta_value)] = intval($row->post_id);
                }
            }
        }

        // 3. Process API results IN EXACT TMDB SERIAL ORDER, ONLY including posts published on SunPlex
        foreach ($api_results as $i) {
            if (($i['media_type'] ?? '') === 'person' || in_array($i['id'], $seen, true)) continue;

            $tid = trim((string)$i['id']);
            $is_movie = (($i['media_type'] ?? '') === 'movie');
            $wp_post_id = 0;
            $pt = $is_movie ? 'movies' : 'tvshows';

            if ($is_movie) {
                if (isset($movie_map[$tid])) $wp_post_id = $movie_map[$tid];
            } else {
                if (isset($tv_map[$tid])) $wp_post_id = $tv_map[$tid];
            }

            // Strictly require that the item is posted on SunPlex WordPress
            if (!$wp_post_id) {
                continue;
            }

            $seen[] = $i['id'];
            $i['wp_post_id'] = $wp_post_id;
            $i['wp_type'] = $pt;

            // Get local trailer key if post exists, or fetch/cache from TMDB
            $local_trailer = get_post_meta($wp_post_id, 'youtube_id', true) ?: get_post_meta($wp_post_id, 'id_video_youtube', true);
            $local_trailer = sp_clean_youtube_id($local_trailer);
            if (empty($local_trailer)) {
                $local_trailer = sp_sliders_get_trailer_key($i['id'], $i['media_type'] ?? ($is_movie ? 'movie' : 'tv'));
                if ($local_trailer) {
                    update_post_meta($wp_post_id, 'youtube_id', $local_trailer);
                }
            }
            $i['trailer_key'] = $local_trailer;

            $items[] = $i;
            if (count($items) >= $limit) break;
        }
    }

    // If fewer than $limit posts matched TMDB Trending, backfill with local published posts ordered by date DESC
    if (count($items) < $limit) {
        $exclude_ids = array_filter(array_column($items, 'wp_post_id'));
        $needed = $limit - count($items);
        $local_posts = get_posts([
            'post_type'      => ['movies', 'tvshows'],
            'posts_per_page' => $needed,
            'post__not_in'   => $exclude_ids,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'post_status'    => 'publish'
        ]);

        foreach ($local_posts as $p) {
            $pid = $p->ID;
            $pt = $p->post_type;
            $tmdb_id = get_post_meta($pid, ($pt === 'movies' ? 'idtmdb' : 'ids'), true);
            $local_trailer = sp_clean_youtube_id(get_post_meta($pid, 'youtube_id', true) ?: get_post_meta($pid, 'id_video_youtube', true));

            $items[] = [
                'id'           => $tmdb_id ?: $pid,
                'wp_post_id'   => $pid,
                'wp_type'      => $pt,
                'media_type'   => ($pt === 'tvshows' ? 'tv' : 'movie'),
                'title'        => get_the_title($pid),
                'trailer_key'  => $local_trailer,
                'poster_path'  => get_post_meta($pid, 'dt_poster', true)
            ];
        }
    }

    // Cache items for 1 hour
    sp_cache_set($cache_key, $items, HOUR_IN_SECONDS);
    return $items;
}

function sp_sliders_get_local_poster($post_id, $tmdb_path) {
    if ($post_id > 0) {
        // 1. First check if a local featured image/thumbnail exists in the media library
        $local_img = get_the_post_thumbnail_url($post_id, 'dt_poster');
        if ($local_img) return $local_img;

        // 2. Second check the local meta fields
        $dt_poster = get_post_meta($post_id, 'dt_poster', true);
        if ($dt_poster) {
            if (strpos($dt_poster, 'http') === 0) return $dt_poster;
            return site_url('/wp-content/uploads/' . ltrim($dt_poster, '/'));
        }
    }
    // 3. Fallback to TMDB only if no local poster is found
    if ($tmdb_path) return 'https://image.tmdb.org/t/p/w185/' . ltrim($tmdb_path, '/');
    return '';
}

/* ── Rendering Logic ── */
function sp_sliders_render_items($items, $badge_text = 'Trending', $show_rank = true, $show_quality = true, $force_tmdb = false) {
    if (empty($items)) { echo '<p style="color:#555;padding:40px;text-align:center;">No content found.</p>'; return; }
    $rank = 1;
    foreach ($items as $item) {
        $wp_id = isset($item['wp_post_id']) ? intval($item['wp_post_id']) : 0;
        $mtype = isset($item['media_type']) ? $item['media_type'] : (isset($item['wp_type']) ? $item['wp_type'] : '');
        if (!$mtype) $mtype = isset($item['name']) ? 'tv' : 'movie';
        if ($mtype === 'tvshows') $mtype = 'tv'; if ($mtype === 'movies') $mtype = 'movie';

        if(!$wp_id) {
            $pt = ($mtype === 'tv') ? 'tvshows' : 'movies'; 
            $meta = ($mtype === 'tv') ? 'ids' : 'idtmdb';
            $local = get_posts(['post_type'=>$pt,'fields'=>'ids','posts_per_page'=>1,'meta_query'=>[['key'=>$meta,'value'=>$item['id']]]]);
            if(!empty($local)) $wp_id = $local[0];
        }

        $title = $item['title'] ?? $item['name'] ?? 'Unknown';
        if ($force_tmdb) {
            $poster = ($item['poster_path'] ?? '') ? 'https://image.tmdb.org/t/p/w185/' . ltrim($item['poster_path'], '/') : '';
        } else {
            $poster = sp_sliders_get_local_poster($wp_id, $item['poster_path'] ?? '');
        }

        // If there is no poster, skip rendering this item completely
        if (empty($poster)) {
            continue;
        }
        $bd = ($item['backdrop_path'] ?? '') ? 'https://image.tmdb.org/t/p/w300/' . ltrim($item['backdrop_path'], '/') : $poster;
        $full_date = ($item['release_date'] ?? $item['first_air_date'] ?? '') ? date('M j, Y', strtotime($item['release_date'] ?? $item['first_air_date'])) : '';
        $link = ($wp_id) ? get_permalink($wp_id) : '#';
        $genres = ''; 
        if($wp_id) { 
            $terms = get_the_terms($wp_id,'genres'); 
            if(!$terms)$terms=get_the_terms($wp_id,'category'); 
            if($terms&&!is_wp_error($terms)) {
                $names = wp_list_pluck($terms,'name');
                $filtered_names = array_filter($names, function($name) {
                    $norm = trim(strtolower($name));
                    return ($norm !== 'all in one' && $norm !== 'all-in-one');
                });
                $genres=implode(' - ',array_slice($filtered_names,0,2)); 
            }
        }
        if(!$genres && !empty($item['genre_ids'])) { 
            $map=sp_sliders_genre_map(); 
            $out=[]; 
            foreach(array_slice((array)$item['genre_ids'],0,2) as $id) if(isset($map[$id])) $out[]=$map[$id]; 
            $genres=implode(' - ',$out); 
        }
        if($genres) $genres = strtoupper(str_replace('&amp;', '&', html_entity_decode($genres, ENT_QUOTES, 'UTF-8')));
        
        $local_trailer = $item['trailer_key'] ?? ($wp_id ? (get_post_meta($wp_id, 'youtube_id', true) ?: get_post_meta($wp_id, 'id_video_youtube', true)) : '');
        if ($local_trailer) {
            $local_trailer = preg_replace('/\[|\]/', '', $local_trailer);
        } else {
            $local_trailer = sp_sliders_get_trailer_key($item['id'], $mtype);
        }

        $quality = '';
        if ($wp_id) {
            // Check meta first
            $quality = get_post_meta($wp_id, 'quality', true) ?: get_post_meta($wp_id, 'dt_quality', true);
            if (is_array($quality)) $quality = implode(', ', $quality);

            // Check taxonomies if meta is empty
            if (!$quality) {
                $check_tax = ['dtquality', 'quality', 'release-quality'];
                foreach ($check_tax as $tax) {
                    $terms = wp_get_post_terms($wp_id, $tax, ['fields' => 'names']);
                    if (!is_wp_error($terms) && !empty($terms)) {
                        $quality = $terms[0]; break;
                    }
                }
            }
        }
        $is_app_only = false;
        if ($wp_id) {
            $is_app_only = (get_post_meta($wp_id, '_sunplex_app_only', true) === '1' || has_term('App Only', 'post_tag', $wp_id));
        }
        $card_id = $wp_id ? 'wp_' . $wp_id : (isset($item['id']) && $item['id'] ? 'tmdb_' . $item['id'] : 'card_' . md5($poster . $link));
        ?>
        <div class="tr-item" data-id="<?php echo esc_attr($card_id); ?>" data-type="<?php echo esc_attr($mtype); ?>" data-trailer="<?php echo esc_attr($local_trailer); ?>">
            <?php if ($show_rank): ?><div class="tr-rank"><?php echo esc_html($rank); ?></div><?php endif; ?>
            <div class="tr-poster-wrap">
                <?php if($wp_id):?><a href="<?php echo esc_url($link); ?>" class="tr-full-link" draggable="false"></a><?php endif; ?>
                <img class="tr-poster-img" src="<?php echo esc_url($poster); ?>" alt="" loading="lazy" draggable="false" onload="this.classList.add('loaded')">
                <?php 
                if($is_app_only): ?>
                    <span class="tr-app-only-badge"><i class="fas fa-mobile-alt"></i> App Only</span>
                <?php elseif($show_quality && $quality): ?>
                    <span class="tr-quality-badge"><?php echo esc_html($quality); ?></span>
                <?php elseif($badge_text): ?>
                    <span class="tr-top-badge"><?php echo esc_html($badge_text); ?></span>
                <?php endif; ?>
            </div>
            <div class="tr-card">
                <?php if ($wp_id): ?><a href="<?php echo esc_url($link); ?>" class="tr-full-link" draggable="false"></a><?php endif; ?>
                <div class="tr-card-media"><img class="tr-card-poster" src="<?php echo esc_url($poster); ?>" alt="" loading="lazy" draggable="false"><img class="tr-card-bd" data-src="<?php echo esc_url($bd); ?>" src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 9'%3E%3C/svg%3E" alt="" loading="lazy" draggable="false"><div class="tr-card-yt"></div><div class="tr-wait-txt">Loading Trailer...</div><div class="tr-card-grad"></div>
                    <div class="tr-ctrls">
                        <button class="tr-mute"><svg class="tr-ic-m" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="13" height="13"><path d="M11 5L6 9H2v6h4l5 4V5z"/><line x1="23" y1="9" x2="17" y2="15"/><line x1="17" y1="9" x2="23" y2="15"/></svg><svg class="tr-ic-u" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="13" height="13" style="display:none"><path d="M11 5L6 9H2v6h4l5 4V5z"/><path d="M19.07 4.93a10 10 0 010 14.14M15.54 8.46a5 5 0 010 7.07"/></svg></button>
                        <div class="tr-vol-container"><input type="range" class="tr-vol-slider" min="0" max="100" value="0"></div>
                    </div>
                    <?php 
                    $is_requested = false;
                    if(!$wp_id) {
                        $check_req = get_posts(['post_type'=>'requests','fields'=>'ids','posts_per_page'=>1,'meta_query'=>[['key'=>'ids','value'=>$item['id']]]]);
                        if(!empty($check_req)) $is_requested = true;
                    }
                    if(is_user_logged_in() && !$wp_id && !$is_requested): ?>
                    <button class="tr-request-btn" data-id="<?php echo esc_attr($item['id'] ?? ''); ?>" data-type="<?php echo esc_attr($mtype); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce((string)($item['id'] ?? '') . '_post_request')); ?>" title="Add to Request List">
                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                    </button>
                    <?php endif; ?>
                    <div class="tr-card-overlay-info">
                        <h4 class="tr-card-title"><?php echo esc_html($title); ?></h4>
                        <div class="tr-card-meta"><span class="tr-date"><?php echo esc_html($full_date); ?></span></div>
                        <?php if($genres): ?><div class="tr-genres"><?php echo esc_html($genres); ?></div><?php endif; ?>
                    </div>
                </div></div></div>
        <?php $rank++; if ($rank > 20) break;
    }
}

/* ── AJAX Handlers ── */
function sp_ajax_get_trailer() {
    check_ajax_referer('sp_sliders_nonce', 'nonce');

    $id = intval($_POST['id'] ?? 0); 
    $type = sanitize_text_field($_POST['type'] ?? '');
    $api = sp_sliders_get_tmdb_key(); 
    $ep = ($type==='movie' || $type==='movies') ? "movie/{$id}" : "tv/{$id}";
    $res = wp_remote_get("https://api.themoviedb.org/3/{$ep}/videos?api_key={$api}&language=en-US", [
        'timeout' => 10,
        'sslverify' => true
    ]);
    $key = '';
    if (!is_wp_error($res)) {
        $vid = json_decode(wp_remote_retrieve_body($res), true);
        foreach ($vid['results'] ?? [] as $v) {
            if (($v['site'] ?? '') === 'YouTube' && in_array($v['type'] ?? '', ['Trailer','Teaser'], true)) {
                $key = $v['key'] ?? '';
                break;
            }
        }
    }
    
    // Performance Cache: Save key to local postmeta if the post exists in DB
    if (!empty($key)) {
        $pt = ($type === 'tv' || $type === 'tvshows') ? 'tvshows' : 'movies';
        $meta_key = ($pt === 'tvshows') ? 'ids' : 'idtmdb';
        $posts = get_posts([
            'post_type'      => $pt,
            'fields'         => 'ids',
            'posts_per_page' => 1,
            'meta_query'     => [
                [
                    'key'   => $meta_key,
                    'value' => $id
                ]
            ],
            'post_status'    => 'any'
        ]);
        if (!empty($posts)) {
            $wp_id = $posts[0];
            update_post_meta($wp_id, 'youtube_id', $key);
        }
    }
    
    wp_send_json_success(['trailer_key' => $key]);
}
add_action('wp_ajax_sunplex_get_trailer', 'sp_ajax_get_trailer');
add_action('wp_ajax_nopriv_sunplex_get_trailer', 'sp_ajax_get_trailer');

function sp_ajax_slider_tab() {
    check_ajax_referer('sp_sliders_nonce', 'nonce');

    $mode = sanitize_text_field($_POST['mode'] ?? 'trending'); 
    $val = sanitize_text_field($_POST['val'] ?? 'day');
    $rank = (($_POST['rank'] ?? '') === 'true');
    $qual = (($_POST['quality'] ?? '') === 'true');
    $badge = sanitize_text_field($_POST['badge'] ?? '');
    
    // Server-Side Caching: Generate a unique transient key for this specific HTML output
    $cache_key = 'sp_tab_html_' . md5($mode . '_' . $val . '_' . ($rank ? '1' : '0') . '_' . ($qual ? '1' : '0') . '_' . $badge);
    
    $cached_html = sp_cache_get($cache_key);
    if ($cached_html !== false && !empty($cached_html)) {
        wp_send_json_success($cached_html);
    }
    
    $items = ($mode === 'upcoming') ? sp_sliders_get_upcoming($val) : sp_sliders_get_trending($val, 20);
    ob_start(); 
    sp_sliders_render_items($items, $badge, $rank, $qual, ($mode === 'upcoming'));
    $html = ob_get_clean();
    
    // Save to server cache for 4 hours if we have items, otherwise only cache for 5 minutes (300 seconds) to allow recovery / updates
    $ttl = !empty($items) ? (HOUR_IN_SECONDS * 4) : 300;
    sp_cache_set($cache_key, $html, $ttl);
    
    wp_send_json_success($html);
}
add_action('wp_ajax_sunplex_slider_tab', 'sp_ajax_slider_tab');
add_action('wp_ajax_nopriv_sunplex_slider_tab', 'sp_ajax_slider_tab');

/**
 * Cache Pre-Warming Helper
 * Deletes all old slider transients and rebuilds key tab HTML caches immediately.
 */
function sunplex_prewarm_slider_caches() {
    global $wpdb;
    
    // 1. Clear old cached tab HTML keys (object cache + transients)
    $modes = ['trending', 'upcoming'];
    $vals = ['day', 'week', 'movie', 'tv'];
    $bools = [true, false];
    foreach ($modes as $mode) {
        foreach ($vals as $val) {
            foreach ($bools as $rank) {
                foreach ($bools as $qual) {
                    $badge_options = ($mode === 'upcoming') ? ['Upcoming', 'New releases'] : ['Trending'];
                    foreach ($badge_options as $badge) {
                        $cache_key = 'sp_tab_html_' . md5($mode . '_' . $val . '_' . ($rank ? '1' : '0') . '_' . ($qual ? '1' : '0') . '_' . $badge);
                        sp_cache_delete($cache_key);
                    }
                }
            }
        }
    }
    
    // Skip pre-warming during AJAX requests to prevent slow response times/timeouts for importers
    if ( wp_doing_ajax() ) {
        return;
    }

    // 2. Pre-warm key combinations
    $combinations = [
        ['mode' => 'trending', 'val' => 'day', 'rank' => true, 'qual' => false, 'badge' => 'Trending'],
        ['mode' => 'trending', 'val' => 'week', 'rank' => true, 'qual' => false, 'badge' => 'Trending'],
        ['mode' => 'upcoming', 'val' => 'movie', 'rank' => false, 'qual' => true, 'badge' => 'Upcoming'],
        ['mode' => 'upcoming', 'val' => 'tv', 'rank' => false, 'qual' => true, 'badge' => 'Upcoming']
    ];
    
    foreach ($combinations as $c) {
        $mode = $c['mode'];
        $val  = $c['val'];
        $rank = $c['rank'];
        $qual = $c['qual'];
        $badge = $c['badge'];
        
        $cache_key = 'sp_tab_html_' . md5($mode . '_' . $val . '_' . ($rank ? '1' : '0') . '_' . ($qual ? '1' : '0') . '_' . $badge);
        
        $items = ($mode === 'upcoming') ? sp_sliders_get_upcoming($val) : sp_sliders_get_trending($val);
        ob_start();
        sp_sliders_render_items($items, $badge, $rank, $qual, ($mode === 'upcoming'));
        $html = ob_get_clean();
        
        // Save to cache: 4 hours if not empty, otherwise 5 minutes
        $ttl = !empty($items) ? (HOUR_IN_SECONDS * 4) : 300;
        sp_cache_set($cache_key, $html, $ttl);
    }
}


/* ── Shortcodes ── */
add_shortcode('sunplex_trending', function($atts) {
    if (get_option('sunplex_module_sliders_manager', 'yes') === 'no') {
        return '';
    }
    $a = shortcode_atts([
        'title'         => 'Global Trending',
        'items'         => '20',
        'badge'         => 'Trending',
        'quality'       => 'no',
        'rank'          => 'yes'
    ], $atts);

    $items = sp_sliders_get_trending('day'); 
    ob_start(); ?>
    <div class="tr-wrap sp-trending-slider notranslate" data-rank="<?php echo $a['rank']; ?>" data-quality="<?php echo $a['quality']; ?>" data-badge="<?php echo esc_attr($a['badge']); ?>">
        <div class="tr-ambient-bg" style="pointer-events: none !important;"></div><div class="tr-head"><h2 class="tr-title-lbl"><?php echo esc_html($a['title']); ?></h2><div class="tr-tabs"><span class="tr-pill"></span><button class="tr-tab active" data-val="day">Today</button><button class="tr-tab" data-val="week">This Week</button></div><div class="tr-nav"><div class="nav_items_module"><a class="btn tr-prev"><i class="fas fa-caret-left"></i></a><a class="btn tr-next"><i class="fas fa-caret-right"></i></a></div></div></div><div class="tr-carousel-outer"><div class="tr-loader"><div class="tr-spinner"></div><div class="tr-loader-txt">Loading...</div></div><div class="owl-carousel trending-owl"><?php sp_sliders_render_items($items, $a['badge'], ($a['rank']==='yes'), ($a['quality']==='yes')); ?></div></div></div>
    <script>
    (function() {
        function init() {
            if (typeof jQuery !== 'undefined' && typeof spSlidersInit === 'function') {
                jQuery(document).ready(function($) {
                    spSlidersInit('.sp-trending-slider', '.trending-owl', 10000, <?php echo intval($a['items']); ?>, 'trending');
                });
            } else {
                setTimeout(init, 50);
            }
        }
        init();
    })();
    </script>
    <?php return ob_get_clean();
});

add_shortcode('sunplex_featured', function($atts) {
    if (get_option('sunplex_module_sliders_manager', 'yes') === 'no') {
        return '';
    }
    $a = shortcode_atts([
        'title'             => 'Featured',
        'items'             => '6',
        'badge'             => 'Featured',
        'quality'           => 'yes',
        'rank'              => 'no',
        'source'            => '',
        'ids'               => '',
        
        // Dynamic Filter attributes
        'filter_post_type'  => 'all',
        'filter_genres'      => '',
        'filter_tags'        => '',
        'filter_quality'     => '',
        'filter_cast'        => '',
        'filter_year'        => '',
        'filter_sort'        => 'latest'
    ], $atts);

    if ($a['source'] === 'dynamic_filters') {
        $args = sp_sliders_build_wp_query_args($a);
    } elseif (!empty($a['ids'])) {
        $post_ids = array_filter(array_map('intval', explode(',', $a['ids'])));
        $args = [
            'post_type'      => ['movies', 'tvshows'],
            'post__in'       => $post_ids,
            'posts_per_page' => count($post_ids),
            'orderby'        => 'post__in',
            'post_status'    => 'publish'
        ];
    } else {
        $args = [
            'post_type'      => ['movies', 'tvshows'],
            'posts_per_page' => 20,
            'orderby'        => 'modified',
            'order'          => 'DESC',
            'meta_query'     => [
                'relation' => 'OR',
                ['key' => 'dt_featured_post', 'value' => '1'],
                ['key' => 'featured', 'value' => '1']
            ]
        ];
    } 
    $q = new WP_Query($args); $items = []; 
    while($q->have_posts()): $q->the_post(); 
        $pid = get_the_ID(); $pt = get_post_type(); 
        $tmdb_id = get_post_meta($pid, ($pt === 'movies' ? 'idtmdb' : 'ids'), true);
        if (!$tmdb_id) $tmdb_id = get_post_meta($pid, 'ids', true); // Fallback
 
        $items[] = [
            'id'            => $tmdb_id,
            'wp_post_id'    => $pid,
            'wp_type'       => $pt,
            'title'         => get_the_title(),
            'poster_path'   => get_post_meta($pid, 'dt_poster', true),
            'backdrop_path' => get_post_meta($pid, 'dt_backdrop', true),
            'vote_average'  => get_post_meta($pid, 'imdb_rating', true) ?: get_post_meta($pid, 'vote_average', true),
            'release_date'  => get_post_meta($pid, 'release_date', true) ?: get_post_meta($pid, 'first_air_date', true)
        ]; 
    endwhile; wp_reset_postdata(); 
    ob_start(); ?>
    <div class="tr-wrap sp-featured-slider notranslate"><div class="tr-ambient-bg" style="pointer-events: none !important;"></div><div class="tr-head"><h2 class="tr-title-lbl"><?php echo esc_html($a['title']); ?></h2><div class="tr-nav"><div class="nav_items_module"><a class="btn tr-prev"><i class="fas fa-caret-left"></i></a><a class="btn tr-next"><i class="fas fa-caret-right"></i></a></div></div></div><div class="tr-carousel-outer"><div class="owl-carousel featured-owl"><?php sp_sliders_render_items($items, $a['badge'], ($a['rank']==='yes'), ($a['quality']==='yes')); ?></div></div></div>
    <script>
    (function() {
        function init() {
            if (typeof jQuery !== 'undefined' && typeof spSlidersInit === 'function') {
                jQuery(document).ready(function($) {
                    spSlidersInit('.sp-featured-slider', '.featured-owl', 10000, <?php echo intval($a['items']); ?>, 'featured');
                });
            } else {
                setTimeout(init, 50);
            }
        }
        init();
    })();
    </script>
    <?php return ob_get_clean();
});

add_shortcode('sunplex_upcoming', function($atts) {
    if (get_option('sunplex_module_sliders_manager', 'yes') === 'no') {
        return '';
    }
    $a = shortcode_atts([
        'title'         => 'Coming Soon',
        'items'         => '7',
        'badge'         => 'Upcoming',
        'quality'       => 'yes',
        'rank'          => 'yes'
    ], $atts);

    $items = sp_sliders_get_upcoming('movie'); 
    ob_start(); ?>
    <div class="tr-wrap sp-upcoming-slider notranslate" data-rank="<?php echo $a['rank']; ?>" data-quality="<?php echo $a['quality']; ?>" data-badge="<?php echo esc_attr($a['badge']); ?>">
        <div class="tr-ambient-bg" style="pointer-events: none !important;"></div><div class="tr-head"><h2 class="tr-title-lbl"><?php echo esc_html($a['title']); ?></h2><div class="tr-tabs"><span class="tr-pill"></span><button class="tr-tab active" data-val="movie">Movies</button><button class="tr-tab" data-val="tv">TV Shows</button></div><div class="tr-nav"><div class="nav_items_module"><a class="btn tr-prev"><i class="fas fa-caret-left"></i></a><a class="btn tr-next"><i class="fas fa-caret-right"></i></a></div></div></div><div class="tr-carousel-outer"><div class="tr-loader"><div class="tr-spinner"></div><div class="tr-loader-txt">Loading...</div></div><div class="owl-carousel upcoming-owl"><?php sp_sliders_render_items($items, $a['badge'], ($a['rank']==='yes'), ($a['quality']==='yes'), true); ?></div></div></div>
    <script>
    (function() {
        function init() {
            if (typeof jQuery !== 'undefined' && typeof spSlidersInit === 'function') {
                jQuery(document).ready(function($) {
                    spSlidersInit('.sp-upcoming-slider', '.upcoming-owl', 10000, <?php echo intval($a['items']); ?>, 'upcoming');
                });
            } else {
                setTimeout(init, 50);
            }
        }
        init();
    })();
    </script>
    <?php return ob_get_clean();
});

/* ── DYNAMIC CATEGORY SHORTCODE ── */
add_shortcode('sunplex_category', function($atts) {
    if (get_option('sunplex_module_sliders_manager', 'yes') === 'no') {
        return '';
    }
    $a = shortcode_atts([
        'title'             => 'Category Titles',
        'cat'               => '', // Category Slugs or IDs (comma separated)
        'items'             => '7',
        'badge'             => '',
        'quality'           => 'yes',
        'rank'              => 'no',
        'source'            => '',
        'ids'               => '',
        
        // Dynamic Filter attributes
        'filter_post_type'  => 'all',
        'filter_genres'      => '',
        'filter_tags'        => '',
        'filter_quality'     => '',
        'filter_cast'        => '',
        'filter_year'        => '',
        'filter_sort'        => 'latest'
    ], $atts);

    if ($a['source'] === 'dynamic_filters') {
        $args = sp_sliders_build_wp_query_args($a);
    } elseif (!empty($a['ids'])) {
        $post_ids = array_filter(array_map('intval', explode(',', $a['ids'])));
        $args = [
            'post_type'      => ['movies', 'tvshows'],
            'post__in'       => $post_ids,
            'posts_per_page' => count($post_ids),
            'orderby'        => 'post__in',
            'post_status'    => 'publish'
        ];
    } else {
        $cats = array_filter(array_map('trim', explode(',', $a['cat'])));
        $args = [
            'post_type'      => ['movies', 'tvshows'],
            'posts_per_page' => 20,
            'post_status'    => 'publish'
        ];

        if (!empty($cats)) {
            $field = is_numeric(reset($cats)) ? 'term_id' : 'slug';
            // Build multi-taxonomy query to search in category, genres, and post_tag
            $tax_queries = ['relation' => 'OR'];
            foreach (['genres', 'category', 'post_tag'] as $tax) {
                $tax_queries[] = [
                    'taxonomy' => $tax,
                    'field'    => $field,
                    'terms'    => $cats,
                    'operator' => 'IN',
                ];
            }
            $args['tax_query'] = $tax_queries;
        }
    }

    $q = new WP_Query($args);

    $items = [];
    while($q->have_posts()): $q->the_post();
        $pid = get_the_ID(); $pt = get_post_type();
        $items[] = [
            'id'            => get_post_meta($pid, ($pt==='movies'?'idtmdb':'ids'), true),
            'wp_post_id'    => $pid,
            'wp_type'       => $pt,
            'title'         => get_the_title(),
            'poster_path'   => get_post_meta($pid, 'dt_poster', true),
            'backdrop_path' => get_post_meta($pid, 'dt_backdrop', true),
            'vote_average'  => get_post_meta($pid, 'imdb_rating', true),
            'release_date'  => get_post_meta($pid, 'release_date', true)
        ];
    endwhile; wp_reset_postdata();

    if (empty($items)) return '';

    $unique_id = 'cat-slider-' . md5($a['cat'] . $a['title']);
    ob_start(); ?>
    <div class="tr-wrap sp-<?php echo $unique_id; ?>-wrap notranslate">
        <div class="tr-ambient-bg" style="pointer-events: none !important;"></div>
        <div class="tr-head">
            <h2 class="tr-title-lbl"><?php echo esc_html($a['title']); ?></h2>
            <div class="tr-nav">
                <div class="nav_items_module">
                    <a class="btn tr-prev"><i class="fas fa-caret-left"></i></a>
                    <a class="btn tr-next"><i class="fas fa-caret-right"></i></a>
                </div>
            </div>
        </div>
        <div class="tr-carousel-outer">
            <div class="owl-carousel <?php echo $unique_id; ?>-owl">
                <?php sp_sliders_render_items($items, $a['badge'], ($a['rank']==='yes'), ($a['quality']==='yes')); ?>
            </div>
        </div>
    </div>
    <script>
    (function() {
        function init() {
            if (typeof jQuery !== 'undefined' && typeof spSlidersInit === 'function') {
                jQuery(document).ready(function($) {
                    spSlidersInit('.sp-<?php echo $unique_id; ?>-wrap', '.<?php echo $unique_id; ?>-owl', 10000, <?php echo intval($a['items']); ?>, 'category');
                });
            } else {
                setTimeout(init, 50);
            }
        }
        init();
    })();
    </script>
    <?php return ob_get_clean();
});

/* ── USER'S MAIN SLIDER SHORTCODE (From Old Plugin) ── */
add_shortcode('sunplex_main_slider', function($atts) {
    if (get_option('sunplex_module_sliders_manager', 'yes') === 'no') {
        return '';
    }
    $a = shortcode_atts([
        'title'             => 'Latest Movies & TV Shows',
        'items'             => '10',
        'type'              => 'all', // 'all', 'movies', 'tvshows'
        'orderby'           => 'release_date', // 'release_date', 'date', 'modified', 'rand'
        'autoplay'          => '15000',
        'fullscreen'        => 'no', // 'yes' or 'no' for full height
        'source'            => '',
        'ids'               => '',
        'cat'               => '',
        
        // Dynamic Filter attributes
        'filter_post_type'  => 'all',
        'filter_genres'      => '',
        'filter_tags'        => '',
        'filter_quality'     => '',
        'filter_cast'        => '',
        'filter_year'        => '',
        'filter_sort'        => 'latest'
    ], $atts);

    $unique_id = 'sp-main-' . uniqid();

    // Build query arguments based on source type
    if ($a['source'] === 'dynamic_filters') {
        $args = sp_sliders_build_wp_query_args($a);
    } elseif (!empty($a['ids'])) {
        $post_ids = array_filter(array_map('intval', explode(',', $a['ids'])));
        $args = [
            'post_type'      => ['movies', 'tvshows'],
            'post__in'       => $post_ids,
            'posts_per_page' => count($post_ids),
            'orderby'        => 'post__in',
            'post_status'    => 'publish'
        ];
    } elseif ($a['source'] === 'category' && !empty($a['cat'])) {
        $cats = array_filter(array_map('trim', explode(',', $a['cat'])));
        $args = [
            'post_type'      => ['movies', 'tvshows'],
            'posts_per_page' => intval($a['items']) * 2,
            'post_status'    => 'publish'
        ];
        $field = is_numeric(reset($cats)) ? 'term_id' : 'slug';
        $tax_queries = ['relation' => 'OR'];
        foreach (['genres', 'category', 'post_tag'] as $tax) {
            $tax_queries[] = [
                'taxonomy' => $tax,
                'field'    => $field,
                'terms'    => $cats,
                'operator' => 'IN',
            ];
        }
        $args['tax_query'] = $tax_queries;
    } else {
        $post_types = ($a['type'] === 'all') ? ['movies', 'tvshows'] : [$a['type']];
        $args = [
            'post_type'      => $post_types,
            'posts_per_page' => intval($a['items']) * 2, // Fetch more to ensure we have enough with meta
            'orderby'        => 'date',
            'order'          => 'DESC',
            'post_status'    => 'publish'
        ];
    }

    $q = new WP_Query($args);
    $items = [];

    if ($q->have_posts()) {
        while($q->have_posts()): $q->the_post();
            $pid = get_the_ID();
            $pt = get_post_type();

            // Get TMDB ID
            $tmdb_id = get_post_meta($pid, ($pt === 'movies' ? 'idtmdb' : 'ids'), true);
            if (!$tmdb_id) $tmdb_id = get_post_meta($pid, 'ids', true);

            // Get title
            $title = get_the_title();

            // Get release date and year
            $release_date = get_post_meta($pid, 'release_date', true) ?: get_post_meta($pid, 'first_air_date', true);
            $year = $release_date ? date('Y', strtotime($release_date)) : '';

            // ── IMAGE RESOLUTION (priority: dt_backdrop > TMDB > featured image > dt_poster) ──
            $backdrop = '';

            // Get dt_backdrop first
            $dt_backdrop = get_post_meta($pid, 'dt_backdrop', true);
            $thumb_id = get_post_thumbnail_id($pid);
            $rel_dir = '';

            // Extract the dated folder from the featured image (since they are usually uploaded together)
            if ($thumb_id) {
                $thumb_rel = get_post_meta($thumb_id, '_wp_attached_file', true);
                if ($thumb_rel) {
                    $rel_dir = str_replace('\\', '/', dirname($thumb_rel));
                }
            }

            // 1. Try dt_backdrop meta (horizontal banner)
            if ($dt_backdrop) {
                if (strpos($dt_backdrop, 'http') === 0) {
                    // Force high quality 'original' size if it's a TMDB URL (e.g., replace /w300/ or /w500/ with /original/)
                    if (strpos($dt_backdrop, 'image.tmdb.org') !== false) {
                        $backdrop = preg_replace('/image\.tmdb\.org\/t\/p\/[^\/]+\//i', 'image.tmdb.org/t/p/original/', $dt_backdrop);
                    } else {
                        $backdrop = $dt_backdrop;
                    }
                } elseif (preg_match('/^\/?([a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp))$/i', $dt_backdrop, $matches)) {
                    // It's a raw TMDB hash filename (e.g., /quMadsmJAFKGd6UpCFwxtlrVxPF.jpg or just the name)
                    $filename = $matches[1];
                    $found_locally = false;

                    // First check if it happens to exist locally in the featured image folder
                    if ($rel_dir && $rel_dir !== '.') {
                        $upload_dir = wp_upload_dir();
                        $local_file_path = $upload_dir['basedir'] . '/' . ltrim($rel_dir, '/') . '/' . $filename;
                        if (file_exists($local_file_path)) {
                            $path_base = '/wp-content/uploads/' . ltrim($rel_dir, '/');
                            $backdrop = site_url($path_base . '/' . $filename);
                            $found_locally = true;
                        }
                    }

                    // If not found locally, it is a TMDB image hash
                    if (!$found_locally) {
                        $backdrop = 'https://image.tmdb.org/t/p/original/' . $filename;
                    }
                } else {
                    // It's some other relative path
                    $backdrop = sp_get_image_url($dt_backdrop);
                }
            }

            // 2. Fallback to TMDB backdrop
            if (!$backdrop && $tmdb_id) {
                $api  = sp_sliders_get_tmdb_key();
                $type = ($pt === 'movies') ? 'movie' : 'tv';
                $resp = wp_remote_get("https://api.themoviedb.org/3/{$type}/{$tmdb_id}?api_key={$api}", ['timeout'=>10]);
                if (!is_wp_error($resp)) {
                    $data = json_decode(wp_remote_retrieve_body($resp), true);
                    if (!empty($data['backdrop_path'])) {
                        $backdrop = 'https://image.tmdb.org/t/p/original' . $data['backdrop_path'];
                    }
                }
            }

            // 3. Fallback to Featured Image (usually poster, but better than nothing)
            if (!$backdrop && $thumb_id) {
                $thumb_rel = get_post_meta($thumb_id, '_wp_attached_file', true);
                if ($thumb_rel) {
                    $backdrop = site_url('/wp-content/uploads/' . ltrim(str_replace('\\','/',$thumb_rel), '/'));
                } else {
                    $backdrop = get_the_post_thumbnail_url($pid, 'full');
                }
            }

            // 4. Fallback to dt_poster meta
            if (!$backdrop) {
                $dt_poster = get_post_meta($pid, 'dt_poster', true);
                if ($dt_poster) $backdrop = sp_get_image_url($dt_poster);
            }

            // 5. Final fallback
            if (!$backdrop) $backdrop = SP_SLIDERS_URL . 'assets/img/no-backdrop.jpg';

            // Get quality
            $quality = get_post_meta($pid, 'quality', true) ?: get_post_meta($pid, 'dt_quality', true);
            if (is_array($quality)) $quality = implode(', ', $quality);
            if (!$quality) {
                $terms = wp_get_post_terms($pid, 'dtquality', ['fields' => 'names']);
                if (!is_wp_error($terms) && !empty($terms)) $quality = $terms[0];
            }

            // Get genre
            $genres = '';
            $terms = get_the_terms($pid, 'genres');
            if ($terms && !is_wp_error($terms)) {
                $genre_names = wp_list_pluck($terms, 'name');
                // Filter out 'ALL in one'
                $genre_names = array_filter($genre_names, function($name) {
                    return trim(strtolower($name)) !== 'all in one';
                });
                $genres = implode(' / ', array_slice($genre_names, 0, 2));
            }

            // Get link
            $link = get_permalink($pid);

            // Get rating
            $rating = get_post_meta($pid, 'imdb_rating', true) ?: get_post_meta($pid, 'vote_average', true);

            // Get Trailer
            $t_keys = ['youtube_id', '_youtube_id', 'id_video_youtube', 'trailer_id', '_tr_youtube_id', 'youtube_url', '_youtube_url', 'trailer_url', '_trailer'];
            $trailer_raw = '';
            foreach ($t_keys as $t_key) {
                $val = get_post_meta($pid, $t_key, true);
                if ($val) {
                    $trailer_raw = $val;
                    break;
                }
            }

            $trailer = '';
            if ($trailer_raw) {
                // Strip brackets if present (e.g. [ID])
                $trailer_raw = str_replace(['[', ']'], '', (string)$trailer_raw);

                if (is_string($trailer_raw) && strlen(trim($trailer_raw)) === 11 && !strpos($trailer_raw, ' ')) {
                    $trailer = trim($trailer_raw);
                } else {
                    preg_match('%(?:youtube(?:-nocookie)?\.com/(?:[^/]+/.+/|(?:v|e(?:mbed)?)/|.*[?&]v=)|youtu\.be/)([^"&?/ ]{11})%i', (string)$trailer_raw, $match);
                    if (isset($match[1])) $trailer = $match[1];
                }
            }

            // Self-Healing Fallback: If local trailer metadata is completely empty, fetch it directly from TMDB!
            if (!$trailer && $tmdb_id) {
                $api = sp_sliders_get_tmdb_key();
                $type = ($pt === 'movies') ? 'movie' : 'tv';
                $resp = wp_remote_get("https://api.themoviedb.org/3/{$type}/{$tmdb_id}/videos?api_key={$api}", ['timeout'=>8]);
                if (!is_wp_error($resp)) {
                    $vdata = json_decode(wp_remote_retrieve_body($resp), true);
                    if (!empty($vdata['results'])) {
                        foreach ($vdata['results'] as $video) {
                            if ($video['site'] === 'YouTube' && ($video['type'] === 'Trailer' || $video['type'] === 'Teaser')) {
                                $trailer = $video['key'];
                                // Save it locally to post metadata so future loads are instant and cached!
                                update_post_meta($pid, 'youtube_id', '[' . $trailer . ']');
                                break;
                            }
                        }
                    }
                }
            }

            // Get Cast (Starring)
            $cast = '';
            $cast_terms = get_the_terms($pid, 'dtcast');
            if ($cast_terms && !is_wp_error($cast_terms)) {
                $cast_names = wp_list_pluck($cast_terms, 'name');
                $cast = implode(', ', array_slice($cast_names, 0, 3));
            }

            // Genre Color Mapping
            $genre_color = '#fb4c01'; // Default
            if ($terms && !is_wp_error($terms)) {
                $g_slug = $terms[0]->slug;
                $colors = [
                    'action'    => '#ff4d4d',
                    'comedy'    => '#ffcc00',
                    'horror'    => '#a64dff',
                    'romance'   => '#ff66b2',
                    'sci-fi'    => '#33ccff',
                    'drama'     => '#ff9933',
                    'animation' => '#66ff66',
                    'thriller'  => '#999999'
                ];
                if (isset($colors[$g_slug])) $genre_color = $colors[$g_slug];
            }

            // Get release date for sorting
            $sort_date = $release_date ?: '';

            // Get Excerpt / Synopsis for Hero Slider
            $synopsis = get_the_excerpt($pid);
            if (!$synopsis) {
                $synopsis = get_post_field('post_content', $pid);
            }
            $synopsis = wp_strip_all_tags($synopsis);
            $synopsis = wp_trim_words($synopsis, 25, '...');

            $items[] = [
                'title'         => $title,
                'year'          => $year,
                'quality'       => $quality,
                'genres'        => $genres,
                'genre_color'   => $genre_color,
                'cast'          => $cast,
                'backdrop'      => $backdrop,
                'link'          => $link,
                'rating'        => $rating,
                'trailer'       => $trailer,
                'wp_post_id'    => $pid,
                'wp_type'       => $pt,
                'sort_date'     => $sort_date,
                'synopsis'      => $synopsis
            ];
        endwhile;
    }
    wp_reset_postdata();

    // Sort by release date (newest first)
    usort($items, function($a, $b) {
        return strtotime($b['sort_date']) - strtotime($a['sort_date']);
    });

    if (empty($items)) return '<p style="text-align:center;color:#777;padding:40px;">No content found for main slider.</p>';

    ob_start(); ?>
    <?php 
    $autoplay_ms = 30000; // Enforce exactly 30 seconds (30000ms) for cinematic sync 
    $zoom_option = get_option('sunplex_hero_video_zoom', 'no');
    $video_zoom = ($zoom_option === 'yes') ? '1.20' : '1.0';
    ?>
    <div id="<?php echo $unique_id; ?>" class="sp-main-slider-wrap notranslate<?php echo $a['fullscreen'] === 'yes' ? ' sp-fullscreen' : ''; ?>"
         style="--autoplay-duration: <?php echo $autoplay_ms / 1000; ?>s; --hero-video-zoom: <?php echo esc_attr($video_zoom); ?>;"
         data-autoplay="<?php echo $autoplay_ms; ?>">
        <!-- Background layers (switched via JS) -->
        <div class="sp-ms-bg-wrap">
            <?php foreach ($items as $idx => $item): ?>
            <div class="sp-ms-bg<?php echo $idx === 0 ? ' is-active' : ''; ?>"
                 data-index="<?php echo $idx; ?>"
                 data-trailer="<?php echo esc_attr($item['trailer']); ?>">
                 <div class="sp-ms-bg-poster" style="background-image: url('<?php echo esc_url($item['backdrop']); ?>');"></div>
                 <div class="sp-auto-preview"></div>
             </div>
            <?php endforeach; ?>
        </div>

        <!-- Global Trailer Player Container -->
        <div class="sp-trailer-container">
            <div class="sp-trailer-video">
                <div class="sp-close-trailer"><i class="fas fa-times"></i></div>
                <div class="sp-trailer-video-embed"></div>
            </div>
        </div>

        <!-- Cinematic overlay layers -->
        <div class="sp-ms-overlay sp-ms-overlay--top"></div>
        <div class="sp-ms-overlay sp-ms-overlay--bottom"></div>
        <div class="sp-ms-overlay sp-ms-overlay--left"></div>
        <div class="sp-ms-overlay sp-ms-overlay--vignette"></div>

        <!-- Owl Carousel (slides hold content only) -->
        <div class="owl-carousel sp-main-owl" style="position:relative;z-index:20;height:100%;">
            <?php foreach ($items as $idx => $item): ?>
            <div class="sp-main-slide">
                <div class="sp-main-content">
                    <div class="sp-main-inner">
                        <div class="sp-ms-badges">
                            <span class="sp-main-type">
                                <?php echo $item['wp_type'] === 'movies' ? 'Movie' : 'TV Show'; ?>
                            </span>
                            <?php if ($item['quality']): ?>
                            <span class="sp-main-quality"><?php echo esc_html($item['quality']); ?></span>
                            <?php endif; ?>
                        </div>
                        <h2 class="sp-main-title"><?php echo esc_html($item['title']); ?></h2>
                        <div class="sp-ms-meta">
                            <?php if ($item['year']): ?>
                            <span class="sp-ms-year"><?php echo esc_html($item['year']); ?></span>
                            <?php endif; ?>
                            <?php if ($item['rating']): ?>
                            <span class="sp-ms-dot">&#8226;</span>
                            <span class="sp-ms-rating"><i class="fas fa-star"></i> <?php echo esc_html(number_format((float)$item['rating'],1)); ?></span>
                            <?php endif; ?>
                            <?php if ($item['genres']): ?>
                            <span class="sp-ms-dot">&#8226;</span>
                            <span class="sp-ms-genres"><?php echo esc_html($item['genres']); ?></span>
                            <?php endif; ?>
                        </div>

                        <?php if ($item['cast']): ?>
                        <div class="sp-ms-cast">
                            <strong>Starring:</strong> <?php echo esc_html($item['cast']); ?>
                        </div>
                        <?php endif; ?>

                        <div class="sp-main-buttons">
                            <a href="<?php echo esc_url($item['link']); ?>" class="sp-main-watch">
                                <i class="fas fa-play"></i> <span>Watch Now</span>
                            </a>
                            <?php if ($item['trailer']): ?>
                            <button class="sp-main-info sp-play-trailer" data-trailer="<?php echo esc_attr($item['trailer']); ?>">
                                <i class="fas fa-video"></i> <span>Play Trailer</span>
                            </button>
                            <?php else: ?>
                            <a href="<?php echo esc_url($item['link']); ?>" class="sp-main-info">
                                <i class="fas fa-info-circle"></i> <span>More Info</span>
                            </a>
                            <?php endif; ?>
                        </div>

                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Navigation -->
        <button class="sp-ms-nav sp-ms-prev" aria-label="Previous">
            <i class="fas fa-chevron-left"></i>
        </button>
        <button class="sp-ms-nav sp-ms-next" aria-label="Next">
            <i class="fas fa-chevron-right"></i>
        </button>

        <!-- Dot Indicators (Progress Bars) -->
        <div class="sp-ms-dots" style="--autoplay-duration: <?php echo $autoplay_ms / 1000; ?>s">
            <?php foreach ($items as $idx => $item): ?>
            <button class="sp-ms-dot-btn<?php echo $idx === 0 ? ' is-active' : ''; ?>" data-index="<?php echo $idx; ?>" aria-label="Slide <?php echo $idx+1; ?>"></button>
            <?php endforeach; ?>
        </div>
    </div>

    <script>
    (function() {
        function init() {
            if (typeof jQuery !== 'undefined') {
                (function($){
                    $(document).ready(function() {
                        var wrap     = document.getElementById('<?php echo $unique_id; ?>');
                        if (!wrap) return;

                        var autoplayMs = <?php echo $autoplay_ms; ?>;
                        var $owl       = $(wrap).find('.sp-main-owl');
                        var $bgs       = $(wrap).find('.sp-ms-bg');
                        var $dots      = $(wrap).find('.sp-ms-dot-btn');
                        var totalSlides = $bgs.length;
                        var currentIdx  = 0;
                        var autoplayTimer;
                        var transitioning = false;

                        // ── Init Sunplex Namespaced Carousel ─────────────────────
                        if (typeof $.fn.sunplexCarousel !== 'undefined') {
                            $owl.sunplexCarousel({
                                singleItem          : true,
                                autoPlay            : false,   // We manage timing ourselves
                                slideSpeed          : 700,
                                paginationSpeed     : 700,
                                stopOnHover         : false,
                                navigation          : false,
                                pagination          : false,
                                mouseDrag           : true,
                                touchDrag           : true,
                                responsiveRefreshRate: 200,
                                afterAction: function(el) {
                                    var newIdx = $owl.data('sunplexCarousel') ? $owl.data('sunplexCarousel').currentItem : 0;
                                    switchBg(newIdx);
                                }
                            });
                        }

                        // ── Auto Preview Logic ────────────────────────────────────
                        var previewTimer;
                        var fadeTimer;

                        function startPreviewDelay(targetIdx) {
                            stopAllPreviews();
                            if (isTrailerPlaying) return;

                            var idx = (typeof targetIdx !== 'undefined') ? targetIdx : currentIdx;
                            var $activeBg = $bgs.eq(idx);
                            var trailerId = $activeBg.data('trailer');
                            if (!trailerId || isTrailerPlaying) return;

                            var $preview = $activeBg.find('.sp-auto-preview');
                            if ($preview.find('iframe, video').length) return;

                            // Create iframe and let it buffer in background
                            var iframeHtml = '<iframe src="https://www.youtube.com/embed/' + trailerId + '?autoplay=1&mute=1&controls=0&rel=0&showinfo=0&iv_load_policy=3&cc_load_policy=0&fs=0&disablekb=1&vq=hd1080&modestbranding=1&autohide=1&playsinline=1" frameborder="0" style="border:0 !important; outline:none !important; box-shadow:none !important; -webkit-box-shadow:none !important; background:transparent !important;" allow="autoplay; encrypted-media" tabindex="-1" title="Background trailer preview"></iframe>';
                            
                            var $ifr = jQuery(iframeHtml);
                            $preview.html($ifr).removeClass('is-playing');

                            // Fade in video after option duration (e.g. 1000ms) has fully passed!
                            previewTimer = setTimeout(function() {
                                if ($activeBg.hasClass('is-active') && !isTrailerPlaying) {
                                    $activeBg.addClass('is-video-playing');
                                    $preview.addClass('is-playing');
                                }
                            }, <?php echo intval(get_option('sunplex_hero_image_duration', 1000)); ?>);
                        }

                        function stopAllPreviews() {
                            clearTimeout(previewTimer);
                            clearTimeout(fadeTimer);
                            $bgs.removeClass('is-video-playing');
                            $(wrap).find('.sp-auto-preview').empty().removeClass('is-playing');
                        }

                        // ── Background switcher ──────────────────────────────────
                        function switchBg(idx) {
                            stopAllPreviews();
                            
                            // Clear and restart autoplay interval on slide switch (drag, swipe, clicks)
                            // so the newly entered slide stays for a full 15 seconds!
                            if (!isTrailerPlaying) {
                                clearInterval(autoplayTimer);
                                autoplayTimer = setInterval(function() {
                                    var next = (currentIdx + 1) % totalSlides;
                                    if (typeof $.fn.sunplexCarousel !== 'undefined') {
                                        $owl.trigger('sunplexCarousel.goTo', next);
                                    }
                                }, autoplayMs);
                            }

                            if (transitioning || idx === currentIdx) {
                                currentIdx = idx;
                                syncDots();
                                startPreviewDelay(idx);
                                return;
                            }
                            transitioning = true;
                            var $old = $bgs.eq(currentIdx);
                            var $new = $bgs.eq(idx);

                            $old.removeClass('is-active').addClass('is-leaving');
                            $new.addClass('is-active');

                            // Start loading the incoming slide's trailer immediately during transition!
                            startPreviewDelay(idx);

                            setTimeout(function() {
                                $old.removeClass('is-leaving');
                                currentIdx = idx;
                                transitioning = false;
                                syncDots();
                            }, 1000);

                            // Animate slide content
                            var $activeItem = $owl.find('.sp-main-slide').eq(idx);
                            $activeItem.find('.sp-main-inner').addClass('sp-content-enter');
                            setTimeout(function() {
                                $activeItem.find('.sp-main-inner').removeClass('sp-content-enter');
                            }, 900);
                        }

                        function syncDots() {
                            $dots.removeClass('is-active');
                            $dots.eq(currentIdx).addClass('is-active');
                        }

                        // ── Autoplay ─────────────────────────────────────────────
                        function startAutoplay() {
                            clearInterval(autoplayTimer);
                            autoplayTimer = setInterval(function() {
                                var next = (currentIdx + 1) % totalSlides;
                                if (typeof $.fn.sunplexCarousel !== 'undefined') {
                                    $owl.trigger('sunplexCarousel.goTo', next);
                                }
                            }, autoplayMs);
                        }

                        // ── Autoplay Stop ──
                        function stopAutoplay() {
                            clearInterval(autoplayTimer);
                            stopAllPreviews();
                        }

                        startAutoplay();
                        startPreviewDelay();

                        // ── Hover to Pause ───────────────────────────────────────
                        $(wrap).find('.sp-main-inner').on('mouseenter', function() {
                            clearInterval(autoplayTimer);
                            stopAllPreviews();
                        }).on('mouseleave', function() {
                            if (!isTrailerPlaying) {
                                startAutoplay();
                                startPreviewDelay();
                            }
                        });

                        // ── Trailer logic ─────────────────────────────────────────
                        var $trailerContainer = $(wrap).find('.sp-trailer-container');
                        var $trailerVideo     = $(wrap).find('.sp-trailer-video-embed');
                        var isTrailerPlaying  = false;

                        $(wrap).on('click', '.sp-play-trailer', function(e) {
                            e.preventDefault();
                            var trailerId = $(this).data('trailer');
                            if (!trailerId) return;

                            stopAutoplay();
                            stopAllPreviews();
                            isTrailerPlaying = true;

                            var iframeHtml = '<iframe src="https://www.youtube.com/embed/' + trailerId + '?autoplay=1&rel=0&enablejsapi=1&controls=1&mute=0&vq=hd1080" allow="autoplay; encrypted-media" allowfullscreen></iframe>';
                            $trailerVideo.html(iframeHtml);
                            $trailerContainer.addClass('is-active');

                            // Reset transforms for parallax
                            $bgs.css('transform', 'scale(1.1) translate(0,0)');
                            $(wrap).find('.sp-main-inner').css('transform', 'translate(0,0)');
                        });

                        function closeTrailer() {
                            if (isTrailerPlaying) {
                                $trailerContainer.removeClass('is-active');
                                $trailerVideo.empty();
                                isTrailerPlaying = false;
                                startPreviewDelay();
                            }
                        }

                        $(wrap).find('.sp-close-trailer').on('click', function() {
                            closeTrailer();
                            startAutoplay();
                        });

                        // ── Navigation ───────────────────────────────────────────
                        $(wrap).find('.sp-ms-prev').on('click', function(e) {
                            e.preventDefault();
                            closeTrailer();
                            stopAutoplay();
                            $owl.trigger('sunplexCarousel.prev');
                            startAutoplay();
                        });
                        $(wrap).find('.sp-ms-next').on('click', function(e) {
                            e.preventDefault();
                            closeTrailer();
                            stopAutoplay();
                            $owl.trigger('sunplexCarousel.next');
                            startAutoplay();
                        });

                        // ── Dot clicks ───────────────────────────────────────────
                        $dots.on('click', function() {
                            var idx = parseInt($(this).data('index'), 10);
                            closeTrailer();
                            stopAutoplay();
                            $owl.trigger('sunplexCarousel.goTo', idx);
                            startAutoplay();
                        });
                    });
                })(jQuery);
            } else {
                setTimeout(init, 50);
            }
        }
        init();
    })();
    </script>
    <?php return ob_get_clean();
});

/* ── HIGH-PERFORMANCE DEDICATED SEARCH INDEXING SYSTEM ── */

/**
 * Initializes the dedicated flat search index table 'wp_sunplex_search_index'.
 * Using flat columns completely avoids slow SQL JOIN queries across meta and terms tables.
 */
function sunplex_search_index_db_init() {
    if (get_option('sunplex_module_search_indexing', 'yes') === 'no') {
        return;
    }
    $db_ver = '1.6';
    global $wpdb;
    $table_name = $wpdb->prefix . 'sunplex_search_index';
    
    $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_name'") === $table_name;
    
    if (get_option('sunplex_search_db_version') !== $db_ver || !$table_exists) {
        $charset_collate = $wpdb->get_charset_collate();
 
        $sql = "CREATE TABLE $table_name (
            post_id bigint(20) NOT NULL,
            title varchar(255) NOT NULL,
            post_type varchar(50) NOT NULL,
            release_year varchar(10) NOT NULL,
            quality varchar(50) NOT NULL,
            genres text NOT NULL,
            categories text NOT NULL,
            tags text NOT NULL,
            cast text NOT NULL,
            directors text NOT NULL,
            rating varchar(10) NOT NULL,
            poster_url text NOT NULL,
            permalink text NOT NULL,
            search_keywords text NOT NULL,
            PRIMARY KEY  (post_id),
            KEY title (title(191)),
            KEY post_type (post_type),
            KEY release_year (release_year),
            KEY quality (quality)
        ) $charset_collate;";
 
        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
        dbDelta( $sql );
        $wpdb->query("DELETE FROM {$wpdb->prefix}sunplex_search_index WHERE post_type = 'episodes'");
        update_option('sunplex_search_db_version', $db_ver);
    }
}
add_action('init', 'sunplex_search_index_db_init');

function sp_search_analytics_db_init() {
    if (get_option('sunplex_module_search_indexing', 'yes') === 'no') {
        return;
    }
    if (get_option('sp_analytics_db_version') === '1.0') {
        return;
    }
    global $wpdb;
    $table_name = $wpdb->prefix . 'sunplex_search_analytics';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        search_key varchar(191) NOT NULL,
        search_label varchar(255) NOT NULL,
        search_query varchar(255) NOT NULL,
        filters text NOT NULL,
        total_count bigint(20) unsigned NOT NULL DEFAULT 0,
        no_result_count bigint(20) unsigned NOT NULL DEFAULT 0,
        last_result_count int(11) NOT NULL DEFAULT 0,
        first_searched datetime NOT NULL,
        last_searched datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY search_key (search_key),
        KEY total_count (total_count),
        KEY no_result_count (no_result_count),
        KEY last_searched (last_searched)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
    update_option('sp_analytics_db_version', '1.0');
}
add_action('init', 'sp_search_analytics_db_init');

function sp_build_search_analytics_label($query, $tag_filter, $year_filter, $quality_filter, $type_filter) {
    $query = trim((string) $query);
    $parts = [];

    if ($query !== '') {
        $parts[] = $query;
    }
    if ($tag_filter !== '') {
        $parts[] = 'Tag: ' . $tag_filter;
    }
    if ($year_filter !== '') {
        $parts[] = 'Year: ' . $year_filter;
    }
    if ($quality_filter !== '') {
        $parts[] = 'Quality: ' . $quality_filter;
    }
    if ($type_filter !== '') {
        $parts[] = 'Type: ' . $type_filter;
    }

    return implode(' | ', $parts);
}

function sp_record_search_analytics($query, $tag_filter, $year_filter, $quality_filter, $type_filter, $result_count) {
    $label = sp_build_search_analytics_label($query, $tag_filter, $year_filter, $quality_filter, $type_filter);
    if ($label === '') {
        return;
    }

    global $wpdb;
    $table_name = $wpdb->prefix . 'sunplex_search_analytics';
    $now = current_time('mysql');
    $filters = wp_json_encode([
        'tag'     => $tag_filter,
        'year'    => $year_filter,
        'quality' => $quality_filter,
        'type'    => $type_filter,
    ]);
    $search_key = md5(strtolower($label));
    $result_count = max(0, (int) $result_count);
    $no_result_increment = $result_count === 0 ? 1 : 0;

    // Automatically try to associate query typos with closest movies if search fails
    if ($result_count === 0 && !empty($query)) {
        sp_auto_associate_search_typo($query);
    }

    $existing_id = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $table_name WHERE search_key = %s",
        $search_key
    ));

    if ($existing_id) {
        $wpdb->query($wpdb->prepare(
            "UPDATE $table_name
             SET total_count = total_count + 1,
                 no_result_count = no_result_count + %d,
                 last_result_count = %d,
                 last_searched = %s
             WHERE id = %d",
            $no_result_increment,
            $result_count,
            $now,
            (int) $existing_id
        ));
        return;
    }

    $wpdb->insert(
        $table_name,
        [
            'search_key'        => $search_key,
            'search_label'      => $label,
            'search_query'      => trim((string) $query),
            'filters'           => $filters ?: '',
            'total_count'       => 1,
            'no_result_count'   => $no_result_increment,
            'last_result_count' => $result_count,
            'first_searched'    => $now,
            'last_searched'     => $now,
        ],
        ['%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s']
    );
}

/**
 * Automatically associates search query typos (returning 0 results) with the closest existing movie in the index,
 * and appends them to that movie's alternative search keywords.
 */
function sp_auto_associate_search_typo($query) {
    $query = trim(strtolower($query));
    if (strlen($query) < 3) {
        return;
    }
    
    global $wpdb;
    $index_table = $wpdb->prefix . 'sunplex_search_index';
    
    // 1. Fetch potential candidate movies that have similar word length or prefix
    $first_char = substr($query, 0, 1);
    $candidates = $wpdb->get_results($wpdb->prepare(
        "SELECT post_id, title, search_keywords FROM $index_table 
         WHERE title LIKE %s OR search_keywords LIKE %s 
         OR LENGTH(title) BETWEEN %d AND %d LIMIT 150",
        $first_char . '%', '%' . $first_char . '%',
        max(3, strlen($query) - 4), strlen($query) + 4
    ));
    
    if (empty($candidates)) {
        return;
    }
    
    $best_post_id = null;
    $best_distance = 999;
    
    // Split query into words
    $query_words = array_filter(explode(' ', $query));
    
    foreach ($candidates as $c) {
        $keywords = array_filter(explode(' ', strtolower($c->search_keywords . ' ' . $c->title)));
        
        $total_dist = 0;
        foreach ($query_words as $qw) {
            $min_w_dist = 999;
            foreach ($keywords as $kw) {
                if (strlen($qw) < 3 || strlen($kw) < 3) {
                    continue;
                }
                $dist = levenshtein($qw, $kw);
                if ($dist < $min_w_dist) {
                    $min_w_dist = $dist;
                }
            }
            $total_dist += ($min_w_dist === 999 ? 5 : $min_w_dist);
        }
        
        // Exact substring matching has priority
        if (str_contains(strtolower($c->search_keywords), $query)) {
            $total_dist = 0;
        }
        
        if ($total_dist < $best_distance) {
            $best_distance = $total_dist;
            $best_post_id = $c->post_id;
        }
    }
    
    // Match threshold: total distance <= 2 for multi-word, or <= 1 for single-word
    $max_allowed_dist = (count($query_words) > 1) ? 2 : 1;
    
    if ($best_post_id && $best_distance <= $max_allowed_dist) {
        $alt_meta = get_post_meta($best_post_id, 'sp_search_alt_keywords', true) ?: '';
        
        // Clean and extract existing unique words
        $alt_meta_clean = str_replace(',', ' ', strtolower($alt_meta));
        $alt_words = array_filter(array_map('trim', explode(' ', $alt_meta_clean)));
        
        $added = false;
        foreach ($query_words as $nw) {
            $nw = trim($nw);
            if (strlen($nw) < 3) {
                continue;
            }
            if (!in_array($nw, $alt_words)) {
                $alt_words[] = $nw;
                $added = true;
            }
        }
        
        if ($added) {
            // Keep maximum 10 unique words
            if (count($alt_words) > 10) {
                $alt_words = array_slice($alt_words, -10);
            }
            
            $new_alt_meta = implode(', ', $alt_words);
            update_post_meta($best_post_id, 'sp_search_alt_keywords', $new_alt_meta);
            
            // Re-index this specific post so the search index updates instantly
            sp_index_post_data($best_post_id);
        }
    }
}

/**
 * Clear search transients cache to force fresh live searches
 */
function sp_clear_search_transients() {
    global $wpdb;
    $wpdb->query("DELETE FROM $wpdb->options WHERE option_name LIKE '_transient_sp_search_%' OR option_name LIKE '_transient_timeout_sp_search_%'");
    delete_transient('sp_fuzzy_all_titles');
}

/**
 * Phonetic helper to transliterate Bengali text to English alphabet (Banglish)
 */
function sp_bangla_to_banglish($text) {
    if (empty($text)) {
        return '';
    }
    
    $text = trim($text);

    // Common Banglish word variations and synonyms mapping
    $word_variations = [
        'ছোট' => 'choto chot',
        'বড়' => 'boro bor',
        'ভাই' => 'bhai vai',
        'বোন' => 'bon bhon',
        'ভালো' => 'bhalo valo',
        'প্রেম' => 'prem love',
        'ভালবাসা' => 'bhalobasha valobasha',
        'বন্ধু' => 'bondhu friend'
    ];
    foreach ($word_variations as $b => $e) {
        $text = str_replace($b, $e, $text);
    }
    
    // Conjunct mappings (replace complex combinations first)
    $conjuncts = [
        'ক্ষ' => 'kkh', 'জ্ঞ' => 'ggo', 'ঞ্চ' => 'nch', 'ঞ্জ' => 'nj',
        'দ্ধ' => 'ddh', 'দ্ব' => 'dw', 'দ্ম' => 'ddo', 'ন্ড' => 'nd',
        'ন্ত' => 'nt', 'ন্দ' => 'nd', 'ন্ধ' => 'ndh', 'ম্প' => 'mp',
        'ম্ব' => 'mb', 'ম্ভ' => 'mbh', 'ষ্ঠ' => 'shth', 'ষ্ণ' => 'shn',
        'স্প' => 'sp', 'স্ত' => 'st', 'স্থ' => 'sth', 'স্ন' => 'sn',
        'ল্ক' => 'lk', 'ল্ড' => 'ld', 'ল্প' => 'lp', 'ল্ট' => 'lt',
        'প্ত' => 'pt', 'প্স' => 'ps', 'ব্দ' => 'bd', 'ব্ধ' => 'bdh',
        'ক্ট' => 'kt', 'ক্ত' => 'kt', 'গ্ধ' => 'gdh'
    ];
    
    foreach ($conjuncts as $b => $e) {
        $text = str_replace($b, $e, $text);
    }
    
    // Individual character mapping
    $char_map = [
        'অ' => 'o', 'আ' => 'a', 'ই' => 'i', 'ঈ' => 'i', 'উ' => 'u', 'ঊ' => 'u', 'ঋ' => 'ri', 'এ' => 'e', 'ঐ' => 'oi', 'ও' => 'o', 'ঔ' => 'ou',
        'া' => 'a', 'ি' => 'i', 'ী' => 'i', 'ু' => 'u', 'ূ' => 'u', 'ৃ' => 'ri', 'ে' => 'e', 'ৈ' => 'oi', 'ো' => 'o', 'ৌ' => 'ou',
        'ক' => 'k', 'খ' => 'kh', 'গ' => 'g', 'ঘ' => 'gh', 'ঙ' => 'ng',
        'চ' => 'ch', 'ছ' => 'ch', 'জ' => 'j', 'ঝ' => 'jh', 'ঞ' => 'n',
        'ট' => 't', 'ঠ' => 'th', 'ড' => 'd', 'ঢ' => 'dh', 'ণ' => 'n',
        'ত' => 't', 'থ' => 'th', 'দ' => 'd', 'ধ' => 'dh', 'ন' => 'n',
        'প' => 'p', 'ফ' => 'f', 'ব' => 'b', 'ভ' => 'bh', 'ম' => 'm',
        'য' => 'j', 'র' => 'r', 'ল' => 'l',
        'শ' => 'sh', 'ष' => 'sh', 'স' => 's', 'হ' => 'h',
        'ড়' => 'r', 'ঢ়' => 'rh', 'য়' => 'y',
        'ৎ' => 't', 'ং' => 'ng', 'ঃ' => 'h', 'ঁ' => 'n', '্য' => 'y', '্র' => 'r', 'র্' => 'r', '্ব' => 'w'
    ];
    
    foreach ($char_map as $b => $e) {
        $text = str_replace($b, $e, $text);
    }
    
    $text = preg_replace('/[^a-zA-Z0-9\s]/', '', $text);
    $text = preg_replace('/\s+/', ' ', $text);
    
    return strtolower(trim($text));
}

/**
 * Automatically translates English text to Bangla using Google Translate free endpoint
 */
function sp_translate_en_to_bn($text) {
    if (empty($text)) {
        return '';
    }

    // Skip translation during bulk indexing, imports, cron, or CLI requests to prevent timeouts and rate-limiting
    global $sp_doing_bulk_index;
    $is_bulk_batch = (wp_doing_ajax() && isset($_REQUEST['action']) && $_REQUEST['action'] === 'sp_search_index_batch');
    if (
        !empty($sp_doing_bulk_index) || 
        $is_bulk_batch || 
        (defined('WP_IMPORTING') && WP_IMPORTING) || 
        (defined('WP_CLI') && WP_CLI) || 
        (defined('DOING_CRON') && DOING_CRON)
    ) {
        return '';
    }
    
    $text = trim($text);
    
    // If it already has Bengali characters, return as is
    if (preg_match('/\p{Bengali}/u', $text)) {
        return $text;
    }
    
    $query = urlencode($text);
    $url = "https://translate.googleapis.com/translate_a/single?client=gtx&sl=en&tl=bn&dt=t&q=" . $query;
    
    $response = wp_remote_get($url, [
        'timeout'     => 5,
        'sslverify'   => true,
        'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
    ]);
    
    if (is_wp_error($response)) {
        return '';
    }
    
    $body = wp_remote_retrieve_body($response);
    if (empty($body)) {
        return '';
    }
    
    $data = json_decode($body, true);
    if (isset($data[0][0][0])) {
        return trim($data[0][0][0]);
    }
    
    return '';
}

/**
 * Automatically generates spelling variations, typos, and abbreviations for search keywords.
 */
function sp_generate_typos_and_variations($title, $bangla_title, $banglish_title) {
    $variations = [];
    
    // 1. English Title Variations
    if (!empty($title)) {
        $words = array_filter(explode(' ', strtolower($title)));
        foreach ($words as $word) {
            // Drop double letters (e.g. little -> litle)
            $dropped_double = preg_replace('/(.)\1/', '$1', $word);
            if ($dropped_double !== $word) {
                $variations[] = $dropped_double;
            }
            
            // Handle common QWERTY slips
            if (str_ends_with($word, 'tle')) {
                $variations[] = substr($word, 0, -3) . 'tel';
            }
            if (str_ends_with($word, 'ther')) {
                $variations[] = substr($word, 0, -4) . 'thier';
            }
            
            // Common abbreviations
            if ($word === 'brother') $variations[] = 'bro';
            if ($word === 'sister') $variations[] = 'sis';
            if ($word === 'mother') $variations[] = 'mom';
            if ($word === 'father') $variations[] = 'dad';
        }
    }
    
    // 2. Banglish Variations (auto-translate/phonetic mismatches)
    if (!empty($banglish_title)) {
        $words = array_filter(explode(' ', strtolower($banglish_title)));
        foreach ($words as $word) {
            // Swap v <-> bh <-> b
            if (str_contains($word, 'bh')) {
                $variations[] = str_replace('bh', 'v', $word);
                $variations[] = str_replace('bh', 'b', $word);
            }
            if (str_contains($word, 'v')) {
                $variations[] = str_replace('v', 'bhai', $word);
                $variations[] = str_replace('v', 'bh', $word);
            }
            // Swap sh <-> s
            if (str_contains($word, 'sh')) {
                $variations[] = str_replace('sh', 's', $word);
            }
            if (str_contains($word, 's') && !str_contains($word, 'sh')) {
                $variations[] = str_replace('s', 'sh', $word);
            }
            // Swap j <-> z <-> zh
            if (str_contains($word, 'j')) {
                $variations[] = str_replace('j', 'z', $word);
            }
            if (str_contains($word, 'z')) {
                $variations[] = str_replace('z', 'j', $word);
            }
        }
    }
    
    return implode(' ', array_unique($variations));
}

/**
 * Strips search noise/stop words from the user search query to ensure logical matching.
 */
function sp_clean_search_query($q) {
    if (empty($q)) {
        return '';
    }
    
    // Normalize spaces and lowercase
    $q = trim(strtolower($q));
    
    // Remove numbers attached to season/episode (e.g. season2 -> season, s2 -> s, ep5 -> ep)
    $q = preg_replace('/season\s*\d+/i', '', $q);
    $q = preg_replace('/episode\s*\d+/i', '', $q);
    $q = preg_replace('/\b(s|ep)\d+\b/i', '', $q);
    
    // Define search stop words (noise words)
    $stop_words = [
        'movie', 'movies', 'film', 'films', 'season', 'episode', 'episodes',
        'watch', 'online', 'download', 'free', 'hd', '1080p', '720p', '4k',
        'bangla', 'english', 'hindi', 'dubbed', 's1', 's2', 's3', 'ep', 'series', 'tvshow', 'tvshows'
    ];
    
    // Split query into words
    $words = array_filter(explode(' ', $q));
    
    // Filter out stop words
    $clean_words = array_diff($words, $stop_words);
    
    // If filtering leaves nothing, fallback to the original query
    if (empty($clean_words)) {
        return $q;
    }
    
    return implode(' ', $clean_words);
}

function sp_normalize_generated_url($url) {
    if (!is_string($url) || $url === '') {
        return '';
    }

    $url = preg_replace('#^(https?://[^/]+)/:+/#i', '$1/', $url);

    if (strpos($url, ':/') === 0 || strpos($url, ':/:') === 0 || strpos($url, '/:/') === 0) {
        $raw_site_url = sp_get_raw_site_url();
        $url = rtrim($raw_site_url, '/') . '/' . ltrim(preg_replace('/^[:\/]+/', '', $url), '/');
    }

    return $url;
}

function sp_get_term_archive_url($taxonomy, $value) {
    $value = trim((string) $value);
    if ($value === '' || !taxonomy_exists($taxonomy)) {
        return '';
    }

    static $term_link_cache = [];
    $cache_key = $taxonomy . '|' . strtolower($value);
    if (isset($term_link_cache[$cache_key])) {
        return $term_link_cache[$cache_key];
    }

    $term = get_term_by('slug', sanitize_title($value), $taxonomy);
    if (!$term) {
        $term = get_term_by('name', $value, $taxonomy);
    }
    if (!$term) {
        $term_link_cache[$cache_key] = '';
        return '';
    }

    $link = get_term_link($term);
    $term_link_cache[$cache_key] = is_wp_error($link) ? '' : sp_normalize_generated_url($link);
    return $term_link_cache[$cache_key];
}

function sp_get_post_term_links($post_id, $taxonomy, $limit = 4) {
    if (!taxonomy_exists($taxonomy)) {
        return [];
    }

    $terms = wp_get_post_terms($post_id, $taxonomy);
    if (is_wp_error($terms) || empty($terms)) {
        return [];
    }

    $links = [];
    foreach ($terms as $term) {
        $link = get_term_link($term);
        if (is_wp_error($link)) {
            continue;
        }

        $links[] = [
            'name' => html_entity_decode($term->name, ENT_QUOTES, 'UTF-8'),
            'url'  => sp_normalize_generated_url($link)
        ];

        if (count($links) >= $limit) {
            break;
        }
    }

    return $links;
}

function sp_get_index_term_links($term_names, $taxonomy, $limit = 3, $exclude_names = []) {
    $names = array_filter(array_map('trim', explode(',', (string) $term_names)));
    if (empty($names)) {
        return [];
    }

    $exclude_lookup = [];
    foreach ((array) $exclude_names as $exclude_name) {
        $exclude_name = trim((string) $exclude_name);
        if ($exclude_name !== '') {
            $exclude_lookup[strtolower(html_entity_decode($exclude_name, ENT_QUOTES, 'UTF-8'))] = true;
        }
    }

    $links = [];
    foreach ($names as $name) {
        $normalized_name = strtolower(html_entity_decode(trim($name), ENT_QUOTES, 'UTF-8'));
        if ($normalized_name === 'all in one' || isset($exclude_lookup[$normalized_name])) {
            continue;
        }

        $url = sp_get_term_archive_url($taxonomy, $name);
        if (!$url) {
            continue;
        }

        $links[] = [
            'name' => html_entity_decode($name, ENT_QUOTES, 'UTF-8'),
            'url'  => $url
        ];

        if (count($links) >= $limit) {
            break;
        }
    }

    return $links;
}

function sp_get_post_term_names_for_index($post_id, $taxonomy, $limit = 8) {
    if (!taxonomy_exists($taxonomy)) {
        return '';
    }

    $terms = wp_get_post_terms($post_id, $taxonomy, ['fields' => 'names']);
    if (is_wp_error($terms) || empty($terms)) {
        return '';
    }

    return implode(', ', array_slice($terms, 0, $limit));
}

/**
 * Extracts and compiles flat meta and taxonomy data to index a single Movie or TV Show post.
 */
function sp_index_post_data($post_id, $post = null, $update = null) {
    if (get_option('sunplex_module_search_indexing', 'yes') === 'no') {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    
    $post_type = get_post_type($post_id);
    if (!in_array($post_type, sp_get_supported_post_types())) return;

    // Verify post is published, otherwise ensure it is deleted from search index
    if (get_post_status($post_id) !== 'publish') {
        sp_delete_post_from_index($post_id);
        return;
    }

    global $wpdb;
    $table_name = $wpdb->prefix . 'sunplex_search_index';

    $title = html_entity_decode(get_the_title($post_id), ENT_QUOTES, 'UTF-8');

    // Get Poster Image
    if ($post_type === 'episodes') {
        $poster = get_the_post_thumbnail_url($post_id, 'dt_episode_a') ?: get_post_meta($post_id, 'dt_backdrop', true);
        if (empty($poster)) {
            $poster = get_post_meta($post_id, 'dt_backdrop', true);
        }
    } else {
        $poster = get_the_post_thumbnail_url($post_id, 'dt_poster') ?: get_post_meta($post_id, 'dt_poster', true);
        if (empty($poster)) {
            $poster = get_post_meta($post_id, 'dt_poster', true);
        }
    }
    $poster_url = sp_get_image_url($poster);
    if (empty($poster_url)) {
        $poster_url = SP_SLIDERS_URL . 'assets/img/placeholder.png';
    }

    $permalink = get_permalink($post_id);
    if (strpos($permalink, ':/') === 0 || strpos($permalink, ':/:') === 0) {
        global $wpdb;
        $raw_home = $wpdb->get_var("SELECT option_value FROM $wpdb->options WHERE option_name = 'home'");
        if (empty($raw_home)) {
            $raw_home = get_option('home');
        }
        $raw_home = rtrim($raw_home, '/');
        $permalink = $raw_home . '/' . ltrim(preg_replace('/^[:\/]+/', '', $permalink), '/');
    }

    // Get Quality
    $quality = get_post_meta($post_id, 'quality', true) ?: get_post_meta($post_id, 'dt_quality', true);
    if (is_array($quality)) $quality = implode(', ', $quality);
    if (!$quality) {
        $terms = wp_get_post_terms($post_id, 'dtquality', ['fields' => 'names']);
        if (!is_wp_error($terms) && !empty($terms)) $quality = $terms[0];
    }
    if (!$quality) $quality = '1080p';

    // Get Release Year
    $release_date = get_post_meta($post_id, 'release_date', true) ?: get_post_meta($post_id, 'first_air_date', true);
    $year = $release_date ? date('Y', strtotime($release_date)) : '';
    if (!$year) {
        $terms = wp_get_post_terms($post_id, 'dtyear', ['fields' => 'names']);
        if (!is_wp_error($terms) && !empty($terms)) $year = $terms[0];
    }
    if (!$year) {
        $year = get_the_date('Y', $post_id);
    }
    if (!$year) $year = '';

    // Get Genres
    $genres = '';
    $terms = get_the_terms($post_id, 'genres');
    if ($terms && !is_wp_error($terms)) {
        $genre_names = wp_list_pluck($terms, 'name');
        $genre_names = array_filter($genre_names, function($name) {
            return trim(strtolower($name)) !== 'all in one';
        });
        $genres = html_entity_decode(implode(', ', $genre_names), ENT_QUOTES, 'UTF-8');
    }

    // Get Categories
    $categories = '';
    $cat_terms = get_the_terms($post_id, 'category');
    if ($cat_terms && !is_wp_error($cat_terms)) {
        $cat_names = wp_list_pluck($cat_terms, 'name');
        $categories = html_entity_decode(implode(', ', $cat_names), ENT_QUOTES, 'UTF-8');
    }

    // Get Tags
    $tags = '';
    $tag_terms = get_the_terms($post_id, 'post_tag');
    if ($tag_terms && !is_wp_error($tag_terms)) {
        $tag_names = wp_list_pluck($tag_terms, 'name');
        $tags = html_entity_decode(implode(', ', $tag_names), ENT_QUOTES, 'UTF-8');
    }

    // Get Rating
    $rating = get_post_meta($post_id, 'imdb_rating', true) ?: get_post_meta($post_id, 'vote_average', true);
    if (!$rating) {
        $rating = get_post_meta($post_id, 'imdbRating', true);
    }
    if (!$rating) $rating = '0.0';
    $rating = number_format((float)$rating, 1);

    // Get Cast (Starring Actors)
    $cast = '';
    $cast_terms = get_the_terms($post_id, 'dtcast');
    if ($cast_terms && !is_wp_error($cast_terms)) {
        $cast_names = wp_list_pluck($cast_terms, 'name');
        $cast = html_entity_decode(implode(', ', array_slice($cast_names, 0, 30)), ENT_QUOTES, 'UTF-8');
    }

    // Get Directors
    $directors = '';
    $dir_terms = get_the_terms($post_id, 'dtdirector');
    if ($dir_terms && !is_wp_error($dir_terms)) {
        $dir_names = wp_list_pluck($dir_terms, 'name');
        $directors = html_entity_decode(implode(', ', array_slice($dir_names, 0, 10)), ENT_QUOTES, 'UTF-8');
    }

    // Get custom search keywords meta values
    $bangla_title = get_post_meta($post_id, 'sp_search_bangla_title', true) ?: '';
    $banglish_title = get_post_meta($post_id, 'sp_search_banglish_title', true) ?: '';
    $alt_keywords = get_post_meta($post_id, 'sp_search_alt_keywords', true) ?: '';

    // Auto-translate English title to Bangla if empty
    if (empty($bangla_title)) {
        $translated_bn = sp_translate_en_to_bn($title);
        if (!empty($translated_bn)) {
            $bangla_title = $translated_bn;
            update_post_meta($post_id, 'sp_search_bangla_title', $bangla_title);
        }
    }

    // Auto-generate phonetic Banglish if empty but Bangla is set
    if (empty($banglish_title) && !empty($bangla_title)) {
        $banglish_title = sp_bangla_to_banglish($bangla_title);
        update_post_meta($post_id, 'sp_search_banglish_title', $banglish_title);
    }

    $auto_typos = sp_generate_typos_and_variations($title, $bangla_title, $banglish_title);

    $keywords_array = [
        $title,
        $bangla_title,
        $banglish_title,
        $alt_keywords,
        $auto_typos
    ];
    $search_keywords = strtolower(implode(' ', array_filter(array_map('trim', $keywords_array))));

    $wpdb->replace(
        $table_name,
        [
            'post_id'         => $post_id,
            'title'           => $title,
            'post_type'       => $post_type,
            'release_year'    => $year,
            'quality'         => $quality,
            'genres'          => $genres,
            'categories'      => $categories,
            'tags'            => $tags,
            'cast'            => $cast,
            'directors'       => $directors,
            'rating'          => $rating,
            'poster_url'      => $poster_url,
            'permalink'       => $permalink,
            'search_keywords' => $search_keywords
        ],
        [
            '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s'
        ]
    );

    sp_clear_search_transients();
}
add_action('save_post', 'sp_index_post_data', 10, 3);

/**
 * Automatically removes a post entry from the custom flat search index upon deletion.
 */
function sp_delete_post_from_index($post_id) {
    if (get_option('sunplex_module_search_indexing', 'yes') === 'no') {
        return;
    }
    global $wpdb;
    $table_name = $wpdb->prefix . 'sunplex_search_index';
    $wpdb->delete($table_name, ['post_id' => $post_id], ['%d']);
    sp_clear_search_transients();
}
add_action('before_delete_post', 'sp_delete_post_from_index');

/**
 * Loops through all published movies/tvshows to build the search database.
 */
function sunplex_run_bulk_indexing() {
    $posts = get_posts([
        'post_type'      => sp_get_supported_post_types(),
        'posts_per_page' => -1,
        'post_status'    => 'publish',
        'fields'         => 'ids'
    ]);

    if (!empty($posts)) {
        foreach ($posts as $post_id) {
            sp_index_post_data($post_id);
        }
    }
}

/**
 * AJAX: Get search index status (total posts vs indexed count).
 */
function sp_ajax_search_index_status() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }
    global $wpdb;
    $table_name = $wpdb->prefix . 'sunplex_search_index';
    $pts = implode("','", array_map('esc_sql', sp_get_supported_post_types()));
    $total_posts = (int) $wpdb->get_var("SELECT COUNT(*) FROM $wpdb->posts WHERE post_type IN ('$pts') AND post_status = 'publish'");
    $indexed_count = 0;
    if ($wpdb->get_var("SHOW TABLES LIKE '$table_name'") === $table_name) {
        $indexed_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table_name");
    }
    wp_send_json_success([
        'total'   => $total_posts,
        'indexed' => $indexed_count
    ]);
}
add_action('wp_ajax_sp_search_index_status', 'sp_ajax_search_index_status');

/**
 * AJAX: Batch index posts (processes 20 at a time for progress tracking).
 */
function sp_ajax_search_index_batch() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }
    $offset = (int) ($_POST['offset'] ?? 0);
    $batch_size = 20;

    global $wpdb;
    $table_name = $wpdb->prefix . 'sunplex_search_index';
    $pts = implode("','", array_map('esc_sql', sp_get_supported_post_types()));

    // Fetch published posts that are NOT in the search index table yet (Incremental indexing)
    $posts = $wpdb->get_col("
        SELECT ID FROM {$wpdb->posts}
        WHERE post_type IN ('$pts')
          AND post_status = 'publish'
          AND ID NOT IN (SELECT post_id FROM {$table_name})
        ORDER BY ID ASC
        LIMIT $batch_size
    ");

    $processed = 0;
    if (!empty($posts)) {
        foreach ($posts as $post_id) {
            sp_index_post_data($post_id);
            $processed++;
        }
    }

    $total_posts = (int) $wpdb->get_var("SELECT COUNT(*) FROM $wpdb->posts WHERE post_type IN ('$pts') AND post_status = 'publish'");
    $indexed_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table_name");
    $done = ($processed < $batch_size);
    if ($done) {
        sp_clear_search_transients();
    }
    wp_send_json_success([
        'processed'    => $processed,
        'next_offset'  => $offset + $processed,
        'total'        => $total_posts,
        'indexed'      => $indexed_count,
        'done'         => $done
    ]);
}
add_action('wp_ajax_sp_search_index_batch', 'sp_ajax_search_index_batch');

/**
 * AJAX: Clear (truncate) the search index table.
 */
function sp_ajax_search_index_clear() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }
    global $wpdb;
    $table_name = $wpdb->prefix . 'sunplex_search_index';
    $wpdb->query("TRUNCATE TABLE $table_name");
    sp_clear_search_transients();
    wp_send_json_success(['message' => 'Index cleared.']);
}
add_action('wp_ajax_sp_search_index_clear', 'sp_ajax_search_index_clear');

/**
 * Aggregate search filters to find trending years, qualities, and tags.
 */
function sp_get_trending_filter_stats() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'sunplex_search_analytics';
    
    $rows = $wpdb->get_results("SELECT filters, total_count FROM $table_name WHERE filters != '' AND filters != '[]'", ARRAY_A);
    
    $years     = [];
    $qualities = [];
    $tags      = [];
    
    foreach ($rows as $row) {
        $filters = json_decode($row['filters'], true);
        if (!$filters) {
            continue;
        }
        $count = (int) $row['total_count'];
        
        if (!empty($filters['year'])) {
            $year = trim((string)$filters['year']);
            if ($year !== '') {
                $years[$year] = ($years[$year] ?? 0) + $count;
            }
        }
        if (!empty($filters['quality'])) {
            $quality = trim((string)$filters['quality']);
            if ($quality !== '') {
                $qualities[$quality] = ($qualities[$quality] ?? 0) + $count;
            }
        }
        if (!empty($filters['tag'])) {
            $tag = trim((string)$filters['tag']);
            if ($tag !== '') {
                $tags[$tag] = ($tags[$tag] ?? 0) + $count;
            }
        }
    }
    
    arsort($years);
    arsort($qualities);
    arsort($tags);
    
    $top_years = [];
    foreach (array_slice($years, 0, 5, true) as $y => $c) {
        $top_years[] = ['label' => $y, 'count' => $c];
    }
    
    $top_qualities = [];
    foreach (array_slice($qualities, 0, 5, true) as $q => $c) {
        $top_qualities[] = ['label' => $q, 'count' => $c];
    }
    
    $top_tags = [];
    foreach (array_slice($tags, 0, 5, true) as $t => $c) {
        $top_tags[] = ['label' => $t, 'count' => $c];
    }
    
    return [
        'years'     => $top_years,
        'qualities' => $top_qualities,
        'tags'      => $top_tags,
    ];
}

function sp_ajax_search_analytics_report() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    global $wpdb;
    $table_name = $wpdb->prefix . 'sunplex_search_analytics';
    if ($wpdb->get_var("SHOW TABLES LIKE '$table_name'") !== $table_name) {
        sp_search_analytics_db_init();
    }

    $summary = [
        'total_searches'  => (int) $wpdb->get_var("SELECT COALESCE(SUM(total_count), 0) FROM $table_name"),
        'unique_searches' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table_name"),
        'no_result_total' => (int) $wpdb->get_var("SELECT COALESCE(SUM(no_result_count), 0) FROM $table_name"),
    ];

    $top_searches = $wpdb->get_results(
        "SELECT search_label, search_query, total_count, no_result_count, last_result_count, first_searched, last_searched
         FROM $table_name
         ORDER BY total_count DESC, last_searched DESC
         LIMIT 100",
        ARRAY_A
    );

    $no_results = $wpdb->get_results(
        "SELECT search_label, search_query, total_count, no_result_count, last_result_count, first_searched, last_searched
         FROM $table_name
         WHERE no_result_count > 0
         ORDER BY no_result_count DESC, total_count DESC, last_searched DESC
         LIMIT 100",
        ARRAY_A
    );

    $recent = $wpdb->get_results(
        "SELECT search_label, search_query, total_count, no_result_count, last_result_count, first_searched, last_searched
         FROM $table_name
         ORDER BY last_searched DESC
         LIMIT 100",
        ARRAY_A
    );

    $trending_filters = sp_get_trending_filter_stats();

    wp_send_json_success([
        'summary'          => $summary,
        'top'              => $top_searches ?: [],
        'no_results'       => $no_results ?: [],
        'recent'           => $recent ?: [],
        'trending_filters' => $trending_filters,
    ]);
}
add_action('wp_ajax_sp_search_analytics_report', 'sp_ajax_search_analytics_report');

/**
 * AJAX: Export Search Analytics to CSV File
 */
function sp_ajax_search_analytics_export_csv() {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }

    // Validate request security via nonce
    check_ajax_referer('sp_sliders_nonce', 'nonce');

    global $wpdb;
    $table_name = $wpdb->prefix . 'sunplex_search_analytics';

    $results = $wpdb->get_results(
        "SELECT search_label, search_query, filters, total_count, no_result_count, last_result_count, first_searched, last_searched
         FROM $table_name
         ORDER BY total_count DESC, last_searched DESC",
        ARRAY_A
    );

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sunplex_search_analytics_' . date('Y-m-d') . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');

    fputcsv($output, [
        'Search Label',
        'Keyword Query',
        'Tag Filter',
        'Year Filter',
        'Quality Filter',
        'Type Filter',
        'Total Searches',
        'Failed Searches',
        'Success Rate',
        'Last Result Count',
        'First Searched',
        'Last Searched'
    ]);

    foreach ($results as $row) {
        $filters = json_decode($row['filters'], true) ?: [];
        $total = (int) $row['total_count'];
        $failed = (int) $row['no_result_count'];
        $success_rate = $total > 0 ? round((($total - $failed) / $total) * 100, 1) . '%' : '100%';

        fputcsv($output, [
            $row['search_label'],
            $row['search_query'],
            $filters['tag'] ?? '',
            $filters['year'] ?? '',
            $filters['quality'] ?? '',
            $filters['type'] ?? '',
            $total,
            $failed,
            $success_rate,
            $row['last_result_count'],
            $row['first_searched'],
            $row['last_searched']
        ]);
    }

    fclose($output);
    exit;
}
add_action('wp_ajax_sp_search_analytics_export_csv', 'sp_ajax_search_analytics_export_csv');

function sp_ajax_search_analytics_clear() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    global $wpdb;
    $table_name = $wpdb->prefix . 'sunplex_search_analytics';
    if ($wpdb->get_var("SHOW TABLES LIKE '$table_name'") === $table_name) {
        $wpdb->query("TRUNCATE TABLE $table_name");
    }

    wp_send_json_success(['message' => 'Search analytics cleared.']);
}
add_action('wp_ajax_sp_search_analytics_clear', 'sp_ajax_search_analytics_clear');

/**
 * Custom High-Speed REST API callback for live search.
 * Maps request parameters to $_POST and runs the core search logic for maximum speed (no admin overhead).
 */
function sp_rest_live_search($request) {
    $params = $request->get_params();
    
    $_POST['q']       = $params['q'] ?? '';
    $_POST['tag']     = $params['tag'] ?? '';
    $_POST['year']    = $params['year'] ?? '';
    $_POST['quality'] = $params['quality'] ?? '';
    $_POST['type']    = $params['type'] ?? '';
    $_POST['lang']    = $params['lang'] ?? 'en';
    
    sp_ajax_live_search();
    exit;
}

// Register WP REST API search route for high-speed live search
add_action('rest_api_init', function () {
    if (get_option('sunplex_module_search_indexing', 'yes') === 'no') {
        return;
    }
    register_rest_route('sp/v1', '/search', [
        'methods'             => ['GET', 'POST'],
        'callback'            => 'sp_rest_live_search',
        'permission_callback' => '__return_true',
    ]);

    // Advanced Search: paginated filtered results for overlay
    register_rest_route('sp/v1', '/advanced-search', [
        'methods'             => ['GET', 'POST'],
        'callback'            => 'sp_rest_advanced_search',
        'permission_callback' => '__return_true',
    ]);

    // Filter Options: distinct genres/years/qualities from search index
    register_rest_route('sp/v1', '/filter-options', [
        'methods'             => 'GET',
        'callback'            => 'sp_rest_filter_options',
        'permission_callback' => '__return_true',
    ]);

    // Suggestions: autocomplete title matches from search index
    register_rest_route('sp/v1', '/suggestions', [
        'methods'             => ['GET', 'POST'],
        'callback'            => 'sp_rest_suggestions',
        'permission_callback' => '__return_true',
    ]);
});

/**
 * REST API: Returns all unique filter option values from the search index.
 * Used by the full-page advanced search overlay to populate filter dropdowns.
 */
function sp_rest_filter_options($request) {
    $cached = get_transient('sp_filter_options_cache_v2');
    if ($cached !== false) {
        return new WP_REST_Response(['success' => true, 'data' => $cached], 200);
    }

    $data = sp_get_advanced_search_filter_options_data();
    return new WP_REST_Response(['success' => true, 'data' => $data], 200);
}

/**
 * Helper to fetch a "Did you mean?" spelling suggestion based on Levenshtein distance
 */
function sp_get_did_you_mean_suggestion($query) {
    $query = trim(strtolower($query));
    if (strlen($query) < 3) {
        return '';
    }
    
    global $wpdb;
    $index_table = $wpdb->prefix . 'sunplex_search_index';
    
    $first_char = substr($query, 0, 1);
    $candidates = $wpdb->get_results($wpdb->prepare(
        "SELECT title FROM $index_table 
         WHERE title LIKE %s OR search_keywords LIKE %s 
         OR LENGTH(title) BETWEEN %d AND %d LIMIT 100",
        $first_char . '%', '%' . $first_char . '%',
        max(3, strlen($query) - 4), strlen($query) + 4
    ));
    
    if (empty($candidates)) {
        return '';
    }
    
    $best_title = '';
    $best_distance = 999;
    $query_words = array_filter(explode(' ', $query));
    
    foreach ($candidates as $c) {
        $title_lower = strtolower($c->title);
        $title_words = array_filter(explode(' ', $title_lower));
        
        $total_dist = 0;
        foreach ($query_words as $qw) {
            $min_w_dist = 999;
            foreach ($title_words as $tw) {
                if (strlen($qw) < 3 || strlen($tw) < 3) {
                    continue;
                }
                $dist = levenshtein($qw, $tw);
                if ($dist < $min_w_dist) {
                    $min_w_dist = $dist;
                }
            }
            $total_dist += ($min_w_dist === 999 ? 5 : $min_w_dist);
        }
        
        if ($total_dist < $best_distance) {
            $best_distance = $total_dist;
            $best_title = $c->title;
        }
    }
    
    $max_allowed_dist = (count($query_words) > 1) ? 2 : 1;
    if ($best_title && $best_distance <= $max_allowed_dist) {
        return $best_title;
    }
    
    return '';
}

/**
 * REST API: Returns autocomplete title suggestions from the search index.
 * Used by both the overlay search box and the main live search bar.
 */
function sp_rest_suggestions($request) {
    $raw_q = sanitize_text_field($request->get_param('q') ?? '');
    $q = sp_clean_search_query($raw_q);
    $field = sanitize_key($request->get_param('field') ?? 'title');
    
    if (strlen($q) < 2) {
        return new WP_REST_Response(['success' => true, 'data' => []], 200);
    }

    global $wpdb;
    $table = $wpdb->prefix . 'sunplex_search_index';
    $like = '%' . $wpdb->esc_like($q) . '%';

    if ($field === 'year') {
        $years = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT release_year FROM $table WHERE release_year LIKE %s AND release_year != '' ORDER BY release_year DESC LIMIT 8",
            $like
        ));

        return new WP_REST_Response(['success' => true, 'data' => array_map(function($year) {
            return ['title' => $year, 'value' => $year, 'type' => 'year'];
        }, $years)], 200);
    }

    if ($field === 'genre') {
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT genres FROM $table WHERE genres LIKE %s AND genres != '' LIMIT 80",
            $like
        ));
        $genres = [];
        foreach ($rows as $row) {
            foreach (array_map('trim', explode(',', $row)) as $genre) {
                if ($genre !== '' && stripos($genre, $q) !== false) {
                    $genres[strtolower($genre)] = ucwords(strtolower($genre));
                }
            }
        }
        asort($genres);
        $genres = array_slice(array_values($genres), 0, 8);

        return new WP_REST_Response(['success' => true, 'data' => array_map(function($genre) {
            return ['title' => $genre, 'value' => $genre, 'type' => 'genre'];
        }, $genres)], 200);
    }

    if ($field === 'cast') {
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT cast FROM $table WHERE cast LIKE %s AND cast != '' LIMIT 80",
            $like
        ));
        $casts = [];
        foreach ($rows as $row) {
            foreach (array_map('trim', explode(',', $row)) as $actor) {
                if ($actor !== '' && stripos($actor, $q) !== false) {
                    $casts[strtolower($actor)] = ucwords(strtolower($actor));
                }
            }
        }
        asort($casts);
        $casts = array_slice(array_values($casts), 0, 8);

        return new WP_REST_Response(['success' => true, 'data' => array_map(function($actor) {
            return ['title' => $actor, 'value' => $actor, 'type' => 'cast'];
        }, $casts)], 200);
    }

    // Advanced SQL Relevance Scoring (Starts-With & Exact Match Top Priority)
    $exact_q       = $q;
    $starts_q      = $wpdb->esc_like($q) . '%';
    $starts_word_q = '% ' . $wpdb->esc_like($q) . '%';
    $like_full     = '%' . $wpdb->esc_like($q) . '%';

    $relevance_sql = "(CASE 
        WHEN title = %s THEN 1000 
        WHEN title LIKE %s THEN 500 
        WHEN title LIKE %s THEN 300 
        WHEN title LIKE %s THEN 100 
        ELSE 0 
    END + CASE WHEN search_keywords LIKE %s THEN 50 ELSE 0 END)";

    $relevance_bind = [$exact_q, $starts_q, $starts_word_q, $like_full, $like_full];
    $where_sql      = "(title LIKE %s OR search_keywords LIKE %s)";
    $where_bind     = [$like_full, $like_full];

    $sql = "SELECT DISTINCT title, post_id, poster_url, release_year, post_type, ($relevance_sql) AS relevance_score 
            FROM $table 
            WHERE ($where_sql) 
            ORDER BY relevance_score DESC, CHAR_LENGTH(title) ASC, title ASC LIMIT 8";
            
    $bind = array_merge($relevance_bind, $where_bind);
    $results = $wpdb->get_results($wpdb->prepare($sql, ...$bind), ARRAY_A);

    $suggestions = [];
    foreach ($results as $r) {
        $suggestions[] = [
            'title'     => html_entity_decode($r['title'], ENT_QUOTES, 'UTF-8'),
            'id'        => $r['post_id'],
            'poster'    => $r['poster_url'],
            'year'      => $r['release_year'],
            'type'      => $r['post_type'],
            'permalink' => get_permalink($r['post_id']),
        ];
    }

    // Include spelling suggestion if empty
    $did_you_mean = '';
    if (empty($suggestions) && !empty($q)) {
        $did_you_mean = sp_get_did_you_mean_suggestion($q);
    }

    return new WP_REST_Response([
        'success'      => true,
        'data'         => $suggestions,
        'did_you_mean' => $did_you_mean
    ], 200);
}

/**
 * REST API: Paginated advanced search with full filter support.
 * Powers the full-page overlay poster grid with real database pagination.
 */
function sp_rest_advanced_search($request) {
    $params = $request->get_params();
    $raw_q   = sanitize_text_field($params['q'] ?? '');
    $q       = sp_clean_search_query($raw_q);
    $genre   = sanitize_text_field($params['genre'] ?? '');
    $year    = sanitize_text_field($params['year'] ?? '');
    $quality = sanitize_text_field($params['quality'] ?? '');
    $type    = sanitize_text_field($params['type'] ?? '');
    $rating  = sanitize_text_field($params['rating'] ?? '');
    $lang_filter = sanitize_text_field($params['lang'] ?? '');
    $cast_filter = sanitize_text_field($params['cast'] ?? '');
    $order   = sanitize_text_field($params['order'] ?? 'latest');
    $page    = max(1, intval($params['page'] ?? 1));
    $per_page = min(60, max(1, intval($params['per_page'] ?? 24)));

    $is_empty_query = empty(trim($q)) &&
                      empty($genre) &&
                      empty($year) &&
                      empty($quality) &&
                      empty($type) &&
                      empty($rating) &&
                      empty($lang_filter) &&
                      empty($cast_filter);

    if ($is_empty_query) {
        return new WP_REST_Response([
            'success' => true,
            'data'    => [
                'results'  => [],
                'total'    => 0,
                'pages'    => 1,
                'page'     => 1,
                'is_empty' => true,
            ]
        ], 200);
    }

    // High-performance REST transient cache
    $cache_ver = (int) get_option('sp_search_cache_version', 1);
    $cache_key = 'sp_rest_s_' . $cache_ver . '_' . md5(json_encode($params));
    $cached = get_transient($cache_key);
    if ($cached !== false && is_array($cached)) {
        return new WP_REST_Response([
            'success' => true,
            'data'    => $cached
        ], 200);
    }

    global $wpdb;
    $table = $wpdb->prefix . 'sunplex_search_index';

    $where = [];
    $bind  = [];
    $relevance_select = "1 AS relevance_score";
    $relevance_bind = [];

    // Keyword search with SQL relevance scoring
    if (strlen($q) >= 2) {
        $words = array_filter(explode(' ', $q));
        $select_clauses = [];
        
        $like_full = '%' . $wpdb->esc_like($q) . '%';
        $select_clauses[] = "(CASE WHEN title LIKE %s THEN 10 ELSE 0 END + CASE WHEN search_keywords LIKE %s THEN 5 ELSE 0 END)";
        $relevance_bind[] = $like_full;
        $relevance_bind[] = $like_full;
        
        $keyword_where = [];
        foreach ($words as $word) {
            $like_word = '%' . $wpdb->esc_like($word) . '%';
            $select_clauses[] = "(CASE WHEN title LIKE %s THEN 3 ELSE 0 END + CASE WHEN search_keywords LIKE %s THEN 2 ELSE 0 END)";
            $relevance_bind[] = $like_word;
            $relevance_bind[] = $like_word;
            
            $keyword_where[] = "(title LIKE %s OR search_keywords LIKE %s OR cast LIKE %s OR directors LIKE %s OR genres LIKE %s OR tags LIKE %s)";
            $bind[] = $like_word;
            $bind[] = $like_word;
            $bind[] = $like_word;
            $bind[] = $like_word;
            $bind[] = $like_word;
            $bind[] = $like_word;
        }
        
        $relevance_select = implode(' + ', $select_clauses) . " AS relevance_score";
        $where[] = '(' . implode(' OR ', $keyword_where) . ')';
    }

    // Genre filter
    if (!empty($genre)) {
        $where[] = "genres LIKE %s";
        $bind[] = '%' . $wpdb->esc_like($genre) . '%';
    }

    // Year filter
    if (!empty($year)) {
        $where[] = "release_year = %s";
        $bind[] = $year;
    }

    // Quality filter
    if (!empty($quality)) {
        $where[] = "quality LIKE %s";
        $bind[] = '%' . $wpdb->esc_like($quality) . '%';
    }

    // Type filter
    if (!empty($type)) {
        $where[] = "post_type = %s";
        $bind[] = $type;
    }

    // Rating filter (e.g. "7+" means rating >= 7)
    if (!empty($rating)) {
        $min_rating = floatval(str_replace('+', '', $rating));
        $where[] = "CAST(rating AS DECIMAL(3,1)) >= %f";
        $bind[] = $min_rating;
    }

    // Language filter
    if (!empty($lang_filter)) {
        $where[] = "genres LIKE %s";
        $bind[] = '%' . $wpdb->esc_like($lang_filter) . '%';
    }

    // Cast filter
    if (!empty($cast_filter)) {
        $where[] = "cast LIKE %s";
        $bind[] = '%' . $wpdb->esc_like($cast_filter) . '%';
    }

    $where_sql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    // ORDER BY clause (order by relevance score if search query is active)
    if (strlen($q) >= 2 && $order === 'latest') {
        $order_sql = 'ORDER BY relevance_score DESC, release_year DESC, title ASC';
    } else {
        switch ($order) {
            case 'oldest':    $order_sql = 'ORDER BY release_year ASC, title ASC'; break;
            case 'rating':    $order_sql = 'ORDER BY CAST(rating AS DECIMAL(3,1)) DESC, title ASC'; break;
            case 'title_asc': $order_sql = 'ORDER BY title ASC'; break;
            case 'title_desc':$order_sql = 'ORDER BY title DESC'; break;
            default:          $order_sql = 'ORDER BY release_year DESC, title ASC'; break;
        }
    }

    // Count total
    if (!empty($bind)) {
        $count_sql = $wpdb->prepare("SELECT COUNT(*) FROM $table $where_sql", ...$bind);
    } else {
        $count_sql = "SELECT COUNT(*) FROM $table $where_sql";
    }
    $total = (int) $wpdb->get_var($count_sql);
    $pages = max(1, ceil($total / $per_page));
    $offset = ($page - 1) * $per_page;

    // Fetch page
    if (strlen($q) >= 2) {
        $data_sql = $wpdb->prepare(
            "SELECT *, $relevance_select FROM $table $where_sql $order_sql LIMIT %d OFFSET %d",
            ...[...$relevance_bind, ...$bind, $per_page, $offset]
        );
    } else {
        if (!empty($bind)) {
            $data_sql = $wpdb->prepare(
                "SELECT *, 1 AS relevance_score FROM $table $where_sql $order_sql LIMIT %d OFFSET %d",
                ...[...$bind, $per_page, $offset]
            );
        } else {
            $data_sql = $wpdb->prepare(
                "SELECT *, 1 AS relevance_score FROM $table $order_sql LIMIT %d OFFSET %d",
                $per_page, $offset
            );
        }
    }
    $rows = $wpdb->get_results($data_sql, ARRAY_A);

    $results = [];
    foreach ($rows as $r) {
        $release_date = get_post_meta($r['post_id'], 'release_date', true) ?: get_post_meta($r['post_id'], 'first_air_date', true);
        $full_date = $release_date ? date('M j, Y', strtotime($release_date)) : '';

        $results[] = [
            'id'        => $r['post_id'],
            'post_id'   => $r['post_id'],
            'title'     => $r['title'],
            'poster'    => $r['poster_url'],
            'poster_url' => $r['poster_url'],
            'permalink' => $r['permalink'],
            'year'      => $r['release_year'],
            'release_year' => $r['release_year'],
            'date'      => $full_date ?: $r['release_year'],
            'quality'   => $r['quality'],
            'rating'    => $r['rating'],
            'type'      => $r['post_type'],
            'post_type' => $r['post_type'],
            'genres'    => $r['genres'],
        ];
    }

    // Include spelling suggestion if empty
    $did_you_mean = '';
    if ($total === 0 && !empty($q)) {
        $did_you_mean = sp_get_did_you_mean_suggestion($q);
    }

    $response_data = [
        'results'      => $results,
        'total'        => $total,
        'pages'        => $pages,
        'page'         => $page,
        'did_you_mean' => $did_you_mean,
    ];
    if (isset($cache_key)) {
        set_transient($cache_key, $response_data, 4 * HOUR_IN_SECONDS);
    }

    return new WP_REST_Response([
        'success' => true,
        'data'    => $response_data
    ], 200);
}

/**
 * AJAX: Retrieve trending search tags from database analytics
 */
function sp_ajax_get_trending_searches() {
    global $wpdb;
    $pts = implode("','", array_map('esc_sql', sp_get_supported_post_types()));
    
    /* 1. Try to fetch most viewed movies/series published in the last 7 days */
    $results = $wpdb->get_col("
        SELECT p.post_title 
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
        WHERE p.post_type IN ('$pts') 
          AND p.post_status = 'publish' 
          AND pm.meta_key = 'dt_views_count'
          AND p.post_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        ORDER BY CAST(pm.meta_value AS UNSIGNED) DESC, p.post_date DESC
        LIMIT 8
    ");

    /* 2. Fallback to last 30 days if we have fewer than 8 */
    if (count($results) < 8) {
        $needed = 8 - count($results);
        $exclude_titles = !empty($results) ? $results : [''];
        $placeholders = implode(',', array_fill(0, count($exclude_titles), '%s'));
        
        $views_30_days = $wpdb->get_col($wpdb->prepare("
            SELECT p.post_title 
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type IN ('$pts') 
              AND p.post_status = 'publish' 
              AND pm.meta_key = 'dt_views_count'
              AND p.post_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
              AND p.post_title NOT IN ($placeholders)
            ORDER BY CAST(pm.meta_value AS UNSIGNED) DESC, p.post_date DESC
            LIMIT %d
        ", array_merge($exclude_titles, [$needed])));
        
        $results = array_merge($results, $views_30_days);
    }

    /* 3. Fallback to overall most viewed if we still have fewer than 8 */
    if (count($results) < 8) {
        $needed = 8 - count($results);
        $exclude_titles = !empty($results) ? $results : [''];
        $placeholders = implode(',', array_fill(0, count($exclude_titles), '%s'));
        
        $views_overall = $wpdb->get_col($wpdb->prepare("
            SELECT p.post_title 
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type IN ('$pts') 
              AND p.post_status = 'publish' 
              AND pm.meta_key = 'dt_views_count'
              AND p.post_title NOT IN ($placeholders)
            ORDER BY CAST(pm.meta_value AS UNSIGNED) DESC, p.post_date DESC
            LIMIT %d
        ", array_merge($exclude_titles, [$needed])));
        
        $results = array_merge($results, $views_overall);
    }

    /* 4. Fallback to recently uploaded if still fewer than 8 */
    if (count($results) < 8) {
        $needed = 8 - count($results);
        $exclude_titles = !empty($results) ? $results : [''];
        $placeholders = implode(',', array_fill(0, count($exclude_titles), '%s'));
        
        $recent = $wpdb->get_col($wpdb->prepare("
            SELECT post_title 
            FROM {$wpdb->posts}
            WHERE post_type IN ('$pts') 
              AND post_status = 'publish'
              AND post_title NOT IN ($placeholders)
            ORDER BY post_date DESC
            LIMIT %d
        ", array_merge($exclude_titles, [$needed])));
        
        $results = array_merge($results, $recent);
    }
    
    /* Clean and decode titles */
    $trending = array_map(function($title) {
        return html_entity_decode($title, ENT_QUOTES, 'UTF-8');
    }, $results);
    
    wp_send_json_success(array_values(array_filter(array_unique($trending))) ?: []);
}
add_action('wp_ajax_sp_get_trending_searches', 'sp_ajax_get_trending_searches');
add_action('wp_ajax_nopriv_sp_get_trending_searches', 'sp_ajax_get_trending_searches');

/**
 * Helper to expand a search query using configured global synonyms.
 */
function sp_expand_query_synonyms($query) {
    if (empty($query)) {
        return [];
    }
    $synonyms_opt = get_option('sunplex_search_synonyms', '');
    $query_clean = strtolower(trim($query));
    $queries = [$query_clean];
    
    if (!empty($synonyms_opt)) {
        $lines = explode("\n", str_replace("\r", "", $synonyms_opt));
        foreach ($lines as $line) {
            $parts = explode('=', $line, 2);
            if (count($parts) === 2) {
                $key = strtolower(trim($parts[0]));
                if (empty($key)) continue;
                
                if ($query_clean === $key || preg_match('/\b' . preg_quote($key, '/') . '\b/i', $query_clean)) {
                    $syn_vals = explode(',', $parts[1]);
                    foreach ($syn_vals as $syn) {
                        $syn = strtolower(trim($syn));
                        if (!empty($syn)) {
                            $expanded = preg_replace('/\b' . preg_quote($key, '/') . '\b/i', $syn, $query_clean);
                            $queries[] = $expanded;
                        }
                    }
                }
            }
        }
    }
    return array_values(array_unique($queries));
}

/**
 * High-Speed Grouped AJAX Query Engine with fuzzy spelling correction logic.
 */
function sp_ajax_live_search() {
    ob_start(); // Capture output to filter out any PHP warnings/notices
    $query = sanitize_text_field($_POST['q'] ?? '');
    $lang = sanitize_text_field($_POST['lang'] ?? 'en');

    $tag_filter = sanitize_text_field($_POST['tag'] ?? '');
    $year_filter = sanitize_text_field($_POST['year'] ?? '');
    $quality_filter = sanitize_text_field($_POST['quality'] ?? '');
    $type_filter = sanitize_text_field($_POST['type'] ?? '');

    $has_filters = !empty($tag_filter) || !empty($year_filter) || !empty($quality_filter) || !empty($type_filter);

    if (strlen($query) < 2 && !$has_filters) {
        if (ob_get_length()) ob_end_clean();
        wp_send_json_success([
            'corrected' => '',
            'results'   => [
                'quick_links' => [],
                'movies'  => [],
                'tvshows' => [],
                'games'   => [],
                'softwares' => [],
                'tutorials' => [],
                'people'  => []
            ]
        ]);
    }

    // High-speed transient-based response caching with dynamic version invalidation
    $cache_ver = (int) get_option('sp_search_cache_version', 1);
    $cache_key = 'sp_s_v' . $cache_ver . '_' . md5($query . '_' . $lang . '_' . $tag_filter . '_' . $year_filter . '_' . $quality_filter . '_' . $type_filter);
    $cached_response = get_transient($cache_key);
    if ($cached_response !== false) {
        if (ob_get_length()) ob_end_clean();
        wp_send_json_success($cached_response);
    }

    global $wpdb;
    $table_name = $wpdb->prefix . 'sunplex_search_index';

    // 1. Query the Flat Search Table directly
    $where_clauses = [];
    $params = [];

    // Keyword matching clauses with synonym expansion support
    $expanded_queries = sp_expand_query_synonyms($query);
    $keyword_clauses = [];
    foreach ($expanded_queries as $eq) {
        $words = array_filter(explode(' ', $eq));
        if (!empty($words)) {
            $sub_clauses = [];
            foreach ($words as $word) {
                $like_word = '%' . $wpdb->esc_like($word) . '%';
                $sub_clauses[] = "(title LIKE %s OR search_keywords LIKE %s OR cast LIKE %s OR directors LIKE %s OR genres LIKE %s OR categories LIKE %s OR tags LIKE %s OR post_type LIKE %s OR release_year LIKE %s OR rating LIKE %s)";
                $params[] = $like_word;
                $params[] = $like_word;
                $params[] = $like_word;
                $params[] = $like_word;
                $params[] = $like_word;
                $params[] = $like_word;
                $params[] = $like_word;
                $params[] = $like_word;
                $params[] = $like_word;
                $params[] = $like_word;
            }
            $keyword_clauses[] = '(' . implode(' AND ', $sub_clauses) . ')';
        }
    }
    if (!empty($keyword_clauses)) {
        $where_clauses[] = '(' . implode(' OR ', $keyword_clauses) . ')';
    }

    // Dynamic Filter Clauses!
    if (!empty($tag_filter)) {
        $tag_like = '%' . $wpdb->esc_like($tag_filter) . '%';
        $where_clauses[] = "(tags LIKE %s OR genres LIKE %s OR categories LIKE %s)";
        $params[] = $tag_like;
        $params[] = $tag_like;
        $params[] = $tag_like;
    }
    if (!empty($year_filter)) {
        $where_clauses[] = "release_year = %s";
        $params[] = $year_filter;
    }
    if (!empty($quality_filter)) {
        $where_clauses[] = "quality LIKE %s";
        $params[] = '%' . $wpdb->esc_like($quality_filter) . '%';
    }
    if (!empty($type_filter)) {
        $where_clauses[] = "post_type = %s";
        $params[] = $type_filter;
    }

    $where_sql = !empty($where_clauses) ? 'WHERE ' . implode(' AND ', $where_clauses) : '';

    if (!empty($where_clauses)) {
        $sql = $wpdb->prepare(
            "SELECT * FROM $table_name $where_sql LIMIT 100",
            ...$params
        );
        $direct_results = $wpdb->get_results($sql, ARRAY_A);
    } else {
        $direct_results = [];
    }











    $corrected_title = '';

    // 2. Fuzzy spelling correction (Did You Mean logic)
    // If we have under 3 direct hits, scan database titles using Levenshtein distance
    if (!$has_filters && strlen($query) >= 3 && count($direct_results) < 3) {
        $all_titles = get_transient('sp_fuzzy_all_titles');
        if ($all_titles === false) {
            $all_titles = $wpdb->get_results("SELECT post_id, title FROM $table_name", ARRAY_A);
            set_transient('sp_fuzzy_all_titles', $all_titles, 12 * HOUR_IN_SECONDS);
        }

        $best_distance = 999;
        $best_match = '';
        $query_len = strlen($query);

        // Define dynamic strict threshold based on query length to avoid false matches
        $threshold = 3;
        if ($query_len <= 4) {
            $threshold = 1;
        } elseif ($query_len <= 6) {
            $threshold = 2;
        }

        foreach ($all_titles as $row) {
            $candidate = $row['title'];
            $decoded_candidate = html_entity_decode($candidate, ENT_QUOTES, 'UTF-8');
            
            // 1. Direct full-title Levenshtein check
            $full_dist = levenshtein(strtolower($query), strtolower($decoded_candidate));
            if ($full_dist < $best_distance && $full_dist <= $threshold) {
                $best_distance = $full_dist;
                $best_match = $candidate;
            }

            // 2. Word-by-word Levenshtein check (essential for titles with subtitles or multiple words)
            // Replace non-alphanumeric characters (like colons, hyphens) with space
            $clean_candidate = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $decoded_candidate);
            $words = array_filter(explode(' ', strtolower($clean_candidate)));
            
            foreach ($words as $word) {
                if (strlen($word) < 3) continue;

                $dist = levenshtein(strtolower($query), $word);
                if ($dist < $best_distance && $dist <= $threshold) {
                    $best_distance = $dist;
                    $best_match = $candidate;
                }
            }
        }

        // If a high-similarity match was found, fetch its full indexed row
        if (!empty($best_match) && strtolower($best_match) !== strtolower($query)) {
            $corrected_title = $best_match;
            $sql = $wpdb->prepare("SELECT * FROM $table_name WHERE title = %s", $best_match);
            $fuzzy_results = $wpdb->get_results($sql, ARRAY_A);
            
            // Merge direct and fuzzy results safely
            $direct_results = array_merge($direct_results, $fuzzy_results);
            $seen_ids = [];
            $deduped = [];
            foreach ($direct_results as $r) {
                if (!in_array($r['post_id'], $seen_ids)) {
                    $seen_ids[] = $r['post_id'];
                    $deduped[] = $r;
                }
            }
            $direct_results = $deduped;
        }
    }

    // 2.5 Sort results by Relevance Score (Best Match Top Priority)
    if (!empty($query) && !empty($direct_results)) {
        $q_clean = strtolower(trim($query));
        
        foreach ($direct_results as &$r) {
            $t_clean = strtolower(trim($r['title']));
            $score = 0;

            if ($t_clean === $q_clean) {
                $score += 1000; // Exact title match gets highest priority!
            } elseif (strpos($t_clean, $q_clean) === 0) {
                $score += 600; // Title starts with search query
            } elseif (preg_match('/\b' . preg_quote($q_clean, '/') . '\b/i', $t_clean)) {
                $score += 400; // Exact word match in title
            } elseif (strpos($t_clean, $q_clean) !== false) {
                $score += 250; // Partial title match
            }

            // Word-by-word title match score
            $q_words = array_filter(explode(' ', $q_clean));
            $matched_words = 0;
            foreach ($q_words as $qw) {
                if (strlen($qw) >= 2 && strpos($t_clean, $qw) !== false) {
                    $matched_words++;
                }
            }
            if (!empty($q_words) && $matched_words === count($q_words)) {
                $score += 150;
            }

            // Metadata match scores
            if (stripos($r['search_keywords'], $q_clean) !== false) $score += 50;
            if (stripos($r['cast'], $q_clean) !== false) $score += 30;
            if (stripos($r['directors'], $q_clean) !== false) $score += 30;

            // Tie-breaker: Newer release year gets minor boost
            $yr = intval($r['release_year']);
            if ($yr > 1900) {
                $score += ($yr / 2000);
            }

            $r['_relevance_score'] = $score;
        }
        unset($r);

        usort($direct_results, function($a, $b) {
            return ($b['_relevance_score'] <=> $a['_relevance_score']);
        });
    }

    // 3. Format results into structured grouped JSON categories
    $movies = [];
    $tvshows = [];
    $games = [];
    $softwares = [];
    $tutorials = [];
    $people = [];

    foreach ($direct_results as $r) {
        $tag_text = trim((string) $r['tags']);
        if ($tag_text === '') {
            $tag_text = sp_get_post_term_names_for_index((int) $r['post_id'], 'post_tag', 8);
        }
        $tag_links = sp_get_index_term_links($tag_text, 'post_tag', 5);
        $quality_url = sp_get_term_archive_url('dtquality', $r['quality']);
        $year_url = sp_get_term_archive_url('dtyear', $r['release_year']);
        $poster_url = sp_get_fresh_poster_url((int) $r['post_id'], $r['poster_url']);
        $rating = sp_get_fresh_rating((int) $r['post_id'], $r['rating']);

        $item = [
            'id'        => $r['post_id'],
            'title'     => html_entity_decode($r['title'], ENT_QUOTES, 'UTF-8'),
            'permalink' => $r['permalink'],
            'poster'    => $poster_url,
            'year'      => $r['release_year'],
            'year_url'  => $year_url,
            'quality'   => $r['quality'],
            'quality_url' => $quality_url,
            'rating'    => $rating,
            'genres'    => $r['genres'],
            'tag_links' => $tag_links,
            'cast'      => $r['cast'],
            'directors' => $r['directors'],
            'type'      => $r['post_type'],
            'type_url'  => home_url('/' . $r['post_type'] . '/')
        ];

        // Safely initialize $is_cast_match and $is_dir_match to false
        $is_cast_match = false;
        $is_dir_match = false;

        if ($is_cast_match || $is_dir_match) {
            $matched_name = '';
            if ($is_cast_match) {
                $actors = explode(',', $r['cast']);
                foreach ($actors as $actor) {
                    if (stripos(trim($actor), $query) !== false) {
                        $matched_name = trim($actor);
                        break;
                    }
                }
                $item['match_type'] = 'cast';
                $item['matched_name'] = $matched_name;
                
                $term = get_term_by('name', $matched_name, 'dtcast');
                $link = ($term && !is_wp_error($term)) ? get_term_link($term) : '';
                $item['matched_url'] = ($link && !is_wp_error($link)) ? $link : home_url('/cast/' . sanitize_title($matched_name) . '/');
            } else {
                $dirs = explode(',', $r['directors']);
                foreach ($dirs as $dir) {
                    if (stripos(trim($dir), $query) !== false) {
                        $matched_name = trim($dir);
                        break;
                    }
                }
                $item['match_type'] = 'director';
                $item['matched_name'] = $matched_name;
                
                $term = get_term_by('name', $matched_name, 'dtdirector');
                $link = ($term && !is_wp_error($term)) ? get_term_link($term) : '';
                $item['matched_url'] = ($link && !is_wp_error($link)) ? $link : home_url('/director/' . sanitize_title($matched_name) . '/');
            }
            $people[] = $item;
        } else {
            $post_type = $r['post_type'];
            if ($post_type === 'movies') {
                $movies[] = $item;
            } elseif ($post_type === 'tvshows') {
                $tvshows[] = $item;
            } elseif ($post_type === 'games') {
                $games[] = $item;
            } elseif ($post_type === 'softwares') {
                $softwares[] = $item;
            } elseif ($post_type === 'tutorials') {
                $tutorials[] = $item;
            } else {
                $tvshows[] = $item;
            }
        }
    }

    // Smart Taxonomy Term Search (Genres, Categories, Tags, Years, Qualities)
    $quick_links = [];
    $term_query = preg_replace('/\b(movies|movie|tvshows|tvshow|series|shows|show)\b/i', '', $query);
    $term_query = trim($term_query);
    if (empty($term_query)) {
        $term_query = $query;
    }

    // Fetch terms directly without transient caching to ensure instant, real-time results
    $terms = get_terms([
        'taxonomy'   => ['genres', 'dtyear', 'dtquality'],
        'name__like' => $term_query,
        'number'     => 8,
        'hide_empty' => true
    ]);

    if (!is_wp_error($terms) && !empty($terms)) {
        foreach ($terms as $term) {
            $link = get_term_link($term);
            if (is_wp_error($link)) continue;
            $link = sp_normalize_generated_url($link);
            
            $name = $term->name;
            $name = html_entity_decode($name, ENT_QUOTES, 'UTF-8');
            
            $tax_label = '';
            if ($term->taxonomy === 'genres') {
                $tax_label = $lang === 'bn' ? 'জেনার' : 'Genre';
            } elseif ($term->taxonomy === 'dtyear') {
                $tax_label = 'Year';
            } elseif ($term->taxonomy === 'dtquality') {
                $tax_label = 'Quality';
            }

            $letter = strtoupper(substr($name, 0, 1));
            $colors = ['#fb4c01', '#408bea', '#10b981', '#ef4444', '#8b5cf6', '#ec4899'];
            $color = $colors[abs(crc32($name)) % count($colors)];
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 150">'
                 . '<defs><linearGradient id="g" x1="0%" y1="0%" x2="100%" y2="100%">'
                 . '<stop offset="0%" stop-color="' . esc_attr($color) . '" stop-opacity="0.8"/>'
                 . '<stop offset="100%" stop-color="#0c1122" stop-opacity="0.95"/>'
                 . '</linearGradient></defs>'
                 . '<rect width="100" height="150" rx="8" fill="url(#g)"/>'
                 . '<text x="50" y="85" font-family="sans-serif" font-size="36" font-weight="bold" fill="%23ffffff" text-anchor="middle">' . esc_html($letter) . '</text>'
                 . '</svg>';
            $poster_svg = 'data:image/svg+xml;utf8,' . rawurlencode($svg);

            $quick_links[] = [
                'id'         => 'term-' . $term->term_id,
                'title'      => $name,
                'permalink'  => $link,
                'poster'     => $poster_svg,
                'year'       => '',
                'quality'    => $tax_label,
                'rating'     => '0.0',
                'genres'     => $term->taxonomy === 'genres' ? ($lang === 'bn' ? 'জেনার আর্কাইভ লিঙ্ক' : 'Genre Archive Link') : ($lang === 'bn' ? 'ক্যাটাগরি আর্কাইভ লিঙ্ক' : 'Category Archive Link'),
                'genres'     => $tax_label . ' Archive Link',
                'type'       => 'category'
            ];
        }
    }

    $response_data = [
        'corrected' => $corrected_title,
        'results'   => [
            'quick_links' => $quick_links,
            'movies'      => array_slice($movies, 0, 30),
            'tvshows'     => array_slice($tvshows, 0, 30),
            'games'       => array_slice($games, 0, 30),
            'softwares'   => array_slice($softwares, 0, 30),
            'tutorials'   => array_slice($tutorials, 0, 30),
            'people'      => array_slice($people, 0, 6)
        ]
    ];

    $result_count = count($quick_links) + count($movies) + count($tvshows) + count($games) + count($softwares) + count($tutorials) + count($people);
    sp_record_search_analytics($query, $tag_filter, $year_filter, $quality_filter, $type_filter, $result_count);

    // Cache the fully formatted response for 12 hours for instant subsequent retrieval
    if (isset($cache_key)) {
        set_transient($cache_key, $response_data, 12 * HOUR_IN_SECONDS);
    }

    if (ob_get_length()) ob_end_clean();
    wp_send_json_success($response_data);
}
add_action('wp_ajax_sp_live_search', 'sp_ajax_live_search');
add_action('wp_ajax_nopriv_sp_live_search', 'sp_ajax_live_search');

/**
 * Automatically invalidates all live search transient caches when content changes.
 */
function sp_clear_search_cache() {
    $ver = (int) get_option('sp_search_cache_version', 1);
    update_option('sp_search_cache_version', $ver + 1);
}
add_action('save_post', 'sp_clear_search_cache');
add_action('delete_post', 'sp_clear_search_cache');
add_action('clean_term_cache', 'sp_clear_search_cache');

function sp_get_advanced_search_url() {
    if (is_page() || is_single()) {
        global $post;
        if (isset($post->post_content) && has_shortcode($post->post_content, 'sunplex_advanced_search')) {
            return get_permalink($post);
        }
    }

    $cached_url = wp_cache_get('sp_adv_search_url');
    if ($cached_url !== false) {
        return $cached_url;
    }

    $pages = get_pages();
    foreach ($pages as $p) {
        if (has_shortcode($p->post_content, 'sunplex_advanced_search')) {
            $url = get_permalink($p);
            wp_cache_set('sp_adv_search_url', $url);
            return $url;
        }
    }

    if (get_option('permalink_structure')) {
        return home_url('/advanced-search/');
    } else {
        return add_query_arg('sp_advanced_search', '1', home_url('/'));
    }
}

/**
 * Helper: Identify language-related terms within the genres taxonomy.
 */
function sp_is_language_genre_term($term_name) {
    $lower = strtolower($term_name);
    
    // Explicit exclusions for non-language terms
    $exclusions = [
        'action movies', 'comedy movies', 'horror movies', 'animation movies', 'south indian movies',
        'action tv series', 'comedy tv series', 'drama tv series', 'tv series'
    ];
    if (in_array($lower, $exclusions)) {
        return false;
    }

    // Direct match check for terms ending with movies/tv series
    if (strpos($lower, 'movies') !== false || strpos($lower, 'tv series') !== false) {
        return true;
    }

    // Direct match check for terms containing dubbed or dual audio
    if (strpos($lower, 'dubbed') !== false || strpos($lower, 'dual audio') !== false) {
        return true;
    }

    // Specific known language names (for fallback / precision)
    $known_languages = [
        'hindi', 'english', 'bengali', 'bangla', 'tamil', 'telugu', 'malayalam', 'kannada', 
        'marathi', 'gujarati', 'korean', 'japanese', 'chinese', 'spanish', 'french', 'german', 'bilingual'
    ];
    foreach ($known_languages as $lang) {
        if ($lower === $lang || strpos($lower, $lang) !== false) {
            return true;
        }
    }

    return false;
}

function sp_get_advanced_search_filter_options_data() {
    // Cache key v3 — forces fresh rebuild after cast logic fix
    $cached = get_transient('sp_filter_options_cache_v3');
    if ($cached !== false && is_array($cached) && isset($cached['languages']) && isset($cached['casts'])) {
        return $cached;
    }

    global $wpdb;
    $table = $wpdb->prefix . 'sunplex_search_index';

    // Genres — split comma-separated values from index table
    $raw_genres = $wpdb->get_col("SELECT DISTINCT genres FROM $table WHERE genres != ''");
    $genre_set = [];
    foreach ($raw_genres as $row) {
        $parts = array_map('trim', explode(',', $row));
        foreach ($parts as $g) {
            if ($g !== '' && !sp_is_language_genre_term($g)) {
                $genre_set[strtolower($g)] = ucwords(strtolower($g));
            }
        }
    }
    sort($genre_set);

    // Languages — from genres taxonomy (language terms only)
    $raw_languages = get_terms([
        'taxonomy'   => 'genres',
        'hide_empty' => true,
    ]);
    $languages = [];
    if (!is_wp_error($raw_languages) && !empty($raw_languages)) {
        foreach ($raw_languages as $term) {
            if (sp_is_language_genre_term($term->name)) {
                $languages[] = $term->name;
            }
        }
        $languages = array_unique($languages);
        sort($languages);
    }

    // Cast — read directly from search index table so only actors
    // who actually have content indexed will appear (no stale taxonomy ghosts).
    $raw_cast_rows = $wpdb->get_col("SELECT DISTINCT `cast` FROM $table WHERE `cast` != '' AND `cast` IS NOT NULL");
    $cast_set = [];
    foreach ($raw_cast_rows as $row) {
        $parts = array_map('trim', explode(',', $row));
        foreach ($parts as $c) {
            if ($c !== '') {
                $cast_set[$c] = $c;
            }
        }
    }
    $casts = array_values($cast_set);
    sort($casts);

    $data = [
        'genres'    => array_values($genre_set),
        'years'     => $wpdb->get_col("SELECT DISTINCT release_year FROM $table WHERE release_year != '' AND release_year IS NOT NULL ORDER BY release_year DESC"),
        'qualities' => $wpdb->get_col("SELECT DISTINCT quality FROM $table WHERE quality != '' AND quality IS NOT NULL ORDER BY quality ASC"),
        'ratings'   => ['9+', '8+', '7+', '6+', '5+', '4+', '3+', '2+', '1+'],
        'languages' => $languages,
        'casts'     => $casts,
    ];

    set_transient('sp_filter_options_cache_v3', $data, 12 * HOUR_IN_SECONDS);
    return $data;
}

function sp_get_advanced_search_page_results($args = []) {
    global $wpdb;
    $table = $wpdb->prefix . 'sunplex_search_index';

    $defaults = [
        'q'        => '',
        'genre'    => '',
        'year'     => '',
        'quality'  => '',
        'type'     => '',
        'rating'   => '',
        'lang'     => '',
        'cast'     => '',
        'order'    => 'latest',
        'page'     => 1,
        'per_page' => 24,
    ];
    $args = wp_parse_args($args, $defaults);

    $is_empty_query = empty(trim((string)$args['q'])) &&
                      empty($args['genre']) &&
                      empty($args['year']) &&
                      empty($args['quality']) &&
                      empty($args['type']) &&
                      empty($args['rating']) &&
                      empty($args['lang']) &&
                      empty($args['cast']);

    if ($is_empty_query) {
        return [
            'results'  => [],
            'total'    => 0,
            'pages'    => 1,
            'page'     => 1,
            'is_empty' => true,
        ];
    }

    // High-performance Server-Side Page Transient Cache
    $cache_ver = (int) get_option('sp_search_cache_version', 1);
    $cache_key = 'sp_page_s_' . $cache_ver . '_' . md5(json_encode($args));
    $cached = get_transient($cache_key);
    if ($cached !== false && is_array($cached)) {
        return $cached;
    }

    $where = [];
    $bind = [];

    $q = trim((string) $args['q']);
    if (strlen($q) >= 2) {
        $words = array_filter(explode(' ', $q));
        foreach ($words as $word) {
            $like_word = '%' . $wpdb->esc_like($word) . '%';
            $where[] = "(title LIKE %s OR search_keywords LIKE %s OR cast LIKE %s OR directors LIKE %s OR genres LIKE %s OR tags LIKE %s)";
            array_push($bind, $like_word, $like_word, $like_word, $like_word, $like_word, $like_word);
        }
    }

    if ($args['genre'] !== '') {
        $where[] = "genres LIKE %s";
        $bind[] = '%' . $wpdb->esc_like($args['genre']) . '%';
    }
    if ($args['year'] !== '') {
        $where[] = "release_year = %s";
        $bind[] = $args['year'];
    }
    if ($args['quality'] !== '') {
        $where[] = "quality LIKE %s";
        $bind[] = '%' . $wpdb->esc_like($args['quality']) . '%';
    }
    if ($args['type'] !== '') {
        $where[] = "post_type = %s";
        $bind[] = $args['type'];
    }
    if ($args['rating'] !== '') {
        $where[] = "CAST(rating AS DECIMAL(3,1)) >= %f";
        $bind[] = floatval(str_replace('+', '', $args['rating']));
    }
    if (!empty($args['lang'])) {
        $where[] = "genres LIKE %s";
        $bind[] = '%' . $wpdb->esc_like($args['lang']) . '%';
    }
    if (!empty($args['cast'])) {
        $where[] = "cast LIKE %s";
        $bind[] = '%' . $wpdb->esc_like($args['cast']) . '%';
    }

    $where_sql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    switch ($args['order']) {
        case 'oldest':     $order_sql = 'ORDER BY release_year ASC, title ASC'; break;
        case 'rating':     $order_sql = 'ORDER BY CAST(rating AS DECIMAL(3,1)) DESC, title ASC'; break;
        case 'title_asc':  $order_sql = 'ORDER BY title ASC'; break;
        case 'title_desc': $order_sql = 'ORDER BY title DESC'; break;
        default:           $order_sql = 'ORDER BY release_year DESC, title ASC'; break;
    }

    $total = (int) $wpdb->get_var(!empty($bind)
        ? $wpdb->prepare("SELECT COUNT(*) FROM $table $where_sql", ...$bind)
        : "SELECT COUNT(*) FROM $table $where_sql"
    );

    $per_page = min(60, max(1, (int) $args['per_page']));
    $page = max(1, (int) $args['page']);
    $pages = max(1, (int) ceil($total / $per_page));
    $offset = ($page - 1) * $per_page;

    $sql = !empty($bind)
        ? $wpdb->prepare("SELECT * FROM $table $where_sql $order_sql LIMIT %d OFFSET %d", ...[...$bind, $per_page, $offset])
        : $wpdb->prepare("SELECT * FROM $table $order_sql LIMIT %d OFFSET %d", $per_page, $offset);

    $rows = $wpdb->get_results($sql, ARRAY_A);
    $results = [];
    foreach ($rows as $r) {
        $release_date = get_post_meta($r['post_id'], 'release_date', true) ?: get_post_meta($r['post_id'], 'first_air_date', true);
        $full_date = $release_date ? date('M j, Y', strtotime($release_date)) : '';

        $results[] = [
            'id'        => $r['post_id'],
            'title'     => html_entity_decode($r['title'], ENT_QUOTES, 'UTF-8'),
            'poster'    => $r['poster_url'],
            'permalink' => $r['permalink'],
            'year'      => $r['release_year'],
            'date'      => $full_date ?: $r['release_year'],
            'quality'   => $r['quality'],
            'rating'    => $r['rating'],
            'type'      => $r['post_type'],
            'genres'    => $r['genres'],
        ];
    }

    $response_data = [
        'results' => $results,
        'total'   => $total,
        'pages'   => $pages,
        'page'    => $page,
    ];
    if (isset($cache_key)) {
        set_transient($cache_key, $response_data, 4 * HOUR_IN_SECONDS);
    }

    return $response_data;
}

function sp_render_advanced_search_select($name, $label, $options, $selected) {
    ?>
    <div class="sp-adv-filter-group">
        <label for="sp_adv_<?php echo esc_attr($name); ?>"><?php echo esc_html($label); ?></label>
        <select id="sp_adv_<?php echo esc_attr($name); ?>" name="<?php echo esc_attr($name); ?>" class="sp-adv-native-select">
            <?php foreach ($options as $value => $option_label): ?>
                <option value="<?php echo esc_attr($value); ?>" <?php selected((string) $selected, (string) $value); ?>><?php echo esc_html($option_label); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php
}

add_action('init', function() {
    add_rewrite_rule('^advanced-search/?$', 'index.php?sp_advanced_search=1', 'bottom');

    if (get_option('sp_advanced_search_rewrite_version') !== '2') {
        flush_rewrite_rules(false);
        update_option('sp_advanced_search_rewrite_version', '2');
    }
});

add_filter('query_vars', function($vars) {
    $vars[] = 'sp_advanced_search';
    return $vars;
});

add_action('template_redirect', function() {
    if (!get_query_var('sp_advanced_search')) {
        return;
    }

    $page = get_page_by_path('advanced-search');
    if ($page && has_shortcode($page->post_content, 'sunplex_advanced_search')) {
        return;
    }

    status_header(200);
    nocache_headers();

    $filter_options = sp_get_advanced_search_filter_options_data();
    $selected_filters = [
        'q'       => sanitize_text_field($_GET['q'] ?? ''),
        'lang'    => sanitize_text_field($_GET['lang'] ?? $_GET['language'] ?? ''),
        'cast'    => sanitize_text_field($_GET['cast'] ?? ''),
        'genre'   => sanitize_text_field($_GET['genre'] ?? ''),
        'rating'  => sanitize_text_field($_GET['rating'] ?? ''),
        'year'    => sanitize_text_field($_GET['dtyear'] ?? $_GET['year'] ?? ''),
        'quality' => sanitize_text_field($_GET['quality'] ?? ''),
        'type'    => sanitize_text_field($_GET['type'] ?? ''),
        'order'   => sanitize_text_field($_GET['order'] ?? 'latest'),
        'page'    => max(1, (int) ($_GET['sp_page'] ?? 1)),
    ];
    $search_data = sp_get_advanced_search_page_results($selected_filters);
    $from = $search_data['total'] > 0 ? (($search_data['page'] - 1) * 24) + 1 : 0;
    $to = $search_data['total'] > 0 ? min($search_data['page'] * 24, $search_data['total']) : 0;

    $genre_options = ['' => 'All'];
    foreach ($filter_options['genres'] as $genre) {
        $genre_options[$genre] = $genre;
    }
    $rating_options = ['' => 'All'];
    foreach ($filter_options['ratings'] as $rating) {
        $rating_options[$rating] = $rating;
    }
    $year_options = ['' => 'All'];
    foreach ($filter_options['years'] as $year) {
        $year_options[$year] = $year;
    }
    $quality_options = ['' => 'All'];
    foreach ($filter_options['qualities'] as $quality) {
        $quality_options[$quality] = $quality;
    }
    $type_options = [
        '' => 'All',
        'movies' => 'Movies',
        'tvshows' => 'TV Shows',
    ];
    $order_options = [
        'latest' => 'Latest',
        'oldest' => 'Oldest',
        'rating' => 'Rating',
        'title_asc' => 'A-Z',
        'title_desc' => 'Z-A',
    ];
    ?>
    <!doctype html>
    <html <?php language_attributes(); ?>>
    <head>
        <meta charset="<?php bloginfo('charset'); ?>">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?php echo esc_html__('Advanced Search', 'sunplex'); ?> - <?php bloginfo('name'); ?></title>
        <?php wp_head(); ?>
    </head>
    <body <?php body_class('sp-advanced-search-page'); ?>>
        <script type="text/javascript">
        window.onerror = function(message, source, lineno, colno, error) {
            var errDiv = document.getElementById('sp-js-errors');
            if (!errDiv) {
                errDiv = document.createElement('div');
                errDiv.id = 'sp-js-errors';
                errDiv.style = 'position:fixed;top:0;left:0;right:0;background:rgba(220,53,69,0.95);color:#fff;padding:15px;z-index:9999999;font-family:monospace;font-size:13px;max-height:200px;overflow-y:auto;border-bottom:3px solid #721c24;';
                document.body.appendChild(errDiv);
            }
            errDiv.innerHTML += '<div><b>JS Error:</b> ' + message + ' at ' + source + ':' + lineno + '</div>';
        };
        </script>
        <div id="sp-advanced-search-overlay" class="sp-adv-overlay sp-adv-page open">
            <div class="sp-adv-overlay-inner">
                <a class="sp-adv-close" href="<?php echo esc_url(home_url('/')); ?>" aria-label="Back">&times;</a>
                <div class="sp-adv-title"><i class="fas fa-search"></i> SunPlex Advanced Search</div>

                <form class="sp-adv-form" method="get" action="<?php echo esc_url(sp_get_advanced_search_url()); ?>">
                    <input type="hidden" name="genre" value="<?php echo esc_attr($selected_filters['genre']); ?>">
                    <input type="hidden" name="rating" value="<?php echo esc_attr($selected_filters['rating']); ?>">
                    <input type="hidden" name="dtyear" value="<?php echo esc_attr($selected_filters['year']); ?>">
                    <input type="hidden" name="quality" value="<?php echo esc_attr($selected_filters['quality']); ?>">
                    <input type="hidden" name="type" value="<?php echo esc_attr($selected_filters['type']); ?>">
                    <input type="hidden" name="order" value="<?php echo esc_attr($selected_filters['order']); ?>">
                    <input type="hidden" name="lang" value="<?php echo esc_attr($selected_filters['lang']); ?>">
                    <input type="hidden" name="cast" value="<?php echo esc_attr($selected_filters['cast']); ?>">
                    <div class="sp-adv-search-box sp-adv-search-box-has-button">
                        <div class="sp-live-search-container notranslate">
                            <div class="sp-search-field-wrap">
                                <span class="sp-search-icon" style="cursor: pointer;"><i class="fas fa-search"></i></span>
                                <span class="sp-search-spinner" style="display:none;"><i class="fas fa-circle-notch fa-spin"></i></span>
                                <input type="text" id="sp-search-field" class="sp-adv-search-input" name="q" autocomplete="off" placeholder="Search..." value="<?php echo esc_attr($selected_filters['q']); ?>">
                                <span class="sp-search-ghost" style="display:none;"></span>
                                <button class="sp-search-clear" style="display:none;" type="button" aria-label="Clear search"><i class="fas fa-times"></i></button>
                            </div>
                            <div class="sp-search-dropdown-wrap" style="display:none;">
                                <div class="sp-search-dropdown-scroll">
                                    <div class="sp-search-dropdown-results"></div>
                                </div>
                            </div>
                        </div>
                        <button type="submit" class="sp-adv-search-submit"><i class="fas fa-search"></i> Search</button>
                    </div>

                    <div class="sp-adv-filters">
                        <div class="sp-adv-filter-group">
                            <label>Genre</label>
                            <div class="sp-adv-select" data-filter="genre" data-selected="<?php echo esc_attr($selected_filters['genre']); ?>"><span class="sp-adv-select-text"><?php echo esc_html($selected_filters['genre'] ?: 'All'); ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                        <div class="sp-adv-filter-group">
                            <label>Rating</label>
                            <div class="sp-adv-select" data-filter="rating" data-selected="<?php echo esc_attr($selected_filters['rating']); ?>"><span class="sp-adv-select-text"><?php echo esc_html($selected_filters['rating'] ?: 'All'); ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                        <div class="sp-adv-filter-group">
                            <label>Year</label>
                            <div class="sp-adv-select" data-filter="year" data-selected="<?php echo esc_attr($selected_filters['year']); ?>"><span class="sp-adv-select-text"><?php echo esc_html($selected_filters['year'] ?: 'All'); ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                        <div class="sp-adv-filter-group">
                            <label>Quality</label>
                            <div class="sp-adv-select" data-filter="quality" data-selected="<?php echo esc_attr($selected_filters['quality']); ?>"><span class="sp-adv-select-text"><?php echo esc_html($selected_filters['quality'] ?: 'All'); ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                        <div class="sp-adv-filter-group">
                            <label>Type</label>
                            <div class="sp-adv-select" data-filter="type" data-selected="<?php echo esc_attr($selected_filters['type']); ?>"><span class="sp-adv-select-text"><?php echo esc_html($selected_filters['type'] === 'movies' ? 'Movies' : ($selected_filters['type'] === 'tvshows' ? 'TV Shows' : 'All')); ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                        <div class="sp-adv-filter-group">
                            <label>Language</label>
                            <div class="sp-adv-select" data-filter="lang" data-selected="<?php echo esc_attr($selected_filters['lang']); ?>"><span class="sp-adv-select-text"><?php echo esc_html($selected_filters['lang'] ?: 'All'); ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                        <div class="sp-adv-filter-group">
                            <label>Cast</label>
                            <div class="sp-adv-select" data-filter="cast" data-selected="<?php echo esc_attr($selected_filters['cast']); ?>"><span class="sp-adv-select-text"><?php echo esc_html($selected_filters['cast'] ?: 'All'); ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                        <div class="sp-adv-filter-group">
                            <label>Order By</label>
                            <div class="sp-adv-select" data-filter="order" data-selected="<?php echo esc_attr($selected_filters['order']); ?>"><span class="sp-adv-select-text"><?php 
                                $ord = $selected_filters['order'];
                                echo esc_html($ord === 'oldest' ? 'Oldest' : ($ord === 'rating' ? 'Rating' : ($ord === 'title_asc' ? 'A-Z' : ($ord === 'title_desc' ? 'Z-A' : 'Latest')))); 
                            ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                    </div>
                </form>

                <div class="sp-adv-results-info">
                    <?php if ($search_data['total'] > 0): ?>
                        <span><?php echo esc_html(number_format_i18n($search_data['total'])); ?> results found</span>
                        <span>Showing <?php echo esc_html($from); ?>-<?php echo esc_html($to); ?></span>
                    <?php elseif (empty($search_data['is_empty'])): ?>
                        <span>No results found</span>
                    <?php endif; ?>
                </div>
                <div class="sp-adv-results-grid">
                    <?php foreach ($search_data['results'] as $item): ?>
                        <?php
                        $rating = (float) $item['rating'];
                        $type_icon = $item['type'] === 'movies' ? 'fa-film' : 'fa-tv';
                        ?>
                        <a href="<?php echo esc_url($item['permalink']); ?>" class="sp-adv-card">
                            <div class="sp-adv-card-poster">
                                <img src="<?php echo esc_url($item['poster']); ?>" alt="<?php echo esc_attr($item['title']); ?>" loading="lazy" onerror="this.parentElement.classList.add('no-poster')">
                                <div class="sp-adv-card-overlay"><i class="fas fa-play"></i></div>
                                <?php if ($rating > 0): ?><span class="sp-adv-card-rating"><i class="fas fa-star"></i> <?php echo esc_html(number_format($rating, 1)); ?></span><?php endif; ?>
                                <?php if ($item['quality']): ?><span class="sp-adv-card-quality"><?php echo esc_html($item['quality']); ?></span><?php endif; ?>
                            </div>
                            <div class="sp-adv-card-info">
                                <h3 class="sp-adv-card-title"><?php echo esc_html($item['title']); ?></h3>
                                <div class="sp-adv-card-meta"><?php echo esc_html($item['date'] ?? $item['year']); ?></div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
                <?php if ($search_data['pages'] > 1): ?>
                    <div class="sp-adv-pagination">
                        <?php
                        $base_params = array_filter([
                            'q' => $selected_filters['q'],
                            'genre' => $selected_filters['genre'],
                            'rating' => $selected_filters['rating'],
                            'dtyear' => $selected_filters['year'],
                            'quality' => $selected_filters['quality'],
                            'type' => $selected_filters['type'],
                            'lang' => $selected_filters['lang'],
                            'cast' => $selected_filters['cast'],
                            'order' => $selected_filters['order'],
                        ], function($value) {
                            return $value !== '';
                        });
                        for ($i = 1; $i <= $search_data['pages']; $i++):
                            if ($i !== 1 && $i !== $search_data['pages'] && abs($i - $search_data['page']) > 1) {
                                if ($i === 2 || $i === $search_data['pages'] - 1) {
                                    echo '<span class="sp-adv-page-ellipsis">...</span>';
                                }
                                continue;
                            }
                            $page_url = add_query_arg(array_merge($base_params, ['sp_page' => $i]), sp_get_advanced_search_url());
                            ?>
                            <a class="sp-adv-page-btn <?php echo $i === $search_data['page'] ? 'active' : ''; ?>" href="<?php echo esc_url($page_url); ?>"><?php echo esc_html($i); ?></a>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php wp_footer(); ?>
    </body>
    </html>
    <?php
    exit;
});

/**
 * Inject critical inline CSS into head to prevent FOUC (Flash of Unstyled Content) and layout shift on load,
 * and hide the default page title/breadcrumbs on the Advanced Search page.
 */
add_action('wp_head', function() {
    global $post;
    if (is_page('advanced-search') || (is_singular() && isset($post->post_content) && has_shortcode($post->post_content, 'sunplex_advanced_search'))) {
        ?>
        <style id="sp-adv-search-critical-css">
        .sp-adv-overlay.sp-adv-page {
            position: relative !important;
            opacity: 1 !important;
            visibility: visible !important;
            transform: none !important;
            transition: none !important;
            min-height: 100vh !important;
            background: radial-gradient(circle at 50% 0%, rgba(20, 24, 33, 0.98) 0%, rgba(8, 10, 15, 0.99) 100%) !important;
        }
        .sp-adv-page .sp-adv-overlay-inner {
            margin-top: 20px !important;
        }
        @media (min-width: 769px) {
            .sp-adv-page .sp-adv-overlay-inner {
                margin-top: 95px !important;
            }
        }
        body.sp-advanced-search-page {
            background: radial-gradient(circle at 50% 0%, #151922 0%, #06080c 100%) !important;
        }
        body.sp-advanced-search-page .single-page h1.head,
        body.sp-advanced-search-page .dt-breadcrumb,
        body.sp-advanced-search-page .breadcrumb_bottom {
            display: none !important;
        }
        </style>
        <?php
    }
}, 2);

/**
 * Filter to add 'sp-advanced-search-page' body class on the Advanced Search page.
 */
add_filter('body_class', function($classes) {
    global $post;
    if (is_page('advanced-search') || (is_singular() && isset($post->post_content) && has_shortcode($post->post_content, 'sunplex_advanced_search'))) {
        $classes[] = 'sp-advanced-search-page';
    }
    return $classes;
});

/**
 * Shortcode to render the Premium YIFY-Style Advanced Search interface inline on any page.
 * Usage: [sunplex_advanced_search]
 */
add_shortcode('sunplex_advanced_search', function($atts) {
    if (get_option('sunplex_module_search_indexing', 'yes') === 'no') {
        return '';
    }
    wp_enqueue_script('sp-sliders-main');
    wp_enqueue_style('sp-sliders-main');

    $filter_options = sp_get_advanced_search_filter_options_data();
    $selected_filters = [
        'q'       => sanitize_text_field($_GET['q'] ?? ''),
        'genre'   => sanitize_text_field($_GET['genre'] ?? ''),
        'rating'  => sanitize_text_field($_GET['rating'] ?? ''),
        'year'    => sanitize_text_field($_GET['dtyear'] ?? $_GET['year'] ?? ''),
        'quality' => sanitize_text_field($_GET['quality'] ?? ''),
        'type'    => sanitize_text_field($_GET['type'] ?? ''),
        'lang'    => sanitize_text_field($_GET['lang'] ?? $_GET['language'] ?? ''),
        'cast'    => sanitize_text_field($_GET['cast'] ?? ''),
        'order'   => sanitize_text_field($_GET['order'] ?? 'latest'),
        'page'    => max(1, (int) ($_GET['sp_page'] ?? 1)),
    ];
    $search_data = sp_get_advanced_search_page_results($selected_filters);
    $from = $search_data['total'] > 0 ? (($search_data['page'] - 1) * 24) + 1 : 0;
    $to = $search_data['total'] > 0 ? min($search_data['page'] * 24, $search_data['total']) : 0;

    $genre_options = ['' => 'All'];
    foreach ($filter_options['genres'] as $genre) {
        $genre_options[$genre] = $genre;
    }
    $rating_options = ['' => 'All'];
    foreach ($filter_options['ratings'] as $rating) {
        $rating_options[$rating] = $rating;
    }
    $year_options = ['' => 'All'];
    foreach ($filter_options['years'] as $year) {
        $year_options[$year] = $year;
    }
    $quality_options = ['' => 'All'];
    foreach ($filter_options['qualities'] as $quality) {
        $quality_options[$quality] = $quality;
    }
    $type_options = [
        '' => 'All',
        'movies' => 'Movies',
        'tvshows' => 'TV Shows',
    ];
    $order_options = [
        'latest' => 'Latest',
        'oldest' => 'Oldest',
        'rating' => 'Rating',
        'title_asc' => 'A-Z',
        'title_desc' => 'Z-A',
    ];

    ob_start();
    ?>
    <script type="text/javascript">
    window.onerror = function(message, source, lineno, colno, error) {
        var errDiv = document.getElementById('sp-js-errors');
        if (!errDiv) {
            errDiv = document.createElement('div');
            errDiv.id = 'sp-js-errors';
            errDiv.style = 'position:fixed;top:0;left:0;right:0;background:rgba(220,53,69,0.95);color:#fff;padding:15px;z-index:9999999;font-family:monospace;font-size:13px;max-height:200px;overflow-y:auto;border-bottom:3px solid #721c24;';
            document.body.appendChild(errDiv);
        }
        errDiv.innerHTML += '<div><b>JS Error:</b> ' + message + ' at ' + source + ':' + lineno + '</div>';
    };
    </script>
    <div id="sp-advanced-search-overlay" class="sp-adv-overlay sp-adv-page open inline-shortcode">
        <div class="sp-adv-overlay-inner">
            <div class="sp-adv-title"><i class="fas fa-search"></i> SunPlex Advanced Search</div>

            <form class="sp-adv-form" method="get" action="<?php echo esc_url(sp_get_advanced_search_url()); ?>">
                <input type="hidden" name="genre" value="<?php echo esc_attr($selected_filters['genre']); ?>">
                <input type="hidden" name="rating" value="<?php echo esc_attr($selected_filters['rating']); ?>">
                <input type="hidden" name="dtyear" value="<?php echo esc_attr($selected_filters['year']); ?>">
                <input type="hidden" name="quality" value="<?php echo esc_attr($selected_filters['quality']); ?>">
                <input type="hidden" name="type" value="<?php echo esc_attr($selected_filters['type']); ?>">
                <input type="hidden" name="order" value="<?php echo esc_attr($selected_filters['order']); ?>">
                <input type="hidden" name="lang" value="<?php echo esc_attr($selected_filters['lang']); ?>">
                <input type="hidden" name="cast" value="<?php echo esc_attr($selected_filters['cast']); ?>">
                <div class="sp-adv-search-box sp-adv-search-box-has-button">
                    <div class="sp-live-search-container notranslate">
                        <div class="sp-search-field-wrap">
                            <span class="sp-search-icon" style="cursor: pointer;"><i class="fas fa-search"></i></span>
                            <span class="sp-search-spinner" style="display:none;"><i class="fas fa-circle-notch fa-spin"></i></span>
                            <input type="text" id="sp-search-field" class="sp-adv-search-input" name="q" autocomplete="off" placeholder="Search movies, TV shows, stars..." value="<?php echo esc_attr($selected_filters['q']); ?>">
                            <span class="sp-search-ghost" style="display:none;"></span>
                            <button class="sp-search-clear" style="display:none;" type="button" aria-label="Clear search"><i class="fas fa-times"></i></button>
                        </div>
                        <div class="sp-search-dropdown-wrap" style="display:none;">
                            <div class="sp-search-dropdown-scroll">
                                <div class="sp-search-dropdown-results"></div>
                            </div>
                        </div>
                    </div>
                    <button type="submit" class="sp-adv-search-submit"><i class="fas fa-search"></i> Search</button>
                </div>

                <div class="sp-adv-filters">
                    <div class="sp-adv-filter-group">
                        <label>Genre</label>
                        <div class="sp-adv-select" data-filter="genre" data-selected="<?php echo esc_attr($selected_filters['genre']); ?>"><span class="sp-adv-select-text"><?php echo esc_html($selected_filters['genre'] ?: 'All'); ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                    </div>
                    <div class="sp-adv-filter-group">
                        <label>Rating</label>
                        <div class="sp-adv-select" data-filter="rating" data-selected="<?php echo esc_attr($selected_filters['rating']); ?>"><span class="sp-adv-select-text"><?php echo esc_html($selected_filters['rating'] ?: 'All'); ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                    </div>
                    <div class="sp-adv-filter-group">
                        <label>Year</label>
                        <div class="sp-adv-select" data-filter="year" data-selected="<?php echo esc_attr($selected_filters['year']); ?>"><span class="sp-adv-select-text"><?php echo esc_html($selected_filters['year'] ?: 'All'); ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                    </div>
                    <div class="sp-adv-filter-group">
                        <label>Quality</label>
                        <div class="sp-adv-select" data-filter="quality" data-selected="<?php echo esc_attr($selected_filters['quality']); ?>"><span class="sp-adv-select-text"><?php echo esc_html($selected_filters['quality'] ?: 'All'); ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                    </div>
                    <div class="sp-adv-filter-group">
                        <label>Type</label>
                        <div class="sp-adv-select" data-filter="type" data-selected="<?php echo esc_attr($selected_filters['type']); ?>"><span class="sp-adv-select-text"><?php echo esc_html($selected_filters['type'] === 'movies' ? 'Movies' : ($selected_filters['type'] === 'tvshows' ? 'TV Shows' : 'All')); ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                    </div>
                    <div class="sp-adv-filter-group">
                        <label>Language</label>
                        <div class="sp-adv-select" data-filter="lang" data-selected="<?php echo esc_attr($selected_filters['lang']); ?>"><span class="sp-adv-select-text"><?php echo esc_html($selected_filters['lang'] ?: 'All'); ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                    </div>
                    <div class="sp-adv-filter-group">
                        <label>Cast</label>
                        <div class="sp-adv-select" data-filter="cast" data-selected="<?php echo esc_attr($selected_filters['cast']); ?>"><span class="sp-adv-select-text"><?php echo esc_html($selected_filters['cast'] ?: 'All'); ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                    </div>
                    <div class="sp-adv-filter-group">
                        <label>Order By</label>
                        <div class="sp-adv-select" data-filter="order" data-selected="<?php echo esc_attr($selected_filters['order']); ?>"><span class="sp-adv-select-text"><?php 
                            $ord = $selected_filters['order'];
                            echo esc_html($ord === 'oldest' ? 'Oldest' : ($ord === 'rating' ? 'Rating' : ($ord === 'title_asc' ? 'A-Z' : ($ord === 'title_desc' ? 'Z-A' : 'Latest')))); 
                        ?></span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                    </div>
                </div>
            </form>

            <div class="sp-adv-results-info">
                <?php if ($search_data['total'] > 0): ?>
                    <span><?php echo esc_html(number_format_i18n($search_data['total'])); ?> results found</span>
                    <span>Showing <?php echo esc_html($from); ?>-<?php echo esc_html($to); ?></span>
                <?php elseif (empty($search_data['is_empty'])): ?>
                    <span>No results found</span>
                <?php endif; ?>
            </div>
            <div class="sp-adv-results-grid">
                <?php foreach ($search_data['results'] as $item): ?>
                    <?php
                    $rating = (float) $item['rating'];
                    $type_icon = $item['type'] === 'movies' ? 'fa-film' : 'fa-tv';
                    ?>
                    <a href="<?php echo esc_url($item['permalink']); ?>" class="sp-adv-card">
                        <div class="sp-adv-card-poster">
                            <img src="<?php echo esc_url($item['poster']); ?>" alt="<?php echo esc_attr($item['title']); ?>" loading="lazy" onerror="this.parentElement.classList.add('no-poster')">
                            <div class="sp-adv-card-overlay"><i class="fas fa-play"></i></div>
                            <?php if ($rating > 0): ?><span class="sp-adv-card-rating"><i class="fas fa-star"></i> <?php echo esc_html(number_format($rating, 1)); ?></span><?php endif; ?>
                            <?php if ($item['quality']): ?><span class="sp-adv-card-quality"><?php echo esc_html($item['quality']); ?></span><?php endif; ?>
                        </div>
                        <div class="sp-adv-card-info">
                            <h3 class="sp-adv-card-title"><?php echo esc_html($item['title']); ?></h3>
                            <div class="sp-adv-card-meta"><?php echo esc_html($item['date'] ?? $item['year']); ?></div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php if ($search_data['pages'] > 1): ?>
                <div class="sp-adv-pagination">
                    <?php
                    $base_params = array_filter([
                        'q' => $selected_filters['q'],
                        'genre' => $selected_filters['genre'],
                        'rating' => $selected_filters['rating'],
                        'dtyear' => $selected_filters['year'],
                        'quality' => $selected_filters['quality'],
                        'type' => $selected_filters['type'],
                        'lang' => $selected_filters['lang'],
                        'cast' => $selected_filters['cast'],
                        'order' => $selected_filters['order'],
                    ], function($value) {
                        return $value !== '';
                    });
                    for ($i = 1; $i <= $search_data['pages']; $i++):
                        if ($i !== 1 && $i !== $search_data['pages'] && abs($i - $search_data['page']) > 1) {
                            if ($i === 2 || $i === $search_data['pages'] - 1) {
                                echo '<span class="sp-adv-page-ellipsis">...</span>';
                            }
                            continue;
                        }
                        $page_url = add_query_arg(array_merge($base_params, ['sp_page' => $i]), sp_get_advanced_search_url());
                        ?>
                        <a class="sp-adv-page-btn <?php echo $i === $search_data['page'] ? 'active' : ''; ?>" href="<?php echo esc_url($page_url); ?>"><?php echo esc_html($i); ?></a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
});

/**
 * Shortcode to render the Premium Live Search bar interface.
 * Usage: [sunplex_live_search]
 */
add_shortcode('sunplex_live_search', function($atts) {
    if (get_option('sunplex_module_search_indexing', 'yes') === 'no') {
        return '';
    }
    $a = shortcode_atts([
        'placeholder'    => 'Search movies, TV shows, stars...',
        'placeholder_bn' => 'চলচ্চিত্র, টিভি সিরিজ, কাস্ট খুঁজুন...',
        'form'           => 'true'
    ], $atts);

    $wrap_tag = ($a['form'] === 'false') ? 'div' : 'form';
    $form_attrs = ($a['form'] === 'false') ? 'class="sp-live-search-form"' : 'role="search" method="get" action="' . esc_url( home_url( '/' ) ) . '" class="sp-live-search-form"';

    ob_start();
    ?>
    <<?php echo $wrap_tag; ?> <?php echo $form_attrs; ?>>
        <div class="sp-live-search-container notranslate">
            <div class="sp-search-field-wrap">
                <span class="sp-search-icon" style="cursor: pointer;"><i class="fas fa-search"></i></span>
                <span class="sp-search-spinner" style="display:none;"><i class="fas fa-circle-notch fa-spin"></i></span>
                <input type="text" id="sp-search-field" name="s" autocomplete="off" placeholder="<?php echo esc_attr($a['placeholder']); ?>">
                <span class="sp-search-ghost" style="display:none;"></span>
                <button class="sp-search-clear" style="display:none;" type="button" aria-label="Clear search"><i class="fas fa-times"></i></button>
                <a class="sp-search-filter-toggle sp-tooltip" href="<?php echo esc_url(sp_get_advanced_search_url()); ?>" aria-label="Toggle advanced filters" data-tooltip="Advance search"><i class="fas fa-sliders-h"></i></a>
            </div>
            
            <!-- YIFY-Style Full-Page Advanced Search Overlay -->
            <div id="sp-advanced-search-overlay" class="sp-adv-overlay">
                <div class="sp-adv-overlay-inner">
                    <button class="sp-adv-close" type="button" aria-label="Close advanced search">&times;</button>
                    <div class="sp-adv-title"><i class="fas fa-search"></i> SunPlex Advanced Search</div>

                    <div class="sp-adv-search-box">
                        <div class="sp-adv-input-wrap">
                            <i class="fas fa-search sp-adv-search-icon"></i>
                            <input type="text" class="sp-adv-search-input" placeholder="Search movies, TV shows, stars..." autocomplete="off">
                            <span class="sp-adv-ghost" style="display:none;"></span>
                            <button type="button" class="sp-adv-search-clear" style="display:none;">&times;</button>
                            <div class="sp-adv-suggestions" style="display:none;"></div>
                        </div>
                    </div>

                    <div class="sp-adv-filters">
                        <div class="sp-adv-filter-group">
                            <label>Genre</label>
                            <div class="sp-adv-select" data-filter="genre"><span class="sp-adv-select-text">All</span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                        <div class="sp-adv-filter-group">
                            <label>Rating</label>
                            <div class="sp-adv-select" data-filter="rating"><span class="sp-adv-select-text">All</span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                        <div class="sp-adv-filter-group">
                            <label>Year</label>
                            <div class="sp-adv-select" data-filter="year"><span class="sp-adv-select-text">All</span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                        <div class="sp-adv-filter-group">
                            <label>Quality</label>
                            <div class="sp-adv-select" data-filter="quality"><span class="sp-adv-select-text">All</span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                        <div class="sp-adv-filter-group">
                            <label>Type</label>
                            <div class="sp-adv-select" data-filter="type"><span class="sp-adv-select-text">All</span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                        <div class="sp-adv-filter-group">
                            <label>Language</label>
                            <div class="sp-adv-select" data-filter="lang"><span class="sp-adv-select-text">All</span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                        <div class="sp-adv-filter-group">
                            <label>Cast</label>
                            <div class="sp-adv-select" data-filter="cast"><span class="sp-adv-select-text">All</span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                        <div class="sp-adv-filter-group">
                            <label>Order By</label>
                            <div class="sp-adv-select" data-filter="order"><span class="sp-adv-select-text">Latest</span><i class="fas fa-chevron-down"></i><div class="sp-adv-select-dropdown"></div></div>
                        </div>
                    </div>

                    <div class="sp-adv-results-info"></div>
                    <div class="sp-adv-results-grid"></div>
                    <div class="sp-adv-pagination"></div>
                    <div class="sp-adv-loading" style="display:none;"><i class="fas fa-circle-notch fa-spin"></i> Loading...</div>
                </div>
            </div>

            <div class="sp-search-dropdown-wrap" style="display:none;">
                <div class="sp-search-dropdown-scroll">
                    <div class="sp-search-dropdown-results"></div>
                </div>
            </div>
            
            <!-- Global search scripts enqueued dynamically in wp_footer hook -->

        </div>
    </<?php echo $wrap_tag; ?>>
    <?php
    return ob_get_clean();
});

/* ── Advanced Search Frontend Query Interceptor ── */
add_action('pre_get_posts', function ($query) {
    if (is_admin() || !$query->is_main_query() || !$query->is_search()) {
        return;
    }

    $tag_filter = sanitize_text_field($_GET['tag'] ?? '');
    $year_filter = sanitize_text_field($_GET['year'] ?? $_GET['dtyear'] ?? '');
    $quality_filter = sanitize_text_field($_GET['quality'] ?? $_GET['dtquality'] ?? '');
    $type_filter = sanitize_text_field($_GET['type'] ?? '');

    // Resolve WordPress reserved query var conflict for 'year' (which triggers calendar year filtering)
    if ($query->get('year')) {
        $year_val = $query->get('year');
        $query->set('year', ''); // Clear publication calendar year filter!
        if (empty($year_filter)) {
            $year_filter = $year_val;
        }
    }
    if ($query->get('dtyear')) {
        $year_val = $query->get('dtyear');
        $query->set('dtyear', '');
        if (empty($year_filter)) {
            $year_filter = $year_val;
        }
    }
    if ($query->get('dtquality')) {
        $quality_val = $query->get('dtquality');
        $query->set('dtquality', '');
        if (empty($quality_filter)) {
            $quality_filter = $quality_val;
        }
    }

    $tax_query = [];

    // Filter by CPT Type
    if (!empty($type_filter) && in_array($type_filter, sp_get_supported_post_types())) {
        $query->set('post_type', $type_filter);
    } else {
        $query->set('post_type', sp_get_supported_post_types());
    }

    // Filter by Year (dtyear taxonomy)
    if (!empty($year_filter)) {
        $tax_query[] = [
            'taxonomy' => 'dtyear',
            'field'    => 'slug',
            'terms'    => sanitize_title($year_filter)
        ];
    }

    // Filter by Quality
    if (!empty($quality_filter)) {
        $tax_query[] = [
            'taxonomy' => 'dtquality',
            'field'    => 'slug',
            'terms'    => sanitize_title($quality_filter)
        ];
    }

    // Filter by Tag/Genre/Category
    if (!empty($tag_filter)) {
        $tax_query[] = [
            'relation' => 'OR',
            [
                'taxonomy' => 'genres',
                'field'    => 'name',
                'terms'    => $tag_filter
            ],
            [
                'taxonomy' => 'category',
                'field'    => 'name',
                'terms'    => $tag_filter
            ],
            [
                'taxonomy' => 'post_tag',
                'field'    => 'name',
                'terms'    => $tag_filter
            ]
        ];
    }

    if (!empty($tax_query)) {
        if (count($tax_query) > 1) {
            $tax_query['relation'] = 'AND';
        }
        $query->set('tax_query', $tax_query);
    }
});

/* ── 7. Load Premium Visual Dashboard Manager ── */
require_once SP_SLIDERS_PATH . 'admin-dashboard.php';
require_once SP_SLIDERS_PATH . 'includes/importer-logic.php';
require_once SP_SLIDERS_PATH . 'includes/sp-log.php';
require_once SP_SLIDERS_PATH . 'includes/sp-rest-api.php';


add_action('wp_footer', function() {
    $is_adv_page = is_page('advanced-search') || get_query_var('sp_advanced_search');
    $filter_options = $is_adv_page ? sp_get_advanced_search_filter_options_data() : null;
    ?>
            <script type="text/javascript">
            window.spFilterOptions = <?php echo json_encode($filter_options); ?>;
            (function() {
                var initSearch = function() {
                    var $ = window.jQuery;
                    $(document).ready(function() {
                        /* Client-side cache version check and invalidation */
                        if (window.spSliders && window.spSliders.cache_ver) {
                            var currentVer = String(window.spSliders.cache_ver);
                            if (sessionStorage.getItem('sp_cache_ver') !== currentVer) {
                                for (var i = sessionStorage.length - 1; i >= 0; i--) {
                                    var k = sessionStorage.key(i);
                                    if (k && k.indexOf('sp_s_') === 0) {
                                        sessionStorage.removeItem(k);
                                    }
                                }
                                sessionStorage.setItem('sp_cache_ver', currentVer);
                            }
                        }

                        /* Inject Hover Styles for Recently Viewed and Trending Tags */
                        if (jQuery('#sp-trending-hover-styles').length === 0) {
                            jQuery('<style id="sp-trending-hover-styles">' +
                                '.sp-recent-item:hover { background: #f1f5f9 !important; color: #fb4c01 !important; }' +
                                '.sp-trending-tag:hover { background: #fb4c01 !important; color: #ffffff !important; transform: translateY(-1px); }' +
                                '</style>'
                            ).appendTo('head');
                        }

                        /* Universal Mobile Search Button Interceptor: safely handle mobile search button clicks without freezing iPhone */
                        $(document).on('click touchstart', '.search-button, .search-toggle, .open-search, .headitems .search-button, .search-menu-icon, .mobile-search-btn', function(e) {
                            if ($(this).closest('#sp-advanced-search-overlay, .sp-adv-overlay').length) return;
                            e.preventDefault();
                            e.stopPropagation();
                            if (window.spAdvOverlay && typeof window.spAdvOverlay.open === 'function') {
                                window.spAdvOverlay.open();
                            } else {
                                var $input = $('#sp-search-field, input[name="s"], #s, .sp-search-input').first();
                                if ($input.length) {
                                    $input.focus();
                                    $input.closest('.sp-live-search-container').find('.sp-search-dropdown-wrap').fadeIn(200);
                                }
                            }
                        });

                        $('.sp-live-search-container').each(function() {
                            var $container = $(this);
                            if ($container.data('sp-search-initialized')) return;
                            $container.data('sp-search-initialized', true);

                            var $searchField = $container.find('#sp-search-field');
                            var $dropdown = $container.find('.sp-search-dropdown-wrap');
                            var $resultsDiv = $container.find('.sp-search-dropdown-results');
                            var $spinner = $container.find('.sp-search-spinner');
                            var $searchIcon = $container.find('.sp-search-icon');
                            var $clearBtn = $container.find('.sp-search-clear');
                            var $filterToggle = $container.find('.sp-search-filter-toggle');
                            var searchTimeout = null;
                            var searchMemoryCache = {};
                            var suggestionsCache = {};
                            var suggestionTimeout = null;

                            function syncPlaceholderLanguage() {
                                var placeholderText = $searchField.data('placeholder-en') || $searchField.attr('placeholder');
                                if (placeholderText) {
                                    $searchField.attr('placeholder', placeholderText);
                                }
                            }
                            syncPlaceholderLanguage();

                            $(document).on('click', '.sp-lang-btn, .sp-float-btn', function() {
                                setTimeout(syncPlaceholderLanguage, 50);
                            });

                            $filterToggle.on('click', function(e) {
                                var query = ($searchField.val() || '').toString().trim();
                                if (query.length > 0) {
                                    e.preventDefault();
                                    e.stopPropagation();
                                    var advancedUrl = $(this).attr('href');
                                    window.location.href = advancedUrl + (advancedUrl.indexOf('?') !== -1 ? '&' : '?') + 'q=' + encodeURIComponent(query);
                                }
                            });



                            /* ── Live Trending Keywords Suggestion Logic ── */
                            var trendingCache = null;

                            function showTrendingKeywords() {
                                var query = ($searchField.val() || '').toString().trim();
                                if (query.length > 0) return;

                                var tag = '';
                                var year = '';
                                var quality = '';
                                var type = '';

                                if (tag || year || quality || type) return;

                                /* Build recently viewed list HTML */
                                var recentHtml = '';
                                try {
                                    var recent = JSON.parse(localStorage.getItem('sp_recently_viewed') || '[]');
                                    if (recent && recent.length > 0) {
                                        var recentTitle = '🕒 Recently Viewed';
                                        recentHtml = '<div class="sp-recent-wrap" style="margin-bottom: 18px; border-bottom: 1px solid #f1f5f9; padding-bottom: 12px;">' +
                                            '  <div class="sp-recent-header" style="font-size:12px; font-weight:700; color:#64748b; margin-bottom:8px; display:flex; align-items:center; gap:6px;">' + recentTitle + '</div>' +
                                            '  <div class="sp-recent-list" style="display:flex; flex-direction:column; gap:6px;">';
                                        recent.forEach(function(item) {
                                            recentHtml += '    <a href="' + escapeHtml(item.link) + '" class="sp-recent-item" style="display:flex; align-items:center; gap:8px; text-decoration:none; color:inherit; font-size:13px; font-weight:600; padding:6px 10px; border-radius:6px; background:transparent; transition:background 0.2s;">' +
                                                '      <span class="dashicons dashicons-format-video" style="font-size:14px; width:14px; height:14px; color:#fb4c01;"></span>' +
                                                '      <span>' + escapeHtml(item.title) + '</span>' +
                                                '    </a>';
                                        });
                                        recentHtml += '  </div>' +
                                            '</div>';
                                    }
                                } catch(e) {}

                                var displayTrending = function(list) {
                                    var titleText = '🔥 Popular Searches';

                                    var html = '<div class="sp-trending-container" style="padding:15px;">';
                                    html += recentHtml;

                                    if (list && list.length) {
                                        html += '<div class="sp-trending-wrap">';
                                        html += '  <div class="sp-trending-header" style="font-size:12px; font-weight:700; color:#64748b; margin-bottom:8px;">' + titleText + '</div>';
                                        html += '  <div class="sp-trending-tags" style="display:flex; flex-wrap:wrap; gap:8px;">';

                                        list.forEach(function(item) {
                                            html += '    <a href="javascript:void(0);" class="sp-trending-tag" data-query="' + escapeHtml(item) + '" style="display:inline-block; font-size:12px; font-weight:600; color:#475569; background:#f1f5f9; padding:6px 12px; border-radius:30px; text-decoration:none; transition:all 0.2s;">' + escapeHtml(item) + '</a>';
                                        });

                                        html += '  </div>';
                                        html += '</div>';
                                    }
                                    html += '</div>';

                                    $resultsDiv.html(html);
                                    $dropdown.fadeIn(250);
                                };

                                if (trendingCache) {
                                    displayTrending(trendingCache);
                                    return;
                                }

                                var ajaxUrl = '<?php echo esc_url(admin_url("admin-ajax.php")); ?>';
                                $.post(ajaxUrl, { action: 'sp_get_trending_searches' }, function(res) {
                                    if (res.success && res.data && res.data.length > 0) {
                                        trendingCache = res.data;
                                        displayTrending(trendingCache);
                                    }
                                });
                            }

                            $searchField.on('focus click', function(e) {
                                e.stopPropagation();
                                showTrendingKeywords();
                            });

                            $container.on('click', '.sp-trending-tag', function(e) {
                                e.preventDefault();
                                e.stopPropagation();

                                var q = $(this).data('query');
                                if (q) {
                                    $searchField.val(q).trigger('input');
                                    $clearBtn.fadeIn(150);
                                }
                            });

                            $searchField.on('input keyup', function(e) {
                                if (e && e.type === 'keyup') {
                                    var navKeys = ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Enter', 'Escape', 'Tab', 'Shift', 'Control', 'Alt'];
                                    if (navKeys.indexOf(e.key) !== -1) return;
                                }
                                var query = ($(this).val() || '').toString().trim();
                                clearTimeout(searchTimeout);
                                clearTimeout(suggestionTimeout);

                                var tag = '';
                                var year = '';
                                var quality = '';
                                var type = '';

                                if (query.length === 0) {
                                    $clearBtn.fadeOut(150);
                                    $container.find('.sp-search-ghost').removeClass('visible').empty();
                                    $searchField.removeData('sp-autocomplete-value');
                                    if (!tag && !year && !quality && !type) {
                                        showTrendingKeywords();
                                        return;
                                    }
                                } else {
                                    $clearBtn.fadeIn(150);
                                }

                                if (query.length >= 2) {
                                    suggestionTimeout = setTimeout(function() {
                                        buildLiveSuggestionHtml(query, function(suggestionHtml) {
                                            var currentInput = ($searchField.val() || '').toString().trim();
                                            if (currentInput !== query) return;

                                            if (suggestionHtml && $searchField.is(':focus')) {
                                                var $suggDiv = $container.find('.sp-main-suggestions');
                                                if ($suggDiv.length) {
                                                    $suggDiv.replaceWith(suggestionHtml);
                                                } else {
                                                    $resultsDiv.html(suggestionHtml);
                                                    $dropdown.fadeIn(250);
                                                }
                                            }
                                        });
                                    }, 15);
                                } else {
                                    $container.find('.sp-search-ghost').removeClass('visible').empty();
                                    $searchField.removeData('sp-autocomplete-value');
                                }

                                searchTimeout = setTimeout(function() {
                                    performLiveSearch(query);
                                }, 80);
                            });

                            $clearBtn.on('click', function(e) {
                                e.preventDefault();
                                e.stopPropagation();
                                $searchField.val('').focus();
                                $clearBtn.fadeOut(150);

                                var tag = '';
                                var year = '';
                                var quality = '';
                                var type = '';

                                if (tag || year || quality || type) {
                                    performLiveSearch('');
                                } else {
                                    showTrendingKeywords();
                                }
                            });




                            $(document).on('click', function(e) {
                                if (!$container.is(e.target) && $container.has(e.target).length === 0) {
                                    closeDropdown();
                                }
                            });

                            $container.on('click', '.sp-search-icon', function(e) {
                                e.stopPropagation();
                                var query = ($searchField.val() || '').toString().trim();
                                if (query.length > 0) {
                                    $container.closest('form').submit();
                                }
                            });

                            function closeDropdown() {
                                $dropdown.fadeOut(200);
                                $resultsDiv.empty();
                            }

                            function highlightMatch(text, query) {
                                if (!text) return '';
                                if (!query) return text;
                                var escapedQuery = query.toString().replace(/[-\/\\^$*+?.()|[\]{}]/g, '\\$&');
                                var regex = new RegExp('(' + escapedQuery + ')', 'gi');
                                return text.toString().replace(regex, '<span class="sp-highlight">$1</span>');
                            }

                            function escapeHtml(string) {
                                if (!string) return '';
                                return String(string).replace(/[&<>"']/g, function(s) {
                                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[s];
                                });
                            }

                            function renderArchiveBadge(label, url, className) {
                                if (!label) return '';
                                if (url) {
                                    return '<a href="' + escapeHtml(url) + '" class="sp-res-badge sp-res-archive-link ' + className + '" data-stop-row="1">' + escapeHtml(label) + '</a>';
                                }
                                return '<span class="sp-res-badge ' + className + '">' + escapeHtml(label) + '</span>';
                            }

                            function renderTermLinks(links, fallbackText) {
                                if (links && links.length) {
                                    return links.map(function(link) {
                                        return '<a href="' + escapeHtml(link.url) + '" class="sp-res-tax-link" data-stop-row="1">' + escapeHtml(link.name) + '</a>';
                                    }).join('<span class="sp-res-tax-sep">•</span>');
                                }
                                return fallbackText ? '<span>' + escapeHtml(fallbackText) + '</span>' : '';
                            }

                            function buildLiveSuggestionHtml(query, done) {
                                if (!query || query.length < 2) {
                                    $container.find('.sp-search-ghost').removeClass('visible').empty();
                                    $searchField.removeData('sp-autocomplete-value');
                                    done('');
                                    return;
                                }

                                var handleResponse = function(res) {
                                    var $ghost = $container.find('.sp-search-ghost');
                                    if (res && res.success && res.data && res.data[0] && res.data[0].title) {
                                        var firstTitle = res.data[0].title;
                                        if (firstTitle.toLowerCase().indexOf(query.toLowerCase()) === 0) {
                                            var prefix = firstTitle.substring(0, query.length);
                                            var suffix = firstTitle.substring(query.length);
                                            $ghost.html('<span style="color: transparent; opacity: 0;">' + escapeHtml(prefix) + '</span><span style="opacity: 0.35;">' + escapeHtml(suffix) + '</span>').addClass('visible');
                                            $searchField.data('sp-autocomplete-value', firstTitle);
                                        } else {
                                            $ghost.removeClass('visible').empty();
                                            $searchField.removeData('sp-autocomplete-value');
                                        }
                                    } else {
                                        $ghost.removeClass('visible').empty();
                                        $searchField.removeData('sp-autocomplete-value');
                                    }

                                    if (!res || !res.success || !res.data || !res.data.length) {
                                        done('');
                                        return;
                                    }

                                    var html = '<div class="sp-main-suggestions" data-stop-row="1">';
                                    html += '<div class="sp-main-suggestions-title">Suggestions</div>';
                                    res.data.forEach(function(item) {
                                        var typeLabel = 'Post';
                                        if (item.type === 'movies') typeLabel = 'Movie';
                                        else if (item.type === 'tvshows') typeLabel = 'TV Show';
                                        else if (item.type === 'games') typeLabel = 'Game';
                                        else if (item.type === 'softwares') typeLabel = 'Software';
                                        else if (item.type === 'tutorials') typeLabel = 'Tutorial';
                                        html += '<button type="button" class="sp-main-suggestion-item" data-title="' + escapeHtml(item.title) + '" data-href="' + escapeHtml(item.permalink || '#') + '">';
                                        html += '<span class="sp-main-suggestion-text">' + highlightMatch(item.title || '', query) + '</span>';
                                        html += '<span class="sp-main-suggestion-meta">' + escapeHtml(item.date || item.year || '') + (item.year ? ' &bull; ' : '') + escapeHtml(typeLabel) + '</span>';
                                        html += '</button>';
                                    });
                                    html += '</div>';
                                    done(html);
                                };

                                if (suggestionsCache[query]) {
                                    handleResponse(suggestionsCache[query]);
                                    return;
                                }

                                var suggestionsUrl = '<?php echo esc_url_raw(get_rest_url(null, "/sp/v1/suggestions")); ?>';
                                $.get(suggestionsUrl, { q: query }, function(res) {
                                    if (res && res.success) {
                                        suggestionsCache[query] = res;
                                    }
                                    handleResponse(res);
                                }).fail(function() {
                                    $container.find('.sp-search-ghost').removeClass('visible').empty();
                                    $searchField.removeData('sp-autocomplete-value');
                                    done('');
                                });
                            }

                            function performLiveSearch(query) {
                                query = (query || '').toString().trim();
                                var tag = '';
                                var year = '';
                                var quality = '';
                                var type = '';

                                /* If both query and filters are empty, close dropdown and exit */
                                if (query.length < 2 && !tag && !year && !quality && !type) {
                                    closeDropdown();
                                    return;
                                }

                                var activeLang = localStorage.getItem('sp_selected_lang') || 'en';
                                var cacheKey = 'sp_s_v' + (window.spSliders ? window.spSliders.cache_ver : '1') + '_' + query + '_' + tag + '_' + year + '_' + quality + '_' + type + '_' + activeLang;
                                 var cachedSession = sessionStorage.getItem(cacheKey);
                                if (cachedSession) {
                                    try {
                                        var parsedCached = JSON.parse(cachedSession);
                                        handleSearchResponse(parsedCached);
                                        return;
                                    } catch(e) {}
                                }

                                $searchIcon.hide();
                                $spinner.show();

                                var ajaxUrl = '<?php echo esc_url(admin_url("admin-ajax.php")); ?>';
                                var restUrl = '<?php echo esc_url_raw(get_rest_url(null, "/sp/v1/search")); ?>';

                                var payload = {
                                    q: query.length >= 2 ? query : '',
                                    tag: tag,
                                    year: year,
                                    quality: quality,
                                    type: type,
                                    lang: activeLang
                                };

                                var tryParseJSON = function(res) {
                                    if (typeof res === 'object' && res !== null) return res;
                                    if (typeof res === 'string') {
                                        try {
                                            var jsonStart = res.indexOf('{');
                                            if (jsonStart !== -1) {
                                                return JSON.parse(res.substring(jsonStart));
                                            }
                                        } catch(e) {}
                                    }
                                    return null;
                                };

                                var executeAjaxFallback = function() {
                                    var fallbackPayload = $.extend({ action: 'sp_live_search' }, payload);
                                    $.post(ajaxUrl, fallbackPayload, function(res) {
                                        var parsed = tryParseJSON(res);
                                        if (parsed && parsed.success) {
                                            handleSearchResponse(parsed);
                                        } else {
                                            $spinner.hide();
                                            $searchIcon.show();
                                        }
                                    }).fail(function() {
                                        $spinner.hide();
                                        $searchIcon.show();
                                    });
                                };

                                $.post(restUrl, payload, function(res) {
                                    var parsed = tryParseJSON(res);
                                    if (parsed && parsed.success) {
                                        handleSearchResponse(parsed);
                                    } else {
                                        executeAjaxFallback();
                                    }
                                }).fail(function() {
                                    executeAjaxFallback();
                                });

                                                                 function handleSearchResponse(res) {
                                     var currentInputVal = ($searchField.val() || '').toString().trim();
                                     if (currentInputVal !== query && query !== '') {
                                         return;
                                     }

                                     $spinner.hide();
                                     $searchIcon.show();

                                     if (!res || !res.success) return;

                                    try {
                                        sessionStorage.setItem(cacheKey, JSON.stringify(res));
                                    } catch(e) {}
                                    var data = res.data;
                                    buildLiveSuggestionHtml(query, function(suggestionHtml) {
                                    var html = suggestionHtml || '';

                                    if (data.corrected) {
                                        var didYouMeanText = activeLang === 'bn' ? 'আপনি কি বোঝাতে চেয়েছেন: ' : 'Did you mean: ';
                                         html += '<div class="sp-search-didyoumean" data-corrected="' + escapeHtml(data.corrected) + '">' +
                                                 '  <span class="sp-dym-label">' + didYouMeanText + '</span>' +
                                                 '  <a href="javascript:void(0);" class="sp-dym-link"><strong>' + escapeHtml(data.corrected) + '?</strong></a>' +
                                                '</div>';
                                    }

                                    var hasResults = false;

                                    function renderList(groupTitle, groupIcon, items) {
                                        if (!items || !items.length) return '';
                                        hasResults = true;

                                        var groupHtml = '<div class="sp-search-group">';
                                        groupHtml += '  <div class="sp-search-group-header">' + groupIcon + ' ' + groupTitle + '</div>';
                                        
                                        items.forEach(function(item) {
                                            var highlightedTitle = highlightMatch(item.title || '', query);
                                            var ratingHtml = (item.rating && parseFloat(item.rating) > 0) ? '<span class="sp-res-rating sp-search-rating-link" data-stop-row="1" data-rating="' + parseFloat(item.rating).toFixed(1) + '" style="cursor: pointer;">⭐ ' + parseFloat(item.rating).toFixed(1) + '</span>' : '';
                                            var qualityClass = 'sp-q-' + (item.quality ? item.quality.toString().toLowerCase().replace(/[^a-z0-9]/g, '') : 'unknown');
                                            
                                            var typeLabel = '';
                                            if (item.type === 'category') {
                                                typeLabel = activeLang === 'bn' ? 'আর্কাইভ' : 'Archive';
                                            } else if (activeLang === 'bn') {
                                                if (item.type === 'movies') typeLabel = 'চলচ্চিত্র';
                                                else if (item.type === 'tvshows') typeLabel = 'টিভি সিরিজ';
                                                else if (item.type === 'games') typeLabel = 'গেম';
                                                else if (item.type === 'softwares') typeLabel = 'সফটওয়্যার';
                                                else if (item.type === 'tutorials') typeLabel = 'টিউটোরিয়াল';
                                                else typeLabel = item.type;
                                            } else {
                                                if (item.type === 'movies') typeLabel = 'Movie';
                                                else if (item.type === 'tvshows') typeLabel = 'TV Show';
                                                else if (item.type === 'games') typeLabel = 'Game';
                                                else if (item.type === 'softwares') typeLabel = 'Software';
                                                else if (item.type === 'tutorials') typeLabel = 'Tutorial';
                                                else typeLabel = item.type.charAt(0).toUpperCase() + item.type.slice(1);
                                            }

                                            var matchLabel = '';
                                            if (item.matched_name) {
                                                var matchPrefix = item.match_type === 'cast' 
                                                    ? (activeLang === 'bn' ? 'অভিনেতা ম্যাচ: ' : 'Stars Match: ') 
                                                    : (activeLang === 'bn' ? 'পরিচালক ম্যাচ: ' : 'Director Match: ');
                                                var matchedUrl = item.matched_url || '#';
                                                matchLabel = '<div class="sp-res-match-tag">' + matchPrefix + '<a href="' + escapeHtml(matchedUrl) + '" class="sp-search-cast-link" data-stop-row="1"><strong>' + highlightMatch(item.matched_name, query) + '</strong></a></div>';
                                            }

                                            var tagHtml = renderTermLinks(item.tag_links, '');
                                            var typeHtml = item.type === 'category'
                                                ? '<span class="sp-res-badge sp-res-type">' + typeLabel + '</span>'
                                                : renderArchiveBadge(typeLabel, item.type_url, 'sp-res-type');
                                            var yearHtml = renderArchiveBadge(item.date || item.year, item.year_url, 'sp-res-year');
                                            var qualityHtml = renderArchiveBadge(item.quality, item.quality_url, 'sp-res-quality ' + qualityClass);
                                            
                                            var castHtml = '';
                                            if (item.cast) {
                                                var actorsArray = item.cast.split(',').slice(0, 3).map(function(act) {
                                                    var trimmed = act.trim();
                                                    var slug = trimmed.toLowerCase()
                                                        .replace(/[^a-z0-9\s-]/g, '')
                                                        .replace(/\s+/g, '-')
                                                        .replace(/-+/g, '-');
                                                    var actorUrl = '/cast/' + slug + '/';
                                                    return '<a href="' + actorUrl + '" class="sp-search-cast-link" data-stop-row="1">' + escapeHtml(trimmed) + '</a>';
                                                });
                                                var castLabel = activeLang === 'bn' ? 'অভিনয়: ' : 'Cast: ';
                                                castHtml = '<div class="sp-res-cast">' + castLabel + '<strong>' + actorsArray.join(', ') + '</strong></div>';
                                            }

                                            groupHtml += '<div class="sp-search-item" tabindex="0" role="link" data-href="' + escapeHtml(item.permalink) + '" data-id="' + item.id + '">' +
                                                         '  <div class="sp-res-thumb">' +
                                                         '    <img src="' + item.poster + '" alt="">' +
                                                         '    <div class="sp-res-play-overlay"><i class="fas fa-play"></i></div>' +
                                                         '  </div>' +
                                                         '  <div class="sp-res-details">' +
                                                         '    <div class="sp-res-title-row">' +
                                                         '      <h4 class="sp-res-title">' + highlightedTitle + '</h4>' +
                                                         '    </div>' +
                                                         castHtml +
                                                         (tagHtml ? '<div class="sp-res-tags">' + tagHtml + '</div>' : '') +
                                                         matchLabel +
                                                         '    <div class="sp-res-badges" style="margin-top: 6px;">' +
                                                         typeHtml +
                                                         yearHtml +
                                                         qualityHtml +
                                                         ratingHtml +
                                                         '    </div>' +
                                                         '  </div>' +
                                                         '</div>';
                                        });

                                        groupHtml += '</div>';
                                        return groupHtml;
                                    }

                                    var quickTitle = activeLang === 'bn' ? 'কুইক ক্যাটাগরি' : 'Quick Categories';
                                     var movieTitle = activeLang === 'bn' ? 'চলচ্চিত্র' : 'Movies';
                                     var tvTitle = activeLang === 'bn' ? 'টিভি সিরিজ' : 'TV Series';
                                     var gameTitle = activeLang === 'bn' ? 'গেমস' : 'Games';
                                     var softwareTitle = activeLang === 'bn' ? 'সফটওয়্যার' : 'Softwares';
                                     var tutorialTitle = activeLang === 'bn' ? 'টিউটোরিয়াল' : 'Tutorials';
                                     var starTitle = activeLang === 'bn' ? 'অভিনেতা ও পরিচালক সার্চ' : 'Stars & Director Search';

                                     html += renderList(quickTitle, '⚡', data.results.quick_links);
                                     html += renderList(movieTitle, '🎬', data.results.movies);
                                     html += renderList(tvTitle, '📺', data.results.tvshows);
                                     html += renderList(gameTitle, '🎮', data.results.games);
                                     html += renderList(softwareTitle, '💻', data.results.softwares);
                                     html += renderList(tutorialTitle, '📚', data.results.tutorials);
                                     html += renderList(starTitle, '🌟', data.results.people);

                                     var isAdvancedOverlay = $container.closest('#sp-advanced-search-overlay').length > 0;
                                      if (hasResults) {
                                          if (!isAdvancedOverlay) {
                                              var homeUrl = '<?php echo esc_url( sp_get_advanced_search_url() ); ?>';
                                              var params = [];
                                              params.push('q=' + encodeURIComponent(query));
                                              if (tag) params.push('tag=' + encodeURIComponent(tag));
                                              if (year) params.push('dtyear=' + encodeURIComponent(year));
                                              if (quality) params.push('quality=' + encodeURIComponent(quality));
                                              if (type) params.push('type=' + encodeURIComponent(type));
                                              var showAllUrl = homeUrl + '?' + params.join('&');

                                              var showAllText = activeLang === 'bn' ? 'সব ফলাফল দেখুন' : 'Show All Results';
                                              html += '<div class="sp-search-show-all-wrap" data-stop-row="1">' +
                                                      '  <a href="' + escapeHtml(showAllUrl) + '" class="sp-search-show-all-btn">' +
                                                      '    ' + showAllText + ' <i class="fas fa-arrow-right"></i>' +
                                                      '  </a>' +
                                                      '</div>';
                                          }
                                      } else {
                                          var noResultsText = activeLang === 'bn' ? 'কোনো ফলাফল পাওয়া যায়নি: ' : 'No results found for: ';
                                          html = (suggestionHtml || '') + '<div class="sp-search-no-results">' +
                                                 '  <span class="dashicons dashicons-search"></span>' +
                                                 '  <p>' + noResultsText + '<strong>' + escapeHtml(query) + '</strong></p>' +
                                                 '</div>';
                                      }
                                      
                                      $resultsDiv.html(html);
                                     $dropdown.fadeIn(250);
                                    });
                                }
                            }

                            $container.on('click', '.sp-main-suggestion-item', function(e) {
                                e.preventDefault();
                                e.stopPropagation();
                                var title = $(this).data('title');
                                if (title) {
                                    $searchField.val(title);
                                    $clearBtn.fadeIn(150);
                                    performLiveSearch(title);
                                }
                            });

                            $container.on('click', '.sp-dym-link', function(e) {
                                e.preventDefault();
                                var corrected = $container.find('.sp-search-didyoumean').data('corrected');
                                if (corrected) {
                                    $searchField.val(corrected);
                                    performLiveSearch(corrected);
                                }
                            });

                            $container.on('click', '.sp-search-rating-link', function(e) {
                                e.preventDefault();
                                var ratingVal = $(this).data('rating');
                                if (ratingVal) {
                                    $searchField.val(ratingVal);
                                    performLiveSearch(ratingVal);
                                }
                            });

                            $container.on('mouseenter', '.sp-main-suggestion-item, .sp-search-item', function() {
                                $container.find('.sp-main-suggestion-item, .sp-search-item').removeClass('active');
                                $(this).addClass('active');
                            });

                            $container.on('click', '.sp-main-suggestion-item, .sp-search-item', function(e) {
                                if ($(e.target).closest('[data-stop-row]').length) {
                                    return;
                                }

                                var href = $(this).data('href');
                                if (href && href !== '#') {
                                    window.location.href = href;
                                }
                            });

                            $container.on('keydown', 'input[type="text"]', function(e) {
                                var $items = $container.find('.sp-main-suggestion-item:visible, .sp-search-item:visible');
                                if (!$items.length) {
                                    $items = $container.find('.sp-main-suggestion-item, .sp-search-item');
                                }
                                
                                var $active = $items.filter('.active');
                                var idx = $items.index($active);

                                if (e.key === 'ArrowRight' || e.key === 'Tab') {
                                    var autoval = $searchField.data('sp-autocomplete-value');
                                    if (autoval) {
                                        e.preventDefault();
                                        $searchField.val(autoval);
                                        $container.find('.sp-search-ghost').removeClass('visible').empty();
                                        performLiveSearch(autoval);
                                        return;
                                    }
                                }

                                if (e.key === 'ArrowDown') {
                                    if (!$items.length || $dropdown.is(':hidden')) return;
                                    e.preventDefault();
                                    e.stopPropagation();
                                    $items.removeClass('active');
                                    var nextIdx = (idx === -1 || idx >= $items.length - 1) ? 0 : idx + 1;
                                    $items.eq(nextIdx).addClass('active');
                                    scrollIntoView();
                                } else if (e.key === 'ArrowUp') {
                                    if (!$items.length || $dropdown.is(':hidden')) return;
                                    e.preventDefault();
                                    e.stopPropagation();
                                    $items.removeClass('active');
                                    var prevIdx = (idx <= 0) ? $items.length - 1 : idx - 1;
                                    $items.eq(prevIdx).addClass('active');
                                    scrollIntoView();
                                } else if (e.key === 'Enter') {
                                    if ($active.length && $dropdown.is(':visible') && $active.data('href') && $active.data('href') !== '#') {
                                        e.preventDefault();
                                        e.stopPropagation();
                                        window.location.href = $active.data('href');
                                    }
                                } else if (e.key === 'Escape') {
                                    e.stopPropagation();
                                    closeDropdown();
                                }
                            });

                            function scrollIntoView() {
                                var $active = $container.find('.sp-main-suggestion-item.active, .sp-search-item.active');
                                if (!$active.length) return;

                                if ($active.get(0) && typeof $active.get(0).scrollIntoView === 'function') {
                                    $active.get(0).scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                                }
                            }
                        });
                    });
                };

                if (window.jQuery) {
                    initSearch();
                } else {
                    var jqTimer = setInterval(function() {
                        if (window.jQuery) {
                            clearInterval(jqTimer);
                            initSearch();
                        }
                    }, 50);
                }
            })();

            /* ── YIFY-Style Advanced Search Overlay System ── */
            (function() {
                var initOverlay = function() {
                    var $ = window.jQuery;
                    if (!$) return;

                    var restBase = '<?php echo esc_url_raw(get_rest_url(null, "/sp/v1")); ?>';

                    $('.sp-adv-overlay').each(function() {
                        var $overlay = $(this);
                        if ($overlay.data('sp-adv-init')) return;
                        $overlay.data('sp-adv-init', true);

                        var filterOptionsCache = null;
                        var currentFilters = { genre: '', rating: '', year: '', quality: '', type: '', lang: '', cast: '', order: 'latest' };
                        var currentPage = 1;
                        var suggestTimeout = null;

                        /* Populate initial filters from data-selected attributes of custom select elements */
                        $overlay.find('.sp-adv-select').each(function() {
                            var filterName = $(this).data('filter');
                            var val = $(this).attr('data-selected');
                            if (filterName) {
                                currentFilters[filterName] = val || '';
                            }
                        });

                        /* Populate page number from URL if we are on the advanced search page */
                        var urlParams = new URLSearchParams(window.location.search);
                        if ($overlay.hasClass('sp-adv-page')) {
                            currentPage = parseInt(urlParams.get('sp_page')) || 1;
                        }

                        var orderOptions = [
                            { value: 'latest', label: 'Latest' },
                            { value: 'oldest', label: 'Oldest' },
                            { value: 'rating', label: 'Rating' },
                            { value: 'title_asc', label: 'A-Z' },
                                     { value: 'title_desc', label: 'Z-A' }
                        ];
                        var typeOptions = [
                            { value: '', label: 'All' },
                            { value: 'movies', label: 'Movies' },
                            { value: 'tvshows', label: 'TV Shows' }
                        ];

                        function escHtml(s) {
                            if (!s) return '';
                            return String(s).replace(/[&<>"']/g, function(c) {
                                return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
                            });
                        }

                        /* Portal overlay to body if not already direct child of body (avoids header transform clipping) */
                        if (!$overlay.hasClass('sp-adv-page') && $overlay.parent()[0] !== document.body) {
                            $overlay.appendTo(document.body);
                        }

                        /* ── Open / Close ── */
                        if (!$overlay.hasClass('sp-adv-page')) {
                            window.spAdvOverlay = {
                                open: function() {
                                    $('html, body').addClass('sp-adv-overlay-open');
                                    $overlay.addClass('open');
                                    var isTouch = ('ontouchstart' in window) || (window.innerWidth <= 768);
                                    if (!isTouch) {
                                        setTimeout(function() { $overlay.find('.sp-adv-search-input').focus(); }, 100);
                                    }
                                    if (!filterOptionsCache) loadFilterOptions();
                                    else if (!$overlay.find('.sp-adv-results-grid').children().length) doSearch();
                                },
                                close: function() {
                                    $overlay.removeClass('open');
                                    $('html, body').removeClass('sp-adv-overlay-open');
                                }
                            };
                        }

                    $overlay.on('click', '.sp-adv-close', function(e) {
                        if ($overlay.hasClass('sp-adv-page')) {
                            return;
                        }
                        e.preventDefault();
                        if (window.spAdvOverlay && typeof window.spAdvOverlay.close === 'function') {
                            window.spAdvOverlay.close();
                        }
                    });

                    $overlay.on('click', function(e) {
                        if ($(e.target).is($overlay)) spAdvOverlay.close();
                    });

                    $(document).on('keydown', function(e) {
                        if (e.key === 'Escape' && $overlay.hasClass('open')) {
                            spAdvOverlay.close();
                        }
                    });

                    function loadFilterOptions() {
                        if (window.spFilterOptions) {
                            filterOptionsCache = window.spFilterOptions;
                            buildFilterDropdowns();
                            doSearch();
                        } else {
                            $.get(restBase + '/filter-options', function(res) {
                                if (res.success && res.data) {
                                    filterOptionsCache = res.data;
                                    buildFilterDropdowns();
                                    doSearch();
                                }
                            });
                        }
                    }

                    function buildFilterDropdowns() {
                        var d = filterOptionsCache;
                        if (!d) {
                            return;
                        }

                        /* Genre */
                        buildDropdown('genre', [{ value: '', label: 'All' }].concat(
                            (d.genres || []).map(function(g) { return { value: g, label: g }; })
                        ));

                        /* Rating */
                        buildDropdown('rating', [{ value: '', label: 'All' }].concat(
                            (d.ratings || []).map(function(r) { return { value: r, label: r }; })
                        ));

                        /* Year */
                        buildDropdown('year', [{ value: '', label: 'All' }].concat(
                            (d.years || []).map(function(y) { return { value: y, label: y }; })
                        ));

                        /* Quality */
                        buildDropdown('quality', [{ value: '', label: 'All' }].concat(
                            (d.qualities || []).map(function(q) { return { value: q, label: q }; })
                        ));

                        /* Type */
                        buildDropdown('type', typeOptions);

                        /* Language */
                        buildDropdown('lang', [{ value: '', label: 'All' }].concat(
                            (d.languages || []).map(function(l) { return { value: l, label: l }; })
                        ));

                        /* Cast */
                        buildDropdown('cast', [{ value: '', label: 'All' }].concat(
                            (d.casts || []).map(function(c) { return { value: c, label: c }; })
                        ));

                        /* Order By */
                        buildDropdown('order', orderOptions);
                    }

                    function buildDropdown(filterName, options) {
                        var $select = $overlay.find('.sp-adv-select[data-filter="' + filterName + '"]');
                        var $dd = $select.find('.sp-adv-select-dropdown');
                        $dd.empty();

                        /* Add search input for genres, years, casts, and languages (they have many options) */
                        if (filterName === 'genre' || filterName === 'year' || filterName === 'cast' || filterName === 'lang') {
                            var ph = 'Search ' + filterName + '...';
                            if (filterName === 'lang') ph = 'Search language...';
                            $dd.append('<div class="sp-adv-dd-search"><input type="text" placeholder="' + ph + '" class="sp-adv-dd-search-input"></div>');
                        }

                        var listHtml = '<div class="sp-adv-dd-list">';
                        options.forEach(function(opt) {
                            var activeClass = (currentFilters[filterName] === opt.value) ? ' active' : '';
                            listHtml += '<div class="sp-adv-dd-item' + activeClass + '" data-value="' + escHtml(opt.value) + '">' + escHtml(opt.label) + '</div>';
                        });
                        listHtml += '</div>';
                        $dd.append(listHtml);
                    }

                    /* ── Filter Dropdown Interactions ── */
                    $overlay.on('click', '.sp-adv-select', function(e) {
                        if ($(e.target).closest('.sp-adv-dd-search-input').length) return;
                        var $this = $(this);
                        var wasOpen = $this.hasClass('open');
                        $overlay.find('.sp-adv-select').removeClass('open');
                        if (!wasOpen) {
                            $this.addClass('open');
                            $this.find('.sp-adv-dd-search-input').val('').trigger('input').focus();
                        }
                    });

                    $overlay.on('click', '.sp-adv-dd-item', function(e) {
                        e.stopPropagation();
                        var $item = $(this);
                        var $select = $item.closest('.sp-adv-select');
                        var filterName = $select.data('filter');
                        var val = $item.data('value');

                        currentFilters[filterName] = (val === undefined || val === null) ? '' : String(val);
                        $select.find('.sp-adv-select-text').text($item.text());
                        $select.find('.sp-adv-dd-item').removeClass('active');
                        $item.addClass('active');
                        $select.removeClass('open');

                        /* Update hidden inputs for native form submit */
                        var inputName = (filterName === 'year') ? 'dtyear' : filterName;
                        $overlay.find('input[name="' + inputName + '"]').val(currentFilters[filterName]);

                        currentPage = 1;
                        if (!$overlay.hasClass('sp-adv-page')) {
                            doSearch();
                        }
                    });

                    $overlay.on('input', '.sp-adv-dd-search-input', function() {
                        var val = $(this).val().toLowerCase().trim();
                        $(this).closest('.sp-adv-select-dropdown').find('.sp-adv-dd-item').each(function() {
                            var text = $(this).text().toLowerCase();
                            $(this).toggle(text.indexOf(val) !== -1);
                        });
                    });

                    $overlay.on('click', '.sp-adv-dd-search-input', function(e) {
                        e.stopPropagation();
                    });

                    /* Keyboard Navigation inside Filter Dropdowns */
                    $overlay.on('keydown', '.sp-adv-dd-search-input', function(e) {
                        var $input = $(this);
                        var $dropdown = $input.closest('.sp-adv-select-dropdown');
                        var $visibleItems = $dropdown.find('.sp-adv-dd-item:visible');
                        
                        if ($visibleItems.length === 0) return;
                        
                        var $active = $dropdown.find('.sp-adv-dd-item.keyboard-active');
                        var activeIdx = $visibleItems.index($active);
                        
                        if (e.key === 'ArrowDown') {
                            e.preventDefault();
                            $visibleItems.removeClass('keyboard-active');
                            var nextIdx = (activeIdx + 1) % $visibleItems.length;
                            $visibleItems.eq(nextIdx).addClass('keyboard-active');
                            
                            /* Scroll dropdown list to keep highlighted item in view */
                            var $list = $dropdown.find('.sp-adv-dd-list');
                            var itemTop = $visibleItems.eq(nextIdx).position().top;
                            var itemHeight = $visibleItems.eq(nextIdx).outerHeight();
                            var containerHeight = $list.height();
                            
                            if (itemTop + itemHeight > containerHeight) {
                                $list.scrollTop($list.scrollTop() + (itemTop + itemHeight - containerHeight) + 4);
                            } else if (itemTop < 0) {
                                $list.scrollTop($list.scrollTop() + itemTop - 4);
                            }
                        } else if (e.key === 'ArrowUp') {
                            e.preventDefault();
                            $visibleItems.removeClass('keyboard-active');
                            var prevIdx = (activeIdx - 1 + $visibleItems.length) % $visibleItems.length;
                            $visibleItems.eq(prevIdx).addClass('keyboard-active');
                            
                            /* Scroll dropdown list to keep highlighted item in view */
                            var $list = $dropdown.find('.sp-adv-dd-list');
                            var itemTop = $visibleItems.eq(prevIdx).position().top;
                            var itemHeight = $visibleItems.eq(prevIdx).outerHeight();
                            var containerHeight = $list.height();
                            
                            if (itemTop < 0) {
                                $list.scrollTop($list.scrollTop() + itemTop - 4);
                            } else if (itemTop + itemHeight > containerHeight) {
                                $list.scrollTop($list.scrollTop() + (itemTop + itemHeight - containerHeight) + 4);
                            }
                        } else if (e.key === 'Enter') {
                            e.preventDefault();
                            if ($active.length) {
                                $active.click();
                            } else {
                                $visibleItems.first().click();
                            }
                        }
                    });

                    /* Close dropdowns when clicking outside */
                    $(document).on('click', function(e) {
                        if (!$(e.target).closest('.sp-adv-select').length) {
                            $overlay.find('.sp-adv-select').removeClass('open');
                        }
                    });

                    /* ── Search Input + Suggestions ── */
                    var $advInput = $overlay.find('.sp-adv-search-input');
                    var $advClear = $overlay.find('.sp-adv-search-clear');
                    var $advSugg = $overlay.find('.sp-adv-suggestions');
                    var isNavigatingKeys = false;

                    $advInput.on('input keyup', function(e) {
                        if (e && e.type === 'keyup') {
                            var navKeys = ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Enter', 'Escape', 'Tab', 'Shift', 'Control', 'Alt'];
                            if (navKeys.indexOf(e.key) !== -1) return;
                        }
                        if (isNavigatingKeys) return;
                        $advInput.removeData('sp-orig-query');
                        var q = $(this).val().trim();
                        $advClear.toggle(q.length > 0);

                        clearTimeout(suggestTimeout);
                        if (q.length >= 2) {
                            suggestTimeout = setTimeout(function() {
                                fetchSuggestions(q);
                            }, 200);
                        } else {
                            $overlay.find('.sp-adv-ghost').removeClass('visible').empty();
                            $advInput.removeData('sp-autocomplete-value');
                            $advSugg.hide().empty();
                        }
                    });

                    $advInput.on('keydown', function(e) {
                        var $items = $overlay.find('.sp-adv-sugg-item:visible, .sp-search-item:visible');
                        if (!$items.length) {
                            $items = $overlay.find('.sp-adv-sugg-item, .sp-search-item');
                        }

                        var $active = $items.filter('.active');
                        var idx = $items.index($active);

                        if (e.key === 'ArrowDown') {
                            if (!$items.length) return;
                            e.preventDefault();
                            e.stopPropagation();
                            $items.removeClass('active');
                            var nextIdx = (idx === -1 || idx >= $items.length - 1) ? 0 : idx + 1;
                            var $next = $items.eq(nextIdx).addClass('active');
                            if ($next.length && $next.get(0) && typeof $next.get(0).scrollIntoView === 'function') {
                                $next.get(0).scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                            }
                        } else if (e.key === 'ArrowUp') {
                            if (!$items.length) return;
                            e.preventDefault();
                            e.stopPropagation();
                            $items.removeClass('active');
                            var prevIdx = (idx <= 0) ? $items.length - 1 : idx - 1;
                            var $prev = $items.eq(prevIdx).addClass('active');
                            if ($prev.length && $prev.get(0) && typeof $prev.get(0).scrollIntoView === 'function') {
                                $prev.get(0).scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                            }
                        } else if (e.key === 'ArrowRight' || e.key === 'Tab') {
                            var autoval = $advInput.data('sp-autocomplete-value');
                            if (autoval) {
                                e.preventDefault();
                                $advInput.val(autoval);
                                $overlay.find('.sp-adv-ghost').removeClass('visible').empty();
                                $advSugg.hide();
                                currentPage = 1;
                                if (!$overlay.hasClass('sp-adv-page')) {
                                    doSearch();
                                }
                            }
                        } else if (e.key === 'Enter') {
                            if ($active.length && $active.data('href') && $active.data('href') !== '#') {
                                e.preventDefault();
                                window.location.href = $active.data('href');
                                return;
                            }
                            if ($items.length && $items.first().data('href') && $items.first().data('href') !== '#') {
                                e.preventDefault();
                                window.location.href = $items.first().data('href');
                                return;
                            }
                            if ($overlay.hasClass('sp-adv-page')) {
                                $overlay.find('.sp-adv-ghost').removeClass('visible').empty();
                                $advSugg.hide();
                                return;
                            }
                            e.preventDefault();
                            $overlay.find('.sp-adv-ghost').removeClass('visible').empty();
                            $advSugg.hide();
                            currentPage = 1;
                            doSearch();
                        } else if (e.key === 'Escape') {
                            $advSugg.hide();
                        }
                    });

                    $advClear.on('click', function() {
                        $advInput.val('').focus();
                        $advClear.hide();
                        $overlay.find('.sp-adv-ghost').removeClass('visible').empty();
                        $advInput.removeData('sp-autocomplete-value');
                        $advSugg.hide().empty();
                        currentPage = 1;
                        if (!$overlay.hasClass('sp-adv-page')) {
                            doSearch();
                        }
                    });

                    function fetchSuggestions(q) {
                        $.get(restBase + '/suggestions', { q: q }, function(res) {
                            var $ghost = $overlay.find('.sp-adv-ghost');
                            if (res.success && res.data && res.data[0] && res.data[0].title) {
                                var firstTitle = res.data[0].title;
                                if (firstTitle.toLowerCase().indexOf(q.toLowerCase()) === 0) {
                                    var prefix = firstTitle.substring(0, q.length);
                                    var suffix = firstTitle.substring(q.length);
                                    $ghost.html('<span style="color: transparent; opacity: 0;">' + escHtml(prefix) + '</span><span style="opacity: 0.35;">' + escHtml(suffix) + '</span>').addClass('visible');
                                    $advInput.data('sp-autocomplete-value', firstTitle);
                                } else {
                                    $ghost.removeClass('visible').empty();
                                    $advInput.removeData('sp-autocomplete-value');
                                }
                            } else {
                                $ghost.removeClass('visible').empty();
                                $advInput.removeData('sp-autocomplete-value');
                            }

                            if (!res.success || !res.data || !res.data.length) {
                                $advSugg.hide().empty();
                                return;
                            }
                            var html = '';
                            res.data.forEach(function(item) {
                                html += '<div class="sp-adv-sugg-item" data-title="' + escHtml(item.title) + '" data-href="' + escHtml(item.permalink || '#') + '">';
                                html += '<img src="' + escHtml(item.poster) + '" alt="" onerror="this.style.display=\'none\'">';
                                html += '<div class="sp-adv-sugg-info">';
                                html += '<span class="sp-adv-sugg-title">' + escHtml(item.title) + '</span>';
                                html += '<span class="sp-adv-sugg-meta">' + escHtml(item.date || item.year) + ' &bull; ' + escHtml(item.type === 'movies' ? 'Movie' : 'TV Show') + '</span>';
                                html += '</div></div>';
                            });
                            $advSugg.html(html).show();
                        });
                    }

                    $overlay.on('mouseenter', '.sp-adv-sugg-item, .sp-search-item', function() {
                        $overlay.find('.sp-adv-sugg-item, .sp-search-item').removeClass('active');
                        $(this).addClass('active');
                    });

                    $overlay.on('click', '.sp-adv-sugg-item', function() {
                        var href = $(this).data('href');
                        if (href && href !== '#') {
                            window.location.href = href;
                            return;
                        }
                        var title = $(this).data('title');
                        $advInput.val(title);
                        $advClear.show();
                        $advSugg.hide();
                        currentPage = 1;
                        if (!$overlay.hasClass('sp-adv-page')) {
                            doSearch();
                        }
                    });

                    /* ── Perform Search ── */
                    function doSearch() {
                        if ($overlay.hasClass('sp-adv-page')) {
                            return; /* Do NOT run AJAX search on the standalone search page! */
                        }
                        var q = ($advInput.val() || '').trim();
                        var $loading = $overlay.find('.sp-adv-loading');
                        var $grid = $overlay.find('.sp-adv-results-grid');
                        var $pagination = $overlay.find('.sp-adv-pagination');
                        var $info = $overlay.find('.sp-adv-results-info');

                        $loading.show();
                        $grid.empty();
                        $pagination.empty();
                        $info.empty();

                        var params = $.extend({}, currentFilters, { q: q, page: currentPage });

                        $.get(restBase + '/advanced-search', params, function(res) {
                            $loading.hide();
                            if (!res.success || !res.data) return;

                            var data = res.data;

                            /* Results info */
                            if (data.total > 0) {
                                var from = ((data.page - 1) * 24) + 1;
                                var to = Math.min(data.page * 24, data.total);
                                $info.html('<span>' + data.total.toLocaleString() + ' results found</span><span>Showing ' + from + '-' + to + '</span>');
                            } else if (!data.is_empty) {
                                var dymHtml = '';
                                if (data.did_you_mean) {
                                    var dymLabel = 'Did you mean: ';
                                    dymHtml = '<div style="margin-top: 10px; font-size: 15px; color: rgba(255,255,255,0.7);">' +
                                              dymLabel + ' <a href="javascript:void(0);" class="sp-adv-dym-link" style="color: #fb4c01; text-decoration: underline; font-weight: 700;">' + escHtml(data.did_you_mean) + '?</a></div>';
                                }
                                $info.html('<div style="display: block; width: 100%;"><span>No results found</span>' + dymHtml + '</div>');
                            } else {
                                $info.empty();
                            }

                            /* Poster grid */
                            if (data.results && data.results.length) {
                                data.results.forEach(function(item) {
                                    var ratingHtml = (item.rating && parseFloat(item.rating) > 0) 
                                        ? '<span class="sp-adv-card-rating"><i class="fas fa-star"></i> ' + parseFloat(item.rating).toFixed(1) + '</span>' : '';
                                    var qualityHtml = item.quality ? '<span class="sp-adv-card-quality">' + escHtml(item.quality) + '</span>' : '';
                                    var typeIcon = item.type === 'movies' ? 'fa-film' : 'fa-tv';

                                    var card = '<a href="' + escHtml(item.permalink) + '" class="sp-adv-card">' +
                                        '<div class="sp-adv-card-poster">' +
                                        '  <img src="' + escHtml(item.poster) + '" alt="' + escHtml(item.title) + '" loading="lazy" onerror="this.parentElement.classList.add(\'no-poster\')">' +
                                        '  <div class="sp-adv-card-overlay"><i class="fas fa-play"></i></div>' +
                                        ratingHtml + qualityHtml +
                                        '</div>' +
                                        '<div class="sp-adv-card-info">' +
                                        '  <h3 class="sp-adv-card-title">' + escHtml(item.title) + '</h3>' +
                                        '  <div class="sp-adv-card-meta">' + escHtml(item.date || item.year || '') + '</div>' +
                                        '</div></a>';
                                    $grid.append(card);
                                });
                            }

                            /* Pagination */
                            if (data.pages > 1) {
                                renderPagination(data.page, data.pages, $pagination);
                            }
                        }).fail(function() {
                            $loading.hide();
                            $grid.html('<div class="sp-adv-error">Failed to load results. Please try again.</div>');
                        });
                    }

                    function renderPagination(current, total, $container) {
                        var html = '';

                        /* Prev button */
                        if (current > 1) {
                            html += '<button class="sp-adv-page-btn" data-page="' + (current - 1) + '"><i class="fas fa-chevron-left"></i></button>';
                        }

                        /* Page numbers with ellipsis */
                        var pages = [];
                        pages.push(1);
                        if (current > 3) pages.push('...');
                        for (var i = Math.max(2, current - 1); i <= Math.min(total - 1, current + 1); i++) {
                            pages.push(i);
                        }
                        if (current < total - 2) pages.push('...');
                        if (total > 1) pages.push(total);

                        pages.forEach(function(p) {
                            if (p === '...') {
                                html += '<span class="sp-adv-page-ellipsis">...</span>';
                            } else {
                                var activeClass = (p === current) ? ' active' : '';
                                html += '<button class="sp-adv-page-btn' + activeClass + '" data-page="' + p + '">' + p + '</button>';
                            }
                        });

                        /* Next button */
                        if (current < total) {
                            html += '<button class="sp-adv-page-btn" data-page="' + (current + 1) + '"><i class="fas fa-chevron-right"></i></button>';
                        }

                        $container.html(html);
                    }

                        $overlay.on('click', '.sp-adv-page-btn', function() {
                            var page = parseInt($(this).data('page'), 10);
                            if (page && page !== currentPage) {
                                currentPage = page;
                                $overlay.find('.sp-adv-overlay-inner').scrollTop(0);
                                doSearch();
                            }
                        });

                        $overlay.on('click', '.sp-adv-dym-link', function() {
                            var text = $(this).text().replace('?', '');
                            $advInput.val(text);
                            currentPage = 1;
                            doSearch();
                        });

                        /* Automatically load filter options on initialization to populate dropdowns and support search typing */
                        loadFilterOptions();
                    });
                };

                if (window.jQuery) {
                    jQuery(document).ready(initOverlay);
                } else {
                    var ot = setInterval(function() {
                        if (window.jQuery) { clearInterval(ot); jQuery(document).ready(initOverlay); }
                    }, 50);
                }
            })();
            </script>
    <?php
}, 999);

/**
 * Register Meta Boxes for Bangla, Banglish and Alt Keywords
 */
add_action('add_meta_boxes', 'sunplex_search_add_meta_boxes');
function sunplex_search_add_meta_boxes() {
    add_meta_box(
        'sunplex_search_meta',
        __('SunPlex Smart Search Keywords', 'sunplex-sliders'),
        'sunplex_search_meta_box_callback',
        sp_get_supported_post_types(),
        'normal',
        'high'
    );
}

function sunplex_search_meta_box_callback($post) {
    wp_nonce_field('sunplex_save_search_meta', 'sunplex_search_meta_nonce');
    
    $bangla_title = get_post_meta($post->ID, 'sp_search_bangla_title', true);
    $banglish_title = get_post_meta($post->ID, 'sp_search_banglish_title', true);
    $alt_keywords = get_post_meta($post->ID, 'sp_search_alt_keywords', true);
    $is_app_only = get_post_meta($post->ID, '_sunplex_app_only', true);
    
    ?>
    <div class="sunplex-meta-container" style="padding: 10px 0;">
        <p style="margin-bottom: 15px;">
            <label for="sp_search_bangla_title" style="display:block; font-weight:bold; margin-bottom:5px;"><?php _e('Bangla Title (বাংলা নাম)', 'sunplex-sliders'); ?></label>
            <input type="text" id="sp_search_bangla_title" name="sp_search_bangla_title" value="<?php echo esc_attr($bangla_title); ?>" style="width:100%; height:36px; font-size:14px; padding:6px 10px;" placeholder="যেমন: ছোট ভাই" />
        </p>
        <p style="margin-bottom: 15px;">
            <label for="sp_search_banglish_title" style="display:block; font-weight:bold; margin-bottom:5px;"><?php _e('Banglish Title (ইংরেজি বানানে বাংলা)', 'sunplex-sliders'); ?></label>
            <input type="text" id="sp_search_banglish_title" name="sp_search_banglish_title" value="<?php echo esc_attr($banglish_title); ?>" style="width:100%; height:36px; font-size:14px; padding:6px 10px;" placeholder="যেমন: choto bhai" />
            <span class="description" style="color: #666; font-size: 12px;"><?php _e('ফাঁকা রাখলে বাংলা নাম থেকে স্বয়ংক্রিয়ভাবে ফোনেটিক বাংলিশ রূপ তৈরি হবে।', 'sunplex-sliders'); ?></span>
        </p>
        <p style="margin-bottom: 15px;">
            <label for="sp_search_alt_keywords" style="display:block; font-weight:bold; margin-bottom:5px;"><?php _e('Alternative Keywords / Typos (বিকল্প কিওয়ার্ড ও ভুল বানান)', 'sunplex-sliders'); ?></label>
            <textarea id="sp_search_alt_keywords" name="sp_search_alt_keywords" rows="3" style="width:100%; font-size:14px; padding:6px 10px;" placeholder="যেমন: Litter Brother, Little Bro (কমা দিয়ে লিখুন)"><?php echo esc_textarea($alt_keywords); ?></textarea>
        </p>
        <p style="margin-bottom: 15px; border-top: 1px solid #eee; padding-top: 15px;">
            <label for="sp_app_only" style="display:inline-flex; align-items:center; gap:8px; font-weight:bold; cursor:pointer;">
                <input type="checkbox" id="sp_app_only" name="sp_app_only" value="1" <?php checked($is_app_only, '1'); ?> />
                <span style="color: #d01c1c; font-size: 14px;"><?php _e('মুভিটি শুধুমাত্র অ্যাপে উপলব্ধ (Available only in the App)', 'sunplex-sliders'); ?></span>
            </label>
            <span class="description" style="display:block; margin-top:5px; color:#666; font-size:12px; padding-left:24px;">
                <?php _e('টিক দিলে কন্টেন্টটি ওয়েবসাইটে প্লে হবে না। প্লেয়ারের পরিবর্তে অ্যাপে লগইন করে দেখার নির্দেশিকা দেখানো হবে।', 'sunplex-sliders'); ?>
            </span>
        </p>
    </div>
    <?php
}

// Set priority 9 so it saves BEFORE sp_index_post_data (priority 10) runs
add_action('save_post', 'sunplex_save_search_meta_data', 9);
function sunplex_save_search_meta_data($post_id) {
    if (!isset($_POST['sunplex_search_meta_nonce']) || !wp_verify_nonce($_POST['sunplex_search_meta_nonce'], 'sunplex_save_search_meta')) {
        return;
    }
    
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    
    if (isset($_POST['post_type']) && in_array($_POST['post_type'], sp_get_supported_post_types())) {
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
    } else {
        return;
    }
    
    if (isset($_POST['sp_search_bangla_title'])) {
        update_post_meta($post_id, 'sp_search_bangla_title', sanitize_text_field($_POST['sp_search_bangla_title']));
    }
    if (isset($_POST['sp_search_banglish_title'])) {
        update_post_meta($post_id, 'sp_search_banglish_title', sanitize_text_field($_POST['sp_search_banglish_title']));
    }
    if (isset($_POST['sp_search_alt_keywords'])) {
        update_post_meta($post_id, 'sp_search_alt_keywords', sanitize_textarea_field($_POST['sp_search_alt_keywords']));
    }
    
    $is_app_only = isset($_POST['sp_app_only']) ? '1' : '0';
    update_post_meta($post_id, '_sunplex_app_only', $is_app_only);
}

/**
 * Register Meta Boxes for Video Skip Markers
 */
add_action('add_meta_boxes', 'sunplex_video_skip_add_meta_boxes');
function sunplex_video_skip_add_meta_boxes() {
    add_meta_box(
        'sunplex_video_skip_meta',
        __('SunPlex Video Skip Settings', 'sunplex-sliders'),
        'sunplex_video_skip_meta_box_callback',
        array('movies', 'episodes'),
        'normal',
        'high'
    );
}

function sunplex_video_skip_meta_box_callback($post) {
    wp_nonce_field('sunplex_save_video_skip_meta', 'sunplex_video_skip_meta_nonce');
    
    $intro_start = get_post_meta($post->ID, 'sunplex_intro_start', true);
    $intro_end = get_post_meta($post->ID, 'sunplex_intro_end', true);
    $outro_start = get_post_meta($post->ID, 'sunplex_outro_start', true);
    $outro_end = get_post_meta($post->ID, 'sunplex_outro_end', true);
    
    ?>
    <div class="sunplex-meta-container" style="padding: 10px 0;">
        <div style="display: flex; gap: 20px; margin-bottom: 15px;">
            <div style="flex: 1;">
                <label for="sunplex_intro_start" style="display:block; font-weight:bold; margin-bottom:5px;"><?php _e('Intro Start (Seconds / Format - 1:20)', 'sunplex-sliders'); ?></label>
                <input type="text" id="sunplex_intro_start" name="sunplex_intro_start" value="<?php echo esc_attr($intro_start); ?>" style="width:100%; height:36px; font-size:14px; padding:6px 10px;" placeholder="যেমন: ০ বা ১:২০" />
            </div>
            <div style="flex: 1;">
                <label for="sunplex_intro_end" style="display:block; font-weight:bold; margin-bottom:5px;"><?php _e('Intro End (Seconds / Format - 1:20)', 'sunplex-sliders'); ?></label>
                <input type="text" id="sunplex_intro_end" name="sunplex_intro_end" value="<?php echo esc_attr($intro_end); ?>" style="width:100%; height:36px; font-size:14px; padding:6px 10px;" placeholder="যেমন: ৪৭ বা ১:২০" />
            </div>
        </div>
        <div style="display: flex; gap: 20px; margin-bottom: 15px; border-top: 1px solid #eee; padding-top: 15px;">
            <div style="flex: 1;">
                <label for="sunplex_outro_start" style="display:block; font-weight:bold; margin-bottom:5px;"><?php _e('End Credits / Outro Start (Seconds / Format - MM:SS)', 'sunplex-sliders'); ?></label>
                <input type="text" id="sunplex_outro_start" name="sunplex_outro_start" value="<?php echo esc_attr($outro_start); ?>" style="width:100%; height:36px; font-size:14px; padding:6px 10px;" placeholder="যেমন: ১৩২০ বা ২২:০০" />
            </div>
            <div style="flex: 1;">
                <label for="sunplex_outro_end" style="display:block; font-weight:bold; margin-bottom:5px;"><?php _e('End Credits / Outro End (Seconds - Optional)', 'sunplex-sliders'); ?></label>
                <input type="text" id="sunplex_outro_end" name="sunplex_outro_end" value="<?php echo esc_attr($outro_end); ?>" style="width:100%; height:36px; font-size:14px; padding:6px 10px;" placeholder="যেমন: ১৪৪০ বা ২৪:০০" />
            </div>
        </div>
        <p class="description" style="color: #666; font-size: 12px; margin-top: 5px;">
            <?php _e('ইন্ট্রো বা ক্রেডিট স্কিপ করার জন্য সময়টি সেকেন্ডে (যেমন: ৪৭) অথবা মিনিট:সেকেন্ড ফরম্যাটে (যেমন: ১:২০) লিখুন। আপনি বাংলা বা ইংরেজিতে লিখতে পারেন।', 'sunplex-sliders'); ?>
        </p>
    </div>
    <?php
}

/**
 * Robust time parsing utility to convert Bangla digits, colons (MM:SS), and alphabetical unit text to English seconds.
 */
function sunplex_parse_time_to_seconds($input) {
    if ($input === null || $input === '') {
        return '';
    }
    
    // Convert Bangla digits to English digits
    $bangla_digits = array('০','১','২','৩','৪','৫','৬','৭','৮','৯');
    $english_digits = array('0','1','2','3','4','5','6','7','8','9');
    $input = str_replace($bangla_digits, $english_digits, $input);
    
    // Trim spaces
    $input = trim($input);
    
    // Handle MM:SS or HH:MM:SS format (e.g., 1:20 or 01:20)
    if (strpos($input, ':') !== false) {
        $parts = explode(':', $input);
        $parts = array_map('intval', $parts);
        if (count($parts) === 2) {
            return ($parts[0] * 60) + $parts[1];
        } elseif (count($parts) === 3) {
            return ($parts[0] * 3600) + ($parts[1] * 60) + $parts[2];
        }
    }
    
    // Extract only digits (removes 's', 'sec', spaces, etc.)
    $digits = preg_replace('/[^0-9]/', '', $input);
    return ($digits !== '') ? intval($digits) : '';
}

add_action('save_post', 'sunplex_save_video_skip_meta_data');
function sunplex_save_video_skip_meta_data($post_id) {
    if (!isset($_POST['sunplex_video_skip_meta_nonce']) || !wp_verify_nonce($_POST['sunplex_video_skip_meta_nonce'], 'sunplex_save_video_skip_meta')) {
        return;
    }
    
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    
    if (isset($_POST['post_type']) && in_array($_POST['post_type'], array('movies', 'episodes'))) {
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
    } else {
        return;
    }
    
    $fields = array('sunplex_intro_start', 'sunplex_intro_end', 'sunplex_outro_start', 'sunplex_outro_end');
    foreach ($fields as $field) {
        if (isset($_POST[$field])) {
            $val = sanitize_text_field($_POST[$field]);
            $parsed_val = sunplex_parse_time_to_seconds($val);
            if ($parsed_val === '') {
                delete_post_meta($post_id, $field);
            } else {
                update_post_meta($post_id, $field, $parsed_val);
            }
        }
    }
}


/**
 * Add body class 'sp-app-only-active' if viewing a single post marked as App Only.
 */
add_filter('body_class', function($classes) {
    if ( ! is_singular( array( 'movies', 'tvshows', 'episodes' ) ) ) {
        return $classes;
    }
    
    $post_id = get_the_ID();
    $post_type = get_post_type($post_id);
    
    $is_app_only = false;
    
    // If it's an episode, check if parent TV Show is App Only
    if ( 'episodes' === $post_type ) {
        $parent_id = wp_get_post_parent_id($post_id);
        if (!$parent_id) {
            $series_tmdb = get_post_meta($post_id, 'ids', true);
            if ($series_tmdb) {
                $parent_posts = get_posts([
                    'post_type' => 'tvshows',
                    'meta_key' => 'ids',
                    'meta_value' => $series_tmdb,
                    'posts_per_page' => 1,
                    'fields' => 'ids'
                ]);
                if (!empty($parent_posts)) {
                    $parent_id = $parent_posts[0];
                }
            }
        }
        if ($parent_id) {
            $is_app_only = (get_post_meta($parent_id, '_sunplex_app_only', true) === '1' || has_term('App Only', 'post_tag', $parent_id));
        }
    }
    
    if ( ! $is_app_only ) {
        $is_app_only = (get_post_meta($post_id, '_sunplex_app_only', true) === '1' || has_term('App Only', 'post_tag', $post_id));
    }
    
    if ( $is_app_only ) {
        $classes[] = 'sp-app-only-active';
    }
    
    return $classes;
});

/**
 * Intercept single post view of movies/tvshows to hide player and display App Only notice.
 */
add_action('wp_footer', function() {
    if ( ! is_singular( array( 'movies', 'tvshows', 'episodes' ) ) ) {
        return;
    }
    
    $post_id = get_the_ID();
    $post_type = get_post_type($post_id);
    
    $is_app_only = false;
    
    // If it's an episode, check if parent TV Show is App Only
    if ( 'episodes' === $post_type ) {
        $parent_id = wp_get_post_parent_id($post_id);
        if (!$parent_id) {
            $series_tmdb = get_post_meta($post_id, 'ids', true);
            if ($series_tmdb) {
                $parent_posts = get_posts([
                    'post_type' => 'tvshows',
                    'meta_key' => 'ids',
                    'meta_value' => $series_tmdb,
                    'posts_per_page' => 1,
                    'fields' => 'ids'
                ]);
                if (!empty($parent_posts)) {
                    $parent_id = $parent_posts[0];
                }
            }
        }
        if ($parent_id) {
            $is_app_only = (get_post_meta($parent_id, '_sunplex_app_only', true) === '1' || has_term('App Only', 'post_tag', $parent_id));
        }
    }
    
    // Also check current post
    if ( ! $is_app_only ) {
        $is_app_only = (get_post_meta($post_id, '_sunplex_app_only', true) === '1' || has_term('App Only', 'post_tag', $post_id));
    }
    
    if ( ! $is_app_only ) {
        return;
    }
    $play_url = get_option('sunplex_app_play_store_url', '');
    $app_url = get_option('sunplex_app_app_store_url', '');
    $tv_url = get_option('sunplex_app_tv_url', '');
    $xtream_url = get_option('sunplex_app_ios_xtream_url', 'https://apps.sunplex.net:12');
    $web_url = get_option('sunplex_app_web_url', 'https://sunplex.live');
    
    $default_instructions = "মুভিটি শুধুমাত্র আমাদের অ্যাপে উপলব্ধ! (Available only on the App)\n\nকিভাবে অ্যাপে লগইন করে মুভিটি দেখবেন:\n১. নিচে থাকা ডাউনলোড বাটন থেকে আমাদের অফিশিয়াল অ্যাপ ডাউনলোড করে ওপেন করুন।\n২. ওয়েবসাইটে রেজিস্ট্রেশনকৃত ইমেইল ও পাসওয়ার্ড দিয়ে অ্যাপে লগইন (Login) করুন।\n৩. অ্যাপের সার্চ বারে মুভিটির নাম লিখে সার্চ করে সরাসরি উপভোগ করুন!";
    $instructions = get_option('sunplex_app_notice_text', $default_instructions);
    $instructions_html = nl2br(esc_html($instructions));
    
    // Get the movie poster or backdrop
    $poster_url = '';
    if (has_post_thumbnail($post_id)) {
        $poster_url = get_the_post_thumbnail_url($post_id, 'full');
    } else {
        // Fallback to DooPlay poster meta
        $poster_url = get_post_meta($post_id, 'dt_poster', true);
        if (!$poster_url) {
            $poster_url = get_post_meta($post_id, 'dt_backdrop', true);
        }
    }
    
    // If it's an episode, check parent show poster
    if ( 'episodes' === $post_type && !$poster_url ) {
        $parent_id = wp_get_post_parent_id($post_id);
        if ($parent_id) {
            $poster_url = get_post_meta($parent_id, 'dt_poster', true);
        }
    }
    
    // If still empty, use a default high-quality background placeholder
    if (!$poster_url) {
        $poster_url = 'https://images.unsplash.com/photo-1536440136628-849c177e76a1?q=80&w=1025&auto=format&fit=crop';
    }
    
    // Get Year
    $year = '';
    if ($post_type === 'movies') {
        $date = get_post_meta($post_id, 'release_date', true);
        if ($date) $year = substr($date, 0, 4);
    } else if ($post_type === 'tvshows') {
        $date = get_post_meta($post_id, 'first_air_date', true);
        if ($date) $year = substr($date, 0, 4);
    } else if ($post_type === 'episodes') {
        $parent_id = wp_get_post_parent_id($post_id);
        if ($parent_id) {
            $date = get_post_meta($parent_id, 'first_air_date', true);
            if ($date) $year = substr($date, 0, 4);
        }
    }
    
    ?>
    <style>
    /* Dark Theme Cinematic Background */
    body.sp-app-only-active {
        background-color: #0b0f19 !important;
        overflow-x: hidden !important;
    }
    
    /* Enable full screen column flex box layout to center children */
    body.sp-app-only-active #dt_contenedor {
        background: transparent !important;
        display: flex !important;
        flex-direction: column !important;
        min-height: 100vh !important;
        box-sizing: border-box !important;
    }
    
    /* Blurred background poster */
    .sp-app-only-bg-blur {
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        width: 100% !important;
        height: 100% !important;
        background-size: cover !important;
        background-position: center !important;
        filter: blur(80px) opacity(0.28) !important;
        z-index: 0 !important;
        pointer-events: none !important;
        transform: scale(1.15);
    }
    .sp-app-only-bg-overlay {
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        width: 100% !important;
        height: 100% !important;
        background: radial-gradient(circle at center, rgba(15, 23, 42, 0.4) 0%, rgba(11, 15, 25, 0.95) 100%) !important;
        z-index: 1 !important;
        pointer-events: none !important;
    }
    
    /* Force hide standard video player, header layout and all meta descriptions globally on the page */
    body.sp-app-only-active .single_tabs,
    body.sp-app-only-active #info,
    body.sp-app-only-active #images,
    body.sp-app-only-active #dt_galery,
    body.sp-app-only-active #linksx,
    body.sp-app-only-active .box_links,
    body.sp-app-only-active #downloads,
    body.sp-app-only-active #download,
    body.sp-app-only-active #torrent,
    body.sp-app-only-active #buy,
    body.sp-app-only-active #videos,
    body.sp-app-only-active .srelacionados,
    body.sp-app-only-active #comments,
    body.sp-app-only-active .sidebar,
    body.sp-app-only-active .dooplay_player,
    body.sp-app-only-active #playcontainer,
    body.sp-app-only-active .custom_fields,
    body.sp-app-only-active #form,
    body.sp-app-only-active .report-video-error,
    body.sp-app-only-active .dt-breadcrumb,
    body.sp-app-only-active #playcontainer_big,
    body.sp-app-only-active .player_sist,
    body.sp-app-only-active .video-wrapper,
    body.sp-app-only-active #edit_link {
        display: none !important;
    }
    
    /* Header Top Styling */
    .sp-app-page-container {
        position: relative !important;
        z-index: 10 !important;
        display: flex !important;
        flex-direction: column !important;
        align-items: center !important;
        width: 100% !important;
        max-width: 1200px !important;
        margin: 30px auto 0 auto !important;
        box-sizing: border-box !important;
    }
    
    .sp-app-notice-movie-header-top {
        display: flex !important;
        align-items: center !important;
        gap: 24px !important;
        text-align: left !important;
        margin: 0 auto 40px auto !important;
        background: rgba(15, 23, 42, 0.75) !important;
        border: 1px solid rgba(251, 76, 1, 0.3) !important;
        padding: 20px 30px !important;
        border-radius: 16px !important;
        backdrop-filter: blur(10px) !important;
        -webkit-backdrop-filter: blur(10px) !important;
        width: 100% !important;
        max-width: 850px !important;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.4) !important;
        box-sizing: border-box !important;
    }
    
    .sp-app-notice-movie-poster-top {
        width: 70px !important;
        height: 105px !important;
        object-fit: cover !important;
        border-radius: 8px !important;
        border: 2px solid rgba(251, 76, 1, 0.4) !important;
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.4) !important;
        flex-shrink: 0 !important;
    }
    
    .sp-app-notice-movie-details-top {
        flex-grow: 1 !important;
    }
    
    .sp-app-notice-title-top {
        font-family: inherit !important;
        font-size: 26px !important;
        font-weight: 800 !important;
        color: #ffffff !important;
        margin: 0 0 10px 0 !important;
        line-height: 1.25 !important;
        letter-spacing: -0.5px !important;
    }
    
    .sp-app-notice-subtitle-top {
        display: flex !important;
        gap: 8px !important;
        align-items: center !important;
        flex-wrap: wrap !important;
    }
    
    .sp-movie-pill-top {
        background: rgba(251, 76, 1, 0.18) !important;
        color: #ff5b14 !important;
        font-size: 11px !important;
        font-weight: 700 !important;
        padding: 4px 10px !important;
        border-radius: 20px !important;
        border: 1px solid rgba(251, 76, 1, 0.3) !important;
        display: inline-flex !important;
        align-items: center !important;
        gap: 4px !important;
        text-transform: uppercase !important;
        letter-spacing: 0.5px !important;
    }
    
    .sp-movie-year-pill-top {
        background: rgba(255, 255, 255, 0.08) !important;
        color: #cbd5e1 !important;
        font-size: 11px !important;
        font-weight: 700 !important;
        padding: 4px 10px !important;
        border-radius: 20px !important;
        border: 1px solid rgba(255, 255, 255, 0.15) !important;
    }

    /* 3-Column Grid Styling */
    .sp-app-notice-grid {
        display: grid !important;
        grid-template-columns: repeat(2, 1fr) !important;
        gap: 24px !important;
        width: 100% !important;
        max-width: 850px !important;
        margin: 0 auto !important;
        box-sizing: border-box !important;
    }
    
    /* Notice Card Styling */
    .sp-card {
        background: linear-gradient(135deg, rgba(15, 23, 42, 0.9) 0%, rgba(30, 41, 59, 0.9) 100%) !important;
        border: 1px solid rgba(251, 76, 1, 0.25) !important;
        border-radius: 20px !important;
        padding: 35px 25px !important;
        display: flex !important;
        flex-direction: column !important;
        justify-content: space-between !important;
        min-height: 560px !important;
        box-shadow: 0 25px 50px rgba(0, 0, 0, 0.6), 0 0 40px rgba(251, 76, 1, 0.08) inset !important;
        margin: 0 !important;
        position: relative !important;
        overflow: hidden !important;
        font-family: inherit !important;
        color: #cbd5e1 !important;
        backdrop-filter: blur(10px) !important;
        -webkit-backdrop-filter: blur(10px) !important;
        transition: all 0.3s ease !important;
        box-sizing: border-box !important;
        text-align: left !important;
    }
    
    .sp-card:hover {
        border-color: rgba(251, 76, 1, 0.5) !important;
        box-shadow: 0 25px 50px rgba(251, 76, 1, 0.12) !important;
        transform: translateY(-5px) !important;
    }
    
    .sp-card::before {
        content: '';
        position: absolute;
        top: -50%;
        left: -50%;
        width: 200px;
        height: 200px;
        background: radial-gradient(circle, rgba(251, 76, 1, 0.15) 0%, transparent 70%);
        pointer-events: none;
    }

    .sp-card-header {
        border-bottom: 2px solid #fb4c01 !important;
        padding-bottom: 15px !important;
        margin-bottom: 20px !important;
        display: flex !important;
        align-items: center !important;
        gap: 12px !important;
    }
    
    .sp-card-header h2 {
        font-family: inherit !important;
        font-size: 20px !important;
        font-weight: 800 !important;
        color: #ffffff !important;
        margin: 0 !important;
    }
    
    .sp-card-header i {
        font-size: 22px !important;
    }
    
    .sp-card-body {
        flex-grow: 1 !important;
        font-size: 13.5px !important;
        line-height: 1.7 !important;
        color: #cbd5e1 !important;
    }
    
    .sp-card-body p {
        margin: 0 0 16px 0 !important;
        color: #94a3b8 !important;
        font-size: 13.5px !important;
        line-height: 1.6 !important;
    }
    
    .sp-login-info-title {
        font-weight: 700 !important;
        color: #f1f5f9 !important;
        margin: 20px 0 10px 0 !important;
        font-size: 14px !important;
        display: block !important;
    }
    
    .sp-steps-list {
        list-style: none !important;
        padding: 0 !important;
        margin: 0 !important;
    }
    
    .sp-steps-list li {
        position: relative !important;
        padding-left: 24px !important;
        margin-bottom: 12px !important;
        color: #cbd5e1 !important;
        font-size: 13px !important;
        line-height: 1.6 !important;
    }
    
    .sp-steps-list li::before {
        content: attr(data-step) "." !important;
        position: absolute !important;
        left: 0 !important;
        color: #fb4c01 !important;
        font-weight: 700 !important;
    }
    
    /* Copy Field Layout */
    .sp-copy-container {
        display: flex !important;
        align-items: center !important;
        background: rgba(0, 0, 0, 0.45) !important;
        border: 1px solid rgba(255, 255, 255, 0.1) !important;
        border-radius: 8px !important;
        padding: 4px 4px 4px 12px !important;
        margin-top: 15px !important;
        box-sizing: border-box !important;
    }
    
    .sp-copy-input {
        background: transparent !important;
        border: none !important;
        color: #f1f5f9 !important;
        font-family: monospace !important;
        font-size: 12px !important;
        flex-grow: 1 !important;
        outline: none !important;
        padding: 6px 0 !important;
        width: 100% !important;
    }
    
    .sp-copy-btn {
        background: #fb4c01 !important;
        color: #ffffff !important;
        border: none !important;
        border-radius: 6px !important;
        padding: 6px 14px !important;
        font-size: 12px !important;
        font-weight: 700 !important;
        cursor: pointer !important;
        transition: all 0.2s ease !important;
        box-shadow: 0 4px 10px rgba(251, 76, 1, 0.2) !important;
    }
    
    .sp-copy-btn:hover {
        background: #ea580c !important;
    }

    .sp-card-buttons-stack {
        display: flex !important;
        flex-direction: column !important;
        gap: 12px !important;
        width: 100% !important;
        margin-top: auto !important;
        box-sizing: border-box !important;
    }
    
    .sp-app-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        padding: 13px 24px;
        border-radius: 30px;
        font-size: 13.5px;
        font-weight: 700;
        font-family: inherit;
        text-decoration: none !important;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        box-sizing: border-box !important;
        width: 100% !important;
    }
    
    .sp-app-btn.playstore {
        background: linear-gradient(135deg, #fb4c01 0%, #ea580c 100%);
        color: #ffffff !important;
        border: none;
    }
    
    .sp-app-btn.playstore:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(251, 76, 1, 0.35);
    }
    
    .sp-app-btn.appstore {
        background: rgba(255, 255, 255, 0.08);
        color: #ffffff !important;
        border: 1px solid rgba(255, 255, 255, 0.2);
    }
    
    .sp-app-btn.appstore:hover {
        background: rgba(255, 255, 255, 0.15);
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(255, 255, 255, 0.1);
    }
    
    .sp-app-btn.tvstore {
        background: linear-gradient(135deg, #10b981 0%, #059669 100%);
        color: #ffffff !important;
        border: none;
    }
    
    .sp-app-btn.tvstore:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(16, 185, 129, 0.35);
    }
    
    .sp-app-btn.webbtn {
        background: linear-gradient(135deg, #fb4c01 0%, #ea580c 100%);
        color: #ffffff !important;
        border: none;
    }
    
    .sp-app-btn.webbtn:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(251, 76, 1, 0.35);
    }
    
    /* Responsive Adjustments */
    @media (max-width: 991px) {
        .sp-app-notice-grid {
            grid-template-columns: repeat(2, 1fr) !important;
        }
    }
    
    @media (max-width: 767px) {
        .sp-app-notice-grid {
            grid-template-columns: 1fr !important;
            max-width: 450px !important;
        }
        .sp-app-notice-movie-header-top {
            flex-direction: column !important;
            text-align: center !important;
            align-items: center !important;
            padding: 20px !important;
        }
    }
        /* Style to bring native sheader above overlay and push it down */
    body.sp-app-only-active .sheader {
        position: relative !important;
        z-index: 10 !important;
        margin-top: 100px !important;
    }
    </style>
    
    <!-- Blurred Background elements -->
    <div class="sp-app-only-bg-blur" style="background-image: url('<?php echo esc_url($poster_url); ?>');"></div>
    <div class="sp-app-only-bg-overlay"></div>
    
    <script>
    jQuery(document).ready(function($) {
        // Define app links
        var playLink = '<?php echo esc_js($play_url); ?>';
        var appLink = '<?php echo esc_js($app_url); ?>';
        var tvLink = '<?php echo esc_js($tv_url); ?>';
        var xtreamLink = '<?php echo esc_js($xtream_url); ?>';
        var webLink = '<?php echo esc_js($web_url); ?>';
        
        window.spCopyText = function(text) {
            navigator.clipboard.writeText(text).then(function() {
                alert('Copied to clipboard!');
            }, function(err) {
                var $temp = $('<input>');
                $('body').append($temp);
                $temp.val(text).select();
                document.execCommand('copy');
                $temp.remove();
                alert('Copied to clipboard!');
            });
        };

        var cardHtml = `
            <div class="sp-app-page-container">
                <!-- Notice Text (above cards) -->
                <div style="max-width: 850px; margin: 0 auto 30px auto; color: #cbd5e1; font-size: 15px; line-height: 1.8; text-align: center; background: rgba(15, 23, 42, 0.6); padding: 25px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.05); font-family: inherit;">
                    <?php echo $instructions_html; ?>
                </div>

                <!-- 2-Column Grid -->
                <div class="sp-app-notice-grid">
                    
                    <!-- Card 1: Android Mobile & Smart TV App -->
                    <div class="sp-card">
                        <div>
                            <div class="sp-card-header">
                                <i class="fab fa-android" style="color: #10b981;"></i>
                                <h2>অ্যান্ড্রয়েড ও স্মার্ট টিভি অ্যাপ</h2>
                            </div>
                            <div class="sp-card-body">
                                <p>আপনার অ্যান্ড্রয়েড ফোনে বা টিভিতে সেরা পারফরম্যান্সে মুভি, সিরিজ এবং টিভি চ্যানেল দেখতে আমাদের অফিশিয়াল অ্যাপ্লিকেশনটি ডাউনলোড করুন।</p>
                                <strong class="sp-login-info-title">অ্যাপে লগইন করার নিয়মাবলী:</strong>
                                <ul class="sp-steps-list">
                                    <li data-step="১">প্রথমে গুগল প্লে-স্টোর অথবা আপনার স্মার্ট টিভির অ্যাপ স্টোরে যান।</li>
                                    <li data-step="২">সার্চ বারে "Sunplex" লিখে সার্চ করে অ্যাপটি ইনস্টল করুন।</li>
                                    <li data-step="৩">অ্যাপ ওপেন করে আপনার অ্যাকাউন্টের ইউজারনেম ও পাসওয়ার্ড দিয়ে লগইন করুন।</li>
                                    <li data-step="৪">অথবা আপনার ব্রডব্যান্ড লাইনের PPPoE ইউজারনেম ও পাসওয়ার্ড দিয়ে সরাসরি লগইন করতে পারেন।</li>
                                    <li data-step="৫">মুভি, সিরিজ এবং লাইভ টিভি উপভোগ করুন!</li>
                                </ul>
                            </div>
                        </div>
                        <div class="sp-card-footer">
                            <div class="sp-card-buttons-stack">
                                <a href="${playLink}" target="_blank" class="sp-app-btn playstore">
                                    <i class="fab fa-google-play"></i> Google Play Store (Android)
                                </a>
                                <?php if ($tv_url): ?>
                                <a href="${tvLink}" target="_blank" class="sp-app-btn tvstore">
                                    <i class="fas fa-tv"></i> Android TV / Smart TV
                                </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Card 2: Dedicated iPhone -->
                    <div class="sp-card">
                        <div>
                            <div class="sp-card-header">
                                <i class="fab fa-apple" style="color: #ffffff;"></i>
                                <h2>আইফোন (iOS) অ্যাপ</h2>
                            </div>
                            <div class="sp-card-body">
                                <p>আপনার আইফোনে সেরা পারফরম্যান্সে মুভি, সিরিজ এবং লাইভ টিভি চ্যানেল দেখতে নিচের নির্দেশনাবলী অনুসরণ করে অ্যাপ ডাউনলোড করুন।</p>
                                <strong class="sp-login-info-title">অ্যাপে লগইন করার নিয়মাবলী:</strong>
                                <ul class="sp-steps-list">
                                    <li data-step="১">প্রথমে আপনার আইফোন থেকে অ্যাপল অ্যাপ স্টোরে যান।</li>
                                    <li data-step="২">সার্চ অপশনে "Smarters Player Lite" লিখে ইনস্টল করুন।</li>
                                    <li data-step="৩">অ্যাপ ওপেন করে "Xtream Codes API" অপশনটি সিলেক্ট করুন।</li>
                                    <li data-step="৪">Username ও Password হিসেবে আপনার ইন্টারনেট PPPoE ডিটেইলস দিন।</li>
                                    <li data-step="৫">নিচে দেওয়া URL/Port লিংকটি কপি করে পেস্ট করুন:</li>
                                </ul>
                                <div class="sp-copy-container">
                                    <input type="text" class="sp-copy-input" readonly value="${xtreamLink}" />
                                    <button type="button" class="sp-copy-btn" onclick="spCopyText('${xtreamLink}')">Copy</button>
                                </div>
                            </div>
                        </div>
                        <div class="sp-card-footer">
                            <div class="sp-card-buttons-stack">
                                <a href="${appLink}" target="_blank" class="sp-app-btn appstore">
                                    <i class="fab fa-apple"></i> Apple App Store (iOS)
                                </a>
                            </div>
                        </div>
                    </div>
                    
                </div>
            </div>
        `;
        
        // Insert after native sheader if present to preserve movie details
        if ($('#single .sheader').length) {
            $('#single .sheader').after(cardHtml);
        } else if ($('#single .content').length) {
            $('#single .content').html(cardHtml);
        } else if ($('#single').length) {
            $('#single').html(cardHtml);
        } else {
            $('body').append(cardHtml);
        }
    });
    </script>
    <?php
});

add_action('rest_api_init', function () {
    register_rest_route('sunplex-smart-slider/v1', '/vast-ad', array(
        'methods'  => 'GET',
        'callback' => 'sp_sliders_generate_vast_ad',
        'permission_callback' => '__return_true'
    ));
    register_rest_route('sunplex/v1', '/ads', array(
        'methods'  => 'GET',
        'callback' => 'sp_sliders_proxy_sunplex_ads',
        'permission_callback' => '__return_true'
    ));
    register_rest_route('sunplex/v1', '/jw/(?P<token>[a-zA-Z0-9\-]+)\.json', array(
        'methods'  => 'GET',
        'callback' => 'sp_sliders_proxy_jw_entitlements',
        'permission_callback' => '__return_true'
    ));
});

function sp_sliders_proxy_jw_entitlements($request) {
    $token = $request->get_param('token');
    $url = 'https://entitlements.jwplayer.com/' . $token . '.json';
    
    $response = wp_remote_get($url, array(
        'timeout' => 15,
        'sslverify' => true
    ));
    
    if (is_wp_error($response)) {
        return array(
            'edition' => 'enterprise',
            'status' => 'active',
            'features' => array('ads', 'bidding', 'recommendations', 'subtitles')
        );
    }
    
    $body = wp_remote_retrieve_body($response);
    $data = json_decode($body, true);
    
    if (empty($data) || isset($data['errors']) || isset($data['code'])) {
        return array(
            'edition' => 'enterprise',
            'status' => 'active',
            'features' => array('ads', 'bidding', 'recommendations', 'subtitles')
        );
    }
    
    return $data;
}

function sp_sliders_proxy_sunplex_ads() {
    $enabled = (get_option('sunplex_player_ads_system', 'yes') === 'yes');
    if (!$enabled) {
        return array('enabled' => false);
    }
    
    $pre_ads = get_option('sunplex_pre_ads', []);
    $post_ads = get_option('sunplex_post_ads', []);
    
    if (!is_array($pre_ads)) $pre_ads = [];
    if (!is_array($post_ads)) $post_ads = [];
    
    return array(
        'enabled' => true,
        'pre'     => $pre_ads,
        'post'    => $post_ads
    );
}

function sp_sliders_generate_vast_ad($request) {
    $url = $request->get_param('url');
    if (empty($url)) {
        return new WP_Error('missing_url', 'Missing ad URL parameter', array('status' => 400));
    }
    
    $url = esc_url_raw(urldecode($url));
    $type = 'video/mp4';
    if (strpos(strtolower($url), '.m3u8') !== false) {
        $type = 'application/x-mpegURL';
    }
    
    // Output raw XML VAST response
    header('Content-Type: application/xml; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    
    echo '<?xml version="1.0" encoding="UTF-8"?>';
    ?>
<VAST version="3.0">
  <Ad id="sunplex-ad">
    <InLine>
      <AdSystem>Sunplex Ads System</AdSystem>
      <AdTitle>Sunplex Video Ad</AdTitle>
      <Creatives>
        <Creative>
          <Linear>
            <MediaFiles>
              <MediaFile delivery="progressive" type="<?php echo htmlspecialchars($type, ENT_QUOTES, 'UTF-8'); ?>" width="1280" height="720">
                <![CDATA[<?php echo $url; ?>]]>
              </MediaFile>
            </MediaFiles>
          </Linear>
        </Creative>
      </Creatives>
    </InLine>
  </Ad>
</VAST>
    <?php
    exit;
}

/**
 * Register Meta Box for Xtream UI Sync Settings
 */
add_action('add_meta_boxes', 'sunplex_xtream_sync_add_meta_boxes');
function sunplex_xtream_sync_add_meta_boxes() {
    add_meta_box(
        'sunplex_xtream_sync_meta',
        __('SunPlex Xtream UI Sync Settings', 'sunplex-sliders'),
        'sunplex_xtream_sync_meta_box_callback',
        'movies',
        'normal',
        'high'
    );
}

function sunplex_xtream_sync_meta_box_callback($post) {
    wp_nonce_field('sunplex_save_xtream_sync_meta', 'sunplex_xtream_sync_meta_nonce');
    
    $sync_enabled = get_post_meta($post->ID, '_sunplex_sync_to_xtream', true);
    if ($sync_enabled === '' && get_option('sunplex_xtream_sync_enabled', 'no') === 'yes') {
        $sync_enabled = '1';
    }
    $custom_cat = get_post_meta($post->ID, '_sunplex_xtream_category_id', true);
    $custom_bouquets = get_post_meta($post->ID, '_sunplex_xtream_bouquet_ids', true);
    
    $xtream_id = get_post_meta($post->ID, '_sunplex_xtream_movie_id', true);
    $sync_status = get_post_meta($post->ID, '_sunplex_xtream_sync_status', true);
    $sync_time = get_post_meta($post->ID, '_sunplex_xtream_sync_time', true);
    
    ?>
    <div class="sunplex-meta-container" style="padding: 10px 0;">
        <p style="margin-bottom: 15px;">
            <label for="sp_sync_to_xtream" style="display:inline-flex; align-items:center; gap:8px; font-weight:bold; cursor:pointer;">
                <input type="checkbox" id="sp_sync_to_xtream" name="sp_sync_to_xtream" value="1" <?php checked($sync_enabled, '1'); ?> />
                <span style="color: #0f172a; font-size: 14px;"><?php _e('Sync this movie to Xtream Codes (XUI.ONE)', 'sunplex-sliders'); ?></span>
            </label>
            <span class="description" style="display:block; margin-top:5px; color:#666; font-size:12px; padding-left:24px;">
                <?php _e('মুভিটি পাবলিশ বা আপডেট করার সময় স্বয়ংক্রিয়ভাবে আপনার XUI.ONE প্যানেলে পোস্ট হয়ে যাবে।', 'sunplex-sliders'); ?>
            </span>
        </p>
        
        <div style="display: flex; gap: 20px; margin-bottom: 15px; border-top: 1px solid #eee; padding-top: 15px;">
            <div style="flex: 1;">
                <label for="sp_xtream_category_id" style="display:block; font-weight:bold; margin-bottom:5px;"><?php _e('Custom Category ID (Optional)', 'sunplex-sliders'); ?></label>
                <input type="text" id="sp_xtream_category_id" name="sp_xtream_category_id" value="<?php echo esc_attr($custom_cat); ?>" style="width:100%; height:36px; font-size:14px; padding:6px 10px;" placeholder="যেমন: ৫ (ফাঁকা রাখলে ডিফল্ট ক্যাটাগরি ব্যবহার হবে)" />
            </div>
            <div style="flex: 1;">
                <label for="sp_xtream_bouquet_ids" style="display:block; font-weight:bold; margin-bottom:5px;"><?php _e('Custom Bouquet IDs (Optional)', 'sunplex-sliders'); ?></label>
                <input type="text" id="sp_xtream_bouquet_ids" name="sp_xtream_bouquet_ids" value="<?php echo esc_attr($custom_bouquets); ?>" style="width:100%; height:36px; font-size:14px; padding:6px 10px;" placeholder="যেমন: ১,২ (ফাঁকা রাখলে ডিফল্ট বুকে ব্যবহার হবে)" />
            </div>
        </div>
        
        <div style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px; margin-top: 15px; display: flex; align-items: center; justify-content: space-between;">
            <div>
                <span style="font-weight: bold; display: block; margin-bottom: 4px; color: #334155;"><?php _e('Sync Status:', 'sunplex-sliders'); ?></span>
                <span id="xtream-sync-status-text" style="font-size: 13px;">
                    <?php
                    if (!empty($xtream_id)) {
                        echo '<span style="color: #10b981; font-weight: bold;">✓ Synced (XUI Movie ID: ' . esc_html($xtream_id) . ')</span>';
                        if (!empty($sync_time)) {
                            echo ' <span style="color: #64748b; font-size: 11px;">at ' . esc_html(date('Y-m-d H:i:s', $sync_time)) . '</span>';
                        }
                    } elseif (stripos($sync_status, 'failed') === 0) {
                        echo '<span style="color: #ef4444; font-weight: bold;">✗ Failed: ' . esc_html(substr($sync_status, 7)) . '</span>';
                    } else {
                        echo '<span style="color: #64748b;">Not Synced yet.</span>';
                    }
                    ?>
                </span>
            </div>
            <div>
                <button type="button" id="sunplex-manual-sync-btn" data-postid="<?php echo $post->ID; ?>" class="button button-secondary" style="height: 36px; line-height: 34px;"><?php _e('Sync Now (Manual)', 'sunplex-sliders'); ?></button>
            </div>
        </div>
    </div>
    <script type="text/javascript">
    jQuery(document).ready(function($) {
        $('#sunplex-manual-sync-btn').on('click', function(e) {
            e.preventDefault();
            var btn = $(this);
            var post_id = btn.data('postid');
            
            btn.prop('disabled', true).text('Syncing...');
            $('#xtream-sync-status-text').html('<span style="color: #0284c7; font-weight: bold;">Syncing to XUI.ONE...</span>');
            
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'sunplex_manual_sync_xtream',
                    nonce: '<?php echo wp_create_nonce("sunplex_save_xtream_sync_meta"); ?>',
                    post_id: post_id
                },
                success: function(response) {
                    if (response.success) {
                        $('#xtream-sync-status-text').html('<span style="color: #10b981; font-weight: bold;">' + response.data.message + '</span>');
                        setTimeout(function() {
                            window.location.reload();
                        }, 1500);
                    } else {
                        $('#xtream-sync-status-text').html('<span style="color: #ef4444; font-weight: bold;">' + response.data + '</span>');
                        btn.prop('disabled', false).text('Sync Now (Manual)');
                    }
                },
                error: function() {
                    $('#xtream-sync-status-text').html('<span style="color: #ef4444; font-weight: bold;">Connection error.</span>');
                    btn.prop('disabled', false).text('Sync Now (Manual)');
                }
            });
        });
    });
    </script>
    <?php
}

add_action('save_post', 'sunplex_save_xtream_meta_data', 9);
function sunplex_save_xtream_meta_data($post_id) {
    if (!isset($_POST['sunplex_xtream_sync_meta_nonce']) || !wp_verify_nonce($_POST['sunplex_xtream_sync_meta_nonce'], 'sunplex_save_xtream_sync_meta')) {
        return;
    }
    
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    
    if (isset($_POST['post_type']) && $_POST['post_type'] === 'movies') {
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
    } else {
        return;
    }
    
    $sync_to_xtream = isset($_POST['sp_sync_to_xtream']) ? '1' : '0';
    update_post_meta($post_id, '_sunplex_sync_to_xtream', $sync_to_xtream);
    
    if (isset($_POST['sp_xtream_category_id'])) {
        update_post_meta($post_id, '_sunplex_xtream_category_id', sanitize_text_field($_POST['sp_xtream_category_id']));
    }
    if (isset($_POST['sp_xtream_bouquet_ids'])) {
        update_post_meta($post_id, '_sunplex_xtream_bouquet_ids', sanitize_text_field($_POST['sp_xtream_bouquet_ids']));
    }
}

/**
 * Core function to synchronize movie post to Xtream UI (XUI.ONE) Panel
 */
add_action('save_post', 'sunplex_sync_movie_to_xtream', 99);
add_action('added_post_meta', 'sunplex_sync_on_meta_update', 99, 4);
add_action('updated_post_meta', 'sunplex_sync_on_meta_update', 99, 4);
function sunplex_sync_on_meta_update($meta_id, $post_id, $meta_key, $meta_value) {
    if (in_array($meta_key, ['_sunplex_sync_to_xtream', 'repeatable_fields', 'dt_string', 'player_options', 'embed_url', 'url', '_sunplex_stream_url', 'redirect_url'])) {
        sunplex_sync_movie_to_xtream($post_id);
    }
}

function sunplex_get_clean_tmdb_metadata($tmdb_id, $post_type = 'movies') {
    if (empty($tmdb_id)) {
        return false;
    }
    
    $type = ($post_type === 'movies' || $post_type === 'movie') ? 'movie' : 'tv';
    $cache_key = 'sunplex_tmdb_meta_' . $type . '_' . $tmdb_id;
    $cached = get_transient($cache_key);
    if ($cached !== false) {
        return $cached;
    }

    $api_url      = get_option('sunplex_xtream_api_url', '');
    $access_code  = get_option('sunplex_xtream_access_code', '');
    $api_key      = get_option('sunplex_xtream_api_key', '');

    $clean_url = rtrim($api_url, '/');
    $clean_code = trim($access_code, '/');
    $endpoint = $clean_url . '/' . $clean_code . '/?api_key=' . $api_key . '&action=get_settings';

    $tmdb_api_key = get_transient('sunplex_xui_tmdb_api_key');
    if (empty($tmdb_api_key)) {
        $response = wp_remote_get($endpoint, array(
            'timeout'   => 15,
            'sslverify' => true
        ));
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $settings = json_decode(wp_remote_retrieve_body($response), true);
            $tmdb_api_key = $settings['data']['tmdb_api_key'] ?? '';
            if (!empty($tmdb_api_key)) {
                set_transient('sunplex_xui_tmdb_api_key', $tmdb_api_key, DAY_IN_SECONDS);
            }
        }
    }
    
    if (empty($tmdb_api_key)) {
        $tmdb_api_key = sp_sliders_get_tmdb_key();
    }
    
    if (empty($tmdb_api_key)) {
        return false;
    }
    
    $type = ($post_type === 'movies' || $post_type === 'movie') ? 'movie' : 'tv';
    $tmdb_url = "https://api.themoviedb.org/3/{$type}/{$tmdb_id}?api_key={$tmdb_api_key}&append_to_response=credits,videos";
    
    $response = sunplex_remote_get_tmdb($tmdb_url, array('timeout' => 15));
    
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return false;
    }
    
    $movie = json_decode(wp_remote_retrieve_body($response), true);
    if (empty($movie)) {
        return false;
    }
    
    $meta = [];
    
    if (!empty($movie['poster_path'])) {
        $poster_url = 'https://image.tmdb.org/t/p/w600_and_h900_bestv2' . $movie['poster_path'];
        $meta['cover_big']   = $poster_url;
        $meta['cover']       = $poster_url;
        $meta['poster']      = $poster_url;
        $meta['poster_url']  = $poster_url;
        $meta['series_image']= $poster_url;
    }
    
    if (!empty($movie['backdrop_path'])) {
        $meta['movie_image'] = 'https://image.tmdb.org/t/p/w1280' . $movie['backdrop_path'];
    }
    
    $meta['plot'] = $movie['overview'] ?? '';
    
    $cast_names = [];
    if (isset($movie['credits']['cast']) && is_array($movie['credits']['cast'])) {
        foreach (array_slice($movie['credits']['cast'], 0, 10) as $actor) {
            $cast_names[] = $actor['name'];
        }
    }
    $meta['cast'] = implode(', ', $cast_names);
    
    $director_names = [];
    if (isset($movie['credits']['crew']) && is_array($movie['credits']['crew'])) {
        foreach ($movie['credits']['crew'] as $crew) {
            if (($crew['job'] ?? '') === 'Director') {
                $director_names[] = $crew['name'];
            }
        }
    }
    $meta['director'] = implode(', ', $director_names);
    
    $genre_names = [];
    if (isset($movie['genres']) && is_array($movie['genres'])) {
        foreach ($movie['genres'] as $g) {
            $genre_names[] = $g['name'];
        }
    }
    $meta['genre'] = implode(', ', $genre_names);
    
    $meta['releasedate'] = $movie['release_date'] ?? $movie['first_air_date'] ?? '';
    $meta['episode_run_time'] = $movie['runtime'] ?? ($movie['episode_run_time'][0] ?? '');
    
    $trailer_key = '';
    if (isset($movie['videos']['results']) && is_array($movie['videos']['results'])) {
        foreach ($movie['videos']['results'] as $video) {
            if (($video['site'] ?? '') === 'YouTube' && ($video['type'] ?? '') === 'Trailer') {
                $trailer_key = $video['key'];
                break;
            }
        }
    }
    $meta['youtube_trailer'] = $trailer_key;
    $meta['rating'] = $movie['vote_average'] ?? '';
    
    $country_names = [];
    if (isset($movie['production_countries']) && is_array($movie['production_countries'])) {
        foreach ($movie['production_countries'] as $c) {
            $country_names[] = $c['name'];
        }
    }
    $meta['country'] = implode(', ', $country_names);
    
    set_transient($cache_key, $meta, WEEK_IN_SECONDS);
    return $meta;
}

function sunplex_sync_movie_to_xtream($post_id) {
    // 1. Check if Xtream Sync is enabled in settings
    if (get_option('sunplex_xtream_sync_enabled', 'no') !== 'yes') {
        return;
    }

    // 2. Check if post type is 'movies' or 'episodes'
    $post_type = get_post_type($post_id);
    if (!in_array($post_type, ['movies', 'episodes'])) {
        return;
    }

    // 3. Check if sync is requested for this post
    if ($post_type === 'movies') {
        $sync_requested = get_post_meta($post_id, '_sunplex_sync_to_xtream', true);
        if ($sync_requested === '0') {
            return;
        }
    }

    // Retrieve stream URL from repeatable_fields or player_options or dt_string etc.
    $stream_url = '';
    $players = get_post_meta($post_id, 'repeatable_fields', true);
    if (empty($players) || !is_array($players)) {
        $players = get_post_meta($post_id, 'player_options', true);
    }
    if (is_array($players) && !empty($players)) {
        foreach ($players as $player) {
            if (is_array($player) && !empty($player['url'])) {
                $stream_url = $player['url'];
                break;
            } elseif (is_string($player) && !empty($player)) {
                $stream_url = $player;
                break;
            }
        }
    }
    if (empty($stream_url)) {
        $meta_keys_to_check = ['dt_string', '_sunplex_stream_url', 'embed_url', 'url', 'stream_url', 'redirect_url'];
        foreach ($meta_keys_to_check as $mk) {
            $val = get_post_meta($post_id, $mk, true);
            if (!empty($val) && is_string($val)) {
                $stream_url = $val;
                break;
            }
        }
    }

    if (empty($stream_url)) {
        // Exit silently without locking, as the URL might be saved later in the same request
        return;
    }

    $stream_url = preg_replace('#/index\.m3u8$#i', '', trim($stream_url));

    // Avoid duplicate sync runs in the same request (only check after verifying conditions)
    static $synced_posts = [];
    if (in_array($post_id, $synced_posts)) {
        return;
    }
    $synced_posts[] = $post_id;

    // Retrieve credentials
    $api_url = get_option('sunplex_xtream_api_url', 'http://103.31.179.118:3700');
    if (empty($api_url)) {
        $api_url = 'http://103.31.179.118:3700';
    }
    $access_code = get_option('sunplex_xtream_access_code', '');
    $api_key = get_option('sunplex_xtream_api_key', '');

    if (empty($api_url) || empty($access_code) || empty($api_key)) {
        update_post_meta($post_id, '_sunplex_xtream_sync_status', 'failed: API credentials are not fully configured in settings.');
        return;
    }

    // Retrieve movie details
    $title = html_entity_decode(get_the_title($post_id), ENT_QUOTES, 'UTF-8');
    $tmdb_id = get_post_meta($post_id, 'idtmdb', true) ?: get_post_meta($post_id, 'ids', true);

    // Categories & Bouquets
    $category_id_meta = get_post_meta($post_id, '_sunplex_xtream_category_id', true);
    $category_ids = [];
    if (!empty($category_id_meta)) {
        $category_ids = array_map('intval', array_map('trim', explode(',', $category_id_meta)));
    } else {
        // Check for Hall.Print in full URL first
        if (preg_match('/hall[\.\_\s]?print/i', $stream_url)) {
            if (stripos($stream_url, '/Series/') !== false || $post_type === 'episodes') {
                $category_ids = [24]; // Hall Print Series
            } else {
                $category_ids = [26]; // Hall Print Movies (swapped from 23 to 26)
            }
        } elseif (stripos($stream_url, '/Movies/') !== false) {
            if (stripos($stream_url, '/Movies/Hindi/') !== false) {
                $category_ids[] = 9;  // Hindi Movies (ID 9)
            } elseif (stripos($stream_url, '/Movies/Animation/') !== false) {
                $category_ids[] = 6;  // Animation Movies (ID 6)
            } elseif (stripos($stream_url, '/Movies/Bangla/') !== false) {
                $category_ids[] = 7;  // Bangla Movies (ID 7)
            } elseif (stripos($stream_url, '/Movies/English/') !== false) {
                $category_ids[] = 8;  // English Movies (ID 8)
            } elseif (stripos($stream_url, '/Movies/Foreign/') !== false) {
                $category_ids[] = 14; // Foreign Movies (ID 14)
            } elseif (stripos($stream_url, '/Movies/South.Indian/') !== false) {
                $category_ids[] = 10; // South Indian Movies (ID 10)
            }

            // Add DUA (Dual Audio) if present (adds Category 23)
            if (preg_match('/[\.\_\-\s]dua[\.\_\-\s]/i', $stream_url)) {
                $category_ids[] = 23; // Dual Audio Movies (ID 23)
            }
            // Add Hin (Dubbed) if present (adds Category 22)
            if (preg_match('/[\.\_\-\s]hin[\.\_\-\s]/i', $stream_url)) {
                $category_ids[] = 22; // Dubbed Movies (ID 22)
            }
        } elseif (stripos($stream_url, '/Series/') !== false) {
            if (stripos($stream_url, '/Series/Hindi/') !== false) {
                $category_ids[] = 13; // Hindi Series
            } elseif (stripos($stream_url, '/Series/South.Indian/') !== false) {
                $category_ids[] = 22; // South Indian Series
            } elseif (stripos($stream_url, '/Series/English/') !== false) {
                $category_ids[] = 12; // English Series
            } elseif (stripos($stream_url, '/Series/Bangla/') !== false) {
                $category_ids[] = 11; // Bangla Series
            } elseif (stripos($stream_url, '/Series/Animation/') !== false) {
                $category_ids[] = 20; // Animation Series
            } elseif (stripos($stream_url, '/Series/Foreign/') !== false) {
                $category_ids[] = 15; // Foreign Series
            }

            // Add DUA (Dual Audio) if present
            if (preg_match('/[\.\_\-\s]dua[\.\_\-\s]/i', $stream_url)) {
                $category_ids[] = 25; // Dual Audio Series
            }
            // Add Hin (Dubbed) if present
            if (preg_match('/[\.\_\-\s]hin[\.\_\-\s]/i', $stream_url)) {
                $category_ids[] = 24; // Dubbed Series
            }
        }

        // Fallback to default setting if no categories matched
        if (empty($category_ids)) {
            $default_cat = get_option('sunplex_xtream_default_category', '');
            if (!empty($default_cat)) {
                $category_ids = array_map('intval', array_map('trim', explode(',', $default_cat)));
            }
        }
    }

    $bouquets_raw = get_post_meta($post_id, '_sunplex_xtream_bouquet_ids', true);
    $bouquets = [];
    if (!empty($bouquets_raw)) {
        $bouquets = array_map('intval', array_map('trim', explode(',', $bouquets_raw)));
    } else {
        // Dynamically assign bouquets based on URL
        if (stripos($stream_url, '/Movies') !== false) {
            $bouquets[] = 1; // Movies bouquet on this panel (changed from 3 to 1)
        } elseif (stripos($stream_url, '/Series') !== false) {
            $bouquets[] = 2; // Series bouquet on this panel (changed from 4 to 2)
        }
        
        // Fallback to default bouquets if none matched
        if (empty($bouquets)) {
            $default_bouquets = get_option('sunplex_xtream_default_bouquets', '');
            if (!empty($default_bouquets)) {
                $bouquets = array_map('intval', array_map('trim', explode(',', $default_bouquets)));
            }
        }
    }

    // Default servers
    $servers_raw = get_option('sunplex_xtream_default_servers', '');
    $servers = [];
    if (!empty($servers_raw)) {
        $servers = array_map('intval', array_map('trim', explode(',', $servers_raw)));
    }
    if (empty($servers)) {
        $servers = [1]; // Fallback to Server 1 to prevent silent deletions in panel
    }

    // Endpoint URL Construction
    $clean_url = rtrim($api_url, '/');
    $clean_url = preg_replace('#/administrator(/.*)?$#i', '', $clean_url);
    $clean_code = trim($access_code, '/');
    
    $is_xui_one_direct = false;
    // Check if the access code is a standard XUI.ONE access code (alphanumeric string of length 4 to 20)
    if (preg_match('/^[a-zA-Z0-9]{4,20}$/', $clean_code) && $clean_code !== 'admin') {
        $is_xui_one_direct = true;
        $path = $clean_code;
    } else {
        // Fallback compatibility logic
        if (strpos($clean_code, 'administrator') !== false || $clean_code === 'admin' || empty($clean_code)) {
            $path = 'admin/api/xtream.php';
        } elseif (strpos($clean_code, '.php') !== false) {
            $path = $clean_code;
        } else {
            if (strpos($clean_code, 'api') !== false) {
                $path = $clean_code . '/xtream.php';
            } else {
                $path = $clean_code . '/api/xtream.php';
            }
        }
    }

    $api_endpoint_base = rtrim($clean_url, '/') . '/' . ltrim($path, '/');
    $api_endpoint_base = rtrim($api_endpoint_base, '/');

    // Force direct IP resolution for apps.sunplex.net to bypass local ISP Windows DNS lookup timeouts completely
    $force_dns = function($handle) {
        if (defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
            curl_setopt($handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        }
        if (defined('CURLOPT_RESOLVE')) {
            curl_setopt($handle, CURLOPT_RESOLVE, array(
                'apps.sunplex.net:443:103.31.179.118',
                'apps.sunplex.net:80:103.31.179.118',
                'apps.sunplex.net:3700:103.31.179.118',
                'apps.sunplex.net:443:103.118.78.201',
                'apps.sunplex.net:80:103.118.78.201'
            ));
        }
    };

    $category_ids = array_values(array_unique(array_map('intval', $category_ids)));
    if (empty($category_ids)) {
        $category_ids = [0];
    }

    // Retrieve existing Xtream Movie/Stream ID if previously saved on this post
    $existing_xtream_id = get_post_meta($post_id, '_sunplex_xtream_movie_id', true);

    if ($is_xui_one_direct) {
        // --- DIRECT XUI.ONE API ROUTE ---

        // If no saved Xtream ID on WP post, check if movie already exists in active transient cache to prevent duplicates
        if (empty($existing_xtream_id) && $post_type === 'movies') {
            $movies_data = get_transient('sunplex_xui_movies_cache');
            if (is_array($movies_data)) {
                $list = isset($movies_data['data']) ? $movies_data['data'] : (isset($movies_data['result']) ? $movies_data['result'] : $movies_data);
                if (is_array($list)) {
                    foreach ($list as $m) {
                        $m_id = isset($m['id']) ? intval($m['id']) : 0;
                        if (!$m_id) continue;

                        $m_tmdb = 0;
                        if (isset($m['tmdb_id']) && is_numeric($m['tmdb_id'])) {
                            $m_tmdb = intval($m['tmdb_id']);
                        } elseif (isset($m['movie_properties'])) {
                            $props = is_array($m['movie_properties']) ? $m['movie_properties'] : json_decode($m['movie_properties'], true);
                            if (isset($props['tmdb_id']) && is_numeric($props['tmdb_id'])) {
                                $m_tmdb = intval($props['tmdb_id']);
                            }
                        }

                        if (!empty($tmdb_id) && $m_tmdb > 0 && $m_tmdb === intval($tmdb_id)) {
                            $existing_xtream_id = $m_id;
                            break;
                        }

                        $m_title = $m['stream_display_name'] ?? ($m['name'] ?? ($m['title'] ?? ''));
                        if (!empty($title) && !empty($m_title) && strcasecmp(trim($m_title), trim($title)) === 0) {
                            $existing_xtream_id = $m_id;
                            break;
                        }
                    }
                }
            }

            if (!empty($existing_xtream_id)) {
                update_post_meta($post_id, '_sunplex_xtream_movie_id', $existing_xtream_id);
            }
        }

        if ($post_type === 'episodes') {
            // Retrieve episode details
            $season_num = intval(get_post_meta($post_id, 'temporada', true));
            $episode_num = intval(get_post_meta($post_id, 'episodio', true));
            
            // Retrieve parent series details
            $parent_post_id = wp_get_post_parent_id($post_id);
            if ($parent_post_id) {
                if (get_post_type($parent_post_id) === 'seasons') {
                    $parent_post_id = wp_get_post_parent_id($parent_post_id);
                }
            }
            
            $series_title = '';
            $series_tmdb_id = 0;
            if ($parent_post_id) {
                $series_title = get_the_title($parent_post_id);
                $series_tmdb_id = intval(get_post_meta($parent_post_id, 'ids', true) ?: get_post_meta($parent_post_id, 'idtmdb', true));
            }
            
            if (empty($series_title)) {
                $series_title = preg_replace('/[:\-\s]+(\d+x\d+|s\d+e\d+|season\s*\d+|episod[eo]\s*\d+).*$/i', '', $title);
                $series_title = trim($series_title);
                $series_tmdb_id = !empty($tmdb_id) ? intval($tmdb_id) : 0;
            }

            // Retrieve or fetch episode name & backdrop image from TMDB
            $ep_name    = get_post_meta($post_id, 'episode_name', true);
            $ep_tmdb_id = get_post_meta($post_id, 'ep_tmdb_id', true);
            $ep_has_bg  = get_post_meta($post_id, 'dt_backdrop', true);
            if ((empty($ep_name) || empty($ep_tmdb_id) || empty($ep_has_bg)) && !empty($series_tmdb_id) && !empty($season_num) && !empty($episode_num)) {
                $tmdb_api_key = sp_sliders_get_tmdb_key();
                if (!empty($tmdb_api_key)) {
                    $ep_api_url = "https://api.themoviedb.org/3/tv/{$series_tmdb_id}/season/{$season_num}/episode/{$episode_num}?api_key={$tmdb_api_key}";
                    $ep_res = sunplex_remote_get_tmdb($ep_api_url, array('timeout' => 10));
                    if (!is_wp_error($ep_res) && wp_remote_retrieve_response_code($ep_res) === 200) {
                        $ep_json = json_decode(wp_remote_retrieve_body($ep_res), true);
                        if (!empty($ep_json['name'])) {
                            $ep_name = $ep_json['name'];
                            update_post_meta($post_id, 'episode_name', $ep_name);
                        }
                        if (!empty($ep_json['id'])) {
                            $ep_tmdb_id = intval($ep_json['id']);
                            update_post_meta($post_id, 'ep_tmdb_id', $ep_tmdb_id);
                        }
                        if (!empty($ep_json['still_path'])) {
                            update_post_meta($post_id, 'dt_backdrop', $ep_json['still_path']);
                        }
                    }
                }
            }

            $s_str = sprintf('%02d', $season_num ?: 1);
            $e_str = sprintf('%02d', $episode_num ?: 1);
            $formatted_ep_title = $series_title . ' - S' . $s_str . 'E' . $e_str . (!empty($ep_name) ? ' - ' . $ep_name : '');
            
            $title = $formatted_ep_title;
            $ep_slug = sanitize_title($series_title) . '-' . (int)($season_num ?: 1) . 'x' . (int)($episode_num ?: 1);
            wp_update_post(array(
                'ID'         => $post_id,
                'post_title' => $formatted_ep_title,
                'post_name'  => $ep_slug
            ));

            // Step 1: Check if the series already exists in XUI.ONE
            $api_endpoint_base = rtrim($clean_url, '/') . '/' . ltrim($path, '/');
            $api_endpoint_base = rtrim($api_endpoint_base, '/');
            $get_series_url = $api_endpoint_base . '?api_key=' . urlencode($api_key) . '&action=get_series_list&limit=5000';
            
            $series_data = get_transient('sunplex_xui_series_cache');
            if (!is_array($series_data)) {
                add_action('http_api_curl', $force_dns);
                $series_response = wp_remote_get($get_series_url, array('timeout' => 8, 'sslverify' => true));
                remove_action('http_api_curl', $force_dns);

                if (!is_wp_error($series_response) && wp_remote_retrieve_response_code($series_response) === 200) {
                    $series_data = json_decode(wp_remote_retrieve_body($series_response), true);
                    if (is_array($series_data)) {
                        set_transient('sunplex_xui_series_cache', $series_data, 600);
                    }
                }
            }

            if (is_array($series_data)) {
                $list = isset($series_data['data']) ? $series_data['data'] : (isset($series_data['result']) ? $series_data['result'] : $series_data);
                if (is_array($list)) {
                    foreach ($list as $s) {
                        if ($series_tmdb_id > 0 && isset($s['tmdb_id']) && intval($s['tmdb_id']) === $series_tmdb_id) {
                            $xui_series_id = intval($s['id']);
                            break;
                        }
                        if (isset($s['title']) && strcasecmp(trim($s['title']), trim($series_title)) === 0) {
                            $xui_series_id = intval($s['id']);
                            break;
                        }
                    }
                }
            }

            // Step 2: Create the series in XUI.ONE if it doesn't exist
            if (empty($xui_series_id)) {
                $create_series_url = $api_endpoint_base . '?api_key=' . urlencode($api_key) . '&action=create_series';
                $series_meta = !empty($series_tmdb_id) ? sunplex_get_clean_tmdb_metadata($series_tmdb_id, 'tv') : false;

                $series_post_fields = array(
                    'title'       => $series_title,
                    'name'        => $series_title,
                    'category_id' => $category_ids,
                    'tmdb_id'     => $series_tmdb_id,
                    'idtmdb'      => $series_tmdb_id,
                    'bouquets'    => $bouquets,
                    'servers'     => $servers,
                    'server'      => $servers,
                    'server_ids'  => $servers,
                    'read_tmdb'   => 1,
                    'read_native' => 0,
                );

                if ($series_meta) {
                    $series_cover = $series_meta['cover_big'] ?? $series_meta['cover'] ?? '';
                    $series_post_fields['cover']        = $series_cover;
                    $series_post_fields['cover_big']    = $series_cover;
                    $series_post_fields['poster']       = $series_cover;
                    $series_post_fields['poster_url']   = $series_cover;
                    $series_post_fields['series_image'] = $series_cover;
                    $series_post_fields['backdrop_path']= $series_meta['movie_image'] ?? '';
                    $series_post_fields['plot']         = $series_meta['plot'] ?? '';
                    $series_post_fields['genre']        = $series_meta['genre'] ?? '';
                    $series_post_fields['cast']         = $series_meta['cast'] ?? '';
                    $series_post_fields['director']     = $series_meta['director'] ?? '';
                    $series_post_fields['release_date'] = $series_meta['releasedate'] ?? '';
                    $series_post_fields['year']         = !empty($series_meta['releasedate']) ? substr(trim($series_meta['releasedate']), 0, 4) : ($series_meta['year'] ?? '');
                    $series_post_fields['rating']       = $series_meta['rating'] ?? '';
                    $series_post_fields['youtube_trailer'] = $series_meta['youtube_trailer'] ?? '';
                } elseif (!empty($parent_post_id)) {
                    $parent_cover = get_post_meta($parent_post_id, 'dt_poster', true);
                    if (!empty($parent_cover) && strpos($parent_cover, 'http') === false) {
                        $parent_cover = 'https://image.tmdb.org/t/p/w600_and_h900_bestv2' . ltrim($parent_cover, '/');
                    }
                    $series_post_fields['cover']        = $parent_cover;
                    $series_post_fields['cover_big']    = $parent_cover;
                    $series_post_fields['poster']       = $parent_cover;
                    $series_post_fields['poster_url']   = $parent_cover;
                    $series_post_fields['series_image'] = $parent_cover;
                    $series_post_fields['backdrop_path']= get_post_meta($parent_post_id, 'dt_backdrop', true);
                    $series_post_fields['plot']         = strip_tags(strip_shortcodes(get_post_field('post_content', $parent_post_id)));
                }

                $series_body = http_build_query($series_post_fields);

                add_action('http_api_curl', $force_dns);
                $create_res = wp_remote_post($create_series_url, array(
                    'body'      => $series_body,
                    'timeout'   => 10,
                    'sslverify' => true,
                    'headers'   => array(
                        'Content-Type' => 'application/x-www-form-urlencoded',
                    ),
                ));
                remove_action('http_api_curl', $force_dns);

                if (!is_wp_error($create_res) && wp_remote_retrieve_response_code($create_res) === 200) {
                    $create_data = json_decode(wp_remote_retrieve_body($create_res), true);
                    if (is_array($create_data)) {
                        if (isset($create_data['id'])) {
                            $xui_series_id = intval($create_data['id']);
                        } elseif (isset($create_data['data']['id'])) {
                            $xui_series_id = intval($create_data['data']['id']);
                        }
                    }
                    delete_transient('sunplex_xui_series_cache');
                }
            }

            if (empty($xui_series_id)) {
                update_post_meta($post_id, '_sunplex_xtream_sync_status', 'failed: Could not create or resolve parent series in XUI.ONE.');
                return;
            }

            // Step 2b: Always push series cover/metadata to XUI.ONE even when the series already existed.
            // XUI.ONE series entries created without a cover show a blank IMAGE column for all their episodes.
            // This edit_series call ensures the series always has its poster image set.
            $edit_series_url = $api_endpoint_base . '?api_key=' . urlencode($api_key) . '&action=edit_series';
            $series_meta_for_update = !empty($series_tmdb_id) ? sunplex_get_clean_tmdb_metadata($series_tmdb_id, 'tv') : false;
            $series_cover_url = '';
            if ($series_meta_for_update) {
                $series_cover_url = $series_meta_for_update['cover_big'] ?? $series_meta_for_update['cover'] ?? '';
            } elseif (!empty($parent_post_id)) {
                $series_cover_url = get_post_meta($parent_post_id, 'dt_poster', true);
                if (!empty($series_cover_url) && strpos($series_cover_url, 'http') === false) {
                    $series_cover_url = 'https://image.tmdb.org/t/p/w600_and_h900_bestv2' . ltrim($series_cover_url, '/');
                }
            }
            if (!empty($series_cover_url)) {
                $edit_series_fields = array(
                    'id'           => $xui_series_id,
                    'series_id'    => $xui_series_id,
                    'title'        => $series_title,
                    'name'         => $series_title,
                    'cover'        => $series_cover_url,
                    'cover_big'    => $series_cover_url,
                    'poster'       => $series_cover_url,
                    'poster_url'   => $series_cover_url,
                    'series_image' => $series_cover_url,
                    'backdrop_path'=> $series_meta_for_update['movie_image'] ?? (get_post_meta($parent_post_id ?? 0, 'dt_backdrop', true) ?: ''),
                    'tmdb_id'      => $series_tmdb_id,
                    'read_tmdb'    => 0,
                    'read_native'  => 1,
                );
                if ($series_meta_for_update) {
                    $edit_series_fields['plot']            = $series_meta_for_update['plot'] ?? '';
                    $edit_series_fields['genre']           = $series_meta_for_update['genre'] ?? '';
                    $edit_series_fields['cast']            = $series_meta_for_update['cast'] ?? '';
                    $edit_series_fields['rating']          = $series_meta_for_update['rating'] ?? '';
                    $edit_series_fields['release_date']    = $series_meta_for_update['releasedate'] ?? '';
                    $edit_series_fields['year']            = !empty($series_meta_for_update['releasedate']) ? substr(trim($series_meta_for_update['releasedate']), 0, 4) : '';
                    $edit_series_fields['youtube_trailer'] = $series_meta_for_update['youtube_trailer'] ?? '';
                }
                add_action('http_api_curl', $force_dns);
                wp_remote_post($edit_series_url, array(
                    'body'      => http_build_query($edit_series_fields),
                    'timeout'   => 8,
                    'sslverify' => true,
                    'headers'   => array('Content-Type' => 'application/x-www-form-urlencoded'),
                ));
                remove_action('http_api_curl', $force_dns);
                delete_transient('sunplex_xui_series_cache');
            }

            // Step 3: Create or Edit the episode inside the resolved series
            $ep_action = !empty($existing_xtream_id) ? 'edit_episode' : 'create_episode';
            $endpoint = $api_endpoint_base . '?api_key=' . urlencode($api_key) . '&action=' . $ep_action;
            // Retrieve Episode's OWN unique backdrop/still from WP post meta
            // $ep_still_raw = raw TMDB path e.g. /abc.jpg (XUI.ONE's still_path field expects this)
            // $ep_still     = full URL for cover/poster/image fields
            $ep_still_raw = get_post_meta($post_id, 'dt_backdrop', true)
                         ?: get_post_meta($post_id, 'backdrop', true)
                         ?: get_post_meta($post_id, 'dt_poster', true)
                         ?: get_post_meta($post_id, 'imagenes', true);

            // If already a full URL, keep it as full only (no raw)
            if (!empty($ep_still_raw) && strpos($ep_still_raw, 'http') === 0) {
                $ep_still = $ep_still_raw;
                $ep_still_raw = ''; // can't extract raw path from arbitrary full URL
            } else {
                $ep_still = !empty($ep_still_raw) ? 'https://image.tmdb.org/t/p/w780' . ltrim($ep_still_raw, '/') : '';
            }

            if (empty($ep_still)) {
                $thumb_url = get_the_post_thumbnail_url($post_id, 'full');
                if (!empty($thumb_url)) {
                    $ep_still = $thumb_url;
                    $ep_still_raw = '';
                }
            }

            // If still missing, fetch TMDB Episode still_path
            if (empty($ep_still) && !empty($series_tmdb_id) && !empty($season_num) && !empty($episode_num)) {
                $tmdb_api_key = sp_sliders_get_tmdb_key();
                if (!empty($tmdb_api_key)) {
                    $ep_api_url = "https://api.themoviedb.org/3/tv/{$series_tmdb_id}/season/{$season_num}/episode/{$episode_num}?api_key={$tmdb_api_key}";
                    $ep_res = sunplex_remote_get_tmdb($ep_api_url, array('timeout' => 10));
                    if (!is_wp_error($ep_res) && wp_remote_retrieve_response_code($ep_res) === 200) {
                        $ep_json = json_decode(wp_remote_retrieve_body($ep_res), true);
                        if (!empty($ep_json['still_path'])) {
                            $ep_still_raw = '/' . ltrim($ep_json['still_path'], '/');
                            $ep_still = 'https://image.tmdb.org/t/p/w780' . ltrim($ep_still_raw, '/');
                            update_post_meta($post_id, 'dt_backdrop', $ep_still_raw);
                        }
                    }
                }
            }

            // Fallback to parent series cover/backdrop if episode still is completely unavailable
            if (empty($ep_still) && !empty($parent_post_id)) {
                $parent_still = get_post_meta($parent_post_id, 'dt_backdrop', true) ?: get_post_meta($parent_post_id, 'dt_poster', true);
                if (!empty($parent_still) && strpos($parent_still, 'http') === false) {
                    $ep_still_raw = '/' . ltrim($parent_still, '/');
                    $ep_still = 'https://image.tmdb.org/t/p/w780' . ltrim($parent_still, '/');
                } else {
                    $ep_still = $parent_still;
                    $ep_still_raw = '';
                }
            }

            $ep_meta = !empty($tmdb_id) ? sunplex_get_clean_tmdb_metadata($tmdb_id, 'tv') : false;

            $single_server = !empty($servers) ? intval($servers[0]) : 1;
            $servers_str   = implode(',', $servers);

            $server_tree_data = array();
            foreach ($servers as $srv_id) {
                $server_tree_data[(string)$srv_id] = array(
                    'parent' => (string)$srv_id,
                    'status' => 1
                );
            }

            $post_fields = array(
                'series'              => $xui_series_id,
                'series_no'           => $xui_series_id,
                'series_id'           => $xui_series_id,
                'sid'                 => $xui_series_id,
                'season_num'          => $season_num ?: 1,
                'season'              => $season_num ?: 1,
                'episode_num'         => $episode_num ?: 1,
                'episode'             => $episode_num ?: 1,
                'title'               => $title,
                'name'                => $title,
                'stream_display_name' => $title,
                'custom_name'         => $title,
                'movie_name'          => $title,
                'episode_title'       => !empty($ep_name) ? $ep_name : $title,
                'stream_source'       => $stream_url,
                'stream_sources'      => array($stream_url),
                'movie_sources'       => array($stream_url),
                'url'                 => $stream_url,
                'source'              => $stream_url,
                'target_container'    => 'mp4',
                'container_extension' => 'mp4',
                'servers'             => $servers,
                'server'              => $single_server,
                'server_id'           => $single_server,
                'server_ids'          => $servers,
                'server_tree'         => json_encode($server_tree_data),
                'servers_str'         => $servers_str,
                'read_tmdb'           => 1,
                'read_native'         => 0,
                'bouquets'            => $bouquets,
                'category_id'         => $category_ids,
                'tmdb_id'             => !empty($series_tmdb_id) ? intval($series_tmdb_id) : (!empty($tmdb_id) ? intval($tmdb_id) : ''),
                'tmdb_episode_id'     => !empty($ep_tmdb_id) ? intval($ep_tmdb_id) : '',
                'episode_tmdb_id'     => !empty($ep_tmdb_id) ? intval($ep_tmdb_id) : '',
                'direct_source'       => 1,
                'cover'               => $ep_still,
                'cover_big'           => $ep_still,
                'poster'              => $ep_still,
                'poster_url'          => $ep_still,
                'movie_image'         => $ep_still,
                'backdrop_path'       => $ep_still,
                'image'               => $ep_still,
                // XUI.ONE resolves still_path as a raw TMDB relative path (/abc.jpg) for its CDN
                'still_path'          => !empty($ep_still_raw) ? $ep_still_raw : $ep_still,
                'episode_image'       => $ep_still,
                'episode_still'       => $ep_still,
            );

            if (!empty($existing_xtream_id)) {
                $post_fields['stream_id']  = intval($existing_xtream_id);
                $post_fields['episode_id'] = intval($existing_xtream_id);
                $post_fields['id']         = intval($existing_xtream_id);
            }

            if ($ep_meta) {
                $post_fields['plot']          = $ep_meta['plot'] ?? '';
                $post_fields['description']   = $ep_meta['plot'] ?? '';
                $post_fields['genre']         = $ep_meta['genre'] ?? '';
                $post_fields['cast']          = $ep_meta['cast'] ?? '';
                $post_fields['actors']        = $ep_meta['cast'] ?? '';
                $post_fields['director']      = $ep_meta['director'] ?? '';
                $post_fields['releasedate']   = $ep_meta['releasedate'] ?? '';
                $post_fields['release_date']  = $ep_meta['releasedate'] ?? '';
                $post_fields['year']          = !empty($ep_meta['releasedate']) ? substr(trim($ep_meta['releasedate']), 0, 4) : ($ep_meta['year'] ?? '');
                $post_fields['rating']        = $ep_meta['rating'] ?? '';
            } else {
                $ep_plot = strip_tags(strip_shortcodes(get_post_field('post_content', $post_id)));
                if (!empty($ep_plot)) {
                    $post_fields['plot'] = $ep_plot;
                    $post_fields['description'] = $ep_plot;
                }
            }
        } else {
            // Movie creation or edit on XUI.ONE directly
            $movie_action = !empty($existing_xtream_id) ? 'edit_movie' : 'create_movie';
            $endpoint = $api_endpoint_base . '?api_key=' . urlencode($api_key) . '&action=' . $movie_action;
            
            // Fetch metadata fields: try fetching directly from TMDB first using XUI.ONE settings API key
            $clean_meta = sunplex_get_clean_tmdb_metadata($tmdb_id, 'movies');
            
            if ($clean_meta) {
                $cover_big = !empty($clean_meta['cover_big']) ? $clean_meta['cover_big'] : '';
                $movie_image = !empty($clean_meta['movie_image']) ? $clean_meta['movie_image'] : '';
                $plot = !empty($clean_meta['plot']) ? $clean_meta['plot'] : '';
                $genre = !empty($clean_meta['genre']) ? $clean_meta['genre'] : '';
                $cast = !empty($clean_meta['cast']) ? $clean_meta['cast'] : '';
                $director = !empty($clean_meta['director']) ? $clean_meta['director'] : '';
                $releasedate = !empty($clean_meta['releasedate']) ? $clean_meta['releasedate'] : '';
                $episode_run_time = !empty($clean_meta['episode_run_time']) ? $clean_meta['episode_run_time'] : '';
                $youtube_trailer = !empty($clean_meta['youtube_trailer']) ? $clean_meta['youtube_trailer'] : '';
                $rating = !empty($clean_meta['rating']) ? $clean_meta['rating'] : '';
                $country = !empty($clean_meta['country']) ? $clean_meta['country'] : '';
                
                // Fallbacks to WordPress post metadata if TMDB fields are empty (e.g. trailer or new release images)
                if (empty($youtube_trailer)) {
                    $wp_trailer = get_post_meta($post_id, 'youtube_id', true);
                    if (!empty($wp_trailer)) {
                        $youtube_trailer = trim($wp_trailer, '[]');
                    }
                }
                if (empty($cover_big)) {
                    $wp_poster = get_post_meta($post_id, 'dt_poster', true);
                    if (!empty($wp_poster)) {
                        $cover_big = (strpos($wp_poster, 'http') === false) ? 'https://image.tmdb.org/t/p/w600_and_h900_bestv2' . ltrim($wp_poster, '/') : $wp_poster;
                    }
                }
                if (empty($movie_image)) {
                    $wp_backdrop = get_post_meta($post_id, 'dt_backdrop', true);
                    if (!empty($wp_backdrop)) {
                        $movie_image = (strpos($wp_backdrop, 'http') === false) ? 'https://image.tmdb.org/t/p/w1280' . ltrim($wp_backdrop, '/') : $wp_backdrop;
                    }
                }
            } else {
                // Fallback to WordPress post metadata
                $cover_big = get_post_meta($post_id, 'dt_poster', true);
                if (!empty($cover_big) && strpos($cover_big, 'http') === false) {
                    $cover_big = 'https://image.tmdb.org/t/p/w600_and_h900_bestv2' . ltrim($cover_big, '/');
                }
                if (empty($cover_big)) {
                    $thumb_id = get_post_thumbnail_id($post_id);
                    if ($thumb_id) {
                        $cover_big = wp_get_attachment_url($thumb_id);
                    }
                }
                
                $movie_image = get_post_meta($post_id, 'dt_backdrop', true);
                if (!empty($movie_image) && strpos($movie_image, 'http') === false) {
                    $movie_image = 'https://image.tmdb.org/t/p/w1280' . ltrim($movie_image, '/');
                }
                
                $plot = get_post_field('post_content', $post_id);
                $plot = strip_tags(strip_shortcodes($plot));
                
                $genres_list = wp_get_post_terms($post_id, 'genres', array('fields' => 'names'));
                $genre = !is_wp_error($genres_list) && !empty($genres_list) ? implode(', ', $genres_list) : '';
                
                $cast_meta = get_post_meta($post_id, 'dt_cast', true);
                $cast_names = [];
                if (!empty($cast_meta)) {
                    preg_match_all('/;([^,\]]+)/', $cast_meta, $matches);
                    if (!empty($matches[1])) {
                        $cast_names = array_map('trim', $matches[1]);
                    }
                }
                $cast = !empty($cast_names) ? implode(', ', $cast_names) : '';
                
                $dir_meta = get_post_meta($post_id, 'dt_dir', true);
                $dir_names = [];
                if (!empty($dir_meta)) {
                    preg_match_all('/;([^,\]]+)/', $dir_meta, $matches);
                    if (!empty($matches[1])) {
                        $dir_names = array_map('trim', $matches[1]);
                    }
                }
                $director = !empty($dir_names) ? implode(', ', $dir_names) : '';
                
                $releasedate = get_post_meta($post_id, 'release_date', true)
                             ?: get_post_meta($post_id, 'first_air_date', true)
                             ?: get_post_meta($post_id, 'air_date', true)
                             ?: get_post_meta($post_id, 'dt_release_date', true)
                             ?: get_post_meta($post_id, 'releasedate', true);
                $episode_run_time = get_post_meta($post_id, 'runtime', true);
                
                $youtube_trailer = get_post_meta($post_id, 'youtube_id', true);
                $youtube_trailer = trim($youtube_trailer, '[]');
                
                $rating = get_post_meta($post_id, 'vote_average', true) ?: get_post_meta($post_id, 'imdbRating', true);
                $country = get_post_meta($post_id, 'Country', true);
            }

            $year = '';
            if (!empty($releasedate)) {
                $year = substr(trim($releasedate), 0, 4);
            }
            if (empty($year) && !empty($clean_meta['year'])) {
                $year = trim($clean_meta['year']);
            }
            if (empty($year)) {
                $year_terms = wp_get_post_terms($post_id, 'dtyear', array('fields' => 'names'));
                if (!is_wp_error($year_terms) && !empty($year_terms[0])) {
                    $year = trim($year_terms[0]);
                }
            }
            if (empty($year) && preg_match('/(19|20)\d{2}/', $stream_url, $matches)) {
                $year = $matches[0];
            }

            $post_fields = array(
                'movie_name'          => $title,
                'stream_display_name' => $title,
                'stream_source'       => $stream_url,
                'target_container'    => 'mp4',
                'container_extension' => 'mp4',
                'category_id'         => $category_ids,
                'bouquets'            => $bouquets,
                'servers'             => $servers,
                'server'              => $servers,
                'server_ids'          => $servers,
                'read_tmdb'           => 1,
                'tmdb_id'             => !empty($tmdb_id) ? intval($tmdb_id) : '',
                'direct_source'       => 1,
                'movie_image'         => $cover_big,
                'backdrop_path'       => $movie_image,
                'plot'                => $plot,
                'description'         => $plot,
                'actors'              => $cast,
                'cast'                => $cast,
                'director'            => $director,
                'releasedate'         => $releasedate,
                'release_date'        => $releasedate,
                'year'                => $year,
                'episode_run_time'    => $episode_run_time,
                'youtube_trailer'     => $youtube_trailer,
                'rating'              => $rating,
                'genre'               => $genre,
                'country'             => $country
            );

            if (!empty($existing_xtream_id)) {
                $post_fields['stream_id'] = intval($existing_xtream_id);
                $post_fields['movie_id']  = intval($existing_xtream_id);
                $post_fields['id']        = intval($existing_xtream_id);
            }
        }
    } else {
        // --- COMPATIBILITY ROUTE (Legacy PHP Bridge script) ---
        $movie_action = !empty($existing_xtream_id) ? 'edit_movie' : 'create_movie';
        $endpoint = $clean_url . '/' . $path . '?api_key=' . urlencode($api_key) . '&action=' . $movie_action;
        
        $post_fields = array(
            'post_type'    => $post_type,
            'movie_name'   => $title,
            'name'         => $title,
            'title'        => $title,
            'stream_source'=> $stream_url,
            'movie_path'   => $stream_url,
            'movie_source' => $stream_url,
            'url'          => $stream_url,
            'source'       => $stream_url,
            'movie_sources'=> array($stream_url),
            'category_id'  => $category_ids,
            'category'     => $category_ids,
            'bouquets'     => $bouquets,
            'bouquet_ids'  => $bouquets,
            'bouquet_id'   => !empty($bouquets) ? $bouquets[0] : '',
            'tmdb_id'      => !empty($tmdb_id) ? intval($tmdb_id) : '',
            'idtmdb'       => !empty($tmdb_id) ? intval($tmdb_id) : '',
            'server'       => $servers,
            'servers'      => $servers,
            'server_ids'   => $servers,
            'read_tmdb'    => 1,
            'direct_source'=> 1,
        );

        if (!empty($existing_xtream_id)) {
            $post_fields['stream_id'] = intval($existing_xtream_id);
            $post_fields['movie_id']  = intval($existing_xtream_id);
            $post_fields['id']        = intval($existing_xtream_id);
        }

        if ($post_type === 'episodes') {
            $post_fields['season_num'] = intval(get_post_meta($post_id, 'temporada', true));
            $post_fields['episode_num'] = intval(get_post_meta($post_id, 'episodio', true));
            $post_fields['episode_title'] = get_post_meta($post_id, 'episode_name', true);
            $post_fields['episode_image'] = get_post_meta($post_id, 'dt_backdrop', true);
            $post_fields['episode_plot'] = get_post_field('post_content', $post_id);
            $post_fields['episode_release_date'] = get_post_meta($post_id, 'air_date', true);
            $post_fields['episode_rating'] = get_post_meta($post_id, 'vote_average', true);

            $parent_post_id = wp_get_post_parent_id($post_id);
            if ($parent_post_id) {
                if (get_post_type($parent_post_id) === 'seasons') {
                    $parent_post_id = wp_get_post_parent_id($parent_post_id);
                }
            }
            if ($parent_post_id) {
                $post_fields['series_title'] = get_the_title($parent_post_id);
                $post_fields['series_tmdb_id'] = intval(get_post_meta($parent_post_id, 'ids', true) ?: get_post_meta($parent_post_id, 'idtmdb', true));
                $post_fields['series_cover'] = get_post_meta($parent_post_id, 'dt_poster', true);
                $post_fields['series_backdrop'] = get_post_meta($parent_post_id, 'dt_backdrop', true);
                $post_fields['series_plot'] = get_post_field('post_content', $parent_post_id);
                $post_fields['series_release_date'] = get_post_meta($parent_post_id, 'first_air_date', true);
                
                $genres_list = wp_get_post_terms($parent_post_id, 'genres', array('fields' => 'names'));
                $post_fields['series_genres'] = !is_wp_error($genres_list) && !empty($genres_list) ? implode(', ', $genres_list) : '';
                
                $cast_list = wp_get_post_terms($parent_post_id, 'dtcast', array('fields' => 'names'));
                $post_fields['series_cast'] = !is_wp_error($cast_list) && !empty($cast_list) ? implode(', ', $cast_list) : '';
                
                $director_list = wp_get_post_terms($parent_post_id, 'dtdirector', array('fields' => 'names'));
                $post_fields['series_director'] = !is_wp_error($director_list) && !empty($director_list) ? implode(', ', $director_list) : '';
                
                $post_fields['series_trailer'] = get_post_meta($parent_post_id, 'youtube_id', true);
                $post_fields['series_rating'] = get_post_meta($parent_post_id, 'vote_average', true) ?: get_post_meta($parent_post_id, 'imdbRating', true);
                $post_fields['series_runtime'] = get_post_meta($parent_post_id, 'runtime', true) ?: get_post_meta($parent_post_id, 'episode_run_time', true);
            } else {
                $post_fields['series_title'] = preg_replace('/: \d+x\d+$/', '', $title);
                $post_fields['series_tmdb_id'] = !empty($tmdb_id) ? intval($tmdb_id) : '';
            }
        }
    }

    $post_body = http_build_query($post_fields);

    // Execute POST request
    add_action('http_api_curl', $force_dns);
    $response = wp_remote_post($endpoint, array(
        'body'      => $post_body,
        'timeout'   => 12,
        'sslverify' => true,
        'headers'   => array(
            'Content-Type' => 'application/x-www-form-urlencoded',
        ),
    ));
    remove_action('http_api_curl', $force_dns);

    if (is_wp_error($response)) {
        update_post_meta($post_id, '_sunplex_xtream_sync_status', 'failed: ' . $response->get_error_message());
        return;
    }

    $response_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);

    if ($response_code !== 200) {
        update_post_meta($post_id, '_sunplex_xtream_sync_status', 'failed: HTTP Status ' . $response_code . ' - ' . substr(strip_tags($response_body), 0, 100));
        return;
    }

    $data = json_decode($response_body, true);

    $is_success = false;
    $created_id = '';
    $error_msg = 'Unknown API response format';

    if (is_array($data)) {
        if (isset($data['status']) && ($data['status'] === 'STATUS_SUCCESS' || $data['status'] === 'success' || $data['status'] === true || $data['status'] === 1 || $data['status'] === '1')) {
            $is_success = true;
            if (isset($data['data']['id'])) {
                $created_id = $data['data']['id'];
            } elseif (isset($data['id'])) {
                $created_id = $data['id'];
            } elseif (isset($data['movie_id'])) {
                $created_id = $data['movie_id'];
            }
        } elseif (isset($data['result']) && ($data['result'] === 'success' || $data['result'] === true || $data['result'] === 1 || $data['result'] === '1')) {
            $is_success = true;
            $created_id = isset($data['id']) ? $data['id'] : '';
        } elseif (isset($data['success']) && ($data['success'] === true || $data['success'] === 1 || $data['success'] === 'true')) {
            $is_success = true;
            $created_id = isset($data['id']) ? $data['id'] : '';
        } elseif (isset($data['id']) && is_numeric($data['id'])) {
            $is_success = true;
            $created_id = $data['id'];
        } elseif (!empty($existing_xtream_id) && (empty($data['status']) || $data['status'] !== 'error') && empty($data['error'])) {
            // Edit action success fallback if no explicit error field in JSON response
            $is_success = true;
        }
        
        if (isset($data['message'])) {
            $error_msg = $data['message'];
        }
    } else {
        if (is_numeric(trim($response_body))) {
            $is_success = true;
            $created_id = trim($response_body);
        }
    }

    if ($is_success) {
        $final_id = !empty($created_id) ? $created_id : $existing_xtream_id;
        if (!empty($final_id)) {
            update_post_meta($post_id, '_sunplex_xtream_movie_id', $final_id);
        }
        update_post_meta($post_id, '_sunplex_xtream_sync_status', 'success');
        update_post_meta($post_id, '_sunplex_xtream_sync_time', time());
        delete_transient('sunplex_xui_movies_cache');
    } else {
        $clean_err = !empty($error_msg) ? $error_msg : (!empty($response_body) ? substr(strip_tags($response_body), 0, 150) : 'API Error or Invalid Server Response');
        update_post_meta($post_id, '_sunplex_xtream_sync_status', 'failed: ' . $clean_err);
    }
}

/**
 * AJAX Handler for Manual Xtream Sync Trigger
 */
add_action('wp_ajax_sunplex_manual_sync_xtream', 'sunplex_ajax_manual_sync_xtream');
function sunplex_ajax_manual_sync_xtream() {
    check_ajax_referer('sunplex_save_xtream_sync_meta', 'nonce');
    
    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    if (!$post_id || !current_user_can('edit_post', $post_id)) {
        wp_send_json_error('Permission denied.');
    }
    
    // Force sync flag to 1
    update_post_meta($post_id, '_sunplex_sync_to_xtream', '1');
    
    // Execute sync
    sunplex_sync_movie_to_xtream($post_id);
    
    // Read status
    $xtream_id = get_post_meta($post_id, '_sunplex_xtream_movie_id', true);
    $status = get_post_meta($post_id, '_sunplex_xtream_sync_status', true);
    $sync_time = get_post_meta($post_id, '_sunplex_xtream_sync_time', true);
    
    if (!empty($xtream_id) && $status === 'success') {
        $msg = '✓ Synced (XUI Movie ID: ' . $xtream_id . ') at ' . date('Y-m-d H:i:s', $sync_time);
        wp_send_json_success(array('message' => $msg));
    } else {
        $error = (stripos($status, 'failed:') === 0) ? substr($status, 7) : $status;
        wp_send_json_error('Sync failed: ' . $error);
    }
}

/**
 * AJAX Handler for testing Xtream UI / XUI.ONE Connection directly from dashboard settings
 */
add_action('wp_ajax_sunplex_test_xtream_conn', 'sunplex_ajax_test_xtream_conn');
function sunplex_ajax_test_xtream_conn() {
    check_ajax_referer('sunplex_importer_nonce', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Permission denied.');
    }
    
    $api_url     = isset($_POST['api_url']) ? sanitize_text_field($_POST['api_url']) : '';
    $access_code = isset($_POST['access_code']) ? sanitize_text_field($_POST['access_code']) : '';
    $api_key     = isset($_POST['api_key']) ? sanitize_text_field($_POST['api_key']) : '';
    $category_id = isset($_POST['category']) ? sanitize_text_field($_POST['category']) : '';
    $bouquets_raw = isset($_POST['bouquets']) ? sanitize_text_field($_POST['bouquets']) : '';
    $servers_raw  = isset($_POST['servers']) ? sanitize_text_field($_POST['servers']) : '';
    
    if (empty($api_url) || empty($access_code) || empty($api_key)) {
        wp_send_json_error('API URL, Access Code, and API Key are required.');
    }
    
    // Prepare mock movie
    $title = "SunPlex Dashboard Test Connection " . date('Y-m-d H:i:s');
    $stream_url = "https://demo.unified-streaming.com/kals/tears-of-steel/tears-of-steel.ism/.m3u8";
    $tmdb_id = 999999;
    
    $bouquets = [];
    if (!empty($bouquets_raw)) {
        $bouquets = array_map('intval', array_map('trim', explode(',', $bouquets_raw)));
    }
    $servers = [];
    if (!empty($servers_raw)) {
        $servers = array_map('intval', array_map('trim', explode(',', $servers_raw)));
    }

    // Endpoint URL Construction
    $clean_url = rtrim($api_url, '/');
    $clean_url = preg_replace('#/administrator(/.*)?$#i', '', $clean_url);
    $clean_code = trim($access_code, '/');
    
    $is_xui_one_direct = false;
    if (preg_match('/^[a-zA-Z0-9]{4,20}$/', $clean_code) && $clean_code !== 'admin') {
        $is_xui_one_direct = true;
        $path = $clean_code;
    } else {
        if (strpos($clean_code, 'administrator') !== false || $clean_code === 'admin' || empty($clean_code)) {
            $path = 'admin/api/xtream.php';
        } elseif (strpos($clean_code, '.php') !== false) {
            $path = $clean_code;
        } else {
            if (strpos($clean_code, 'api') !== false) {
                $path = $clean_code . '/xtream.php';
            } else {
                $path = $clean_code . '/api/xtream.php';
            }
        }
    }
    
    $category_id_val = !empty($category_id) ? intval($category_id) : '';
    
    $api_endpoint_base = rtrim($clean_url, '/') . '/' . ltrim($path, '/');
    $api_endpoint_base = rtrim($api_endpoint_base, '/');

    if ($is_xui_one_direct) {
        $endpoint = $api_endpoint_base . '?api_key=' . urlencode($api_key) . '&action=create_movie';
        $post_fields = array(
            'movie_name'          => $title,
            'stream_display_name' => $title,
            'stream_source'       => $stream_url,
            'category_id'         => array($category_id_val),
            'bouquets'            => $bouquets,
            'servers'             => $servers,
            'tmdb_id'             => $tmdb_id,
            'direct_source'       => 1,
        );
    } else {
        $endpoint = $clean_url . '/' . $path . '?api_key=' . urlencode($api_key) . '&action=create_movie';
        $post_fields = array(
            'movie_name'   => $title,
            'name'         => $title,
            'title'        => $title,
            'stream_source'=> $stream_url,
            'movie_path'   => $stream_url,
            'movie_source' => $stream_url,
            'url'          => $stream_url,
            'source'       => $stream_url,
            'movie_sources'=> array($stream_url),
            'category_id'  => $category_id_val,
            'category'     => $category_id_val,
            'bouquets'     => $bouquets,
            'bouquet_ids'  => $bouquets,
            'bouquet_id'   => !empty($bouquets) ? $bouquets[0] : '',
            'tmdb_id'      => $tmdb_id,
            'idtmdb'       => $tmdb_id,
            'server'       => $servers,
            'servers'      => $servers,
            'server_ids'   => $servers,
        );
    }
    
    $force_dns = function($handle) {
        if (defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
            curl_setopt($handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        }
        if (defined('CURLOPT_RESOLVE')) {
            curl_setopt($handle, CURLOPT_RESOLVE, array(
                'apps.sunplex.net:443:103.31.179.118',
                'apps.sunplex.net:80:103.31.179.118',
                'apps.sunplex.net:3700:103.31.179.118',
                'apps.sunplex.net:443:103.118.78.201',
                'apps.sunplex.net:80:103.118.78.201'
            ));
        }
    };
    add_action('http_api_curl', $force_dns);

    $test_body = http_build_query($post_fields);

    $start_time = microtime(true);
    $response = wp_remote_post($endpoint, array(
        'body'      => $test_body,
        'timeout'   => 45,
        'sslverify' => true,
        'headers'   => array(
            'Content-Type' => 'application/x-www-form-urlencoded',
        ),
    ));
    remove_action('http_api_curl', $force_dns);
    $end_time = microtime(true);
    $duration = round(($end_time - $start_time) * 1000, 2);
    
    if (is_wp_error($response)) {
        wp_send_json_error(array(
            'message' => 'HTTP request failed: ' . $response->get_error_message(),
            'details' => array(
                'endpoint' => $endpoint,
                'duration_ms' => $duration
            )
        ));
        return;
    }
    
    $code = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);
    
    $data = json_decode($body, true);
    $result_array = array(
        'status_code' => $code,
        'duration_ms' => $duration,
        'raw_body'    => $body,
        'parsed_body' => $data,
        'endpoint'    => $endpoint
    );
    
    if ($code === 200) {
        $is_success = false;
        if (is_array($data)) {
            if ( (isset($data['result']) && $data['result'] === 'success') || 
                 (isset($data['status']) && ($data['status'] === 'success' || $data['status'] === 'STATUS_SUCCESS' || $data['status'] === true)) ||
                 (isset($data['id']) && is_numeric($data['id'])) ||
                 (isset($data['data']['id']) && is_numeric($data['data']['id']))
            ) {
                $is_success = true;
            }
        } elseif (is_numeric(trim($body))) {
            $is_success = true;
        }
        
        if ($is_success) {
            wp_send_json_success($result_array);
        } else {
            wp_send_json_error($result_array);
        }
    } else {
        wp_send_json_error($result_array);
    }
}
