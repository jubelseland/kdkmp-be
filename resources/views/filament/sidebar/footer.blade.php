@php
    $collapseLabel = __('filament-panels::layout.actions.sidebar.collapse.label');
    $expandLabel = __('filament-panels::layout.actions.sidebar.expand.label');
@endphp

{{--
    Footer menu samping: tombol lipat/buka (pengganti panah di bar atas) dan pencarian menu yang
    menyaring navigasi di tempat. Item di grup terlipat ikut ditampilkan saat mencari
    (lihat .app-sidebar-searching di resources/css/filament/shared/shell.css).
--}}
<div
    x-data="{
        isSearching: false,
        query: '',
        hasResults: true,

        openSearch() {
            this.isSearching = true
            this.$nextTick(() => this.$refs.searchInput.focus())
        },

        closeSearch() {
            this.query = ''
            this.isSearching = false
            this.filterNavigation()
        },

        navigation() {
            return this.$root.closest('.fi-sidebar')?.querySelector('.fi-sidebar-nav')
        },

        filterNavigation() {
            const navigation = this.navigation()

            if (! navigation) {
                return
            }

            const term = this.query.trim().toLowerCase()
            const textOf = (element) => element?.textContent.trim().toLowerCase() ?? ''
            let visibleGroups = 0

            navigation.classList.toggle('app-sidebar-searching', term !== '')

            navigation.querySelectorAll('.fi-sidebar-group').forEach((group) => {
                const isGroupMatch = term !== '' && textOf(group.querySelector('.fi-sidebar-group-label')).includes(term)
                let hasVisibleItem = false

                group.querySelectorAll('.fi-sidebar-item').forEach((item) => {
                    const isMatch = term === '' || isGroupMatch || `${textOf(item.querySelector('.fi-sidebar-item-label'))} ${(item.dataset.keywords ?? '').toLowerCase()}`.includes(term)

                    item.classList.toggle('app-search-hidden', ! isMatch)

                    if (! isMatch) {
                        return
                    }

                    hasVisibleItem = true

                    // Keep the parents of a matching child item visible.
                    let parent = item.parentElement?.closest('.fi-sidebar-item')

                    while (parent) {
                        parent.classList.remove('app-search-hidden')
                        parent = parent.parentElement?.closest('.fi-sidebar-item')
                    }
                })

                group.classList.toggle('app-search-hidden', ! hasVisibleItem)

                if (hasVisibleItem) {
                    visibleGroups++
                }
            })

            this.hasResults = term === '' || visibleGroups > 0
        },

        openFirstResult() {
            if (this.query.trim() === '') {
                return
            }

            this.navigation()
                ?.querySelector('.fi-sidebar-item:not(.app-search-hidden) a.fi-sidebar-item-btn')
                ?.click()
        },
    }"
    x-effect="if (! $store.sidebar.isOpen && isSearching) closeSearch()"
    class="app-sidebar-footer"
>
    <p
        x-cloak
        x-show="isSearching && ! hasResults"
        class="app-sidebar-search-empty"
    >
        Menu tidak ditemukan
    </p>

    <div x-show="! isSearching" class="app-sidebar-footer-actions">
        <button
            type="button"
            x-on:click="$store.sidebar.isOpen ? $store.sidebar.close() : $store.sidebar.open()"
            aria-controls="fi-main-sidebar"
            x-bind:aria-expanded="$store.sidebar.isOpen"
            x-bind:aria-label="$store.sidebar.isOpen ? @js($collapseLabel) : @js($expandLabel)"
            x-tooltip="{
                content: $store.sidebar.isOpen ? @js($collapseLabel) : @js($expandLabel),
                theme: $store.theme,
                placement: 'top-start',
            }"
            class="app-sidebar-footer-btn"
        >
            <svg
                xmlns="http://www.w3.org/2000/svg"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.75"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
                class="app-sidebar-footer-icon"
            >
                <rect x="3.5" y="3.5" width="17" height="17" rx="3" />
                <path d="M9 3.5v17" />
                <path
                    d="m15.5 9.5-2.5 2.5 2.5 2.5"
                    x-bind:class="{ 'app-sidebar-toggle-chevron-collapsed': ! $store.sidebar.isOpen }"
                    class="app-sidebar-toggle-chevron"
                />
            </svg>
        </button>

        <button
            type="button"
            x-cloak
            x-show="$store.sidebar.isOpen"
            x-on:click="openSearch()"
            aria-label="Cari menu"
            x-tooltip="{ content: 'Cari menu', theme: $store.theme, placement: 'top-end' }"
            class="app-sidebar-footer-btn"
        >
            <x-filament::icon
                :icon="\Filament\Support\Icons\Heroicon::OutlinedMagnifyingGlass"
                class="app-sidebar-footer-icon"
            />
        </button>
    </div>

    <div x-cloak x-show="isSearching" class="app-sidebar-search">
        <x-filament::icon
            :icon="\Filament\Support\Icons\Heroicon::OutlinedMagnifyingGlass"
            class="app-sidebar-search-icon"
        />

        <input
            type="search"
            aria-label="Cari menu"
            x-ref="searchInput"
            x-model="query"
            x-on:input="filterNavigation()"
            x-on:keydown.escape.stop.prevent="closeSearch()"
            x-on:keydown.enter.prevent="openFirstResult()"
            placeholder="Cari menu"
            autocomplete="off"
            class="app-sidebar-search-input"
        />

        <button
            type="button"
            x-on:click="closeSearch()"
            aria-label="Tutup pencarian"
            class="app-sidebar-search-close"
        >
            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::XMark" class="app-sidebar-search-icon" />
        </button>
    </div>
</div>
