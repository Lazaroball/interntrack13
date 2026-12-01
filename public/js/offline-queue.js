/*!
 * InternTrack - offline upload queue (student Requirements + Activities)
 *
 * What it does
 *  1. Sends the student's upload with fetch() instead of a normal form post.
 *  2. If the network fails, the file is saved on the phone (IndexedDB) and shown as "waiting".
 *  3. When the connection is back (page load, "online" event, every minute, or Retry now)
 *     the saved files are sent. A saved file is deleted only after the server confirms it.
 *
 * Loaded only for logged-in students (see resources/views/pwa/head.blade.php).
 */
(function () {
    'use strict';

    var CONFIG = {
        MAX_AGE_MS: 48 * 60 * 60 * 1000,     // the server also enforces 48 hours
        TIMEOUT_BASE_MS: 30 * 1000,          // a request is given up after 30 s ...
        TIMEOUT_PER_KB_MS: 50,               // ... plus 50 ms per KB of file (5 MB = about 4.5 min)
        RETRY_EVERY_MS: 60 * 1000,
        FORM_PATHS: [
            '/student/field-study/requirements',
            '/student/internship/requirements',
            '/student/activities'
        ]
    };

    function meta(name) {
        var el = document.querySelector('meta[name="' + name + '"]');
        return el ? el.getAttribute('content') : null;
    }

    var userId = meta('it-user');

    if (!userId || !window.indexedDB || !window.fetch || !window.FormData) {
        return; // not a student page, or an old browser: normal form posts keep working
    }

    // The phone clock can be wrong. Use the server time that came with the page.
    var serverOffset = (function () {
        var t = Date.parse(meta('it-server-time') || '');
        return isNaN(t) ? 0 : t - Date.now();
    })();

    function serverNow() { return Date.now() + serverOffset; }
    function csrf() { return meta('it-csrf') || ''; }

    /* ------------------------------------------------------------------ */
    /* IndexedDB                                                           */
    /* ------------------------------------------------------------------ */

    var dbPromise = null;

    function db() {
        if (!dbPromise) {
            dbPromise = new Promise(function (resolve, reject) {
                var req = indexedDB.open('interntrack-offline', 1);
                req.onupgradeneeded = function () { req.result.createObjectStore('queue', { keyPath: 'id' }); };
                req.onsuccess = function () { resolve(req.result); };
                req.onerror = function () { reject(req.error); };
            });
        }
        return dbPromise;
    }

    function request(mode, fn) {
        return db().then(function (d) {
            return new Promise(function (resolve, reject) {
                var t = d.transaction('queue', mode);
                var req = fn(t.objectStore('queue'));
                t.oncomplete = function () { resolve(req ? req.result : undefined); };
                t.onerror = t.onabort = function () { reject(t.error); };
            });
        });
    }

    function qAll() { return request('readonly', function (s) { return s.getAll(); }); }
    function qPut(item) { return request('readwrite', function (s) { return s.put(item); }); }
    function qDel(id) { return request('readwrite', function (s) { return s['delete'](id); }); }

    /* ------------------------------------------------------------------ */
    /* Small helpers                                                       */
    /* ------------------------------------------------------------------ */

    function newId() {
        if (window.crypto && crypto.randomUUID) { return crypto.randomUUID(); }
        var s = '';
        for (var i = 0; i < 32; i++) { s += Math.floor(Math.random() * 16).toString(16); }
        return s;
    }

    function pathOf(form) {
        var a = form.getAttribute('action') || window.location.href;
        try { return new URL(a, window.location.href).pathname.replace(/\/+$/, ''); }
        catch (e) { return ''; }
    }

    function isOfflineForm(form) {
        if (!(form instanceof HTMLFormElement)) { return false; }
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') { return false; }
        if (CONFIG.FORM_PATHS.indexOf(pathOf(form)) === -1) { return false; }
        var f = form.elements['file'];
        return !!(f && f.type === 'file');
    }

    function fieldValue(form, name) {
        var el = form.elements[name];
        return el && typeof el.value === 'string' ? el.value : '';
    }

    // Identifies one upload slot (requirement or activity + week + day).
    function slotKey(action, id, week, day) {
        return [action, id || '', week || '', day || ''].join('|');
    }

    function slotKeyOfForm(form) {
        return slotKey(
            pathOf(form),
            fieldValue(form, 'requirement_definition_id') || fieldValue(form, 'activity_id'),
            fieldValue(form, 'week_number'),
            fieldValue(form, 'day_of_week')
        );
    }

    function fieldsOf(form) {
        var out = [];
        new FormData(form).forEach(function (value, key) {
            if (typeof value === 'string' && key !== '_token') { out.push([key, value]); }
        });
        return out;
    }

    function labelOf(form) {
        var box = form.closest('.p-5, .p-6');
        var title = box ? box.querySelector('p.font-bold') : null;
        var label = title ? title.textContent.trim() : 'File';
        var week = fieldValue(form, 'week_number');
        var day = fieldValue(form, 'day_of_week');

        if (week) {
            label += ' \u00b7 Week ' + week;
            if (day && day !== 'any') { label += ' \u00b7 ' + day.charAt(0).toUpperCase() + day.slice(1); }
        }
        return label;
    }

    function firstError(errors) {
        if (!errors) { return null; }
        var keys = Object.keys(errors);
        if (!keys.length) { return null; }
        var v = errors[keys[0]];
        return Array.isArray(v) ? v[0] : String(v);
    }

    function anyFileSelected() {
        var inputs = document.querySelectorAll('input[type="file"]');
        for (var i = 0; i < inputs.length; i++) {
            if (inputs[i].files && inputs[i].files.length) { return true; }
        }
        return false;
    }

    /* ------------------------------------------------------------------ */
    /* Network                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * kind: ok | rejected | network | server | auth
     *  ok       the server saved it
     *  rejected the server refused it for a reason the student must see (do not retry)
     *  network  no connection or timed out (retry later)
     *  server   temporary server problem (retry later)
     *  auth     session expired / needs login (retry after login)
     */
    function send(action, formData, size) {
        var ctl = window.AbortController ? new AbortController() : null;
        var timer = ctl
            ? setTimeout(function () { ctl.abort(); }, CONFIG.TIMEOUT_BASE_MS + Math.ceil(size / 1024) * CONFIG.TIMEOUT_PER_KB_MS)
            : null;

        return fetch(action, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            redirect: 'follow',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf()
            },
            signal: ctl ? ctl.signal : undefined
        }).then(function (res) {
            clearTimeout(timer);

            if (res.status === 401 || res.status === 419) { return { kind: 'auth' }; }
            if (res.status === 413) { return { kind: 'rejected', message: 'The file is too large for the server.' }; }
            if (res.status === 502 || res.status === 503 || res.status === 504) { return { kind: 'server' }; }

            var type = res.headers.get('content-type') || '';

            // A redirect to the login or profile page comes back as HTML.
            if (res.redirected || type.indexOf('json') === -1) {
                return res.status >= 500 ? { kind: 'server', fatal: true } : { kind: 'auth' };
            }

            return res.json().then(function (data) {
                if (res.ok && data && data.ok) {
                    return { kind: 'ok', redirect: data.redirect, message: data.message };
                }
                if (res.status >= 500) { return { kind: 'server', fatal: true }; }
                return {
                    kind: 'rejected',
                    message: firstError(data && data.errors) || (data && data.message) || 'The upload was not accepted.'
                };
            }, function () { return { kind: 'server', fatal: true }; });
        }).catch(function () {
            clearTimeout(timer);
            return { kind: 'network' };
        });
    }

    /* ------------------------------------------------------------------ */
    /* State + UI                                                          */
    /* ------------------------------------------------------------------ */

    var items = [];          // saved uploads of the logged-in student
    var notice = '';         // one-time message in the banner
    var authProblem = '';
    var expanded = false;
    var syncing = false;
    var bar = null;

    function node(tag, css, text) {
        var el = document.createElement(tag);
        if (css) { el.style.cssText = css; }
        if (text) { el.textContent = text; }
        return el;
    }

    function button(label, onClick, primary, disabled) {
        var b = node('button',
            'padding:6px 10px;border-radius:8px;font-weight:600;font-size:12px;cursor:pointer;' +
            'border:1px solid ' + (primary ? '#2563eb' : '#cbd5e1') + ';' +
            'background:' + (primary ? '#2563eb' : '#fff') + ';color:' + (primary ? '#fff' : '#334155') + ';' +
            (disabled ? 'opacity:.6;cursor:default;' : ''),
            label);
        b.type = 'button';
        b.disabled = !!disabled;
        b.addEventListener('click', onClick);
        return b;
    }

    function ensureBar() {
        if (bar) { return bar; }
        bar = node('div',
            'position:fixed;left:12px;right:12px;bottom:12px;max-width:28rem;margin-left:auto;z-index:60;' +
            'background:#fff;color:#0f172a;border:1px solid #cbd5e1;border-radius:14px;overflow:hidden;' +
            'box-shadow:0 8px 24px rgba(15,23,42,.18);font:13px/1.4 system-ui,-apple-system,Segoe UI,sans-serif');
        bar.setAttribute('role', 'status');
        document.body.appendChild(bar);
        return bar;
    }

    function render() {
        var waiting = items.filter(function (i) { return i.status !== 'rejected'; }).length;
        var rejected = items.length - waiting;

        if (!items.length && !notice && !authProblem) {
            if (bar) { bar.style.display = 'none'; }
            return;
        }

        var b = ensureBar();
        b.style.display = 'block';
        b.textContent = '';

        var head = node('div', 'padding:10px 12px;display:flex;align-items:center;gap:8px;flex-wrap:wrap');
        var title = waiting > 0
            ? waiting + (waiting === 1 ? ' file is' : ' files are') + ' waiting to upload'
            : (rejected > 0 ? 'Some saved files could not be uploaded' : 'Offline uploads');
        head.appendChild(node('strong', 'flex:1;min-width:10rem', title));

        if (waiting > 0) {
            head.appendChild(button(syncing ? 'Uploading\u2026' : 'Retry now', function () { sync('manual'); }, true, syncing));
        }

        var show = expanded || rejected > 0;

        if (items.length && rejected === 0) {
            head.appendChild(button(show ? 'Hide' : 'Details', function () { expanded = !expanded; render(); }, false));
        }
        b.appendChild(head);

        if (navigator.onLine === false && waiting > 0) {
            b.appendChild(node('p', 'margin:0;padding:0 12px 10px;color:#64748b',
                'You are offline. Saved files upload by themselves when your connection returns.'));
        }

        if (notice) {
            var n = node('p', 'margin:0;padding:0 12px 10px;color:#047857;font-weight:600', notice);
            b.appendChild(n);
            if (/Refresh/.test(notice)) {
                var row = node('div', 'padding:0 12px 10px');
                row.appendChild(button('Refresh page', function () { window.location.reload(); }, true));
                b.appendChild(row);
            }
        }

        if (authProblem) {
            b.appendChild(node('p', 'margin:0;padding:0 12px 6px;color:#b45309;font-weight:600', authProblem));
            var actions = node('div', 'padding:0 12px 10px;display:flex;gap:8px');
            actions.appendChild(button('Reload page', function () { window.location.reload(); }, true));
            actions.appendChild(button('Log in', function () { window.location.href = '/login'; }, false));
            b.appendChild(actions);
        }

        if (show && items.length) {
            var list = node('div', 'border-top:1px solid #e2e8f0;max-height:40vh;overflow:auto');

            items.forEach(function (item) {
                var rowEl = node('div', 'padding:10px 12px;border-bottom:1px solid #f1f5f9');
                rowEl.appendChild(node('div', 'font-weight:600', item.label));
                rowEl.appendChild(node('div', 'color:#64748b;font-size:12px;word-break:break-all',
                    item.fileName + ' \u00b7 saved ' + new Date(item.queuedAt).toLocaleString()));

                if (item.status === 'rejected') {
                    rowEl.appendChild(node('div', 'color:#dc2626;font-size:12px;margin-top:2px', item.message || 'Not accepted.'));
                } else {
                    rowEl.appendChild(node('div', 'color:#2563eb;font-size:12px;margin-top:2px', 'Waiting to upload'));
                }

                var rm = node('div', 'margin-top:6px');
                rm.appendChild(button('Remove', function () {
                    if (!window.confirm('Remove this saved file? It will not be uploaded.')) { return; }
                    qDel(item.id).then(refresh);
                }, false));
                rowEl.appendChild(rm);
                list.appendChild(rowEl);
            });

            b.appendChild(list);
        }
    }

    function putNote(form, text, isError) {
        var p = node('p',
            'margin:6px 0 0;font-size:11px;font-weight:600;color:' + (isError ? '#dc2626' : '#2563eb'),
            text);
        p.className = 'it-note';
        form.parentNode.insertBefore(p, form.nextSibling);
    }

    // Shows "saved on this phone" under the matching upload form.
    function markSlots() {
        Array.prototype.forEach.call(document.querySelectorAll('.it-note'), function (n) { n.remove(); });

        Array.prototype.forEach.call(document.querySelectorAll('form'), function (form) {
            if (!isOfflineForm(form)) { return; }
            var key = slotKeyOfForm(form);
            var match = items.filter(function (i) { return i.slot === key; })[0];

            if (!match) { return; }

            putNote(
                form,
                match.status === 'rejected'
                    ? 'Saved file not accepted: ' + (match.message || '')
                    : 'Saved on this phone (' + match.fileName + '). It uploads when you are back online.',
                match.status === 'rejected'
            );
        });
    }

    function showError(form, text) {
        Array.prototype.forEach.call(form.parentNode.querySelectorAll('.it-err'), function (n) { n.remove(); });
        var p = node('p', 'margin:6px 0 0;font-size:12px;font-weight:600;color:#dc2626', text);
        p.className = 'it-err';
        form.parentNode.insertBefore(p, form.nextSibling);
    }

    async function refresh() {
        try {
            var all = await qAll();
            items = all
                .filter(function (i) { return i.userId === userId; })
                .sort(function (a, b) { return a.queuedAt - b.queuedAt; });
        } catch (e) {
            items = [];
        }
        render();
        markSlots();
    }

    /* ------------------------------------------------------------------ */
    /* Submit (online first, queue when the network fails)                 */
    /* ------------------------------------------------------------------ */

    document.addEventListener('submit', function (e) {
        var form = e.target;

        // Bubble phase on purpose: the form's own onsubmit="confirm(...)" has already run.
        if (e.defaultPrevented || !isOfflineForm(form)) { return; }

        var picker = form.elements['file'];
        var file = picker && picker.files && picker.files[0];

        if (!file) { return; } // let the browser show its own message

        e.preventDefault();
        handleSubmit(form, file);
    });

    async function handleSubmit(form, file) {
        if (form.dataset.itBusy) { return; }
        form.dataset.itBusy = '1';

        var submitBtn = form.querySelector('button[type="submit"]');
        var original = submitBtn ? submitBtn.textContent : '';
        var redirecting = false;

        if (submitBtn) { submitBtn.disabled = true; submitBtn.textContent = 'Uploading\u2026'; }
        Array.prototype.forEach.call(form.parentNode.querySelectorAll('.it-err'), function (n) { n.remove(); });

        try {
            var id = newId();
            var action = pathOf(form);
            var formData = new FormData(form);
            formData.append('client_uuid', id);

            var result = navigator.onLine === false
                ? { kind: 'network' }
                : await send(action, formData, file.size);

            if (result.kind === 'ok') {
                redirecting = true;
                window.location.assign(result.redirect || window.location.href);
                return;
            }

            if (result.kind === 'rejected') {
                showError(form, result.message);
                return;
            }

            if (result.kind === 'server' && result.fatal) {
                showError(form, 'The server had a problem. Please try again in a moment.');
                return;
            }

            // network / temporary server problem / session: save it on the phone
            var slot = slotKeyOfForm(form);
            var older = items.filter(function (i) { return i.slot === slot; });

            for (var k = 0; k < older.length; k++) { await qDel(older[k].id); }

            await qPut({
                id: id,
                userId: userId,
                action: action,
                fields: fieldsOf(form),
                file: file,
                fileName: file.name,
                label: labelOf(form),
                slot: slot,
                queuedAt: serverNow(),
                status: 'waiting',
                message: ''
            });

            if (result.kind === 'auth') {
                authProblem = 'Your session needs attention. Reload the page or log in again, then your saved file will upload.';
            }

            form.reset();
            await refresh();
        } catch (err) {
            showError(form, 'Could not save the file on this phone. Please try again when you are online.');
        } finally {
            delete form.dataset.itBusy;
            if (!redirecting && submitBtn) { submitBtn.disabled = false; submitBtn.textContent = original; }
        }
    }

    /* ------------------------------------------------------------------ */
    /* Sync                                                                */
    /* ------------------------------------------------------------------ */

    async function sync(trigger) {
        if (syncing) { return; }
        syncing = true;
        render();

        var uploaded = 0;

        try {
            var mine = (await qAll()).filter(function (i) { return i.userId === userId; });
            var removed = 0;

            for (var a = 0; a < mine.length; a++) {
                if (serverNow() - mine[a].queuedAt > CONFIG.MAX_AGE_MS) {
                    await qDel(mine[a].id);
                    removed++;
                }
            }

            if (removed) {
                notice = removed + (removed === 1 ? ' saved file was' : ' saved files were') +
                    ' removed because it waited more than 48 hours. Upload it again.';
            }

            authProblem = '';
            mine = (await qAll()).filter(function (i) { return i.userId === userId; })
                .sort(function (x, y) { return x.queuedAt - y.queuedAt; });

            for (var n = 0; n < mine.length; n++) {
                var item = mine[n];

                if (item.status === 'rejected') { continue; }

                var fd = new FormData();
                item.fields.forEach(function (pair) { fd.append(pair[0], pair[1]); });
                fd.append('_token', csrf());
                fd.append('client_uuid', item.id);
                fd.append('offline_queued_at', new Date(item.queuedAt).toISOString());
                fd.append('file', item.file, item.fileName);

                var r = await send(item.action, fd, item.file.size);

                if (r.kind === 'ok') {
                    await qDel(item.id);
                    uploaded++;
                    continue;
                }

                if (r.kind === 'rejected') {
                    item.status = 'rejected';
                    item.message = r.message;
                    await qPut(item);
                    continue;
                }

                if (r.kind === 'auth') {
                    authProblem = 'Your session expired. Reload the page or log in again, then your saved files will upload.';
                }

                break; // network or server trouble: try again later
            }
        } catch (e) {
            // ignore: the next trigger tries again
        } finally {
            syncing = false;
        }

        if (uploaded) {
            if (!anyFileSelected()) {
                window.location.reload();
                return;
            }
            notice = uploaded + (uploaded === 1 ? ' saved file was' : ' saved files were') +
                ' uploaded. Refresh the page to see it.';
        }

        await refresh();
    }

    function waitingCount() {
        return items.filter(function (i) { return i.status !== 'rejected'; }).length;
    }

    function start() {
        refresh().then(function () {
            if (waitingCount() > 0 && navigator.onLine !== false) { sync('load'); }
        });

        window.addEventListener('online', function () { sync('online'); });
        window.addEventListener('offline', render);

        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible' && waitingCount() > 0 && navigator.onLine !== false) {
                sync('visible');
            }
        });

        setInterval(function () {
            if (waitingCount() > 0 && navigator.onLine !== false) { sync('timer'); }
        }, CONFIG.RETRY_EVERY_MS);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
