<div id="pwa-install" hidden style="position:fixed;left:16px;right:16px;bottom:16px;z-index:2147483000;max-width:420px;margin:0 auto;padding:12px 16px;display:none;align-items:center;gap:12px;background:#1b1b18;color:#fff;border-radius:12px;box-shadow:0 8px 24px rgba(0,0,0,.3);font:14px/1.4 system-ui,sans-serif;">
    <span id="pwa-install-text" style="flex:1;">Install InternTrack on your phone.</span>
    <button id="pwa-install-yes" type="button" style="border:0;border-radius:8px;padding:8px 16px;background:#fff;color:#1b1b18;font:inherit;font-weight:600;cursor:pointer;">Install</button>
    <button id="pwa-install-no" type="button" aria-label="Close" style="border:0;background:none;color:#fff;font:20px/1 system-ui;padding:4px;cursor:pointer;">&times;</button>
</div>
<style>@media print { #pwa-install { display: none !important; } }</style>
<script>
(function () {
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('/sw.js').catch(function () {});
    }

    var box = document.getElementById('pwa-install');
    var yes = document.getElementById('pwa-install-yes');
    var installed = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    var prompt = null;

    function dismissed() {
        try { return localStorage.getItem('pwa-dismissed') === '1'; } catch (e) { return false; }
    }
    function show() { box.hidden = false; box.style.display = 'flex'; }
    function hide() { box.hidden = true; box.style.display = 'none'; }

    document.getElementById('pwa-install-no').addEventListener('click', function () {
        hide();
        try { localStorage.setItem('pwa-dismissed', '1'); } catch (e) {}
    });

    if (installed || dismissed()) { return; }

    // Android and desktop Chrome / Edge
    window.addEventListener('beforeinstallprompt', function (event) {
        event.preventDefault();
        prompt = event;
        show();
    });

    yes.addEventListener('click', function () {
        if (!prompt) { return; }
        prompt.prompt();
        prompt = null;
        hide();
    });

    window.addEventListener('appinstalled', hide);

    // iPhone and iPad have no install prompt, so show the steps.
    if (/iphone|ipad|ipod/i.test(navigator.userAgent)) {
        document.getElementById('pwa-install-text').textContent = 'To install InternTrack: tap Share, then "Add to Home Screen".';
        yes.style.display = 'none';
        show();
    }
})();
</script>
