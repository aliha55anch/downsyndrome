{{-- Progress tracking and slideshow behaviour shared by the activity and lesson pages. --}}
<script>
(function () {
    var csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    var sections = Array.from(document.querySelectorAll('[data-track-section]'));
    if (!csrf) return;
    var activityCompleteForm = document.querySelector('[data-activity-completion-form]');

    function refreshActivityCompletionLock() {
        if (!activityCompleteForm) return;
        var activityVideoReady = activityCompleteForm.dataset.activityVideoRequired !== '1' || activityCompleteForm.dataset.activityVideoUnlocked === '1';
        var sectionVideosReady = Number(activityCompleteForm.dataset.readyVideoCount || 0) >= Number(activityCompleteForm.dataset.requiredVideoCount || 0);
        var unlocked = activityVideoReady && sectionVideosReady && Number(activityCompleteForm.dataset.sectionsLeft || 0) === 0;
        var button = activityCompleteForm.querySelector('button[type="submit"]');
        var hint = activityCompleteForm.querySelector('[data-video-completion-hint]');
        if (button) button.disabled = !unlocked;
        if (hint) hint.textContent = unlocked ? 'Finished this activity together?' : (Number(activityCompleteForm.dataset.sectionsLeft || 0) > 0 ? 'Go through every lesson and section to unlock completion.' : 'Watch at least 75% of each activity video to unlock completion.');
    }

    function markLessonSectionDone(sectionId) {
        var lessonForm = document.querySelector('[data-lesson-completion-form]');
        if (!lessonForm) return;
        var pending = (lessonForm.dataset.pendingSections || '').split(',').filter(function (id) { return id && id !== String(sectionId); });
        lessonForm.dataset.pendingSections = pending.join(',');
        var lessonButton = lessonForm.querySelector('button');
        var lessonHint = document.querySelector('[data-lesson-completion-hint]');
        if (!pending.length && lessonButton) {
            lessonButton.disabled = false;
            if (lessonHint) lessonHint.textContent = 'Every section is done. You can now mark this lesson complete.';
        } else if (lessonHint) {
            lessonHint.textContent = 'Go through all sections to unlock completion — ' + pending.length + ' left.';
        }
    }

    function setActivityWatchProgress(percent) {
        var video = document.querySelector('[data-activity-video], [data-activity-youtube]');
        if (!video || !video.dataset.progressUrl || video.dataset.progressPending === '1') return;
        var previous = Number(video.dataset.watchedPercent || 0);
        percent = Math.max(previous, Math.min(99, Math.floor(percent)));
        var thresholdJustReached = percent >= 75 && previous < 75;
        if (percent <= previous || (!thresholdJustReached && percent < previous + 4)) return;
        video.dataset.progressPending = '1';
        fetch(video.dataset.progressUrl, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf}, body:JSON.stringify({child_id:Number(video.dataset.childId), watched_percent:percent})})
            .then(function (response) { if (!response.ok) throw new Error(); return response.json(); })
            .then(function (data) {
                video.dataset.watchedPercent = String(data.watched_percent);
                var status = document.querySelector('[data-activity-video-status]');
                if (status) status.textContent = 'Video watched: ' + percent + '%. ' + (data.completion_unlocked ? 'Activity completion is unlocked.' : 'Completion unlocks at 75%.');
                var videoTrack = document.querySelector('[data-activity-video-track]');
                if (videoTrack) { videoTrack.setAttribute('aria-valuenow', percent); var videoFill = videoTrack.querySelector('span'); if (videoFill) videoFill.style.width = percent + '%'; }
                if (activityCompleteForm && data.completion_unlocked) {
                    activityCompleteForm.dataset.activityVideoUnlocked = '1';
                    refreshActivityCompletionLock();
                }
                var track = document.querySelector('[data-activity-progress-track]');
                if (track) {
                    track.setAttribute('aria-valuenow', data.progress_percent);
                    var fill = track.querySelector('span');
                    if (fill) fill.style.width = data.progress_percent + '%';
                }
                var progressText = document.querySelector('[data-activity-progress-text]');
                if (progressText) progressText.textContent = data.progress_percent + '% complete';
            }).catch(function () {
                var status = document.querySelector('[data-activity-video-status]');
                if (status) status.textContent = 'Watch progress could not be saved yet. Keep watching and it will retry.';
            }).finally(function () { delete video.dataset.progressPending; });
    }

    function playedPercent(video) {
        if (!Number.isFinite(video.duration) || video.duration <= 0) return 0;
        var seconds = 0;
        for (var i = 0; i < video.played.length; i++) seconds += video.played.end(i) - video.played.start(i);
        return Math.min(100, Math.floor((seconds / video.duration) * 100));
    }

    function saveSectionVideoProgress(section, percent) {
        if (!section || section.dataset.completed === '1' || section.dataset.videoProgressPending === '1') return;
        var previous = Number(section.dataset.watchedPercent || 0);
        percent = Math.max(previous, Math.min(100, Math.floor(percent)));
        if (percent < previous + 4 && percent < 75) return;
        section.dataset.videoProgressPending = '1';
        fetch(section.dataset.trackUrl, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf}, body:JSON.stringify({child_id:Number(section.dataset.childId), method:'video_progress', watched_percent:percent})})
            .then(function (response) { if (!response.ok) throw new Error(); return response.json(); })
            .then(function (data) {
                section.dataset.watchedPercent = String(data.watched_percent);
                var status = section.querySelector('[data-section-progress-status]');
                if (status) status.textContent = data.watched_percent >= 75 ? 'Video watched: ' + data.watched_percent + '% · Section complete' : 'Video watched: ' + data.watched_percent + '% · 75% needed';
                var videoTrack = section.querySelector('[data-section-video-track]');
                if (videoTrack) { videoTrack.setAttribute('aria-valuenow', data.watched_percent); var videoFill = videoTrack.querySelector('span'); if (videoFill) videoFill.style.width = data.watched_percent + '%'; }
                var button = section.querySelector('.section-completion-panel button');
                if (button) {
                    button.disabled = data.watched_percent < 75;
                    if (data.watched_percent >= 75) button.textContent = 'Reset section progress';
                }
                var state = section.querySelector('.section-completion-panel [name="status"]');
                if (state && data.watched_percent >= 75) state.value = 'not_started';
                if (data.watched_percent >= 75) {
                    section.dataset.completed = '1';
                    if (section.dataset.videoThresholdReached !== '1') {
                        section.dataset.videoThresholdReached = '1';
                        if (activityCompleteForm) activityCompleteForm.dataset.readyVideoCount = String(Number(activityCompleteForm.dataset.readyVideoCount || 0) + 1);
                    }
                    refreshActivityCompletionLock();
                    markLessonSectionDone(section.dataset.sectionId);
                }
            }).catch(function () {
                var status = section.querySelector('[data-section-progress-status]');
                if (status) status.textContent = 'Watch progress could not be saved yet. Keep watching and it will retry.';
            }).finally(function () { delete section.dataset.videoProgressPending; });
    }

    function completeSection(section, method) {
        if (section.dataset.completed === '1' || section.dataset.completionPending === '1') return Promise.resolve();
        section.dataset.completionPending = '1';
        return fetch(section.dataset.trackUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf},
            body: JSON.stringify({child_id: Number(section.dataset.childId), method: method})
        }).then(function (response) {
            if (!response.ok) throw new Error('Progress could not be saved.');
            section.dataset.completed = '1';
            if (viewableSections) viewableSections.delete(section);
            markLessonSectionDone(section.dataset.sectionId);
            var status = section.querySelector('[data-section-progress-status]');
            if (status) status.textContent = method === 'video_threshold' ? 'Video watched to 75% · Section complete' : 'Content viewed';
            var form = section.querySelector('.section-completion-panel form');
            if (form) {
                form.querySelector('[name="status"]').value = 'not_started';
                form.querySelector('button').textContent = 'Reset section progress';
            }
        }).catch(function () {
            var status = section.querySelector('[data-section-progress-status]');
            if (status) status.textContent = 'Progress could not be saved. Use the button to retry.';
        }).finally(function () {
            delete section.dataset.completionPending;
        });
    }

    sections.forEach(function (section) {
        var video = section.querySelector('[data-completion-video]');
        if (video && section.dataset.completed !== '1') {
            var sessionBasePercent = Number(section.dataset.watchedPercent || 0);
            video.addEventListener('timeupdate', function () { saveSectionVideoProgress(section, sessionBasePercent + playedPercent(video)); });
        }
        if (section.dataset.completed === '1' || ['video', 'youtube'].includes(section.dataset.contentType)) return;
        section.querySelectorAll('[data-content-open]').forEach(function (link) {
            link.addEventListener('click', function () { completeSection(section, 'content_viewed'); });
        });
    });

    var viewableSections = new Set();
    if ('IntersectionObserver' in window) {
        var timers = new WeakMap();
        function scheduleView(section) {
            if (section.dataset.completed === '1' || timers.has(section) || document.visibilityState !== 'visible') return;
            timers.set(section, window.setTimeout(function () {
                timers.delete(section);
                if (document.visibilityState === 'visible' && viewableSections.has(section)) completeSection(section, 'content_viewed');
            }, 6000));
        }
        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                var section = entry.target;
                if (section.dataset.completed === '1') {
                    observer.unobserve(section);
                    return;
                }
                var type = section.dataset.contentType;
                if (['video', 'youtube', 'word'].includes(type)) return;
                if (entry.isIntersecting) {
                    viewableSections.add(section);
                    scheduleView(section);
                } else if (timers.has(section)) {
                    viewableSections.delete(section);
                    window.clearTimeout(timers.get(section));
                    timers.delete(section);
                } else {
                    viewableSections.delete(section);
                }
            });
        }, {threshold: [0]});
        sections.forEach(function (section) { if (section.dataset.completed !== '1') observer.observe(section); });
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'hidden') {
                viewableSections.forEach(function (section) {
                    if (timers.has(section)) window.clearTimeout(timers.get(section));
                    timers.delete(section);
                });
            } else {
                viewableSections.forEach(scheduleView);
            }
        });
    }

    var youtubeFrames = document.querySelectorAll('[data-youtube-completion], [data-activity-youtube]');
    var nativeActivityVideo = document.querySelector('[data-activity-video]');
    if (nativeActivityVideo) {
        var activitySessionBasePercent = Number(nativeActivityVideo.dataset.watchedPercent || 0);
        nativeActivityVideo.addEventListener('timeupdate', function () { setActivityWatchProgress(activitySessionBasePercent + playedPercent(nativeActivityVideo)); });
    }
    if (!youtubeFrames.length) return;
    function attachYoutubePlayers() {
        if (!window.YT || !window.YT.Player) return;
        youtubeFrames.forEach(function (frame) {
            var section = frame.closest('[data-track-section]');
            var isActivityVideo = frame.hasAttribute('data-activity-youtube');
            if ((!section && !isActivityVideo) || (section && section.dataset.completed === '1') || frame.dataset.playerReady) return;
            frame.dataset.playerReady = '1';
            var duration = 0, watchedSeconds = (Number(frame.dataset.watchedPercent || section?.dataset.watchedPercent || 0) / 100) * 100, lastTime = null, timer = null;
            function report() {
                if (duration <= 0) return;
                var percent = Math.min(100, Math.floor((watchedSeconds / duration) * 100));
                if (isActivityVideo) setActivityWatchProgress(percent); else saveSectionVideoProgress(section, percent);
            }
            new window.YT.Player(frame, {events: {
                onReady: function (event) { try { duration = event.target.getDuration(); watchedSeconds = (Number(frame.dataset.watchedPercent || section?.dataset.watchedPercent || 0) / 100) * duration; } catch (error) {} },
                onStateChange: function (event) {
                    if (event.data === window.YT.PlayerState.PLAYING) {
                        try { lastTime = event.target.getCurrentTime(); duration = event.target.getDuration() || duration; } catch (error) { lastTime = null; }
                        if (!timer) timer = window.setInterval(function () {
                            try { var now = event.target.getCurrentTime(); if (lastTime !== null && now > lastTime && now - lastTime <= 2.5) watchedSeconds += now - lastTime; lastTime = now; report(); } catch (error) {}
                        }, 1000);
                    } else {
                        if (timer) window.clearInterval(timer);
                        timer = null; lastTime = null;
                    }
                }
            }});
        });
    }
    if (window.YT && window.YT.Player) {
        attachYoutubePlayers();
    } else {
        window.onYouTubeIframeAPIReady = attachYoutubePlayers;
        var api = document.createElement('script');
        api.src = 'https://www.youtube.com/iframe_api';
        api.async = true;
        document.head.appendChild(api);
    }
})();

document.querySelectorAll('[data-presentation]').forEach(function (presentation) {
    var slides = JSON.parse(presentation.querySelector('[data-slides]').textContent || '[]');
    var current = 0;
    var slide = presentation.querySelector('[data-slide]');
    var counter = presentation.querySelector('[data-counter]');
    var reduced = presentation.querySelector('[data-reduced-motion]');
    function render() {
        var item = slides[current] || {};
        slide.innerHTML = '<h3>' + escapePresentation(item.title || '') + '</h3><p>' + escapePresentation(item.text || '') + '</p>';
        if (item.image_url) slide.innerHTML += '<img src="' + escapePresentation(item.image_url) + '" alt="" style="max-width:100%;border-radius:12px;">';
        if (Array.isArray(item.steps)) slide.innerHTML += '<ol>' + item.steps.map(function (step) { return '<li>' + escapePresentation(step) + '</li>'; }).join('') + '</ol>';
        counter.textContent = slides.length ? (current + 1) + ' of ' + slides.length : 'No slides';
        slide.classList.remove('presentation-replay');
        if (!reduced || !reduced.checked) void slide.offsetWidth, slide.classList.add('presentation-replay');
    }
    function escapePresentation(value) { var div = document.createElement('div'); div.textContent = value; return div.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
    presentation.querySelector('[data-previous]').onclick = function () { if (slides.length) { current = (current - 1 + slides.length) % slides.length; render(); } };
    presentation.querySelector('[data-next]').onclick = function () { if (slides.length) { current = (current + 1) % slides.length; render(); } };
    var replay = presentation.querySelector('[data-replay]');
    var fullscreen = presentation.querySelector('[data-fullscreen]');
    if (replay) replay.onclick = render;
    if (fullscreen) fullscreen.onclick = function () { if (presentation.requestFullscreen) presentation.requestFullscreen(); };
    if (reduced) reduced.onchange = render;
    render();
});
</script>
