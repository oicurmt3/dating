(function () {
  function b64uToBuf(b64u) {
    const pad = '='.repeat((4 - (b64u.length % 4)) % 4);
    const b64 = (b64u + pad).replace(/-/g, '+').replace(/_/g, '/');
    const bin = atob(b64);
    const out = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
    return out.buffer;
  }

  function bufToB64u(buf) {
    const bytes = new Uint8Array(buf);
    let s = '';
    for (let i = 0; i < bytes.length; i++) s += String.fromCharCode(bytes[i]);
    return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
  }

  function revivePublicKeyOptions(pk) {
    const o = JSON.parse(JSON.stringify(pk));
    o.challenge = b64uToBuf(o.challenge);
    if (o.user && o.user.id) o.user.id = b64uToBuf(o.user.id);
    if (Array.isArray(o.excludeCredentials)) {
      o.excludeCredentials = o.excludeCredentials.map((c) => ({
        ...c,
        id: b64uToBuf(c.id),
      }));
    }
    if (Array.isArray(o.allowCredentials)) {
      o.allowCredentials = o.allowCredentials.map((c) => ({
        ...c,
        id: b64uToBuf(c.id),
      }));
    }
    return o;
  }

  function serializeCredential(cred) {
    const out = {
      id: cred.id,
      rawId: bufToB64u(cred.rawId),
      type: cred.type,
      response: {},
    };
    const r = cred.response;
    if (r.clientDataJSON) out.response.clientDataJSON = bufToB64u(r.clientDataJSON);
    if (r.attestationObject) out.response.attestationObject = bufToB64u(r.attestationObject);
    if (r.authenticatorData) out.response.authenticatorData = bufToB64u(r.authenticatorData);
    if (r.signature) out.response.signature = bufToB64u(r.signature);
    if (r.userHandle) out.response.userHandle = bufToB64u(r.userHandle);
    if (typeof r.getTransports === 'function') {
      try {
        out.transports = r.getTransports();
      } catch (e) { /* ignore */ }
    }
    return out;
  }

  window.webauthnSupported = function () {
    return !!(window.PublicKeyCredential && navigator.credentials && navigator.credentials.create);
  };

  window.webauthnRegister = async function () {
    const opt = await api('webauthn_register_options', {});
    const cred = await navigator.credentials.create({
      publicKey: revivePublicKeyOptions(opt.publicKey),
    });
    if (!cred) throw new Error('Passkey creation cancelled');
    return api('webauthn_register', { credential: serializeCredential(cred) });
  };

  window.webauthnLogin = async function () {
    const opt = await api('webauthn_login_options', {});
    const cred = await navigator.credentials.get({
      publicKey: revivePublicKeyOptions(opt.publicKey),
    });
    if (!cred) throw new Error('Passkey login cancelled');
    return api('webauthn_login', { credential: serializeCredential(cred) });
  };

  window.webauthnSetupAdmin = async function () {
    const opt = await api('webauthn_setup_options', {});
    const cred = await navigator.credentials.create({
      publicKey: revivePublicKeyOptions(opt.publicKey),
    });
    if (!cred) throw new Error('Passkey creation cancelled');
    return api('webauthn_setup', { credential: serializeCredential(cred) });
  };

  window.webauthnSignup = async function () {
    const opt = await api('webauthn_signup_options', {});
    const cred = await navigator.credentials.create({
      publicKey: revivePublicKeyOptions(opt.publicKey),
    });
    if (!cred) throw new Error('Passkey creation cancelled');
    return api('webauthn_signup', { credential: serializeCredential(cred) });
  };

  window.webauthnStepUp = async function () {
    const opt = await api('webauthn_step_up_options', {});
    const cred = await navigator.credentials.get({
      publicKey: revivePublicKeyOptions(opt.publicKey),
    });
    if (!cred) throw new Error('Cancelled');
    return api('webauthn_step_up', { credential: serializeCredential(cred) });
  };
})();
