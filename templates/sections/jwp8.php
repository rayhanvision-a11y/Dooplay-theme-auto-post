<?php
$is_autoplay_enabled = (get_option('sunplex_module_autoplay_countdown', 'yes') === 'yes') && (get_option('sunplex_autoplay_countdown', 'yes') === 'yes');
$countdown_duration = intval(get_option('sunplex_autoplay_duration_seconds', 10));

// Fetch advertising options from Sunplex Ads System
$is_ads_enabled = (get_option('sunplex_ads_enabled', 0) == 1);
$pre_ads = get_option('sunplex_pre_ads', []);
$random_pre_ad = '';

if ($is_ads_enabled && is_array($pre_ads) && !empty($pre_ads)) {
    $valid_pre_ads = array_values(array_filter($pre_ads));
    if (!empty($valid_pre_ads)) {
        $random_pre_ad = $valid_pre_ads[array_rand($valid_pre_ads)];
    }
}
?>
<!DOCTYPE html>
<html lang="en" dir="ltr" data-cast-api-enabled="true">
    <head>
        <title>JW Player</title>
        <script src='https://ssl.p.jwpcdn.com/player/v/8.26.0/jwplayer.js'></script>
        <script src='https://ssl.p.jwpcdn.com/player/v/8.26.0/jwplayer.core.controls.js'></script>
        <script type="text/javascript">jwplayer.key="<?php echo $jw8key; ?>";</script>
        <script type="text/javascript">
            var jw = <?php echo json_encode($data)."\n"; ?>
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
            var isAutoplayForced = false;
            try {
                isAutoplayForced = new URLSearchParams(window.location.search).get('autoplay') === '1' || 
                                   (window.parent && window.parent.location.search.indexOf('autoplay=1') !== -1);
            } catch (e) {
                isAutoplayForced = new URLSearchParams(window.location.search).get('autoplay') === '1';
            }

            const preAdUrl = <?php echo json_encode($random_pre_ad); ?>;
            const isAdsEnabled = <?php echo $is_ads_enabled ? 'true' : 'false'; ?>;
            var isPlayingAd = false;
            
            var initialFile = jw.file;
            var initialTracks = [{ 
                file: jw.subsbn,
                label: 'Bangla',
                kind: 'captions'
            },{ 
                file: jw.subsen,
                label: 'English',
                kind: 'captions',
                "default": true
            }];

            if (isAdsEnabled && preAdUrl) {
                isPlayingAd = true;
                initialFile = preAdUrl;
                initialTracks = []; // No captions for ad video
            }

            const playerSetup = {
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
                logo: {
                    file: jw.logo,
                    hide: true,
                    link: jw.link,
                    margin: '15',
                    position: jw.lposi
                },
                sources: [{
                    file: initialFile,
                    type: 'video/mp4'
                }],
				tracks: initialTracks
            };

            const player = jwplayer('player').setup(playerSetup);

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
            });
            player.on('meta', drawTimelineMarkers);
            player.on('resize', drawTimelineMarkers);
            player.on('play', drawTimelineMarkers);
            player.on('firstFrame', drawTimelineMarkers);

            const isAutoplayEnabled = <?php echo $is_autoplay_enabled ? 'true' : 'false'; ?>;
            // Listen for playback time updates to trigger remaining countdown
            var countdownTriggered = false;
            var countdownInterval = null;
            const countdownDuration = <?php echo $countdown_duration; ?>;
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
                if (isAutoplayEnabled && duration > (countdownDuration + 10) && remaining <= countdownDuration && !countdownTriggered) {
                    countdownTriggered = true;
                    showNextEpisodeCard(remaining);
                }
            });

            function showNextEpisodeCard(initialRemaining) {
                const urlParams = new URLSearchParams(window.location.search);
                const nextUrl = urlParams.get('next_url');
                const nextTitle = urlParams.get('next_title') || 'Next Episode';

                if (!nextUrl) return;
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

                secondsLeft = Math.round(initialRemaining);
                if (secondsLeft > countdownDuration) secondsLeft = countdownDuration;
                updateTimerText(secondsLeft);

                // Cancel button listener
                card.querySelector('.next-card-cancel').addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    card.classList.remove('active');
                    clearInterval(countdownInterval);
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
                // Exit fullscreen inside the player iframe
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
                    player.load([{
                        file: jw.file,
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
                    player.play();
                } else {
                    if (isAutoplayEnabled) {
                        const urlParams = new URLSearchParams(window.location.search);
                        const nextUrl = urlParams.get('next_url');
                        const card = document.querySelector('.next-episode-card');
                        
                        // If video ends and countdown hasn't run or is currently active, redirect
                        if (nextUrl && (!countdownTriggered || (card && card.classList.contains('active')))) {
                            clearInterval(countdownInterval);
                            redirectToNext(nextUrl);
                        }
                    }
                }
            });
        </script>
    </body>
</html>
