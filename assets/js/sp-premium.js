jQuery(document).ready(function($) {
    var AJAX = SP_AJAX.url;
    var NX_MUTED = true;
    var TR_MUTED = true;
    var trailCache = {};

    function ytCmd(iframe, cmd) {
        try { iframe.contentWindow.postMessage(JSON.stringify({event:'command',func:cmd,args:[]}), '*'); } catch(e){}
    }

    function getDir($owlItem, owlId) {
        var stage = $(owlId)[0].getBoundingClientRect();
        var item  = $owlItem[0].getBoundingClientRect();
        if (stage.right - item.right < item.width * 0.8) return 'left';
        return 'right';
    }

    /* ==========================================
       NX (Coming Soon) Logic
    ========================================== */
    var nxAutoTmr = null;
    function initNxOwl() {
        var $o = $('#nx-owl');
        if (!$o.length) return;
        if (typeof $o.owlCarousel !== 'function') {
            console.error('Owl Carousel not loaded');
            return;
        }
        $o.owlCarousel({
            items: 7,
            itemsCustom: [[0,2],[480,3],[768,4],[1024,5],[1280,7]],
            navigation: false, pagination: false, rewindNav: true
        });
        startNxAP();
    }
    function startNxAP() {
        stopNxAP();
        nxAutoTmr = setInterval(function() {
            if (!$('#nx-wrap:hover').length) {
                var o = $('#nx-owl').data('owlCarousel');
                if (o) o.next();
            }
        }, 3500);
    }
    function stopNxAP() { clearInterval(nxAutoTmr); }

    function openNx($item) {
        $('#nx-owl .nx-item.nx-hovered').not($item).each(function(){ closeNx($(this), true); });
        var $oi = $item.closest('.owl-item');
        if (!$oi.length) $oi = $item; // Fallback if owl not init
        var dir = getDir($oi, '#nx-owl');
        $oi.css('z-index', 100);
        $item.removeClass('nx-expand-right nx-expand-left').addClass('nx-expand-' + dir).addClass('nx-hovered');
        
        var nextSibs = $oi.nextAll('.owl-item, .nx-item').find('.nx-item').add($oi.nextAll('.nx-item'));
        var prevSibs = $oi.prevAll('.owl-item, .nx-item').find('.nx-item').add($oi.prevAll('.nx-item'));
        
        $('#nx-owl .nx-item').removeClass('nx-push-left-full nx-push-right-full');
        if (dir === 'right') nextSibs.addClass('nx-push-right-full');
        else prevSibs.addClass('nx-push-left-full');

        loadTrailer($item, 'nx');
    }

    function closeNx($item, immediate) {
        $item.removeClass('nx-hovered');
        $('#nx-owl .nx-item').removeClass('nx-push-left-full nx-push-right-full');
        var $oi = $item.closest('.owl-item');
        if (!$oi.length) $oi = $item;
        setTimeout(function() {
            if (!$item.hasClass('nx-hovered')) {
                $item.removeClass('nx-expand-right nx-expand-left');
                $oi.css('z-index', '');
                $item.find('.nx-card-yt').removeClass('nx-yt-ready').empty();
            }
        }, immediate ? 0 : 500);
    }

    $(document).on('mouseenter', '#nx-owl .nx-item', function(){ 
        if (window.innerWidth < 768) return;
        stopNxAP(); 
        openNx($(this)); 
    });
    $(document).on('mouseleave', '#nx-owl .nx-item', function(){ 
        if (window.innerWidth < 768) return;
        startNxAP(); 
        closeNx($(this)); 
    });
    $(document).on('click', '#nx-prev', function(){ var o = $('#nx-owl').data('owlCarousel'); if(o) o.prev(); });
    $(document).on('click', '#nx-next', function(){ var o = $('#nx-owl').data('owlCarousel'); if(o) o.next(); });

    $(document).on('click', '.nx-tab', function(){
        var $t = $(this), type = $t.data('type');
        if ($t.hasClass('active')) return;
        $('.nx-tab').removeClass('active'); $t.addClass('active');
        $('.nx-pill').css({ left: $t.position().left, width: $t.outerWidth() });
        $('.nx-loader').fadeIn(100);
        $.post(AJAX, { action:'sp_nx_ajax', type:type }, function(res){
            if (res.success) {
                var $o = $('#nx-owl');
                if($o.data('owlCarousel')) $o.data('owlCarousel').destroy();
                $o.html(res.data).owlCarousel({
                    items: 7, itemsCustom: [[0,2],[480,3],[768,4],[1024,5],[1280,7]],
                    navigation: false, pagination: false
                });
                setNxPosterH();
            }
            $('.nx-loader').fadeOut(100);
        });
    });

    function setNxPosterH() {
        var $items = $('#nx-owl .owl-item');
        if (!$items.length) $items = $('#nx-owl .nx-item');
        $items.each(function(){
            var w = $(this).width() || $(this).parent().width() / 7;
            $(this).find('.nx-poster-wrap').css('height', Math.floor(w * 1.48));
        });
    }

    /* ==========================================
       TR (Trending) Logic
    ========================================== */
    var trAutoTmr = null;
    function initTrOwl() {
        var $o = $('#tr-owl');
        if (!$o.length) return;
        if (typeof $o.owlCarousel !== 'function') return;
        $o.owlCarousel({
            items: 7, itemsCustom: [[0,2],[480,3],[768,4],[1024,5],[1280,7]],
            navigation: false, pagination: false
        });
        startTrAP();
    }
    function startTrAP() {
        stopTrAP();
        trAutoTmr = setInterval(function() {
            if (!$('#tr-wrap:hover').length) {
                var o = $('#tr-owl').data('owlCarousel');
                if (o) o.next();
            }
        }, 3500);
    }
    function stopTrAP() { clearInterval(trAutoTmr); }

    function openTr($item) {
        $('#tr-owl .tr-item.tr-hovered').not($item).each(function(){ closeTr($(this), true); });
        var $oi = $item.closest('.owl-item');
        if (!$oi.length) $oi = $item;
        var dir = getDir($oi, '#tr-owl');
        $oi.css('z-index', 100);
        $item.removeClass('tr-expand-right tr-expand-left').addClass('tr-expand-' + dir).addClass('tr-hovered');
        
        var nextSibs = $oi.nextAll('.owl-item, .tr-item').find('.tr-item').add($oi.nextAll('.tr-item'));
        var prevSibs = $oi.prevAll('.owl-item, .tr-item').find('.tr-item').add($oi.prevAll('.tr-item'));

        $('#tr-owl .tr-item').removeClass('tr-push-left-full tr-push-right-full');
        if (dir === 'right') nextSibs.addClass('tr-push-right-full');
        else prevSibs.addClass('tr-push-left-full');

        loadTrailer($item, 'tr');
    }

    function closeTr($item, immediate) {
        $item.removeClass('tr-hovered');
        $('#tr-owl .tr-item').removeClass('tr-push-left-full tr-push-right-full');
        var $oi = $item.closest('.owl-item');
        if (!$oi.length) $oi = $item;
        setTimeout(function() {
            if (!$item.hasClass('tr-hovered')) {
                $item.removeClass('tr-expand-right tr-expand-left');
                $oi.css('z-index', '');
                $item.find('.tr-card-yt').removeClass('tr-yt-ready').empty();
            }
        }, immediate ? 0 : 500);
    }

    $(document).on('mouseenter', '#tr-owl .tr-item', function(){ 
        if (window.innerWidth < 768) return;
        stopTrAP(); 
        openTr($(this)); 
    });
    $(document).on('mouseleave', '#tr-owl .tr-item', function(){ 
        if (window.innerWidth < 768) return;
        startTrAP(); 
        closeTr($(this)); 
    });
    $(document).on('click', '#tr-prev', function(){ var o = $('#tr-owl').data('owlCarousel'); if(o) o.prev(); });
    $(document).on('click', '#tr-next', function(){ var o = $('#tr-owl').data('owlCarousel'); if(o) o.next(); });

    $(document).on('click', '.tr-tab', function(){
        var $t = $(this), win = $t.data('window');
        if ($t.hasClass('active')) return;
        $('.tr-tab').removeClass('active'); $t.addClass('active');
        $('.tr-pill').css({ left: $t.position().left, width: $t.outerWidth() });
        $('.tr-loader').fadeIn(100);
        $.post(AJAX, { action:'sp_tr_ajax', window:win }, function(res){
            if (res.success) {
                var $o = $('#tr-owl');
                if($o.data('owlCarousel')) $o.data('owlCarousel').destroy();
                $o.html(res.data).owlCarousel({
                    items: 7, itemsCustom: [[0,2],[480,3],[768,4],[1024,5],[1280,7]],
                    navigation: false, pagination: false
                });
                setTrPosterH();
            }
            $('.tr-loader').fadeOut(100);
        });
    });

    function setTrPosterH() {
        var $items = $('#tr-owl .owl-item');
        if (!$items.length) $items = $('#tr-owl .tr-item');
        $items.each(function(){
            var w = $(this).width() || $(this).parent().width() / 7;
            $(this).find('.tr-poster-wrap').css('height', Math.floor(w * 1.48));
        });
    }

    /* ==========================================
       Trailer Logic (Unified)
    ========================================== */
    function loadTrailer($item, prefix) {
        var id = $item.data('id');
        if (trailCache[id]) { injectTrailer($item, trailCache[id], prefix); return; }
        $.post(AJAX, { action:'sp_get_trailer', id:id, type:$item.data('type') }, function(res){
            if(res.success) {
                trailCache[id] = res.data.trailer_key;
                if ($item.hasClass(prefix+'-hovered')) injectTrailer($item, res.data.trailer_key, prefix);
            }
        });
    }

    function cleanYtKey(key) {
        if (!key) return '';
        key = String(key).replace(/[\[\]]/g, '').trim();
        var match = key.match(/(?:youtu\.be\/|youtube\.com\/(?:embed\/|v\/|watch\?v=|watch\?.+&v=))([\w-]{11})/);
        if (match && match[1]) return match[1];
        if (/^[\w-]{11}$/.test(key)) return key;
        return key.replace(/[^\w-]/g, '');
    }

    function injectTrailer($item, key, prefix) {
        key = cleanYtKey(key);
        if (!key) return;
        var $yw = $item.find('.'+prefix+'-card-yt');
        if ($yw.find('iframe').length) return;
        var muted = (prefix === 'nx') ? NX_MUTED : TR_MUTED;
        var src = 'https://www.youtube.com/embed/'+key+'?autoplay=1&mute='+(muted?1:0)+'&controls=0&rel=0&enablejsapi=1&playsinline=1';
        $yw.html('<iframe src="'+src+'" frameborder="0" allow="autoplay; encrypted-media"></iframe>');
        setTimeout(function(){ $yw.addClass(prefix+'-yt-ready'); }, 100);
    }

    $(document).on('click', '.nx-mute, .tr-mute', function(e){
        e.stopPropagation();
        var isNx = $(this).hasClass('nx-mute');
        if (isNx) NX_MUTED = !NX_MUTED; else TR_MUTED = !TR_MUTED;
        var prefix = isNx ? 'nx' : 'tr';
        var muted = isNx ? NX_MUTED : TR_MUTED;
        
        $('.'+prefix+'-item.'+prefix+'-hovered').each(function(){
            var $i = $(this), iframe = $i.find('.'+prefix+'-card-yt iframe')[0];
            if (iframe) ytCmd(iframe, muted ? 'mute' : 'unMute');
            $i.find('.'+prefix+'-mute .'+prefix+'-ic-m').toggle(muted);
            $i.find('.'+prefix+'-mute .'+prefix+'-ic-u').toggle(!muted);
        });
    });

    /* ==========================================
       Genre Slider (Arbitrary)
    ========================================== */
    function initGenreSliders() {
        $('.sp-genre-owl').each(function(){
            var $t = $(this);
            if (typeof $t.owlCarousel !== 'function') return;
            $t.owlCarousel({
                items: 7, itemsCustom: [[0,2],[480,3],[768,4],[1024,5],[1280,7]],
                navigation: false, pagination: false
            });
            var $w = $t.closest('.sp-genre-slider');
            $w.find('.sp-prev').off('click').click(function(){ var o = $t.data('owlCarousel'); if(o) o.prev(); });
            $w.find('.sp-next').off('click').click(function(){ var o = $t.data('owlCarousel'); if(o) o.next(); });
        });
        setTrPosterH();
    }

    /* Boot */
    function boot() {
        if ($('#nx-owl').length) initNxOwl();
        if ($('#tr-owl').length) initTrOwl();
        initGenreSliders();
        setTimeout(function(){ setNxPosterH(); setTrPosterH(); }, 500);
    }

    $(window).on('load', function() {
        boot();

        /* ── Typewriter trigger ─────────────────────────────── */
        setTimeout(function() {
            var labels = document.querySelectorAll('.tr-title-lbl');
            if (!labels.length) return;

            function playTyper(el) {
                el.classList.remove('sp-typed');
                void el.offsetWidth; /* force reflow to restart animation */
                el.classList.add('sp-typed');
                el.addEventListener('animationend', function onEnd(e) {
                    if (e.animationName === 'sp-cursor-blink') {
                        el.style.borderRightColor = 'transparent';
                        el.removeEventListener('animationend', onEnd);
                    }
                });
            }

            if ('IntersectionObserver' in window) {
                var observer = new IntersectionObserver(function(entries) {
                    entries.forEach(function(entry) {
                        if (entry.isIntersecting) playTyper(entry.target);
                    });
                }, { threshold: 0.3 });
                labels.forEach(function(lbl) { observer.observe(lbl); });
            } else {
                /* Fallback: just add class immediately for older browsers */
                labels.forEach(function(lbl) { playTyper(lbl); });
            }
        }, 200);
    });

    $(window).on('resize', function(){ setTimeout(function(){ setNxPosterH(); setTrPosterH(); }, 200); });
    
    // Recovery
    setTimeout(function(){
        if ($('.owl-carousel').length && !$('.owl-carousel').hasClass('owl-init')) boot();
    }, 3000);
});


