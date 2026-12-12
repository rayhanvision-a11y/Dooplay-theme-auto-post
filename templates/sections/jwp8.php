<?php
$is_autoplay_enabled = (get_option('sunplex_module_autoplay_countdown', 'yes') === 'yes') && (get_option('sunplex_autoplay_countdown', 'yes') === 'yes');
$countdown_duration = intval(get_option('sunplex_autoplay_duration_seconds', 10));

$enable_skip_buttons = (get_option('sunplex_player_skip_buttons', 'yes') === 'yes');
$enable_hold_speed = (get_option('sunplex_player_hold_speed', 'yes') === 'yes');
$enable_full_names = (get_option('sunplex_player_full_names', 'no') === 'yes');
$enable_ads_system = (get_option('sunplex_player_ads_system', 'yes') === 'yes');
$player_buffer_time = intval(get_option('sunplex_player_buffer_time', 300));
if ($player_buffer_time <= 0) {
    $player_buffer_time = 300;
}

$player_version = get_option('sunplex_jw_player_version', '8.49.0');
$player_base_url = home_url('/player/v/' . $player_version . '/');
?>
<!DOCTYPE html>
<html lang="en" dir="ltr" data-cast-api-enabled="true">
    <head>
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <script>
        (function() {
            try {
                var targetBuffer = <?php echo $player_buffer_time; ?>;
                var targetMax = targetBuffer;
                var targetSize = targetBuffer * 1024 * 1024;

                var patchHlsClass = function(HlsClass) {
                    if (!HlsClass) return;
                    try {
                        if (HlsClass.DefaultConfig) {
                            HlsClass.DefaultConfig.maxBufferLength = targetBuffer;
                            HlsClass.DefaultConfig.maxMaxBufferLength = targetMax;
                            HlsClass.DefaultConfig.maxBufferSize = targetSize;
                            HlsClass.DefaultConfig.frontBufferFlushThreshold = targetMax;
                            if (HlsClass.DefaultConfig.streamController && HlsClass.DefaultConfig.streamController.prototype) {
                                var scp = HlsClass.DefaultConfig.streamController.prototype;
                                scp.getMaxBufferLength = function() { return targetBuffer; };
                                scp.reduceMaxBufferLength = function() { return false; };
                                try {
                                    Object.defineProperty(scp, 'maxBufferLength', {
                                        configurable: true,
                                        enumerable: true,
                                        get: function() { return targetBuffer; },
                                        set: function() {}
                                    });
                                } catch(e) {}
                            }
                        }
                    } catch(e) {}
                };

                var patchProviderProto = function(proto) {
                    if (!proto) return;
                    try {
                        Object.defineProperty(proto, 'maxBufferLength', {
                            configurable: true,
                            enumerable: true,
                            get: function() { return targetBuffer; },
                            set: function(val) {
                                if (this.hlsjs && this.hlsjs.config) {
                                    this.hlsjs.config.maxBufferLength = targetBuffer;
                                    this.hlsjs.config.maxMaxBufferLength = targetMax;
                                    this.hlsjs.config.maxBufferSize = targetSize;
                                    this.hlsjs.config.frontBufferFlushThreshold = targetMax;
                                }
                            }
                        });

                        var origInitHlsjs = proto.initHlsjs;
                        if (origInitHlsjs && !proto._initHlsjsPatched) {
                            proto._initHlsjsPatched = true;
                            proto.initHlsjs = function(item) {
                                if (this.jwConfig) {
                                    if (!this.jwConfig.hlsjsConfig) this.jwConfig.hlsjsConfig = {};
                                    this.jwConfig.hlsjsConfig.maxBufferLength = targetBuffer;
                                    this.jwConfig.hlsjsConfig.maxMaxBufferLength = targetMax;
                                    this.jwConfig.hlsjsConfig.maxBufferSize = targetSize;
                                    this.jwConfig.hlsjsConfig.frontBufferFlushThreshold = targetMax;
                                }
                                var res = origInitHlsjs.apply(this, arguments);
                                if (this.hlsjs) {
                                    if (this.hlsjs.config) {
                                        this.hlsjs.config.maxBufferLength = targetBuffer;
                                        this.hlsjs.config.maxMaxBufferLength = targetMax;
                                        this.hlsjs.config.maxBufferSize = targetSize;
                                        this.hlsjs.config.frontBufferFlushThreshold = targetMax;
                                    }
                                    if (this.hlsjs.streamController) {
                                        this.hlsjs.streamController.getMaxBufferLength = function() { return targetBuffer; };
                                        this.hlsjs.streamController.reduceMaxBufferLength = function() { return false; };
                                    }
                                }
                                return res;
                            };
                        }

                        var origLoad = proto.load;
                        if (origLoad && !proto._loadPatched) {
                            proto._loadPatched = true;
                            proto.load = function(item) {
                                var res = origLoad.apply(this, arguments);
                                if (this.hlsjs) {
                                    if (this.hlsjs.config) {
                                        this.hlsjs.config.maxBufferLength = targetBuffer;
                                        this.hlsjs.config.maxMaxBufferLength = targetMax;
                                        this.hlsjs.config.maxBufferSize = targetSize;
                                        this.hlsjs.config.frontBufferFlushThreshold = targetMax;
                                    }
                                    if (this.hlsjs.streamController) {
                                        this.hlsjs.streamController.getMaxBufferLength = function() { return targetBuffer; };
                                        this.hlsjs.streamController.reduceMaxBufferLength = function() { return false; };
                                    }
                                }
                                return res;
                            };
                        }
                    } catch(e) {}
                };

                var patchChunkModules = function(modules) {
                    if (!modules) return;

                    // 1. Explicitly hook Module 4931 (JW 8.49) & Module 741 (JW 8.51)
                    if (modules[4931]) {
                        var orig4931 = modules[4931];
                        modules[4931] = function(i, r, n) {
                            orig4931.apply(this, arguments);
                            r.xz = function() { return targetBuffer; };
                            r.dw = function() { return Math.min(targetBuffer, 30); };
                        };
                    }
                    if (modules[741]) {
                        var orig741 = modules[741];
                        modules[741] = function(i, r, a) {
                            orig741.apply(this, arguments);
                            try {
                                var proto = r.default ? r.default.prototype : (r.prototype || null);
                                patchProviderProto(proto);
                            } catch(e) {}
                        };
                    }
                    if (modules[5679]) {
                        var orig5679 = modules[5679];
                        modules[5679] = function(module, exports) {
                            orig5679.apply(this, arguments);
                            try {
                                var exp = (module && module.exports) ? module.exports : exports;
                                var target = exp && (exp.default || exp);
                                if (!target && typeof window !== 'undefined') target = window.Hls;
                                patchHlsClass(target);
                            } catch(e) {}
                        };
                    }

                    // 2. Intercept Stats for Nerds and all Hls DefaultConfig across all modules
                    for (var modId in modules) {
                        try {
                            var fnStr = modules[modId].toString();
                            if (fnStr.indexOf('Buffer Health') !== -1 || fnStr.indexOf('buffer:') !== -1 || fnStr.indexOf('DefaultConfig') !== -1 || fnStr.indexOf('initHlsjs') !== -1 || fnStr.indexOf('maxMaxBufferLength') !== -1) {
                                (function(mId, origFn) {
                                    modules[mId] = function(module, exports, __webpack_require__) {
                                        origFn.apply(this, arguments);
                                        try {
                                            var exp = (module && module.exports) ? module.exports : exports;
                                            var targetObj = exp && (exp.default || exp);
                                            if (targetObj) {
                                                if (targetObj.DefaultConfig) {
                                                    patchHlsClass(targetObj);
                                                }
                                                if (targetObj.prototype && targetObj.prototype.initHlsjs) {
                                                    patchProviderProto(targetObj.prototype);
                                                }
                                                if (targetObj.buffer) {
                                                    targetObj.buffer.fn = function(e) {
                                                        var v = 0;
                                                        var ve = (e && e.getVideoElement && e.getVideoElement()) || document.querySelector('video');
                                                        if (ve && ve.buffered && ve.buffered.length) {
                                                            var cur = ve.currentTime || 0;
                                                            for (var i = 0; i < ve.buffered.length; i++) {
                                                                if (ve.buffered.start(i) <= cur && ve.buffered.end(i) >= cur) {
                                                                    v = ve.buffered.end(i) - cur;
                                                                    break;
                                                                }
                                                            }
                                                        }
                                                        return v.toFixed(2) + 's';
                                                    };
                                                    targetObj.buffer.chart = function(e) {
                                                        var v = 0;
                                                        var ve = (e && e.getVideoElement && e.getVideoElement()) || document.querySelector('video');
                                                        if (ve && ve.buffered && ve.buffered.length) {
                                                            var cur = ve.currentTime || 0;
                                                            for (var i = 0; i < ve.buffered.length; i++) {
                                                                if (ve.buffered.start(i) <= cur && ve.buffered.end(i) >= cur) {
                                                                    v = ve.buffered.end(i) - cur;
                                                                    break;
                                                                }
                                                            }
                                                        }
                                                        return v;
                                                    };
                                                }
                                            }
                                        } catch (e) {}
                                    };
                                })(modId, modules[modId]);
                            }
                        } catch(e) {}
                    }
                };

                var hookChunkArray = function(globalObj, chunkName) {
                    var existing = Array.isArray(globalObj[chunkName]) ? globalObj[chunkName] : [];

                    var lockArrayPush = function(arr) {
                        if (!arr || arr._spPushLocked) return;
                        arr._spPushLocked = true;

                        for (var i = 0; i < arr.length; i++) {
                            try {
                                if (arr[i] && arr[i][1]) {
                                    patchChunkModules(arr[i][1]);
                                }
                            } catch(e) {}
                        }

                        var currentPush = (typeof arr.push === 'function') ? arr.push : Array.prototype.push;
                        var isPushing = false;
                        var wrappedPush = function(chunk) {
                            if (isPushing) {
                                return Array.prototype.push.apply(this, arguments);
                            }
                            isPushing = true;
                            try {
                                if (chunk && chunk[1]) {
                                    patchChunkModules(chunk[1]);
                                }
                                return currentPush.apply(this, arguments);
                            } finally {
                                isPushing = false;
                            }
                        };

                        try {
                            Object.defineProperty(arr, 'push', {
                                configurable: true,
                                enumerable: false,
                                get: function() { return wrappedPush; },
                                set: function(newPush) {
                                    if (typeof newPush === 'function' && newPush !== wrappedPush) {
                                        currentPush = newPush;
                                    }
                                }
                            });
                        } catch(e) {
                            arr.push = wrappedPush;
                        }
                    };

                    lockArrayPush(existing);

                    try {
                        Object.defineProperty(globalObj, chunkName, {
                            configurable: true,
                            enumerable: true,
                            get: function() { return existing; },
                            set: function(newArr) {
                                if (newArr && newArr !== existing) {
                                    existing = newArr;
                                    lockArrayPush(existing);
                                }
                            }
                        });
                    } catch(e) {}
                };

                // Hook both Rspack (JW 8.51) and Webpack (JW 8.49) chunk arrays
                hookChunkArray(window, 'rspackChunkjwplayer');
                hookChunkArray(window, 'rspackChunk_jwplayer_core');
                hookChunkArray(window, 'rspackChunkjwplayer_core');
                hookChunkArray(window, 'webpackChunkjwplayer');
                hookChunkArray(window, 'webpackChunk_jwplayer_core');
                hookChunkArray(window, 'webpackChunkjwplayer_core');
                if (typeof self !== 'undefined' && self !== window) {
                    hookChunkArray(self, 'rspackChunkjwplayer');
                    hookChunkArray(self, 'rspackChunk_jwplayer_core');
                    hookChunkArray(self, 'webpackChunkjwplayer');
                    hookChunkArray(self, 'webpackChunk_jwplayer_core');
                }
            } catch (globalErr) {}
        })();
        </script>
        <script src="<?php echo esc_url($player_base_url . 'googima.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'jwplayer.amp.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'jwplayer.controls.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'jwplayer.controls.tizen.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'jwplayer.core.controls.html5.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'jwplayer.core.controls.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'jwplayer.core.controls.polyfills.html5.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'jwplayer.core.controls.polyfills.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'jwplayer.core.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'jwplayer.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'jwplayer.stats.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'jwpsrv.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'polyfills.intersection-observer.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'polyfills.webvtt.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'provider.airplay.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'provider.cast.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'provider.hlsjs.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'provider.html5.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'provider.shaka.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'related.js'); ?>"></script>
        <script src="<?php echo esc_url($player_base_url . 'vttparser.js'); ?>"></script>
        <script type="text/javascript">jwplayer.key="<?php echo $jw8key; ?>";</script>
        <script type="text/javascript">
            var jw = <?php echo wp_json_encode($data) ?: '{}'; ?>;
        </script>
        <style type="text/css" media="all">
            html,body{padding:0;margin:0;height:100%}#player{width:100%!important;height:100%!important;overflow:hidden;background-color:#000;position:relative}.jw-text-track-cue {background-color: rgba(0,0,0,0.2) !important; color: rgb(255 255 255 / 80%) !important;; padding: 4px 10px !important; border-radius: 6px;} @media only screen and (min-width:768px) {.jw-captions{font-size:23px !important}} @media only screen and (max-width:767px) {.jw-captions{max-height:inherit !important;}}

            /* Glassmorphic Skip Intro/Credits Buttons */
            .sp-skip-container {
                position: absolute !important;
                bottom: 95px !important;
                left: 20px !important;
                z-index: 2147483647 !important;
                display: none;
                pointer-events: none;
            }
            .sp-skip-container.active {
                display: block;
                pointer-events: auto;
            }
            .sp-skip-btn {
                background: rgba(15, 15, 15, 0.6);
                color: #ffffff;
                border: 1px solid rgba(255, 255, 255, 0.25);
                padding: 10px 24px;
                font-family: 'Outfit', -apple-system, sans-serif;
                font-size: 13px;
                font-weight: 700;
                border-radius: 4px;
                cursor: pointer;
                backdrop-filter: blur(8px);
                -webkit-backdrop-filter: blur(8px);
                box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
                text-transform: uppercase;
                letter-spacing: 0.5px;
                transition: all 0.2s ease;
                display: inline-flex;
                align-items: center;
                gap: 8px;
            }
            .sp-skip-btn:hover {
                background: rgba(255, 255, 255, 0.15);
                border-color: rgba(255, 255, 255, 0.4);
                transform: scale(1.03);
            }

            /* Hide JW Player default ad text notice */
            .jw-ad-label, 
            .jw-ad-label-mobile,
            .jw-skip-helper,
            .jw-skip-text {
                display: none !important;
            }

            /* Force JW Player ad control bar and progress bar to be visible and match theme style */
            .jw-ad-controlbar {
                display: flex !important;
            }
            .jw-ad-controlbar .jw-progress,
            .jw-ad-progress,
            .jw-ad-progress .jw-progress,
            .jw-ad-controlbar .jw-slider-time .jw-progress {
                background-color: <?php echo $plyrcl; ?> !important;
            }
            .jw-ad-controlbar .jw-knob,
            .jw-ad-progress .jw-knob {
                background-color: <?php echo $plyrcl; ?> !important;
            }

            <?php if ($is_autoplay_enabled): ?>
            /* Netflix Style Next Episode Card */
            .next-episode-card {
                position: absolute;
                bottom: 120px;
                right: 40px;
                width: 320px;
                background: rgba(15, 15, 15, 0.3);
                backdrop-filter: blur(12px);
                -webkit-backdrop-filter: blur(12px);
                border: 1px solid rgba(255, 255, 255, 0.15);
                border-radius: 16px;
                padding: 20px;
                color: #fff;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
                z-index: 2147483647;
                opacity: 0;
                transform: translateY(20px);
                transition: all 0.5s cubic-bezier(0.25, 1, 0.5, 1);
                box-shadow: 0 12px 40px rgba(0, 0, 0, 0.7);
                pointer-events: none;
            }
            .next-episode-card.active {
                opacity: 1;
                transform: translateY(0);
                pointer-events: auto;
            }
            .next-card-body {
                display: flex;
                justify-content: space-between;
                align-items: center;
                width: 100%;
                margin-bottom: 15px;
            }
            .next-card-info {
                flex: 1;
                padding-right: 15px;
                overflow: hidden;
            }
            .next-card-timer-container {
                flex-shrink: 0;
                display: flex;
                align-items: center;
                justify-content: center;
            }
            .next-card-header {
                font-size: 11px;
                text-transform: uppercase;
                letter-spacing: 1.5px;
                color: rgba(255, 255, 255, 0.5);
                margin-bottom: 4px;
                font-weight: 700;
            }
            .next-card-title {
                font-size: 16px;
                font-weight: 700;
                color: #fff;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
                line-height: 1.3;
            }
            .next-card-actions {
                display: flex;
                gap: 10px;
                width: 100%;
            }
            .next-card-btn {
                flex: 1;
                padding: 10px 16px;
                font-size: 11px;
                font-weight: 700;
                border-radius: 20px;
                cursor: pointer;
                border: none;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                transition: all 0.2s ease;
            }
            .next-card-play {
                background: #ff5c00;
                color: #fff;
            }
            .next-card-play:hover {
                background: #e05100;
                transform: scale(1.02);
            }
            .next-card-cancel {
                background: rgba(255, 255, 255, 0.12);
                color: #fff;
            }
            .next-card-cancel:hover {
                background: rgba(255, 255, 255, 0.22);
            }
            
            /* Circular Countdown */
            .countdown-circle-wrapper {
                position: relative;
                width: 68px;
                height: 68px;
            }
            .countdown-circle-wrapper svg {
                display: block;
                width: 100%;
                height: 100%;
                transform: rotate(-90deg);
                transform-origin: 50% 50%;
            }
            .timer-number {
                position: absolute;
                inset: 0;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 26px;
                font-weight: 800;
                font-family: 'Outfit', -apple-system, sans-serif;
                color: #ff5c00;
            }
            @keyframes strokePlay {
                from { stroke-dashoffset: 0; }
                to { stroke-dashoffset: 175.93; }
            }
            @keyframes slideDownNum {
                0% { transform: translateY(-12px); opacity: 0; }
                100% { transform: translateY(0); opacity: 1; }
            }
            .timer-number.animate {
                animation: slideDownNum 0.25s cubic-bezier(0.25, 1, 0.5, 1) forwards;
            }

            /* Responsive Design for Mobile Devices (Centered Dialog Modal) */
            @media only screen and (max-width: 768px) {
                .next-episode-card {
                    top: 50%;
                    left: 50%;
                    bottom: auto;
                    right: auto;
                    transform: translate(-50%, -40%) scale(0.9);
                    width: 90%;
                    max-width: 320px;
                    padding: 16px;
                    border-radius: 16px;
                }
                .next-episode-card.active {
                    transform: translate(-50%, -50%) scale(1);
                }
                .next-card-body {
                    margin-bottom: 12px;
                }
                .next-card-title {
                    font-size: 14px;
                }
                .next-card-btn {
                    padding: 8px 12px;
                    font-size: 10px;
                }
                .countdown-circle-wrapper {
                    width: 56px;
                    height: 56px;
                }
                .timer-number {
                    font-size: 20px;
                }
            }
            <?php endif; ?>
        </style>
    </head>
    <body class="jwplayer">
        <div id="player"></div>
        <script type="text/javascript">
            const isSkipButtonsEnabled = <?php echo $enable_skip_buttons ? 'true' : 'false'; ?>;
            const isHoldSpeedEnabled = <?php echo $enable_hold_speed ? 'true' : 'false'; ?>;
            const isFullNamesEnabled = <?php echo $enable_full_names ? 'true' : 'false'; ?>;
            const isAdsSystemEnabled = <?php echo $enable_ads_system ? 'true' : 'false'; ?>;

            var isAutoplayForced = false;
            try {
                isAutoplayForced = new URLSearchParams(window.location.search).get('autoplay') === '1' || 
                                   (window.parent && window.parent.location.search.indexOf('autoplay=1') !== -1);
            } catch (e) {
                isAutoplayForced = new URLSearchParams(window.location.search).get('autoplay') === '1';
            }

            var isPlayingAd = false;
            
            const playerSetup = {
                title: (typeof jw !== 'undefined' && jw.title) ? jw.title : (new URLSearchParams(window.location.search).get('title') || ''),
                image: jw.image,
                mute: false,
                volume: 100,
                autostart: isAutoplayForced || jw.auto === 'true' || jw.auto === true,
                repeat: false,
                abouttext: jw.text,
                aboutlink: jw.link,
                cast: {},
                playbackRateControls: [0.75, 1, 1.25, 1.5, 2],
              	sharing: {
					sites: ["facebook","twitter","linkedin","pinterest","email"]
                }, 
              	intl: {
                    en: {
                      sharing: {
                        heading: "Share this awesome video"
                      			}
                    	}
                },
                skin: {
                    active: jw.color
                },
                sources: [{
                    file: jw.file,
                    type: (jw.type === 'mp4' || (jw.file && jw.file.indexOf('.mp4') !== -1 && jw.file.indexOf('.m3u8') === -1)) ? 'video/mp4' : 'hls'
                }],
				tracks: [{ 
    				file: jw.subsbn,
    				label: 'Bangla',
    				kind: 'captions'
    			},{ 
    				file: jw.subsen,
    				label: 'English',
    				kind: 'captions',
					"default": true
    			}],
                hlsjsConfig: {
                    maxBufferLength: <?php echo $player_buffer_time; ?>,
                    maxMaxBufferLength: <?php echo $player_buffer_time; ?>,
                    maxBufferSize: <?php echo $player_buffer_time * 1024 * 1024; ?>,
                    backBufferLength: 0,
                    frontBufferFlushThreshold: <?php echo $player_buffer_time; ?>
                },
                hlsjsdefault: {
                    maxBufferLength: <?php echo $player_buffer_time; ?>,
                    maxMaxBufferLength: <?php echo $player_buffer_time; ?>,
                    maxBufferSize: <?php echo $player_buffer_time * 1024 * 1024; ?>,
                    backBufferLength: 0,
                    frontBufferFlushThreshold: <?php echo $player_buffer_time; ?>
                }
            };

            if (jw.logo && jw.logo.indexOf('/') !== -1 && jw.logo.trim() !== '') {
                playerSetup.logo = {
                    file: jw.logo,
                    hide: true,
                    link: jw.link,
                    margin: '15',
                    position: jw.lposi
                };
            }

            const player = jwplayer('player').setup(playerSetup);

            // Rename tracks logic
            function getFullTrackName(label) {
                if (!label) return label;
                var cleanLabel = label.toLowerCase().trim();
                if (cleanLabel.includes('eng') || cleanLabel.startsWith('en')) return 'English';
                if (cleanLabel.includes('hin') || cleanLabel.startsWith('hi')) return 'Hindi';
                if (cleanLabel.includes('ben') || cleanLabel.includes('ban') || cleanLabel.includes('bng') || cleanLabel.startsWith('bn')) return 'Bangla';
                if (cleanLabel.includes('tam') || cleanLabel.startsWith('ta')) return 'Tamil';
                if (cleanLabel.includes('tel') || cleanLabel.startsWith('te')) return 'Telugu';
                if (cleanLabel.includes('mal') || cleanLabel.startsWith('ml')) return 'Malayalam';
                if (cleanLabel.includes('kan') || cleanLabel.startsWith('kn')) return 'Kannada';
                if (cleanLabel.includes('kor') || cleanLabel.startsWith('ko')) return 'Korean';
                if (cleanLabel.includes('spa') || cleanLabel.startsWith('es')) return 'Spanish';
                if (cleanLabel.includes('ara') || cleanLabel.startsWith('ar')) return 'Arabic';
                if (cleanLabel.includes('fre') || cleanLabel.includes('fra') || cleanLabel.startsWith('fr')) return 'French';
                if (cleanLabel.includes('ger') || cleanLabel.includes('deu') || cleanLabel.startsWith('de')) return 'German';
                if (cleanLabel.includes('ita') || cleanLabel.startsWith('it')) return 'Italian';
                if (cleanLabel.includes('jpn') || cleanLabel.includes('jap') || cleanLabel.startsWith('ja')) return 'Japanese';
                if (cleanLabel.includes('rus') || cleanLabel.startsWith('ru')) return 'Russian';
                if (cleanLabel.includes('ind') || cleanLabel.startsWith('id')) return 'Indonesian';
                if (cleanLabel.includes('tur') || cleanLabel.startsWith('tr')) return 'Turkish';
                if (cleanLabel.includes('por') || cleanLabel.startsWith('pt')) return 'Portuguese';
                if (cleanLabel.includes('chi') || cleanLabel.includes('zho') || cleanLabel.startsWith('zh')) return 'Chinese';
                if (cleanLabel.includes('fin') || cleanLabel.startsWith('fi')) return 'Finnish';
                if (cleanLabel.includes('fil') || cleanLabel.includes('tgl') || cleanLabel.startsWith('tl')) return 'Filipino';
                if (cleanLabel.includes('kaz') || cleanLabel.startsWith('kk')) return 'Kazakh';
                if (cleanLabel.includes('lav') || cleanLabel.startsWith('lv')) return 'Latvian';
                if (cleanLabel.includes('msa') || cleanLabel.includes('may') || cleanLabel.startsWith('ms')) return 'Malaysian';
                if (cleanLabel.includes('dut') || cleanLabel.includes('nld') || cleanLabel.startsWith('nl')) return 'Dutch';
                if (cleanLabel.includes('nor') || cleanLabel.startsWith('no')) return 'Norwegian';
                if (cleanLabel.includes('urd') || cleanLabel.startsWith('ur')) return 'Urdu';
                if (cleanLabel.includes('pol') || cleanLabel.startsWith('pl')) return 'Polish';
                if (cleanLabel.includes('pan') || cleanLabel.startsWith('pa')) return 'Punjabi';
                if (cleanLabel.includes('swe') || cleanLabel.startsWith('sv')) return 'Swedish';
                if (cleanLabel.includes('tha') || cleanLabel.startsWith('th')) return 'Thai';
                if (cleanLabel.includes('ukr') || cleanLabel.startsWith('uk')) return 'Ukrainian';
                if (cleanLabel.includes('vie') || cleanLabel.startsWith('vi')) return 'Vietnamese';
                if (cleanLabel.includes('dan') || cleanLabel.startsWith('da')) return 'Danish';
                if (cleanLabel.includes('ice') || cleanLabel.includes('isl') || cleanLabel.startsWith('is')) return 'Icelandic';
                if (cleanLabel.includes('gle') || cleanLabel.startsWith('ga')) return 'Irish';
                return label;
            }

            var trackObserver;
            var trackPlayerContainer;
            var isRenamingTracks = false;

            function renameTracks() {
                if (!isFullNamesEnabled) return;
                if (typeof player.getAudioTracks === 'function') {
                    var audioTracks = player.getAudioTracks();
                    if (audioTracks && audioTracks.length) {
                        audioTracks.forEach(function(track) {
                            if (track.label) track.label = getFullTrackName(track.label);
                        });
                    }
                }
                if (typeof player.getCaptionsList === 'function') {
                    var captions = player.getCaptionsList();
                    if (captions && captions.length) {
                        captions.forEach(function(track) {
                            if (track.label) track.label = getFullTrackName(track.label);
                        });
                    }
                }
            }

            function renameTracksInDOM() {
                if (!isFullNamesEnabled) return;
                if (isRenamingTracks) return; // Prevent recursive loops in WebKit/Safari
                
                isRenamingTracks = true;

                var container = player.getContainer ? player.getContainer() : document.getElementById('player');
                if (container) {
                    var selectors = [
                        '.jw-settings-content-item',
                        '.jw-settings-menu button',
                        '.jw-settings-menu span',
                        '.jw-submenu button',
                        '.jw-submenu span',
                        '.jw-menu-option',
                        '.jw-option'
                    ];
                    var items = container.querySelectorAll(selectors.join(','));
                    items.forEach(function(item) {
                        var text = item.textContent || item.innerText;
                        if (text) {
                            var trimmedText = text.trim();
                            var fullName = getFullTrackName(trimmedText);
                            if (fullName !== trimmedText) {
                                if (item.childNodes.length === 1 && item.childNodes[0].nodeType === Node.TEXT_NODE) {
                                    item.textContent = fullName;
                                } else {
                                    for (var i = 0; i < item.childNodes.length; i++) {
                                        var node = item.childNodes[i];
                                        if (node.nodeType === Node.TEXT_NODE) {
                                            var val = node.nodeValue.trim();
                                            var fName = getFullTrackName(val);
                                            if (fName !== val) {
                                                node.nodeValue = node.nodeValue.replace(val, fName);
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    });
                }

                // Reset the guard flag in the next macro-task to let Safari process all DOM updates first
                setTimeout(function() {
                    isRenamingTracks = false;
                }, 0);
            }

            function applyRuntimeBufferConfig() {
                try {
                    const targetTime = <?php echo $player_buffer_time; ?>;
                    const targetMax = <?php echo $player_buffer_time; ?>;
                    const targetSize = <?php echo $player_buffer_time * 1024 * 1024; ?>;

                    const lockConfig = function(cfg) {
                        if (!cfg) return;
                        try {
                            Object.defineProperty(cfg, 'maxBufferLength', {
                                configurable: true,
                                enumerable: true,
                                get: function() { return targetTime; },
                                set: function() {}
                            });
                            Object.defineProperty(cfg, 'maxMaxBufferLength', {
                                configurable: true,
                                enumerable: true,
                                get: function() { return targetMax; },
                                set: function() {}
                            });
                            Object.defineProperty(cfg, 'maxBufferSize', {
                                configurable: true,
                                enumerable: true,
                                get: function() { return targetSize; },
                                set: function() {}
                            });
                        } catch(e) {
                            cfg.maxBufferLength = targetTime;
                            cfg.maxMaxBufferLength = targetMax;
                            cfg.maxBufferSize = targetSize;
                        }
                        cfg.backBufferLength = 0;
                        cfg.frontBufferFlushThreshold = targetMax;
                    };

                    const applyToHls = function(hlsObj) {
                        if (!hlsObj) return;

                        // 1. Lock Hls config
                        if (hlsObj.config) {
                            lockConfig(hlsObj.config);
                        }

                        // 2. Lock streamController and override methods that halt buffering
                        if (hlsObj.streamController) {
                            const sc = hlsObj.streamController;
                            if (sc.config) {
                                lockConfig(sc.config);
                            }
                            // Force getMaxBufferLength to return target buffer time (e.g. 150s)
                            sc.getMaxBufferLength = function() {
                                return targetTime;
                            };
                            // Prevent Hls.js reduceMaxBufferLength from halving the buffer ceiling
                            sc.reduceMaxBufferLength = function() {
                                return false;
                            };
                            try {
                                Object.defineProperty(sc, 'maxBufferLength', {
                                    configurable: true,
                                    enumerable: true,
                                    get: function() { return targetTime; },
                                    set: function() {}
                                });
                            } catch(e) {}
                        }

                        // 3. Lock audioStreamController if present
                        if (hlsObj.audioStreamController) {
                            const asc = hlsObj.audioStreamController;
                            if (asc.config) {
                                lockConfig(asc.config);
                            }
                            if (typeof asc.getMaxBufferLength === 'function') {
                                asc.getMaxBufferLength = function() { return targetTime; };
                            }
                            if (typeof asc.reduceMaxBufferLength === 'function') {
                                asc.reduceMaxBufferLength = function() { return false; };
                            }
                        }
                    };

                    // 0. Check window.Hls DefaultConfig if present
                    if (typeof window.Hls !== 'undefined' && window.Hls.DefaultConfig) {
                        window.Hls.DefaultConfig.maxBufferLength = targetTime;
                        window.Hls.DefaultConfig.maxMaxBufferLength = targetMax;
                        window.Hls.DefaultConfig.maxBufferSize = targetSize;
                        window.Hls.DefaultConfig.frontBufferFlushThreshold = targetMax;
                        if (window.Hls.DefaultConfig.streamController && window.Hls.DefaultConfig.streamController.prototype) {
                            window.Hls.DefaultConfig.streamController.prototype.getMaxBufferLength = function() { return targetTime; };
                            window.Hls.DefaultConfig.streamController.prototype.reduceMaxBufferLength = function() { return false; };
                        }
                    }

                    // 1. Discover Provider from all player internal structures
                    let provider = null;
                    if (player) {
                        if (player._model) {
                            if (typeof player._model.getVideo === 'function') {
                                provider = player._model.getVideo();
                            }
                            if (!provider && player._model._provider) {
                                provider = player._model._provider;
                            }
                        }
                        if (!provider && player._controller && player._controller._model) {
                            if (typeof player._controller._model.getVideo === 'function') {
                                provider = player._controller._model.getVideo();
                            }
                        }
                        if (!provider && typeof player.getVideo === 'function') {
                            provider = player.getVideo();
                        }
                        if (!provider && typeof player.getProvider === 'function') {
                            var p = player.getProvider();
                            if (p && typeof p === 'object') provider = p;
                        }
                    }

                    if (provider) {
                        if (provider.hls) applyToHls(provider.hls);
                        if (provider.hlsjs) applyToHls(provider.hlsjs);
                        if (provider._hls) applyToHls(provider._hls);
                        if (provider._hlsjs) applyToHls(provider._hlsjs);
                        if (provider.controller && provider.controller.hls) applyToHls(provider.controller.hls);

                        // Intercept maxBufferLength setter on provider instance so JW Player cannot reset it to 25
                        if (!provider._bufferLocked) {
                            provider._bufferLocked = true;
                            try {
                                Object.defineProperty(provider, 'maxBufferLength', {
                                    configurable: true,
                                    enumerable: true,
                                    get: function() { return targetTime; },
                                    set: function(val) {
                                        if (this.hlsjs) {
                                            applyToHls(this.hlsjs);
                                        }
                                    }
                                });
                            } catch(e) {}
                        }
                    }
                } catch(e) {}
            }

            player.on('ready', function() {
                renameTracks();
                applyRuntimeBufferConfig();
            });
            player.on('provider', applyRuntimeBufferConfig);
            player.on('play', applyRuntimeBufferConfig);
            player.on('buffer', applyRuntimeBufferConfig);
            player.on('firstFrame', applyRuntimeBufferConfig);
            player.on('timeupdate', applyRuntimeBufferConfig);
            function updateStatsBufferHealthOverlay() {
                try {
                    var bufLen = 0;
                    var container = player.getContainer ? player.getContainer() : document.getElementById('player');
                    var mediaEl = container ? container.querySelector('video') : document.querySelector('video');
                    if (mediaEl && mediaEl.buffered && mediaEl.buffered.length) {
                        var cur = mediaEl.currentTime || 0;
                        for (var i = 0; i < mediaEl.buffered.length; i++) {
                            if (mediaEl.buffered.start(i) <= cur && mediaEl.buffered.end(i) >= cur) {
                                bufLen = mediaEl.buffered.end(i) - cur;
                                break;
                            }
                        }
                    }

                    if (container) {
                        var statsItems = container.querySelectorAll('.jw-stats-panel-content-container, .jw-stats-item, .jw-stats-row, .buffer');
                        statsItems.forEach(function(row) {
                            if (row.textContent && (row.textContent.indexOf('Buffer Health') !== -1 || row.classList.contains('buffer'))) {
                                var valEl = row.querySelector('span:last-child, .jw-stats-value, td:last-child');
                                if (valEl && valEl !== row.querySelector('span:first-child')) {
                                    valEl.textContent = bufLen.toFixed(2) + 's';
                                }
                            }
                        });
                    }
                } catch(e) {}
            }

            setInterval(applyRuntimeBufferConfig, 500);
            setInterval(updateStatsBufferHealthOverlay, 250);

            // Observe DOM mutations to rename items instantly when loaded dynamically
            try {
                trackPlayerContainer = player.getContainer ? player.getContainer() : document.getElementById('player');
                if (trackPlayerContainer) {
                    trackObserver = new MutationObserver(function(mutations) {
                        renameTracksInDOM();
                    });
                    trackObserver.observe(trackPlayerContainer, {
                        childList: true,
                        subtree: true
                    });
                }
            } catch (e) {
                console.error('MutationObserver failed:', e);
            }

            // Fallback interval to ensure it captures any late-rendering menu updates
            setInterval(renameTracksInDOM, 250);





            // Skip Markers Setup (Manual & Automatic)
            const manualIntroStart = jw.intro_start;
            const manualIntroEnd = jw.intro_end;
            const manualOutroStart = jw.outro_start;
            const manualOutroEnd = jw.outro_end;

            var autoIntroStart = null;
            var autoIntroEnd = null;
            var autoOutroStart = null;
            var autoOutroEnd = null;

            function getIntroStart() { return autoIntroStart !== null ? autoIntroStart : manualIntroStart; }
            function getIntroEnd() { return autoIntroEnd !== null ? autoIntroEnd : manualIntroEnd; }
            function getOutroStart() { return autoOutroStart !== null ? autoOutroStart : manualOutroStart; }
            function getOutroEnd() { return autoOutroEnd !== null ? autoOutroEnd : manualOutroEnd; }

            // Parse embedded chapters for automatic detection
            player.on('chapters', function(event) {
                if (event && event.chapters) {
                    event.chapters.forEach(function(ch) {
                        const title = ch.title.toLowerCase();
                        if (title.indexOf('intro') !== -1 || title.indexOf('opening') !== -1 || title.indexOf('theme') !== -1) {
                            autoIntroStart = ch.startTime;
                            autoIntroEnd = ch.endTime;
                        }
                        if (title.indexOf('credits') !== -1 || title.indexOf('ending') !== -1 || title.indexOf('outro') !== -1 || title.indexOf('epilogue') !== -1) {
                            autoOutroStart = ch.startTime;
                            autoOutroEnd = ch.endTime;
                        }
                    });
                    drawTimelineMarkers();
                }
            });

            // Draw white point markers on the progress bar in Vanilla JS
            function drawTimelineMarkers() {
                const existingMarkers = document.querySelectorAll('.jw-custom-marker');
                existingMarkers.forEach(m => m.remove());
                
                const duration = player.getDuration();
                if (!duration || duration <= 0) return;

                const timeSlider = document.querySelector('.jw-slider-time');
                if (!timeSlider) return;
                
                const outroStart = getOutroStart();
                if (outroStart !== null && outroStart > 0 && outroStart < duration) {
                    const percent = (outroStart / duration) * 100;
                    const marker = document.createElement('div');
                    marker.className = 'jw-custom-marker jw-outro-marker';
                    marker.style.cssText = 'position:absolute; left:' + percent + '%; top:50%; width:6px; height:6px; background:#ffffff; border-radius:50%; transform:translate(-50%, -50%); z-index:10; pointer-events:none; box-shadow:0 0 4px rgba(0,0,0,0.6);';
                    timeSlider.appendChild(marker);
                }
                
                var introStart = getIntroStart();
                if (introStart === null || introStart === undefined || introStart === '') {
                    introStart = 0;
                }
                const introEnd = getIntroEnd();
                if (introEnd !== null && introEnd !== undefined && introEnd > 0 && introStart < introEnd) {
                    const percent = (introStart / duration) * 100;
                    const marker = document.createElement('div');
                    marker.className = 'jw-custom-marker jw-intro-marker';
                    marker.style.cssText = 'position:absolute; left:' + percent + '%; top:50%; width:6px; height:6px; background:#ffffff; border-radius:50%; transform:translate(-50%, -50%); z-index:10; pointer-events:none; box-shadow:0 0 4px rgba(0,0,0,0.6);';
                    timeSlider.appendChild(marker);
                }
            }



            player.on('ready', function() {
                const playerContainer = document.getElementById('player');
                if (playerContainer) {
                    const oldIntro = document.getElementById('sp-skip-intro-wrapper');
                    if (oldIntro) oldIntro.remove();
                    const oldOutro = document.getElementById('sp-skip-outro-wrapper');
                    if (oldOutro) oldOutro.remove();

                    const introWrapper = document.createElement('div');
                    introWrapper.id = 'sp-skip-intro-wrapper';
                    introWrapper.className = 'sp-skip-container';
                    introWrapper.style.cssText = 'position:absolute !important; bottom:100px !important; left:20px !important; z-index:2147483647 !important;';
                    introWrapper.innerHTML = '<button id="sp-skip-intro-btn" class="sp-skip-btn">Skip Intro ➔</button>';
                    playerContainer.appendChild(introWrapper);

                    const outroWrapper = document.createElement('div');
                    outroWrapper.id = 'sp-skip-outro-wrapper';
                    outroWrapper.className = 'sp-skip-container';
                    outroWrapper.style.cssText = 'position:absolute !important; bottom:100px !important; left:20px !important; z-index:2147483647 !important;';
                    outroWrapper.innerHTML = '<button id="sp-skip-outro-btn" class="sp-skip-btn">Skip Credits ➔</button>';
                    playerContainer.appendChild(outroWrapper);

                    // Attach click handlers directly in Vanilla JS
                    document.getElementById('sp-skip-intro-btn').addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        const end = getIntroEnd();
                        if (end !== null && end > 0) {
                            player.seek(end);
                        }
                        introWrapper.classList.remove('active');
                    });

                    document.getElementById('sp-skip-outro-btn').addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        const end = getOutroEnd();
                        if (end !== null && end > 0) {
                            player.seek(end);
                        } else {
                            player.seek(player.getDuration() - 1);
                        }
                        outroWrapper.classList.remove('active');
                    });
                }
                setTimeout(drawTimelineMarkers, 1200);

                // Add Forward/Rewind 10s Buttons from user's file if enabled
                if (isSkipButtonsEnabled) {
                    // Hide JW Player's default rewind button
                    const style = document.createElement('style');
                    style.innerHTML = `.jw-icon-rewind { display: none !important; }`;
                    document.head.appendChild(style);

                    // Forward 10s SVG (minified and encoded)
                    const forwardSVG = `
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 240 240"><path fill="#ffffff" d="M192.62,131.08a21.11,21.11,0,0,0-17.38-10.6,21.13,21.13,0,0,0-17.38,10.6,45.45,45.45,0,0,0,0,46.3A21.17,21.17,0,0,0,175.24,188a21.16,21.16,0,0,0,17.38-10.6A45.45,45.45,0,0,0,192.62,131.08Zm-17.38,47.2c-7.66,0-14.14-11-14.14-24.1s6.48-24.1,14.14-24.1,14.14,11,14.14,24.1S183,178.28,175.24,178.28ZM132.62,188V137l-4.71,4.8-6.68-6.8L134,122a4.65,4.65,0,0,1,6.67,0,4.85,4.85,0,0,1,1.39,3.41v62.7ZM25.82,57.78v125.3a4.87,4.87,0,0,0,4.81,4.8H93.44v-19.3H45.15V72.18H161.07v19.3c0,5.3,3.61,7.2,8,4.3L211,67.88a6,6,0,0,0,2.71-8,5.86,5.86,0,0,0-2.71-2.7l-41.88-27.9c-4.4-2.9-8-1-8,4.3v19.3H30.73A5,5,0,0,0,25.82,57.78Z"/></svg>
                    `.trim();

                    const rewindSVG = `
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 240 240"><path fill="#ffffff" d="M113.2,131.078a21.589,21.589,0,0,0-17.7-10.6,21.589,21.589,0,0,0-17.7,10.6,44.769,44.769,0,0,0,0,46.3,21.589,21.589,0,0,0,17.7,10.6,21.589,21.589,0,0,0,17.7-10.6,44.769,44.769,0,0,0,0-46.3Zm-17.7,47.2c-7.8,0-14.4-11-14.4-24.1s6.6-24.1,14.4-24.1,14.4,11,14.4,24.1S103.4,178.278,95.5,178.278Zm-43.4,9.7v-51l-4.8,4.8-6.8-6.8,13-13a4.8,4.8,0,0,1,8.2,3.4v62.7l-9.6-.1Zm162-130.2v125.3a4.867,4.867,0,0,1-4.8,4.8H146.6v-19.3h48.2v-96.4H79.1v19.3c0,5.3-3.6,7.2-8,4.3l-41.8-27.9a6.013,6.013,0,0,1-2.7-8,5.887,5.887,0,0,1,2.7-2.7l41.8-27.9c4.4-2.9,8-1,8,4.3v19.3H209.2A4.974,4.974,0,0,1,214.1,57.778Z"/></svg>
                    `.trim();

                    // Add Forward 10s
                    player.addButton(
                        'data:image/svg+xml;base64,' + btoa(forwardSVG),
                        'Forward 10s',
                        function () {
                            const current = player.getPosition();
                            const duration = player.getDuration();
                            player.seek(Math.min(current + 10, duration - 1));
                        },
                        'jw-forward10'
                    );

                    // Add Rewind 10s
                    player.addButton(
                        'data:image/svg+xml;base64,' + btoa(rewindSVG),
                        'Rewind 10s',
                        function () {
                            const current = player.getPosition();
                            player.seek(Math.max(current - 10, 0));
                        },
                        'jw-rewind10'
                    );

                    // Insert next to play button
                    setTimeout(() => {
                        const playBtn = document.querySelector('.jw-icon-playback');
                        const rewindBtn = document.querySelector('.jw-icon-jw-rewind10');
                        const forwardBtn = document.querySelector('.jw-icon-jw-forward10');

                        if (playBtn && rewindBtn && forwardBtn) {
                            playBtn.insertAdjacentElement('beforebegin', rewindBtn); // Place rewind before play
                            playBtn.insertAdjacentElement('afterend', forwardBtn);   // Place forward after play
                        }
                    }, 500);
                }
            });

            player.on('meta', drawTimelineMarkers);
            player.on('resize', drawTimelineMarkers);
            player.on('play', function() {
                drawTimelineMarkers();
            });
            player.on('firstFrame', function() {
                drawTimelineMarkers();
            });

            // 2x Playback Speed Hold from user's file if enabled
            if (isHoldSpeedEnabled) {
                let userSpeed = player.getPlaybackRate();
                let holding = false;
                let holdTimer = null;
                
                player.on('ready', function() {
                    const videoContainer = player.getContainer();
                    if (!videoContainer) return;
                    
                    player.on('playbackRateChanged', function (e) {
                        if (!holding) {
                            userSpeed = e.playbackRate;
                        }
                    });

                    function isInsideControls(event) {
                        return event.target.closest('.jw-controlbar') !== null || 
                               event.target.closest('.jw-settings-menu') !== null;
                    }

                    function activateHoldSpeed() {
                        holding = true;
                        player.setPlaybackRate(2);
                        showSpeedIndicator(true); // Show while holding
                    }

                    function startHoldSpeed(event) {
                        if (isInsideControls(event)) return;
                        if (player.getState() === 'playing') {
                            clearTimeout(holdTimer);
                            holdTimer = setTimeout(activateHoldSpeed, 1000); // 1 second delay
                        }
                    }

                    function endHoldSpeed() {
                        clearTimeout(holdTimer);
                        if (holding) {
                            holding = false;
                            player.setPlaybackRate(userSpeed);
                            showSpeedIndicator(false, userSpeed + 'x');
                        }
                    }

                    // Desktop
                    videoContainer.addEventListener('mousedown', startHoldSpeed);
                    videoContainer.addEventListener('mouseup', endHoldSpeed);
                    videoContainer.addEventListener('mouseleave', endHoldSpeed); // Cancel if mouse leaves

                    // Mobile
                    videoContainer.addEventListener('touchstart', startHoldSpeed, { passive: true });
                    videoContainer.addEventListener('touchend', endHoldSpeed, { passive: true });
                    videoContainer.addEventListener('touchcancel', endHoldSpeed, { passive: true });
                });

                // Speed display
                function showSpeedIndicator(persist = false, text = '2x') {
                    const videoContainer = player.getContainer();
                    if (!videoContainer) return;
                    
                    let indicator = document.querySelector('.speed-indicator');
                    if (!indicator) {
                        indicator = document.createElement('div');
                        indicator.className = 'speed-indicator';
                        Object.assign(indicator.style, {
                            position: 'absolute',
                            top: '10%',
                            left: '50%',
                            transform: 'translateX(-50%)',
                            display: 'flex',
                            alignItems: 'center',
                            gap: '8px',
                            backgroundColor: 'rgba(0, 0, 0, 0.5)',
                            color: '#fff',
                            padding: '8px 14px',
                            fontSize: '18px',
                            fontWeight: 'bold',
                            borderRadius: '6px',
                            pointerEvents: 'none',
                            zIndex: 9999
                        });

                        const arrow = document.createElement('div');
                        arrow.className = 'arrow-icon';
                        Object.assign(arrow.style, {
                            width: '0',
                            height: '0',
                            borderTop: '8px solid transparent',
                            borderBottom: '8px solid transparent',
                            borderLeft: '12px solid white'
                        });

                        const speedText = document.createElement('div');
                        speedText.className = 'speed-text';

                        indicator.appendChild(speedText);
                        indicator.appendChild(arrow);

                        videoContainer.appendChild(indicator);
                    }

                    indicator.querySelector('.speed-text').textContent = text;
                    indicator.style.display = 'flex';

                    if (!persist) {
                        clearTimeout(indicator.timer);
                        indicator.timer = setTimeout(() => {
                            indicator.style.display = 'none';
                        }, 800);
                    }
                }
            }

            // Ads System configuration
            window.sunplexAdsConfig = { enabled: false, pre: [], post: [] };
            window.sunplexPreRollDone = false;
            window.sunplexPostRollDone = false;

            function getRandomAd(list) {
                if (!list || !list.length) return '';
                return list[Math.floor(Math.random() * list.length)];
            }

            function safePlay(p) {
                if (!p) return;
                try {
                    var promise = p.play();
                    if (promise !== undefined && typeof promise.catch === 'function') {
                        promise.catch(function (err) {
                            if (err && err.name !== 'AbortError') {
                                console.warn('safePlay: Playback promise failed', err);
                            }
                        });
                    }
                } catch (e) {
                    console.warn('safePlay: Exception caught', e);
                }
            }

            if (isAdsSystemEnabled) {
                player.on('ready', function () {
                    fetch(window.location.origin + '<?php echo esc_js(wp_parse_url(home_url(), PHP_URL_PATH) ?: ""); ?>' + '/wp-json/sunplex/v1/ads')
                    .then(res => res.json())
                    .then(ads => {
                        if (!ads || !ads.enabled) return;
                        window.sunplexAdsConfig = ads;

                        /* PRE-ROLL TRIGGER */
                        if (ads.pre && ads.pre.length) {
                            function playPreRollAd() {
                                if (window.sunplexPreRollDone || isPlayingAd) return;
                                isPlayingAd = true;

                                var ad = getRandomAd(ads.pre);
                                player.pause();

                                setTimeout(function () {
                                    player.load([{ 
                                        file: ad, 
                                        type: (ad.indexOf('.m3u8') !== -1 || ad.indexOf('m3u8') !== -1) ? 'hls' : 'video/mp4' 
                                    }]);
                                    safePlay(player);
                                }, 300);
                            }

                            const currentState = player.getState();
                            if (currentState === 'playing' || currentState === 'buffering' || currentState === 'loading') {
                                playPreRollAd();
                            } else {
                                player.once('play', playPreRollAd);
                            }
                        }
                    })
                    .catch(function (err) {
                        console.warn('Sunplex Ads: failed to load config', err);
                    });
                });
            }

            const isAutoplayEnabled = <?php echo $is_autoplay_enabled ? 'true' : 'false'; ?>;
            // Listen for playback time updates to trigger remaining countdown
            var countdownTriggered = false;
            var countdownCancelled = false;
            var countdownInterval = null;
            const countdownDuration = <?php echo ($countdown_duration > 0) ? $countdown_duration : 10; ?>;
            var secondsLeft = countdownDuration;
            var isPaused = false;
            var currentNextUrl = '';

            var introButtonShown = false;
            var outroButtonShown = false;

            player.on('time', (event) => {
                if (isPlayingAd) return; // Do not trigger countdown during ad video
                
                var duration = event.duration;
                var position = event.position;
                var remaining = duration - position;

                // 1. Skip Intro Button Visibility Logic
                var introStart = getIntroStart();
                if (introStart === null || introStart === undefined || introStart === '') {
                    introStart = 0;
                }
                const introEnd = getIntroEnd();
                if (introEnd !== null && introEnd !== undefined && introEnd > 0 && introStart < introEnd) {
                    const introWrap = document.getElementById('sp-skip-intro-wrapper');
                    if (position >= introStart && position < introEnd) {
                        if (!introButtonShown) {
                            if (introWrap) introWrap.classList.add('active');
                            introButtonShown = true;
                        }
                    } else {
                        if (introButtonShown) {
                            if (introWrap) introWrap.classList.remove('active');
                            introButtonShown = false;
                        }
                    }
                }

                // 2. Skip Credits / Outro Button Visibility Logic
                const outroStart = getOutroStart();
                const outroEnd = getOutroEnd();
                if (outroStart !== null && outroStart > 0 && outroStart < duration) {
                    const outroWrap = document.getElementById('sp-skip-outro-wrapper');
                    if (position >= outroStart && (outroEnd === null || position < outroEnd)) {
                        if (!outroButtonShown) {
                            if (outroWrap) outroWrap.classList.add('active');
                            outroButtonShown = true;
                        }
                    } else {
                        if (outroButtonShown) {
                            if (outroWrap) outroWrap.classList.remove('active');
                            outroButtonShown = false;
                        }
                    }
                }

                // 3. Autoplay Countdown Card
                if (isAutoplayEnabled && duration > (countdownDuration + 5) && remaining <= countdownDuration && !countdownTriggered && !countdownCancelled) {
                    countdownTriggered = true;
                    showNextEpisodeCard(countdownDuration);
                }
            });

            function showNextEpisodeCard(initialRemaining) {
                const urlParams = new URLSearchParams(window.location.search);
                const nextUrl = urlParams.get('next_url');
                const nextTitle = urlParams.get('next_title') || 'Next Episode';

                if (!nextUrl || countdownCancelled) return;
                currentNextUrl = nextUrl;

                let card = document.querySelector('.next-episode-card');
                if (!card) {
                    card = document.createElement('div');
                    card.className = 'next-episode-card';
                    card.innerHTML = `
                        <div class="next-card-body">
                            <div class="next-card-info">
                                <div class="next-card-header">Next Episode in</div>
                                <div class="next-card-title">${decodeURIComponent(nextTitle)}</div>
                            </div>
                            <div class="next-card-timer-container">
                                <div class="countdown-circle-wrapper">
                                     <svg width="68" height="68" viewBox="0 0 68 68">
                                         <circle class="countdown-circle-bg" cx="34" cy="34" r="28" fill="none" stroke="rgba(255, 255, 255, 0.15)" stroke-width="4" />
                                         <circle class="countdown-circle-progress" cx="34" cy="34" r="28" fill="none" stroke="#ff5c00" stroke-width="4" stroke-dasharray="175.93" stroke-dashoffset="0" stroke-linecap="round" />
                                     </svg>
                                     <div class="timer-number animate">${countdownDuration}</div>
                                 </div>
                            </div>
                        </div>
                        <div class="next-card-actions">
                            <button class="next-card-btn next-card-cancel">Cancel</button>
                            <button class="next-card-btn next-card-play">Play Now</button>
                        </div>
                    `;
                    
                    const playerContainer = document.getElementById('player');
                    if (playerContainer) {
                        playerContainer.appendChild(card);
                    }
                }

                setTimeout(() => card.classList.add('active'), 50);

                const timerEl = card.querySelector('.timer-number');
                const progressCircle = card.querySelector('.countdown-circle-progress');

                if (progressCircle) {
                    progressCircle.style.animation = `strokePlay ${countdownDuration}s linear forwards`;
                    progressCircle.style.animationPlayState = isPaused ? 'paused' : 'running';
                }

                function updateTimerText(left) {
                    if (timerEl) {
                        timerEl.textContent = left;
                        timerEl.classList.remove('animate');
                        void timerEl.offsetWidth; // trigger reflow
                        timerEl.classList.add('animate');
                    }
                }

                secondsLeft = countdownDuration;
                updateTimerText(secondsLeft);

                // Cancel button listener
                card.querySelector('.next-card-cancel').addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    card.classList.remove('active');
                    clearInterval(countdownInterval);
                    countdownCancelled = true;
                    countdownTriggered = true; 
                });

                // Play Now button listener
                card.querySelector('.next-card-play').addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    clearInterval(countdownInterval);
                    redirectToNext(nextUrl);
                });

                startCountdownTimer(nextUrl, updateTimerText);
            }

            function startCountdownTimer(nextUrl, updateTimerText) {
                if (countdownInterval) clearInterval(countdownInterval);
                
                countdownInterval = setInterval(() => {
                    if (isPaused) return;

                    secondsLeft--;
                    if (secondsLeft >= 0) {
                        updateTimerText(secondsLeft);
                    }
                    if (secondsLeft <= 0) {
                        clearInterval(countdownInterval);
                        redirectToNext(nextUrl);
                    }
                }, 1000);
            }

            function redirectToNext(nextUrl) {
                if (document.exitFullscreen) {
                    document.exitFullscreen().catch(function() {});
                } else if (document.webkitExitFullscreen) {
                    document.webkitExitFullscreen();
                } else if (document.mozCancelFullScreen) {
                    document.mozCancelFullScreen();
                } else if (document.msExitFullscreen) {
                    document.msExitFullscreen();
                }
                const decodedUrl = decodeURIComponent(nextUrl);
                const separator = decodedUrl.indexOf('?') !== -1 ? '&' : '?';
                window.parent.location.href = decodedUrl + separator + 'autoplay=1';
            }

            player.on('pause', () => {
                isPaused = true;
                if (isAutoplayEnabled) {
                    const progressCircle = document.querySelector('.countdown-circle-progress');
                    if (progressCircle) {
                        progressCircle.style.animationPlayState = 'paused';
                    }
                }
            });

            player.on('play', () => {
                isPaused = false;
                if (isAutoplayEnabled) {
                    const progressCircle = document.querySelector('.countdown-circle-progress');
                    if (progressCircle) {
                        progressCircle.style.animationPlayState = 'running';
                    }
                }
            });

            player.on('complete', () => {
                if (isPlayingAd) {
                    isPlayingAd = false;
                    if (!window.sunplexPreRollDone) {
                        window.sunplexPreRollDone = true;
                        player.load([{
                            file: jw.file,
                            type: (jw.file.indexOf('.m3u8') !== -1 || jw.file.indexOf('m3u8') !== -1) ? 'hls' : 'video/mp4',
                            image: jw.image,
                            tracks: [{ 
                                file: jw.subsbn,
                                label: 'Bangla',
                                kind: 'captions'
                            },{ 
                                file: jw.subsen,
                                label: 'English',
                                kind: 'captions',
                                "default": true
                            }]
                        }]);
                        safePlay(player);
                    } else {
                        triggerPostAdComplete();
                    }
                } else {
                    // Check for Post-roll Ads
                    if (isAdsSystemEnabled && window.sunplexAdsConfig && window.sunplexAdsConfig.post && window.sunplexAdsConfig.post.length && !window.sunplexPostRollDone) {
                        window.sunplexPostRollDone = true;
                        isPlayingAd = true;
                        var ad = getRandomAd(window.sunplexAdsConfig.post);
                        player.load([{ 
                            file: ad, 
                            type: (ad.indexOf('.m3u8') !== -1 || ad.indexOf('m3u8') !== -1) ? 'hls' : 'video/mp4' 
                        }]);
                        safePlay(player);
                    } else {
                        triggerPostAdComplete();
                    }
                }
            });

            function triggerPostAdComplete() {
                if (isAutoplayEnabled && !countdownCancelled) {
                    const urlParams = new URLSearchParams(window.location.search);
                    const nextUrl = urlParams.get('next_url');
                    const card = document.querySelector('.next-episode-card');
                    
                    if (nextUrl) {
                        // If card is already showing and counting down, let the countdown finish smoothly - DO NOT instantly redirect!
                        if (card && card.classList.contains('active')) {
                            if (typeof player.pause === 'function') {
                                player.pause();
                            }
                            return;
                        }

                        // If countdown was never triggered, trigger it now with full duration
                        if (!countdownTriggered) {
                            countdownTriggered = true;
                            if (typeof player.pause === 'function') {
                                player.pause();
                            }
                            showNextEpisodeCard(countdownDuration);
                        }
                    }
                }
            }
        </script>
    </body>
</html>
