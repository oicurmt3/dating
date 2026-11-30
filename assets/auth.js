(function () {
    'use strict';

    function appPath() {
        var meta = document.querySelector('meta[name="app-path"]');
        return meta ? meta.getAttribute('content') || '' : '';
    }

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    window.authApi = async function (action, body) {
        var url = appPath() + '/api.php?action=' + encodeURIComponent(action);
        var isPost = body !== undefined && body !== null;
        var opts = {
            method: isPost ? 'POST' : 'GET',
            credentials: 'same-origin',
            headers: isPost ? { 'Content-Type': 'application/json' } : { Accept: 'application/json' },
        };
        if (isPost) {
            opts.body = JSON.stringify(body || {});
            opts.headers['X-CSRF-Token'] = csrfToken();
        }
        var res = await (window.fetchWithCsrf ? window.fetchWithCsrf(url, opts) : fetch(url, opts));
        var data = await res.json().catch(function () { return { ok: false, message: 'Bad response' }; });
        if (!res.ok || !data.ok) {
            var err = new Error(data.message || 'Request failed');
            err.data = data;
            throw err;
        }
        return data;
    };

    window.api = window.authApi;

    function showAuthError(err, fallback) {
        alert((err && err.message) ? err.message : (fallback || 'Something went wrong.'));
    }

    function openAuthDialog(dialog) {
        if (!dialog) return;
        if (typeof dialog.showModal === 'function') {
            if (!dialog.open) dialog.showModal();
        } else {
            dialog.setAttribute('open', '');
        }
    }

    function closeAuthDialog(dialog) {
        if (!dialog) return;
        if (typeof dialog.close === 'function') {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-auth-dialog-open]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                openAuthDialog(document.getElementById(btn.getAttribute('data-auth-dialog-open')));
            });
        });
        document.querySelectorAll('dialog.auth-dialog').forEach(function (dialog) {
            dialog.querySelectorAll('[data-auth-dialog-close]').forEach(function (btn) {
                btn.addEventListener('click', function () { closeAuthDialog(dialog); });
            });
            // Click on the backdrop (outside the card) closes it.
            dialog.addEventListener('click', function (e) {
                if (e.target === dialog) closeAuthDialog(dialog);
            });
        });

        if (typeof webauthnSupported === 'function' && webauthnSupported()) {
            document.querySelectorAll('.auth-passkey-block').forEach(function (block) {
                block.hidden = false;
            });
        }

        var loginBtn = document.getElementById('btn-passkey-login');
        if (loginBtn && typeof webauthnSupported === 'function' && webauthnSupported()) {
            loginBtn.addEventListener('click', async function () {
                loginBtn.disabled = true;
                try {
                    var d = await webauthnLogin();
                    if (d.redirect) window.location.href = d.redirect;
                } catch (e) {
                    showAuthError(e, 'Passkey sign-in failed.');
                } finally {
                    loginBtn.disabled = false;
                }
            });
        }

        var signupBtn = document.getElementById('btn-passkey-signup');
        if (signupBtn && typeof webauthnSupported === 'function' && webauthnSupported()) {
            signupBtn.addEventListener('click', async function () {
                signupBtn.disabled = true;
                try {
                    var done = await webauthnSignup();
                    if (done.redirect) window.location.href = done.redirect;
                } catch (e) {
                    showAuthError(e, 'Could not create account with passkey.');
                } finally {
                    signupBtn.disabled = false;
                }
            });
        }

        var setupAdminBtn = document.getElementById('btn-passkey-setup-admin');
        if (setupAdminBtn && typeof webauthnSetupAdmin === 'function') {
            setupAdminBtn.addEventListener('click', async function () {
                setupAdminBtn.disabled = true;
                try {
                    var done = await webauthnSetupAdmin();
                    if (done.redirect) window.location.href = done.redirect;
                } catch (e) {
                    showAuthError(e, 'Could not create admin passkey.');
                } finally {
                    setupAdminBtn.disabled = false;
                }
            });
        }

        document.querySelectorAll('[data-step-up-passkey]').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                btn.disabled = true;
                try {
                    await webauthnStepUp();
                    window.location.reload();
                } catch (e) {
                    showAuthError(e, 'Confirmation failed.');
                } finally {
                    btn.disabled = false;
                }
            });
        });

        var regBtn = document.getElementById('btn-passkey-register');
        if (regBtn && typeof webauthnRegister === 'function') {
            regBtn.addEventListener('click', async function () {
                regBtn.disabled = true;
                try {
                    await webauthnRegister();
                    window.location.reload();
                } catch (e) {
                    showAuthError(e, 'Could not add passkey.');
                } finally {
                    regBtn.disabled = false;
                }
            });
        }

        document.querySelectorAll('[data-passkey-remove]').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                var id = btn.getAttribute('data-passkey-remove');
                var msg = btn.getAttribute('data-confirm') || 'Remove this passkey?';
                if (!id || !confirm(msg)) return;
                btn.disabled = true;
                try {
                    await authApi('webauthn_delete', { id: id });
                    window.location.reload();
                } catch (e) {
                    showAuthError(e, 'Could not remove passkey.');
                } finally {
                    btn.disabled = false;
                }
            });
        });
    });
})();
