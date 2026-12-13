import Swal from 'sweetalert2';

/*
 * SweetAlert2 for every alert() and confirm() in the project.
 * Reads the text from data-confirm="..." or from confirm('...') in onclick/onsubmit.
 * Bundled with the app, so it works on every page that loads Vite.
 */
(function () {
    if (window.__internDialogs) { return; }   // never attach twice
    window.__internDialogs = true;

    const base = { confirmButtonColor: '#2563eb', cancelButtonColor: '#6b7280' };

    function showAlert(message) {
        Swal.fire({ ...base, text: String(message ?? ''), confirmButtonText: 'OK' });
    }

    // 1) Every alert('...') anywhere in the project.
    window.alert = function (message) {
        Swal.fire({ ...base, text: String(message ?? ''), confirmButtonText: 'OK' });
    };

    function ask(message) {
        return Swal.fire({
            ...base,
            text: message,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Yes',
            cancelButtonText: 'Cancel'
        }).then(function (r) { return r.isConfirmed; });
    }

    // Reads the message from data-confirm="..." or from confirm('...') in onclick/onsubmit
    function getMessage(el, attr) {
        if (el.dataset && el.dataset.confirm) { return el.dataset.confirm; }
        const code = el.getAttribute(attr) || '';
        const m = code.match(/confirm\(\s*(['"`])([\s\S]*?)\1\s*\)/);
        return m ? m[2] : null;
    }

    // 2) Confirm on clicks (buttons, links) - works for elements added later too
    document.addEventListener('click', function (e) {
        const el = e.target.closest('[data-confirm], [onclick*="confirm("]');
        if (!el) { return; }
        if (el.tagName === 'FORM') { return; }
        if (el.__confirmed) { el.__confirmed = false; return; }

        const msg = getMessage(el, 'onclick');
        if (!msg) { return; }

        e.preventDefault();
        e.stopPropagation(); // stops the native confirm() from running

        ask(msg).then(function (ok) {
            if (!ok) { return; }
            const saved = el.getAttribute('onclick');
            el.removeAttribute('onclick');
            el.__confirmed = true;
            el.click();
            if (saved !== null) { el.setAttribute('onclick', saved); }
        });
    }, true);

    // 3) Confirm on form submits
    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!form.matches || !form.matches('form[data-confirm], form[onsubmit*="confirm("]')) { return; }
        if (form.__confirmed) { form.__confirmed = false; return; }

        const msg = getMessage(form, 'onsubmit');
        if (!msg) { return; }

        e.preventDefault();
        e.stopPropagation();

        const submitter = e.submitter || null;
        ask(msg).then(function (ok) {
            if (!ok) { return; }
            const saved = form.getAttribute('onsubmit');
            form.removeAttribute('onsubmit');
            form.__confirmed = true;
            if (form.requestSubmit) { form.requestSubmit(submitter); } else { form.submit(); }
            if (saved !== null) { form.setAttribute('onsubmit', saved); }
        });
    }, true);
})();
