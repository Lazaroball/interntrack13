{{-- Filters that apply by themselves: add data-autofilter to a GET form and include this once after it. --}}
<script>
(function () {
    document.querySelectorAll('form[data-autofilter]').forEach(function (form) {
        var timer, key = 'autofilter:' + location.pathname;

        function go(delay, typed) {
            clearTimeout(timer);
            timer = setTimeout(function () {
                try { if (typed) sessionStorage.setItem(key, typed); } catch (e) {}
                form.submit();
            }, delay);
        }

        form.addEventListener('change', function (e) {
            if (e.target.name === 'program' && form.elements.block && form.querySelector('[data-reset-block]')) {
                form.elements.block.value = '';
            }
            if (e.target.type === 'text' || e.target.type === 'search') { return; }   // typing is handled below
            go(350);
        });

        form.querySelectorAll('input[type=text], input[type=search]').forEach(function (input) {
            input.addEventListener('input', function () { go(600, input.name); });
        });

        // After the page reloads, put the cursor back in the box the person was typing in.
        try {
            var name = sessionStorage.getItem(key);
            if (name && form.elements[name]) {
                sessionStorage.removeItem(key);
                var el = form.elements[name];
                el.focus();
                el.setSelectionRange(el.value.length, el.value.length);
            }
        } catch (e) {}
    });
})();
</script>
