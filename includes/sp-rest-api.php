<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'rest_api_init', function() {
    $namespace = 'sunplex/v1';

    // Search movie/TV on TMDB
    register_rest_route( $namespace, '/search', array(
        'methods'             => 'GET',
        'callback'            => 'sp_rest_search',
        'permission_callback' => 'sp_rest_permission',
        'args' => array(
            'query' => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
            'type'  => array( 'default' => 'movie', 'sanitize_callback' => 'sanitize_text_field' ),
            'year'  => array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
        ),
    ) );

    // Import a movie by TMDB ID
    register_rest_route( $namespace, '/import-movie', array(
        'methods'             => 'POST',
        'callback'            => 'sp_rest_import_movie',
        'permission_callback' => 'sp_rest_permission',
        'args' => array(
            'tmdb_id' => array( 'required' => true, 'validate_callback' => 'is_numeric' ),
            'source'  => array( 'default' => '', 'sanitize_callback' => 'esc_url_raw' ),
            'quality' => array( 'default' => '1080p', 'sanitize_callback' => 'sanitize_text_field' ),
        ),
    ) );

    // Import an episode by TMDB series + season + episode
    register_rest_route( $namespace, '/import-episode', array(
        'methods'             => 'POST',
        'callback'            => 'sp_rest_import_episode',
        'permission_callback' => 'sp_rest_permission',
        'args' => array(
            'series_id' => array( 'required' => true, 'validate_callback' => 'is_numeric' ),
            'season'    => array( 'required' => true, 'validate_callback' => 'is_numeric' ),
            'episode'   => array( 'required' => true, 'validate_callback' => 'is_numeric' ),
            'link'      => array( 'default' => '', 'sanitize_callback' => 'esc_url_raw' ),
        ),
    ) );

    // Get import log
    register_rest_route( $namespace, '/import-log', array(
        'methods'             => 'GET',
        'callback'            => function() { return rest_ensure_response( sp_get_import_log() ); },
        'permission_callback' => 'sp_rest_permission',
    ) );
} );

function sp_rest_permission() {
    return current_user_can( 'manage_options' );
}

function sp_rest_search( WP_REST_Request $req ) {
    $query = $req->get_param( 'query' );
    $type  = in_array( $req->get_param( 'type' ), array( 'movie', 'tv' ), true ) ? $req->get_param( 'type' ) : 'movie';
    $year  = $req->get_param( 'year' );

    $api_key = sp_sliders_get_tmdb_key();
    if ( empty( $api_key ) ) {
        return new WP_Error( 'no_api_key', 'TMDB API key is not configured.', array( 'status' => 503 ) );
    }

    $url = add_query_arg( array_filter( array(
        'api_key'       => $api_key,
        'query'         => $query,
        'year'          => $year,
        'language'      => 'en-US',
        'include_adult' => 'false',
    ) ), "https://api.themoviedb.org/3/search/{$type}" );

    $resp = wp_remote_get( $url, array( 'timeout' => 10 ) );
    if ( is_wp_error( $resp ) ) {
        return new WP_Error( 'tmdb_error', $resp->get_error_message(), array( 'status' => 502 ) );
    }

    $body = json_decode( wp_remote_retrieve_body( $resp ), true );
    $results = array();
    foreach ( (array) ( $body['results'] ?? array() ) as $item ) {
        $results[] = array(
            'id'      => intval( $item['id'] ),
            'title'   => $item['title'] ?? $item['name'] ?? '',
            'year'    => substr( $item['release_date'] ?? $item['first_air_date'] ?? '', 0, 4 ),
            'rating'  => round( floatval( $item['vote_average'] ?? 0 ), 1 ),
            'poster'  => sunplex_get_poster_url( $item['poster_path'] ?? '' ),
        );
    }

    return rest_ensure_response( array( 'results' => $results, 'total' => $body['total_results'] ?? 0 ) );
}

function sp_rest_import_movie( WP_REST_Request $req ) {
    $tmdb_id = intval( $req->get_param( 'tmdb_id' ) );
    $source  = $req->get_param( 'source' );
    $quality = $req->get_param( 'quality' );

    $api_key = sp_sliders_get_tmdb_key();
    if ( empty( $api_key ) ) {
        return new WP_Error( 'no_api_key', 'TMDB API key is not configured.', array( 'status' => 503 ) );
    }

    $url  = "https://api.themoviedb.org/3/movie/{$tmdb_id}?api_key={$api_key}&append_to_response=credits,videos,release_dates";
    $resp = wp_remote_get( $url, array( 'timeout' => 15 ) );
    if ( is_wp_error( $resp ) ) {
        return new WP_Error( 'tmdb_error', $resp->get_error_message(), array( 'status' => 502 ) );
    }

    $movie = json_decode( wp_remote_retrieve_body( $resp ), true );
    if ( empty( $movie ) || isset( $movie['status_code'] ) ) {
        return new WP_Error( 'not_found', 'Movie not found on TMDB.', array( 'status' => 404 ) );
    }

    // Simulate the $_POST payload that sunplex_import_movie expects and call it directly
    $_POST['nonce']  = wp_create_nonce( 'sunplex_importer_nonce' );
    $_POST['source'] = $source;
    $_POST['quality'] = $quality;
    $_POST['movie']  = array(
        'id'       => $tmdb_id,
        'title'    => $movie['title'] ?? '',
        'year'     => substr( $movie['release_date'] ?? '', 0, 4 ),
        'poster'   => $movie['poster_path'] ?? '',
        'backdrop' => $movie['backdrop_path'] ?? '',
        'plot'     => $movie['overview'] ?? '',
        'original_language' => $movie['original_language'] ?? 'en',
    );

    ob_start();
    sunplex_import_movie();
    $raw = ob_get_clean();

    $decoded = json_decode( $raw, true );
    if ( isset( $decoded['success'] ) && $decoded['success'] ) {
        sp_log_import( 'movie', $movie['title'] ?? '', 'success', 'REST API import' );
        return rest_ensure_response( $decoded['data'] );
    }

    return new WP_Error( 'import_failed', $decoded['data'] ?? 'Import failed.', array( 'status' => 500 ) );
}

function sp_rest_import_episode( WP_REST_Request $req ) {
    $series_id = intval( $req->get_param( 'series_id' ) );
    $season    = intval( $req->get_param( 'season' ) );
    $episode   = intval( $req->get_param( 'episode' ) );
    $link      = $req->get_param( 'link' );

    $_POST['nonce']     = wp_create_nonce( 'sunplex_importer_nonce' );
    $_POST['series_id'] = $series_id;
    $_POST['season']    = $season;
    $_POST['episode']   = $episode;
    $_POST['link']      = $link;

    ob_start();
    sunplex_import_episode();
    $raw = ob_get_clean();

    $decoded = json_decode( $raw, true );
    if ( isset( $decoded['success'] ) && $decoded['success'] ) {
        sp_log_import( 'episode', "S{$season}E{$episode} (Series {$series_id})", 'success', 'REST API import' );
        return rest_ensure_response( $decoded['data'] );
    }

    return new WP_Error( 'import_failed', $decoded['data'] ?? 'Import failed.', array( 'status' => 500 ) );
}
