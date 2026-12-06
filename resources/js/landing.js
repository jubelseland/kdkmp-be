// Landing Page Alpine.js Component
document.addEventListener("alpine:init", () => {
    Alpine.data("landingPage", () => ({
        // State
        mobileMenuOpen: false,
        scrolled: false,
        heroScrolled: false,
        bannerHeight: 0,
        navbarHeight: 0,

        // Initialize
        init() {
            // Force light mode (dark mode disabled)
            document.documentElement.classList.remove("dark");
            localStorage.setItem("darkMode", "false");

            // Watch mobile menu state
            this.$watch("mobileMenuOpen", (val) => {
                if (val) {
                    document.body.style.overflow = "hidden";
                } else {
                    document.body.style.overflow = "";
                }
            });

            // Setup event listeners
            this.setupHeightTracking();
            this.setupScrollTracking();

            // Initial calculations
            this.updateHeights();
            this.handleScroll();
        },

        // Setup height tracking for banner and navbar
        setupHeightTracking() {
            // Update heights on resize
            window.addEventListener("resize", () => this.updateHeights());

            // Update heights on load
            if (document.readyState === "loading") {
                document.addEventListener("DOMContentLoaded", () =>
                    this.updateHeights()
                );
            } else {
                this.updateHeights();
            }

            // Watch for banner visibility changes (when dismissed)
            const banner = document.getElementById("top-banner");
            if (banner) {
                const observer = new MutationObserver(() => {
                    this.updateHeights();
                });
                observer.observe(banner, {
                    attributes: true,
                    attributeFilter: ["style", "class"],
                });
            }
        },

        // Setup scroll tracking
        setupScrollTracking() {
            let ticking = false;

            window.addEventListener("scroll", () => {
                if (!ticking) {
                    window.requestAnimationFrame(() => {
                        this.handleScroll();
                        ticking = false;
                    });
                    ticking = true;
                }
            });
        },

        // Update heights of banner and navbar
        updateHeights() {
            const banner = document.getElementById("top-banner");
            const header = document.querySelector("header");

            this.bannerHeight = banner ? banner.offsetHeight : 0;
            this.navbarHeight = header ? header.offsetHeight : 0;

            // Set CSS variables for use in styles
            document.documentElement.style.setProperty(
                "--banner-height",
                `${this.bannerHeight}px`
            );
            document.documentElement.style.setProperty(
                "--navbar-height",
                `${this.navbarHeight}px`
            );
        },

        // Handle scroll event
        // Header tetap transparan selama masih di atas hero, lalu berubah setelah hero lewat.
        // heroScrolled: masih di dalam hero tapi sudah digulir, navbar butuh latar gelap agar teks hero tidak menabrak menu.
        handleScroll() {
            const hero = document.querySelector("[data-nav-hero]");
            this.scrolled = hero
                ? hero.getBoundingClientRect().bottom <= this.navbarHeight
                : window.scrollY > 50;
            this.heroScrolled = !this.scrolled && window.scrollY > 50;
        },

        // Close mobile menu
        closeMobileMenu() {
            this.mobileMenuOpen = false;
        },
    }));

    // Alur pendaftaran: panggung menempel, progres di-scrub mengikuti gulir.
    // Posisi dihitung dari satu angka progres (0..1) yang diredam supaya terasa halus.
    Alpine.data("registrationStickySteps", (total = 4) => ({
        active: 0,
        total,
        reducedMotion: false,
        cards: [],
        current: 0,
        target: 0,
        frame: null,

        init() {
            this.reducedMotion = window.matchMedia(
                "(prefers-reduced-motion: reduce)"
            ).matches;

            this.$nextTick(() => {
                this.cards = Array.from(
                    this.$refs.track?.querySelectorAll("[data-step-card]") || []
                );
                this.readTarget();
                this.current = this.target;
                this.paint();
            });

            const onScroll = () => {
                this.readTarget();
                this.start();
            };
            window.addEventListener("scroll", onScroll, { passive: true });
            window.addEventListener("resize", onScroll, { passive: true });
        },

        stageTop() {
            const stage = this.$refs.stage;
            return stage ? parseFloat(getComputedStyle(stage).top) || 0 : 0;
        },

        readTarget() {
            const track = this.$refs.track;
            if (!track || track.offsetParent === null) {
                return;
            }

            const rect = track.getBoundingClientRect();
            const stageHeight = this.$refs.stage.offsetHeight;
            const distance = rect.height - stageHeight;
            const scrolled = this.stageTop() - rect.top;

            this.target = Math.min(1, Math.max(0, scrolled / distance));
        },

        start() {
            if (this.frame !== null) {
                return;
            }
            this.frame = requestAnimationFrame(() => this.tick());
        },

        tick() {
            this.frame = null;
            const delta = this.target - this.current;

            this.current = this.reducedMotion || Math.abs(delta) < 0.0004
                ? this.target
                : this.current + delta * 0.14;

            this.paint();

            if (this.current !== this.target) {
                this.start();
            }
        },

        paint() {
            if (!this.cards.length) {
                return;
            }

            const n = this.total;
            // Posisi di ruang langkah: langkah i berpusat di i + 0.5.
            const pos = this.current * n;
            const index = Math.min(n - 1, Math.floor(pos));

            if (index !== this.active) {
                this.active = index;
            }

            // Rel progres mengisi dari pusat langkah pertama ke pusat langkah terakhir.
            const rail = Math.min(1, Math.max(0, (pos - 0.5) / (n - 1)));
            this.$el.style.setProperty("--steps-p", rail.toFixed(4));

            this.cards.forEach((card, i) => {
                // Kartu pertama sudah terlihat penuh sebelum gulir dimulai,
                // kartu terakhir bertahan sampai panggung dilepas.
                let d = pos - (i + 0.5);
                if (i === 0 && d < 0) d = 0;
                if (i === n - 1 && d > 0) d = 0;

                const abs = Math.abs(d);

                if (this.reducedMotion) {
                    card.style.opacity = i === index ? "1" : "0";
                    card.style.transform = "none";
                    card.style.filter = "none";
                    card.style.pointerEvents = i === index ? "auto" : "none";
                    return;
                }

                const opacity = Math.min(1, Math.max(0, 1.6 - abs * 2.6));
                const y = d * -56;
                const scale = 1 - Math.min(abs, 1) * 0.05;
                const blur = Math.min(abs, 1) * 6;

                card.style.opacity = opacity.toFixed(3);
                card.style.transform = `translate3d(0, ${y.toFixed(1)}px, 0) scale(${scale.toFixed(3)})`;
                card.style.filter = blur > 0.2 ? `blur(${blur.toFixed(1)}px)` : "none";
                card.style.pointerEvents = i === index ? "auto" : "none";
            });
        },

        scrollToStep(index) {
            const track = this.$refs.track;
            if (!track) {
                return;
            }

            const stageHeight = this.$refs.stage.offsetHeight;
            const distance = track.offsetHeight - stageHeight;
            const trackTop = track.getBoundingClientRect().top + window.pageYOffset;
            // Tujuan: pusat langkah ke-index.
            const progress = (index + 0.5) / this.total;
            const top = trackTop - this.stageTop() + progress * distance;

            window.scrollTo({
                top,
                behavior: this.reducedMotion ? "auto" : "smooth",
            });
        },
    }));
});

// Smooth scroll for anchor links
document.addEventListener("DOMContentLoaded", () => {
    document.querySelectorAll('a[href^="#"]').forEach((anchor) => {
        anchor.addEventListener("click", function (e) {
            const href = this.getAttribute("href");

            // Skip if it's just "#"
            if (href === "#") return;

            const target = document.querySelector(href);
            if (target) {
                e.preventDefault();
                const headerOffset = 100;
                const elementPosition = target.getBoundingClientRect().top;
                const offsetPosition =
                    elementPosition + window.pageYOffset - headerOffset;

                window.scrollTo({
                    top: offsetPosition,
                    behavior: "smooth",
                });
            }
        });
    });
});

// Animasi muncul untuk elemen [data-aos]. Hanya elemen di bawah layar yang disembunyikan,
// sehingga konten awal langsung terlihat dan tetap tampil bila JavaScript gagal dimuat.
document.addEventListener("DOMContentLoaded", () => {
    if (
        !("IntersectionObserver" in window) ||
        window.matchMedia("(prefers-reduced-motion: reduce)").matches
    ) {
        return;
    }

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add("is-revealed");
                observer.unobserve(entry.target);
            }
        });
    });

    document.querySelectorAll("[data-aos]").forEach((element) => {
        if (element.getBoundingClientRect().top > window.innerHeight) {
            element.classList.add("reveal");
            observer.observe(element);
        }
    });
});

// Hitung naik untuk angka statistik. Teks akhir sudah ada di HTML (dan di sr-only),
// jadi tanpa JavaScript atau dengan reduced motion angka tetap benar.
document.addEventListener("DOMContentLoaded", () => {
    const counters = Array.from(document.querySelectorAll("[data-countup]"));

    if (
        !counters.length ||
        !("IntersectionObserver" in window) ||
        window.matchMedia("(prefers-reduced-motion: reduce)").matches
    ) {
        return;
    }

    const format = new Intl.NumberFormat("id-ID");
    const duration = 1800;
    const stagger = 140;
    const easeOutExpo = (t) => (t === 1 ? 1 : 1 - Math.pow(2, -10 * t));

    const run = (el, index) => {
        const end = Number(el.dataset.countup);
        if (!Number.isFinite(end) || end <= 0) {
            return;
        }

        const delay = index * stagger;
        const startAt = performance.now() + delay;

        const step = (now) => {
            const t = Math.min(1, Math.max(0, (now - startAt) / duration));
            el.textContent = format.format(Math.round(end * easeOutExpo(t)));
            if (t < 1) {
                requestAnimationFrame(step);
            }
        };

        requestAnimationFrame(step);
    };

    counters.forEach((el) => {
        if (Number(el.dataset.countup) > 0) {
            el.textContent = "0";
        }
    });

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) {
                    return;
                }
                observer.unobserve(entry.target);
                run(entry.target, counters.indexOf(entry.target));
            });
        },
        { threshold: 0.6 }
    );

    counters.forEach((el) => observer.observe(el));
});

// Animasi masuk dan keluar untuk elemen [data-reveal]. Masuk: naik dan muncul.
// Keluar lewat atas: naik sedikit sambil memudar. Keluar lewat bawah: kembali
// ke posisi awal supaya animasi masuk terulang saat gulir balik.
document.addEventListener("DOMContentLoaded", () => {
    const root = document.documentElement;
    const items = Array.from(document.querySelectorAll("[data-reveal]"));

    if (!root.classList.contains("js-reveal") || !items.length || !("IntersectionObserver" in window)) {
        root.classList.remove("js-reveal");
        window.__revealReady = true;
        return;
    }

    items.forEach((el) => {
        const delay = Number(el.dataset.revealDelay);
        if (delay > 0) {
            el.style.setProperty("--reveal-delay", `${delay}ms`);
        }
    });

    const minRatio = 0.12;

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                const el = entry.target;
                // Elemen yang lebih tinggi dari layar tidak pernah mencapai rasio minimum,
                // jadi tinggi bagian yang terlihat juga dihitung.
                const visible =
                    entry.isIntersecting &&
                    (entry.intersectionRatio >= minRatio ||
                        entry.intersectionRect.height >= window.innerHeight * 0.4);

                if (visible) {
                    el.classList.remove("is-out");
                    el.classList.add("is-in");
                    return;
                }

                const leftThroughTop =
                    entry.boundingClientRect.top < (entry.rootBounds ? entry.rootBounds.top : 0);

                el.classList.remove("is-in");
                el.classList.toggle("is-out", leftThroughTop);
            });
        },
        { threshold: [0, 0.12, 0.4, 1], rootMargin: "0px 0px -6% 0px" }
    );

    items.forEach((el) => observer.observe(el));
    window.__revealReady = true;
});
