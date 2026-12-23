<div
    x-data="{
        query: '',
        matched: null,

        init() {
            this.observer = new MutationObserver(() => {
                if (this.applying) {
                    return
                }

                this.$nextTick(() => this.filter(false))
            })
            this.watch()
        },

        watch() {
            const root = this.root()

            if (root) {
                this.observer.observe(root, { childList: true, subtree: true, attributes: true, attributeFilter: ['style'] })
            }
        },

        root() {
            return this.$el.closest('form')?.querySelector('.fi-sc-tabs')
        },

        normalize(value) {
            return (value ?? '').toString().toLowerCase().replace(/\s+/g, ' ').trim()
        },

        filter(expand = true) {
            const root = this.root()

            if (! root) {
                return
            }

            this.applying = true
            this.observer.disconnect()

            const keyword = this.normalize(this.query)
            const sections = Array.from(root.querySelectorAll('.fi-section'))
            const visible = new Map()

            sections.forEach((section) => visible.set(section, true))

            if (keyword !== '') {
                const headingOf = (section) =>
                    this.normalize(section.querySelector(':scope > header .fi-section-header-heading, :scope .fi-section-header-heading')?.textContent)

                sections.forEach((section) => {
                    if (! section.querySelector('.fi-section')) {
                        visible.set(section, this.normalize(section.textContent).includes(keyword))
                    }
                })

                sections
                    .slice()
                    .reverse()
                    .forEach((section) => {
                        const children = Array.from(section.querySelectorAll('.fi-section'))

                        if (children.length === 0) {
                            return
                        }

                        if (headingOf(section).includes(keyword)) {
                            children.forEach((child) => visible.set(child, true))
                            visible.set(section, true)

                            return
                        }

                        visible.set(section, children.some((child) => visible.get(child)))
                    })
            }

            sections.forEach((section) => {
                const show = visible.get(section)

                const wrapper = section.closest('.fi-grid-col') ?? section

                wrapper.style.display = show ? '' : 'none'

                if (show && keyword !== '' && expand && window.Alpine) {
                    const data = window.Alpine.$data(section)

                    if (data && 'isCollapsed' in data) {
                        data.isCollapsed = false
                    }
                }
            })

            this.matched = keyword === ''
                ? null
                : sections.filter((section) => ! section.querySelector('.fi-section') && visible.get(section)).length

            this.watch()
            this.applying = false
        },

        destroy() {
            this.observer?.disconnect()
        },
    }"
    wire:ignore
    class="w-full"
>
    <div class="fi-input-wrp" style="display: flex; align-items: center; gap: .5rem;">
        <input
            type="search"
            x-model="query"
            x-on:input.debounce.200ms="filter()"
            x-on:keydown.enter.prevent
            placeholder="Cari modul atau izin (mis. anggota, pinjaman, kasir)…"
            autocomplete="off"
            class="fi-input"
            style="width: 100%; padding: .5rem .75rem;"
        />
    </div>

    <p
        x-show="matched !== null"
        x-cloak
        class="mt-2 text-sm text-gray-500"
        x-text="matched === 0 ? 'Tidak ada modul yang cocok.' : matched + ' modul cocok.'"
    ></p>
</div>
