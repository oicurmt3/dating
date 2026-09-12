(function () {
    'use strict';

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function appPath() {
        var meta = document.querySelector('meta[name="app-path"]');
        return meta ? meta.getAttribute('content') || '' : '';
    }

    (function initMobileNav() {
        var header = document.querySelector('.site-header');
        var toggle = document.querySelector('.nav-toggle');
        var nav = document.getElementById('main-nav');
        if (!header || !toggle || !nav) {
            return;
        }

        function setOpen(open) {
            header.classList.toggle('is-nav-open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
            document.body.classList.toggle('nav-open', open);
        }

        toggle.addEventListener('click', function () {
            setOpen(!header.classList.contains('is-nav-open'));
        });

        nav.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                setOpen(false);
            });
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                setOpen(false);
            }
        });

        window.addEventListener('resize', function () {
            if (window.innerWidth > 768) {
                setOpen(false);
            }
        });
    })();

    window.fetchWithCsrf = function (url, options) {
        options = options || {};
        options.headers = options.headers || {};
        if (options.method && options.method.toUpperCase() !== 'GET') {
            options.headers['X-CSRF-Token'] = csrfToken();
        }
        return fetch(url, options);
    };

    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            var msg = el.getAttribute('data-confirm') || 'Are you sure?';
            if (!confirm(msg)) {
                e.preventDefault();
            }
        });
    });

    window.copyToClipboard = function (text) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            return navigator.clipboard.writeText(text);
        }
        return new Promise(function (resolve, reject) {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.left = '-9999px';
            document.body.appendChild(ta);
            ta.select();
            try {
                document.execCommand('copy') ? resolve() : reject();
            } catch (err) {
                reject(err);
            }
            document.body.removeChild(ta);
        });
    };

    function syncTagPillInputs(root) {
        var inputName = root.getAttribute('data-input-name') || 'tags';
        var hiddenContainer = root.querySelector('.tag-pills-hidden-inputs');
        if (!hiddenContainer) {
            return;
        }
        hiddenContainer.innerHTML = '';
        root.querySelectorAll('.pill-toggle.pill-active').forEach(function (btn) {
            var inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = inputName + '[]';
            inp.value = btn.getAttribute('data-tag') || '';
            hiddenContainer.appendChild(inp);
        });
        var max = parseInt(root.getAttribute('data-max') || '0', 10);
        var counter = root.querySelector('[data-chip-counter]');
        if (counter && max > 0) {
            var count = root.querySelectorAll('.pill-toggle.pill-active').length;
            counter.textContent = count + '/' + max;
        }
    }

    function toggleTagPill(btn) {
        var root = btn.closest('.tag-pills-root');
        if (!root) {
            return;
        }
        var max = parseInt(root.getAttribute('data-max') || '0', 10);
        var on = !btn.classList.contains('pill-active');
        if (on && max > 0) {
            var active = root.querySelectorAll('.pill-toggle.pill-active').length;
            if (active >= max) {
                return;
            }
        }
        btn.classList.toggle('pill-active', on);
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        syncTagPillInputs(root);
    }

    function syncSelfHiddenInputs(group) {
        var field = group.getAttribute('data-field') || '';
        var hiddenContainer = group.querySelector('.self-hidden-inputs');
        if (!hiddenContainer) {
            return;
        }
        hiddenContainer.innerHTML = '';
        group.querySelectorAll('.self-toggle.pill-active').forEach(function (btn) {
            var inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'self[' + field + '][]';
            inp.value = btn.getAttribute('data-slug') || '';
            hiddenContainer.appendChild(inp);
        });
        var max = parseInt(group.getAttribute('data-max') || '0', 10);
        var counter = group.querySelector('[data-self-counter]');
        if (counter && max > 0) {
            var count = group.querySelectorAll('.self-toggle.pill-active').length;
            counter.textContent = count + '/' + max;
        }
    }

    function toggleSelfPill(btn) {
        var group = btn.closest('.option-field-group');
        if (!group) {
            return;
        }
        var max = parseInt(group.getAttribute('data-max') || '0', 10);
        var on = !btn.classList.contains('pill-active');
        if (on && max > 0) {
            var active = group.querySelectorAll('.self-toggle.pill-active').length;
            if (active >= max) {
                return;
            }
        }
        btn.classList.toggle('pill-active', on);
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        syncSelfHiddenInputs(group);
    }

    var MATCH_MODES = ['ignore', 'prefer', 'hard', 'prefer_not', 'never'];
    var MATCH_LABELS = {
        ignore: 'No preference',
        prefer: 'Prefer',
        prefer_not: 'Prefer not',
        hard: 'Essential',
        never: 'Deal breaker'
    };

    function applyMatchMode(btn, mode) {
        MATCH_MODES.forEach(function (m) {
            btn.classList.remove('match-' + m);
        });
        btn.classList.add('match-' + mode);
        btn.setAttribute('data-mode', mode);
        btn.textContent = MATCH_LABELS[mode] || mode;
        btn.setAttribute('aria-label', 'Match preference: ' + (MATCH_LABELS[mode] || mode) + ' — click to change');
        var wrap = btn.closest('.match-cycle-wrap');
        if (wrap) {
            var input = wrap.querySelector('.match-mode-input');
            if (input) {
                input.value = mode;
            }
        }
    }

    function cycleMatchMode(btn) {
        var current = btn.getAttribute('data-mode') || 'ignore';
        var idx = MATCH_MODES.indexOf(current);
        if (idx < 0) {
            idx = 0;
        }
        var next = MATCH_MODES[(idx + 1) % MATCH_MODES.length];
        applyMatchMode(btn, next);
    }

    document.addEventListener('click', function (e) {
        var matchBtn = e.target.closest('.match-cycle-btn');
        if (matchBtn) {
            e.preventDefault();
            cycleMatchMode(matchBtn);
            return;
        }
        var selfBtn = e.target.closest('.self-toggle');
        if (selfBtn) {
            e.preventDefault();
            toggleSelfPill(selfBtn);
            return;
        }
        var btn = e.target.closest('.pill-toggle');
        if (btn) {
            e.preventDefault();
            toggleTagPill(btn);
            return;
        }
        var radioLabel = e.target.closest('.pill-radio');
        if (radioLabel) {
            var input = radioLabel.querySelector('input[type="radio"]');
            if (input) {
                var group = radioLabel.closest('.pill-group');
                if (group) {
                    group.querySelectorAll('.pill-radio').forEach(function (lbl) {
                        lbl.classList.remove('pill-active');
                    });
                    radioLabel.classList.add('pill-active');
                    input.checked = true;
                }
            }
        }
    });

    document.querySelectorAll('.option-field-group').forEach(function (group) {
        syncSelfHiddenInputs(group);
    });

    function serializeMatchOptions(form) {
        var payload = {};
        form.querySelectorAll('.match-mode-input').forEach(function (input) {
            var m = input.name && input.name.match(/^match_mode\[([^\]]+)\]\[([^\]]+)\]$/);
            if (!m) {
                return;
            }
            if (!payload[m[1]]) {
                payload[m[1]] = {};
            }
            payload[m[1]][m[2]] = input.value || 'ignore';
        });
        if (Object.keys(payload).length === 0) {
            return;
        }
        var jsonInput = form.querySelector('[name="match_options_json"]');
        if (jsonInput) {
            jsonInput.value = JSON.stringify(payload);
        }
        form.querySelectorAll('.match-mode-input').forEach(function (input) {
            input.disabled = true;
        });
    }

    document.querySelectorAll('form.profile-form, form.wizard-form').forEach(function (form) {
        form.addEventListener('submit', function () {
            serializeMatchOptions(form);
        });
    });

    function updateDualRange(container) {
        var minEl = container.querySelector('.dual-range-min');
        var maxEl = container.querySelector('.dual-range-max');
        if (!minEl || !maxEl) {
            return;
        }
        var lo = parseInt(minEl.value, 10);
        var hi = parseInt(maxEl.value, 10);
        if (lo > hi) {
            if (container.dataset.activeThumb === 'min') {
                hi = lo;
                maxEl.value = String(hi);
            } else {
                lo = hi;
                minEl.value = String(lo);
            }
        }
        var absMin = parseInt(minEl.min, 10);
        var absMax = parseInt(minEl.max, 10);
        var span = absMax - absMin;
        var fill = container.querySelector('.dual-range-fill');
        if (fill && span > 0) {
            var pctLo = ((lo - absMin) / span) * 100;
            var pctHi = ((hi - absMin) / span) * 100;
            fill.style.left = pctLo + '%';
            fill.style.width = (pctHi - pctLo) + '%';
        }
        var minDisplay = container.parentElement
            ? container.parentElement.querySelector('.age-range-min-display')
            : null;
        var maxDisplay = container.parentElement
            ? container.parentElement.querySelector('.age-range-max-display')
            : null;
        if (minDisplay) {
            minDisplay.textContent = String(lo);
        }
        if (maxDisplay) {
            maxDisplay.textContent = String(hi);
        }
        if (hi - lo <= 2) {
            if (container.dataset.activeThumb === 'min') {
                minEl.style.zIndex = '4';
                maxEl.style.zIndex = '3';
            } else {
                minEl.style.zIndex = '2';
                maxEl.style.zIndex = '4';
            }
        } else {
            minEl.style.zIndex = '2';
            maxEl.style.zIndex = '3';
        }
    }

    document.querySelectorAll('.dual-range').forEach(function (container) {
        var minEl = container.querySelector('.dual-range-min');
        var maxEl = container.querySelector('.dual-range-max');
        if (!minEl || !maxEl) {
            return;
        }
        minEl.addEventListener('input', function () {
            container.dataset.activeThumb = 'min';
            updateDualRange(container);
        });
        maxEl.addEventListener('input', function () {
            container.dataset.activeThumb = 'max';
            updateDualRange(container);
        });
        updateDualRange(container);
    });

    function distanceSliderToKm(sliderVal, minKm, maxKm, steps) {
        var slider = Math.max(0, Math.min(steps, parseInt(sliderVal, 10) || 0));
        if (slider <= 0) {
            return minKm;
        }
        if (slider >= steps) {
            return maxKm;
        }
        var t = slider / steps;
        return Math.round(minKm * Math.pow(maxKm / minKm, t));
    }

    function distanceKmToSlider(km, minKm, maxKm, steps) {
        km = Math.max(minKm, Math.min(maxKm, parseInt(km, 10) || minKm));
        if (km <= minKm) {
            return 0;
        }
        if (km >= maxKm) {
            return steps;
        }
        var t = Math.log(km / minKm) / Math.log(maxKm / minKm);
        return Math.round(t * steps);
    }

    function syncDistanceExpRange(container) {
        if (!container) {
            return;
        }
        var slider = container.querySelector('.distance-exp-slider');
        var hidden = container.querySelector('[name="pref_distance_km"]');
        var display = container.querySelector('.distance-range-display');
        if (!slider || !hidden) {
            return;
        }
        var minKm = parseInt(container.getAttribute('data-distance-min') || '5', 10);
        var maxKm = parseInt(container.getAttribute('data-distance-max') || '5000', 10);
        var steps = parseInt(container.getAttribute('data-distance-steps') || '1000', 10);
        var km = distanceSliderToKm(slider.value, minKm, maxKm, steps);
        hidden.value = String(km);
        slider.setAttribute('aria-valuenow', String(km));
        if (display) {
            display.textContent = String(km);
        }
    }

    document.querySelectorAll('.distance-exp-range').forEach(function (container) {
        var slider = container.querySelector('.distance-exp-slider');
        var hidden = container.querySelector('[name="pref_distance_km"]');
        if (!slider || !hidden) {
            return;
        }
        var minKm = parseInt(container.getAttribute('data-distance-min') || '5', 10);
        var maxKm = parseInt(container.getAttribute('data-distance-max') || '5000', 10);
        var steps = parseInt(container.getAttribute('data-distance-steps') || '1000', 10);
        slider.value = String(distanceKmToSlider(hidden.value, minKm, maxKm, steps));
        syncDistanceExpRange(container);
        slider.addEventListener('input', function () {
            syncDistanceExpRange(container);
        });
    });

    document.querySelectorAll('.range-input').forEach(function (slider) {
        if (slider.closest('.dual-range') || slider.classList.contains('distance-exp-slider')) {
            return;
        }
        slider.addEventListener('input', function () {
            var pairId = slider.getAttribute('data-range-pair');
            var container = slider.closest('.range-group') || slider.closest('.field-group');
            if (pairId && container) {
                var minEl = container.querySelector('[name="pref_age_min"], [name="age_min"]');
                var maxEl = container.querySelector('[name="pref_age_max"], [name="age_max"]');
                if (minEl && maxEl) {
                    var lo = parseInt(minEl.value, 10);
                    var hi = parseInt(maxEl.value, 10);
                    if (lo > hi) {
                        if (slider === minEl) {
                            maxEl.value = lo;
                        } else {
                            minEl.value = hi;
                        }
                    }
                    var display = container.querySelector('.age-range-display');
                    if (display) {
                        display.textContent = minEl.value + ' — ' + maxEl.value;
                    }
                }
            }
        });
    });

    document.querySelectorAll('details.advanced-section').forEach(function (el) {
        el.addEventListener('toggle', function () {
            if (el.open) {
                el.classList.add('advanced-open');
            }
        });
    });

    var detectBtn = document.getElementById('detect-suburb-btn');
    if (detectBtn) {
        var statusEl = document.getElementById('suburb-gps-status');
        var suburbInput = document.getElementById('suburb');

        detectBtn.addEventListener('click', function (e) {
            e.preventDefault();

            if (!window.isSecureContext) {
                if (statusEl) {
                    statusEl.textContent = 'Location requires HTTPS. Open the site via https://sandgroper.net/date/';
                }
                return;
            }
            if (!navigator.geolocation) {
                if (statusEl) {
                    statusEl.textContent = 'Geolocation is not supported on this device.';
                }
                return;
            }

            var apiUrl = detectBtn.getAttribute('data-api-url')
                || (appPath() + '/nearest_suburb.php');

            if (statusEl) {
                statusEl.textContent = 'Getting your location…';
            }
            detectBtn.disabled = true;

            navigator.geolocation.getCurrentPosition(function (pos) {
                var url = apiUrl
                    + '?lat=' + encodeURIComponent(pos.coords.latitude)
                    + '&lng=' + encodeURIComponent(pos.coords.longitude);

                fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                    .then(function (r) {
                        return r.text().then(function (text) {
                            var data = {};
                            try {
                                data = JSON.parse(text);
                            } catch (err) {
                                data = { message: 'Server returned an invalid response.' };
                            }
                            return { ok: r.ok, status: r.status, data: data };
                        });
                    })
                    .then(function (res) {
                        detectBtn.disabled = false;
                        if (res.ok && res.data.suburb && suburbInput) {
                            suburbInput.value = res.data.suburb;
                            if (statusEl) {
                                statusEl.textContent = 'Closest suburb: ' + res.data.suburb;
                            }
                        } else if (statusEl) {
                            statusEl.textContent = res.data.message
                                || ('Lookup failed (HTTP ' + res.status + '). Pick a suburb manually.');
                        }
                    })
                    .catch(function () {
                        detectBtn.disabled = false;
                        if (statusEl) {
                            statusEl.textContent = 'Network error. Check connection or pick a suburb manually.';
                        }
                    });
            }, function (err) {
                detectBtn.disabled = false;
                var msg = 'Location permission denied or unavailable.';
                if (err && err.code === 1) {
                    msg = 'Location blocked — allow location access in your browser settings.';
                } else if (err && err.code === 3) {
                    msg = 'Location timed out — try again outdoors or pick manually.';
                }
                if (statusEl) {
                    statusEl.textContent = msg;
                }
            }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
        });
    }

    document.querySelectorAll('.recovery-words-block').forEach(function (block) {
        var dataEl = block.querySelector('.recovery-words-data');
        var filename = block.getAttribute('data-filename') || 'recovery-words';
        if (!dataEl) return;
        var text = dataEl.value;

        var copyBtn = block.querySelector('[data-recovery-copy]');
        if (copyBtn) {
            copyBtn.addEventListener('click', function () {
                copyToClipboard(text).then(function () {
                    copyBtn.textContent = 'Copied!';
                    setTimeout(function () { copyBtn.textContent = 'Copy all'; }, 2000);
                }).catch(function () {
                    alert('Copy failed. Try Download .txt instead.');
                });
            });
        }

        var downloadBtn = block.querySelector('[data-recovery-download]');
        if (downloadBtn) {
            downloadBtn.addEventListener('click', function () {
                var blob = new Blob([text], { type: 'text/plain' });
                var url = URL.createObjectURL(blob);
                var a = document.createElement('a');
                a.href = url;
                a.download = filename + '.txt';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                URL.revokeObjectURL(url);
            });
        }

        var printBtn = block.querySelector('[data-recovery-print]');
        if (printBtn) {
            printBtn.addEventListener('click', function () {
                var win = window.open('', '_blank');
                if (!win) {
                    alert('Pop-up blocked. Allow pop-ups to print, or use Download .txt.');
                    return;
                }
                win.document.write('<!DOCTYPE html><html><head><title>Recovery Words</title>');
                win.document.write('<style>body{font-family:monospace;font-size:11px;line-height:1.6;padding:1rem}h1{font-size:16px}</style>');
                win.document.write('</head><body><h1>Sandgroper Date — Recovery Words</h1>');
                win.document.write('<p>Keep this document private. Store in a safe place.</p><pre>');
                win.document.write(text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'));
                win.document.write('</pre></body></html>');
                win.document.close();
                win.focus();
                win.print();
            });
        }
    });

    var messengerForm = document.getElementById('messenger-submit-form');
    if (messengerForm) {
        var platformSelect = document.getElementById('platform');
        var platformHint = document.getElementById('messenger-platform-hint');
        var usernameInput = document.getElementById('messenger_username');
        var linkInput = document.getElementById('share_link');

        function profileField(platform, suffix) {
            return messengerForm.getAttribute('data-profile-' + platform + '-' + suffix) || '';
        }

        function fillMessengerFromProfile(platform) {
            if (usernameInput) {
                usernameInput.value = profileField(platform, 'username');
                usernameInput.placeholder = platform === 'whatsapp' ? 'myname.smith' : 'nickname.01';
            }
            if (linkInput) {
                linkInput.value = profileField(platform, 'link');
            }
        }

        function updateMessengerHint() {
            if (!platformSelect || !platformHint) {
                return;
            }
            var attr = 'data-hint-' + platformSelect.value;
            platformHint.textContent = platformHint.getAttribute(attr) || '';
        }

        if (platformSelect) {
            platformSelect.addEventListener('change', function () {
                fillMessengerFromProfile(platformSelect.value);
                updateMessengerHint();
            });
        }
        updateMessengerHint();
    }

    function renderQrInto(el, text) {
        if (!el || typeof QRCode === 'undefined' || !text) {
            return;
        }
        el.innerHTML = '';
        try {
            new QRCode(el, {
                text: text,
                width: 160,
                height: 160,
                colorDark: '#2c3e50',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
        } catch (err) {
            el.innerHTML = '';
        }
    }

    function showRevealed(box, data) {
        if (!box) return;
        box.style.display = 'block';

        var username = data.username || data.value || '';
        var platform = data.platform || '';
        var link = data.link || '';
        var qrTarget = data.qr_target || link || username;

        var platformEl = box.querySelector('[data-reveal-platform]');
        if (platformEl) {
            platformEl.textContent = platform === 'signal' ? 'Signal' : 'WhatsApp';
            platformEl.style.display = platform ? 'inline-block' : 'none';
        }

        var handleEl = box.querySelector('[data-reveal-username]');
        if (handleEl) handleEl.textContent = username;

        var copyBtn = box.querySelector('[data-copy-username]');
        if (copyBtn) {
            copyBtn.onclick = function () {
                copyToClipboard(username).then(function () {
                    copyBtn.classList.add('copy-pill--copied');
                    copyBtn.setAttribute('title', 'Copied!');
                    setTimeout(function () {
                        copyBtn.classList.remove('copy-pill--copied');
                        copyBtn.setAttribute('title', 'Copy username');
                    }, 2000);
                });
            };
        }

        var openLink = box.querySelector('[data-open-link]');
        if (openLink) {
            if (link) {
                openLink.href = link;
                openLink.textContent = platform === 'signal' ? 'Open Signal' : 'Open WhatsApp';
                openLink.style.display = 'inline-block';
            } else {
                openLink.style.display = 'none';
                openLink.removeAttribute('href');
            }
        }

        var qrWrap = box.querySelector('[data-reveal-qr-wrap]');
        var qrEl = box.querySelector('[data-reveal-qr]');
        if (qrWrap && qrEl && qrTarget) {
            qrWrap.style.display = 'block';
            renderQrInto(qrEl, qrTarget);
        } else if (qrWrap) {
            qrWrap.style.display = 'none';
        }

        var hintEl = box.querySelector('[data-reveal-hint]');
        if (hintEl) {
            if (link) {
                hintEl.textContent = 'Tap Open to start a chat, or scan the QR code.';
            } else if (platform === 'signal') {
                hintEl.textContent = 'Open Signal and search for this username, or scan the QR code.';
            } else {
                hintEl.textContent = 'Open WhatsApp and search for this username, or scan the QR code.';
            }
        }
    }

    document.querySelectorAll('[data-totp-qr]').forEach(function (el) {
        renderQrInto(el, el.getAttribute('data-totp-qr') || '');
    });

    document.querySelectorAll('[data-reveal-qr]').forEach(function (el) {
        var target = el.getAttribute('data-reveal-qr');
        if (target) {
            renderQrInto(el, target);
        }
    });

    document.querySelectorAll('[data-copy-text]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var text = btn.getAttribute('data-copy-text') || '';
            if (!text) return;
            copyToClipboard(text).then(function () {
                btn.classList.add('copy-pill--copied');
                setTimeout(function () { btn.classList.remove('copy-pill--copied'); }, 2000);
            });
        });
    });

    var swapRevealForm = document.getElementById('swap-reveal-form');
    if (swapRevealForm) {
        swapRevealForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var revealUrl = swapRevealForm.getAttribute('data-reveal-url');
            var matchId = swapRevealForm.getAttribute('data-match-id');
            var swapId = swapRevealForm.getAttribute('data-swap-id');
            var codeInput = swapRevealForm.querySelector('[name="totp_code"]');
            var body = new FormData();
            body.append('csrf_token', csrfToken());
            body.append('match_id', matchId || '');
            body.append('swap_id', swapId || '');
            body.append('totp_code', codeInput ? codeInput.value : '');
            var submitBtn = swapRevealForm.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;
            fetchWithCsrf(revealUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: body
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data || !data.ok) {
                        alert((data && data.error) ? data.error : 'Could not reveal username.');
                        return;
                    }
                    swapRevealForm.style.display = 'none';
                    showRevealed(document.getElementById('reveal-result'), data);
                })
                .catch(function () {
                    alert('Could not reveal username. Please try again.');
                })
                .finally(function () {
                    if (submitBtn) submitBtn.disabled = false;
                });
        });
    }

    (function initDirectoryActivityAck() {
        if (window.location.pathname.indexOf('directory.php') === -1) {
            return;
        }

        var dismissConfirmed = false;
        var dismissInFlight = false;
        var dismissUrl = appPath() + '/directory.php';

        function dismissPayload() {
            var body = new URLSearchParams();
            body.append('csrf_token', csrfToken());
            body.append('action', 'dismiss_activity_banner');
            return body;
        }

        function dismissActivityBanner(useBeacon) {
            if (dismissConfirmed) {
                return Promise.resolve();
            }

            var body = dismissPayload();
            if (useBeacon && navigator.sendBeacon) {
                var blob = new Blob([body.toString()], { type: 'application/x-www-form-urlencoded' });
                if (navigator.sendBeacon(dismissUrl, blob)) {
                    dismissConfirmed = true;
                    return Promise.resolve();
                }
            }

            if (dismissInFlight) {
                return Promise.resolve();
            }

            dismissInFlight = true;
            return fetch(dismissUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-Token': csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: body.toString(),
                keepalive: true,
                credentials: 'same-origin'
            }).then(function (res) {
                if (res.ok || res.status === 204) {
                    dismissConfirmed = true;
                }
            }).catch(function () {
                /* allow retry on pagehide/navigation */
            }).finally(function () {
                dismissInFlight = false;
            });
        }

        function hideActivityBanner() {
            var banner = document.getElementById('activity-banner');
            if (banner) {
                banner.remove();
            }
        }

        var closeBtn = document.getElementById('activity-banner-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', function (event) {
                event.preventDefault();
                hideActivityBanner();
                dismissActivityBanner(false).catch(function () {
                    window.location.reload();
                });
            });
        }

        window.addEventListener('pagehide', function () {
            dismissActivityBanner(true);
        });

        document.querySelectorAll('.main-nav a, .logo, .directory-sort a, .pagination a').forEach(function (link) {
            link.addEventListener('click', function () {
                var href = link.getAttribute('href') || '';
                if (href.indexOf('directory.php') === -1) {
                    dismissActivityBanner(true);
                }
            });
        });
    })();

    (function initProfileCatalogToggle() {
        function bindToggle(selector, action, extraFields) {
            document.querySelectorAll(selector).forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (btn.disabled) {
                        return;
                    }
                    var body = new FormData();
                    body.append('action', action);
                    body.append('csrf_token', csrfToken());
                    if (extraFields) {
                        extraFields(btn, body);
                    }
                    btn.disabled = true;
                    fetchWithCsrf(window.location.href, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: body
                    })
                        .then(function (res) {
                            if (!res.ok) {
                                throw new Error('Toggle failed');
                            }
                            return res.json();
                        })
                        .then(function (data) {
                            if (!data || !data.ok) {
                                throw new Error('Toggle failed');
                            }
                            var active = !!data.active;
                            btn.setAttribute('data-active', active ? '1' : '0');
                            btn.classList.toggle('btn-success', active);
                            btn.classList.toggle('btn-warning', !active);
                            btn.textContent = active ? 'Hide' : 'Unhide';
                            var row = btn.closest('tr');
                            var activeCell = row ? row.querySelector('[data-label="Active"]') : null;
                            if (activeCell) {
                                activeCell.textContent = active ? 'Yes' : 'No';
                            }
                        })
                        .catch(function () {
                            alert('Could not update visibility. Please refresh and try again.');
                        })
                        .finally(function () {
                            btn.disabled = false;
                        });
                });
            });
        }

        bindToggle('[data-profile-field-toggle]', 'toggle_field', function (btn, body) {
            body.append('field_key', btn.getAttribute('data-field-key') || '');
        });

        bindToggle('[data-profile-option-toggle]', 'toggle_option', function (btn, body) {
            body.append('id', btn.getAttribute('data-option-id') || '');
            body.append('field_key', btn.getAttribute('data-field-key') || '');
        });
    })();

    (function initProfileMatchingAdmin() {
        var weightInputs = document.querySelectorAll('[data-weight-input]');
        var sumDisplay = document.getElementById('weight-sum-display');
        if (weightInputs.length && sumDisplay) {
            function updateWeightSum() {
                var sum = 0;
                weightInputs.forEach(function (input) {
                    if (parseFloat(input.value) > 0) {
                        sum += parseFloat(input.value) || 0;
                    }
                });
                sumDisplay.textContent = sum.toFixed(3);
                sumDisplay.classList.toggle('weight-sum--invalid', Math.abs(sum - 1.0) > 0.001);
            }
            weightInputs.forEach(function (input) {
                input.addEventListener('input', updateWeightSum);
            });
            updateWeightSum();
        }

        document.querySelectorAll('.compat-rule-type-select').forEach(function (select) {
            select.addEventListener('change', function () {
                var field = select.getAttribute('data-field');
                var value = select.value;
                document.querySelectorAll('.compat-panel[data-field="' + field + '"]').forEach(function (panel) {
                    panel.hidden = true;
                });
                var panelClass = value === 'personality_matrix'
                    ? 'compat-panel-matrix'
                    : (value === 'behaviour_ordinal' ? 'compat-panel-ordinal' : 'compat-panel-exact');
                var panel = document.querySelector('.' + panelClass + '[data-field="' + field + '"]');
                if (panel) {
                    panel.hidden = false;
                }
            });
        });

        var itemTypeSelect = document.getElementById('matching-item-type');
        if (itemTypeSelect) {
            function syncMatchingAddPanels() {
                var value = itemTypeSelect.value;
                document.querySelectorAll('[data-add-panel]').forEach(function (panel) {
                    panel.hidden = panel.getAttribute('data-add-panel') !== value;
                });
            }
            itemTypeSelect.addEventListener('change', syncMatchingAddPanels);
            syncMatchingAddPanels();
        }

        var addRuleType = document.querySelector('.matching-add-rule-type');
        if (addRuleType) {
            function syncAddRuleType() {
                var isClash = addRuleType.value === 'field_pair_conflict';
                document.querySelectorAll('.matching-add-score-fields').forEach(function (el) {
                    el.hidden = isClash;
                });
                document.querySelectorAll('.matching-add-clash-fields').forEach(function (el) {
                    el.hidden = !isClash;
                });
                document.querySelectorAll('.matching-add-weight-group').forEach(function (el) {
                    el.hidden = isClash;
                });
            }
            addRuleType.addEventListener('change', syncAddRuleType);
            syncAddRuleType();
        }

        document.querySelectorAll('.matching-hide-pairs-toggle').forEach(function (toggle) {
            toggle.addEventListener('change', function () {
                var key = toggle.getAttribute('data-rule');
                document.querySelectorAll('.matching-hide-pairs-panel[data-rule="' + key + '"]').forEach(function (panel) {
                    panel.hidden = !toggle.checked;
                });
            });
        });
    })();

    (function initDirectoryProfileExpand() {
        var path = window.location.pathname || '';
        if (path.indexOf('directory.php') === -1 && path.indexOf('profile.php') === -1) {
            return;
        }

        function collapseCard(card) {
            if (!card) {
                return;
            }
            card.classList.remove('is-expanded');
            var expanded = card.querySelector('.user-card-expanded');
            var trigger = card.querySelector('.profile-expand-trigger');
            if (expanded) {
                expanded.hidden = true;
            }
            if (trigger) {
                trigger.setAttribute('aria-expanded', 'false');
            }
        }

        function collapseAllExcept(exceptCard) {
            document.querySelectorAll('.user-card').forEach(function (card) {
                if (card !== exceptCard) {
                    collapseCard(card);
                }
            });
        }

        function loadExpandedBody(card, userId, body) {
            body.innerHTML = '<p class="muted profile-expand-loading">Loading…</p>';
            var url = appPath() + '/member_profile_expand.php?user_id=' + encodeURIComponent(userId);
            fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' } })
                .then(function (res) {
                    if (!res.ok) {
                        throw new Error('load failed');
                    }
                    return res.text();
                })
                .then(function (html) {
                    body.innerHTML = html;
                    card.setAttribute('data-expand-loaded', '1');
                })
                .catch(function () {
                    body.innerHTML = '<p class="muted profile-expand-error">Could not load profile. <button type="button" class="btn btn-secondary btn-sm profile-expand-retry">Retry</button></p>';
                });
        }

        function loadProfileSummary(btn) {
            var block = btn.closest('.profile-summary-block');
            var resultEl = block && block.querySelector('.profile-summary-result');
            if (!resultEl || btn.disabled || btn.getAttribute('data-summary-loaded') === '1') {
                return;
            }

            var targetId = btn.getAttribute('data-target-id');
            if (!targetId) {
                return;
            }

            btn.classList.add('is-loading');
            btn.disabled = true;
            resultEl.hidden = false;
            resultEl.classList.add('is-loading');
            resultEl.textContent = 'Generating summary…';

            var formData = new FormData();
            formData.append('target_id', targetId);

            window.fetchWithCsrf(appPath() + '/profile_match_summary.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                body: formData
            })
                .then(function (res) {
                    return res.text().then(function (text) {
                        var data = {};
                        try {
                            data = JSON.parse(text);
                        } catch (err) {
                            data = { ok: false, error: 'Invalid response.' };
                        }
                        return { ok: res.ok, data: data };
                    });
                })
                .then(function (res) {
                    btn.classList.remove('is-loading');
                    resultEl.classList.remove('is-loading');
                    if (res.ok && res.data.ok && res.data.summary) {
                        resultEl.textContent = res.data.summary;
                        btn.setAttribute('data-summary-loaded', '1');
                        btn.hidden = true;
                        return;
                    }
                    btn.disabled = false;
                    var errMsg = (res.data && res.data.error) ? res.data.error : 'Could not generate summary.';
                    resultEl.innerHTML = '';
                    var errP = document.createElement('p');
                    errP.className = 'profile-summary-error muted';
                    errP.textContent = errMsg + ' ';
                    var retryBtn = document.createElement('button');
                    retryBtn.type = 'button';
                    retryBtn.className = 'btn btn-secondary btn-sm profile-summary-retry';
                    retryBtn.textContent = 'Retry';
                    errP.appendChild(retryBtn);
                    resultEl.appendChild(errP);
                })
                .catch(function () {
                    btn.classList.remove('is-loading');
                    btn.disabled = false;
                    resultEl.classList.remove('is-loading');
                    resultEl.innerHTML = '<p class="profile-summary-error muted">Network error. <button type="button" class="btn btn-secondary btn-sm profile-summary-retry">Retry</button></p>';
                });
        }

        document.addEventListener('click', function (e) {
            var summaryBtn = e.target.closest('.profile-summary-btn');
            if (summaryBtn) {
                e.preventDefault();
                e.stopPropagation();
                loadProfileSummary(summaryBtn);
                return;
            }

            var summaryRetry = e.target.closest('.profile-summary-retry');
            if (summaryRetry) {
                e.preventDefault();
                e.stopPropagation();
                var block = summaryRetry.closest('.profile-summary-block');
                var btn = block && block.querySelector('.profile-summary-btn');
                if (btn) {
                    var resultEl = block.querySelector('.profile-summary-result');
                    if (resultEl) {
                        resultEl.innerHTML = '';
                        resultEl.hidden = true;
                    }
                    btn.disabled = false;
                    loadProfileSummary(btn);
                }
                return;
            }

            var retryBtn = e.target.closest('.profile-expand-retry');
            if (retryBtn) {
                var card = retryBtn.closest('.user-card');
                var body = card && card.querySelector('.user-card-expanded-body');
                var userId = card && card.getAttribute('data-user-id');
                if (body && userId) {
                    loadExpandedBody(card, userId, body);
                }
                return;
            }

            var trigger = e.target.closest('.profile-expand-trigger');
            if (!trigger || trigger.disabled) {
                return;
            }
            e.preventDefault();
            var card = trigger.closest('.user-card');
            if (!card) {
                return;
            }
            var expanded = card.querySelector('.user-card-expanded');
            var body = card.querySelector('.user-card-expanded-body');
            if (!expanded || !body) {
                return;
            }
            var isOpen = trigger.getAttribute('aria-expanded') === 'true';
            if (isOpen) {
                collapseCard(card);
                return;
            }
            collapseAllExcept(card);
            expanded.hidden = false;
            card.classList.add('is-expanded');
            trigger.setAttribute('aria-expanded', 'true');
            var userId = trigger.getAttribute('data-user-id') || card.getAttribute('data-user-id');
            if (!userId) {
                return;
            }
            if (card.getAttribute('data-expand-loaded') !== '1') {
                loadExpandedBody(card, userId, body);
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') {
                return;
            }
            document.querySelectorAll('.user-card.is-expanded').forEach(collapseCard);
        });
    })();
})();
