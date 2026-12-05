(function () {
    'use strict';

    var script = document.currentScript;
    if (!script) return;

    var data = script.dataset || {};
    var session = String(data.session || '');
    var page = parseInt(String(data.page || '0'), 10);
    if (!session || !page) return;

    // Le serveur indique s'il respecte encore ces signaux. L'attribut absent
    // vaut respect par défaut, pour ne jamais contourner un ancien tag.
    var respectDnt = data.respectDnt !== '0';
    var respectGpc = data.respectGpc !== '0';
    if (respectDnt && navigator.doNotTrack === '1') return;
    if (respectGpc && navigator.globalPrivacyControl === true) return;

    var endpoint = data.endpoint || '/tracking/api/event';
    var thresholds = String(data.scroll || '').split(',').map(function (value) {
        return parseInt(value, 10);
    }).filter(function (value) {
        return value > 0 && value <= 100;
    });
    var trackDownloads = data.downloads === '1';
    var trackOutbound = data.outbound === '1';
    var trackVideo = data.video === '1';
    var sentScroll = {};
    var maxScroll = 0;

    function send(payload) {
        payload.session = session;
        payload.page = page;
        var body = JSON.stringify(payload);

        try {
            if (navigator.sendBeacon) {
                var blob = new Blob([body], { type: 'application/json' });
                if (navigator.sendBeacon(endpoint, blob)) return;
            }
        } catch (error) {
            // Repli fetch ci-dessous.
        }

        try {
            fetch(endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: body,
                credentials: 'omit',
                keepalive: true
            }).catch(function () {});
        } catch (error) {
            // Le suivi ne doit jamais casser la page.
        }
    }

    // Écran : une fois par session de navigation.
    try {
        var screenKey = 'ty_tracking_screen_' + session;
        if (!sessionStorage.getItem(screenKey)) {
            send({ type: 'screen', w: screen.width, h: screen.height });
            sessionStorage.setItem(screenKey, '1');
        }
    } catch (error) {
        // sessionStorage indisponible : ne pas répéter l'événement.
    }

    function scrollPercent() {
        var doc = document.documentElement;
        var body = document.body;
        var height = Math.max(doc.scrollHeight, body ? body.scrollHeight : 0) - window.innerHeight;
        if (height <= 0) return 100;

        return Math.min(100, Math.max(0, Math.round((window.scrollY / height) * 100)));
    }

    function onScroll() {
        var percent = scrollPercent();
        if (percent > maxScroll) maxScroll = percent;

        thresholds.forEach(function (threshold) {
            if (percent >= threshold && !sentScroll[threshold]) {
                sentScroll[threshold] = true;
                send({ type: 'scroll', value: threshold });
            }
        });
    }

    if (thresholds.length) {
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
    }

    var visibleSince = document.visibilityState === 'visible' ? Date.now() : 0;
    var visibleMs = 0;

    function hide() {
        if (visibleSince) {
            visibleMs += Date.now() - visibleSince;
            visibleSince = 0;
        }
    }

    function show() {
        if (!visibleSince) visibleSince = Date.now();
    }

    function sendTime() {
        hide();
        var seconds = Math.round(visibleMs / 1000);
        if (seconds >= 2) {
            send({ type: 'time', value: seconds, scroll: maxScroll });
        }
    }

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') sendTime();
        else show();
    });
    window.addEventListener('pagehide', sendTime);
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) show();
    });

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!(target instanceof Element)) return;

        var link = target.closest('a, [data-track-cta], [data-track-download]');
        if (!link) return;

        var href = link.getAttribute('href') || '';
        var url = null;
        try {
            if (href) url = new URL(href, window.location.href);
        } catch (error) {
            url = null;
        }

        if (trackDownloads && (link.hasAttribute('data-track-download') || (url && isDownload(url.pathname)))) {
            var downloadLabel = link.getAttribute('data-track-label') || link.textContent || '';
            send({
                type: 'download',
                label: (url ? fileName(url, href) : downloadLabel.trim()).slice(0, 200)
            });
            return;
        }

        if (link.hasAttribute('data-track-cta')) {
            var label = link.getAttribute('data-track-label') || link.textContent || '';
            send({ type: 'click', label: label.trim().slice(0, 200) });
            return;
        }

        if (trackOutbound && url && url.host !== window.location.host) {
            send({ type: 'click', label: (url.host + url.pathname).slice(0, 200) });
        }
    }, true);

    function isDownload(path) {
        var match = /\.([a-z0-9]{2,5})$/i.exec(path);
        if (!match) return false;

        return ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'zip', 'csv', 'txt', 'rtf',
            'odt', 'ods', 'odp', 'mp3', 'mp4', 'wav', 'mov', 'avi', 'epub'].indexOf(match[1].toLowerCase()) !== -1;
    }

    function fileName(url, href) {
        try {
            return decodeURIComponent(url.pathname.split('/').pop() || href).slice(0, 200);
        } catch (error) {
            return String(href).slice(0, 200);
        }
    }

    if (trackVideo) {
        window.addEventListener('message', function (event) {
            if (event.origin !== 'https://iframe.mediadelivery.net') return;
            if (!event.data || event.data.event !== 'onplay') return;

            // Une page peut contenir plusieurs vidéos Bunny : retrouver
            // l'iframe qui a réellement envoyé le message.
            var frames = document.querySelectorAll('iframe[src*="iframe.mediadelivery.net"]');
            for (var i = 0; i < frames.length; i++) {
                if (frames[i].contentWindow === event.source) {
                    send({
                        type: 'video',
                        label: String(frames[i].getAttribute('src') || '').slice(0, 200)
                    });
                    return;
                }
            }
        });
    }
})();
