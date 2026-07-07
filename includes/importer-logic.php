<?php
if ( ! defined( 'ABSPATH' ) ) exit;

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
    update_option( 'sunplex_default_quality', sanitize_text_field( $_POST['quality'] ) );
    update_option( 'sunplex_dup_action', sanitize_text_field( $_POST['dup_action'] ) );
    update_option( 'sunplex_hero_image_duration', intval( $_POST['hero_image_duration'] ) );
    update_option( 'sunplex_hero_video_zoom', sanitize_text_field( $_POST['hero_video_zoom'] ) );
    update_option( 'sunplex_carousel_instant_play', sanitize_text_field( $_POST['carousel_instant_play'] ) );
    update_option( 'sunplex_offscreen_lazy_load', sanitize_text_field( $_POST['offscreen_lazy_load'] ) );
    update_option( 'sunplex_show_language_switcher', sanitize_text_field( $_POST['show_language_switcher'] ) );
    update_option( 'sunplex_show_voice_search', sanitize_text_field( $_POST['show_voice_search'] ) );
    update_option( 'sunplex_autoplay_countdown', sanitize_text_field( $_POST['autoplay_countdown'] ?? 'yes' ) );
    update_option( 'sunplex_autoplay_duration_seconds', intval( $_POST['autoplay_duration_seconds'] ?? 10 ) );
    update_option( 'sunplex_player_skip_buttons', sanitize_text_field( $_POST['player_skip_buttons'] ?? 'yes' ) );
    update_option( 'sunplex_player_hold_speed', sanitize_text_field( $_POST['player_hold_speed'] ?? 'yes' ) );
    update_option( 'sunplex_player_ads_system', sanitize_text_field( $_POST['player_ads_system'] ?? 'yes' ) );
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
    
    wp_send_json_success();
}

// AJAX: Scan Movies
add_action( 'wp_ajax_sunplex_scan_movies', 'sunplex_scan_movies' );
function sunplex_scan_movies() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    
    $links = explode( "\n", $_POST['links'] );
    $html = '<div class="import-actions-top"><button type="button" class="button button-primary button-large import-all-btn">Import Selected (Multiple)</button></div>';
    $html .= '<div class="sunplex-preview-grid">';
    
    foreach ( $links as $link ) {
        $link = trim( $link );
        if ( empty( $link ) ) continue;
        
        $info = sunplex_parse_filename( $link );
        $tmdb_data = sunplex_get_tmdb_info( $info['title'], $info['year'], 'movie' );
        
        $html .= '<div class="movie-preview-card">';
        $html .= '<input type="checkbox" class="movie-checkbox" checked data-source="'.esc_url($link).'" data-info=\''.htmlspecialchars(json_encode($tmdb_data), ENT_QUOTES, 'UTF-8').'\'>';
        $html .= '<button type="button" class="single-import-btn" data-source="'.esc_url($link).'" data-info=\''.htmlspecialchars(json_encode($tmdb_data), ENT_QUOTES, 'UTF-8').'\'>Single Import</button>';
        $html .= '<img src="'.($tmdb_data['poster'] ? 'https://image.tmdb.org/t/p/w500'.$tmdb_data['poster'] : 'https://via.placeholder.com/200x300?text=No+Poster').'">';
        $html .= '<div class="movie-info">';
        $html .= '<h4>'.esc_html($tmdb_data['title']).'</h4>';
        $html .= '<span class="year">'.esc_html($tmdb_data['year']).'</span>';
        $html .= '<input type="text" class="card-source-input" value="'.esc_attr($link).'" placeholder="Video Source URL..." style="width: 100%; margin-top: 10px; font-size: 12px; padding: 6px; border-radius: 4px; border: 1px solid #cbd5e1;">';
        $html .= '<label style="display:block; margin-top:8px; font-size:12px; cursor:pointer;"><input type="checkbox" class="featured-checkbox"> Mark as Featured Title</label>';
        $html .= '<label style="display:block; margin-top:6px; font-size:12px; cursor:pointer; color:#d01c1c;"><input type="checkbox" class="app-only-checkbox"> Available only in the App (App Only)</label>';
        $html .= '</div>';
        $html .= '</div>';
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
    
    if ( ! empty( $data['results'] ) ) {
        foreach ( array_slice($data['results'], 0, 10) as $res ) {
            $tmdb_data = array(
                'id'       => $res['id'],
                'title'    => isset($res['title']) ? $res['title'] : '',
                'year'     => substr( (isset($res['release_date']) ? $res['release_date'] : ''), 0, 4 ),
                'poster'   => $res['poster_path'],
                'backdrop' => $res['backdrop_path'],
                'plot'     => $res['overview']
            );
            
            $html .= '<div class="movie-preview-card">';
            $html .= '<input type="checkbox" class="movie-checkbox" checked data-source="" data-info=\''.htmlspecialchars(json_encode($tmdb_data), ENT_QUOTES, 'UTF-8').'\'>';
            $html .= '<button type="button" class="single-import-btn" data-source="" data-info=\''.htmlspecialchars(json_encode($tmdb_data), ENT_QUOTES, 'UTF-8').'\'>Single Import</button>';
            $html .= '<img src="'.($tmdb_data['poster'] ? 'https://image.tmdb.org/t/p/w500'.$tmdb_data['poster'] : 'https://via.placeholder.com/200x300?text=No+Poster').'">';
            $html .= '<div class="movie-info">';
            $html .= '<h4>'.esc_html($tmdb_data['title']).'</h4>';
            $html .= '<span class="year">'.esc_html($tmdb_data['year']).'</span>';
            $html .= '<input type="text" class="card-source-input" placeholder="Paste Video URL here..." style="width: 100%; margin-top: 10px; font-size: 12px; padding: 6px; border-radius: 4px; border: 1px solid #cbd5e1;">';
            $html .= '<label style="display:block; margin-top:8px; font-size:12px; cursor:pointer;"><input type="checkbox" class="featured-checkbox"> Mark as Featured Title</label>';
            $html .= '<label style="display:block; margin-top:6px; font-size:12px; cursor:pointer; color:#d01c1c;"><input type="checkbox" class="app-only-checkbox"> Available only in the App (App Only)</label>';
            $html .= '</div>';
            $html .= '</div>';
        }
    } else {
        $html .= '<p>No movies found on TMDB.</p>';
    }
    
    $html .= '</div>';
    wp_send_json_success( array( 'html' => $html ) );
}

// AJAX: Import Movie
add_action( 'wp_ajax_sunplex_import_movie', 'sunplex_import_movie' );
function sunplex_import_movie() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    
    $movie_short = $_POST['movie'];
    $source = sunplex_prepare_player_url( esc_url($_POST['source']) );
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
        'post_type' => 'movies',
        'meta_key' => 'ids',
        'meta_value' => $movie['id'],
        'posts_per_page' => 1
    ));

    if ( ! empty( $existing ) ) {
        $post_id = $existing[0]->ID;
        if ( $dup_action === 'skip' ) {
            wp_send_json_success( sunplex_movie_import_response( $post_id, true ) );
        }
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
            $head_response = wp_remote_head( $download_url, array( 'timeout' => 2 ) );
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
    
    wp_send_json_success( sunplex_movie_import_response( $post_id ) );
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
    $api_key = sp_sliders_get_tmdb_key();
    $query = urlencode( $title );
    $url = "https://api.themoviedb.org/3/search/{$type}?api_key={$api_key}&query={$query}";
    if ( $year ) $url .= "&year={$year}";
    
    $response = wp_remote_get( $url );
    if ( is_wp_error( $response ) ) return array( 'title' => $title, 'year' => $year, 'id' => '', 'poster' => '', 'plot' => '' );
    
    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( ! empty( $data['results'] ) ) {
        $res = $data['results'][0];
        return array(
            'id'       => $res['id'],
            'title'    => isset($res['title']) ? $res['title'] : $res['name'],
            'year'     => substr( (isset($res['release_date']) ? $res['release_date'] : $res['first_air_date']), 0, 4 ),
            'poster'   => $res['poster_path'],
            'backdrop' => $res['backdrop_path'],
            'plot'     => $res['overview']
        );
    }
    
    return array( 'title' => $title, 'year' => $year, 'id' => '', 'poster' => '', 'plot' => '' );
}

// AJAX: Search Series
add_action( 'wp_ajax_sunplex_search_series', 'sunplex_search_series' );
function sunplex_search_series() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    $query = sanitize_text_field( $_POST['query'] );
    
    $api_key = sp_sliders_get_tmdb_key();
    $url = "https://api.themoviedb.org/3/search/tv?api_key={$api_key}&query=" . urlencode($query);
    $response = wp_remote_get( $url );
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
            
            $badge = !empty($exists) ? '<span class="lib-badge in-lib">In Library</span>' : '<span class="lib-badge new">New</span>';
            $year = isset($res['first_air_date']) ? substr($res['first_air_date'], 0, 4) : 'N/A';
            
            $html .= '<div class="series-item" data-id="'.$res['id'].'" data-name="'.esc_attr($res['name']).'" data-poster="'.esc_attr($res['poster_path']).'" data-year="'.esc_attr($year).'">';
            $html .= '<img src="'.($res['poster_path'] ? 'https://image.tmdb.org/t/p/w200'.$res['poster_path'] : 'https://via.placeholder.com/200x300?text=No+Poster').'">';
            $html .= '<div class="si-content">';
            $html .= '<h4>'.esc_html($res['name']).'</h4>';
            $html .= '<small>'.esc_html($year).'</small>';
            $html .= $badge;
            $html .= '</div>';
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
    $links = explode( "\n", $_POST['links'] );
    $series_id = sanitize_text_field( $_POST['series_id'] );
    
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
    $link        = isset($_POST['link']) ? sunplex_prepare_player_url( sanitize_text_field($_POST['link']) ) : '';
    $dup_action  = 'overwrite'; // Force overwrite/replace existing sources, no skip or duplicates!
    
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
    
    $tv_title = 'TV Series';
    if ( empty( $existing_tv ) ) {
        $tv_data = sunplex_get_full_tv_details( $series_id );
        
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
        $tv_title = $existing_tv[0]->post_title;
    }
    
    // Always update Last Modified date when episode is added/synced
    if ( $tv_post_id ) {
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
        
        // Detect language from URL folder
        if (preg_match('/\/(Series|TVShows)\/([a-zA-Z0-9_-]+)\//i', $link, $matches)) {
            $url_lang = ucfirst(strtolower(trim($matches[2])));
            $new_genres[] = $url_lang . ' TV Series';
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
        if ( $season_date ) update_post_meta( $season_post_id, 'air_date', $season_date );
        if ( $season_poster ) update_post_meta( $season_post_id, 'dt_poster', $season_poster );
        if ( $season_overview ) update_post_meta( $season_post_id, 'overview', $season_overview );

        // Sideload Featured Image for Season
        if ( !empty($season_poster) ) {
            sunplex_sideload_image( $season_poster, $season_post_id, $tv_title . ' - ' . $season_name );
        }
    }
    
    // Fetch Episode Data from TMDB
    $ep_name = $season_num . 'x' . $episode_num;
    $ep_date = '';
    $ep_image = '';
    $ep_plot = '';
    
    $ep_url = "https://api.themoviedb.org/3/tv/{$series_id}/season/{$season_num}/episode/{$episode_num}?api_key={$api_key}";
    $e_response = wp_remote_get( $ep_url );
    if ( ! is_wp_error( $e_response ) ) {
        $e_data = json_decode( wp_remote_retrieve_body( $e_response ), true );
        if ( ! empty( $e_data ) && ! isset( $e_data['status_code'] ) ) {
            $ep_name = isset($e_data['name']) && !empty($e_data['name']) ? $e_data['name'] : $ep_name;
            $ep_date = isset($e_data['air_date']) ? $e_data['air_date'] : '';
            $ep_image = isset($e_data['still_path']) ? $e_data['still_path'] : '';
            $ep_plot = isset($e_data['overview']) ? $e_data['overview'] : '';
        }
    }
    
    // 3. Create/Get Episode
    $existing_episode = get_posts(array(
        'post_type'  => 'episodes',
        'meta_query' => array(
            array('key' => 'ids', 'value' => $series_id),
            array('key' => 'temporada', 'value' => (int)$season_num),
            array('key' => 'episodio', 'value' => (int)$episode_num)
        ),
        'posts_per_page' => 1
    ));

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
            'post_title'   => $tv_title . ' - ' . $season_num . 'x' . $episode_num,
            'post_content' => $ep_plot,
            'post_status'  => 'publish',
            'post_type'    => 'episodes',
            'post_parent'  => $season_post_id,
            'post_date'    => $e_date_mysql,
            'post_date_gmt'=> get_gmt_from_date($e_date_mysql)
        ));
    } else {
        $ep_post_id = $existing_episode[0]->ID;
        // Sync Air Date to Post Date even if it exists
        if ( $ep_date ) {
            $e_date_mysql = $ep_date . ' 00:00:00';
            wp_update_post(array(
                'ID'            => $ep_post_id,
                'post_date'     => $e_date_mysql,
                'post_date_gmt' => get_gmt_from_date($e_date_mysql)
            ));
        }
    }
    
    // Ensure all required ID meta keys are present on Episode
    if ( $ep_post_id ) {
        update_post_meta( $ep_post_id, 'ids', $series_id );
        update_post_meta( $ep_post_id, 'idtmdb', $series_id );
        update_post_meta( $ep_post_id, 'dt_id', $series_id );
        update_post_meta( $ep_post_id, 'temporada', (int)$season_num );
        update_post_meta( $ep_post_id, 'episodio', (int)$episode_num );
        update_post_meta( $ep_post_id, 'episode_name', $ep_name );
        update_post_meta( $ep_post_id, 'serie', $tv_title );
        
        if ( $ep_date ) update_post_meta( $ep_post_id, 'air_date', $ep_date );
        if ( $ep_image ) {
            update_post_meta( $ep_post_id, 'dt_backdrop', $ep_image );
            update_post_meta( $ep_post_id, 'dt_poster', $ep_image );
            update_post_meta( $ep_post_id, 'backdrop', $ep_image );
            update_post_meta( $ep_post_id, 'imagenes', $ep_image );

            // Sideload Featured Image for Episode
            sunplex_sideload_image( $ep_image, $ep_post_id, $tv_title . ' - ' . $season_num . 'x' . $episode_num );
        }
    }
    
    // 4. Set Video Source for Episode (Only if Link is provided)
    if ( $ep_post_id && ! empty( $link ) ) {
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
    if ( function_exists( 'sunplex_prewarm_slider_caches' ) ) {
        sunplex_prewarm_slider_caches();
    }
    
    wp_send_json_success( sunplex_episode_import_response( $ep_post_id, $tv_post_id, $tv_title ) );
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
        $url = 'https://image.tmdb.org/t/p/w500' . $url;
    }

    $sideload_id = media_sideload_image( $url, $post_id, $title, 'id' );
    if ( ! is_wp_error( $sideload_id ) ) {
        set_post_thumbnail( $post_id, $sideload_id );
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

    $api_key = sp_sliders_get_tmdb_key();

    $url = "https://api.themoviedb.org/3/tv/{$series_id}?api_key={$api_key}";
    $response = wp_remote_get( $url );
    if ( is_wp_error( $response ) ) wp_send_json_error('TMDB API Error');

    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( empty($data) || isset($data['status_code']) ) wp_send_json_error('Series not found on TMDB');

    $structure = array();
    if ( ! empty($data['seasons']) ) {
        foreach ($data['seasons'] as $s) {
            if ($s['season_number'] == 0) continue; // Skip Specials
            
            $structure[] = array(
                'season_number' => $s['season_number'],
                'episode_count' => $s['episode_count'],
                'name'          => $s['name']
            );
        }
    }

    wp_send_json_success( array(
        'title'     => $data['name'],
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
