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

    document.querySelectorAll('select[data-auto-submit]').forEach(function (select) {
        select.addEventListener('change', function () {
            if (select.form) {
                select.form.submit();
            }
        });
    });

    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            var msg = el.getAttribute('data-confirm') || 'Are you sure?';
            if (!confirm(msg)) {
                e.preventDefault();
            }
        });
    });

    (function initDeleteAccountForm() {
        var form = document.getElementById('delete-account-form');
        if (!form) {
            return;
        }
        var expected = form.getAttribute('data-expected-username') || '';
        var step1 = document.getElementById('delete-account-step-1');
        var step2 = document.getElementById('delete-account-step-2');
        var beginBtn = document.getElementById('delete-account-begin');
        var cancelBtn = document.getElementById('delete-account-cancel');
        var nameInput = form.querySelector('#delete_confirm_username');
        var submitBtn = document.getElementById('delete-account-submit');
        if (!step1 || !step2 || !beginBtn || !nameInput || !submitBtn) {
            return;
        }

        function resetDeleteSteps() {
            step2.hidden = true;
            step1.hidden = false;
            nameInput.value = '';
            submitBtn.disabled = true;
        }

        beginBtn.addEventListener('click', function () {
            if (!confirm('Delete your account? You will need to type your display name on the next step.')) {
                return;
            }
            step1.hidden = true;
            step2.hidden = false;
            nameInput.focus();
        });

        if (cancelBtn) {
            cancelBtn.addEventListener('click', resetDeleteSteps);
        }

        nameInput.addEventListener('input', function () {
            submitBtn.disabled = nameInput.value.trim() !== expected;
        });
    })();

    var displayNameMin = parseInt(document.querySelector('meta[name="display-name-min"]')?.getAttribute('content') || '3', 10);
    var displayNameMax = parseInt(document.querySelector('meta[name="display-name-max"]')?.getAttribute('content') || '16', 10);
    var displayNamePattern = new RegExp('^[a-zA-Z0-9_]{' + displayNameMin + ',' + displayNameMax + '}$');
    var displayNameInvalidMsg = 'Display name must be ' + displayNameMin + '–' + displayNameMax
        + ' characters: letters, numbers, and underscores only. No spaces or hyphens.';

    document.querySelectorAll('form.profile-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            var nameInput = form.querySelector('#username[name="username"]');
            if (!nameInput) {
                return;
            }
            var original = (nameInput.getAttribute('data-original-display-name') || '').trim();
            var next = (nameInput.value || '').trim();
            if (!displayNamePattern.test(next)) {
                e.preventDefault();
                alert(displayNameInvalidMsg);
                nameInput.focus();
                return;
            }
            if (original === '' || next === original) {
                return;
            }
            var msg = 'Change display name from “' + original + '” to “' + next + '”? '
                + 'Your old name may become available to others immediately.';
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
        if (matchBtn && !matchBtn.closest('[data-match-cycle-demo]')) {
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

    function startMatchCycleDemos() {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }
        document.querySelectorAll('[data-match-cycle-demo]').forEach(function (root) {
            if (root.getAttribute('data-demo-started') === '1') {
                return;
            }
            root.setAttribute('data-demo-started', '1');
            var btn = root.querySelector('.match-cycle-demo-btn');
            var stage = root.querySelector('.match-cycle-demo-stage');
            if (!btn || !stage) {
                return;
            }
            function tick() {
                stage.classList.remove('is-tapping');
                void stage.offsetWidth;
                stage.classList.add('is-tapping');
                window.setTimeout(function () {
                    var current = btn.getAttribute('data-mode') || 'ignore';
                    var idx = MATCH_MODES.indexOf(current);
                    if (idx < 0) {
                        idx = 0;
                    }
                    applyMatchMode(btn, MATCH_MODES[(idx + 1) % MATCH_MODES.length]);
                }, 200);
            }
            window.setTimeout(function () {
                tick();
                window.setInterval(tick, 1000);
            }, 700);
        });
    }

    startMatchCycleDemos();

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
        var syncAdvancedIcon = function () {
            if (!el.classList.contains('profile-public-advanced')) {
                var icon = el.querySelector('.advanced-toggle-icon');
                if (icon) {
                    icon.textContent = el.open ? 'expand_less' : 'expand_more';
                }
            }
            if (el.open) {
                el.classList.add('advanced-open');
            } else {
                el.classList.remove('advanced-open');
            }
        };
        if (!el.classList.contains('profile-public-advanced')) {
            el.open = false;
        }
        syncAdvancedIcon();
        el.addEventListener('toggle', syncAdvancedIcon);
    });

    document.querySelectorAll('.profile-section--collapsible .profile-section-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var section = btn.closest('.profile-section--collapsible');
            if (!section) {
                return;
            }
            var open = !section.classList.contains('is-open');
            section.classList.toggle('is-open', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            var icon = btn.querySelector('.profile-section-toggle-icon');
            var label = btn.querySelector('.profile-section-toggle-label');
            if (icon) {
                icon.textContent = open ? 'expand_less' : 'expand_more';
            }
            if (label) {
                label.textContent = open ? 'Close' : 'Open';
            }
        });
    });

    document.querySelectorAll('.field-group--collapsible > .field-label-row').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var group = btn.closest('.field-group--collapsible');
            if (!group) {
                return;
            }
            var open = !group.classList.contains('is-open');
            group.classList.toggle('is-open', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            var icon = btn.querySelector('.field-label-toggle-icon');
            if (icon) {
                icon.textContent = open ? 'expand_less' : 'expand_more';
            }
            var sr = btn.querySelector('.sr-only');
            if (sr) {
                sr.textContent = open ? 'Close' : 'Open';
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

    document.querySelectorAll('.messenger-submit-form').forEach(function (messengerForm) {
        var shareWhatsapp = messengerForm.querySelector('[name="share_whatsapp"]');
        var shareSignal = messengerForm.querySelector('[name="share_signal"]');
        var waFields = messengerForm.querySelector('[data-platform-fields="whatsapp"]');
        var sigFields = messengerForm.querySelector('[data-platform-fields="signal"]');

        function profileField(platform, suffix) {
            return messengerForm.getAttribute('data-profile-' + platform + '-' + suffix) || '';
        }

        function updatePlatformHints() {
            messengerForm.querySelectorAll('.messenger-platform-hint--inline').forEach(function (hintEl) {
                var wa = hintEl.getAttribute('data-hint-whatsapp');
                var sig = hintEl.getAttribute('data-hint-signal');
                if (hintEl.closest('[data-platform-fields="whatsapp"]') && wa) {
                    hintEl.textContent = wa;
                }
                if (hintEl.closest('[data-platform-fields="signal"]') && sig) {
                    hintEl.textContent = sig;
                }
            });
        }

        function syncPlatformSections() {
            var waOn = shareWhatsapp && shareWhatsapp.checked;
            var sigOn = shareSignal && shareSignal.checked;
            if (waFields) {
                waFields.hidden = !waOn;
            }
            if (sigFields) {
                sigFields.hidden = !sigOn;
            }
        }

        function maybePrefill(platform) {
            var block = messengerForm.querySelector('[data-platform-fields="' + platform + '"]');
            if (!block) {
                return;
            }
            var userInput = block.querySelector('[name="messenger_' + platform + '_username"]');
            var linkInput = block.querySelector('[name="messenger_' + platform + '_link"]');
            if (userInput && userInput.value.trim() === '') {
                userInput.value = profileField(platform, 'username');
            }
            if (linkInput && linkInput.value.trim() === '') {
                linkInput.value = profileField(platform, 'link');
            }
        }

        function onShareToggle(platform, checkbox) {
            if (!checkbox) {
                return;
            }
            checkbox.addEventListener('change', function () {
                syncPlatformSections();
                if (checkbox.checked) {
                    maybePrefill(platform);
                }
            });
        }

        onShareToggle('whatsapp', shareWhatsapp);
        onShareToggle('signal', shareSignal);
        syncPlatformSections();
        updatePlatformHints();

        messengerForm.addEventListener('submit', function (e) {
            var waOn = shareWhatsapp && shareWhatsapp.checked;
            var sigOn = shareSignal && shareSignal.checked;
            if (!waOn && !sigOn) {
                e.preventDefault();
                alert('Select WhatsApp and/or Signal and enter at least one username.');
            }
        });
    });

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

    function platformLabel(platform) {
        return platform === 'signal' ? 'Signal' : 'WhatsApp';
    }

    function buildRevealHandleBlock(handle) {
        var username = handle.username || '';
        var platform = handle.platform || '';
        var link = handle.link || '';
        var qrTarget = handle.qr_target || link || username;
        var block = document.createElement('div');
        block.className = 'reveal-handle-block';
        block.setAttribute('data-reveal-handle-block', '');

        var badge = document.createElement('span');
        badge.className = 'badge reveal-platform';
        badge.textContent = platformLabel(platform);
        block.appendChild(badge);

        var row = document.createElement('div');
        row.className = 'reveal-username-row';
        var handleEl = document.createElement('div');
        handleEl.className = 'reveal-handle';
        handleEl.textContent = username;
        row.appendChild(handleEl);

        var copyBtn = document.createElement('button');
        copyBtn.type = 'button';
        copyBtn.className = 'copy-pill';
        copyBtn.setAttribute('aria-label', 'Copy username');
        copyBtn.setAttribute('title', 'Copy username');
        copyBtn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M16 1H4c-1.1 0-2 .9-2 2v14h2V3h12V1zm3 4H8c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h11c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm0 16H8V7h11v14z"/></svg>';
        copyBtn.addEventListener('click', function () {
            copyToClipboard(username).then(function () {
                copyBtn.classList.add('copy-pill--copied');
                setTimeout(function () { copyBtn.classList.remove('copy-pill--copied'); }, 2000);
            });
        });
        row.appendChild(copyBtn);
        block.appendChild(row);

        if (link) {
            var actions = document.createElement('div');
            actions.className = 'reveal-actions';
            var openLink = document.createElement('a');
            openLink.className = 'btn btn-primary btn-sm';
            openLink.href = link;
            openLink.target = '_blank';
            openLink.rel = 'noopener';
            openLink.textContent = 'Open ' + platformLabel(platform);
            actions.appendChild(openLink);
            block.appendChild(actions);
        }

        if (qrTarget) {
            var qrWrap = document.createElement('div');
            qrWrap.className = 'reveal-qr-wrap';
            var qrEl = document.createElement('div');
            qrEl.className = 'reveal-qr';
            qrEl.setAttribute('data-reveal-qr', qrTarget);
            qrEl.setAttribute('aria-label', 'QR code');
            qrWrap.appendChild(qrEl);
            block.appendChild(qrWrap);
            renderQrInto(qrEl, qrTarget);
        }

        return block;
    }

    function showRevealed(box, data) {
        if (!box) return;
        box.hidden = false;
        box.style.display = 'block';

        var handles = Array.isArray(data.handles) && data.handles.length
            ? data.handles
            : [{
                platform: data.platform || '',
                username: data.username || data.value || '',
                link: data.link || '',
                qr_target: data.qr_target || data.link || data.username || ''
            }];

        var mount = box.querySelector('[data-reveal-handles-mount]');
        if (mount) {
            mount.innerHTML = '';
            handles.forEach(function (handle) {
                mount.appendChild(buildRevealHandleBlock(handle));
            });
        } else {
            var first = handles[0];
            var username = first.username || '';
            var platform = first.platform || '';
            var link = first.link || '';
            var qrTarget = first.qr_target || link || username;

            var platformEl = box.querySelector('[data-reveal-platform]');
            if (platformEl) {
                platformEl.textContent = platformLabel(platform);
                platformEl.style.display = platform ? 'inline-block' : 'none';
            }

            var handleEl = box.querySelector('[data-reveal-username]');
            if (handleEl) handleEl.textContent = username;

            var copyBtn = box.querySelector('[data-copy-username]');
            if (copyBtn) {
                copyBtn.onclick = function () {
                    copyToClipboard(username).then(function () {
                        copyBtn.classList.add('copy-pill--copied');
                        setTimeout(function () {
                            copyBtn.classList.remove('copy-pill--copied');
                        }, 2000);
                    });
                };
            }

            var openLink = box.querySelector('[data-open-link]');
            if (openLink) {
                if (link) {
                    openLink.href = link;
                    openLink.textContent = 'Open ' + platformLabel(platform);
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
        }

        var pastEl = box.querySelector('[data-reveal-past-usernames]');
        if (pastEl) {
            var past = Array.isArray(data.past_usernames) ? data.past_usernames : [];
            past = past.filter(function (u) { return u; });
            if (past.length) {
                pastEl.textContent = 'Past usernames: ' + past.join(', ');
                pastEl.hidden = false;
            } else {
                pastEl.textContent = '';
                pastEl.hidden = true;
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

    document.querySelectorAll('[data-web-share]').forEach(function (btn) {
        if (!navigator.share) {
            return;
        }
        btn.hidden = false;
        btn.addEventListener('click', function () {
            var payload = {
                title: btn.getAttribute('data-share-title') || '',
                text: btn.getAttribute('data-share-text') || '',
                url: btn.getAttribute('data-share-url') || '',
            };
            if (!payload.title) delete payload.title;
            if (!payload.text) delete payload.text;
            if (!payload.url) delete payload.url;
            if (navigator.canShare && !navigator.canShare(payload) && payload.title) {
                delete payload.title;
            }
            navigator.share(payload).catch(function (err) {
                if (err && err.name === 'AbortError') {
                    return;
                }
                if (payload.url && window.copyToClipboard) {
                    window.copyToClipboard(payload.text ? payload.text + ' ' + payload.url : payload.url);
                }
            });
        });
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

    document.querySelectorAll('[data-dating-toggle]').forEach(function (toggle) {
        toggle.addEventListener('change', function () {
            var block = toggle.closest('.dating-site-block');
            var fields = block ? block.querySelector('.dating-site-fields') : null;
            if (fields) fields.hidden = !toggle.checked;
        });
    });

    document.querySelectorAll('.swap-reveal-form').forEach(function (swapRevealForm) {
        swapRevealForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var revealUrl = swapRevealForm.getAttribute('data-reveal-url');
            var matchId = swapRevealForm.getAttribute('data-match-id');
            var swapId = swapRevealForm.getAttribute('data-swap-id');
            var codeInput = swapRevealForm.querySelector('[name="totp_code"]');
            var resultBox = swapRevealForm.parentElement
                ? swapRevealForm.parentElement.querySelector('[data-reveal-result]')
                : null;
            var body = new FormData();
            body.append('csrf_token', csrfToken());
            body.append('match_id', matchId || '');
            body.append('swap_id', swapId || '');
            if (codeInput && !swapRevealForm.getAttribute('data-reveal-step-up')) {
                body.append('totp_code', codeInput.value);
            }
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
                        if (data && data.need_step_up) {
                            alert(data.error || 'Confirm your identity first (Profile → Login methods).');
                        } else {
                            alert((data && data.error) ? data.error : 'Could not reveal username.');
                        }
                        return;
                    }
                    swapRevealForm.style.display = 'none';
                    var alertInfo = swapRevealForm.parentElement
                        ? swapRevealForm.parentElement.querySelector('.alert-info')
                        : null;
                    if (alertInfo) alertInfo.style.display = 'none';
                    if (resultBox) {
                        resultBox.hidden = false;
                        showRevealed(resultBox, data);
                    }
                })
                .catch(function () {
                    alert('Could not reveal username. Please try again.');
                })
                .finally(function () {
                    if (submitBtn) submitBtn.disabled = false;
                });
        });
    });

    (function initRevealAfterConfirm() {
        var KEY = 'revealAfterConfirm';
        var MAX_AGE_MS = 5 * 60 * 1000;

        function pendingMatchId() {
            try {
                var pending = JSON.parse(sessionStorage.getItem(KEY) || 'null');
                if (!pending || Date.now() - pending.at > MAX_AGE_MS) {
                    sessionStorage.removeItem(KEY);
                    return null;
                }
                return String(pending.matchId);
            } catch (e) {
                return null;
            }
        }

        document.querySelectorAll('.match-partner-handles--action[data-match-id]').forEach(function (box) {
            var matchId = box.getAttribute('data-match-id');

            box.querySelectorAll('.step-up-actions a, .step-up-actions [data-step-up-passkey]').forEach(function (el) {
                el.addEventListener('click', function () {
                    try {
                        sessionStorage.setItem(KEY, JSON.stringify({ matchId: matchId, at: Date.now() }));
                    } catch (e) { /* storage unavailable: member taps Reveal instead */ }
                });
            });

            var form = box.querySelector('.swap-reveal-form[data-reveal-step-up]');
            if (form && pendingMatchId() === matchId) {
                sessionStorage.removeItem(KEY);
                form.dispatchEvent(new Event('submit', { cancelable: true }));
            }
        });
    })();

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

        function syncHardRulePairPanels(select) {
            var formKey = select.getAttribute('data-form');
            var isPairs = select.value === 'field_pair_conflict';
            document.querySelectorAll('.hard-rule-panel-pairs[data-form="' + formKey + '"]').forEach(function (panel) {
                panel.hidden = !isPairs;
            });
        }

        document.querySelectorAll('.hard-rule-type-select').forEach(function (select) {
            select.addEventListener('change', function () {
                syncHardRulePairPanels(select);
            });
            syncHardRulePairPanels(select);
        });
    })();

    (function initDirectoryProfileExpand() {
        var path = window.location.pathname || '';
        if (path.indexOf('directory.php') === -1 && path.indexOf('profile.php') === -1) {
            return;
        }

        function setExpandLabel(trigger, open) {
            if (!trigger) {
                return;
            }
            var text = trigger.querySelector('.profile-expand-text');
            if (!text) {
                return;
            }
            var current = (text.textContent || '').trim();
            if (current === 'No highlights yet — turn on Me toggles below.') {
                return;
            }
            text.textContent = open ? 'Hide details' : 'Show details';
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
                setExpandLabel(trigger, false);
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

        document.addEventListener('click', function (e) {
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
            setExpandLabel(trigger, true);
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
