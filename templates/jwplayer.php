<?php
/* ----------------------------------------------------
* Template Name: DT - jwplayer (Plugin Override)
* ----------------------------------------------------
*/

$google = new DooGdrive;
$source = urldecode(doo_isset($_GET,'source'));
$subsbn = urldecode(doo_isset($_GET,'subsbn'));
$subsen = urldecode(doo_isset($_GET,'subsen'));
$typeso = doo_isset($_GET,'type');
$postid = doo_isset($_GET,'id');
$images = get_post_meta($postid,'imagenes', true);
$jwpkey = dooplay_get_option('jwkey','IMtAJf5X9E17C1gol8B45QJL5vWOCxYUDyznpA==');
$jw8key = dooplay_get_option('jw8key','64HPbvSQorQcd52B8XFuhMtEoitbvY/EXJmMBfKcXZQU2Rnn');
$libray = dooplay_get_option('player','plyr');
$mp4fle = ($typeso == 'gdrive') ? $google->GetUrl($source) : $source;
$prvimg = dbmovies_get_rand_image($images);
$plyrcl = dooplay_get_option('playercolor','#0b7ef4');

$intro_start = get_post_meta($postid, 'sunplex_intro_start', true);
$intro_end   = get_post_meta($postid, 'sunplex_intro_end', true);
$outro_start = get_post_meta($postid, 'sunplex_outro_start', true);
$outro_end   = get_post_meta($postid, 'sunplex_outro_end', true);

$data = array(
    'file'  => $mp4fle,
    'subsbn'   => $subsbn,	
    'subsen'   => $subsen,	
    'image' => $prvimg,
    'color' => $plyrcl,
    'link'  => esc_url(home_url()),
    'logo'  => doo_compose_image_option('jwlogo'),
    'auto'  => doo_is_true('playauto','jwp') ? 'true' : 'false',
    'text'  => dooplay_get_option('jwabout','DooPlay Theme WordPress'),
    'lposi' => dooplay_get_option('jwposition','top-right'),
    'flash' =>  DOO_URI.'/assets/jwplayer/jwplayer.flash.swf',
    'intro_start' => ($intro_start !== '') ? intval($intro_start) : null,
    'intro_end'   => ($intro_end !== '') ? intval($intro_end) : null,
    'outro_start' => ($outro_start !== '') ? intval($outro_start) : null,
    'outro_end'   => ($outro_end !== '') ? intval($outro_end) : null,
);

// If using JW Player 8, load our custom template from the plugin directory
if ( $libray === 'jwp8' ) {
    require_once( SP_SLIDERS_PATH . 'templates/sections/jwp8.php' );
} else {
    // Otherwise fall back to the child theme / parent theme defaults
    $child_section_path = get_stylesheet_directory() . '/pages/sections/' . $libray . '.php';
    if ( file_exists( $child_section_path ) ) {
        require_once( $child_section_path );
    } else {
        require_once( DOO_DIR . '/pages/sections/' . $libray . '.php' );
    }
}
