/* SunPlex Studio JS */
window.spSliders = window.spSliders || {
    ajaxUrl: '/wp-admin/admin-ajax.php',
    nonce: '',
    isLoggedIn: false,
    instantPlay: 'yes',
    lazyLoad: 'yes'
};
window.TR_MUTED = true; // Always start muted by default to prevent sudden sound autoplay
window.TR_VOL = parseInt(localStorage.getItem('sp_tr_vol') || '100');
window.trCache = {};
window.tabHtmlCache = {};


jQuery(document).ready(function() {
    if (typeof jQuery !== 'undefined' && jQuery.migrateMute !== undefined) {
        jQuery.migrateMute = true;
    }
    if (typeof spSliders !== 'undefined' && spSliders.instantPlay === 'yes') {
        jQuery('body').addClass('sp-instant-play');
    }
});

function ytCmd(iframe, cmd, args) {
    try { iframe.contentWindow.postMessage(JSON.stringify({ event: 'command', func: cmd, args: args || [] }), '*'); } catch (e) { }
}

function movePill($container) {
    var $active = $container.find('.tr-tab.active'),
        $pill = $container.find('.tr-pill');
    if ($active.length && $pill.length) {
        $pill.css({ left: $active.position().left, width: $active.outerWidth() });
    }
}

function updateVolUI($slider, val) {
    $slider.val(val);
    var p = (val - $slider.attr('min')) / ($slider.attr('max') - $slider.attr('min')) * 100;
    $slider.css('background', 'linear-gradient(to right, #fb4c01 ' + p + '%, rgba(255,255,255,0.2) ' + p + '%)');
}

function sunplex_handle_hover($item, owlSelector) {
    var $o = jQuery(owlSelector);
    if ($o.data('sunplexCarousel')) $o.data('sunplexCarousel').stop();

    var $oi = $item.closest('.owl-item');
    var stage = jQuery(owlSelector)[0].getBoundingClientRect(),
        item = $oi[0].getBoundingClientRect();
    var dir = (stage.right - item.right < item.width * 0.8) ? 'left' : 'right';

    $oi.css('z-index', 100);
    $item.addClass('tr-hovered tr-expand-' + dir);
    $item.closest('.tr-wrap').addClass('sp-has-hovered-card');

    var sibs = (dir === 'right') ? $oi.nextAll('.owl-item').find('.tr-item') : $oi.prevAll('.owl-item').find('.tr-item');
    sibs.addClass(dir === 'right' ? 'tr-push-right-full' : 'tr-push-left-full');

    var $bd = $item.find('.tr-card-bd');
    if ($bd.length && $bd.attr('data-src')) {
        $bd.attr('src', $bd.attr('data-src')).removeAttr('data-src');
    }
    var bg = $bd.attr('src') || $bd.attr('data-src') || '';
    $item.closest('.tr-wrap').find('.tr-ambient-bg').css('background-image', 'url(' + bg + ')');
    
    // 450ms delay for poster width expansion to complete before showing details
    $item.data('detailTimer', setTimeout(function() {
        if ($item.hasClass('tr-hovered')) {
            $item.addClass('tr-details-loaded');
        }
    }, 450));
    
    // Instant hover play for Global Trending slider (0ms delay) or when instantPlay is enabled
    var isTrending = $item.closest('.sp-trending-slider').length > 0;
    if (isTrending || spSliders.instantPlay === 'yes') {
        sunplex_load_trailer($item);
    } else {
        // Standard delay buffer (250ms) for other sliders to prevent accidental hover play
        $item.data('hoverTimer', setTimeout(function() {
            if ($item.hasClass('tr-hovered')) {
                sunplex_load_trailer($item);
            }
        }, 250));
    }
}

function sunplex_load_trailer($item) {
    var id = $item.data('id'), type = $item.data('type'), localKey = $item.data('trailer');

    // 1. Always prioritize the card's explicit data-trailer attribute
    if (localKey) { 
        if (id) window.trCache[id] = localKey; 
        sunplex_inject_trailer($item, localKey); 
        return; 
    }

    // 2. Check global cache only if a valid non-empty ID is present
    if (id && window.trCache[id]) { 
        sunplex_inject_trailer($item, window.trCache[id]); 
        return; 
    }

    if (!id) return;

    jQuery.post(spSliders.ajaxUrl, { action: 'sunplex_get_trailer', nonce: spSliders.nonce, id: id, type: type }, function (res) {
        if (res.success && res.data.trailer_key) {
            if (id) window.trCache[id] = res.data.trailer_key;
            if ($item.hasClass('tr-hovered')) sunplex_inject_trailer($item, res.data.trailer_key);
        }
    });
}

window.YT_loading = window.YT_loading || false;
function initHoverYTPlayer($iframe, onPlayingCallback) {
    if (window.YT && window.YT.Player) {
        new YT.Player($iframe[0], {
            events: {
                'onStateChange': function(event) {
                    if (event.data === 1) { // YT.PlayerState.PLAYING
                        onPlayingCallback();
                    }
                }
            }
        });
    } else {
        if (!window.YT_loading) {
            window.YT_loading = true;
            var tag = document.createElement('script');
            tag.src = "https://www.youtube.com/iframe_api";
            var firstScriptTag = document.getElementsByTagName('script')[0];
            firstScriptTag.parentNode.insertBefore(tag, firstScriptTag);
        }
        setTimeout(function() {
            initHoverYTPlayer($iframe, onPlayingCallback);
        }, 100);
    }
}

function sunplex_inject_trailer($item, key) {
    if (!key) return;
    if (typeof key === 'string') {
        key = key.replace(/[\[\]]/g, '').trim();
        var match = key.match(/(?:youtu\.be\/|youtube\.com\/(?:embed\/|v\/|watch\?v=|watch\?.+&v=))([\w-]{11})/);
        if (match && match[1]) key = match[1];
    }
    var $yw = $item.find('.tr-card-yt');
    
    // If trailer element already exists in DOM for this card, resume playback instantly!
    var $existing = $yw.find('iframe, video');
    if ($existing.length) {
        $yw.addClass('tr-yt-ready');
        var node = $existing[0];
        if (node.tagName.toLowerCase() === 'video') {
            node.currentTime = 0;
            node.volume = window.TR_MUTED ? 0 : window.TR_VOL / 100;
            node.muted = window.TR_MUTED;
            node.play();
        } else {
            ytCmd(node, 'playVideo');
            if (!window.TR_MUTED) {
                ytCmd(node, 'unMute');
                ytCmd(node, 'setVolume', [window.TR_VOL]);
            }
        }
        var $s = $item.find('.tr-vol-slider'); updateVolUI($s, window.TR_MUTED ? 0 : window.TR_VOL);
        return;
    }

    var isLocal = (key.indexOf('http') === 0 || key.indexOf('/') === 0 || key.indexOf('.mp4') !== -1);
    if (isLocal) {
        var $vid = jQuery('<video src="' + key + '" autoplay loop muted playsinline style="width:100%;height:100%;object-fit:cover;"></video>');
        $yw.html($vid).addClass('tr-yt-ready');
        var v = $vid[0]; v.volume = window.TR_MUTED ? 0 : window.TR_VOL / 100; v.muted = window.TR_MUTED;
    } else {
        var tStart = parseInt($item.data('trailer-start'), 10);
        var tEnd   = parseInt($item.data('trailer-end'), 10);

        var src = 'https://www.youtube.com/embed/' + key + '?autoplay=1&mute=' + (window.TR_MUTED ? 1 : 0) + '&controls=0&rel=0&showinfo=0&iv_load_policy=3&modestbranding=1&enablejsapi=1&playsinline=1';
        if (!isNaN(tStart) && tStart > 0) {
            src += '&start=' + tStart;
        }
        if (!isNaN(tEnd) && tEnd > 0) {
            src += '&end=' + tEnd;
        }
        var $ifr = jQuery('<iframe src="' + src + '" frameborder="0" allow="autoplay; encrypted-media"></iframe>');
        
        $yw.html($ifr).addClass('tr-yt-ready');
        
        initHoverYTPlayer($ifr, function() {
            if ($item.hasClass('tr-hovered')) {
                $yw.addClass('tr-yt-ready');
            }
        });

        var $s = $item.find('.tr-vol-slider'); updateVolUI($s, window.TR_MUTED ? 0 : window.TR_VOL);
        setTimeout(function () { ytCmd($ifr[0], 'setVolume', [window.TR_VOL]); }, 1000);
    }
}

function sunplex_reset_card($item, owlSelector) {
    clearTimeout($item.data('hoverTimer'));
    clearTimeout($item.data('detailTimer'));
    $item.removeClass('tr-hovered tr-details-loaded tr-expand-left tr-expand-right');
    jQuery('.tr-item').removeClass('tr-push-left-full tr-push-right-full');
    $item.closest('.tr-wrap').removeClass('sp-has-hovered-card');
    
    setTimeout(function () {
        if (!$item.hasClass('tr-hovered')) {
            $item.closest('.owl-item').css('z-index', '');
            var $yw = $item.find('.tr-card-yt');
            $yw.removeClass('tr-yt-ready');
            
            var $media = $yw.find('iframe, video');
            if ($media.length) {
                var node = $media[0];
                if (node.tagName.toLowerCase() === 'video') {
                    node.pause();
                } else {
                    ytCmd(node, 'pauseVideo');
                }
            }

            var $o = jQuery(owlSelector);
            if (!$o.find('.tr-item.tr-hovered').length) {
                var customSpeed = $o.data('spAutoplaySpeed') || 10000;
                $o.trigger('sunplexCarousel.play', customSpeed);
            }
        }
    }, 200);
}

function sunplex_preload_all_trailers($wrap) {
    return;
}

function spSlidersInit(wrapSelector, owlSelector, speed, itemsCount, mode) {
    var $wrap = jQuery(wrapSelector);
    var $o = jQuery(owlSelector);
    $o.data('spAutoplaySpeed', speed); // Save custom autoplay speed for hover reset
    var initialized = false;

    function setH() {
        $o.find('.owl-item').each(function () {
            var w = jQuery(this).width();
            if (w) jQuery(this).find('.tr-poster-wrap').css('height', Math.floor(w * 1.48));
        });
        // Instant image recovery to prevent cached opacity: 0 bugs
        $o.find('.tr-poster-img').each(function() {
            if (this.complete || this.naturalWidth > 0) {
                jQuery(this).addClass('loaded');
            }
        });
    }

    function initSliderNow() {
        if (initialized) return;
        initialized = true;

        $o.sunplexCarousel({
            items: itemsCount,
            itemsCustom: [[0, 3], [480, 3], [768, 4], [1024, 5], [1280, itemsCount]],
            navigation: false,
            pagination: false,
            autoPlay: false,
            stopOnHover: false,
            mouseDrag: true,
            touchDrag: true,
            afterInit: function() {
                setH();
                setTimeout(setH, 100);
                setTimeout(setH, 300);
            },
            afterUpdate: function() {
                setH();
                setTimeout(setH, 100);
                setTimeout(setH, 300);
            }
        });

        // Modern On-Screen Autoplay Controller (starts 2s after entering screen, pauses offscreen!)
        if (window.IntersectionObserver) {
            var autoplayObserver = new IntersectionObserver(function(entries) {
                entries.forEach(function(entry) {
                    if (entry.isIntersecting) {
                        var timer = setTimeout(function() {
                            $o.trigger('sunplexCarousel.play', speed);
                        }, 2000);
                        $o.data('spViewportAutoplayTimer', timer);
                    } else {
                        clearTimeout($o.data('spViewportAutoplayTimer'));
                        $o.trigger('sunplexCarousel.stop');
                    }
                });
            }, { threshold: 0.1 });
            if ($wrap.length) {
                autoplayObserver.observe($wrap[0]);
            }
        } else {
            setTimeout(function() {
                $o.trigger('sunplexCarousel.play', speed);
            }, 2000);
        }

        jQuery(window).on('resize', function() {
            setH();
            setTimeout(setH, 100);
            setTimeout(setH, 300);
        });
        setH();
        setTimeout(setH, 150);
        setTimeout(setH, 500);

        setTimeout(function () { movePill($wrap); }, 400);

        // Preload all trailers immediately in the background
        sunplex_preload_all_trailers($wrap);
    }

    // Dynamic Off-Screen Lazy Loading Observer
    if (window.IntersectionObserver && spSliders.lazyLoad === 'yes') {
        var observer = new IntersectionObserver(function(entries) {
            entries.forEach(function(entry) {
                if (entry.isIntersecting) {
                    initSliderNow();
                    observer.unobserve(entry.target);
                }
            });
        }, { rootMargin: '250px 0px' });
        
        if ($wrap.length) {
            observer.observe($wrap[0]);
        }
    } else {
        initSliderNow();
    }

    $wrap.find('.tr-prev').click(function () { $o.trigger('sunplexCarousel.prev'); });
    $wrap.find('.tr-next').click(function () { $o.trigger('sunplexCarousel.next'); });

    $wrap.on('mouseenter', '.tr-item', function () {
        var $item = jQuery(this);
        // Skip hover expand on touch devices — prevents iPhone freeze on menu tap
        if (window.innerWidth > 768 && !('ontouchstart' in window)) {
            clearTimeout($item.data('spHoverTimer'));
            clearTimeout($item.data('spLeaveTimer'));

            var $active = $wrap.find('.tr-item.tr-hovered');
            var delay = $active.length ? 250 : 180; // 250ms switch delay, 180ms fresh entry

            var timer = setTimeout(function() {
                if ($item.is(':hover')) {
                    $wrap.find('.tr-item.tr-hovered').each(function() {
                        if (this !== $item[0]) {
                            sunplex_reset_card(jQuery(this), owlSelector);
                        }
                    });
                    sunplex_handle_hover($item, owlSelector);
                }
            }, delay);
            $item.data('spHoverTimer', timer);
        }
    });
    $wrap.on('mouseleave', '.tr-item', function () {
        var $item = jQuery(this);
        if (window.innerWidth > 768 && !('ontouchstart' in window)) {
            clearTimeout($item.data('spHoverTimer'));
            clearTimeout($item.data('spLeaveTimer'));

            var timer = setTimeout(function() {
                if (!$item.is(':hover')) {
                    sunplex_reset_card($item, owlSelector);
                }
            }, 150);
            $item.data('spLeaveTimer', timer);
        }
    });

    $wrap.find('.tr-tab').click(function () {
        var $t = jQuery(this), val = $t.data('val');
        if ($t.hasClass('active')) return;

        $wrap.find('.tr-tab').removeClass('active');
        $t.addClass('active');
        movePill($wrap);
        $wrap.find('.tr-loader').fadeIn(100);
        $o.css('opacity', '0.1');

        var cacheKey = mode + '_' + val + '_' + ($wrap.data('rank') || '') + '_' + ($wrap.data('quality') || '') + '_' + ($wrap.data('badge') || '');

        function renderSliderData(htmlData) {
            var inst = $o.data('sunplexCarousel');
            if (inst) inst.destroy();
            $o.html(htmlData).css('opacity', '1').sunplexCarousel({
                items: itemsCount,
                itemsCustom: [[0, 3], [480, 3], [768, 4], [1024, 5], [1280, itemsCount]],
                navigation: false,
                pagination: false,
                autoPlay: false,
                stopOnHover: false,
                mouseDrag: true,
                touchDrag: true,
                afterInit: function() {
                    setH();
                    setTimeout(setH, 100);
                    setTimeout(setH, 300);
                    setTimeout(setH, 600);
                },
                afterUpdate: function() {
                    setH();
                    setTimeout(setH, 100);
                    setTimeout(setH, 300);
                }
            });

            // Start auto-scroll after a 2-second delay once the tab content is loaded
            setTimeout(function() {
                $o.trigger('sunplexCarousel.play', speed);
            }, 2000);
            setH();
            setTimeout(setH, 150);
            setTimeout(setH, 500);
            $wrap.find('.tr-loader').fadeOut(200);

            // Preload all trailers in background for newly loaded tab
            sunplex_preload_all_trailers($wrap);

            // Apply translation immediately on newly enqueued AJAX slider tab contents
            if (typeof window.spApplyLocalUITranslation !== 'undefined') {
                var currentLang = localStorage.getItem('sp_selected_lang') || 'en';
                window.spApplyLocalUITranslation(currentLang, $o);
            }
        }

        if (window.tabHtmlCache[cacheKey]) {
            renderSliderData(window.tabHtmlCache[cacheKey]);
            return;
        }

        jQuery.post(spSliders.ajaxUrl, {
            action: 'sunplex_slider_tab',
            nonce: spSliders.nonce,
            mode: mode,
            val: val,
            rank: $wrap.data('rank') === 'yes',
            quality: $wrap.data('quality') === 'yes',
            badge: $wrap.data('badge')
        }, function (res) {
            if (res.success) {
                window.tabHtmlCache[cacheKey] = res.data;
                renderSliderData(res.data);
            }
        });
    });
}

// Global Event Handlers
jQuery(document).on('click', '.tr-mute', function (e) {
    e.stopPropagation(); window.TR_MUTED = !window.TR_MUTED;
    localStorage.setItem('sp_tr_muted', window.TR_MUTED);
    var $btn = jQuery(this), $slider = $btn.siblings('.tr-vol-container').find('.tr-vol-slider');
    jQuery('.tr-item.tr-hovered').each(function () {
        var $yw = jQuery(this).find('.tr-card-yt'), ifr = $yw.find('iframe')[0], vid = $yw.find('video')[0];
        if (ifr) ytCmd(ifr, window.TR_MUTED ? 'mute' : 'unMute');
        if (vid) { vid.muted = window.TR_MUTED; vid.volume = window.TR_MUTED ? 0 : window.TR_VOL / 100; }
    });
    jQuery('.tr-mute .tr-ic-m').toggle(window.TR_MUTED);
    jQuery('.tr-mute .tr-ic-u').toggle(!window.TR_MUTED);
    updateVolUI($slider, window.TR_MUTED ? 0 : window.TR_VOL);
});

jQuery(document).on('input', '.tr-vol-slider', function (e) {
    e.stopPropagation();
    var vol = jQuery(this).val();
    window.TR_VOL = vol;
    localStorage.setItem('sp_tr_vol', vol);
    if (vol > 0) {
        window.TR_MUTED = false;
        jQuery('.tr-mute .tr-ic-m').hide();
        jQuery('.tr-mute .tr-ic-u').show();
    } else {
        window.TR_MUTED = true;
        jQuery('.tr-mute .tr-ic-m').show();
        jQuery('.tr-mute .tr-ic-u').hide();
    }
    localStorage.setItem('sp_tr_muted', window.TR_MUTED);
    updateVolUI(jQuery(this), vol);
    jQuery('.tr-item.tr-hovered').each(function () {
        var $yw = jQuery(this).find('.tr-card-yt'), ifr = $yw.find('iframe')[0], vid = $yw.find('video')[0];
        if (ifr) { ytCmd(ifr, 'setVolume', [vol]); ytCmd(ifr, vol > 0 ? 'unMute' : 'mute'); }
        if (vid) { vid.volume = vol / 100; vid.muted = (vol == 0); }
    });
});

jQuery(document).on('click', '.tr-request-btn', function (e) {
    e.preventDefault(); e.stopPropagation();
    var $btn = jQuery(this), id = $btn.data('id'), type = $btn.data('type'), nonce = $btn.data('nonce');
    if ($btn.hasClass('requested')) return;
    $btn.addClass('requesting').css('opacity', '0.5');
    jQuery.post(spSliders.ajaxUrl, { action: 'dbmovies_post_requests', id: id, type: type, nonce: nonce }, function () {
        $btn.removeClass('requesting').addClass('requested').css('opacity', '1').html('<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>');
        $btn.delay(600).fadeOut(400);
    });
});

// Shimmer load recovery for cached/lazy loaded images (Runs instantly on DOM ready and load)
jQuery(document).ready(function() {
    jQuery('.tr-poster-img').each(function() {
        if (this.complete || this.naturalWidth > 0) {
            jQuery(this).addClass('loaded');
        }
    });
});
jQuery(window).on('load', function() {
    jQuery('.tr-poster-img').each(function() {
        if (this.complete || this.naturalWidth > 0) {
            jQuery(this).addClass('loaded');
        }
    });
});

/* ── Premium Bilingual Page Translation Controller ── */
(function($) {
    var spTranslateRetries = 0;

    /**
     * Programmatically triggers Google Translate page-wide translation by updating and dispatching
     * a change event on Google's hidden selector element (.goog-te-combo).
     */
    function spTriggerGoogleTranslate(langCode) {
        var $combo = $('.goog-te-combo');
        if ($combo.length) {
            console.log("[SunPlex Translate] Found Google combo box. Translating to:", langCode);
            var targetVal = (langCode === 'en') ? '' : langCode;
            
            // Check if 'en' is used instead of empty string in some widget configurations
            if (langCode === 'en' && !$combo.find('option[value=""]').length && $combo.find('option[value="en"]').length) {
                targetVal = 'en';
            }

            $combo.val(targetVal);

            // Dispatch standard HTMLEvents change
            try {
                $combo[0].dispatchEvent(new Event('change', { bubbles: true, cancelable: true }));
            } catch (e) {
                console.error("[SunPlex Translate] Native event dispatch failed:", e);
            }

            // Trigger jQuery change event just in case
            $combo.trigger('change');
        } else {
            console.log("[SunPlex Translate] Google Translate selector not found yet. Retrying... (" + spTranslateRetries + "/20)");
            if (spTranslateRetries < 20) { // Retry for up to 3 seconds (was 18s — caused iOS main-thread congestion)
                spTranslateRetries++;
                setTimeout(function() {
                    spTriggerGoogleTranslate(langCode);
                }, 150);
            } else {
                console.warn("[SunPlex Translate] Google Translate selector did not load within 3 seconds.");
            }
        }
    }

    /**
     * Local UI dictionary translation fallback. Used as a safe backup
     * if Google Translate script fails to load due to offline status or network blocking.
     */
    var spTranslationDictionary = {
        'bn': {
            'Watch Now': 'এখনই দেখুন',
            'Play Trailer': 'ট্রেইলার দেখুন',
            'More Info': 'আরও তথ্য',
            'Loading...': 'লোড হচ্ছে...',
            'Loading Trailer...': 'ট্রেইলার লোড হচ্ছে...',
            'Coming Soon': 'আসছে',
            'Movies': 'চলচ্চিত্র',
            'TV Shows': 'টিভি শো',
            'Today': 'আজ',
            'This Week': 'এই সপ্তাহ',
            'Starring:': 'অভিনয়ে:',
            'Movie': 'চলচ্চিত্র',
            'TV Show': 'টিভি শো',
            'Unknown': 'অজানা'
        },
        'en': {
            'Watch Now': 'Watch Now',
            'Play Trailer': 'Play Trailer',
            'More Info': 'More Info',
            'Loading...': 'Loading...',
            'Loading Trailer...': 'Loading Trailer...',
            'Coming Soon': 'Coming Soon',
            'Movies': 'Movies',
            'TV Shows': 'TV Shows',
            'Today': 'Today',
            'This Week': 'This Week',
            'Starring:': 'Starring:',
            'Movie': 'Movie',
            'TV Show': 'TV Show',
            'Unknown': 'Unknown'
        }
    };

    // Read persisted API translation cache from localStorage
    window.spTranslationCache = JSON.parse(localStorage.getItem('sp_translation_cache') || '{}');

    /**
     * Translates a single DOM node's text content dynamically using a high-speed
     * public Google Translate single endpoint without requiring API keys.
     */
    function spTranslateTextNode($el, originalText, lang) {
        if (!originalText) return;

        if (lang === 'en') {
            var orig = $el.data('sp-orig-text');
            if (orig) $el.text(orig);
            return;
        }

        // Save original English text first if not already saved
        if (!$el.data('sp-orig-text')) {
            $el.data('sp-orig-text', originalText);
        }

        // Check translation cache first (0ms load)
        if (window.spTranslationCache[originalText]) {
            $el.text(window.spTranslationCache[originalText]);
            return;
        }

        var url = "https://translate.googleapis.com/translate_a/single?client=gtx&sl=en&tl=bn&dt=t&q=" + encodeURIComponent(originalText);
        
        $.getJSON(url, function(data) {
            if (data && data[0] && data[0][0] && data[0][0][0]) {
                var translated = data[0][0][0];
                window.spTranslationCache[originalText] = translated;
                localStorage.setItem('sp_translation_cache', JSON.stringify(window.spTranslationCache));
                
                // Confirm user is still on Bangla state when callback returns
                if (localStorage.getItem('sp_selected_lang') === 'bn') {
                    $el.text(translated);
                }
            }
        }).fail(function() {
            console.warn("[SunPlex Translate] API Translation failed for:", originalText);
        });
    }

    /**
     * Translates horizontal banner movie casts, bypassing inline <strong> tags.
     */
    function spTranslateCastNode($el, lang) {
        var $strong = $el.find('strong');
        if (!$strong.length) return;

        var actorsText = $el.contents().filter(function() {
            return this.nodeType === 3;
        }).text().trim();

        // Strip colons or extra spaces
        actorsText = actorsText.replace(/^:\s*/, '');
        if (!actorsText) return;

        if (lang === 'en') {
            var orig = $el.data('sp-orig-cast');
            if (orig) {
                $el.html('<strong>Starring:</strong> ' + orig);
            }
            return;
        }

        if (!$el.data('sp-orig-cast')) {
            $el.data('sp-orig-cast', actorsText);
        }

        var cached = window.spTranslationCache[actorsText];
        if (cached) {
            $el.html('<strong>অভিনয়ে:</strong> ' + cached);
            return;
        }

        var url = "https://translate.googleapis.com/translate_a/single?client=gtx&sl=en&tl=bn&dt=t&q=" + encodeURIComponent(actorsText);
        $.getJSON(url, function(data) {
            if (data && data[0] && data[0][0] && data[0][0][0]) {
                var translated = data[0][0][0];
                window.spTranslationCache[actorsText] = translated;
                localStorage.setItem('sp_translation_cache', JSON.stringify(window.spTranslationCache));
                
                if (localStorage.getItem('sp_selected_lang') === 'bn') {
                    $el.html('<strong>অভিনয়ে:</strong> ' + translated);
                }
            }
        });
    }

    function spApplyLocalUITranslation(lang, $targetContainer) {
        var $scope = $targetContainer || $('body');
        var dict = spTranslationDictionary[lang];
        if (!dict) return;
        
        // Translate buttons, badges, spans
        $scope.find('.sp-main-watch span, .sp-play-trailer span, .sp-main-info span').each(function() {
            var $t = $(this);
            var text = $t.text().trim();
            for (var key in dict) {
                var prevLang = (lang === 'bn') ? 'en' : 'bn';
                if (text === key || text === spTranslationDictionary[prevLang][key]) {
                    $t.text(dict[key]);
                    break;
                }
            }
        });
        
        // Translate Coming Soon tab pills
        $scope.find('.tr-tab').each(function() {
            var $t = $(this);
            var text = $t.text().trim();
            for (var key in dict) {
                var prevLang = (lang === 'bn') ? 'en' : 'bn';
                if (text === key || text === spTranslationDictionary[prevLang][key]) {
                    $t.text(dict[key]);
                    break;
                }
            }
        });

        // Translate Starring text labels
        $scope.find('.sp-ms-cast strong').each(function() {
            var $t = $(this);
            $t.text(lang === 'bn' ? 'অভিনয়ে:' : 'Starring:');
        });

        // Translate Coming Soon loading state text
        $scope.find('.tr-loader-txt, .tr-wait-txt').each(function() {
            var $t = $(this);
            var text = $t.text().trim();
            for (var key in dict) {
                var prevLang = (lang === 'bn') ? 'en' : 'bn';
                if (text === key || text === spTranslationDictionary[prevLang][key]) {
                    $t.text(dict[key]);
                    break;
                }
            }
        });

        // Translate dynamic slide types (Movie / TV Show)
        $scope.find('.sp-main-type').each(function() {
            var $t = $(this);
            var text = $t.text().trim();
            for (var key in dict) {
                var prevLang = (lang === 'bn') ? 'en' : 'bn';
                if (text === key || text === spTranslationDictionary[prevLang][key]) {
                    $t.text(dict[key]);
                    break;
                }
            }
        });

        // ── Dynamic API Translation of Titles, Genres, Qualities, and Cast ──
        
        // 1. Movie & Show Titles (Main Hero title & Carousel card titles)
        $scope.find('.sp-main-title, .tr-card-title').each(function() {
            var $t = $(this);
            spTranslateTextNode($t, $t.text().trim(), lang);
        });

        // 2. Genres / Categories
        $scope.find('.sp-ms-genres, .tr-genres').each(function() {
            var $t = $(this);
            spTranslateTextNode($t, $t.text().trim(), lang);
        });

        // 3. Audio & Quality Badges (e.g. DUAL AUDIO, 1080p)
        $scope.find('.tr-quality-badge, .sp-main-quality').each(function() {
            var $t = $(this);
            spTranslateTextNode($t, $t.text().trim(), lang);
        });

        // 4. Actor/Cast Lists
        $scope.find('.sp-ms-cast').each(function() {
            spTranslateCastNode($(this), lang);
        });
    }

    // Expose spApplyLocalUITranslation to window scope so external scripts/functions can access it
    window.spApplyLocalUITranslation = spApplyLocalUITranslation;

    /**
     * Programmatically sets or clears the native Google Translate cookie (googtrans).
     * This forces the entire website (including subpages, details pages, and episode lists)
     * to load in the selected language directly on load.
     */
    function spSetTranslateCookie(lang) {
        var cookieVal = (lang === 'bn') ? '/en/bn' : '/en/en';
        var expires = "; max-age=31536000; path=/"; // 1 year expiry
        
        // Write to root path to cover all site subdirectories (e.g. details/episode pages)
        document.cookie = "googtrans=" + cookieVal + expires;
        
        // Also write with domain scope to guarantee subdomain/hostname compliance
        document.cookie = "googtrans=" + cookieVal + expires + "; domain=" + window.location.hostname;
        
        console.log("[SunPlex Translate] Set googtrans cookie to:", cookieVal);
    }

    function spClearTranslateCookie() {
        var deleteStr = "=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/";
        document.cookie = "googtrans" + deleteStr;
        document.cookie = "googtrans" + deleteStr + "; domain=" + window.location.hostname;
        console.log("[SunPlex Translate] Cleared googtrans cookie.");
    }

    /**
     * Synchronizes active classes across all switcher controls (both in-slider and floating).
     */
    function spSyncSwitcherUI(lang) {
        // Synchronize in-slider switchers
        $('.sp-lang-switcher-wrap').each(function() {
            var $switcher = $(this);
            $switcher.find('.sp-lang-btn').removeClass('active');
            $switcher.find('.sp-lang-btn[data-lang="' + lang + '"]').addClass('active');
        });

        // Synchronize floating sticky switchers
        $('.sp-floating-switcher-wrap').each(function() {
            var $switcher = $(this);
            $switcher.find('.sp-float-btn').removeClass('active');
            $switcher.find('.sp-float-btn[data-lang="' + lang + '"]').addClass('active');
        });
    }

    $(document).ready(function() {
        // Prevent WordPress Admin Bar from being translated by Google Translate
        $('#wpadminbar').addClass('notranslate');

        // Retrieve persisted language preference
        var savedLang = localStorage.getItem('sp_selected_lang') || 'en';
        
        // Sync UI on load
        spSyncSwitcherUI(savedLang);
        // Hard safety: always restore body visibility after 2s regardless of translate status.
        // Without this, iOS devices with ad-blockers or slow networks get a permanently black page.
        var fouc_hard_timer = setTimeout(function() {
            var s = document.getElementById('sp-fouc-shield');
            if (s && s.parentNode) s.parentNode.removeChild(s);
            document.body.style.removeProperty('opacity');
            document.body.style.removeProperty('transition');
        }, 2000);

        if (savedLang !== 'en') {
            spApplyLocalUITranslation(savedLang);
            spSetTranslateCookie(savedLang); // Safe cookie sync on startup
            spTranslateRetries = 0;
            spTriggerGoogleTranslate(savedLang);

            // Smoothly remove FOUC shield to fade-in the fully translated page
            setTimeout(function() {
                var shield = document.getElementById('sp-fouc-shield');
                if (shield) {
                    clearTimeout(fouc_hard_timer);
                    $('body').css({ 'opacity': '0', 'transition': 'opacity 0.4s ease' });
                    setTimeout(function() {
                        if (shield && shield.parentNode) shield.parentNode.removeChild(shield);
                        $('body').css({ 'opacity': '1', 'transition': 'opacity 0.4s ease' });
                    }, 50);
                }
            }, 350);
        } else {
            // Remove shield immediately if English is loaded
            clearTimeout(fouc_hard_timer);
            var shield = document.getElementById('sp-fouc-shield');
            if (shield && shield.parentNode) {
                shield.parentNode.removeChild(shield);
            }
        }

        // Switcher click handler (bind to both in-slider and global floating button class)
        $(document).on('click', '.sp-lang-btn, .sp-float-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            var $btn = $(this);
            var lang = $btn.data('lang');
            
            if ($btn.hasClass('active')) return;

            // Synchronize all switchers
            spSyncSwitcherUI(lang);
            
            // Apply local instant translations immediately (no lag)
            spApplyLocalUITranslation(lang);
            
            // Persist the choice
            localStorage.setItem('sp_selected_lang', lang);
            
            // Set cookie for site-wide auto-translation on details/episode page loads
            if (lang === 'bn') {
                spSetTranslateCookie('bn');
            } else {
                spClearTranslateCookie();
            }
            
            // Trigger Google Translate engine on current screen
            spTranslateRetries = 0;
            spTriggerGoogleTranslate(lang);
        });
    });
})(jQuery);


/* Redundant Search script removed to prevent dual-binding conflicts. Active script is handled inline within the shortcode in sunplex-premium-sliders.php */


