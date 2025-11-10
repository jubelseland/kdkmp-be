// Landing Page Alpine.js Component
document.addEventListener("alpine:init", () => {
    Alpine.data("landingPage", () => ({
        // State (default false = light mode)
        darkMode: localStorage.getItem("darkMode") === "true",
        mobileMenuOpen: false,
        scrolled: false,
        bannerHeight: 0,
        navbarHeight: 0,

        // Initialize
        init() {
            // Initialize localStorage if not set (default to light mode)
            if (localStorage.getItem("darkMode") === null) {
                localStorage.setItem("darkMode", "false");
            }

            // Set initial dark mode state
            if (this.darkMode) {
                document.documentElement.classList.add("dark");
            } else {
                document.documentElement.classList.remove("dark");
            }

            // Watch dark mode changes
            this.$watch("darkMode", (val) => {
                localStorage.setItem("darkMode", val ? "true" : "false");
                if (val) {
                    document.documentElement.classList.add("dark");
                } else {
                    document.documentElement.classList.remove("dark");
                }
            });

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
