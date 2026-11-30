{{-- Menandai elemen yang sedang di-scroll sesaat; resources/css/filament/shared/shell.css hanya menampilkan scrollbar selama itu. --}}
<script data-navigate-once>
    if (! window.appScrollbarAutohide) {
        window.appScrollbarAutohide = true;

        const hideTimers = new WeakMap();

        document.addEventListener('scroll', (event) => {
            const element = event.target === document ? document.documentElement : event.target;

            if (! (element instanceof Element)) {
                return;
            }

            element.classList.add('app-is-scrolling');
            clearTimeout(hideTimers.get(element));
            hideTimers.set(element, setTimeout(() => element.classList.remove('app-is-scrolling'), 900));
        }, { capture: true, passive: true });
    }
</script>
