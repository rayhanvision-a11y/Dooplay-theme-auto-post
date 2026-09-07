<?php
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SP_LOG_OPTION', 'sunplex_import_log' );
define( 'SP_LOG_MAX',    200 );

function sp_log_import( $type, $title, $status, $detail = '' ) {
    $log = get_option( SP_LOG_OPTION, array() );
    if ( ! is_array( $log ) ) $log = array();

    array_unshift( $log, array(
        'time'   => current_time( 'mysql' ),
        'type'   => sanitize_text_field( $type ),
        'title'  => sanitize_text_field( $title ),
        'status' => sanitize_text_field( $status ),
        'detail' => sanitize_text_field( $detail ),
    ) );

    if ( count( $log ) > SP_LOG_MAX ) {
        $log = array_slice( $log, 0, SP_LOG_MAX );
    }

    update_option( SP_LOG_OPTION, $log, false );
}

function sp_get_import_log() {
    $log = get_option( SP_LOG_OPTION, array() );
    return is_array( $log ) ? $log : array();
}

function sp_clear_import_log() {
    delete_option( SP_LOG_OPTION );
}

// AJAX: get log
add_action( 'wp_ajax_sunplex_get_import_log', function() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    wp_send_json_success( sp_get_import_log() );
} );

// AJAX: clear log
add_action( 'wp_ajax_sunplex_clear_import_log', function() {
    check_ajax_referer( 'sunplex_importer_nonce', 'nonce' );
    sunplex_importer_require_admin();
    sp_clear_import_log();
    wp_send_json_success();
} );
