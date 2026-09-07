(function ($) {
    function ensureNoticeArea() {
        var $area = $('#sunplex-notice-area');
        if (!$area.length) {
            $area = $('<div id="sunplex-notice-area" aria-live="polite" aria-atomic="true"></div>');
            $('body').append($area);
        }
        return $area;
    }

    window.sunplexNotify = function (message, type, options) {
        type = type || 'info';
        options = options || {};

        var text = String(message || '');
        var lines = text.split('\n');
        var title = options.title || lines.shift() || 'SunPlex Notice';
        var detail = options.detail || lines.join('\n');
        var icons = {
            success: 'yes-alt',
            error: 'warning',
            warning: 'info',
            info: 'megaphone'
        };

        function show() {
            var $area = ensureNoticeArea();
            var $notice = $('<div class="sunplex-notice" role="status"></div>').addClass('sunplex-notice-' + type);
            var $icon = $('<span class="dashicons"></span>').addClass('dashicons-' + (icons[type] || icons.info));
            var $body = $('<div class="sunplex-notice-body"></div>');
            var $title = $('<strong></strong>').text(title);
            var $close = $('<button type="button" class="sunplex-notice-close" aria-label="Dismiss notice"><span class="dashicons dashicons-no-alt"></span></button>');

            $body.append($title);
            if (detail) {
                $body.append($('<p></p>').text(detail));
            }

            $notice.append($icon, $body, $close);
            $area.append($notice);

            requestAnimationFrame(function () {
                $notice.addClass('is-visible');
            });

            function removeNotice() {
                $notice.removeClass('is-visible');
                setTimeout(function () {
                    $notice.remove();
                }, 220);
            }

            $close.on('click', removeNotice);
            setTimeout(removeNotice, options.duration || 5200);
        }

        if (document.body) {
            show();
        } else {
            $(show);
        }
    };

    window.alert = function (message) {
        window.sunplexNotify(message, 'info');
    };
})(jQuery);

jQuery(document).ready(function ($) {
    var selectedSeriesId = null;
    var selectedSeriesData = null;

    // Helper to render import success buttons
    function renderImportDetails(res, movieTitle) {
        var postUrl = res.data && res.data.post_url ? res.data.post_url : '#';
        var editUrl = res.data && res.data.edit_url ? res.data.edit_url : '#';
        var title = res.data && res.data.title ? res.data.title : movieTitle;
        var statusText = res.data && res.data.skipped ? 'Skipped existing: ' : 'Imported: ';

        // Data for sharing
        var year = res.data && res.data.year ? res.data.year : '';
        var rating = res.data && res.data.rating ? res.data.rating : '7.0';
        var quality = res.data && res.data.quality ? res.data.quality : '1080p';
        var isSeries = title.indexOf('(') !== -1; // Basic check if it contains series name

        var shareMsg = '';
        if (isSeries) {
            shareMsg = '[NEW] ' + title + ' (TV Series ' + year + ' - ) has arrived in SunPlex & SunPlexApp | IMDb ' + rating + '/10 | Click here to Watch Directly on (' + postUrl + '). Thanks for being with us 😊';
        } else {
            shareMsg = '[NEW] ' + title + ' (' + year + ') ' + quality + ' has arrived in SunPlex & SunPlexApp | IMDb ' + rating + '/10 | Click here to Watch Directly on (' + postUrl + '). Thanks for being with us 😊';
        }

        return '<div style="padding:10px 16px 14px;border-top:1px solid #f0fdf4;">' +
            '<div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:10px 14px;margin-bottom:10px;display:flex;align-items:center;gap:8px;">' +
            '<span class="dashicons dashicons-yes-alt" style="color:#10b981;font-size:20px;width:20px;height:20px;flex-shrink:0;"></span>' +
            '<span style="font-size:13px;font-weight:600;color:#065f46;">' + statusText + title + '</span>' +
            '</div>' +
            '<div style="display:flex;gap:8px;">' +
            '<a href="' + postUrl + '" target="_blank" title="View Post" style="flex:1;display:flex;align-items:center;justify-content:center;background:#fb4c01;color:white;padding:10px;border-radius:8px;text-decoration:none;">' +
            '<span class="dashicons dashicons-visibility" style="font-size:18px;width:18px;height:18px;"></span></a>' +
            '<a href="' + editUrl + '" target="_blank" title="Edit Post" style="flex:1;display:flex;align-items:center;justify-content:center;background:#f8fafc;color:#374151;border:1px solid #e2e8f0;padding:10px;border-radius:8px;text-decoration:none;">' +
            '<span class="dashicons dashicons-edit" style="font-size:18px;width:18px;height:18px;"></span></a>' +
            '<button type="button" class="sunplex-share-btn" title="Share Post" data-msg="' + encodeURIComponent(shareMsg) + '" style="flex:1;display:flex;align-items:center;justify-content:center;background:#fb4c01;color:white;border:none;padding:10px;border-radius:8px;cursor:pointer;">' +
            '<span class="dashicons dashicons-share" style="font-size:18px;width:18px;height:18px;"></span></button>' +
            '</div>' +
            '</div>';
    }

    // Share Button Event
    $(document).on('click', '.sunplex-share-btn', function (e) {
        e.preventDefault();
        var msg = decodeURIComponent($(this).data('msg'));
        var btn = $(this);

        function copyToClipboard(text) {
            if (navigator.clipboard && window.isSecureContext) {
                return navigator.clipboard.writeText(text);
            } else {
                // Fallback for non-HTTPS or older browsers
                var textArea = document.createElement("textarea");
                textArea.value = text;
                textArea.style.position = "fixed";
                textArea.style.left = "-9999px";
                textArea.style.top = "0";
                document.body.appendChild(textArea);
                textArea.focus();
                textArea.select();
                return new Promise((res, rej) => {
                    document.execCommand('copy') ? res() : rej();
                    textArea.remove();
                });
            }
        }

        copyToClipboard(msg).then(function () {
            var originalHtml = btn.html();
            var originalBg = btn.css('background');

            btn.html('<span class="dashicons dashicons-yes"></span>').css('background', '#059669');
            if (btn.is('a')) btn.text('Copied & Opening FB...').css('color', '#059669');

            // Open Specific Facebook Group
            window.open('https://www.facebook.com/groups/sunplexserver', '_blank');

            setTimeout(function () {
                btn.html(originalHtml).css('background', '#fb4c01');
                if (btn.is('a')) btn.text('Share').css('color', '#fb4c01');
            }, 3000);
        }).catch(function (err) {
            console.error('Copy failed', err);
            sunplexNotify('Failed to copy text. Opening Facebook anyway...', 'warning');
            window.open('https://www.facebook.com', '_blank');
        });
    });

    // Tab Switching
    $('.sunplex-tab-btn').on('click', function () {
        var tabId = $(this).data('tab');
        $('.sunplex-tab-btn').removeClass('active');
        $(this).addClass('active');
        $('.sunplex-tab-content').removeClass('active');
        $('#tab-' + tabId).addClass('active');
    });



    // Save Settings
    $(document).on('click', '.save-settings-btn-trigger', function () {
        var btn = $(this);
        var activeModules = {
            module_auto_importer: $('#module-auto-importer').is(':checked') ? 'yes' : 'no',
            module_sliders_manager: $('#module-sliders-manager').is(':checked') ? 'yes' : 'no',
            module_search_indexing: $('#module-search-indexing').is(':checked') ? 'yes' : 'no',
            module_autoplay_countdown: $('#module-autoplay-countdown').is(':checked') ? 'yes' : 'no'
        };

        var preAds = [];
        $('input[name="pre_ads[]"]').each(function() {
            var val = $(this).val().trim();
            if (val) preAds.push(val);
        });

        var postAds = [];
        $('input[name="post_ads[]"]').each(function() {
            var val = $(this).val().trim();
            if (val) postAds.push(val);
        });

        var data = {
            action: 'sunplex_save_settings',
            nonce: sunplex_ajax.nonce,
            pre_ads: preAds,
            post_ads: postAds,
            tmdb_key: $('#tmdb-api-key').val(),
            quality: $('#default-quality').val(),
            dup_action: $('input[name="dup_action"]:checked').val(),
            hero_image_duration: $('#hero-image-duration').val(),
            hero_video_zoom: $('input[name="hero_video_zoom"]:checked').val(),
            carousel_instant_play: $('input[name="carousel_instant_play"]:checked').val(),
            offscreen_lazy_load: $('input[name="offscreen_lazy_load"]:checked').val(),
            show_language_switcher: $('input[name="show_language_switcher"]:checked').val(),
            show_voice_search: $('input[name="show_voice_search"]:checked').val(),
            autoplay_countdown: $('input[name="autoplay_countdown"]:checked').val() || 'yes',
            autoplay_duration_seconds: $('#autoplay-duration-seconds').val() || 10,
            player_skip_buttons: $('input[name="player_skip_buttons"]:checked').val() || 'yes',
            player_hold_speed: $('input[name="player_hold_speed"]:checked').val() || 'yes',
            player_full_names: $('input[name="player_full_names"]:checked').val() || 'no',
            player_ads_system: $('input[name="player_ads_system"]:checked').val() || 'yes',
            player_buffer_time: ($('#player-buffer-time').val() === 'custom' ? $('#player-buffer-time-custom').val() : $('#player-buffer-time').val()) || 60,
            search_synonyms: $('#search-synonyms').val(),
            app_play_store_url: $('#app-play-store-url').val(),
            app_app_store_url: $('#app-app-store-url').val(),
            app_tv_url: $('#app-tv-url').val(),
            app_ios_xtream_url: $('#app-ios-xtream-url').val(),
            app_web_url: $('#app-web-url').val(),
            app_notice_text: $('#app-notice-text').val(),
            maxmind_license_key: $('#maxmind-license-key').val(),
            xtream_sync_enabled: $('#xtream-sync-enabled').is(':checked') ? 'yes' : 'no',
            xtream_api_url: $('#xtream-api-url').val(),
            xtream_access_code: $('#xtream-access-code').val(),
            xtream_api_key: $('#xtream-api-key').val(),
            xtream_default_category: $('#xtream-default-category').val(),
            xtream_default_bouquets: $('#xtream-default-bouquets').val(),
            xtream_default_servers: $('#xtream-default-servers').val(),
            module_auto_importer: activeModules.module_auto_importer,
            module_sliders_manager: activeModules.module_sliders_manager,
            module_search_indexing: activeModules.module_search_indexing,
            module_autoplay_countdown: activeModules.module_autoplay_countdown
        };

        btn.text('Saving...').prop('disabled', true);

        $.post(sunplex_ajax.ajax_url, data, function (response) {
            sunplexNotify('Settings Saved Successfully! Reloading...', 'success');
            btn.text('Save Settings').prop('disabled', false);
            setTimeout(function() {
                window.location.reload();
            }, 1000);
        });
    });

    // Scan Movies Logic
    $('#scan-movies-btn').on('click', function () {
        var links = $('#movie-links-input').val().trim();
        if (!links) {
            sunplexNotify('Please paste some links first!', 'warning');
            return;
        }

        var btn = $(this);
        btn.html('<span class="dashicons dashicons-update spin" style="font-size:16px; width:16px; height:16px; display:inline-flex; align-items:center; justify-content:center; line-height:1; margin:0;"></span> Scanning...').prop('disabled', true);

        var data = {
            action: 'sunplex_scan_movies',
            nonce: sunplex_ajax.nonce,
            links: links
        };

        $.post(sunplex_ajax.ajax_url, data, function (response) {
            if (response.success) {
                $('#movie-preview-area').html(response.data.html).fadeIn();
            } else {
                sunplexNotify(response.data || 'Error scanning links.', 'error');
            }
            btn.html('<span class="dashicons dashicons-search" style="font-size:16px; width:16px; height:16px; display:inline-flex; align-items:center; justify-content:center; line-height:1; margin:0;"></span> Scan & Preview').prop('disabled', false);
        });
    });

    // TMDB Direct Movie Search (DBMVS style)
    $('#search-movie-btn').on('click', function () {
        var query = $('#movie-search-input').val().trim();
        if (!query) return;

        var btn = $(this);
        btn.text('Searching...').prop('disabled', true);

        $.post(sunplex_ajax.ajax_url, {
            action: 'sunplex_search_tmdb_movies',
            nonce: sunplex_ajax.nonce,
            query: query
        }, function (response) {
            if (response.success) {
                $('#movie-preview-area').html(response.data.html).fadeIn();
            } else {
                sunplexNotify(response.data || 'Error searching TMDB.', 'error');
            }
            btn.text('Search TMDB').prop('disabled', false);
        });
    });

    // Bulk Import Logic
    $(document).on('click', '.import-all-btn', function () {
        var selected = $('.movie-checkbox:checked');
        if (selected.length === 0) {
            sunplexNotify('Select at least one movie to import!', 'warning');
            return;
        }

        $('#progress-results').html('').hide();
        $('#progress-actions').hide();
        $('#sunplex-progress-modal').show();
        var total = selected.length;
        var current = 0;

        function importNext() {
            if (current >= total) {
                $('#progress-status').text('Import Complete!');
                $('#progress-bar').css('background', '#fb4c01');
                $('#progress-actions').fadeIn();
                return;
            }

            var item = $(selected[current]);
            var movieData = item.data('info');
            var sourceUrl = item.closest('.movie-preview-card').find('.card-source-input').val().trim();
            var isFeatured = item.closest('.movie-preview-card').find('.featured-checkbox').is(':checked') ? 1 : 0;
            var isAppOnly = item.closest('.movie-preview-card').find('.app-only-checkbox').is(':checked') ? 1 : 0;
            var isXtreamSync = item.closest('.movie-preview-card').find('.xtream-sync-checkbox').is(':checked') ? 1 : 0;
            var movieTitle = movieData && movieData.title ? movieData.title : 'Movie';

            current++;
            var percent = (current / total) * 100;
            $('#progress-bar').css('width', percent + '%');
            $('#progress-status').html('Importing: <b>' + movieTitle + '</b> (' + current + '/' + total + ')');

            $.ajax({
                url: sunplex_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'sunplex_import_movie',
                    nonce: sunplex_ajax.nonce,
                    movie: movieData,
                    source: sourceUrl,
                    featured: isFeatured,
                    app_only: isAppOnly,
                    xtream_sync: isXtreamSync
                },
                success: function (res) {
                    var card = item.closest('.movie-preview-card');
                    var btn = card.find('.single-import-btn');

                    // Update Card UI
                    btn.replaceWith(renderImportDetails(res, movieTitle));
                    card.find('img').css('opacity', '0.5');

                    // Add to Modal Results
                    var year = res.data && res.data.year ? res.data.year : '';
                    var rating = res.data && res.data.rating ? res.data.rating : '7.0';
                    var quality = res.data && res.data.quality ? res.data.quality : '1080p';
                    var postUrl = res.data && res.data.post_url ? res.data.post_url : '#';
                    var shareMsg = '[NEW] ' + movieTitle + ' (' + year + ') ' + quality + ' has arrived in SunPlex & SunPlexApp | IMDb ' + rating + '/10 | Click here to Watch Directly on (' + postUrl + '). Thanks for being with us 😊';

                    var resHtml = '<div style="font-size:12px; margin-bottom:5px; display:flex; align-items:center; justify-content:space-between; padding:5px; border-bottom:1px solid #f1f5f9;">' +
                        '<span>✅ ' + movieTitle + '</span>' +
                        '<span style="display:flex; gap:8px;">' +
                        '<a href="' + res.data.post_url + '" target="_blank" title="View">View</a>' +
                        '<a href="' + res.data.edit_url + '" target="_blank" title="Edit">Edit</a>' +
                        '<a href="javascript:void(0)" class="sunplex-share-btn" data-msg="' + encodeURIComponent(shareMsg) + '" title="Copy Share Message" style="color:#10b981; text-decoration:none;">Share</a>' +
                        '</span>' +
                        '</div>';
                    $('#progress-results').show().append(resHtml);

                    setTimeout(importNext, 1500); // 1.5 second delay
                },
                error: function (xhr, status, error) {
                    $('#progress-results').show().append('<div style="font-size:12px; color:red; padding:5px;">❌ Error: ' + movieTitle + '</div>');
                    setTimeout(importNext, 1500); // 1.5 second delay
                }
            });
        }

        importNext();
    });

    // Single Import Logic
    $(document).on('click', '.single-import-btn', function () {
        var btn = $(this);
        var movieData = btn.data('info');
        var sourceUrl = btn.closest('.movie-preview-card').find('.card-source-input').val().trim();
        var isFeatured = btn.closest('.movie-preview-card').find('.featured-checkbox').is(':checked') ? 1 : 0;
        var isAppOnly = btn.closest('.movie-preview-card').find('.app-only-checkbox').is(':checked') ? 1 : 0;
        var isXtreamSync = btn.closest('.movie-preview-card').find('.xtream-sync-checkbox').is(':checked') ? 1 : 0;
        var movieTitle = movieData && movieData.title ? movieData.title : 'Movie';

        btn.text('Importing...').prop('disabled', true).css('opacity', '1');

        $.ajax({
            url: sunplex_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'sunplex_import_movie',
                nonce: sunplex_ajax.nonce,
                movie: movieData,
                source: sourceUrl,
                featured: isFeatured,
                app_only: isAppOnly,
                xtream_sync: isXtreamSync
            },
            success: function (res) {
                if (res && res.success) {
                    var card = btn.closest('.movie-preview-card');
                    btn.replaceWith(renderImportDetails(res, movieTitle));
                    card.find('img').css('opacity', '0.5');
                } else {
                    var errStr = (res && res.data) ? (typeof res.data === 'string' ? res.data : JSON.stringify(res.data)) : 'Import failed';
                    sunplexNotify('Error importing ' + movieTitle + ': ' + errStr, 'error');
                    btn.text('Single Import').prop('disabled', false);
                }
            },
            error: function (xhr, status, error) {
                try {
                    var res = JSON.parse(xhr.responseText);
                    if (res && res.success) {
                        var card = btn.closest('.movie-preview-card');
                        btn.replaceWith(renderImportDetails(res, movieTitle));
                        card.find('img').css('opacity', '0.5');
                        return;
                    }
                } catch(e) {}
                sunplexNotify('Error importing ' + movieTitle, 'error');
                btn.text('Single Import').prop('disabled', false);
            }
        });
    });

    // Series Search
    $('#search-series-btn').on('click', function () {
        var query = $('#series-search-input').val().trim();
        if (!query) return;

        var btn = $(this);
        btn.text('Searching...').prop('disabled', true);

        $.post(sunplex_ajax.ajax_url, {
            action: 'sunplex_search_series',
            nonce: sunplex_ajax.nonce,
            query: query
        }, function (response) {
            if (response.success) {
                $('#series-select-preview').html(response.data.html).fadeIn();
                // Lock steps 2 and 3 on new search
                $('#step-2-links, #step-3-actions').removeClass('active');
                selectedSeriesId = null;
            }
            btn.text('Find Series').prop('disabled', false);
        });
    });

    // Link Generator Logic
    $('#generate-seq-links-btn').on('click', function () {
        var baseLink = $('#series-links-input').val().trim().split('\n')[0];
        var startEp = parseInt($('#gen-start-ep').val());
        var endEp = parseInt($('#gen-end-ep').val());

        if (!baseLink || isNaN(startEp) || isNaN(endEp)) {
            sunplexNotify('Please paste a base link and enter start/end episode numbers.', 'warning');
            return;
        }

        var generated = [];
        var pattern = /(E|Ep|Episode| episodio | episodio)(\d+)/i;
        var match = baseLink.match(pattern);

        if (!match) {
            sunplexNotify('Could not find episode pattern (like E01 or E1) in the link!', 'warning');
            return;
        }

        var prefix = match[1]; // E or Ep
        var numStr = match[2]; // 01 or 1
        var isPadded = numStr.startsWith('0') && numStr.length > 1;

        for (var i = startEp; i <= endEp; i++) {
            var currentNum = i.toString();
            if (isPadded && i < 10) currentNum = '0' + i;

            var newLink = baseLink.replace(match[0], prefix + currentNum);
            generated.push(newLink);
        }

        $('#series-links-input').val(generated.join('\n'));
    });

    // Dynamic Dropdown visibility for Foreign and South Indian sub-languages
    $('#gen-movie-lang').on('change', function () {
        if ($(this).val() === 'Foreign') {
            $('#gen-movie-foreign-wrapper').fadeIn(200);
            $('#gen-movie-south-indian-wrapper').hide();
        } else if ($(this).val() === 'South.Indian') {
            $('#gen-movie-south-indian-wrapper').fadeIn(200);
            $('#gen-movie-foreign-wrapper').hide();
        } else {
            $('#gen-movie-foreign-wrapper, #gen-movie-south-indian-wrapper').fadeOut(200);
        }
    });

    $('#gen-series-lang').on('change', function () {
        if ($(this).val() === 'Foreign') {
            $('#gen-series-foreign-wrapper').fadeIn(200);
            $('#gen-series-south-indian-wrapper').hide();
        } else if ($(this).val() === 'South.Indian') {
            $('#gen-series-south-indian-wrapper').fadeIn(200);
            $('#gen-series-foreign-wrapper').hide();
        } else {
            $('#gen-series-foreign-wrapper, #gen-series-south-indian-wrapper').fadeOut(200);
        }
    });

    // Quick Movie Link Generator Logic
    $('#generate-movie-link-btn').on('click', function (e) {
        e.preventDefault();
        var name = $('#gen-movie-name').val().trim();
        var year = $('#gen-movie-year').val().trim();
        var lang = $('#gen-movie-lang').val();
        var audio = $('#gen-movie-audio').val();
        var quality = $('#gen-movie-quality').val() || '1080p';

        if (!name || !year) {
            sunplexNotify('Please enter both Movie Name and Year.', 'warning');
            return;
        }

        // Map Foreign and South Indian Sub-language folder path if selected
        if (lang === 'Foreign') {
            lang = 'Foreign/' + $('#gen-movie-foreign-lang').val();
        } else if (lang === 'South.Indian') {
            lang = 'South.Indian/' + $('#gen-movie-south-indian-lang').val();
        }

        // 1. Get first uppercase letter of name
        var firstChar = name.charAt(0).toUpperCase();
        if (!/^[A-Z]$/.test(firstChar)) {
            firstChar = 'S'; // Fallback to S
            if (/^[0-9]$/.test(name.charAt(0))) {
                firstChar = name.charAt(0);
            }
        }

        // 2. Format name into dotted structure (e.g. Scream 7 -> Scream.7)
        var dottedName = name.replace(/\s+/g, '.');

        // 3. Audio suffix mapping (Ensures .BTs.VTL is always included)
        var suffix = '.' + quality + '.x264.AAC.BTs.VTL.mp4/index.m3u8'; // default single
        if (audio === 'dual') {
            suffix = '.' + quality + '.x264.AAC.DUA.BTs.VTL.mp4/index.m3u8';
        } else if (audio === 'hindub') {
            suffix = '.' + quality + '.x264.AAC.Hin.BTs.VTL.mp4/index.m3u8';
        }

        // 4. Construct URL
        var generatedUrl = 'https://stream.sunplex.net/Movies/' + lang + '/' + year + '/' + firstChar + '/' + dottedName + '/' + dottedName + '.' + year + suffix;

        // 5. Append/Insert to textarea
        var currentVal = $('#movie-links-input').val().trim();
        if (currentVal) {
            $('#movie-links-input').val(currentVal + '\n' + generatedUrl);
        } else {
            $('#movie-links-input').val(generatedUrl);
        }

        // Clear only the name field for next entry convenience, keeping year/lang/audio
        $('#gen-movie-name').val('');

        sunplexNotify('Successfully generated & added link:\n' + generatedUrl, 'success');
    });

    // Quick TV Series Link Generator Logic
    $('#generate-series-link-btn').on('click', function (e) {
        e.preventDefault();
        var name = $('#gen-series-name').val().trim();
        var seasonVal = $('#gen-series-season').val().trim();
        var startEpVal = $('#gen-series-start').val().trim();
        var endEpVal = $('#gen-series-end').val().trim();
        var baseDir = 'Series'; // Hardcoded base directory as requested
        var lang = $('#gen-series-lang').val();
        var audio = $('#gen-series-audio').val();

        if (!name || !seasonVal || !startEpVal || !endEpVal) {
            sunplexNotify('Please fill out all Series fields: Name, Season, Start Ep, and End Ep.', 'warning');
            return;
        }

        var seasonNum = parseInt(seasonVal);
        var startEp = parseInt(startEpVal);
        var endEp = parseInt(endEpVal);

        if (isNaN(seasonNum) || isNaN(startEp) || isNaN(endEp) || startEp > endEp) {
            sunplexNotify('Please enter valid numeric season and episode sequence numbers.', 'warning');
            return;
        }

        // Map Foreign and South Indian Sub-language folder path if selected
        if (lang === 'Foreign') {
            lang = 'Foreign/' + $('#gen-series-foreign-lang').val();
        } else if (lang === 'South.Indian') {
            lang = 'South.Indian/' + $('#gen-series-south-indian-lang').val();
        }

        // 1. Get first uppercase letter of series name (Always under language/first-letter/name/)
        var firstChar = name.charAt(0).toUpperCase();
        if (!/^[A-Z]$/.test(firstChar)) {
            firstChar = 'S'; // Fallback to S
            if (/^[0-9]$/.test(name.charAt(0))) {
                firstChar = name.charAt(0);
            }
        }

        // Padded Season number (e.g. 1 -> S01, 10 -> S10)
        var sPadded = 'S' + (seasonNum < 10 ? '0' + seasonNum : seasonNum);

        // Dotted Series Name (e.g. Dutton Ranch -> Dutton.Ranch)
        var dottedName = name.replace(/\s+/g, '.');

        // Audio Suffix (Ensures .BTs.VTL is always included)
        var suffix = '.1080p.x264.AAC.BTs.VTL.mp4/index.m3u8'; // default single
        if (audio === 'dual') {
            suffix = '.1080p.x264.AAC.DUA.BTs.VTL.mp4/index.m3u8';
        } else if (audio === 'hindub') {
            suffix = '.1080p.x264.AAC.Hin.BTs.VTL.mp4/index.m3u8';
        }

        // Generate the sequence of URLs
        var generated = [];
        for (var ep = startEp; ep <= endEp; ep++) {
            var epPadded = 'E' + (ep < 10 ? '0' + ep : ep);
            // Dynamic structure matching Dutton.Ranch: .../Series/English/D/Dutton.Ranch/S01/Dutton.Ranch.S01.E01.1080p...
            var epUrl = 'https://stream.sunplex.net/' + baseDir + '/' + lang + '/' + firstChar + '/' + dottedName + '/' + sPadded + '/' + dottedName + '.' + sPadded + '.' + epPadded + suffix;
            generated.push(epUrl);
        }

        // Insert into the Series links textarea
        var currentVal = $('#series-links-input').val().trim();
        if (currentVal) {
            $('#series-links-input').val(currentVal + '\n' + generated.join('\n'));
        } else {
            $('#series-links-input').val(generated.join('\n'));
        }

        // Clear name field for convenience
        $('#gen-series-name').val('');

        sunplexNotify('Successfully generated ' + generated.length + ' series links!', 'success');
    });

    // Match & Import Series Episodes Directly!
    $('#scan-series-btn').on('click', function (e) {
        e.preventDefault();
        var links = $('#series-links-input').val().trim().split('\n');
        var seriesId = selectedSeriesId;

        if (!seriesId) {
            sunplexNotify('Please select a Series from the search results first!', 'warning');
            return;
        }

        if (links.length === 0 || !$('#series-links-input').val().trim()) {
            sunplexNotify('Please paste your video links in Step 2 first!', 'warning');
            return;
        }

        // Get checked episodes from the Step 3 grid
        var checkedEpisodes = [];
        $('.sync-episode-checkbox:checked').each(function () {
            checkedEpisodes.push({
                season: parseInt($(this).data('season')),
                episode: parseInt($(this).data('episode'))
            });
        });

        if (checkedEpisodes.length === 0) {
            sunplexNotify('Please select/check at least one episode in Step 3!', 'warning');
            return;
        }

        // Filter the links to only include links that match a checked season/episode
        var filteredLinks = [];
        links.forEach(function (link) {
            link = link.trim();
            if (!link) return;

            var match = null;
            var pattern1 = /S(\d+)[^a-z0-9]*E(\d+)/i;
            var pattern2 = /(\d+)\s*x\s*(\d+)/i;

            var res = link.match(pattern1);
            if (res) {
                match = { season: parseInt(res[1]), episode: parseInt(res[2]) };
            } else {
                res = link.match(pattern2);
                if (res) {
                    match = { season: parseInt(res[1]), episode: parseInt(res[2]) };
                }
            }

            if (match) {
                var isChecked = checkedEpisodes.some(function (item) {
                    return item.season === match.season && item.episode === match.episode;
                });
                if (isChecked) {
                    filteredLinks.push(link);
                }
            }
        });

        if (filteredLinks.length === 0) {
            sunplexNotify('No pasted links match the checked episodes in Step 3! Please check your link format (e.g. S01E01 or 1x01).', 'warning');
            return;
        }

        // Reset progress modal results
        $('#progress-results').html('').hide();
        $('#progress-actions').hide();
        $('#progress-bar').css('width', '0%').css('background', '#fb4c01');
        $('#progress-status').text('Preparing to import...');
        $('#sunplex-progress-modal').fadeIn();

        var total = filteredLinks.length;
        var current = 0;

        function importNextFilteredSeries() {
            if (current >= total) {
                $('#progress-status').text('Import & Linking Complete!');
                $('#progress-bar').css('background', '#22c55e');
                $('#progress-actions').fadeIn();
                sunplexNotify('Successfully imported and linked ' + total + ' episodes!', 'success');
                return;
            }

            var link = filteredLinks[current].trim();
            current++;
            var percent = (current / total) * 100;
            $('#progress-bar').css('width', percent + '%');
            $('#progress-status').html('Importing Episode ' + current + '/' + total + '<br><small style="color:#64748b; font-size:11px;">' + link.split('/').pop() + '</small>');

            var isFeatured = $('#series-featured-checkbox').is(':checked');
            var isAppOnly = $('#series-app-only-checkbox').is(':checked');

            $.post(sunplex_ajax.ajax_url, {
                action: 'sunplex_import_episode',
                nonce: sunplex_ajax.nonce,
                series_id: seriesId,
                link: link,
                featured: isFeatured,
                app_only: isAppOnly ? 1 : 0
            }, function (res) {
                if (res.success && res.data) {
                    var year = res.data.year ? res.data.year : '';
                    var rating = res.data.rating ? res.data.rating : '7.0';
                    var postUrl = res.data.post_url ? res.data.post_url : '#';
                    var showTitle = res.data.title ? res.data.title : 'Episode';
                    var shareMsg = '[NEW] ' + showTitle + ' (TV Series ' + year + ' - ) has arrived in SunPlex & SunPlexApp | IMDb ' + rating + '/10 | Click here to Watch Directly on (' + postUrl + '). Thanks for being with us 😊';

                    var resHtml = '<div style="font-size:12px; margin-bottom:5px; display:flex; align-items:center; justify-content:space-between; padding:8px 10px; border-bottom:1px solid #f1f5f9; background:#f8fafc; border-radius:6px; margin-top:5px; text-align:left;">' +
                        '<span style="font-weight:600; color:#1e293b;">✅ ' + showTitle + '</span>' +
                        '<span style="display:flex; gap:8px;">' +
                        '<a href="' + res.data.post_url + '" target="_blank" class="button button-small" style="font-size:10px; padding:0 8px; line-height:22px; height:24px;">View</a>' +
                        '<a href="' + res.data.edit_url + '" target="_blank" class="button button-small" style="font-size:10px; padding:0 8px; line-height:22px; height:24px;">Edit</a>' +
                        '<a href="javascript:void(0)" class="sunplex-share-btn" data-msg="' + encodeURIComponent(shareMsg) + '" title="Copy Share" style="font-size:10px; padding:0 8px; color:#10b981; text-decoration:none; line-height:24px;">Share</a>' +
                        '</span>' +
                        '</div>';
                    $('#progress-results').show().append(resHtml);
                } else {
                    var errMsg = res.data ? res.data : 'Import error';
                    var errHtml = '<div style="font-size:12px; margin-bottom:5px; padding:8px 10px; border-bottom:1px solid #f1f5f9; background:#fef2f2; border-radius:6px; margin-top:5px; color:#b91c1c; text-align:left;">' +
                        '❌ Error: ' + errMsg + '<br><small>' + link.split('/').pop() + '</small>' +
                        '</div>';
                    $('#progress-results').show().append(errHtml);
                }

                setTimeout(importNextFilteredSeries, 1500); // 1.5 second delay
            }).fail(function () {
                var errHtml = '<div style="font-size:12px; margin-bottom:5px; padding:8px 10px; border-bottom:1px solid #f1f5f9; background:#fef2f2; border-radius:6px; margin-top:5px; color:#b91c1c; text-align:left;">' +
                    '❌ Server Failure: Connection dropped.<br><small>' + link.split('/').pop() + '</small>' +
                    '</div>';
                $('#progress-results').show().append(errHtml);
                setTimeout(importNextFilteredSeries, 1500);
            });
        }

        importNextFilteredSeries();
    });

    // Series Selection UI
    $(document).on('click', '.series-item', function () {
        var item = $(this);
        selectedSeriesId = item.data('id');
        selectedSeriesData = {
            id: item.data('id'),
            name: item.data('name'),
            poster: item.data('poster')
        };

        $('.series-item').removeClass('selected');
        item.addClass('selected');

        // Reset and hide season/episode grid on new selection
        $('#select-season-dropdown').html('<option value="">⏳ Loading Seasons...</option>');
        $('#season-episodes-list-container').hide();
        $('#check-all-episodes').prop('checked', false);

        // Activate Steps 2 and 3
        $('#step-2-links, #step-3-selection').addClass('active').css({ 'opacity': '1', 'pointer-events': 'auto' });
        $('#step-4-actions').removeClass('active').css({ 'opacity': '0.5', 'pointer-events': 'none' });

        function renderSeasonsDropdown(seasonsList, errText) {
            var $dropdown = $('#select-season-dropdown');
            $dropdown.html('<option value="">-- Choose Season --</option>');

            if (seasonsList && seasonsList.length > 0) {
                $dropdown.append('<option value="all" data-count="all">-- Entire Series (All Seasons & Episodes) --</option>');
                window.selectedSeriesSeasons = seasonsList; // Keep data globally

                seasonsList.forEach(function (s) {
                    $dropdown.append('<option value="' + s.season_number + '" data-count="' + s.episode_count + '">' + s.name + ' (' + s.episode_count + ' Episodes)</option>');
                });
            } else {
                var msg = errText ? errText : 'Could not load seasons from TMDB. Please click series again.';
                $dropdown.append('<option value="" disabled>⚠️ ' + msg + '</option>');
                sunplexNotify('⚠️ ' + msg, 'warning');
            }
        }

        // Fetch Seasons structure from TMDB immediately
        $.post(sunplex_ajax.ajax_url, {
            action: 'sunplex_get_series_structure',
            nonce: sunplex_ajax.nonce,
            series_id: selectedSeriesId
        }, function (response) {
            if (response.success && response.data && response.data.seasons && response.data.seasons.length > 0) {
                renderSeasonsDropdown(response.data.seasons, null);
            } else {
                var err = (response && response.data) ? response.data : 'Failed to fetch series structure';
                renderSeasonsDropdown(null, err);
            }
        }).fail(function () {
            renderSeasonsDropdown(null, 'Network connection error');
        });

        // Fetch Local Status
        $.post(sunplex_ajax.ajax_url, {
            action: 'sunplex_get_local_series_status',
            nonce: sunplex_ajax.nonce,
            series_id: selectedSeriesId
        }, function (response) {
            if (response.success) {
                var stats = response.data;
                var isLocal = stats.total > 0;
                var statusHtml = '<div id="series-local-status" class="' + (isLocal ? 'in-library' : 'new-title') + '">';

                statusHtml += '<div class="status-stat">' +
                    '  <div class="stat-header">' +
                    '    <span class="dashicons dashicons-video-alt3 icon-local"></span>' +
                    '    <label>Local Episodes</label>' +
                    '  </div>' +
                    '  <span class="stat-value">' + stats.total + '</span>' +
                    '</div>';

                statusHtml += '<div class="status-stat linked">' +
                    '  <div class="stat-header">' +
                    '    <span class="dashicons dashicons-admin-links icon-linked"></span>' +
                    '    <label>Linked / Ready</label>' +
                    '  </div>' +
                    '  <span class="stat-value">' + stats.linked + '</span>' +
                    '</div>';

                statusHtml += '<div class="status-stat status-badge ' + (isLocal ? 'in-db' : 'is-new') + '">' +
                    '  <div class="stat-header">' +
                    '    <span class="dashicons dashicons-database icon-status"></span>' +
                    '    <label>Library Status</label>' +
                    '  </div>' +
                    '  <span class="stat-value">' + (isLocal ? 'In Library' : 'New Series') + '</span>' +
                    '</div>';

                statusHtml += '</div>';

                // Add mini preview of selected with rich design wrappers
                var miniPreview = '<div class="series-preview-mini ' + (isLocal ? 'status-in-library' : 'status-new') + '">' +
                    '  <div class="poster-wrapper">' +
                    '    <img src="https://image.tmdb.org/t/p/w200' + selectedSeriesData.poster + '">' +
                    '    <div class="poster-overlay"></div>' +
                    '  </div>' +
                    '  <div class="preview-details">' +
                    '    <h3>' + selectedSeriesData.name + '</h3>' +
                    '    ' + statusHtml +
                    '  </div>' +
                    '</div>';

                $('#series-select-preview').html(miniPreview);
            }
        });
    });

    // Dropdown change to dynamically display season episodes checklist grid
    $(document).on('change', '#select-season-dropdown', function () {
        var seasonNum = $(this).val();
        if (!seasonNum) {
            $('#season-episodes-list-container').hide();
            $('#step-4-actions').removeClass('active').css({ 'opacity': '0.5', 'pointer-events': 'none' });
            return;
        }

        if (seasonNum === 'all') {
            $('#selected-season-title').text('All Seasons & Episodes');
            $('#season-episodes-list-container').fadeIn();

            // Keep Step 4 locked until Proceed button is clicked
            $('#step-4-actions').removeClass('active').css({ 'opacity': '0.5', 'pointer-events': 'none' });

            var $grid = $('#season-episodes-grid');
            $grid.empty();

            // Check All checkbox unchecked by default on load
            $('#check-all-episodes').prop('checked', false);

            if (window.selectedSeriesSeasons && window.selectedSeriesSeasons.length > 0) {
                window.selectedSeriesSeasons.forEach(function (s) {
                    var sNum = s.season_number;
                    var count = s.episode_count;
                    for (var ep = 1; ep <= count; ep++) {
                        var sStr = sNum < 10 ? '0' + sNum : sNum;
                        var eStr = ep < 10 ? '0' + ep : ep;
                        var checkboxHtml = '<div class="episode-checkbox-card" style="display:flex; align-items:center; gap:8px; background:#ffffff; border:1px solid #cbd5e1; padding:10px 12px; border-radius:8px; box-shadow:0 1px 3px rgba(0,0,0,0.02); cursor:pointer;">' +
                            '<input type="checkbox" class="sync-episode-checkbox" data-season="' + sNum + '" data-episode="' + ep + '" style="border:1px solid #cbd5e1; border-radius:4px; width:16px; height:16px; margin:0; cursor:pointer;">' +
                            '<span style="font-size:12px; font-weight:700; color:#1e293b; font-family:inherit; user-select:none;">S' + sStr + ' E' + eStr + '</span>' +
                            '</div>';
                        $grid.append(checkboxHtml);
                    }
                });
            }
            return;
        }

        var selectedOpt = $(this).find('option:selected');
        var count = parseInt(selectedOpt.data('count'));
        var seasonName = selectedOpt.text().split('(')[0].trim();

        $('#selected-season-title').text(seasonName + ' Episodes');
        $('#season-episodes-list-container').fadeIn();

        // Keep Step 4 locked until Proceed button is clicked
        $('#step-4-actions').removeClass('active').css({ 'opacity': '0.5', 'pointer-events': 'none' });

        var $grid = $('#season-episodes-grid');
        $grid.empty();

        // Check All checkbox unchecked by default on load
        $('#check-all-episodes').prop('checked', false);

        for (var ep = 1; ep <= count; ep++) {
            var sStr = seasonNum < 10 ? '0' + seasonNum : seasonNum;
            var eStr = ep < 10 ? '0' + ep : ep;
            var checkboxHtml = '<div class="episode-checkbox-card" style="display:flex; align-items:center; gap:8px; background:#ffffff; border:1px solid #cbd5e1; padding:10px 12px; border-radius:8px; box-shadow:0 1px 3px rgba(0,0,0,0.02); cursor:pointer;">' +
                '<input type="checkbox" class="sync-episode-checkbox" data-season="' + seasonNum + '" data-episode="' + ep + '" style="border:1px solid #cbd5e1; border-radius:4px; width:16px; height:16px; margin:0; cursor:pointer;">' +
                '<span style="font-size:12px; font-weight:700; color:#1e293b; font-family:inherit; user-select:none;">S' + sStr + ' E' + eStr + '</span>' +
                '</div>';
            $grid.append(checkboxHtml);
        }
    });

    // Check All episodes checker logic
    $(document).on('change', '#check-all-episodes', function () {
        var isChecked = $(this).is(':checked');
        $('.sync-episode-checkbox').prop('checked', isChecked).trigger('change');
    });

    // Proceed to Step 4 click logic: validation, unlock Step 4 and smooth scroll down
    $(document).on('click', '#proceed-to-step-4-btn', function (e) {
        e.preventDefault();
        var checkedCount = $('.sync-episode-checkbox:checked').length;
        if (checkedCount === 0) {
            sunplexNotify('Please select/check at least one episode first!', 'warning');
            return;
        }

        // Collect and display the checked episodes as pills in Step 4 Preview Area
        var $previewContainer = $('#selected-episodes-list-badge-container');
        $previewContainer.empty();

        $('.sync-episode-checkbox:checked').each(function () {
            var s = $(this).data('season');
            var eNum = $(this).data('episode');
            var sStr = s < 10 ? '0' + s : s;
            var eStr = eNum < 10 ? '0' + eNum : eNum;
            var label = 'S' + sStr + ' E' + eStr;

            var badgeHtml = '<span style="background:#dcfce7; color:#15803d; border:1px solid #bbf7d0; font-size:11px; font-weight:700; font-family:inherit; padding:4px 8px; border-radius:6px; display:inline-flex; align-items:center;">' + label + '</span>';
            $previewContainer.append(badgeHtml);
        });

        $('#selected-episodes-count-badge').text(checkedCount);
        $('#selected-episodes-preview-step4').fadeIn();

        // Unlock Step 4 Actions
        $('#step-4-actions').addClass('active').css({ 'opacity': '1', 'pointer-events': 'auto' });

        // Native scrollIntoView for flawless viewport scrolling across all themes
        var step4 = document.getElementById('step-4-actions');
        if (step4) {
            step4.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        // Fallback jQuery animation
        var offset = $("#step-4-actions").offset();
        if (offset) {
            $('html, body').animate({
                scrollTop: offset.top - 120
            }, 600);
        }
    });

    // Toggle active state when card is clicked
    $(document).on('click', '.episode-checkbox-card', function (e) {
        if ($(e.target).is('input[type="checkbox"]')) {
            return; // Let native checkbox change handler trigger
        }
        var $cb = $(this).find('.sync-episode-checkbox');
        $cb.prop('checked', !$cb.is(':checked')).trigger('change');
    });

    // Synchronize the checked class state automatically!
    $(document).on('change', '.sync-episode-checkbox', function () {
        var $card = $(this).closest('.episode-checkbox-card');
        if ($(this).is(':checked')) {
            $card.addClass('is-checked');
        } else {
            $card.removeClass('is-checked');
        }
    });

    // ── JW Player Local Mirror Manager ──
    var jwFiles = [];
    var jwOmidFiles = ['omid-session-client-v1.js', 'omweb-v1.js'];
    var jwTargetVersion = '';
    var jwDetectedOmid = null;
    var jwQueue = [];
    var jwTotalFiles = 0;
    var jwDownloadedCount = 0;
    var jwIsOmidPhase = false;

    // Check for updates
    $('#jw-check-update-btn').on('click', function (e) {
        e.preventDefault();
        var $btn = $(this);
        $btn.html('<span class="dashicons dashicons-update spin" style="font-size:16px; width:16px; height:16px; display:inline-flex; align-items:center; justify-content:center; line-height:1; margin:0;"></span> Checking...').prop('disabled', true);

        $.post(sunplex_ajax.ajax_url, {
            action: 'sunplex_check_jw_version',
            nonce: sunplex_ajax.nonce
        }, function (res) {
            if (res.success) {
                var data = res.data;
                jwFiles = data.files;
                jwTargetVersion = data.latest_version;

                $('#jw-latest-version-lbl').text(jwTargetVersion).css('color', '#22c55e');
                $('#jw-target-version-input').val(jwTargetVersion);
                
                var $dlBtn = $('#jw-download-update-btn');
                if (data.has_update) {
                    $dlBtn.html('<span class="dashicons dashicons-download" style="font-size:16px; width:16px; height:16px; display:inline-flex; align-items:center; justify-content:center; line-height:1; margin:0;"></span> Download & Install Update (' + jwTargetVersion + ')');
                    $dlBtn.css({ 'display': 'inline-flex', 'background': '#fb4c01', 'border-color': '#fb4c01' });
                    sunplexNotify('New JW Player version ' + jwTargetVersion + ' is available!', 'success');
                } else {
                    $dlBtn.html('<span class="dashicons dashicons-download" style="font-size:16px; width:16px; height:16px; display:inline-flex; align-items:center; justify-content:center; line-height:1; margin:0;"></span> Reinstall Current Version (' + jwTargetVersion + ')');
                    $dlBtn.css({ 'display': 'inline-flex', 'background': '#64748b', 'border-color': '#64748b' });
                    sunplexNotify('You already have the latest JW Player version (' + jwTargetVersion + ').', 'info');
                }
            } else {
                sunplexNotify(res.data || 'Failed to check for updates.', 'error');
            }
            $btn.html('<span class="dashicons dashicons-update" style="font-size:16px; width:16px; height:16px; display:inline-flex; align-items:center; justify-content:center; line-height:1; margin:0;"></span> Check for Updates').prop('disabled', false);
        }).fail(function () {
            sunplexNotify('Server error checking version.', 'error');
            $btn.html('<span class="dashicons dashicons-update" style="font-size:16px; width:16px; height:16px; display:inline-flex; align-items:center; justify-content:center; line-height:1; margin:0;"></span> Check for Updates').prop('disabled', false);
        });
    });

    // Global variable to store selected CDN base URL
    var jwCdnBase = 'https://ssl.p.jwpcdn.com';

    // Download and sync files
    $('#jw-download-update-btn').on('click', function (e) {
        e.preventDefault();
        var $btn = $(this);
        
        var inputVersion = $('#jw-target-version-input').val().trim();
        if (!inputVersion) {
            sunplexNotify('Please enter a target version to download.', 'warning');
            return;
        }
        
        jwTargetVersion = inputVersion;
        jwCdnBase = 'https://ssl.p.jwpcdn.com';
        
        $btn.prop('disabled', true);
        $('#jw-check-update-btn').prop('disabled', true);
        
        var $progressCard = $('#jw-update-progress-card');
        var $log = $('#jw-progress-log');
        
        $progressCard.fadeIn();
        $log.html('<div style="color:#38bdf8;">[system] Starting download queue for JW Player ' + jwTargetVersion + '...</div>');
        
        // Reset states
        if (jwFiles.length === 0) {
            // Fallback default files list if update check was not run first
            jwFiles = [
                "bidding.js", "dai.js", "freewheel.js", "gapro.js", "googima.js",
                "jwplayer.amp.js", "jwplayer.controls.js", "jwplayer.controls.tizen.js",
                "jwplayer.core.controls.html5.js", "jwplayer.core.controls.js",
                "jwplayer.core.controls.polyfills.html5.js", "jwplayer.core.controls.polyfills.js",
                "jwplayer.core.js", "jwplayer.js", "jwplayer.stats.js", "jwpsrv.js",
                "polyfills.intersection-observer.js", "polyfills.webvtt.js",
                "provider.airplay.js", "provider.cast.js", "provider.hlsjs.js",
                "provider.html5.js", "provider.shaka.js", "related.js", "vast.js",
                "vttparser.js", "interactive.js", "keepWatching.js", "cnx.js", "ssai.js"
            ];
        }
        jwQueue = jwFiles.slice();
        jwTotalFiles = jwQueue.length;
        jwDownloadedCount = 0;
        jwDetectedOmid = null;
        jwIsOmidPhase = false;
        
        updateJwProgress(0, 'Downloading core player files...');
        downloadNextJwFile();
    });

    function updateJwProgress(percent, status) {
        $('#jw-progress-bar-fill, #jw-bar-fill').css('width', percent + '%');
        $('#jw-progress-percent-lbl').text(Math.round(percent) + '%');
        if (status) {
            $('#jw-progress-status-lbl').text(status);
        }
    }

    function logJwMessage(msg, type) {
        var color = '#94a3b8'; // Default gray
        if (type === 'success') color = '#22c55e'; // Green
        if (type === 'error') color = '#ef4444'; // Red
        if (type === 'warning') color = '#eab308'; // Yellow
        if (type === 'system') color = '#38bdf8'; // Light blue
        
        var $log = $('#jw-progress-log');
        $log.append('<div style="color:' + color + ';">' + msg + '</div>');
        
        // Auto scroll to bottom
        $log.scrollTop($log[0].scrollHeight);
    }

    function downloadNextJwFile() {
        if (jwQueue.length === 0) {
            // Check if we need to enter OMID phase
            if (jwDetectedOmid && !jwIsOmidPhase) {
                logJwMessage('[system] Core player files downloaded. Starting OMID (' + jwDetectedOmid + ') file queue...', 'system');
                jwIsOmidPhase = true;
                jwQueue = jwOmidFiles.slice();
                jwTotalFiles += jwQueue.length;
                updateJwProgress((jwDownloadedCount / jwTotalFiles) * 100, 'Downloading OMID files...');
                downloadNextJwFile();
            } else {
                // Finalize the update
                logJwMessage('[system] All files downloaded. Finalizing settings...', 'system');
                updateJwProgress(99, 'Saving version settings...');
                
                $.post(sunplex_ajax.ajax_url, {
                    action: 'sunplex_finalize_jw_update',
                    nonce: sunplex_ajax.nonce,
                    version: jwTargetVersion
                }, function (res) {
                    if (res.success) {
                        updateJwProgress(100, 'Update Complete!');
                        logJwMessage('[success] JW Player successfully mirrored locally to version ' + jwTargetVersion + '!', 'success');
                        $('#jw-current-version-lbl').text(jwTargetVersion);
                        sunplexNotify('JW Player successfully updated to ' + jwTargetVersion + '!', 'success');
                        setTimeout(function() {
                            $('#jw-audit-health-btn').trigger('click');
                        }, 500);
                    } else {
                        logJwMessage('[error] Finalization failed: ' + (res.data || 'Unknown error'), 'error');
                        sunplexNotify('Finalization failed.', 'error');
                    }
                    $('#jw-check-update-btn').prop('disabled', false);
                    $('#jw-download-update-btn').prop('disabled', false);
                }).fail(function () {
                    logJwMessage('[error] Finalization AJAX request failed.', 'error');
                    sunplexNotify('Finalization failed.', 'error');
                    $('#jw-check-update-btn').prop('disabled', false);
                    $('#jw-download-update-btn').prop('disabled', false);
                });
            }
            return;
        }

        var fileName = jwQueue.shift();
        var fileType = jwIsOmidPhase ? 'omid' : 'player';
        
        logJwMessage('[downloading] ' + fileName + ' ...', 'default');
        
        $.post(sunplex_ajax.ajax_url, {
            action: 'sunplex_download_jw_file',
            nonce: sunplex_ajax.nonce,
            version: jwTargetVersion,
            file_type: fileType,
            file_name: fileName,
            omid_version: jwDetectedOmid || '1.4.12',
            cdn_base: jwCdnBase
        }, function (res) {
            jwDownloadedCount++;
            var percent = (jwDownloadedCount / jwTotalFiles) * 100;
            
            if (res.success) {
                var data = res.data;
                if (data.skipped) {
                    logJwMessage('[skipped] ' + fileName + ' - ' + data.message, 'warning');
                } else {
                    logJwMessage('[success] ' + fileName + ' - Downloaded & Domain Hijacked', 'success');
                }
                
                if (data.detected_omid) {
                    jwDetectedOmid = data.detected_omid;
                    logJwMessage('[system] Parsed OMID Version from vast.js: v' + jwDetectedOmid, 'system');
                }
            } else {
                logJwMessage('[error] ' + fileName + ' - ' + (res.data || 'Download failed'), 'error');
            }
            
            updateJwProgress(percent);
            
            // Set 150ms timeout between files to keep UI smooth and prevent connection flooding
            setTimeout(downloadNextJwFile, 150);
        }).fail(function () {
            jwDownloadedCount++;
            var percent = (jwDownloadedCount / jwTotalFiles) * 100;
            logJwMessage('[error] ' + fileName + ' - AJAX request failed', 'error');
            updateJwProgress(percent);
            
            setTimeout(downloadNextJwFile, 150);
        });
    }

    // Activate local version switching
    $('#jw-activate-local-btn').on('click', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var selectedVersion = $('#jw-local-version-select').val();
        
        if (!selectedVersion) {
            sunplexNotify('No local version selected.', 'warning');
            return;
        }
        
        $btn.text('Activating...').prop('disabled', true);
        
        $.post(sunplex_ajax.ajax_url, {
            action: 'sunplex_finalize_jw_update',
            nonce: sunplex_ajax.nonce,
            version: selectedVersion
        }, function (res) {
            if (res.success) {
                sunplexNotify('JW Player active version switched to ' + selectedVersion + '!', 'success');
                setTimeout(function () {
                    window.location.reload();
                }, 1000);
            } else {
                sunplexNotify(res.data || 'Failed to activate selected version.', 'error');
                $btn.text('Activate').prop('disabled', false);
            }
        }).fail(function () {
            sunplexNotify('AJAX error activating version.', 'error');
            $btn.text('Activate').prop('disabled', false);
        });
    });

    // Audit files health logic
    $('#jw-audit-health-btn').on('click', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var activeVersion = $('#jw-current-version-lbl').text().trim();
        
        if (!activeVersion || activeVersion === 'Unknown' || activeVersion === '') {
            return;
        }

        $btn.find('.dashicons-update').css('animation', 'spin 1.2s linear infinite');
        $btn.prop('disabled', true);
        
        $('#jw-health-badge').css({
            'background': 'rgba(148, 163, 184, 0.08)',
            'border-color': 'rgba(148, 163, 184, 0.15)'
        });
        $('#jw-health-badge-dot').css('background', '#94a3b8');
        $('#jw-health-status-lbl').css('color', '#475569').text('Checking...');

        $.post(sunplex_ajax.ajax_url, {
            action: 'sunplex_audit_jw_files',
            nonce: sunplex_ajax.nonce,
            version: activeVersion
        }, function (res) {
            $btn.find('.dashicons-update').css('animation', 'none');
            $btn.prop('disabled', false);
            if (res.success) {
                var data = res.data;
                var totalFiles = data.total;
                var present = data.present;
                var missing = data.missing;
                
                if (data.status === 'Healthy') {
                    $('#jw-health-badge').css({
                        'background': 'rgba(34, 197, 94, 0.08)',
                        'border-color': 'rgba(34, 197, 94, 0.15)'
                    });
                    $('#jw-health-badge-dot').css('background', '#22c55e');
                    $('#jw-health-status-lbl')
                        .css('color', '#16a34a')
                        .text(present + '/' + totalFiles + ' Present (Healthy)');
                } else {
                    $('#jw-health-badge').css({
                        'background': 'rgba(239, 68, 68, 0.08)',
                        'border-color': 'rgba(239, 68, 68, 0.15)'
                    });
                    $('#jw-health-badge-dot').css('background', '#ef4444');
                    $('#jw-health-status-lbl')
                        .css('color', '#dc2626')
                        .text(present + '/' + totalFiles + ' (Corrupt)');
                    sunplexNotify('Warning: Mirror folder has missing files! Please sync again.', 'error');
                }
            } else {
                $('#jw-health-badge').css({
                    'background': 'rgba(239, 68, 68, 0.08)',
                    'border-color': 'rgba(239, 68, 68, 0.15)'
                });
                $('#jw-health-badge-dot').css('background', '#ef4444');
                $('#jw-health-status-lbl').css('color', '#dc2626').text('Audit failed');
            }
        }).fail(function () {
            $btn.find('.dashicons-update').css('animation', 'none');
            $btn.prop('disabled', false);
            $('#jw-health-badge').css({
                'background': 'rgba(239, 68, 68, 0.08)',
                'border-color': 'rgba(239, 68, 68, 0.15)'
            });
            $('#jw-health-badge-dot').css('background', '#ef4444');
            $('#jw-health-status-lbl').css('color', '#dc2626').text('Audit failed');
        });
    });

    // Auto-audit on load
    var initialVersion = $('#jw-current-version-lbl').text().trim();
    if (initialVersion && initialVersion !== 'Unknown' && initialVersion !== '') {
        setTimeout(function() {
            $('#jw-audit-health-btn').trigger('click');
        }, 100);
    }

    /* ── Feature 6: Duplicate Preview Before Import ── */
    var spDupPendingCallback = null;

    // Inject duplicate modal into page (once)
    if (!$('#sp-dup-modal').length) {
        $('body').append(
            '<div id="sp-dup-modal" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,0.7);z-index:99999;align-items:center;justify-content:center;">' +
            '<div style="background:#fff;border-radius:16px;padding:28px;max-width:440px;width:90%;box-shadow:0 20px 40px rgba(0,0,0,0.2);">' +
            '<h3 style="margin:0 0 12px;font-size:17px;color:#0f172a;font-family:inherit;font-weight:700;">⚠️ Duplicate Found</h3>' +
            '<p id="sp-dup-msg" style="font-size:13px;color:#334155;margin:0 0 18px;"></p>' +
            '<div style="display:flex;gap:10px;flex-wrap:wrap;">' +
            '<a id="sp-dup-edit-link" href="#" target="_blank" class="button" style="border-radius:8px;font-size:12px;font-weight:600;background:#f1f5f9;border-color:#cbd5e1;color:#0f172a;">Edit Existing</a>' +
            '<button id="sp-dup-update-btn" class="button button-primary" style="border-radius:8px;font-size:12px;font-weight:600;background:#fb4c01;border-color:#fb4c01;color:#fff;">Update Existing</button>' +
            '<button id="sp-dup-skip-btn" class="button" style="border-radius:8px;font-size:12px;font-weight:600;">Skip</button>' +
            '<button id="sp-dup-cancel-btn" class="button" style="border-radius:8px;font-size:12px;font-weight:600;color:#ef4444;border-color:#fca5a5;">Cancel</button>' +
            '</div></div></div>'
        );
    }

    function spCheckDuplicate(tmdbId, postType, onNoDuplicate, onUpdate) {
        $.post(sunplex_ajax.ajax_url, {
            action: 'sunplex_check_duplicate',
            nonce: sunplex_ajax.nonce,
            tmdb_id: tmdbId,
            post_type: postType || 'movies'
        }, function(res) {
            if (res.success && res.data.duplicate) {
                var d = res.data;
                $('#sp-dup-msg').html(
                    '<strong>' + d.title + '</strong> already exists in your library.' +
                    '<br><span style="color:#64748b;font-size:12px;">Post ID: ' + d.post_id + ' &bull; Status: ' + d.status + '</span>'
                );
                $('#sp-dup-edit-link').attr('href', d.edit_url);
                $('#sp-dup-modal').css('display','flex');

                spDupPendingCallback = { noDup: onNoDuplicate, update: onUpdate };

                $('#sp-dup-update-btn').off('click').on('click', function() {
                    $('#sp-dup-modal').hide();
                    if (spDupPendingCallback && spDupPendingCallback.update) spDupPendingCallback.update(d);
                    spDupPendingCallback = null;
                });
                $('#sp-dup-skip-btn, #sp-dup-cancel-btn').off('click').on('click', function() {
                    $('#sp-dup-modal').hide();
                    spDupPendingCallback = null;
                });
            } else {
                if (onNoDuplicate) onNoDuplicate();
            }
        }).fail(function() {
            if (onNoDuplicate) onNoDuplicate();
        });
    }

    // Wrap the single-import button to check duplicates first
    $(document).on('click', '.single-import-btn', function() {
        var btn = $(this);
        if (btn.data('dup-checked')) { btn.data('dup-checked', false); return; }

        var movieData = btn.data('info');
        var tmdbId = movieData && movieData.id ? movieData.id : 0;
        if (!tmdbId) return;

        spCheckDuplicate(tmdbId, 'movies', function() {
            // No duplicate — proceed
            btn.data('dup-checked', true).trigger('click');
        }, function() {
            // User chose "Update Existing" — proceed anyway (backend handles dup_action=update)
            btn.data('dup-checked', true).trigger('click');
        });
    });

    /* ── Feature 4: Retry Failed Imports ── */
    var spFailedImports = [];

    // Collect failures from bulk import
    $(document).on('sp:import-failed', function(e, data) {
        spFailedImports.push(data);
        var $retryBtn = $('#sp-retry-failed-btn');
        if (!$retryBtn.length) {
            $('#progress-actions').append(
                '<button id="sp-retry-failed-btn" class="button" style="border-radius:8px;font-size:12px;font-weight:600;color:#f59e0b;border-color:#fde68a;margin-top:8px;">Retry Failed (<span id="sp-retry-count">' + spFailedImports.length + '</span>)</button>'
            );
        } else {
            $('#sp-retry-count').text(spFailedImports.length);
        }
    });

    $(document).on('click', '#sp-retry-failed-btn', function() {
        if (!spFailedImports.length) return;
        var queue = spFailedImports.slice();
        spFailedImports = [];
        $('#sp-retry-failed-btn').remove();

        var total = queue.length;
        var current = 0;
        $('#progress-results').html('').hide();
        $('#progress-actions').hide();
        $('#sunplex-progress-modal').show();

        function retryNext() {
            if (current >= total) {
                $('#progress-status').text('Retry Complete!');
                $('#progress-bar').css('background', '#fb4c01');
                $('#progress-actions').fadeIn();
                return;
            }
            var item = queue[current];
            current++;
            var percent = (current / total) * 100;
            $('#progress-bar').css('width', percent + '%');
            $('#progress-status').html('Retrying: <b>' + (item.title || 'Item') + '</b> (' + current + '/' + total + ')');

            $.ajax({
                url: sunplex_ajax.ajax_url,
                type: 'POST',
                data: item.payload,
                success: function(res) {
                    if (res && res.success) {
                        $('#progress-results').show().append('<div style="font-size:12px;padding:5px;border-bottom:1px solid #f1f5f9;">✅ ' + (item.title || 'Item') + ' — <a href="' + res.data.post_url + '" target="_blank">View</a></div>');
                    } else {
                        $('#progress-results').show().append('<div style="font-size:12px;color:#ef4444;padding:5px;">❌ ' + (item.title || 'Item') + ' — still failed</div>');
                    }
                    setTimeout(retryNext, 1500);
                },
                error: function() {
                    $('#progress-results').show().append('<div style="font-size:12px;color:#ef4444;padding:5px;">❌ ' + (item.title || 'Item') + ' — network error</div>');
                    setTimeout(retryNext, 1500);
                }
            });
        }
        retryNext();
    });

});
// end importer-script
