// Landing Page Alpine.js Component
document.addEventListener("alpine:init", () => {
    Alpine.data("landingPage", () => ({
        // State
        mobileMenuOpen: false,
        scrolled: false,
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
        handleScroll() {
            this.scrolled = window.scrollY > 50;
        },

        // Close mobile menu
        closeMobileMenu() {
            this.mobileMenuOpen = false;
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
