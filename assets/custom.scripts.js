jQuery(document).ready(function($) {
    // Only run on single-episodes page
    if ($('body').hasClass('single-episodes')) {
        // Exit early if the Autoplay module or countdown feature is disabled
        if (typeof sunplex_settings !== 'undefined') {
            if (sunplex_settings.module_autoplay_countdown === 'no' || sunplex_settings.autoplay_countdown === 'no') {
                return;
            }
        }

        var nextEpisodeUrl = '';
        var nextEpisodeTitle = '';

        // 1. Check for next episode URL in navigation
        var $nextBtn = $('.pag_episodes .item:last-child a');
        if ($nextBtn.length && !$nextBtn.hasClass('nonex')) {
            var href = $nextBtn.attr('href');
            if (href && href !== '#') {
                nextEpisodeUrl = href;
                nextEpisodeTitle = $nextBtn.attr('title') || 'Next Episode';
            }
        }

        // 2. Intercept iframe src dynamically and inject next episode URL parameters
        function updatePlayerIframeSource(iframe) {
            var src = $(iframe).attr('src');
            if (!src || src.indexOf('next_url') !== -1) return;

            // Only intercept JW Player page urls (handles both /jwplayer/ and /jw-player/ slugs)
            if (src.indexOf('/jwplayer/') !== -1 || src.indexOf('/jw-player/') !== -1 || src.indexOf('jwplayer.php') !== -1) {
                if (nextEpisodeUrl) {
                    var separator = src.indexOf('?') !== -1 ? '&' : '?';
                    var newSrc = src + separator + 'next_url=' + encodeURIComponent(nextEpisodeUrl) + '&next_title=' + encodeURIComponent(nextEpisodeTitle);
                    $(iframe).attr('src', newSrc);
                }
            }
        }

        // Dynamic wrap monitoring (if player loads later via Ajax tabs)
        var observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(mutation) {
                if (mutation.addedNodes) {
                    $(mutation.addedNodes).each(function() {
                        if (this.nodeName === 'IFRAME') {
                            updatePlayerIframeSource(this);
                        } else {
                            $(this).find('iframe').each(function() {
                                updatePlayerIframeSource(this);
                            });
                        }
                    });
                }
            });
        });

        var targetContainer = document.getElementById('playarea') || document.querySelector('.playarea') || document.body;
        if (targetContainer) {
            observer.observe(targetContainer, { childList: true, subtree: true });
        }

        // Apply on initial page load if iframe already exists
        $('iframe').each(function() {
            updatePlayerIframeSource(this);
        });

        // 3. Autoplay triggering (Simulating user action on page load if ?autoplay=1 is present)
        var urlParams = new URLSearchParams(window.location.search);
        var autoPlayRequested = urlParams.get('autoplay') === '1';

        if (autoPlayRequested) {
            // Click the first player option immediately as soon as it becomes available in the DOM
            var clickInterval = setInterval(function() {
                var $firstOption = $('#playeroptions li:first-child, .playeroptions li:first-child');
                if ($firstOption.length) {
                    $firstOption.click();
                    clearInterval(clickInterval);
                }
            }, 50);

            // Timeout fallback to clear interval after 5 seconds to avoid memory leaks
            setTimeout(function() {
                clearInterval(clickInterval);
            }, 5000);
        }
    }
});
