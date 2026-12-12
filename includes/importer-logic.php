<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function sunplex_get_poster_url( $poster_path, $size = 'w500' ) {
    $fallback_svg = 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="300" height="450" viewBox="0 0 300 450"><rect width="100%" height="100%" fill="#1e293b"/><g transform="translate(150,200)"><rect x="-25" y="-20" width="50" height="40" rx="4" fill="#334155"/><circle cx="-8" cy="-5" r="5" fill="#64748b"/><polygon points="20,15 -5,15 5,-5" fill="#64748b"/></g><text x="50%" y="62%" fill="#94a3b8" font-family="system-ui,sans-serif" font-size="15" text-anchor="middle" font-weight="600">NO POSTER</text></svg>');

    if ( empty( $poster_path ) ) {
        return $fallback_svg;
    }

    if ( strpos( $poster_path, 'http' ) === 0 ) {
        return $poster_path;
    }

    return 'https://image.tmdb.org/t/p/' . $size . '/' . ltrim( $poster_path, '/' );
}

function sp_tmdb_genre_names( $ids ) {
    $map = [
        28=>'Action',12=>'Adventure',16=>'Animation',35=>'Comedy',80=>'Crime',
        99=>'Documentary',18=>'Drama',10751=>'Family',14=>'Fantasy',36=>'History',
        27=>'Horror',10402=>'Music',9648=>'Mystery',10749=>'Romance',878=>'Sci-Fi',
        53=>'Thriller',10752=>'War',37=>'Western',
        10759=>'Action & Adventure',10762=>'Kids',10763=>'News',10764=>'Reality',
        10765=>'Sci-Fi & Fantasy',10766=>'Soap',10767=>'Talk',10768=>'War & Politics',
    ];
    $names = [];
    foreach ( (array) $ids as $id ) {
        if ( isset( $map[ intval($id) ] ) ) $names[] = $map[ intval($id) ];
    }
    return $names;
}

function sp_tmdb_in_library( $tmdb_id, $post_type = 'movies' ) {
    if ( empty( $tmdb_id ) ) return false;
    global $wpdb;
    return (bool) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->postmeta} pm
         INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
         WHERE pm.meta_key = 'idtmdb' AND pm.meta_value = %s
         AND p.post_type = %s AND p.post_status != 'trash' LIMIT 1",
        (string) $tmdb_id, $post_type
    ) );
}

function sp_render_movie_preview_card( $tmdb_data, $source_url = '', $default_xtream_sync = false ) {
    $fallback_svg  = sunplex_get_poster_url( '' );
    $poster_url    = sunplex_get_poster_url( $tmdb_data['poster'] ?? '', 'w500' );
    $title         = esc_html( $tmdb_data['title'] ?? 'Unknown Title' );
    $year          = esc_html( $tmdb_data['year'] ?? '' );
    $plot          = $tmdb_data['plot'] ?? '';
    $plot_excerpt  = esc_html( mb_strimwidth( $plot, 0, 100, '…' ) );
    $rating        = isset( $tmdb_data['rating'] ) ? number_format( floatval( $tmdb_data['rating'] ), 1 ) : '';
    $genres        = ! empty( $tmdb_data['genres'] ) ? implode( ', ', array_slice( $tmdb_data['genres'], 0, 2 ) ) : '';
    $in_lib        = sp_tmdb_in_library( $tmdb_data['id'] ?? '', 'movies' );
    $info_json     = htmlspecialchars( json_encode( $tmdb_data ), ENT_QUOTES, 'UTF-8' );
    $src_esc       = esc_url( $source_url );
    $xtream_chk    = $default_xtream_sync ? 'checked' : '';

    $lib_badge = $in_lib
        ? '<span class="sp-lib-badge sp-lib-exists">✓ In Library</span>'
        : '<span class="sp-lib-badge sp-lib-new">+ New</span>';

    $rating_badge = $rating
        ? '<span class="sp-rating-badge">⭐ ' . $rating . '</span>'
        : '';

    $meta_line = $year;
    if ( $genres ) $meta_line .= ' <span class="sp-meta-dot">·</span> ' . esc_html( $genres );

    ob_start(); ?>
<div class="movie-preview-card">
    <input type="checkbox" class="movie-checkbox" checked
           data-source="<?php echo $src_esc; ?>"
           data-info='<?php echo $info_json; ?>'>

    <div class="sp-card-overlay-badges">
        <?php echo $lib_badge; ?>
        <?php echo $rating_badge; ?>
    </div>

    <div class="sp-card-poster-wrap">
        <img src="<?php echo esc_url( $poster_url ); ?>"
             onerror="this.onerror=null;this.src='<?php echo $fallback_svg; ?>';"
             alt="<?php echo $title; ?>" loading="lazy">
        <div class="sp-card-poster-grad"></div>
    </div>

    <div class="movie-info">
        <h4 title="<?php echo $title; ?>"><?php echo $title; ?></h4>
        <div class="sp-card-meta"><?php echo $meta_line; ?></div>
        <?php if ( $plot_excerpt ): ?>
        <p class="sp-card-plot"><?php echo $plot_excerpt; ?></p>
        <?php endif; ?>

        <div class="sp-card-source-wrap">
            <input type="text" class="card-source-input"
                   value="<?php echo esc_attr( $source_url ); ?>"
                   placeholder="Paste video URL here…">
        </div>

        <div class="sp-card-options">
            <label class="sp-opt-label">
                <input type="checkbox" class="featured-checkbox">
                <span>⭐ Featured</span>
            </label>
            <label class="sp-opt-label sp-opt-red">
                <input type="checkbox" class="app-only-checkbox">
                <span>📱 App Only</span>
            </label>
            <label class="sp-opt-label">
                <input type="checkbox" class="xtream-sync-checkbox" <?php echo $xtream_chk; ?>>
                <span>🔗 Xtream</span>
            </label>
        </div>

        <button type="button" class="single-import-btn sp-import-btn-full"
                data-source="<?php echo $src_esc; ?>"
                data-info='<?php echo $info_json; ?>'>
            <span class="dashicons dashicons-download"></span> Import Movie
        </button>
    </div>
</div>
    <?php return ob_get_clean();
}

function sunplex_importer_require_admin() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Unauthorized', 403 );
    }
}

function sunplex_movie_import_response( $post_id, $skipped = false ) {
    $release_date = get_post_meta($post_id, 'release_date', true);
    $data = array(
        'post_id'   => $post_id,
        'post_url'  => get_permalink($post_id),
        'edit_url'  => get_edit_post_link($post_id, 'raw'),
        'title'     => get_the_title($post_id),
        'year'      => $release_date ? substr($release_date, 0, 4) : '',
        'rating'    => get_post_meta($post_id, 'imdbRating', true),
        'quality'   => get_post_meta($post_id, 'dt_quality', true) ?: '1080p',
        'poster'    => get_the_post_thumbnail_url($post_id, 'full') ?: get_post_meta($post_id, 'dt_poster', true)
    );

    if ( $skipped ) {
        $data['skipped'] = true;
    }

    return $data;
}

function sunplex_episode_import_response( $ep_post_id, $tv_post_id, $tv_title, $skipped = false ) {
    $first_air_date = get_post_meta($tv_post_id, 'first_air_date', true);
    $data = array(
        'post_id'   => $ep_post_id,
        'post_url'  => get_permalink($ep_post_id),
        'edit_url'  => get_edit_post_link($ep_post_id, 'raw'),
        'title'     => get_the_title($ep_post_id) . ' (' . $tv_title . ')',
        'year'      => $first_air_date ? substr($first_air_date, 0, 4) : '',
        'rating'    => get_post_meta($tv_post_id, 'imdbRating', true),
        'quality'   => get_post_meta($ep_post_id, 'dt_quality', true) ?: '1080p',
        'poster'    => get_the_post_thumbnail_url($tv_post_id, 'full') ?: get_post_meta($tv_post_id, 'dt_poster', true)
    );

    if ( $skipped ) {
        $data['skipped'] = true;
    }

    return $data;
}

// AJAX: Save Settings
add_action( 'wp_ajax_sunplex_save_settings', 'sunplex_save_settings' );
function sunplex_save_settings() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    
    update_option( 'sunplex_tmdb_key', sanitize_text_field( $_POST['tmdb_key'] ) );
    if ( isset( $_POST['global_trailer_start'] ) ) {
        $g_start = sanitize_text_field( $_POST['global_trailer_start'] );
        $parsed_g_start = function_exists('sunplex_parse_time_to_seconds') ? sunplex_parse_time_to_seconds($g_start) : $g_start;
        update_option( 'sunplex_global_trailer_start', $parsed_g_start );
    }
    if ( isset( $_POST['global_trailer_end'] ) ) {
        $g_end = sanitize_text_field( $_POST['global_trailer_end'] );
        $parsed_g_end = function_exists('sunplex_parse_time_to_seconds') ? sunplex_parse_time_to_seconds($g_end) : $g_end;
        update_option( 'sunplex_global_trailer_end', $parsed_g_end );
    }
    update_option( 'sunplex_default_quality', sanitize_text_field( $_POST['quality'] ) );
    update_option( 'sunplex_dup_action', sanitize_text_field( $_POST['dup_action'] ) );
    update_option( 'sunplex_hero_image_duration', intval( $_POST['hero_image_duration'] ) );
    update_option( 'sunplex_hero_video_zoom', sanitize_text_field( $_POST['hero_video_zoom'] ) );
    update_option( 'sunplex_carousel_instant_play', sanitize_text_field( $_POST['carousel_instant_play'] ) );
    update_option( 'sunplex_offscreen_lazy_load', sanitize_text_field( $_POST['offscreen_lazy_load'] ) );
    update_option( 'sunplex_autoplay_countdown', sanitize_text_field( $_POST['autoplay_countdown'] ?? 'yes' ) );
    update_option( 'sunplex_autoplay_duration_seconds', intval( $_POST['autoplay_duration_seconds'] ?? 10 ) );
    update_option( 'sunplex_player_skip_buttons', sanitize_text_field( $_POST['player_skip_buttons'] ?? 'yes' ) );
    update_option( 'sunplex_player_hold_speed', sanitize_text_field( $_POST['player_hold_speed'] ?? 'yes' ) );
    update_option( 'sunplex_player_full_names', sanitize_text_field( $_POST['player_full_names'] ?? 'no' ) );
    update_option( 'sunplex_player_ads_system', sanitize_text_field( $_POST['player_ads_system'] ?? 'yes' ) );
    update_option( 'sunplex_pre_ads', isset( $_POST['pre_ads'] ) ? array_values( array_filter( array_map( 'esc_url_raw', $_POST['pre_ads'] ) ) ) : [] );
    update_option( 'sunplex_post_ads', isset( $_POST['post_ads'] ) ? array_values( array_filter( array_map( 'esc_url_raw', $_POST['post_ads'] ) ) ) : [] );
    update_option( 'sunplex_player_buffer_time', intval( $_POST['player_buffer_time'] ?? 60 ) );
    update_option( 'sunplex_search_synonyms', sanitize_textarea_field( $_POST['search_synonyms'] ?? '' ) );
    update_option( 'sunplex_module_auto_importer', sanitize_text_field( $_POST['module_auto_importer'] ?? 'yes' ) );
    update_option( 'sunplex_module_sliders_manager', sanitize_text_field( $_POST['module_sliders_manager'] ?? 'yes' ) );
    update_option( 'sunplex_module_search_indexing', sanitize_text_field( $_POST['module_search_indexing'] ?? 'yes' ) );
    update_option( 'sunplex_module_autoplay_countdown', sanitize_text_field( $_POST['module_autoplay_countdown'] ?? 'yes' ) );
    update_option( 'sunplex_app_play_store_url', esc_url_raw( $_POST['app_play_store_url'] ?? '' ) );
    update_option( 'sunplex_app_app_store_url', esc_url_raw( $_POST['app_app_store_url'] ?? '' ) );
    update_option( 'sunplex_app_tv_url', esc_url_raw( $_POST['app_tv_url'] ?? '' ) );
    update_option( 'sunplex_app_ios_xtream_url', esc_url_raw( $_POST['app_ios_xtream_url'] ?? '' ) );
    update_option( 'sunplex_app_web_url', esc_url_raw( $_POST['app_web_url'] ?? '' ) );
    update_option( 'sunplex_app_notice_text', wp_kses_post( $_POST['app_notice_text'] ?? '' ) );
    update_option( 'sunplex_maxmind_license_key', sanitize_text_field( $_POST['maxmind_license_key'] ?? '' ) );
    
    // Xtream UI (XUI.ONE) Settings
    update_option( 'sunplex_xtream_sync_enabled', sanitize_text_field( $_POST['xtream_sync_enabled'] ?? 'no' ) );
    update_option( 'sunplex_xtream_api_url', esc_url_raw( $_POST['xtream_api_url'] ?? '' ) );
    update_option( 'sunplex_xtream_access_code', sanitize_text_field( $_POST['xtream_access_code'] ?? '' ) );
    update_option( 'sunplex_xtream_api_key', sanitize_text_field( $_POST['xtream_api_key'] ?? '' ) );
    update_option( 'sunplex_xtream_default_category', sanitize_text_field( $_POST['xtream_default_category'] ?? '' ) );
    update_option( 'sunplex_xtream_default_bouquets', sanitize_text_field( $_POST['xtream_default_bouquets'] ?? $_POST['sunplex_xtream_default_bouquets'] ?? '' ) );
    update_option( 'sunplex_xtream_default_servers', sanitize_text_field( $_POST['xtream_default_servers'] ?? '' ) );
    
    wp_send_json_success();
}

// AJAX: Scan Video Links
add_action( 'wp_ajax_sunplex_scan_movies', 'sunplex_scan_movies' );
function sunplex_scan_movies() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    
    $links = explode( "\n", sanitize_textarea_field( $_POST['links'] ?? '' ) );
    $html = '<div class="import-actions-top"><button type="button" class="button button-primary button-large import-all-btn">Import Selected (Multiple)</button></div>';
    $html .= '<div class="sunplex-preview-grid">';
    
    $default_xtream_sync = get_option( 'sunplex_xtream_sync_enabled', 'no' ) === 'yes';
    foreach ( $links as $link ) {
        $link = trim( $link );
        if ( empty( $link ) ) continue;
        $info      = sunplex_parse_filename( $link );
        $tmdb_data = sunplex_get_tmdb_info( $info['title'], $info['year'], 'movie' );
        $html     .= sp_render_movie_preview_card( $tmdb_data, $link, $default_xtream_sync );
    }
    $html .= '</div>';
    wp_send_json_success( array( 'html' => $html ) );
}

// AJAX: TMDB Direct Movie Search
add_action( 'wp_ajax_sunplex_search_tmdb_movies', 'sunplex_search_tmdb_movies' );
add_action( 'wp_ajax_sunplex_get_series_structure', 'sunplex_get_series_structure' );
add_action( 'wp_ajax_sunplex_get_full_episode_list', 'sunplex_get_full_episode_list' );
function sunplex_search_tmdb_movies() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    $query = sanitize_text_field( $_POST['query'] );
    
    $api_key = sp_sliders_get_tmdb_key();
    $url = "https://api.themoviedb.org/3/search/movie?api_key={$api_key}&query=" . urlencode($query);
    
    $response = wp_remote_get( $url );
    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    
    $html = '<div class="import-actions-top"><button type="button" class="button button-primary button-large import-all-btn">Import Selected (Multiple)</button></div>';
    $html .= '<div class="sunplex-preview-grid">';
    
    $default_xtream_sync = get_option( 'sunplex_xtream_sync_enabled', 'no' ) === 'yes';
    if ( ! empty( $data['results'] ) ) {
        foreach ( array_slice( $data['results'], 0, 10 ) as $res ) {
            $tmdb_data = array(
                'id'       => $res['id'],
                'title'    => $res['title'] ?? '',
                'year'     => substr( $res['release_date'] ?? '', 0, 4 ),
                'poster'   => $res['poster_path'] ?? '',
                'backdrop' => $res['backdrop_path'] ?? '',
                'plot'     => $res['overview'] ?? '',
                'rating'   => $res['vote_average'] ?? '',
                'genres'   => sp_tmdb_genre_names( $res['genre_ids'] ?? [] ),
                'original_language' => $res['original_language'] ?? 'en',
            );
            $html .= sp_render_movie_preview_card( $tmdb_data, '', $default_xtream_sync );
        }
    } else {
        $html .= '<div style="grid-column:1/-1;text-align:center;padding:40px;color:#94a3b8;font-size:14px;">No movies found on TMDB for this search.</div>';
    }
    $html .= '</div>';
    wp_send_json_success( array( 'html' => $html ) );
}

// AJAX: Import Movie
add_action( 'wp_ajax_sunplex_import_movie', 'sunplex_import_movie' );
function sunplex_import_movie() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    
    // Sanitize every expected key from the movie data object sent by JS
    $raw_movie   = isset($_POST['movie']) && is_array($_POST['movie']) ? $_POST['movie'] : array();
    $movie_short = array(
        'id'       => isset($raw_movie['id'])       ? intval($raw_movie['id'])                        : 0,
        'title'    => isset($raw_movie['title'])    ? sanitize_text_field($raw_movie['title'])         : '',
        'year'     => isset($raw_movie['year'])     ? sanitize_text_field($raw_movie['year'])          : '',
        'poster'   => isset($raw_movie['poster'])   ? sanitize_text_field($raw_movie['poster'])        : '',
        'backdrop' => isset($raw_movie['backdrop']) ? sanitize_text_field($raw_movie['backdrop'])      : '',
        'plot'     => isset($raw_movie['plot'])     ? wp_kses_post($raw_movie['plot'])                 : '',
        'original_language' => isset($raw_movie['original_language']) ? sanitize_text_field($raw_movie['original_language']) : 'en',
    );
    // If TMDB ID is missing, try auto-resolving TMDB ID by movie title
    if ( empty($movie_short['id']) && ! empty($movie_short['title']) ) {
        $tmdb_search = sunplex_get_tmdb_info( $movie_short['title'], $movie_short['year'], 'movie' );
        if ( ! empty($tmdb_search['id']) ) {
            $movie_short['id']     = intval($tmdb_search['id']);
            $movie_short['poster'] = $movie_short['poster'] ?: ($tmdb_search['poster'] ?? '');
            $movie_short['plot']   = $movie_short['plot']   ?: ($tmdb_search['plot'] ?? '');
            $movie_short['year']   = $movie_short['year']   ?: ($tmdb_search['year'] ?? '');
        }
    }

    if ( empty($movie_short['id']) ) {
        wp_send_json_error('Invalid or missing TMDB movie ID for "' . esc_html($movie_short['title']) . '".');
    }
    $source   = sunplex_prepare_player_url( esc_url_raw( isset($_POST['source']) ? $_POST['source'] : '' ) );
    $featured = isset($_POST['featured']) ? intval($_POST['featured']) : 0;
    $app_only = isset($_POST['app_only']) ? intval($_POST['app_only']) : 0;
    $dup_action = 'overwrite'; // Force overwrite/replace existing sources, no skip or duplicates!
    
    // Fetch FULL movie details from TMDB
    $movie = sunplex_get_full_tmdb_details( $movie_short['id'] );
    if ( ! $movie ) $movie = $movie_short; // Fallback
    
    // --- ADVANCED LANGUAGE & CATEGORY DETECTION ---
    $url_path = parse_url($source, PHP_URL_PATH);
    $orig_lang_name = sunplex_get_language_name($movie['original_language']);
    
    // Default language is the Original Language from TMDB
    $language = $orig_lang_name; 

    // 1. Check if it's South Indian based on URL path
    if (stripos($url_path, '/South.Indian/') !== false) {
        $movie['genres'][] = 'South Indian Movies';
        if (stripos($url_path, '/South.Indian/Tamil/') !== false) {
            $movie['genres'][] = 'Tamil Movies';
            $language = 'Tamil';
        } elseif (stripos($url_path, '/South.Indian/Telugu/') !== false) {
            $movie['genres'][] = 'Telugu Movies';
            $language = 'Telugu';
        } elseif (stripos($url_path, '/South.Indian/Malayalam/') !== false) {
            $movie['genres'][] = 'Malayalam Movies';
            $language = 'Malayalam';
        } elseif (stripos($url_path, '/South.Indian/Kannada/') !== false) {
            $movie['genres'][] = 'Kannada Movies';
            $language = 'Kannada';
        }
    }

    // 2. Check for Hindi Dubbed (.Hin.)
    if (stripos($source, '.Hin.') !== false) {
        $language = 'Hindi';
        $movie['genres'][] = 'Dubbed Movies';
        $movie['genres'][] = 'Hindi Dubbed';
    }

    // 3. Check for Dual Audio (.DUA.)
    if (stripos($source, '.DUA.') !== false) {
        $language = 'Dual Audio';
        $movie['genres'][] = 'Dual Audio Movies';
    }

    // 4. Check for Foreign Movies based on URL path
    if (stripos($url_path, '/Movies/Foreign/') !== false) {
        $movie['genres'][] = 'Foreign Movies';
    }

    // Check for Others based on URL path
    if (stripos($url_path, '/Movies/Others/') !== false || stripos($url_path, '/Series/Others/') !== false) {
        $movie['genres'][] = 'Others Movies';
        $language = 'Others';
    }

    // Always add Original Language Movies category
    $movie['genres'][] = $orig_lang_name . ' Movies';

    // 5. Special folder check for Hindi Movies (only if explicitly in Hindi folder)
    if (stripos($url_path, '/Movies/Hindi/') !== false) {
        $movie['genres'][] = 'Hindi Movies';
    }

    // Always add "All In One" to genres
    $movie['genres'][] = 'All In One';
    $movie['genres'] = array_unique($movie['genres']); // Remove duplicates
    
    // 1. Create/Update Movie Post
    $post_data = array(
        'post_title'   => $movie['title'],
        'post_content' => $movie['plot'],
        'post_status'  => 'publish',
        'post_type'    => 'movies'
    );
    
    // Set Release Date as Published Date (post_date)
    if ( ! empty( $movie['release_date'] ) ) {
        $post_data['post_date'] = $movie['release_date'] . ' 00:00:00';
        $post_data['post_date_gmt'] = get_gmt_from_date( $post_data['post_date'] );
    }
    
    // Set Last Edited Date (post_modified) to Current Time so Featured slider can sort by it
    $post_data['post_modified'] = current_time('mysql');
    $post_data['post_modified_gmt'] = current_time('mysql', 1);
    
    $existing = get_posts(array(
        'post_type'  => 'movies',
        'meta_query' => array(
            'relation' => 'OR',
            array('key' => 'ids', 'value' => $movie['id']),
            array('key' => 'idtmdb', 'value' => $movie['id'])
        ),
        'posts_per_page' => 1
    ));

    if (empty($existing) && !empty($movie['title'])) {
        $existing = get_posts(array(
            'post_type'   => 'movies',
            'title'       => $movie['title'],
            'post_status' => 'any',
            'posts_per_page' => 1
        ));
    }

    if ( ! empty( $existing ) ) {
        $post_id = $existing[0]->ID;
        $post_data['ID'] = $post_id;
        wp_update_post( $post_data );
    } else {
        $post_id = wp_insert_post( $post_data );
    }
    
    // WordPress wp_insert_post forces post_modified to match post_date on new posts.
    // We must manually override it in the database to ensure the Featured Slider/Latest Features sorts correctly.
    if ( $post_id ) {
        global $wpdb;
        $wpdb->update(
            $wpdb->posts,
            array(
                'post_modified'     => current_time('mysql'),
                'post_modified_gmt' => current_time('mysql', 1)
            ),
            array( 'ID' => $post_id )
        );
        
        // Debugging: Log the update
        if ( defined('WP_DEBUG') && WP_DEBUG ) {
            error_log('Sunplex: Movie post ID ' . $post_id . ' modified date updated for Latest Features.');
        }
    }

    if ( $post_id ) {
        // 2. Set Meta Data (Dooplay Specific)
        update_post_meta( $post_id, 'idtmdb', $movie['id'] ); // Fixed key!
        update_post_meta( $post_id, 'ids', $movie['id'] );
        update_post_meta( $post_id, 'dt_poster', $movie['poster'] );
        update_post_meta( $post_id, 'dt_backdrop', $movie['backdrop'] );
        update_post_meta( $post_id, 'imagenes', $movie['backdrops'] );
        update_post_meta( $post_id, 'dt_backdrops', $movie['backdrops'] );
        update_post_meta( $post_id, 'id_imdb', $movie['imdb_id'] );
        update_post_meta( $post_id, 'imdbRating', $movie['rating'] );
        update_post_meta( $post_id, 'imdbVotes', $movie['vote_count'] );
        update_post_meta( $post_id, 'vote_average', $movie['rating'] );
        update_post_meta( $post_id, 'vote_count', $movie['vote_count'] );
        update_post_meta( $post_id, 'Rated', isset($movie['rated']) ? $movie['rated'] : '' );
        update_post_meta( $post_id, 'Country', isset($movie['country']) ? $movie['country'] : '' );
        update_post_meta( $post_id, 'release_date', $movie['release_date'] );
        update_post_meta( $post_id, 'first_air_date', $movie['release_date'] );
        update_post_meta( $post_id, 'dt_release_date', $movie['release_date'] );
        update_post_meta( $post_id, 'releasedate', $movie['release_date'] );
        update_post_meta( $post_id, 'air_date', $movie['release_date'] );
        if ( ! empty( $movie['year'] ) ) {
            update_post_meta( $post_id, 'year', $movie['year'] );
        } elseif ( ! empty( $movie['release_date'] ) ) {
            update_post_meta( $post_id, 'year', substr( $movie['release_date'], 0, 4 ) );
        }
        update_post_meta( $post_id, 'runtime', $movie['runtime'] );
        update_post_meta( $post_id, 'youtube_id', $movie['youtube_id'] );
        update_post_meta( $post_id, 'original_title', $movie['original_title'] );
        update_post_meta( $post_id, 'tagline', $movie['tagline'] );
        update_post_meta( $post_id, 'dt_cast', $movie['cast_meta'] );
        update_post_meta( $post_id, 'dt_dir', $movie['director_meta'] );
        
        if ( $featured === 1 ) {
            update_post_meta( $post_id, 'featured', '1' );
            update_post_meta( $post_id, 'dt_featured_post', '1' );
        }
        update_post_meta( $post_id, '_sunplex_app_only', $app_only ? '1' : '0' );
        
        // 3. Set Taxonomies (Year, Genres, Cast, Director, Tags)
        if ( ! empty( $movie['year'] ) ) wp_set_object_terms( $post_id, $movie['year'], 'dtyear' );
        if ( ! empty( $movie['genres'] ) ) {
            wp_set_object_terms( $post_id, $movie['genres'], 'genres' );
            wp_set_object_terms( $post_id, $movie['genres'], 'post_tag' ); // Duplicate to standard tags
        }
        if ( ! empty( $movie['cast'] ) ) wp_set_object_terms( $post_id, $movie['cast'], 'dtcast' );
        if ( ! empty( $movie['director'] ) ) wp_set_object_terms( $post_id, $movie['director'], 'dtdirector' );

        // Upload Featured Image
        sunplex_sideload_image( $movie['poster'], $post_id, $movie['title'] );

        // 4. Set Video Source & Download Links (Only if URL is provided)
        if ( ! empty( $source ) ) {
            $quality = sunplex_detect_quality( $source );
            $server = sunplex_detect_server( $source );
            
            // Save quality to post meta and taxonomy
            $quality = (stripos($source, '.DUA.') !== false) ? 'Dual Audio' : '1080p';
            
            update_post_meta( $post_id, 'dt_quality', $quality );
            wp_set_object_terms( $post_id, $quality, 'dtquality' );

            // Extract server hostname for Links section server name
            $parsed_url = parse_url($source);
            $server_host = isset($parsed_url['host']) ? $parsed_url['host'] : $server;

            // Language Code Mapping for Dooplay Flag Language
            $lang_map = array(
                'hindi' => 'in', // Dooplay uses 'in' for Hindi
                'english' => 'en',
                'bengali' => 'inb', // Dooplay uses 'inb'
                'tamil' => 'ta',
                'telugu' => 'te',
                'malayalam' => 'ml',
                'kannada' => 'kn',
                'korean' => 'kr', // Dooplay uses 'kr'
                'spanish' => 'es'
            );
            $lang_code = isset($lang_map[strtolower($language)]) ? $lang_map[strtolower($language)] : strtolower(substr($language, 0, 2));

            // 1. Repeatable fields (Older/Custom Dooplay)
            $existing_repeatable = get_post_meta( $post_id, 'repeatable_fields', true );
            if ( ! is_array( $existing_repeatable ) ) $existing_repeatable = array();
            if ( $dup_action === 'overwrite' ) $existing_repeatable = array();
            
            $is_duplicate = false;
            foreach ( $existing_repeatable as $src ) {
                if ( isset($src['url']) && $src['url'] === $source ) {
                    $is_duplicate = true; break;
                }
            }
            
            if ( ! $is_duplicate ) {
                $existing_repeatable[] = array(
                    'name' => $server,
                    'type' => 'mp4',
                    'url'  => $source,
                    'select' => 'mp4',
                    'idioma' => $lang_code,
                    'sub_links_bn' => '',
                    'sub_links_en' => ''
                );
                update_post_meta( $post_id, 'repeatable_fields', $existing_repeatable );
            }
            
            // 2. Player options (Standard Dooplay)
            $existing_player = get_post_meta( $post_id, 'player_options', true );
            if ( ! is_array( $existing_player ) ) $existing_player = array();
            if ( $dup_action === 'overwrite' ) $existing_player = array();
            
            $is_duplicate_player = false;
            foreach ( $existing_player as $src ) {
                if ( isset($src['url']) && $src['url'] === $source ) {
                    $is_duplicate_player = true; break;
                }
            }
            
            if ( ! $is_duplicate_player ) {
                $existing_player[] = array(
                    'name' => $server,
                    'select' => 'mp4',
                    'idioma' => $lang_code,
                    'url'  => $source,
                    'sub_links_bn' => '',
                    'sub_links_en' => ''
                );
                update_post_meta( $post_id, 'player_options', $existing_player );
            }

            // 5. Create Download Link
            $download_url = str_ireplace('/index.m3u8', '', $source);
            
            $existing_links = get_posts(array(
                'post_type'      => 'dt_links',
                'post_parent'    => $post_id,
                'posts_per_page' => -1,
                'post_status'    => 'any'
            ));

            if ( $dup_action === 'overwrite' ) {
                foreach ( $existing_links as $link_post ) {
                    wp_delete_post( $link_post->ID, true );
                }
                $existing_links = array();
            }
            
            $link_exists = false;
            foreach ($existing_links as $link_post) {
                $existing_url = get_post_meta($link_post->ID, '_dool_url', true);
                if ($existing_url === $download_url) {
                    $link_exists = true;
                    break;
                }
            }
            
            // Smart way to get remote file size
            $size = '';
            $head_response = wp_remote_head( $download_url, array( 'timeout' => 1, 'redirection' => 0 ) );
            if ( ! is_wp_error( $head_response ) ) {
                $bytes = wp_remote_retrieve_header( $head_response, 'content-length' );
                if ( $bytes ) {
                    $size = size_format( $bytes, 2 );
                }
            }
            
            // Determine Download Language
            $dool_lang = $language;
            
            if ( ! $link_exists ) {
                $link_id = wp_insert_post( array(
                    'post_title'   => 'HLS Source',
                    'post_status'  => 'publish',
                    'post_type'    => 'dt_links',
                    'post_parent'  => $post_id,
                    'post_author'  => get_current_user_id()
                ));
                
                if ( $link_id ) {
                    update_post_meta( $link_id, '_dool_url', $download_url );
                    update_post_meta( $link_id, '_dool_type', 'Download' ); 
                    update_post_meta( $link_id, '_dool_lang', $dool_lang );
                    update_post_meta( $link_id, '_dool_quality', '1080p' );
                    update_post_meta( $link_id, '_dool_size', $size );
                }
            }
        }
    }

    if ( function_exists( 'sp_index_post_data' ) ) {
        sp_index_post_data( $post_id );
    }

    if ( function_exists( 'sunplex_prewarm_slider_caches' ) ) {
        sunplex_prewarm_slider_caches();
    }

    // Purge DooPlay and page caches so the player immediately loads without needing manual post resaving
    sunplex_clear_entry_cache( $post_id );

    // Sync to Xtream UI (XUI.ONE) if requested
    $default_sync = ( get_option( 'sunplex_xtream_sync_enabled', 'no' ) === 'yes' ) ? 1 : 0;
    $xtream_sync  = isset( $_POST['xtream_sync'] ) ? intval( $_POST['xtream_sync'] ) : $default_sync;
    update_post_meta( $post_id, '_sunplex_sync_to_xtream', $xtream_sync ? '1' : '0' );
    if ( $xtream_sync === 1 && function_exists( 'sunplex_sync_movie_to_xtream' ) ) {
        sunplex_sync_movie_to_xtream( $post_id );
    }
    
    if ( ob_get_length() > 0 ) {
        ob_clean();
    }

    $response = sunplex_movie_import_response( $post_id );
    if ( function_exists( 'sp_log_import' ) ) {
        sp_log_import( 'movie', $response['title'], 'success', $response['post_url'] );
    }
    wp_send_json_success( $response );
}

/**
 * Helper: Get Full TMDB Details
 */
function sunplex_get_full_tmdb_details( $tmdb_id ) {
    if ( empty( $tmdb_id ) ) return false;
    
    $api_key = sp_sliders_get_tmdb_key();
    // Fetch movie details + credits + videos + images + release_dates
    $url = "https://api.themoviedb.org/3/movie/{$tmdb_id}?api_key={$api_key}&append_to_response=credits,videos,images,release_dates";
    
    $response = wp_remote_get( $url );
    if ( is_wp_error( $response ) ) return false;
    
    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( empty( $data ) ) return false;
    
    // Extract Cast
    $cast = array();
    $cast_meta = '';
    if ( ! empty( $data['credits']['cast'] ) ) {
        foreach ( array_slice( $data['credits']['cast'], 0, 10 ) as $person ) {
            $cast[] = $person['name'];
            $cast_meta .= '[' . $person['profile_path'] . ';' . $person['name'] . ',' . $person['character'] . ']';
        }
    }
    
    // Extract Director
    $director = array();
    $dir_meta = '';
    if ( ! empty( $data['credits']['crew'] ) ) {
        foreach ( $data['credits']['crew'] as $person ) {
            if ( $person['job'] === 'Director' ) {
                $director[] = $person['name'];
                $dir_meta .= '[' . $person['profile_path'] . ';' . $person['name'] . ']';
            }
        }
    }
    
    // Extract Genres
    $genres = array();
    if ( ! empty( $data['genres'] ) ) {
        foreach ( $data['genres'] as $genre ) {
            $genres[] = $genre['name'];
        }
    }
    
    // Extract YouTube Trailer
    $youtube_id = '';
    if ( ! empty( $data['videos']['results'] ) ) {
        foreach ( $data['videos']['results'] as $video ) {
            if ( $video['site'] === 'YouTube' && $video['type'] === 'Trailer' ) {
                $youtube_id = '[' . $video['key'] . ']';
                break;
            }
        }
    }
    
    // Extract Backdrops
    $backdrops = array();
    if ( ! empty( $data['images']['backdrops'] ) ) {
        foreach ( array_slice( $data['images']['backdrops'], 0, 10 ) as $bd ) {
            $backdrops[] = $bd['file_path'];
        }
    }
    $backdrops_str = implode("\n", $backdrops);
    
    // Extract Rated (US Certification)
    $rated = '';
    if ( ! empty( $data['release_dates']['results'] ) ) {
        foreach ( $data['release_dates']['results'] as $rd ) {
            if ( $rd['iso_3166_1'] === 'US' && ! empty( $rd['release_dates'][0]['certification'] ) ) {
                $rated = $rd['release_dates'][0]['certification'];
                break;
            }
        }
    }

    // Extract Country
    $country = '';
    if ( ! empty( $data['production_countries'] ) ) {
        $countries = array();
        foreach ( $data['production_countries'] as $pc ) {
            $countries[] = $pc['name'];
        }
        $country = implode(', ', $countries);
    }
    
    return array(
        'id'             => $data['id'],
        'imdb_id'        => isset($data['imdb_id']) ? $data['imdb_id'] : '',
        'title'          => isset($data['title']) ? $data['title'] : '',
        'original_title' => isset($data['original_title']) ? $data['original_title'] : '',
        'plot'           => isset($data['overview']) ? $data['overview'] : '',
        'poster'         => isset($data['poster_path']) ? $data['poster_path'] : '',
        'backdrop'       => isset($data['backdrop_path']) ? $data['backdrop_path'] : '',
        'backdrops'      => $backdrops_str,
        'rating'         => isset($data['vote_average']) ? $data['vote_average'] : '',
        'vote_count'     => isset($data['vote_count']) ? $data['vote_count'] : '',
        'rated'          => $rated,
        'country'        => $country,
        'release_date'   => isset($data['release_date']) ? $data['release_date'] : '',
        'year'           => isset($data['release_date']) ? substr( $data['release_date'], 0, 4 ) : '',
        'runtime'        => isset($data['runtime']) ? $data['runtime'] : '',
        'tagline'        => isset($data['tagline']) ? $data['tagline'] : '',
        'genres'         => $genres,
        'cast'           => $cast,
        'director'       => $director,
        'cast_meta'      => $cast_meta,
        'director_meta'  => $dir_meta,
        'youtube_id'     => $youtube_id,
        'original_language' => isset($data['original_language']) ? $data['original_language'] : 'en'
    );
}

/**
 * Helper: Get Full TV Show Details
 */
function sunplex_get_full_tv_details( $tmdb_id ) {
    if ( empty( $tmdb_id ) ) return false;
    
    $api_key = sp_sliders_get_tmdb_key();
    $url = "https://api.themoviedb.org/3/tv/{$tmdb_id}?api_key={$api_key}&append_to_response=credits,videos,images";
    
    $response = wp_remote_get( $url );
    if ( is_wp_error( $response ) ) return false;
    
    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( empty( $data ) || isset($data['status_code']) ) return false;
    
    // Extract Cast
    $cast = array();
    $cast_meta = '';
    if ( ! empty( $data['credits']['cast'] ) ) {
        foreach ( array_slice( $data['credits']['cast'], 0, 10 ) as $person ) {
            $cast[] = $person['name'];
            $cast_meta .= '[' . $person['profile_path'] . ';' . $person['name'] . ',' . $person['character'] . ']';
        }
    }
    
    // Extract Creator
    $creator = array();
    $creator_meta = '';
    if ( ! empty( $data['created_by'] ) ) {
        foreach ( $data['created_by'] as $person ) {
            $creator[] = $person['name'];
            $creator_meta .= '[' . $person['profile_path'] . ';' . $person['name'] . ']';
        }
    }
    
    // Extract Genres
    $genres = array();
    if ( ! empty( $data['genres'] ) ) {
        foreach ( $data['genres'] as $genre ) {
            $genres[] = $genre['name'];
        }
    }
    
    // Extract YouTube Trailer
    $youtube_id = '';
    if ( ! empty( $data['videos']['results'] ) ) {
        foreach ( $data['videos']['results'] as $video ) {
            if ( $video['site'] === 'YouTube' && $video['type'] === 'Trailer' ) {
                $youtube_id = '[' . $video['key'] . ']';
                break;
            }
        }
    }
    
    // Extract Backdrops
    $backdrops = array();
    if ( ! empty( $data['images']['backdrops'] ) ) {
        foreach ( array_slice( $data['images']['backdrops'], 0, 10 ) as $bd ) {
            $backdrops[] = $bd['file_path'];
        }
    }
    $backdrops_str = implode("\n", $backdrops);
    
    $country = '';
    if ( ! empty( $data['production_countries'] ) ) {
        $countries = array();
        foreach ( $data['production_countries'] as $pc ) {
            $countries[] = $pc['name'];
        }
        $country = implode(', ', $countries);
    }
    
    return array(
        'id'             => $data['id'],
        'title'          => isset($data['name']) ? $data['name'] : '',
        'original_title' => isset($data['original_name']) ? $data['original_name'] : '',
        'plot'           => isset($data['overview']) ? $data['overview'] : '',
        'poster'         => isset($data['poster_path']) ? $data['poster_path'] : '',
        'backdrop'       => isset($data['backdrop_path']) ? $data['backdrop_path'] : '',
        'backdrops'      => $backdrops_str,
        'rating'         => isset($data['vote_average']) ? $data['vote_average'] : '',
        'vote_count'     => isset($data['vote_count']) ? $data['vote_count'] : '',
        'country'        => $country,
        'first_air_date' => isset($data['first_air_date']) ? $data['first_air_date'] : '',
        'last_air_date'  => isset($data['last_air_date']) ? $data['last_air_date'] : '',
        'year'           => isset($data['first_air_date']) ? substr( $data['first_air_date'], 0, 4 ) : '',
        'runtime'        => isset($data['episode_run_time'][0]) ? $data['episode_run_time'][0] . ' min' : '',
        'genres'         => $genres,
        'cast'           => $cast,
        'creator'        => $creator,
        'cast_meta'      => $cast_meta,
        'creator_meta'   => $creator_meta,
        'youtube_id'     => $youtube_id,
        'number_of_seasons' => isset($data['number_of_seasons']) ? $data['number_of_seasons'] : '',
        'number_of_episodes' => isset($data['number_of_episodes']) ? $data['number_of_episodes'] : '',
        'original_language' => isset($data['original_language']) ? $data['original_language'] : 'en'
    );
}

/**
 * Helper: Clean Series Title from Season/Episode tags and parentheses (e.g. "Teen Tigada (S01.E09)" -> "Teen Tigada")
 */
function sunplex_clean_series_name( $title ) {
    if ( empty( $title ) ) return '';
    
    // First decode html entities
    $title = html_entity_decode( $title, ENT_QUOTES, 'UTF-8' );

    // Remove (S01.E09), [S01E09], (S01), (Season 1), (1x09), (1×09), (S20E68), etc.
    $title = preg_replace( '/\s*[\(\[\{]\s*(?:S\d+[\s\.\-_]*E\d+|S\d+|Season\s*\d+|\d+\s*[xX\x{00D7}]\s*\d+|Episode\s*\d+)[^\)\]\}]*[\)\]\}]/iu', '', $title );

    // Remove bare S01E09, Season 1, 1x09, 1×09, Episode 1, etc. at end or preceded by dash/colon, and everything following it
    $title = preg_replace( '/\s*[:\-\x{2013}\x{2014}\s]+\s*(?:S\d+[\s\.\-_]*E\d+|S\d+|Season\s*\d+|\d+\s*[xX\x{00D7}]\s*\d+|Episode\s*\d+).*$/iu', '', $title );

    // Remove any leftover : 1x01, : 1×01, : 1x1 - Episode 1 patterns
    $title = preg_replace( '/:\s*\d+\s*[xX\x{00D7}]\s*\d+.*$/iu', '', $title );

    // Remove leftover empty brackets
    $title = preg_replace( '/\(\s*\)|\[\s*\]|\{\s*\}/', '', $title );

    // Clean up multiple hyphens / en-dashes / em-dashes and trailing dashes
    $title = preg_replace( '/[\s\-\x{2013}\x{2014}]{2,}/u', ' ', $title );
    $title = trim( $title, " \t\n\r\0\x0B-:\x{2013}\x{2014}" );
    
    return trim( preg_replace( '/\s+/u', ' ', $title ) );
}

/**
 * Helper: Parse Filename for Title and Year
 */
function sunplex_parse_filename( $url ) {
    $path = parse_url( $url, PHP_URL_PATH );
    $parts = explode( '/', trim( $path, '/' ) );
    
    // Get the last part
    $filename = end( $parts );
    
    // If filename is generic like index.m3u8, take the parent folder
    if ( preg_match( '/^index\.(m3u8|mp4|mkv)$/i', $filename ) ) {
        $filename = prev( $parts );
    }

    $year = '';
    
    // Extract year (19xx or 20xx)
    if ( preg_match( '/(19|20)\d{2}/', $filename, $matches ) ) {
        $year = $matches[0];
        $title = substr( $filename, 0, strpos( $filename, $year ) );
    } else {
        $title = str_replace( array('.mp4', '.mkv', '.m3u8'), '', $filename );
    }
    
    // Clean up junk
    $junk = array( '1080p', '720p', '480p', '2160p', '4k', 'x264', 'x265', 'h264', 'h265', 'aac', 'dua', 'bts', 'vtl', 'bluray', 'webrip', 'web-dl' );
    $title = str_ireplace( $junk, '', $title );
    $title = str_replace( array( '.', '_', '-' ), ' ', $title );
    $title = preg_replace( '/\s+/', ' ', $title );
    
    return array( 'title' => trim($title), 'year' => $year );
}

/**
 * Helper: Auto-append /index.m3u8 to .mp4 links for HLS playback
 */
function sunplex_prepare_player_url( $url ) {
    if ( empty($url) ) return $url;
    $path = parse_url($url, PHP_URL_PATH);
    if ( $path && preg_match('/\.mp4$/i', $path) ) {
        if ( stripos($url, '/index.m3u8') === false ) {
            if ( strpos($url, '?') !== false ) {
                $parts = explode('?', $url, 2);
                $url = $parts[0] . '/index.m3u8?' . $parts[1];
            } else {
                $url .= '/index.m3u8';
            }
        }
    }
    return $url;
}

/**
 * Helper: Detect Quality
 */
function sunplex_detect_quality( $filename ) {
    if ( stripos( $filename, 'hall.print' ) !== false || stripos( $filename, 'hallprint' ) !== false || stripos( $filename, 'hall print' ) !== false ) return 'Hall Print';
    if ( stripos( $filename, '1080p' ) !== false ) return '1080p';
    if ( stripos( $filename, '720p' ) !== false ) return '720p';
    if ( stripos( $filename, '2160p' ) !== false || stripos( $filename, '4k' ) !== false ) return '4K';
    return get_option( 'sunplex_default_quality', '1080p' );
}

/**
 * Helper: Detect Server
 */
function sunplex_detect_server( $url ) {
    return 'HLS Source';
}

/**
 * Helper: Get TMDB Data
 */
function sunplex_get_tmdb_info( $title, $year = '', $type = 'movie' ) {
    if ( empty( $title ) ) {
        return array( 'title' => $title, 'year' => $year, 'id' => '', 'poster' => '', 'plot' => '', 'rating' => '', 'genres' => [] );
    }

    $api_key = sp_sliders_get_tmdb_key();
    if ( empty( $api_key ) ) {
        return array( 'title' => $title, 'year' => $year, 'id' => '', 'poster' => '', 'plot' => '', 'rating' => '', 'genres' => [] );
    }

    $clean_title = trim( $title );
    $query = urlencode( $clean_title );
    
    // 1st attempt: Search with exact title and year (if year is provided)
    $url = "https://api.themoviedb.org/3/search/{$type}?api_key={$api_key}&query={$query}";
    if ( $year ) {
        $url .= "&year={$year}";
    }
    
    $response = wp_remote_get( $url, array( 'timeout' => 8, 'sslverify' => true ) );
    $data = ! is_wp_error( $response ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : array();
    
    // 2nd attempt: If year search returned no results, retry search WITHOUT year restriction
    if ( empty( $data['results'] ) && ! empty( $year ) ) {
        $url_no_year = "https://api.themoviedb.org/3/search/{$type}?api_key={$api_key}&query={$query}";
        $response = wp_remote_get( $url_no_year, array( 'timeout' => 8, 'sslverify' => true ) );
        $data = ! is_wp_error( $response ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : array();
    }
    
    // 3rd attempt: If still no results, try multi-search (handles movie vs tv show mismatch)
    if ( empty( $data['results'] ) ) {
        $url_multi = "https://api.themoviedb.org/3/search/multi?api_key={$api_key}&query={$query}";
        $response = wp_remote_get( $url_multi, array( 'timeout' => 8, 'sslverify' => true ) );
        $data = ! is_wp_error( $response ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : array();
    }

    if ( ! empty( $data['results'] ) ) {
        $res = $data['results'][0];
        foreach ( $data['results'] as $item ) {
            if ( ! empty( $item['poster_path'] ) ) {
                $res = $item;
                break;
            }
        }

        $res_title = $res['title'] ?? ( $res['name'] ?? $title );
        $res_date  = $res['release_date'] ?? ( $res['first_air_date'] ?? '' );
        $res_year  = ! empty( $res_date ) ? substr( $res_date, 0, 4 ) : $year;

        return array(
            'id'       => $res['id'],
            'title'    => $res_title,
            'year'     => $res_year,
            'poster'   => $res['poster_path'] ?? '',
            'backdrop' => $res['backdrop_path'] ?? '',
            'plot'     => $res['overview'] ?? '',
            'rating'   => isset( $res['vote_average'] ) ? $res['vote_average'] : '',
            'genres'   => sp_tmdb_genre_names( $res['genre_ids'] ?? [] ),
            'original_language' => $res['original_language'] ?? 'en',
        );
    }

    return array( 'title' => $title, 'year' => $year, 'id' => '', 'poster' => '', 'plot' => '', 'rating' => '', 'genres' => [] );
}

// AJAX: Search Series
add_action( 'wp_ajax_sunplex_search_series', 'sunplex_search_series' );
function sunplex_search_series() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    $raw_query = sanitize_text_field( $_POST['query'] );
    $query = sunplex_clean_series_name( $raw_query );
    if ( empty( $query ) ) {
        $query = $raw_query;
    }
    
    $api_key = sp_sliders_get_tmdb_key();
    $url = "https://api.themoviedb.org/3/search/tv?api_key={$api_key}&query=" . urlencode($query);
    $response = function_exists('sunplex_remote_get_tmdb') ? sunplex_remote_get_tmdb($url) : wp_remote_get($url, array('timeout' => 15));
    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    
    $html = '<div class="series-results-grid">';
    if ( ! empty( $data['results'] ) ) {
        foreach ( array_slice($data['results'], 0, 6) as $res ) {
            $series_id = $res['id'];
            $exists = get_posts(array(
                'post_type'  => 'tvshows',
                'meta_query' => array(
                    'relation' => 'OR',
                    array('key' => 'ids', 'value' => $series_id),
                    array('key' => 'idtmdb', 'value' => $series_id)
                ),
                'posts_per_page' => 1,
                'fields' => 'ids'
            ));
            
            $in_lib = ! empty( $exists );
            $year   = isset( $res['first_air_date'] ) ? substr( $res['first_air_date'], 0, 4 ) : '';
            $rating = isset( $res['vote_average'] ) ? number_format( floatval( $res['vote_average'] ), 1 ) : '';
            $genres = sp_tmdb_genre_names( $res['genre_ids'] ?? [] );
            $genre_str = $genres ? implode( ', ', array_slice( $genres, 0, 2 ) ) : '';
            $poster_url = $res['poster_path']
                ? 'https://image.tmdb.org/t/p/w300' . $res['poster_path']
                : sunplex_get_poster_url( '' );
            $lib_class = $in_lib ? 'sp-lib-exists' : 'sp-lib-new';
            $lib_label = $in_lib ? '✓ In Library' : '+ New';

            $html .= '<div class="series-item" data-id="'.esc_attr($res['id']).'" data-name="'.esc_attr($res['name']).'" data-poster="'.esc_attr($res['poster_path'] ?? '').'" data-year="'.esc_attr($year).'">';
            $html .=   '<div class="si-poster-wrap">';
            $html .=     '<img src="'.esc_url($poster_url).'" alt="'.esc_attr($res['name']).'" loading="lazy">';
            $html .=     '<div class="si-poster-grad"></div>';
            $html .=     '<span class="sp-lib-badge '.$lib_class.'">'.$lib_label.'</span>';
            if ( $rating ) $html .= '<span class="sp-rating-badge si-rating">⭐ '.$rating.'</span>';
            $html .=   '</div>';
            $html .=   '<div class="si-content">';
            $html .=     '<h4>'.esc_html($res['name']).'</h4>';
            $html .=     '<div class="si-meta">';
            if ( $year ) $html .= '<span class="si-year">'.$year.'</span>';
            if ( $genre_str ) $html .= '<span class="si-genres"> · '.esc_html($genre_str).'</span>';
            $html .=     '</div>';
            if ( ! empty( $res['overview'] ) ) {
                $html .= '<p class="si-plot">'.esc_html( mb_strimwidth( $res['overview'], 0, 80, '…' ) ).'</p>';
            }
            $html .=     '<button class="si-select-btn">Select Series →</button>';
            $html .=   '</div>';
            $html .= '</div>';
        }
    }
    $html .= '</div>';
    
    wp_send_json_success( array( 'html' => $html ) );
}

/**
 * AJAX: Get local status for a series
 */
add_action( 'wp_ajax_sunplex_get_local_series_status', 'sunplex_get_local_series_status' );
function sunplex_get_local_series_status() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    $series_id = sanitize_text_field($_POST['series_id']);
    
    $episodes = get_posts(array(
        'post_type'  => 'episodes',
        'meta_query' => array(
            array('key' => 'ids', 'value' => $series_id)
        ),
        'posts_per_page' => -1,
        'fields' => 'ids'
    ));
    
    $linked_count = 0;
    foreach ($episodes as $ep) {
        $links = get_post_meta($ep->ID, 'repeatable_fields', true);
        if ( !empty($links) ) $linked_count++;
    }

    wp_send_json_success(array(
        'total' => count($episodes),
        'linked' => $linked_count
    ));
}

// AJAX: Scan Series Episodes
add_action( 'wp_ajax_sunplex_scan_series', 'sunplex_scan_series' );
function sunplex_scan_series() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    $links = explode( "\n", sanitize_textarea_field( $_POST['links'] ?? '' ) );
    $series_id = sanitize_text_field( $_POST['series_id'] ?? '' );
    
    $html = '<div class="series-step-four-header"><span class="step-number"><span class="dashicons dashicons-upload"></span></span><div><h3>Step 4: Import & Link Episodes</h3><p>Review matched episodes, then import and link them to the selected series.</p></div></div>';
    $html .= '<div class="import-actions-top"><button class="button button-primary button-large import-all-series-btn">Import & Link Episodes</button></div>';
    $html .= '<table class="wp-list-table widefat fixed striped">';
    $html .= '<thead><tr><th>File</th><th>Season</th><th>Episode</th><th>Status</th></tr></thead><tbody>';
    
    foreach ( $links as $link ) {
        $link = trim( $link );
        if ( empty( $link ) ) continue;
        
        $match = sunplex_parse_episode( $link );
        
        $html .= '<tr class="series-import-row" data-link="'.esc_attr($link).'">';
        $html .= '<td>'.basename($link).'</td>';
        $html .= '<td>S'.$match['season'].'</td>';
        $html .= '<td>E'.$match['episode'].'</td>';
        $html .= '<td class="status-cell"><span class="status-ready">Ready</span></td>';
        $html .= '</tr>';
    }
    $html .= '</tbody></table>';
    
    wp_send_json_success( array( 'html' => $html ) );
}

/**
 * Helper: Parse Episode Info (S01E01)
 */
function sunplex_parse_episode( $filename ) {
    $season = '1';
    $episode = '1';
    
    if ( preg_match( '/S(\d+)[^a-z0-9]*E(\d+)/i', $filename, $matches ) ) {
        $season = intval($matches[1]);
        $episode = intval($matches[2]);
    } elseif ( preg_match( '/(\d+)\s*x\s*(\d+)/i', $filename, $matches ) ) {
        $season = intval($matches[1]);
        $episode = intval($matches[2]);
    }
    
    return array( 'season' => $season, 'episode' => $episode );
}

// AJAX: Import Series Episode
add_action( 'wp_ajax_sunplex_import_episode', 'sunplex_import_episode' );
function sunplex_import_episode() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    
    $series_id   = isset($_POST['series_id']) ? sanitize_text_field($_POST['series_id']) : '';
    $link        = isset($_POST['link']) ? sunplex_prepare_player_url( esc_url_raw( $_POST['link'] ) ) : '';
    $dup_action  = 'overwrite'; // Force overwrite/replace existing sources, no skip or duplicates!

    // Initialize $tv_post_id to prevent undefined variable PHP notices
    $tv_post_id = 0;

    // Support for metadata-only sync (no link)
    $season_num  = isset($_POST['season_num']) ? intval($_POST['season_num']) : 0;
    $episode_num = isset($_POST['episode_num']) ? intval($_POST['episode_num']) : 0;

    if ( empty($series_id) ) wp_send_json_error('Missing Series ID');
    
    // If link is provided, parse season/episode from it (overrides manual)
    if ( ! empty($link) ) {
        $match = sunplex_parse_episode( $link );
        if ( ! $match ) wp_send_json_error('Could not parse Season/Episode from link: ' . $link);
        $season_num  = intval($match['season']);
        $episode_num = intval($match['episode']);
    }

    if ( $season_num <= 0 || $episode_num <= 0 ) {
        wp_send_json_error('Invalid Season or Episode number');
    }
    
    // 1. Fetch TV Data from TMDB if TV Show doesn't exist
    $existing_tv = get_posts(array(
        'post_type'  => 'tvshows',
        'meta_query' => array(
            'relation' => 'OR',
            array('key' => 'ids', 'value' => $series_id),
            array('key' => 'idtmdb', 'value' => $series_id),
            array('key' => 'dt_id', 'value' => $series_id)
        ),
        'posts_per_page' => 1
    ));
    
    if ( empty($existing_tv) && !empty($series_id) ) {
        $temp_tv = sunplex_get_full_tv_details($series_id);
        if ($temp_tv && !empty($temp_tv['title'])) {
            $existing_tv = get_posts(array(
                'post_type'   => 'tvshows',
                'title'       => $temp_tv['title'],
                'post_status' => 'any',
                'posts_per_page' => 1
            ));
        }
    }
    
    $tv_title = 'TV Series';
    if ( empty( $existing_tv ) ) {
        $tv_data = sunplex_get_full_tv_details( $series_id );

        if ( ! $tv_data ) {
            wp_send_json_error( 'TMDB API error: could not fetch TV show details for series ID ' . esc_html($series_id) );
        }

        if ( $tv_data ) {
            $tv_title = $tv_data['title'];
            $air_date = $tv_data['first_air_date'] ? $tv_data['first_air_date'] . ' 12:00:00' : current_time('mysql');

            $tv_post_id = wp_insert_post(array(
                'post_title'   => $tv_title,
                'post_content' => $tv_data['plot'],
                'post_status'  => 'publish',
                'post_type'    => 'tvshows',
                'post_date'    => $air_date,
                'post_date_gmt'=> get_gmt_from_date($air_date)
            ));

            update_post_meta( $tv_post_id, 'ids', $tv_data['id'] );
            update_post_meta( $tv_post_id, 'idtmdb', $tv_data['id'] );
            update_post_meta( $tv_post_id, 'dt_id', $tv_data['id'] );
            update_post_meta( $tv_post_id, 'dt_poster', $tv_data['poster'] );
            update_post_meta( $tv_post_id, 'dt_backdrop', $tv_data['backdrop'] );
            update_post_meta( $tv_post_id, 'imagenes', $tv_data['backdrops'] );
            update_post_meta( $tv_post_id, 'youtube_id', $tv_data['youtube_id'] );
            update_post_meta( $tv_post_id, 'imdbRating', $tv_data['rating'] );
            update_post_meta( $tv_post_id, 'imdbVotes', $tv_data['vote_count'] );
            update_post_meta( $tv_post_id, 'first_air_date', $tv_data['first_air_date'] );
            update_post_meta( $tv_post_id, 'release_date', $tv_data['first_air_date'] );
            update_post_meta( $tv_post_id, 'dt_release_date', $tv_data['first_air_date'] );
            update_post_meta( $tv_post_id, 'releasedate', $tv_data['first_air_date'] );
            update_post_meta( $tv_post_id, 'air_date', $tv_data['first_air_date'] );
            if ( ! empty( $tv_data['year'] ) ) {
                update_post_meta( $tv_post_id, 'year', $tv_data['year'] );
            } elseif ( ! empty( $tv_data['first_air_date'] ) ) {
                update_post_meta( $tv_post_id, 'year', substr( $tv_data['first_air_date'], 0, 4 ) );
            }
            update_post_meta( $tv_post_id, 'last_air_date', $tv_data['last_air_date'] );
            update_post_meta( $tv_post_id, 'number_of_seasons', $tv_data['number_of_seasons'] );
            update_post_meta( $tv_post_id, 'number_of_episodes', $tv_data['number_of_episodes'] );
            update_post_meta( $tv_post_id, 'episode_run_time', $tv_data['runtime'] );
            update_post_meta( $tv_post_id, 'dt_cast', $tv_data['cast_meta'] );
            update_post_meta( $tv_post_id, 'dt_creator', $tv_data['creator_meta'] );
            update_post_meta( $tv_post_id, 'original_language', $tv_data['original_language'] );
            
            // Taxonomies for Show
            wp_set_object_terms( $tv_post_id, $tv_data['cast'], 'dtcast', false );
            wp_set_object_terms( $tv_post_id, $tv_data['creator'], 'dtcreator', false );
            wp_set_object_terms( $tv_post_id, $tv_data['year'], 'dtyear', false );

            // Sideload Featured Image for TV Show
            sunplex_sideload_image( $tv_data['poster'], $tv_post_id, $tv_title );
        }
            
    } else {
        $tv_post_id = $existing_tv[0]->ID;
        $raw_existing_title = $existing_tv[0]->post_title;
        $tv_title = sunplex_clean_series_name( $raw_existing_title );
        if ( empty( $tv_title ) ) {
            $tv_title = $raw_existing_title;
        }

        // Re-sync TMDB metadata for the existing show so genres/cast/rating stay current
        $tv_data = sunplex_get_full_tv_details( $series_id );
        if ( $tv_data ) {
            update_post_meta( $tv_post_id, 'imdbRating',    $tv_data['rating'] );
            update_post_meta( $tv_post_id, 'imdbVotes',     $tv_data['vote_count'] );
            update_post_meta( $tv_post_id, 'last_air_date', $tv_data['last_air_date'] );
            update_post_meta( $tv_post_id, 'number_of_seasons',  $tv_data['number_of_seasons'] );
            update_post_meta( $tv_post_id, 'number_of_episodes', $tv_data['number_of_episodes'] );
            if ( ! empty( $tv_data['cast_meta'] ) ) {
                update_post_meta( $tv_post_id, 'dt_cast', $tv_data['cast_meta'] );
            }
            // Merge TMDB genres into existing local genres
            if ( ! empty( $tv_data['genres'] ) ) {
                $current_genres = wp_get_object_terms( $tv_post_id, 'genres', array('fields' => 'names') );
                if ( is_wp_error( $current_genres ) ) $current_genres = array();
                $merged = array_unique( array_merge( $current_genres, $tv_data['genres'] ) );
                wp_set_object_terms( $tv_post_id, $merged, 'genres', false );
            }
        }
    }

    // Always update Last Modified date when episode is added/synced
    if ( $tv_post_id ) {
        update_post_meta( $tv_post_id, 'clgnrt', '1' );
        global $wpdb;
        $wpdb->update(
            $wpdb->posts,
            array(
                'post_modified'     => current_time('mysql'),
                'post_modified_gmt' => current_time('mysql', 1)
            ),
            array( 'ID' => $tv_post_id )
        );
        
        // Update featured status if checked
        $is_featured = false;
        if ( isset($_POST['featured']) ) {
            $val = $_POST['featured'];
            if ( $val === 'true' || $val === true || $val === '1' || $val === 1 || $val === 'on' ) {
                $is_featured = true;
            }
        }
        
        if ( $is_featured ) {
            update_post_meta( $tv_post_id, 'featured', '1' );
            update_post_meta( $tv_post_id, 'dt_featured_post', '1' ); 
        }

        // Update App Only status if checked
        $is_app_only = false;
        if ( isset($_POST['app_only']) ) {
            $val = $_POST['app_only'];
            if ( $val === 'true' || $val === true || $val === '1' || $val === 1 || $val === 'on' ) {
                $is_app_only = true;
            }
        }
        update_post_meta( $tv_post_id, '_sunplex_app_only', $is_app_only ? '1' : '0' );
    }
    
    // Update/Sync Taxonomies for Series (handles both new and existing)
    if ( $tv_post_id ) {
        $current_genres = wp_get_object_terms( $tv_post_id, 'genres', array('fields' => 'names') );
        if ( is_wp_error($current_genres) ) $current_genres = array();

        $new_genres = array_unique( array_merge( $current_genres, array('TV Series') ) );

        // Detect language from URL folder (e.g. /Series/Hindi/)
        if ( ! empty($link) && preg_match('/\/(Series|TVShows)\/([a-zA-Z0-9_-]+)\//i', $link, $matches) ) {
            $url_lang = ucfirst(strtolower(trim($matches[2])));
            if ( ! in_array($url_lang, array('index', 'hls', 'stream'), true) ) {
                $new_genres[] = $url_lang . ' TV Series';
            }
        }
        $new_genres = array_unique($new_genres);

        wp_set_object_terms( $tv_post_id, $new_genres, 'genres', false );
        wp_set_object_terms( $tv_post_id, $new_genres, 'post_tag', false ); // Sync Genres to Tags

        if ( function_exists( 'sp_index_post_data' ) ) {
            sp_index_post_data( $tv_post_id );
        }
    }
    
    // Fetch Season Data from TMDB
    $season_name = 'Season ' . $season_num;
    $season_date = '';
    $season_poster = '';
    $season_overview = '';
    
    $api_key = sp_sliders_get_tmdb_key();
    
    $season_url = "https://api.themoviedb.org/3/tv/{$series_id}/season/{$season_num}?api_key={$api_key}";
    $s_response = wp_remote_get( $season_url );
    if ( ! is_wp_error( $s_response ) ) {
        $s_data = json_decode( wp_remote_retrieve_body( $s_response ), true );
        if ( ! empty( $s_data ) && ! isset( $s_data['status_code'] ) ) {
            $season_name = isset($s_data['name']) && !empty($s_data['name']) ? $s_data['name'] : $season_name;
            $season_date = isset($s_data['air_date']) ? $s_data['air_date'] : '';
            $season_poster = isset($s_data['poster_path']) ? $s_data['poster_path'] : '';
            $season_overview = isset($s_data['overview']) ? $s_data['overview'] : '';
        }
    }
    
    // 2. Create/Get Season
    $existing_season = get_posts(array(
        'post_type'  => 'seasons',
        'meta_query' => array(
            array('key' => 'ids', 'value' => $series_id),
            array('key' => 'temporada', 'value' => (int)$season_num)
        ),
        'posts_per_page' => 1
    ));
    if ( empty( $existing_season ) ) {
        $s_date_mysql = $season_date ? $season_date . ' 12:00:00' : current_time('mysql');
        $season_post_id = wp_insert_post(array(
            'post_title'   => $tv_title . ' - ' . $season_name,
            'post_status'  => 'publish',
            'post_type'    => 'seasons',
            'post_parent'  => $tv_post_id,
            'post_date'    => $s_date_mysql,
            'post_date_gmt'=> get_gmt_from_date($s_date_mysql)
        ));
    } else {
        $season_post_id = $existing_season[0]->ID;
    }
    
    // Ensure all required ID meta keys are present on Season
    if ( $season_post_id ) {
        update_post_meta( $season_post_id, 'ids', $series_id );
        update_post_meta( $season_post_id, 'idtmdb', $series_id );
        update_post_meta( $season_post_id, 'dt_id', $series_id );
        update_post_meta( $season_post_id, 'temporada', (int)$season_num );
        update_post_meta( $season_post_id, 'serie', $tv_title );
        update_post_meta( $season_post_id, 'clgnrt', '1' );
        if ( $season_date ) update_post_meta( $season_post_id, 'air_date', $season_date );
        if ( $season_poster ) update_post_meta( $season_post_id, 'dt_poster', $season_poster );
        if ( $season_overview ) update_post_meta( $season_post_id, 'overview', $season_overview );

        // Sideload Featured Image for Season
        if ( !empty($season_poster) ) {
            sunplex_sideload_image( $season_poster, $season_post_id, $tv_title . ' - ' . $season_name );
        }
    }
    
    // Fetch Episode Data from TMDB
    $ep_name_raw = '';
    $ep_date = '';
    $ep_image = '';
    $ep_plot = '';
    
    $ep_url = "https://api.themoviedb.org/3/tv/{$series_id}/season/{$season_num}/episode/{$episode_num}?api_key={$api_key}";
    $e_response = wp_remote_get( $ep_url );
    if ( ! is_wp_error( $e_response ) ) {
        $e_data = json_decode( wp_remote_retrieve_body( $e_response ), true );
        if ( ! empty( $e_data ) && ! isset( $e_data['status_code'] ) ) {
            $ep_name_raw = isset($e_data['name']) && !empty($e_data['name']) ? $e_data['name'] : '';
            $ep_date = isset($e_data['air_date']) ? $e_data['air_date'] : '';
            $ep_image = isset($e_data['still_path']) ? $e_data['still_path'] : '';
            $ep_plot = isset($e_data['overview']) ? $e_data['overview'] : '';
        }
    }

    $s_str = sprintf('%02d', $season_num);
    $e_str = sprintf('%02d', $episode_num);
    // Standard DooPlay episode title format: {Series Name}: {season}×{episode}
    $clean_tv_title = function_exists('sunplex_clean_series_name') ? sunplex_clean_series_name( $tv_title ) : $tv_title;
    $ep_title_fmt = $clean_tv_title . ': ' . (int)$season_num . '×' . (int)$episode_num;

    // Build explicit slug: {show-slug}-{season}x{episode} (e.g. brown-1x1)
    $ep_slug = sanitize_title( $clean_tv_title ) . '-' . (int)$season_num . 'x' . (int)$episode_num;

    // 3. Create/Get Episode
    $existing_episode = get_posts(array(
        'post_type'  => 'episodes',
        'meta_query' => array(
            'relation' => 'AND',
            array(
                'relation' => 'OR',
                array('key' => 'ids', 'value' => $series_id),
                array('key' => 'idtmdb', 'value' => $series_id),
                array('key' => 'dt_id', 'value' => $series_id)
            ),
            array('key' => 'temporada', 'value' => (int)$season_num),
            array('key' => 'episodio', 'value' => (int)$episode_num)
        ),
        'posts_per_page' => 1
    ));

    if (empty($existing_episode) && !empty($season_post_id)) {
        $existing_episode = get_posts(array(
            'post_type'   => 'episodes',
            'post_parent' => $season_post_id,
            'meta_query'  => array(
                array('key' => 'episodio', 'value' => (int)$episode_num)
            ),
            'posts_per_page' => 1
        ));
    }

    if ( ! empty($existing_episode) && $dup_action === 'skip' ) {
        $ep_post_id = $existing_episode[0]->ID;
        if ( function_exists( 'sp_index_post_data' ) && $tv_post_id ) {
            sp_index_post_data( $tv_post_id );
        }
        wp_send_json_success( sunplex_episode_import_response( $ep_post_id, $tv_post_id, $tv_title, true ) );
    }
    
    if ( empty($existing_episode) ) {
        $e_date_mysql = $ep_date ? $ep_date . ' 00:00:00' : current_time('mysql');
        $ep_post_id = wp_insert_post(array(
            'post_title'   => $ep_title_fmt,
            'post_name'    => $ep_slug,
            'post_content' => $ep_plot,
            'post_status'  => 'publish',
            'post_type'    => 'episodes',
            'post_parent'  => $season_post_id,
            'post_date'    => $e_date_mysql,
            'post_date_gmt'=> get_gmt_from_date($e_date_mysql)
        ));
    } else {
        $ep_post_id = $existing_episode[0]->ID;
        // Update title, slug, and air date
        $update_data = array('ID' => $ep_post_id, 'post_title' => $ep_title_fmt, 'post_name' => $ep_slug);
        if ( $ep_date ) {
            $e_date_mysql = $ep_date . ' 00:00:00';
            $update_data['post_date'] = $e_date_mysql;
            $update_data['post_date_gmt'] = get_gmt_from_date($e_date_mysql);
        }
        wp_update_post($update_data);
    }
    
    // Ensure all required ID meta keys are present on Episode
    if ( $ep_post_id ) {
        update_post_meta( $ep_post_id, 'ids', $series_id );
        update_post_meta( $ep_post_id, 'idtmdb', $series_id );
        update_post_meta( $ep_post_id, 'dt_id', $series_id );
        update_post_meta( $ep_post_id, 'temporada', (int)$season_num );
        update_post_meta( $ep_post_id, 'episodio', (int)$episode_num );
        update_post_meta( $ep_post_id, 'episode_name', $ep_name_raw );
        update_post_meta( $ep_post_id, 'serie', $tv_title );
        
        if ( $ep_date ) {
            update_post_meta( $ep_post_id, 'air_date', $ep_date );
            update_post_meta( $ep_post_id, 'release_date', $ep_date );
            update_post_meta( $ep_post_id, 'first_air_date', $ep_date );
            update_post_meta( $ep_post_id, 'dt_release_date', $ep_date );
            update_post_meta( $ep_post_id, 'releasedate', $ep_date );
            update_post_meta( $ep_post_id, 'year', substr( $ep_date, 0, 4 ) );
        }
        if ( empty( $ep_image ) ) {
            $ep_image = ! empty( $season_poster ) ? $season_poster : ( get_post_meta( $tv_post_id, 'dt_backdrop', true ) ?: get_post_meta( $tv_post_id, 'dt_poster', true ) );
        }
        if ( ! empty( $ep_image ) ) {
            $ep_image_clean = (strpos($ep_image, 'http') !== 0) ? ('/' . ltrim($ep_image, '/')) : $ep_image;
            update_post_meta( $ep_post_id, 'dt_backdrop', $ep_image_clean );
            update_post_meta( $ep_post_id, 'dt_poster', $ep_image_clean );
            update_post_meta( $ep_post_id, 'backdrop', $ep_image_clean );
            update_post_meta( $ep_post_id, 'imagenes', $ep_image_clean );

            // Sideload Featured Image for Episode
            sunplex_sideload_image( $ep_image, $ep_post_id, $ep_title_fmt );
        }
    }
    
    // 4. Set Video Source for Episode (Only if Link is provided)
    if ( $ep_post_id && ! empty( $link ) ) {
        update_post_meta( $ep_post_id, 'dt_string', $link );
        update_post_meta( $ep_post_id, 'select_server', 'mp4' );
        
        $quality = (stripos($link, '.DUA.') !== false) ? 'Dual Audio' : '1080p';
        $server = sunplex_detect_server( $link );
        
        update_post_meta( $ep_post_id, 'dt_quality', $quality );
        wp_set_object_terms( $ep_post_id, $quality, 'dtquality' );

        $parsed_url = parse_url($link);
        $server_host = isset($parsed_url['host']) ? $parsed_url['host'] : $server;

        // --- CONSISTENT LANGUAGE DETECTION ---
        $language = 'English'; 
        if (stripos($link, '.Hin.') !== false) {
            $language = 'Hindi';
        } elseif (stripos($link, '.DUA.') !== false) {
            $language = 'Dual Audio';
        } else {
            // Try to get original language from parent TV show if possible
            $parent_orig_lang = get_post_meta($tv_post_id, 'original_language', true);
            $language = $parent_orig_lang ? sunplex_get_language_name($parent_orig_lang) : 'English';
        }
        
        $lang_map = array(
            'hindi' => 'in', 'english' => 'en', 'bengali' => 'inb',
            'tamil' => 'ta', 'telugu' => 'te', 'malayalam' => 'ml',
            'kannada' => 'kn', 'korean' => 'kr', 'spanish' => 'es',
            'dual audio' => 'en' 
        );
        $lang_code = isset($lang_map[strtolower($language)]) ? $lang_map[strtolower($language)] : strtolower(substr($language, 0, 2));

        $video_sources = array(
            array(
                'name' => 'HLS Source',
                'type' => 'mp4',
                'url'  => $link,
                'select' => 'mp4',
                'idioma' => $lang_code,
                'sub_links_bn' => '',
                'sub_links_en' => ''
            )
        );
        update_post_meta( $ep_post_id, 'repeatable_fields', $video_sources );
        update_post_meta( $ep_post_id, 'dt_sources', $video_sources );

        $player_options = array(
            array(
                'name' => 'HLS Source',
                'select' => 'mp4',
                'idioma' => $lang_code,
                'url'  => $link,
                'sub_links_bn' => '',
                'sub_links_en' => ''
            )
        );
        update_post_meta( $ep_post_id, 'player_options', $player_options );

        // 5. Create Download Link for Episode
        $download_url = str_ireplace('/index.m3u8', '', $link);
        $existing_links = get_posts(array(
            'post_type'      => 'dt_links',
            'post_parent'    => $ep_post_id,
            'posts_per_page' => -1,
            'post_status'    => 'any'
        ));

        if ( $dup_action === 'overwrite' ) {
            foreach ( $existing_links as $link_post ) {
                wp_delete_post( $link_post->ID, true );
            }
            $existing_links = array();
        }
        
        $link_exists = false;
        foreach ($existing_links as $link_post) {
            $existing_url = get_post_meta($link_post->ID, '_dool_url', true);
            if ($existing_url === $download_url) {
                $link_exists = true;
                break;
            }
        }
        
        $size = '';
        $head_response = wp_remote_head( $download_url, array( 'timeout' => 2 ) );
        if ( ! is_wp_error( $head_response ) ) {
            $bytes = wp_remote_retrieve_header( $head_response, 'content-length' );
            if ( $bytes ) $size = size_format( $bytes, 2 );
        }
        
        $dool_lang = $language;
        
        if ( ! $link_exists ) {
            $link_id = wp_insert_post( array(
                'post_title'   => 'HLS Source',
                'post_status'  => 'publish',
                'post_type'    => 'dt_links',
                'post_parent'  => $ep_post_id,
                'post_author'  => get_current_user_id()
            ));
            
            if ( $link_id ) {
                update_post_meta( $link_id, '_dool_url', $download_url );
                update_post_meta( $link_id, '_dool_type', 'Download' );
                update_post_meta( $link_id, '_dool_lang', $dool_lang );
                update_post_meta( $link_id, '_dool_quality', '1080p' );
                update_post_meta( $link_id, '_dool_size', $size );
            }
        }
    }
    if ( function_exists( 'dbmovies_clean_tile' ) ) {
        dbmovies_clean_tile( $series_id );
    }
    if ( function_exists( 'sunplex_prewarm_slider_caches' ) ) {
        sunplex_prewarm_slider_caches();
    }

    // Purge DooPlay and page caches for episode and parent show so images and player render immediately
    sunplex_clear_entry_cache( $ep_post_id );
    if ( ! empty( $tv_post_id ) ) {
        sunplex_clear_entry_cache( $tv_post_id );
    }
    if ( ! empty( $season_post_id ) ) {
        sunplex_clear_entry_cache( $season_post_id );
    }

    if ( function_exists( 'sunplex_sync_movie_to_xtream' ) && get_option( 'sunplex_xtream_sync_enabled', 'no' ) === 'yes' ) {
        sunplex_sync_movie_to_xtream( $ep_post_id );
    }
    
    $ep_response = sunplex_episode_import_response( $ep_post_id, $tv_post_id, $tv_title );
    if ( function_exists( 'sp_log_import' ) ) {
        sp_log_import( 'episode', $ep_response['title'], 'success', $ep_response['post_url'] );
    }
    wp_send_json_success( $ep_response );
}

// AJAX: Bulk Fix / Repair Existing Episodes Meta (Servers, Backdrops & Sync)
add_action( 'wp_ajax_sunplex_fix_existing_episodes', 'sunplex_fix_existing_episodes' );
function sunplex_fix_existing_episodes() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();

    $episodes = get_posts(array(
        'post_type'      => 'episodes',
        'posts_per_page' => -1,
        'post_status'    => 'any',
        'fields'         => 'ids'
    ));

    $fixed_count = 0;
    foreach ($episodes as $ep_id) {
        $updated = false;

        // 0. Fix episode slug to {series-slug}-s##e##-{episode-title} format
        $ep_post     = get_post($ep_id);
        $season_num  = intval(get_post_meta($ep_id, 'temporada', true));
        $episode_num = intval(get_post_meta($ep_id, 'episodio', true));
        if ($ep_post && $season_num > 0 && $episode_num > 0) {
            $series_title = get_post_meta($ep_id, 'serie', true);
            if (empty($series_title)) {
                // Derive series title from parent post chain
                $parent_id = wp_get_post_parent_id($ep_id);
                if ($parent_id && get_post_type($parent_id) === 'seasons') {
                    $parent_id = wp_get_post_parent_id($parent_id);
                }
                if ($parent_id) {
                    $series_title = get_the_title($parent_id);
                }
            }
            $ep_name  = get_post_meta($ep_id, 'episode_name', true);
            $s_str    = sprintf('%02d', $season_num);
            $e_str    = sprintf('%02d', $episode_num);
            $new_slug = sanitize_title($series_title) . '-' . (int)$season_num . 'x' . (int)$episode_num;
            if (!empty($new_slug) && $ep_post->post_name !== $new_slug) {
                wp_update_post(array('ID' => $ep_id, 'post_name' => $new_slug));
                $updated = true;
            }
        }

        // 1. Fix Stream URL & Server meta keys
        $dt_string = get_post_meta($ep_id, 'dt_string', true);
        if (empty($dt_string)) {
            $players = get_post_meta($ep_id, 'repeatable_fields', true) ?: get_post_meta($ep_id, 'player_options', true);
            if (is_array($players) && !empty($players)) {
                foreach ($players as $p) {
                    if (!empty($p['url'])) {
                        $dt_string = $p['url'];
                        update_post_meta($ep_id, 'dt_string', $dt_string);
                        update_post_meta($ep_id, 'select_server', 'mp4');
                        update_post_meta($ep_id, 'dt_sources', $players);
                        $updated = true;
                        break;
                    }
                }
            }
        } else {
            update_post_meta($ep_id, 'select_server', 'mp4');
        }

        // 2. Fix Backdrop & Poster — try TMDB episode still first, then fall back to show backdrop
        $ep_backdrop = get_post_meta($ep_id, 'dt_backdrop', true);
        if (empty($ep_backdrop) && $season_num > 0 && $episode_num > 0) {
            // Try to get episode-specific still_path from TMDB
            $series_tmdb_id = intval(get_post_meta($ep_id, 'ids', true) ?: get_post_meta($ep_id, 'idtmdb', true));
            if ($series_tmdb_id > 0) {
                $tmdb_api_key = function_exists('sp_sliders_get_tmdb_key') ? sp_sliders_get_tmdb_key() : get_option('sunplex_tmdb_api_key', '');
                if (!empty($tmdb_api_key)) {
                    $ep_api_url = "https://api.themoviedb.org/3/tv/{$series_tmdb_id}/season/{$season_num}/episode/{$episode_num}?api_key={$tmdb_api_key}";
                    $ep_res = wp_remote_get($ep_api_url, array('timeout' => 5));
                    if (!is_wp_error($ep_res) && wp_remote_retrieve_response_code($ep_res) === 200) {
                        $ep_json = json_decode(wp_remote_retrieve_body($ep_res), true);
                        if (!empty($ep_json['still_path'])) {
                            $ep_backdrop = '/' . ltrim($ep_json['still_path'], '/');
                        }
                        if (!empty($ep_json['name'])) {
                            update_post_meta($ep_id, 'episode_name', $ep_json['name']);
                        }
                    }
                }
            }
        }
        if (empty($ep_backdrop)) {
            // Fallback: use season poster or show backdrop
            $parent_post_id = wp_get_post_parent_id($ep_id);
            if ($parent_post_id) {
                if (get_post_type($parent_post_id) === 'seasons') {
                    $season_poster = get_post_meta($parent_post_id, 'dt_poster', true);
                    $show_id = wp_get_post_parent_id($parent_post_id);
                } else {
                    $show_id = $parent_post_id;
                    $season_poster = '';
                }
                $show_backdrop = $show_id ? (get_post_meta($show_id, 'dt_backdrop', true) ?: get_post_meta($show_id, 'dt_poster', true)) : '';
                $ep_backdrop = !empty($season_poster) ? $season_poster : $show_backdrop;
            }
        }
        if (!empty($ep_backdrop)) {
            $ep_backdrop_clean = (strpos($ep_backdrop, 'http') !== 0) ? ('/' . ltrim($ep_backdrop, '/')) : $ep_backdrop;
            update_post_meta($ep_id, 'dt_backdrop', $ep_backdrop_clean);
            update_post_meta($ep_id, 'dt_poster', $ep_backdrop_clean);
            update_post_meta($ep_id, 'backdrop', $ep_backdrop_clean);
            update_post_meta($ep_id, 'imagenes', $ep_backdrop_clean);
            
            // Also sideload featured image if missing
            if ( ! has_post_thumbnail($ep_id) ) {
                sunplex_sideload_image($ep_backdrop, $ep_id, get_the_title($ep_id));
            }
            $updated = true;
        }

        // Clear cache for this episode
        sunplex_clear_entry_cache($ep_id);

        // 3. Re-trigger Xtream UI sync if link is present
        if (!empty($dt_string) && function_exists('sunplex_sync_movie_to_xtream') && get_option('sunplex_xtream_sync_enabled', 'no') === 'yes') {
            sunplex_sync_movie_to_xtream($ep_id);
        }

        if ($updated) {
            $fixed_count++;
        }
    }

    wp_send_json_success(array(
        'message' => 'Successfully repaired meta data for ' . $fixed_count . ' existing episodes.',
        'fixed'   => $fixed_count,
        'total'   => count($episodes)
    ));
}

/**
 * Helper: Clear DooPlay / WP Fastest Cache / Object Cache for a Post
 */
function sunplex_clear_entry_cache( $post_id ) {
    if ( ! $post_id ) return;

    // 1. Clear DooPlay File Cache
    $dooplay_cache_dir = WP_CONTENT_DIR . '/cache/dooplay/';
    $cache_file = $dooplay_cache_dir . md5( $post_id . '_postmeta' ) . '.cache';
    if ( file_exists( $cache_file ) ) {
        @unlink( $cache_file );
    }
    if ( class_exists( 'DooPlayCache' ) ) {
        $cache = new DooPlayCache;
        $cache->delete( $post_id . '_postmeta' );
    }

    // 2. Clear WP Core Post Cache
    clean_post_cache( $post_id );

    // 3. Clear WP Fastest Cache if active
    if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'singleDeleteCache' ) ) {
        $GLOBALS['wp_fastest_cache']->singleDeleteCache( false, $post_id );
    }
}

/**
 * Helper: Sideload Image from URL and set as Featured Image
 */
function sunplex_sideload_image( $url, $post_id, $title ) {
    if ( empty($url) || ! $post_id ) return false;
    if ( has_post_thumbnail($post_id) ) return false;

    require_once(ABSPATH . 'wp-admin/includes/media.php');
    require_once(ABSPATH . 'wp-admin/includes/file.php');
    require_once(ABSPATH . 'wp-admin/includes/image.php');

    // Handle relative TMDB paths
    if ( strpos($url, 'http') !== 0 ) {
        $url = 'https://image.tmdb.org/t/p/w500' . ltrim($url, '/');
    }

    $timeout_filter = function($args) {
        $args['timeout'] = 15;
        return $args;
    };
    add_filter( 'http_request_args', $timeout_filter );
    $sideload_id = media_sideload_image( $url, $post_id, $title, 'id' );
    remove_filter( 'http_request_args', $timeout_filter );

    if ( ! is_wp_error( $sideload_id ) ) {
        set_post_thumbnail( $post_id, $sideload_id );
        if ( function_exists( 'sp_convert_attachment_to_webp' ) ) {
            sp_convert_attachment_to_webp( $sideload_id );
        }
        return $sideload_id;
    }
    return false;
}

/**
 * AJAX Action: Get Full Series Structure (Seasons & Episodes)
 */
function sunplex_get_series_structure() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    
    $series_id = isset($_POST['series_id']) ? sanitize_text_field($_POST['series_id']) : '';
    if ( empty($series_id) ) wp_send_json_error('Invalid Series ID');

    if (is_numeric($series_id)) {
        $post_type = get_post_type(intval($series_id));
        if ($post_type && in_array($post_type, array('tvshows', 'tvshow', 'dt_tvshows', 'series'))) {
            $tmdb_meta = get_post_meta(intval($series_id), 'ids', true) 
                      ?: get_post_meta(intval($series_id), 'idtmdb', true)
                      ?: get_post_meta(intval($series_id), 'dt_id', true)
                      ?: get_post_meta(intval($series_id), 'dt_tmdb_id', true)
                      ?: get_post_meta(intval($series_id), 'tmdb_id', true);
            if (!empty($tmdb_meta)) {
                $series_id = $tmdb_meta;
            }
        }
    }

    $api_key = sp_sliders_get_tmdb_key();
    $url = "https://api.themoviedb.org/3/tv/{$series_id}?api_key={$api_key}";
    $response = function_exists('sunplex_remote_get_tmdb') ? sunplex_remote_get_tmdb($url) : wp_remote_get($url, array('timeout' => 15));

    $structure = array();
    $series_name = 'Series';

    if ( ! is_wp_error( $response ) ) {
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! empty($data['name']) ) {
            $series_name = $data['name'];
        }
        if ( ! empty($data['seasons']) && is_array($data['seasons']) ) {
            foreach ($data['seasons'] as $s) {
                if (isset($s['season_number']) && $s['season_number'] == 0) continue; // Skip Specials
                
                $structure[] = array(
                    'season_number' => intval($s['season_number']),
                    'episode_count' => intval($s['episode_count']),
                    'name'          => !empty($s['name']) ? $s['name'] : 'Season ' . $s['season_number']
                );
            }
        }
    }

    // Fallback if TMDB structure is not found or fails
    if (empty($structure)) {
        for ($i = 1; $i <= 10; $i++) {
            $structure[] = array(
                'season_number' => $i,
                'episode_count' => 30,
                'name'          => "Season $i"
            );
        }
    }

    wp_send_json_success( array(
        'title'     => $series_name,
        'seasons'   => $structure
    ));
}

/**
 * AJAX Action: Get Full Episode List for Manager
 */
function sunplex_get_full_episode_list() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    $series_id = sanitize_text_field($_POST['series_id']);
    
    $episodes = get_posts(array(
        'post_type'  => 'episodes',
        'meta_query' => array(
            array('key' => 'ids', 'value' => $series_id)
        ),
        'posts_per_page' => -1,
        'orderby' => 'meta_value_num',
        'meta_key' => 'episodio',
        'order' => 'ASC'
    ));

    // Sort by Season then Episode
    usort($episodes, function($a, $b) {
        $s_a = intval(get_post_meta($a->ID, 'temporada', true));
        $s_b = intval(get_post_meta($b->ID, 'temporada', true));
        if ($s_a != $s_b) return $s_a - $s_b;
        $e_a = intval(get_post_meta($a->ID, 'episodio', true));
        $e_b = intval(get_post_meta($b->ID, 'episodio', true));
        return $e_a - $e_b;
    });

    if (empty($episodes)) {
        wp_send_json_success(array('html' => '<p style="padding:20px;text-align:center;color:#64748b;">No episodes found in library. Use "Sync Full Series Metadata" first.</p>'));
        return;
    }

    $html = '<div class="ep-manager-table-wrap">';
    $html .= '<table class="ep-manager-table wp-list-table widefat fixed striped">';
    $html .= '<thead><tr><th>SxE</th><th>Episode Title</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
    
    foreach ($episodes as $ep) {
        $s = get_post_meta($ep->ID, 'temporada', true);
        $e = get_post_meta($ep->ID, 'episodio', true);
        $links = get_post_meta($ep->ID, 'repeatable_fields', true);
        $has_links = !empty($links);
        $status_class = $has_links ? 'status-ready' : 'status-missing';
        $status_text = $has_links ? 'Linked' : 'No Link';
        
        $html .= '<tr>';
        $html .= '<td><b>' . $s . 'x' . $e . '</b></td>';
        $html .= '<td>' . get_the_title($ep->ID) . '</td>';
        $html .= '<td><span class="ep-status ' . $status_class . '">' . $status_text . '</span></td>';
        $html .= '<td><a href="' . get_edit_post_link($ep->ID) . '" target="_blank" class="button button-small">Edit</a></td>';
        $html .= '</tr>';
    }
    
    $html .= '</tbody></table></div>';
    
    wp_send_json_success(array('html' => $html));
}

/**
 * AJAX Action: Get Recently Updated Content (last 1 day)
 */
add_action( 'wp_ajax_sunplex_get_recent_content', 'sunplex_get_recent_content' );
function sunplex_get_recent_content() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    
    $recent_posts = get_posts(array(
        'post_type'      => array('movies', 'tvshows'),
        'post_status'    => 'publish',
        'posts_per_page' => 20,
        'orderby'        => 'modified',
        'order'          => 'DESC',
        'date_query'     => array(
            array(
                'column'    => 'post_modified',
                'after'     => '1 day ago',
                'inclusive' => true,
            ),
        ),
        'meta_query'     => array(
            array(
                'key'     => '_sp_hide_recent',
                'compare' => 'NOT EXISTS'
            )
        )
    ));
    
    if ( empty($recent_posts) ) {
        wp_send_json_success(array('html' => '<div style="padding:60px; text-align:center; color:#64748b;"><span class="dashicons dashicons-clock" style="font-size:48px;width:48px;height:48px;color:#cbd5e1;display:block;margin:0 auto 16px;"></span><p style="font-size:16px;margin:0;">No content imported in the last 24 hours.</p></div>'));
        return;
    }
    
    $html = '';
    foreach ( $recent_posts as $post ) {
        $poster   = get_post_meta($post->ID, 'dt_poster', true);
        $type     = get_post_type($post->ID) == 'movies' ? 'Movie' : 'TV Show';
        $modified = get_the_modified_date('M j, g:i a', $post->ID);
        $poster_url = $poster
            ? ( strpos($poster, 'http') === 0 ? $poster : 'https://image.tmdb.org/t/p/w200' . $poster )
            : 'https://via.placeholder.com/200x300?text=No+Poster';

        $html .= '<div class="recent-item-card">';
        $html .= '<div class="ri-poster"><img src="' . esc_url($poster_url) . '" loading="lazy"></div>';
        $html .= '<div class="ri-info">';
        $html .= '<h4>' . esc_html($post->post_title) . '</h4>';
        $html .= '<p class="ri-meta"><span class="dashicons dashicons-calendar-alt"></span> Updated: ' . $modified . '</p>';
        $html .= '<div class="ri-actions">';
        $html .= '<a href="' . get_edit_post_link($post->ID) . '" target="_blank" class="button button-small">Edit</a>';
        $html .= '<a href="' . get_permalink($post->ID) . '" target="_blank" class="button button-small">View</a>';
        $html .= '<button class="button button-small hide-recent-btn" data-id="' . $post->ID . '" style="color:#ef4444;border-color:#fca5a5;">Hide</button>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';
    }
    
    wp_send_json_success(array('html' => $html));
}

/**
 * AJAX Action: Hide Item from Recent List
 */
add_action( 'wp_ajax_sunplex_hide_recent_item', 'sunplex_hide_recent_item' );
function sunplex_hide_recent_item() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    $post_id = intval($_POST['post_id']);
    
    if ( $post_id ) {
        update_post_meta( $post_id, '_sp_hide_recent', '1' );
        wp_send_json_success();
    }
    wp_send_json_error();
}

/**
 * AJAX Action: Clear All Recent History
 */
add_action( 'wp_ajax_sunplex_clear_recent_history', 'sunplex_clear_recent_history' );
function sunplex_clear_recent_history() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    
    $recent_posts = get_posts(array(
        'post_type'      => array('movies', 'tvshows'),
        'posts_per_page' => 100,
        'meta_query'     => array(
            array(
                'key'     => '_sp_hide_recent',
                'compare' => 'NOT EXISTS'
            )
        )
    ));
    
    foreach ($recent_posts as $post) {
        update_post_meta($post->ID, '_sp_hide_recent', '1');
    }
    
    wp_send_json_success();
}

/**
 * Helper: Map ISO Language Code to Full Name
 */
function sunplex_get_language_name($code) {
    $map = array(
        'en' => 'English',
        'hi' => 'Hindi',
        'ta' => 'Tamil',
        'te' => 'Telugu',
        'ml' => 'Malayalam',
        'kn' => 'Kannada',
        'bn' => 'Bengali',
        'es' => 'Spanish',
        'ko' => 'Korean',
        'ja' => 'Japanese',
        'zh' => 'Chinese',
        'fr' => 'French',
        'it' => 'Italian',
        'de' => 'German',
        'ru' => 'Russian',
        'pt' => 'Portuguese',
        'tr' => 'Turkish'
    );
    return isset($map[$code]) ? $map[$code] : 'English';
}

/**
 * ── JW PLAYER 8 UPDATER & SELF-HOSTED DOWNLOADER ENDPOINTS ──
 */

// Helper to get writable player directory path
function sunplex_get_player_directory() {
    $dir = ABSPATH . 'player/';
    if (!file_exists($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_writable($dir)) {
        $dir = plugin_dir_path(dirname(__FILE__)) . 'player/';
        if (!file_exists($dir)) {
            @mkdir($dir, 0755, true);
        }
    }
    return str_replace('\\', '/', $dir);
}

// Helper to get public URL of player directory
function sunplex_get_player_url() {
    $dir = sunplex_get_player_directory();
    if (strpos($dir, ABSPATH) !== false) {
        $relative = str_replace(ABSPATH, '', $dir);
        return home_url('/' . trim($relative, '/') . '/');
    }
    return plugins_url('player/', dirname(__FILE__));
}

// Helper to scan and return all downloaded player versions
function sunplex_get_local_player_versions() {
    $player_dir = sunplex_get_player_directory();
    $v_dir = $player_dir . 'v/';
    $versions = array();
    
    if (file_exists($v_dir) && is_dir($v_dir)) {
        $files = scandir($v_dir);
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') continue;
            if (is_dir($v_dir . $file)) {
                $versions[] = $file;
            }
        }
    }
    
    natsort($versions);
    return array_reverse($versions);
}

// AJAX: Check Latest JW Player Version
add_action('wp_ajax_sunplex_check_jw_version', 'sunplex_check_jw_version');
function sunplex_check_jw_version() {
    check_ajax_referer('sunplex_importer_nonce', 'nonce');
    sunplex_importer_require_admin();

    $current_version = get_option('sunplex_jw_player_version', '8.49.0');
    $changelog_url = 'https://docs.jwplayer.com/players/docs/jw8-changelog';

    $response = wp_remote_get($changelog_url, array('timeout' => 15));
    if (is_wp_error($response)) {
        wp_send_json_error('Failed to contact JW Player changelog API: ' . $response->get_error_message());
    }

    $body = wp_remote_retrieve_body($response);
    preg_match('/(?<!\d)(8\.[0-9]+\.[0-9]+)(?!\d)/', $body, $matches);

    if (empty($matches)) {
        wp_send_json_error('Could not parse latest version from JW Player changelog.');
    }

    $latest_version = $matches[1];
    $has_update = version_compare($latest_version, $current_version, '>');

    // List files to download so the frontend knows what to download
    $player_files = array(
        "bidding.js", "dai.js", "freewheel.js", "gapro.js", "googima.js",
        "jwplayer.amp.js", "jwplayer.controls.js", "jwplayer.controls.tizen.js",
        "jwplayer.core.controls.html5.js", "jwplayer.core.controls.js",
        "jwplayer.core.controls.polyfills.html5.js", "jwplayer.core.controls.polyfills.js",
        "jwplayer.core.js", "jwplayer.js", "jwplayer.stats.js", "jwpsrv.js",
        "polyfills.intersection-observer.js", "polyfills.webvtt.js",
        "provider.airplay.js", "provider.cast.js", "provider.hlsjs.js",
        "provider.html5.js", "provider.shaka.js", "related.js", "vast.js",
        "vttparser.js", "interactive.js", "keepWatching.js", "cnx.js", "ssai.js"
    );

    wp_send_json_success(array(
        'current_version' => $current_version,
        'latest_version'  => $latest_version,
        'has_update'      => $has_update,
        'files'           => $player_files
    ));
}

// AJAX: Download a Single JW Player / OMID File
add_action('wp_ajax_sunplex_download_jw_file', 'sunplex_download_jw_file');
function sunplex_download_jw_file() {
    check_ajax_referer('sunplex_importer_nonce', 'nonce');
    sunplex_importer_require_admin();

    $version = sanitize_text_field($_POST['version'] ?? '');
    $file_type = sanitize_text_field($_POST['file_type'] ?? 'player'); // 'player' or 'omid'
    $file_name = basename(sanitize_text_field($_POST['file_name'] ?? ''));
    $omid_version = isset($_POST['omid_version']) ? sanitize_text_field($_POST['omid_version']) : '1.4.12';
    $cdn_base = !empty($_POST['cdn_base']) ? esc_url_raw($_POST['cdn_base']) : 'https://ssl.p.jwpcdn.com';
    $cdn_base = rtrim($cdn_base, '/');

    if (empty($version) || empty($file_name) || strpos($file_name, '..') !== false || !preg_match('/^[a-zA-Z0-9._-]+$/', $file_name)) {
        wp_send_json_error('Missing or invalid required parameters.');
    }

    $allowed_exts = ['js', 'css', 'swf', 'wasm', 'json', 'map'];
    $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed_exts, true)) {
        wp_send_json_error('Invalid file extension.');
    }

    $player_dir = sunplex_get_player_directory();
    
    if ($file_type === 'omid') {
        $dest_dir = $player_dir . 'lib/omid/v/' . $omid_version . '/';
        $cdn_url = $cdn_base . '/player/lib/omid/v/' . $omid_version . '/' . $file_name;
    } else {
        $dest_dir = $player_dir . 'v/' . $version . '/';
        $cdn_url = $cdn_base . '/player/v/' . $version . '/' . $file_name;
    }

    if (!file_exists($dest_dir)) {
        @mkdir($dest_dir, 0755, true);
    }

    $dest_file = $dest_dir . $file_name;

    // Perform Download with browser-like User-Agent and single retry on 429/5xx
    $req_args = array(
        'timeout' => 30,
        'headers' => array(
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
            'Accept'     => '*/*',
        ),
    );
    $response = wp_remote_get($cdn_url, $req_args);
    if (is_wp_error($response)) {
        wp_send_json_error('Download failed: ' . $response->get_error_message());
    }

    $code = wp_remote_retrieve_response_code($response);
    if ($code === 429 || $code >= 500) {
        usleep(500000);
        $response = wp_remote_get($cdn_url, $req_args);
        if (is_wp_error($response)) {
            wp_send_json_error('Download failed: ' . $response->get_error_message());
        }
        $code = wp_remote_retrieve_response_code($response);
    }

    if ($code !== 200) {
        // If optional file returns 404 or CDN blocks/rate-limits, log exact HTTP status
        wp_send_json_success(array(
            'skipped' => true,
            'message' => ($code === 404) ? 'File not found on CDN (HTTP 404 skipped)' : 'CDN returned HTTP ' . $code . ' (skipped)'
        ));
        return;
    }

    $content = wp_remote_retrieve_body($response);

    // Apply Domain Replacements
    $home_url = home_url();
    $home_url_clean = rtrim($home_url, '/');

    // Handle array-split protocols (e.g., ["https://", "entitlements.jwplayer.com"])
    $content = preg_replace(
        '/["\']https:\/\/["\']\s*,\s*["\']ssl\.p\.jwpcdn\.com["\']/',
        'window.location.protocol + "//", "ssl.p.jwpcdn.com"',
        $content
    );
    $content = preg_replace(
        '/["\']https:\/\/["\']\s*,\s*["\']entitlements\.jwplayer\.com["\']/',
        'window.location.protocol + "//", "entitlements.jwplayer.com"',
        $content
    );

    // Replace full protocol + host (preceded by word, e.g. return"https://")
    $content = preg_replace(
        '/(\b[a-zA-Z]+)(["\']https:\/\/ssl\.p\.jwpcdn\.com)/',
        '$1 window.location.protocol + "//" + "ssl.p.jwpcdn.com',
        $content
    );
    $content = preg_replace(
        '/(\b[a-zA-Z]+)(["\']https:\/\/entitlements\.jwplayer\.com)/',
        '$1 window.location.protocol + "//" + "entitlements.jwplayer.com',
        $content
    );

    // Replace full protocol + host (not preceded by word)
    $content = preg_replace(
        '/([^a-zA-Z])(["\']https:\/\/ssl\.p\.jwpcdn\.com)/',
        '$1window.location.protocol + "//" + "ssl.p.jwpcdn.com',
        $content
    );
    $content = preg_replace(
        '/([^a-zA-Z])(["\']https:\/\/entitlements\.jwplayer\.com)/',
        '$1window.location.protocol + "//" + "entitlements.jwplayer.com',
        $content
    );

    // Fallback for any raw domain matches without protocol
    $parsed = parse_url($home_url);
    $local_domain = $parsed['host'] . (isset($parsed['path']) ? $parsed['path'] : '');
    $local_domain = rtrim($local_domain, '/');

    $content = str_replace('ssl.p.jwpcdn.com', $local_domain, $content);
    $content = str_replace('entitlements.jwplayer.com', $local_domain . '/wp-json/sunplex/v1/jw', $content);

    // Save modified file
    if (file_put_contents($dest_file, $content) === false) {
        wp_send_json_error('Failed to save file to local directory: ' . $dest_file);
    }

    // If we just downloaded vast.js, check it for OMID version
    $detected_omid = null;
    if ($file_name === 'vast.js') {
        preg_match('/player\/lib\/omid\/v\/([0-9]+(?:\.[0-9]+)+)\//', $content, $omid_matches);
        if (!empty($omid_matches)) {
            $detected_omid = $omid_matches[1];
        }
    }

    wp_send_json_success(array(
        'success' => true,
        'detected_omid' => $detected_omid,
        'omid_files' => ($file_name === 'vast.js') ? array('omid-session-client-v1.js', 'omweb-v1.js') : null
    ));
}

// AJAX: Finalize JW Player Update Version
add_action('wp_ajax_sunplex_finalize_jw_update', 'sunplex_finalize_jw_update');
function sunplex_finalize_jw_update() {
    check_ajax_referer('sunplex_importer_nonce', 'nonce');
    sunplex_importer_require_admin();

    $version = sanitize_text_field($_POST['version']);
    if (empty($version)) {
        wp_send_json_error('Invalid version parameter.');
    }

    update_option('sunplex_jw_player_version', $version);
    
    // Clear slider transient caches automatically!
    global $wpdb;
    $wpdb->query("DELETE FROM $wpdb->options WHERE option_name LIKE '_transient_sp_%' OR option_name LIKE '_transient_timeout_sp_%'");

    wp_send_json_success();
}

// AJAX: Audit JW Player Local Files
add_action('wp_ajax_sunplex_audit_jw_files', 'sunplex_audit_jw_files');
function sunplex_audit_jw_files() {
    check_ajax_referer('sunplex_importer_nonce', 'nonce');
    sunplex_importer_require_admin();

    $version = sanitize_text_field($_POST['version']);
    if (empty($version)) {
        wp_send_json_error('Invalid version parameter.');
    }

    $player_dir = sunplex_get_player_directory();
    $dest_dir = $player_dir . 'v/' . $version . '/';
    
    $player_files = array(
        "bidding.js", "dai.js", "freewheel.js", "gapro.js", "googima.js",
        "jwplayer.amp.js", "jwplayer.controls.js", "jwplayer.controls.tizen.js",
        "jwplayer.core.controls.html5.js", "jwplayer.core.controls.js",
        "jwplayer.core.controls.polyfills.html5.js", "jwplayer.core.controls.polyfills.js",
        "jwplayer.core.js", "jwplayer.js", "jwplayer.stats.js", "jwpsrv.js",
        "polyfills.intersection-observer.js", "polyfills.webvtt.js",
        "provider.airplay.js", "provider.cast.js", "provider.hlsjs.js",
        "provider.html5.js", "provider.shaka.js", "related.js", "vast.js",
        "vttparser.js", "interactive.js", "keepWatching.js", "cnx.js", "ssai.js"
    );

    $missing_files = array();
    $present_count = 0;

    foreach ($player_files as $f) {
        if (file_exists($dest_dir . $f)) {
            $present_count++;
        } else {
            $missing_files[] = $f;
        }
    }

    $omid_dir = $player_dir . 'lib/omid/v/1.4.12/';
    $omid_present = 0;
    if (file_exists($omid_dir . 'omid-session-client-v1.js')) $omid_present++;
    if (file_exists($omid_dir . 'omweb-v1.js')) $omid_present++;

    $status = ($present_count === count($player_files)) ? 'Healthy' : 'Corrupt';

    wp_send_json_success(array(
        'present' => $present_count,
        'total' => count($player_files),
        'missing' => $missing_files,
        'omid_present' => $omid_present,
        'status' => $status
    ));
}

// ── Feature 2: TMDB API Key Validator ──────────────────────────────────────
add_action( 'wp_ajax_sunplex_test_tmdb_key', 'sunplex_test_tmdb_key' );
function sunplex_test_tmdb_key() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();

    $key = sanitize_text_field( $_POST['key'] ?? '' );
    if ( empty( $key ) ) {
        wp_send_json_error( 'No API key provided.' );
    }

    $url  = "https://api.themoviedb.org/3/configuration?api_key={$key}";
    $resp = wp_remote_get( $url, array( 'timeout' => 8 ) );

    if ( is_wp_error( $resp ) ) {
        wp_send_json_error( 'Network error: ' . $resp->get_error_message() );
    }

    $code = wp_remote_retrieve_response_code( $resp );
    $body = json_decode( wp_remote_retrieve_body( $resp ), true );

    if ( $code === 200 && isset( $body['images'] ) ) {
        wp_send_json_success( 'API key is valid.' );
    } else {
        $msg = $body['status_message'] ?? 'Invalid API key.';
        wp_send_json_error( esc_html( $msg ) );
    }
}

// ── Feature 6: Duplicate Check Before Import ───────────────────────────────
add_action( 'wp_ajax_sunplex_check_duplicate', 'sunplex_check_duplicate' );
function sunplex_check_duplicate() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();

    $tmdb_id = intval( $_POST['tmdb_id'] ?? 0 );
    $type    = sanitize_text_field( $_POST['post_type'] ?? 'movies' );

    if ( ! $tmdb_id ) {
        wp_send_json_error( 'No TMDB ID provided.' );
    }

    global $wpdb;
    $existing = $wpdb->get_row( $wpdb->prepare(
        "SELECT p.ID, p.post_title, p.post_status FROM {$wpdb->posts} p
         INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
         WHERE p.post_type = %s AND p.post_status != 'trash'
         AND pm.meta_key = 'idtmdb' AND pm.meta_value = %s
         LIMIT 1",
        $type, (string) $tmdb_id
    ) );

    if ( $existing ) {
        wp_send_json_success( array(
            'duplicate' => true,
            'post_id'   => $existing->ID,
            'title'     => $existing->post_title,
            'status'    => $existing->post_status,
            'edit_url'  => get_edit_post_link( $existing->ID, 'raw' ),
            'view_url'  => get_permalink( $existing->ID ),
        ) );
    } else {
        wp_send_json_success( array( 'duplicate' => false ) );
    }
}

// ── Feature 4: Retry Failed Imports ───────────────────────────────────────
add_action( 'wp_ajax_sunplex_add_to_retry_queue', 'sunplex_add_to_retry_queue' );
function sunplex_add_to_retry_queue() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();

    $items = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? $_POST['items'] : array();
    $queue = array();
    foreach ( $items as $item ) {
        $queue[] = array(
            'type'   => sanitize_text_field( $item['type'] ?? 'movie' ),
            'source' => esc_url_raw( $item['source'] ?? '' ),
            'info'   => isset( $item['info'] ) && is_array( $item['info'] ) ? array_map( 'sanitize_text_field', $item['info'] ) : array(),
        );
    }
    set_transient( 'sunplex_retry_queue', $queue, HOUR_IN_SECONDS );
    wp_send_json_success( array( 'count' => count( $queue ) ) );
}

add_action( 'wp_ajax_sunplex_get_retry_queue', 'sunplex_get_retry_queue' );
function sunplex_get_retry_queue() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    $queue = get_transient( 'sunplex_retry_queue' );
    wp_send_json_success( is_array( $queue ) ? $queue : array() );
}

add_action( 'wp_ajax_sunplex_clear_retry_queue', 'sunplex_clear_retry_queue' );
function sunplex_clear_retry_queue() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    delete_transient( 'sunplex_retry_queue' );
    wp_send_json_success();
}

// ── Feature 8: WebP conversion helper (called after sideload) ─────────────
function sp_convert_attachment_to_webp( $attachment_id ) {
    if ( ! function_exists( 'imagecreatefromjpeg' ) ) return false;

    $file = get_attached_file( $attachment_id );
    if ( ! $file ) return false;

    $ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
    if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png' ), true ) ) return false;

    $webp_file = preg_replace( '/\.(jpe?g|png)$/i', '.webp', $file );
    if ( $webp_file === $file ) return false;

    $image = null;
    if ( in_array( $ext, array( 'jpg', 'jpeg' ), true ) && function_exists( 'imagecreatefromjpeg' ) ) {
        $image = @imagecreatefromjpeg( $file );
    } elseif ( $ext === 'png' && function_exists( 'imagecreatefrompng' ) ) {
        $image = @imagecreatefrompng( $file );
        if ( $image ) {
            imagealphablending( $image, false );
            imagesavealpha( $image, true );
        }
    }

    if ( ! $image ) return false;

    if ( ! function_exists( 'imagewebp' ) ) {
        imagedestroy( $image );
        return false;
    }

    $ok = @imagewebp( $image, $webp_file, 82 );
    imagedestroy( $image );

    if ( ! $ok ) return false;

    // Update attachment file reference to WebP
    update_attached_file( $attachment_id, $webp_file );
    wp_update_post( array(
        'ID'        => $attachment_id,
        'post_mime_type' => 'image/webp',
    ) );

    // Regenerate metadata so WP knows the correct dimensions
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $meta = wp_generate_attachment_metadata( $attachment_id, $webp_file );
    wp_update_attachment_metadata( $attachment_id, $meta );

    // Remove original file
    @unlink( $file );

    return true;
}
