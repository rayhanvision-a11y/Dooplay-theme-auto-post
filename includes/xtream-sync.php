<?php
if (!defined('ABSPATH')) exit;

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
    if (wp_doing_ajax() && isset($_POST['action']) && in_array($_POST['action'], ['sunplex_import_movie', 'sunplex_import_episode'], true)) {
        return; // Handled explicitly at completion of import
    }
    if (in_array($meta_key, ['_sunplex_sync_to_xtream', 'repeatable_fields', 'dt_string', 'player_options', 'embed_url', 'url', '_sunplex_stream_url', 'redirect_url'])) {
        sunplex_sync_movie_to_xtream($post_id);
    }
}

/**
 * Helper to reliably clean and extract TMDB image URL and raw relative path from WP metadata
 * Strips PHP serialization artifacts (s:1:... etc.), newlines, spaces, and resolves full URL.
 */
function sunplex_clean_image_path_or_url($raw_img) {
    if (empty($raw_img)) {
        return array('', '');
    }
    // Handle serialization
    if (is_serialized($raw_img)) {
        $unserialized = @unserialize($raw_img);
        if (is_array($unserialized)) {
            $raw_img = reset($unserialized);
        } elseif (is_string($unserialized)) {
            $raw_img = $unserialized;
        }
    }
    if (is_array($raw_img)) {
        $raw_img = reset($raw_img);
    }
    if (!is_string($raw_img)) {
        return array('', '');
    }

    // Clean serialized artifacts like s:32:"...", s:1:/images/... or stray quotes
    $clean = preg_replace('/^s:\d+:"/i', '', trim($raw_img));
    $clean = preg_replace('/^s:\d+:\/?images\//i', '/', $clean);
    $clean = trim($clean, "\"' \t\n\r\0\x0B;.");

    // Take only the first non-empty line
    $lines = preg_split('/[\r\n]+/', $clean);
    $first_line = trim($lines[0]);

    // If it's already a full HTTP/HTTPS URL
    if (preg_match('#^https?://#i', $first_line)) {
        $path = parse_url($first_line, PHP_URL_PATH);
        $raw_path = $path ? '/' . ltrim($path, '/') : '';
        return array($first_line, $raw_path);
    }

    // Extract clean TMDB image filename /abcXYZ.jpg or abcXYZ.jpg
    if (preg_match('#(/?[a-zA-Z0-9_\-]+\.(?:jpg|jpeg|png|webp))#i', $first_line, $m)) {
        $raw_path = '/' . ltrim($m[1], '/');
        $full_url = 'https://image.tmdb.org/t/p/w780' . $raw_path;
        return array($full_url, $raw_path);
    } elseif (preg_match('#(/?[a-zA-Z0-9_\-]{15,})#i', $first_line, $m)) {
        // Filename hash without extension
        $raw_path = '/' . ltrim($m[1], '/') . '.jpg';
        $full_url = 'https://image.tmdb.org/t/p/w780' . $raw_path;
        return array($full_url, $raw_path);
    }

    return array('', '');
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

    $parent_post_id = 0;
    if ($post_type === 'episodes') {
        $parent_post_id = wp_get_post_parent_id($post_id);
        if ($parent_post_id) {
            if (get_post_type($parent_post_id) === 'seasons') {
                $parent_post_id = wp_get_post_parent_id($parent_post_id);
            }
        }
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

    // Resolve Parent Series post ID if episode
    $parent_post_id = 0;
    if ($post_type === 'episodes') {
        $parent_post_id = wp_get_post_parent_id($post_id);
        if ($parent_post_id && get_post_type($parent_post_id) === 'seasons') {
            $grand_parent = wp_get_post_parent_id($parent_post_id);
            if ($grand_parent && get_post_type($grand_parent) === 'tvshows') {
                $parent_post_id = $grand_parent;
            }
        }
        if (empty($parent_post_id) || get_post_type($parent_post_id) !== 'tvshows') {
            $series_tmdb = get_post_meta($post_id, 'ids', true) ?: get_post_meta($post_id, 'idtmdb', true);
            if (!empty($series_tmdb)) {
                $tv_posts = get_posts(array(
                    'post_type' => 'tvshows',
                    'meta_query' => array(
                        'relation' => 'OR',
                        array('key' => 'ids', 'value' => $series_tmdb),
                        array('key' => 'idtmdb', 'value' => $series_tmdb)
                    ),
                    'posts_per_page' => 1
                ));
                if (!empty($tv_posts)) {
                    $parent_post_id = $tv_posts[0]->ID;
                }
            }
        }
    }

    // Retrieve movie details
    $raw_title = html_entity_decode(get_the_title($post_id), ENT_QUOTES, 'UTF-8');
    $title = function_exists('sunplex_clean_series_name') ? sunplex_clean_series_name($raw_title) : $raw_title;
    if (empty($title)) {
        $title = $raw_title;
    }
    $tmdb_id = get_post_meta($post_id, 'idtmdb', true) ?: get_post_meta($post_id, 'ids', true);

    // Categories & Bouquets
    $category_id_meta = get_post_meta($post_id, '_sunplex_xtream_category_id', true);
    if (empty($category_id_meta) && $post_type === 'episodes' && !empty($parent_post_id)) {
        $category_id_meta = get_post_meta($parent_post_id, '_sunplex_xtream_category_id', true);
    }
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
        } elseif (stripos($stream_url, '/Series/') !== false || $post_type === 'episodes') {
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

        // Check parent TV show genres / categories if category still empty
        if (empty($category_ids) && !empty($parent_post_id)) {
            $p_genres = wp_get_post_terms($parent_post_id, 'genres', array('fields' => 'names'));
            $p_cats = wp_get_post_terms($parent_post_id, 'category', array('fields' => 'names'));
            $combined_terms = array_merge((array)$p_genres, (array)$p_cats);
            $combined_str = strtolower(implode(' ', $combined_terms));
            if (strpos($combined_str, 'hindi') !== false) {
                $category_ids[] = 13;
            } elseif (strpos($combined_str, 'english') !== false) {
                $category_ids[] = 12;
            } elseif (strpos($combined_str, 'bangla') !== false || strpos($combined_str, 'bengali') !== false) {
                $category_ids[] = 11;
            } elseif (strpos($combined_str, 'animation') !== false || strpos($combined_str, 'anime') !== false) {
                $category_ids[] = 20;
            } elseif (strpos($combined_str, 'south') !== false || strpos($combined_str, 'tamil') !== false || strpos($combined_str, 'telugu') !== false) {
                $category_ids[] = 22;
            }
        }

        // Fallback to default setting if no categories matched
        if (empty($category_ids)) {
            $default_cat = get_option('sunplex_xtream_default_category', '');
            if (!empty($default_cat)) {
                $category_ids = array_map('intval', array_map('trim', explode(',', $default_cat)));
            }
        }
        if (empty($category_ids)) {
            $category_ids = ($post_type === 'episodes') ? [13] : [9];
        }
    }

    $bouquets_raw = get_post_meta($post_id, '_sunplex_xtream_bouquet_ids', true);
    if (empty($bouquets_raw) && $post_type === 'episodes' && !empty($parent_post_id)) {
        $bouquets_raw = get_post_meta($parent_post_id, '_sunplex_xtream_bouquet_ids', true);
    }
    $bouquets = [];
    if (!empty($bouquets_raw)) {
        $bouquets = array_map('intval', array_map('trim', explode(',', $bouquets_raw)));
    } else {
        // Dynamically assign bouquets based on URL or post type
        if (stripos($stream_url, '/Movies') !== false || $post_type === 'movies') {
            $bouquets[] = 1; // Movies bouquet on this panel
        } elseif (stripos($stream_url, '/Series') !== false || $post_type === 'episodes') {
            $bouquets[] = 2; // Series bouquet on this panel
        }
        
        // Fallback to default bouquets if none matched
        if (empty($bouquets)) {
            $default_bouquets = get_option('sunplex_xtream_default_bouquets', '');
            if (!empty($default_bouquets)) {
                $bouquets = array_map('intval', array_map('trim', explode(',', $default_bouquets)));
            }
        }
        if (empty($bouquets)) {
            $bouquets = ($post_type === 'episodes') ? [2] : [1];
        }
    }

    $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids))));
    if (empty($category_ids)) {
        $category_ids = ($post_type === 'episodes') ? [13] : [9];
    }

    $bouquets = array_values(array_unique(array_filter(array_map('intval', $bouquets))));
    if (empty($bouquets)) {
        $bouquets = ($post_type === 'episodes') ? [2] : [1];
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

    // Force direct IP resolution for apps.sunplex.net on local Windows dev to bypass ISP DNS timeouts
    $force_dns = function($handle) use ($clean_url) {
        if (defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
            curl_setopt($handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        }
        if (defined('PHP_OS_FAMILY') && PHP_OS_FAMILY === 'Windows') {
            $host = parse_url($clean_url, PHP_URL_HOST);
            if ($host === 'apps.sunplex.net' && defined('CURLOPT_RESOLVE')) {
                curl_setopt($handle, CURLOPT_RESOLVE, array(
                    'apps.sunplex.net:443:103.31.179.118',
                    'apps.sunplex.net:80:103.31.179.118',
                    'apps.sunplex.net:3700:103.31.179.118',
                    'apps.sunplex.net:443:103.118.78.201',
                    'apps.sunplex.net:80:103.118.78.201'
                ));
            }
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
            if (empty($parent_post_id) || get_post_type($parent_post_id) !== 'tvshows') {
                $parent_post_id = wp_get_post_parent_id($post_id);
                if ($parent_post_id && get_post_type($parent_post_id) === 'seasons') {
                    $grand_parent = wp_get_post_parent_id($parent_post_id);
                    if ($grand_parent && get_post_type($grand_parent) === 'tvshows') {
                        $parent_post_id = $grand_parent;
                    }
                }
                if (empty($parent_post_id) || get_post_type($parent_post_id) !== 'tvshows') {
                    $series_tmdb = get_post_meta($post_id, 'ids', true) ?: get_post_meta($post_id, 'idtmdb', true);
                    if (!empty($series_tmdb)) {
                        $tv_posts = get_posts(array(
                            'post_type' => 'tvshows',
                            'meta_query' => array(
                                'relation' => 'OR',
                                array('key' => 'ids', 'value' => $series_tmdb),
                                array('key' => 'idtmdb', 'value' => $series_tmdb)
                            ),
                            'posts_per_page' => 1
                        ));
                        if (!empty($tv_posts)) {
                            $parent_post_id = $tv_posts[0]->ID;
                        }
                    }
                }
            }
            
            $series_title = '';
            $series_tmdb_id = 0;
            if ($parent_post_id && get_post_type($parent_post_id) === 'tvshows') {
                $raw_series_title = get_the_title($parent_post_id);
                $series_title = function_exists('sunplex_clean_series_name') ? sunplex_clean_series_name($raw_series_title) : $raw_series_title;
                $series_tmdb_id = intval(get_post_meta($parent_post_id, 'ids', true) ?: get_post_meta($parent_post_id, 'idtmdb', true));
            }
            
            if (empty($series_title)) {
                $series_title = function_exists('sunplex_clean_series_name') ? sunplex_clean_series_name($raw_title) : $raw_title;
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
            // Standard DooPlay format: Series: {season}×{episode}
            $clean_ep_name = !empty($ep_name) ? trim(preg_replace('/^[\s\-\–\—:]+/', '', $ep_name)) : '';
            $formatted_ep_title = $series_title . ': ' . (int)($season_num ?: 1) . '×' . (int)($episode_num ?: 1);
            $ep_slug = sanitize_title($series_title) . '-' . (int)($season_num ?: 1) . 'x' . (int)($episode_num ?: 1);
            
            $title = $formatted_ep_title;
            wp_update_post(array(
                'ID'         => $post_id,
                'post_title' => $formatted_ep_title,
                'post_name'  => $ep_slug
            ));

            // Step 1: Check if the series already exists in XUI.ONE or local parent post meta
            $api_endpoint_base = rtrim($clean_url, '/') . '/' . ltrim($path, '/');
            $api_endpoint_base = rtrim($api_endpoint_base, '/');

            $xui_series_id = 0;
            if (!empty($parent_post_id)) {
                $xui_series_id = intval(get_post_meta($parent_post_id, '_sunplex_xtream_series_id', true));
            }
            
            if (empty($xui_series_id)) {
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
            }

            // Step 2: Create the series in XUI.ONE if it doesn't exist
            if (empty($xui_series_id)) {
                $create_series_url = $api_endpoint_base . '?api_key=' . urlencode($api_key) . '&action=create_series';
                $series_meta = !empty($series_tmdb_id) ? sunplex_get_clean_tmdb_metadata($series_tmdb_id, 'tv') : false;

                $primary_series_cat = !empty($category_ids[0]) ? intval($category_ids[0]) : 13;
                $series_post_fields = array(
                    'title'        => $series_title,
                    'name'         => $series_title,
                    'category_id'  => $category_ids,
                    'category'     => $primary_series_cat,
                    'categories'   => json_encode($category_ids),
                    'category_ids' => implode(',', $category_ids),
                    'tmdb_id'      => $series_tmdb_id,
                    'idtmdb'       => $series_tmdb_id,
                    'bouquets'     => $bouquets,
                    'bouquet_ids'  => implode(',', $bouquets),
                    'servers'      => $servers,
                    'server'       => $servers,
                    'server_ids'   => $servers,
                    'read_tmdb'    => 1,
                    'read_native'  => 0,
                );

                if ($series_meta) {
                    $raw_s_cover = $series_meta['cover_big'] ?? $series_meta['cover'] ?? '';
                    list($series_cover) = sunplex_clean_image_path_or_url($raw_s_cover);
                    list($series_backdrop) = sunplex_clean_image_path_or_url($series_meta['movie_image'] ?? '');
                    $series_post_fields['image_url']    = $series_cover;
                    $series_post_fields['cover']        = $series_cover;
                    $series_post_fields['cover_big']    = $series_cover;
                    $series_post_fields['poster']       = $series_cover;
                    $series_post_fields['poster_url']   = $series_cover;
                    $series_post_fields['series_image'] = $series_cover;
                    $series_post_fields['backdrop_path']= $series_backdrop;
                    $series_post_fields['plot']         = $series_meta['plot'] ?? '';
                    $series_post_fields['genre']        = $series_meta['genre'] ?? '';
                    $series_post_fields['cast']         = $series_meta['cast'] ?? '';
                    $series_post_fields['director']     = $series_meta['director'] ?? '';
                    $series_post_fields['release_date'] = $series_meta['releasedate'] ?? '';
                    $series_post_fields['year']         = !empty($series_meta['releasedate']) ? substr(trim($series_meta['releasedate']), 0, 4) : ($series_meta['year'] ?? '');
                    $series_post_fields['rating']       = $series_meta['rating'] ?? '';
                    $series_post_fields['youtube_trailer'] = $series_meta['youtube_trailer'] ?? '';
                } elseif (!empty($parent_post_id)) {
                    $parent_cover = get_post_meta($parent_post_id, 'dt_poster', true) ?: get_the_post_thumbnail_url($parent_post_id, 'full');
                    list($series_cover) = sunplex_clean_image_path_or_url($parent_cover);
                    $parent_backdrop = get_post_meta($parent_post_id, 'dt_backdrop', true);
                    list($series_backdrop) = sunplex_clean_image_path_or_url($parent_backdrop);
                    $series_post_fields['image_url']    = $series_cover;
                    $series_post_fields['cover']        = $series_cover;
                    $series_post_fields['cover_big']    = $series_cover;
                    $series_post_fields['poster']       = $series_cover;
                    $series_post_fields['poster_url']   = $series_cover;
                    $series_post_fields['series_image'] = $series_cover;
                    $series_post_fields['backdrop_path']= $series_backdrop;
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

            // Save parent series ID locally so subsequent episodes skip searching/creating series
            if (!empty($parent_post_id)) {
                update_post_meta($parent_post_id, '_sunplex_xtream_series_id', $xui_series_id);
            }

            // Step 2b: Always push series cover/metadata to XUI.ONE even when the series already existed.
            // XUI.ONE series entries created without a cover show a blank IMAGE column for all their episodes.
            // This edit_series call ensures the series always has its poster image, category, and bouquets set.
            $edit_series_url = $api_endpoint_base . '?api_key=' . urlencode($api_key) . '&action=edit_series';
            $series_meta_for_update = !empty($series_tmdb_id) ? sunplex_get_clean_tmdb_metadata($series_tmdb_id, 'tv') : false;
            $series_cover_url = '';
            $series_backdrop_url = '';
            if ($series_meta_for_update) {
                $raw_s_cover = $series_meta_for_update['cover_big'] ?? $series_meta_for_update['cover'] ?? '';
                list($series_cover_url) = sunplex_clean_image_path_or_url($raw_s_cover);
                list($series_backdrop_url) = sunplex_clean_image_path_or_url($series_meta_for_update['movie_image'] ?? '');
            } elseif (!empty($parent_post_id)) {
                $raw_p_cover = get_post_meta($parent_post_id, 'dt_poster', true) ?: get_the_post_thumbnail_url($parent_post_id, 'full');
                list($series_cover_url) = sunplex_clean_image_path_or_url($raw_p_cover);
                $raw_p_backdrop = get_post_meta($parent_post_id, 'dt_backdrop', true);
                list($series_backdrop_url) = sunplex_clean_image_path_or_url($raw_p_backdrop);
            }
            if (!empty($series_cover_url) || !empty($category_ids)) {
                $primary_series_cat = !empty($category_ids[0]) ? intval($category_ids[0]) : 13;
                $edit_series_fields = array(
                    'id'           => $xui_series_id,
                    'series_id'    => $xui_series_id,
                    'title'        => $series_title,
                    'name'         => $series_title,
                    'category_id'  => $category_ids,
                    'category'     => $primary_series_cat,
                    'categories'   => json_encode($category_ids),
                    'category_ids' => implode(',', $category_ids),
                    'bouquets'     => $bouquets,
                    'bouquet_ids'  => implode(',', $bouquets),
                    'servers'      => $servers,
                    'server'       => $servers,
                    'server_ids'   => $servers,
                    'image_url'    => $series_cover_url,
                    'cover'        => $series_cover_url,
                    'cover_big'    => $series_cover_url,
                    'poster'       => $series_cover_url,
                    'poster_url'   => $series_cover_url,
                    'series_image' => $series_cover_url,
                    'backdrop_path'=> $series_backdrop_url,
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
            
            // Clean Episode Image from WordPress metadata
            $raw_ep_meta = get_post_meta($post_id, 'dt_backdrop', true)
                        ?: get_post_meta($post_id, 'backdrop', true)
                        ?: get_post_meta($post_id, 'dt_poster', true)
                        ?: get_post_meta($post_id, 'imagenes', true);

            list($ep_still, $ep_still_raw) = sunplex_clean_image_path_or_url($raw_ep_meta);

            if (empty($ep_still)) {
                $thumb_url = get_the_post_thumbnail_url($post_id, 'full');
                if (!empty($thumb_url)) {
                    list($ep_still, $ep_still_raw) = sunplex_clean_image_path_or_url($thumb_url);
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
                            list($ep_still, $ep_still_raw) = sunplex_clean_image_path_or_url($ep_json['still_path']);
                            if (!empty($ep_still_raw)) {
                                update_post_meta($post_id, 'dt_backdrop', $ep_still_raw);
                            }
                        }
                    }
                }
            }

            // Fallback to parent series cover/backdrop if episode still is completely unavailable
            if (empty($ep_still) && !empty($parent_post_id)) {
                $parent_still = get_post_meta($parent_post_id, 'dt_backdrop', true) ?: get_post_meta($parent_post_id, 'dt_poster', true) ?: get_the_post_thumbnail_url($parent_post_id, 'full');
                list($ep_still, $ep_still_raw) = sunplex_clean_image_path_or_url($parent_still);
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
                'stream_display_name' => $series_title . ' - S' . sprintf('%02d', $season_num ?: 1) . 'E' . sprintf('%02d', $episode_num ?: 1) . (!empty($clean_ep_name) && stripos($clean_ep_name, 'Episode') === false ? ' - ' . $clean_ep_name : ''),
                'custom_name'         => $series_title . ' - S' . sprintf('%02d', $season_num ?: 1) . 'E' . sprintf('%02d', $episode_num ?: 1) . (!empty($clean_ep_name) && stripos($clean_ep_name, 'Episode') === false ? ' - ' . $clean_ep_name : ''),
                'movie_name'          => $title,
                'episode_title'       => !empty($ep_name) ? $ep_name : 'Episode ' . (int)($episode_num ?: 1),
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
                'bouquet_ids'         => implode(',', $bouquets),
                'category_id'         => $category_ids,
                'category'            => !empty($category_ids[0]) ? intval($category_ids[0]) : 13,
                'categories'          => json_encode($category_ids),
                'category_ids'        => implode(',', $category_ids),
                'tmdb_id'             => !empty($series_tmdb_id) ? intval($series_tmdb_id) : (!empty($tmdb_id) ? intval($tmdb_id) : ''),
                'tmdb_episode_id'     => !empty($ep_tmdb_id) ? intval($ep_tmdb_id) : '',
                'episode_tmdb_id'     => !empty($ep_tmdb_id) ? intval($ep_tmdb_id) : '',
                'direct_source'       => 1,
                'image_url'           => $ep_still,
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

            $server_tree_data = array();
            foreach ($servers as $srv_id) {
                $server_tree_data[(string)$srv_id] = array(
                    'parent' => (string)$srv_id,
                    'status' => 1
                );
            }

            $primary_movie_cat = !empty($category_ids[0]) ? intval($category_ids[0]) : 9;

            list($cover_big) = sunplex_clean_image_path_or_url($cover_big);
            list($movie_image) = sunplex_clean_image_path_or_url($movie_image);

            $post_fields = array(
                'movie_name'          => $title,
                'name'                => $title,
                'stream_display_name' => $title,
                'stream_source'       => $stream_url,
                'stream_sources'      => array($stream_url),
                'movie_sources'       => array($stream_url),
                'movie_path'          => $stream_url,
                'target_container'    => array('mp4'),
                'container_extension' => 'mp4',
                'category_id'         => $category_ids,
                'categories'          => $category_ids,
                'bouquets'            => $bouquets,
                'servers'             => $servers,
                'server'              => !empty($servers[0]) ? intval($servers[0]) : 1,
                'server_ids'          => $servers,
                'server_tree'         => json_encode($server_tree_data),
                'read_tmdb'           => 1,
                'tmdb_id'             => !empty($tmdb_id) ? intval($tmdb_id) : '',
                'direct_source'       => 1,
                'image_url'           => $cover_big,
                'cover'               => $cover_big,
                'cover_big'           => $cover_big,
                'poster'              => $cover_big,
                'poster_url'          => $cover_big,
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
        // Explicitly check for error signals first to prevent false successes
        if (
            (isset($data['status']) && ($data['status'] === false || $data['status'] === 'error' || $data['status'] === 'STATUS_ERROR' || $data['status'] === 0 || $data['status'] === '0')) ||
            (isset($data['result']) && ($data['result'] === false || $data['result'] === 'error' || $data['result'] === 0 || $data['result'] === '0')) ||
            (isset($data['success']) && ($data['success'] === false || $data['success'] === 'false' || $data['success'] === 0 || $data['success'] === '0')) ||
            !empty($data['error'])
        ) {
            $is_success = false;
            $error_msg = !empty($data['error']) ? (is_string($data['error']) ? $data['error'] : json_encode($data['error'])) : (!empty($data['message']) ? $data['message'] : 'API returned error status');
        } elseif (isset($data['status']) && ($data['status'] === 'STATUS_SUCCESS' || $data['status'] === 'success' || $data['status'] === true || $data['status'] === 1 || $data['status'] === '1')) {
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
        } elseif (!empty($existing_xtream_id) && isset($data['status']) && $data['status'] !== 'error' && empty($data['error'])) {
            // Edit action success fallback if status is truthy or neutral
            $is_success = true;
        }
        
        if (isset($data['message']) && empty($error_msg)) {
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
        if (defined('PHP_OS_FAMILY') && PHP_OS_FAMILY === 'Windows' && defined('CURLOPT_RESOLVE')) {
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

/**
 * AJAX: Bulk Re-Sync Movies/Episodes to XUI.ONE in batches.
 */
add_action('wp_ajax_sp_xtream_bulk_resync', 'sp_xtream_bulk_resync_handler');
function sp_xtream_bulk_resync_handler() {
    check_ajax_referer('sp_sliders_nonce', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    if (get_option('sunplex_xtream_sync_enabled', 'no') !== 'yes') {
        wp_send_json_error('Xtream UI Sync is currently disabled. Enable and save settings first.');
    }

    $offset     = isset($_POST['offset']) ? max(0, intval($_POST['offset'])) : 0;
    $batch_size = 5;
    $mode       = isset($_POST['mode']) ? sanitize_key($_POST['mode']) : 'all';

    $args = array(
        'post_type'      => array('movies', 'episodes'),
        'post_status'    => 'publish',
        'posts_per_page' => $batch_size,
        'offset'         => $offset,
        'orderby'        => 'ID',
        'order'          => 'DESC',
        'fields'         => 'ids',
    );

    if ($mode === 'unsynced') {
        $args['meta_query'] = array(
            'relation' => 'OR',
            array(
                'key'     => '_sunplex_xtream_sync_status',
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key'     => '_sunplex_xtream_sync_status',
                'value'   => 'failed',
                'compare' => 'LIKE',
            ),
        );
    }

    $query = new WP_Query($args);
    $total = intval($query->found_posts);
    $ids   = $query->posts;

    $synced = 0;
    $failed = 0;
    foreach ($ids as $pid) {
        sunplex_sync_movie_to_xtream($pid);
        $status = (string) get_post_meta($pid, '_sunplex_xtream_sync_status', true);
        if (stripos($status, 'failed') === 0) {
            $failed++;
        } else {
            $synced++;
        }
    }

    $next_offset = $offset + count($ids);
    wp_send_json_success(array(
        'total'       => $total,
        'processed'   => $next_offset,
        'batch_count' => count($ids),
        'synced'      => $synced,
        'failed'      => $failed,
        'done'        => ($next_offset >= $total || empty($ids)),
    ));
}
