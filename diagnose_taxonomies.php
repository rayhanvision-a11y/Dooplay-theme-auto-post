<?php
// Load WordPress
require_once(__DIR__ . '/../../../wp-load.php');

if (!is_user_logged_in() && PHP_SAPI !== 'cli') {
    die('Unauthorized');
}

echo "=== RUNNING TMDB LANGUAGE BACKFILL FOR MISSING POSTS ===\n";

$posts = get_posts([
    'post_type'      => ['movies', 'tvshows'],
    'posts_per_page' => -1,
    'post_status'    => 'publish'
]);

$api_key = sp_sliders_get_tmdb_key();
if (!$api_key) {
    die("Error: TMDB API Key not found!\n");
}

$backfilled_count = 0;

foreach ($posts as $post) {
    $terms = wp_get_post_terms($post->ID, 'genres', ['fields' => 'names']);
    $has_lang = false;
    foreach ($terms as $t) {
        if (sp_is_language_genre_term($t)) {
            $has_lang = true;
            break;
        }
    }
    
    // If it is missing a language term
    if (!$has_lang) {
        $tmdb_id = get_post_meta($post->ID, 'idtmdb', true) ?: get_post_meta($post->ID, 'ids', true);
        if (!$tmdb_id) {
            echo "Post ID {$post->ID} ({$post->post_title}) is missing TMDB ID. Skipping.\n";
            continue;
        }
        
        $type = ($post->post_type === 'tvshows') ? 'tv' : 'movie';
        
        echo "Fetching TMDB info for '{$post->post_title}' (ID: {$post->ID}, TMDB ID: {$tmdb_id}, Type: {$type})...\n";
        
        $url = "https://api.themoviedb.org/3/{$type}/{$tmdb_id}?api_key={$api_key}";
        $response = wp_remote_get($url, ['timeout' => 8]);
        
        if (is_wp_error($response)) {
            echo "   API Error: " . $response->get_error_message() . "\n";
            continue;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if (empty($data) || !isset($data['original_language'])) {
            echo "   TMDB Error: original_language field not found in API response. Skipping.\n";
            continue;
        }
        
        $lang_code = $data['original_language'];
        $lang_name = sunplex_get_language_name($lang_code);
        
        // Suffix mapping
        $suffix = ($post->post_type === 'tvshows') ? ' TV Series' : ' Movies';
        $new_lang_term = $lang_name . $suffix;
        
        echo "   Original Language Code: {$lang_code} => {$lang_name} => Term: '{$new_lang_term}'\n";
        
        // Append new term to existing genres terms
        $terms[] = $new_lang_term;
        $terms = array_unique($terms);
        
        // Set taxonomy terms in DB
        $res = wp_set_object_terms($post->ID, $terms, 'genres');
        if (is_wp_error($res)) {
            echo "   Error setting genres term: " . $res->get_error_message() . "\n";
            continue;
        }
        
        // Also duplicate to tags
        wp_set_object_terms($post->ID, $terms, 'post_tag');
        
        // Save original_language postmeta
        update_post_meta($post->ID, 'original_language', $lang_code);
        
        // Re-index the post in flat search index table
        if (function_exists('sp_index_post_data')) {
            sp_index_post_data($post->ID);
            echo "   Post re-indexed successfully in flat table.\n";
        }
        
        $backfilled_count++;
    }
}

echo "\n=== BACKFILL COMPLETED ===\n";
echo "Total posts updated: {$backfilled_count}\n";

// Clear search option cache transient
delete_transient('sp_filter_options_cache_v2');
echo "Transient cache busted.\n";
