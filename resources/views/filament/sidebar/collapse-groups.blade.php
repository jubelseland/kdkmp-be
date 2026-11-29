{{--
    Menu samping panel: grup terlipat secara bawaan, grup halaman yang sedang dibuka selalu terbuka.
    Dipakai bawaan Filament `->collapsed()` tidak cukup, karena hanya berlaku pada kunjungan pertama
    dan tidak membuka grup aktif. Grup yang terbuka otomatis dilipat lagi saat ditinggalkan,
    sedangkan grup yang dibuka sendiri oleh pengguna tetap diingat.
--}}
<script>
    (() => {
        const nav = document.currentScript?.closest('nav')

        if (! nav) {
            return
        }

        const collapsedKey = 'filament:sidebar:collapsed_groups'
        const seenKey = 'kdmp:sidebar:seen_groups'
        const autoOpenedKey = 'kdmp:sidebar:auto_opened_groups'

        const read = (key) => {
            try {
                const value = JSON.parse(localStorage.getItem(key))

                return Array.isArray(value) ? value : []
            } catch {
                return []
            }
        }

        // Saat pindah halaman (SPA) store Alpine sudah ada; saat muat pertama belum.
        const store = window.Alpine?.store('sidebar')
        const collapsed = new Set(store ? (store.collapsedGroups ?? []) : read(collapsedKey))
        const seen = new Set(read(seenKey))
        const autoOpened = new Set(read(autoOpenedKey))

        nav.querySelectorAll('.fi-sidebar-group.fi-collapsible').forEach((group) => {
            const label = group.dataset.groupLabel

            if (! label) {
                return
            }

            if (group.classList.contains('fi-active')) {
                if (collapsed.has(label) || ! seen.has(label)) {
                    autoOpened.add(label)
                }

                collapsed.delete(label)
            } else if (autoOpened.delete(label) || ! seen.has(label)) {
                collapsed.add(label)
            }

            seen.add(label)

            if (store) {
                return
            }

            // Terapkan sebelum Alpine berjalan agar menu tidak berkedip.
            const isCollapsed = collapsed.has(label)
            const items = group.querySelector('.fi-sidebar-group-items')

            group.classList.toggle('fi-collapsed', isCollapsed)

            if (items) {
                items.style.display = isCollapsed ? 'none' : ''
            }
        })

        if (store) {
            store.collapsedGroups = [...collapsed]
        } else {
            localStorage.setItem(collapsedKey, JSON.stringify([...collapsed]))
        }

        localStorage.setItem(seenKey, JSON.stringify([...seen]))
        localStorage.setItem(autoOpenedKey, JSON.stringify([...autoOpened]))
    })()
</script>
