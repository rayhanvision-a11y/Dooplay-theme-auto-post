jQuery(document).ready(function($) {
    const isEpisode = $('body').hasClass('single-episodes');
    const isMovie = $('body').hasClass('single-movies');

    if (isEpisode || isMovie) {
        var nextEpisodeUrl = '';
        var nextEpisodeTitle = '';

        if (isEpisode) {
            // DooPlay pag_episodes has 3 items: [prev] [list] [next]
            // The next episode is always the last .item
            var $nextBtn = $('.pag_episodes .item:last-child a');
            if ($nextBtn.length && !$nextBtn.hasClass('nonex')) {
                var href = $nextBtn.attr('href');
                if (href && href !== '#') {
                    nextEpisodeUrl = href;
                    nextEpisodeTitle = $nextBtn.attr('title') || $nextBtn.find('span').text().trim() || 'Next Episode';
                }
            }
        }

        // Intercept iframe src dynamically and inject next episode URL + cache buster
        function updatePlayerIframeSource(iframe) {
            if (!iframe || iframe.dataset.spProcessed === 'true') return;

            var src = $(iframe).attr('src');
            if (!src || src.indexOf('sp_version') !== -1) return;

            // Only intercept JW Player page urls (handles both /jwplayer/ and /jw-player/ slugs)
            if (src.indexOf('/jwplayer/') !== -1 || src.indexOf('/jw-player/') !== -1 || src.indexOf('jwplayer.php') !== -1) {
                iframe.dataset.spProcessed = 'true'; // Prevent infinite mutation loops on iOS WebKit
                var separator = src.indexOf('?') !== -1 ? '&' : '?';
                var newSrc = src;
                if (nextEpisodeUrl) {
                    newSrc = newSrc + separator + 'next_url=' + encodeURIComponent(nextEpisodeUrl) + '&next_title=' + encodeURIComponent(nextEpisodeTitle);
                    separator = '&';
                }
                newSrc = newSrc + separator + 'sp_version=' + Date.now();
                $(iframe).attr('src', newSrc);
            }
        }

        // Handle tab clicks directly without heavy DOM mutation observer loops
        $(document).on('click', '#playeroptions li, .playeroptions li, .dooplay_player option', function() {
            setTimeout(function() {
                $('iframe').each(function() {
                    updatePlayerIframeSource(this);
                });
            }, 300);
        });

        // Observe the DooPlay player containers for dynamically injected iframes
        // DooPlay uses #dooplay_player_response (AJAX mode) or #dooplay_player_content (inline mode)
        var targetContainer = document.getElementById('dooplay_player_response')
            || document.getElementById('dooplay_player_content')
            || document.getElementById('playcontainer')
            || document.querySelector('.dooplay_player')
            || document.getElementById('playarea')
            || document.querySelector('.playarea');

        function observerCallback(mutations) {
            mutations.forEach(function(mutation) {
                if (mutation.addedNodes && mutation.addedNodes.length > 0) {
                    for (var i = 0; i < mutation.addedNodes.length; i++) {
                        var node = mutation.addedNodes[i];
                        if (node.nodeType === 1) { // ELEMENT_NODE
                            if (node.nodeName === 'IFRAME') {
                                updatePlayerIframeSource(node);
                            } else if (node.getElementsByTagName) {
                                var iframes = node.getElementsByTagName('iframe');
                                for (var j = 0; j < iframes.length; j++) {
                                    updatePlayerIframeSource(iframes[j]);
                                }
                            }
                        }
                    }
                }
            });
        }

        if (targetContainer) {
            var observer = new MutationObserver(observerCallback);
            observer.observe(targetContainer, { childList: true, subtree: true });
        }

        // Apply on initial page load if iframe already exists
        $('iframe').each(function() {
            updatePlayerIframeSource(this);
        });

        // Fallback polling: DooPlay auto-loads first option without a click event
        // Poll for unprocessed JW Player iframes for up to 5 seconds after page load
        var spPollCount = 0;
        var spPollTimer = setInterval(function() {
            spPollCount++;
            var hasUnprocessed = false;
            $('iframe').each(function() {
                if (!this.dataset.spProcessed) {
                    hasUnprocessed = true;
                    updatePlayerIframeSource(this);
                }
            });
            // Stop early if no unprocessed iframes remain or max retries reached
            if (!hasUnprocessed || spPollCount >= 10) clearInterval(spPollTimer);
        }, 500);

        if (isEpisode) {
            // Autoplay triggering safely
            var urlParams = new URLSearchParams(window.location.search);
            var autoPlayRequested = urlParams.get('autoplay') === '1';

            if (autoPlayRequested) {
                if (typeof sunplex_settings !== 'undefined') {
                    if (sunplex_settings.module_autoplay_countdown === 'no' || sunplex_settings.autoplay_countdown === 'no') {
                        return;
                    }
                }

                var clicksCount = 0;
                var clickInterval = setInterval(function() {
                    var $firstOption = $('#playeroptions li:first-child, .playeroptions li:first-child');
                    if ($firstOption.length && clicksCount < 1) {
                        clicksCount++;
                        $firstOption.click();
                        clearInterval(clickInterval);
                    }
                }, 100);

                setTimeout(function() {
                    clearInterval(clickInterval);
                }, 3000);
            }
        }
    }
});
