/*
 * HT Hotspot CE captive portal.
 *
 * Talks to CoovaChilli's JSON interface on the hotspot gateway (JSONP, as the
 * portal page and CoovaChilli are on different ports). Passwords never leave the
 * phone in clear: the CHAP response is computed here from CoovaChilli's challenge.
 * No jQuery or framework: this page is loaded by phones before they are online.
 */
import './portal.scss';
import ChilliMD5 from '../js/chilliMD5';

const STATE = { UNKNOWN: -1, NOT_AUTH: 0, AUTH: 1, AUTH_PENDING: 2, AUTH_SPLASH: 3 };
const STATUS_REFRESH_MS = 10000;
const REQUEST_TIMEOUT_MS = 5000;

const i18n = JSON.parse(document.getElementById('portal-i18n').textContent);
const preview = document.body.dataset.preview === '1';
const chilliRoot = `http://${window.location.hostname}:3990/json/`;

const $ = (id) => document.getElementById(id);
const views = { login: $('view-login'), loading: $('view-loading'), status: $('view-status') };

let challenge = null;
let clientState = STATE.UNKNOWN;
let pending = false;
let refreshTimer = null;
let jsonpCounter = 0;
let statusUser = null; // voucher of the logged-in session (for top-ups)
let triedRemembered = false;   // ask the gateway once per page whether this device is remembered
let rememberAfterLogin = false; // voucher login with "Remember this device" ticked
let deviceLogin = false;        // the current login attempt is the remembered one

/* ---------------------------------------------------------------- helpers */

function t(key, params = {}) {
    let text = i18n[key] || key;
    for (const [name, value] of Object.entries(params)) {
        text = text.split(`{${name}}`).join(value);
    }
    return text;
}

function show(name) {
    for (const [key, el] of Object.entries(views)) {
        el.hidden = key !== name;
    }
}

function message(text, kind = 'info') {
    const box = $('messages');
    box.textContent = '';
    if (!text) return;
    const div = document.createElement('div');
    div.className = `alert alert--${kind}`;
    div.textContent = text;
    box.appendChild(div);
}

/** POST to the portal's own endpoints (same origin as this page) */
async function post(url, params = {}) {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        body: new URLSearchParams({ ...params, _token: i18n.device_token }),
    });
    return response.ok ? response.json() : { success: false };
}

function showForget(visible) {
    const button = $('forget-device');
    if (button) button.hidden = !visible;
}

/* A remembered device logs in by itself: the gateway (which knows the device
   from CoovaChilli, not from anything sent here) answers the challenge. */
async function tryRememberedLogin() {
    triedRemembered = true;
    try {
        const resp = await post(i18n.device_login_url, { challenge });
        if (!resp.success || typeof resp.username !== 'string' || typeof resp.response !== 'string') return;
        show('loading');
        pending = true;
        deviceLogin = true;
        handleReply(await chilli('logon', { username: resp.username, response: resp.response }));
    } catch {
        // Not remembered or not reachable: the normal login form stays
    }
}

function jsonp(url, params = {}) {
    return new Promise((resolve, reject) => {
        const callback = `htPortalCb${Date.now()}${jsonpCounter++}`;
        const query = new URLSearchParams({ ...params, callback });
        const script = document.createElement('script');
        const timer = setTimeout(() => finish(new Error('timeout')), REQUEST_TIMEOUT_MS);

        function finish(error, data) {
            clearTimeout(timer);
            delete window[callback];
            script.remove();
            error ? reject(error) : resolve(data);
        }

        window[callback] = (data) => finish(null, data);
        script.onerror = () => finish(new Error('network'));
        script.src = `${url}${url.includes('?') ? '&' : '?'}${query}`;
        document.head.appendChild(script);
    });
}

const chilli = (command, params) => jsonp(chilliRoot + command, params);

function formatDuration(seconds) {
    seconds = Math.max(0, Math.floor(seconds));
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = seconds % 60;
    if (h > 0) return `${h} h ${String(m).padStart(2, '0')} min`;
    if (m > 0) return `${m} min ${String(s).padStart(2, '0')} s`;
    return `${s} s`;
}

function formatBytes(bytes) {
    bytes = Math.max(0, bytes);
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let i = 0;
    while (bytes >= 1024 && i < units.length - 1) {
        bytes /= 1024;
        i++;
    }
    return `${bytes >= 100 || i === 0 ? Math.round(bytes) : bytes.toFixed(1)} ${units[i]}`;
}

/* "Check what's left": the gateway answers from the voucher's limits and its
   accounting, the same sums the next login uses */
async function checkBalance(event) {
    event.preventDefault();
    const username = $('balance-username').value.trim();
    const password = $('balance-password').value;
    const box = $('balance-result');
    box.hidden = false;
    box.className = 'balance__result';
    if (!username || !password) {
        box.textContent = t('error_both_needed');
        box.classList.add('balance__result--error');
        return;
    }
    box.textContent = '…';
    let resp;
    try {
        const response = await fetch(i18n.balance_url, {
            method: 'POST',
            credentials: 'same-origin',
            body: new URLSearchParams({ username, password, _token: i18n.balance_token }),
        });
        resp = await response.json();
    } catch {
        resp = { ok: false, error: 'error_server' };
    }
    box.replaceChildren();
    if (!resp.ok) {
        box.textContent = t(resp.error || 'error_server');
        box.classList.add('balance__result--error');
        return;
    }
    const add = (tag, text, cls) => {
        const el = document.createElement(tag);
        el.textContent = text;
        if (cls) el.className = cls;
        box.append(el);
        return el;
    };
    add('p', t('balance_for', { voucher: resp.username }), 'balance__title');
    const list = document.createElement('dl');
    list.className = 'balance__list';
    const row = (label, value) => {
        const dt = document.createElement('dt');
        dt.textContent = label;
        const dd = document.createElement('dd');
        dd.textContent = value;
        list.append(dt, dd);
    };
    row(t('balance_time'), resp.time_left === null ? t('balance_unlimited') : formatDuration(resp.time_left));
    row(t('balance_data'), resp.data_left === null ? t('balance_unlimited') : formatBytes(resp.data_left));
    if (resp.expires) row(t('balance_expires'), resp.expires);
    else if (resp.activates_on_login) row(t('balance_expires'), t('balance_starts', { period: resp.activates_on_login }));
    box.append(list);
    let problem = null;
    if (resp.locked) problem = 'balance_locked';
    else if (resp.expired) problem = 'balance_expired';
    else if (resp.used_up) problem = 'balance_used_up';
    if (problem) {
        add('p', t(problem), 'balance__warning');
    } else {
        // Ready to use: one tap fills the login form
        const use = add('button', t('balance_use'), 'btn btn--primary');
        use.type = 'button';
        use.addEventListener('click', () => {
            $('username').value = username;
            $('password').value = password;
            $('balance-box').open = false;
            $('voucher-form').scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }
}

function setMeter(id, remaining, total, text) {
    const meter = $(id);
    meter.hidden = false;
    $(`${id}-value`).textContent = t('left', { amount: text });
    const percent = total > 0 ? Math.max(0, Math.min(100, (remaining / total) * 100)) : 0;
    const bar = meter.querySelector('.meter__bar');
    bar.setAttribute('aria-valuenow', String(Math.round(percent)));
    bar.querySelector('span').style.width = `${percent}%`;
    meter.classList.toggle('meter--low', percent < 15);
}

/** The page the customer originally wanted, unless it was a logout/probe URL */
function userUrl() {
    const raw = new URLSearchParams(window.location.search).get('userurl');
    if (!raw || raw === 'http://logout/' || raw === 'http://1.0.0.0/') return null;
    try {
        const url = new URL(raw);
        return url.protocol === 'http:' || url.protocol === 'https:' ? url.href : null;
    } catch {
        return null;
    }
}

/* ------------------------------------------------------------ chilli flow */

function scheduleRefresh() {
    clearTimeout(refreshTimer);
    refreshTimer = setTimeout(refreshStatus, STATUS_REFRESH_MS);
}

async function refreshStatus() {
    try {
        handleReply(await chilli('status'));
    } catch {
        if (clientState === STATE.UNKNOWN) {
            // First check failed (e.g. page opened from outside the hotspot)
            show('login');
            message(t('error_server'), 'error');
        }
        scheduleRefresh();
    }
}

function handleReply(resp) {
    if (typeof resp.challenge === 'string') {
        challenge = resp.challenge;
    }
    if (typeof resp.message === 'string' && resp.clientState !== STATE.AUTH) {
        // FreeRADIUS: "You are already logged in - access denied" = the group's device limit;
        // "...daily time limit" = today's free trial (or a daily allowance) is used up;
        // "...not allowed to log in at this time" = outside the opening hours (Login-Time)
        let text = resp.message;
        if (/already logged in/i.test(text)) text = t('error_devices');
        else if (/daily time limit/i.test(text)) text = t('error_trial_used');
        else if (/not allowed to log in at this time/i.test(text)) text = t('error_closed');
        message(text, 'error');
    }

    switch (resp.clientState) {
        case STATE.AUTH:
            if (pending) {
                message(t(deviceLogin ? 'remembered' : 'success'), 'success');
                if (deviceLogin) showForget(true);
                if (rememberAfterLogin && i18n.remember) {
                    post(i18n.device_remember_url).then((r) => showForget(r.success === true)).catch(() => {});
                }
            }
            pending = false;
            deviceLogin = false;
            rememberAfterLogin = false;
            renderStatus(resp);
            break;
        case STATE.AUTH_PENDING:
            show('loading');
            break;
        case STATE.NOT_AUTH:
        case STATE.AUTH_SPLASH:
            if (pending) {
                pending = false;
                // A remembered voucher that has run out just shows the login form
                if (typeof resp.message !== 'string' && !deviceLogin) message(t('error_login'), 'error');
                if (deviceLogin) message('');
                deviceLogin = false;
            }
            show('login');
            if (autoLogin) {
                autoLogin = false;
                $('voucher-form').requestSubmit();
            } else if (i18n.remember && !triedRemembered && challenge) {
                tryRememberedLogin();
            }
            break;
        default:
            show('login');
    }
    clientState = resp.clientState;
    scheduleRefresh();
}

function renderStatus(resp) {
    const session = resp.session || {};
    const accounting = resp.accounting || {};

    statusUser = session.userName || null;
    if (session.userName) {
        // Free-access accounts are named after the device (12 hex digits); that
        // means nothing to the customer, so say "Free access" instead
        const user = $('status-user');
        user.hidden = false;
        user.textContent = /^[0-9a-f]{12}$/.test(session.userName)
            ? t('free_access')
            : t('logged_in_as', { username: session.userName });
    }

    let limited = false;
    if (session.sessionTimeout > 0) {
        const remaining = session.sessionTimeout - (accounting.sessionTime || 0);
        setMeter('meter-time', remaining, session.sessionTimeout, formatDuration(remaining));
        limited = true;
    } else {
        $('meter-time').hidden = true;
    }
    if (session.maxTotalOctets > 0) {
        const used = (accounting.inputOctets || 0) + (accounting.outputOctets || 0)
            + ((accounting.inputGigawords || 0) + (accounting.outputGigawords || 0)) * 4294967296;
        const remaining = session.maxTotalOctets - used;
        setMeter('meter-data', remaining, session.maxTotalOctets, formatBytes(remaining));
        limited = true;
    } else {
        $('meter-data').hidden = true;
    }
    $('status-unlimited').hidden = limited;

    showFeedback();

    const url = userUrl();
    const link = $('continue-link');
    link.hidden = !url;
    if (url) link.href = url;

    show('status');
}

/* "How is the Wi-Fi?": once a day per phone, after logging in */
function feedbackKey() {
    return 'ht_feedback_' + new Date().toISOString().slice(0, 10);
}

function showFeedback() {
    const form = $('feedback-form');
    if (!form || !i18n.feedback_url || preview) return;
    let done = false;
    try { done = localStorage.getItem(feedbackKey()) === '1'; } catch { /* private mode */ }
    form.hidden = done || !$('feedback-thanks').hidden;
}

function initFeedback() {
    const form = $('feedback-form');
    if (!form) return;
    let rating = 0;
    const stars = form.querySelectorAll('.feedback__star');
    stars.forEach((star) => star.addEventListener('click', () => {
        rating = Number(star.dataset.rating);
        stars.forEach((s) => {
            const on = Number(s.dataset.rating) <= rating;
            s.classList.toggle('feedback__star--on', on);
            s.setAttribute('aria-checked', String(Number(s.dataset.rating) === rating));
        });
        form.querySelector('.feedback__more').hidden = false;
    }));
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!rating) return;
        let ok = false;
        try {
            const response = await fetch(i18n.feedback_url, {
                method: 'POST',
                credentials: 'same-origin',
                body: new URLSearchParams({ rating: String(rating), comment: form.comment.value, _token: i18n.feedback_token }),
            });
            ok = (await response.json()).ok === true;
        } catch { /* shown below */ }
        if (!ok) {
            message(i18n.feedback_failed, 'error');
            return;
        }
        try { localStorage.setItem(feedbackKey(), '1'); } catch { /* private mode */ }
        form.hidden = true;
        $('feedback-thanks').hidden = false;
    });
}

async function getChallenge() {
    const resp = await chilli('status');
    if (resp.clientState === STATE.AUTH) {
        message(t('already'), 'info');
        handleReply(resp);
        return null;
    }
    if (typeof resp.challenge !== 'string') {
        throw new Error('challenge');
    }
    return resp.challenge;
}

async function voucherLogin(event) {
    event.preventDefault();
    const username = $('username').value.trim();
    const password = $('password').value;
    if (!username || !password) {
        message(t('error_both_needed'), 'error');
        return;
    }
    rememberAfterLogin = Boolean($('remember-device')?.checked);
    await login(async (chal) => ({
        username,
        response: new ChilliMD5().chap('00', password, chal),
    }));
}

async function freeLogin(event) {
    event.preventDefault();
    const terms = $('accept-terms');
    if (terms && !terms.checked) {
        message(t('error_terms'), 'error');
        terms.focus();
        return;
    }
    await login(async (chal) => {
        // The gateway computes the response, so the free-login password never reaches the phone
        const resp = await jsonp(i18n.toslogin_url, { challenge: chal });
        if (!resp || resp.success !== true || typeof resp.username !== 'string' || typeof resp.response !== 'string') {
            throw new Error('free');
        }
        return { username: resp.username, response: resp.response };
    });
}

async function login(credentialsFor) {
    message('');
    show('loading');
    try {
        const chal = await getChallenge();
        if (chal === null) return;
        const creds = await credentialsFor(chal);
        pending = true;
        $('password').value = '';
        handleReply(await chilli('logon', creds));
    } catch (error) {
        pending = false;
        show('login');
        const key = { challenge: 'error_challenge', free: 'error_free' }[error.message] || 'error_server';
        message(t(key), 'error');
    }
}

async function logout() {
    if (!window.confirm(t('confirm_logout'))) return;
    try {
        handleReply(await chilli('logoff'));
        message('');
    } catch {
        message(t('error_logoff'), 'error');
    }
}

/* ------------------------------------------------------------------ setup */

initFeedback();
$('voucher-form').addEventListener('submit', voucherLogin);
$('free-form')?.addEventListener('submit', freeLogin);
$('balance-form')?.addEventListener('submit', checkBalance);
$('logout').addEventListener('click', logout);
// "Buy more time or data": the buy form, with this session's voucher filled in
$('topup-start')?.addEventListener('click', () => {
    clearTimeout(refreshTimer);
    show('login');
    const field = $('topup-username');
    if (field && statusUser && !/^[0-9a-f]{12}$/.test(statusUser)) {
        field.value = statusUser;
        $('topup-details').open = true;
    }
    $('pay-form')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
});

$('forget-device')?.addEventListener('click', async () => {
    try {
        const resp = await post(i18n.device_forget_url);
        if (resp.success) {
            showForget(false);
            message(t('forgotten'), 'info');
        }
    } catch {
        message(t('error_server'), 'error');
    }
});
$('toggle-password').addEventListener('click', (event) => {
    const input = $('password');
    const showing = input.type === 'text';
    input.type = showing ? 'password' : 'text';
    event.currentTarget.textContent = showing ? t('show') : t('hide');
    event.currentTarget.setAttribute('aria-pressed', String(!showing));
});

let autoLogin = false;

/* Printed vouchers carry a QR code: http://<gateway>/grase/uam#u=<user>&p=<pass>.
   The fragment is never sent to a server; fill in the form and drop it from the
   address bar and history. The customer still taps Log in. */
function prefillFromHash() {
    const hash = window.location.hash.slice(1);
    if (!hash) return;
    const params = new URLSearchParams(hash);
    const user = params.get('u');
    const pass = params.get('p');
    if (user === null && pass === null) return;
    if (user !== null) $('username').value = user.slice(0, 64);
    if (pass !== null) $('password').value = pass.slice(0, 64);
    // After buying access the voucher is new and complete: log straight in
    autoLogin = params.get('go') === '1' && user !== null && pass !== null;
    history.replaceState(null, '', window.location.pathname + window.location.search);
}

prefillFromHash();

if (preview) {
    // Settings > Portal preview: show the login screen, never contact the gateway
    show('login');
} else {
    show('loading');
    refreshStatus();
}
