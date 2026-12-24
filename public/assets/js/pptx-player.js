// Page side of the PowerPoint player: the buttons, status text and sizing around
// the isolated viewer frame (pptx-frame.html).
(function () {
    'use strict';

    function mountPlayer(shell) {
        var stage = shell.querySelector('[data-pptx-stage]');
        var status = shell.querySelector('[data-pptx-status]');
        var counter = shell.querySelector('[data-pptx-counter]');
        var previous = shell.querySelector('[data-pptx-previous]');
        var next = shell.querySelector('[data-pptx-next]');
        var play = shell.querySelector('[data-pptx-play]');
        var fullscreen = shell.querySelector('[data-pptx-fullscreen]');
        var autoplayDelay = Number(shell.dataset.autoplayDelay || 5000);
        var viewer = null;
        var framePromise = null;
        var timer;
        var shape = null;

        function setStatus(text, state) {
            status.textContent = text;
            status.dataset.state = state;
        }

        function updateCounter() {
            var total = viewer ? viewer.getSlideCount() : 0;
            counter.textContent = total ? 'Slide ' + (viewer.getCurrentSlide() + 1) + ' of ' + total : 'Loading slides';
            previous.disabled = total < 2;
            next.disabled = total < 2;
        }

        function stop() {
            if (timer) window.clearInterval(timer);
            timer = undefined;
            play.textContent = 'Play slideshow';
            play.setAttribute('aria-pressed', 'false');
        }

        function start() {
            if (!viewer || viewer.getSlideCount() < 2 || timer) return;
            timer = window.setInterval(function () {
                if (viewer.getCurrentSlide() >= viewer.getSlideCount() - 1) return stop();
                viewer.next();
            }, autoplayDelay);
            play.textContent = 'Pause slideshow';
            play.setAttribute('aria-pressed', 'true');
        }

        // Matches the box to the slide so nothing is cropped or letterboxed.
        // Full screen is sized by CSS instead.
        function fit() {
            if (!shape || !stage.clientWidth || document.fullscreenElement === shell) return;
            var height = Math.round(stage.clientWidth * shape.ratio + shape.chrome) + 'px';
            if (stage.style.height !== height) stage.style.height = height;
        }

        function openFrame() {
            if (framePromise) return framePromise;
            framePromise = new Promise(function (resolve, reject) {
                var frame = document.createElement('iframe');
                frame.title = 'PowerPoint slides';
                frame.addEventListener('load', function () {
                    try {
                        viewer = frame.contentWindow.createPptxFrame({
                            onLoad: function (slideCount) {
                                setStatus('Presentation ready · ' + slideCount + ' slides', 'ready');
                                updateCounter();
                            },
                            onSlideChange: updateCounter,
                            onSize: function (ratio, chrome) { shape = { ratio: ratio, chrome: chrome }; fit(); },
                            onKeydown: stop,
                            onError: function (message) {
                                setStatus(message || 'This presentation could not be displayed. Download the original file to open it in PowerPoint.', 'error');
                                stop();
                            }
                        });
                        resolve(viewer);
                    } catch (error) {
                        reject(error);
                    }
                });
                frame.src = shell.dataset.pptxFrame;
                stage.replaceChildren(frame);
            });
            return framePromise;
        }

        function load(source) {
            stop();
            setStatus('Loading presentation…', 'loading');
            return openFrame().then(function () {
                return viewer.load(source).then(updateCounter, function () {
                    setStatus('This presentation could not be displayed. Check that it is a valid PPTX file and try again.', 'error');
                });
            }, function () {
                setStatus('The presentation viewer could not start in this browser.', 'error');
            });
        }

        previous.addEventListener('click', function () { stop(); if (viewer) viewer.prev(); });
        next.addEventListener('click', function () { stop(); if (viewer) viewer.next(); });
        play.addEventListener('click', function () { if (timer) stop(); else start(); });
        shell.addEventListener('keydown', function (event) {
            if (!viewer) return;
            if (event.key === 'ArrowLeft') { stop(); viewer.prev(); }
            if (event.key === 'ArrowRight') { stop(); viewer.next(); }
            if (event.key === 'Escape') stop();
        });
        fullscreen.addEventListener('click', function () {
            var unavailable = function () { setStatus('Full-screen mode is not available in this browser.', 'error'); };
            if (document.fullscreenElement === shell) document.exitFullscreen().catch(unavailable);
            else if (shell.requestFullscreen) shell.requestFullscreen().catch(unavailable);
            else unavailable();
        });
        document.addEventListener('fullscreenchange', function () {
            var active = document.fullscreenElement === shell;
            fullscreen.textContent = active ? 'Exit full screen' : 'Full screen';
            if (!active) fit();
        });
        if ('ResizeObserver' in window) new ResizeObserver(fit).observe(stage);

        return { load: load };
    }

    document.querySelectorAll('[data-pptx-shell]:not([data-admin-pptx-preview])').forEach(function (shell) {
        if (shell.dataset.pptxSource) mountPlayer(shell).load(shell.dataset.pptxSource);
    });

    var adminForm = document.querySelector('[data-section-builder]');
    var preview = adminForm && adminForm.querySelector('[data-admin-pptx-preview]');
    if (preview) {
        var player = mountPlayer(preview);
        // A saved image or PDF section also has a media URL; only feed slides to the viewer.
        if (adminForm.dataset.originalContentType === 'powerpoint' && adminForm.dataset.mediaUrl) {
            player.load(adminForm.dataset.mediaUrl);
        }
        window.loadPptxPreview = function (file) {
            preview.hidden = false;
            player.load(file);
        };
    }
}());
