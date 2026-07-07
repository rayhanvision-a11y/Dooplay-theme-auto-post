<?php
// Load WordPress core to make WordPress functions available
$wp_load_path = dirname(dirname(dirname(dirname(__FILE__)))) . '/wp-load.php';
if (file_exists($wp_load_path)) {
    require_once($wp_load_path);
}

if (!isset($_GET['url']) || empty($_GET['url'])) {
    header('HTTP/1.1 400 Bad Request');
    exit('Missing ad URL parameter.');
}

$url = isset($_GET['url']) ? urldecode($_GET['url']) : '';
if (function_exists('esc_url_raw')) {
    $url = esc_url_raw($url);
} else {
    $url = filter_var($url, FILTER_SANITIZE_URL);
}

$type = 'video/mp4';
// Check if HLS H.264
if (strpos(strtolower($url), '.m3u8') !== false) {
    $type = 'application/x-mpegURL';
}

header('Content-Type: application/xml; charset=utf-8');
header('Access-Control-Allow-Origin: *'); // Allow Cross-Origin resource sharing for player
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
