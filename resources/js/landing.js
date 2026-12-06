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
            // Tinggi pill lebih pendek dari header penuh; ambil batas bawah agar padding hero tidak menyusut saat halaman dimuat sambil tergulir.
            this.navbarHeight = header ? Math.max(header.offsetHeight, 88) : 0;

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
        // Navbar menjadi pill setelah digulir. heroScrolled: pill gelap selagi masih di atas hero,
        // scrolled: pill putih setelah tepi bawah hero melewati tengah pill.
        get pill() {
            return this.scrolled || this.heroScrolled;
        },

        handleScroll() {
            const hero = document.querySelector("[data-nav-hero]");
            const pillMiddle = 48;
            this.scrolled = hero
                ? hero.getBoundingClientRect().bottom <= pillMiddle
                : window.scrollY > 50;
            this.heroScrolled = !this.scrolled && window.scrollY > 50;
        },

        // Close mobile menu
        closeMobileMenu() {
            this.mobileMenuOpen = false;
        },
    }));

    // Menu bercabang di navbar. Hover membuka setelah jeda singkat, klik atau panah bawah membuka,
    // Esc menutup lalu mengembalikan fokus, panah atas/bawah menggeser fokus antar tautan.
    Alpine.data("navMenu", () => ({
        open: false,
        byHover: false,
        timer: null,
        canHover: window.matchMedia("(hover: hover)").matches,

        schedule(fn, ms) {
            clearTimeout(this.timer);
            this.timer = setTimeout(fn, ms);
        },

        enter() {
            if (!this.canHover) return;
            this.schedule(() => {
                this.open = true;
                this.byHover = true;
            }, 120);
        },

        leave() {
            if (!this.canHover) return;
            this.schedule(() => this.close(), 180);
        },

        // Klik pada menu yang baru terbuka karena hover tidak menutupnya kembali.
        toggle() {
            clearTimeout(this.timer);
            if (this.open && this.byHover) {
                this.byHover = false;
                return;
            }
            this.open = !this.open;
            this.byHover = false;
        },

        close(refocus = false) {
            clearTimeout(this.timer);
            const wasOpen = this.open;
            this.open = false;
            this.byHover = false;
            if (refocus && wasOpen) this.$refs.trigger.focus();
        },

        links() {
            return [...this.$refs.panel.querySelectorAll("[data-nav-link]")];
        },

        focusItem(index) {
            const items = this.links();
            if (!items.length) return;
            const target = index < 0 ? items[items.length - 1] : items[index];
            target.focus();
        },

        moveFocus(step) {
            const items = this.links();
            const at = items.indexOf(document.activeElement);
            const next = at === -1 ? (step > 0 ? 0 : items.length - 1) : (at + step + items.length) % items.length;
            items[next].focus();
        },

        openAndFocus() {
            this.open = true;
            this.byHover = false;
            this.$nextTick(() => this.focusItem(0));
        },

        onFocusOut(event) {
            if (!this.$root.contains(event.relatedTarget)) this.close();
        },
    }));

    // Slideshow hero: bergantian sendiri, berhenti saat tab tersembunyi,
    // dan tidak bergerak bila pengunjung memilih kurangi gerak.
    Alpine.data("heroSlides", (count = 1, interval = 6000) => ({
        current: 0,
        count,
        timer: null,

        init() {
            if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
            this.start();
            document.addEventListener("visibilitychange", () => {
                if (document.hidden) this.stop();
                else this.start();
            });
        },

        start() {
            this.stop();
            if (this.count < 2) return;
            this.timer = setInterval(() => {
                this.current = (this.current + 1) % this.count;
            }, interval);
        },

        stop() {
            clearInterval(this.timer);
            this.timer = null;
        },
    }));

    // Bagan organisasi: di layar lebar bagan diperkecil agar muat tanpa gulir samping.
    // Formulir kontak: tidak ada server penampung, jadi pesan disusun lalu dibuka di WhatsApp pengurus.
    Alpine.data("contactForm", (phone) => ({
        send(form) {
            const d = Object.fromEntries(new FormData(form));
            const lines = [
                "Halo pengurus KPRI KORPRI Banten.",
                "",
                `Nama: ${d.nama}`,
                `Instansi: ${d.instansi}`,
                `Status: ${d.status}`,
                `No. WhatsApp: ${d.telepon}`,
            ];
            if (d.pesan) lines.push("", d.pesan);
            window.open(`https://wa.me/${phone}?text=${encodeURIComponent(lines.join("\n"))}`, "_blank", "noopener");
        },
    }));

    // Halaman Mars KORPRI: menyorot baris lirik sesuai posisi lagu di pemutar musik latar.
    Alpine.data("marsLyrics", (config) => ({
        lines: config.lines,
        sync: config.sync,
        calibrated: config.calibrated,
        active: -1,
        time: 0,
        duration: 0,
        playing: false,
        available: false,
        pauseFollowUntil: 0,
        timer: null,
        rec: { on: false, idx: 0, times: [], saved: false },
        key: null,

        init() {
            this.timer = setInterval(() => this.tick(), 100);
            this.key = (event) => {
                if (event.code !== "Space" || !this.rec.on || this.rec.idx >= this.lines.length) return;
                event.preventDefault();
                this.mark();
            };
            window.addEventListener("keydown", this.key);
        },

        destroy() {
            clearInterval(this.timer);
            window.removeEventListener("keydown", this.key);
        },

        // Tanpa rekaman, waktu diperkirakan dari panjang teks; hanya dipakai untuk uji coba di lokal.
        starts() {
            if (this.calibrated) return this.lines.map((line) => line.t);
            const total = this.lines.reduce((sum, line) => sum + line.text.length, 0);
            const from = Math.min(8, this.duration * 0.04);
            const span = Math.max(this.duration - from - 10, 1);
            let acc = 0;
            return this.lines.map((line) => {
                const t = from + (span * acc) / total;
                acc += line.text.length;
                return t;
            });
        },

        tick() {
            const bgm = window.kpriBgm;
            this.available = !!bgm;
            if (!bgm) return;
            this.playing = bgm.playing;
            this.time = bgm.currentTime();
            this.duration = bgm.duration();
            if (!this.sync || !this.duration && !this.calibrated) return;
            const starts = this.starts();
            let next = -1;
            for (let i = 0; i < starts.length; i++) if (this.time >= starts[i]) next = i;
            if (!this.playing && this.time === 0) next = -1;
            if (next !== this.active) {
                this.active = next;
                this.follow();
            }
        },

        // Pembaca menggulir sendiri: jangan ditarik balik selama beberapa detik.
        holdFollow() {
            this.pauseFollowUntil = Date.now() + 3500;
        },

        // Baris aktif dibawa ke tengah kotak lirik. Yang bergulir hanya kotak, bukan halaman.
        follow() {
            if (!this.playing || this.active < 0 || Date.now() < this.pauseFollowUntil) return;
            const box = this.$refs.list;
            const el = box.querySelector(`[data-i="${this.active}"]`);
            if (!el) return;
            const top = el.offsetTop - (box.clientHeight - el.offsetHeight) / 2;
            const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
            box.scrollTo({ top, behavior: reduce ? "auto" : "smooth" });
        },

        get percent() {
            return this.duration ? Math.min(100, (this.time / this.duration) * 100) : 0;
        },

        scrub(seconds) {
            const bgm = window.kpriBgm;
            if (!bgm) return;
            this.time = Number(seconds);
            if (this.playing) bgm.seek(this.time);
            else bgm.startPlayback(this.time);
        },

        // Baris sebelumnya; bila baris ini baru jalan lebih dari 2 detik, ulangi baris ini dulu.
        previousLine() {
            if (!this.sync) return;
            const starts = this.starts();
            const current = Math.max(this.active, 0);
            const again = this.active >= 0 && this.time - starts[current] > 2;
            this.jump(again ? current : Math.max(current - 1, 0));
        },

        nextLine() {
            if (!this.sync) return;
            this.jump(Math.min(this.active + 1, this.lines.length - 1));
        },

        toggle() {
            const bgm = window.kpriBgm;
            if (!bgm) return;
            if (this.playing) bgm.pause();
            else bgm.startPlayback();
        },

        jump(index) {
            const bgm = window.kpriBgm;
            if (!bgm || !this.sync) return;
            this.pauseFollowUntil = 0;
            bgm.startPlayback(this.starts()[index]);
        },

        clock(seconds) {
            const s = Math.max(0, Math.floor(seconds || 0));
            return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, "0")}`;
        },

        // Perekam waktu (hanya lokal): tandai saat tiap baris mulai dinyanyikan.
        startRecording() {
            this.rec = { on: true, idx: 0, times: [], saved: false };
            this.calibrated = false;
            window.kpriBgm?.startPlayback(0);
        },

        mark() {
            const bgm = window.kpriBgm;
            if (!bgm || this.rec.idx >= this.lines.length) return;
            // Jari selalu telat sekitar seperempat detik dari suara; dikoreksi supaya sorotan tidak terlambat.
            this.rec.times.push(Math.max(0, Math.round((bgm.currentTime() - 0.25) * 10) / 10));
            this.rec.idx++;
        },

        undo() {
            if (this.rec.idx === 0) return;
            this.rec.times.pop();
            this.rec.idx--;
        },

        async save() {
            const response = await fetch(config.saveUrl, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": config.token,
                },
                body: JSON.stringify({ times: this.rec.times }),
            });
            if (response.ok) {
                this.rec.saved = true;
                window.location.href = window.location.pathname;
            }
        },
    }));

    Alpine.data("orgFit", () => ({
        scale: 1,
        w: 0,
        h: 0,

        init() {
            const wide = window.matchMedia("(min-width: 64rem)");
            const fit = () => {
                const { chart, frame } = this.$refs;
                if (!wide.matches) {
                    this.scale = 1;
                    this.w = 0;
                    this.h = 0;
                    return;
                }
                const w = chart.offsetWidth;
                this.scale = Math.min(1, frame.clientWidth / w);
                this.w = w * this.scale;
                this.h = chart.offsetHeight * this.scale;
            };
            const observer = new ResizeObserver(fit);
            observer.observe(this.$refs.frame);
            observer.observe(this.$refs.chart);
            wide.addEventListener("change", fit);
            fit();
        },

        get size() {
            return this.w ? `width:${this.w}px;height:${this.h}px` : "";
        },

        get scaleStyle() {
            return this.scale < 1 ? `transform:scale(${this.scale})` : "";
        },
    }));

    // Tooltip tombol: muncul dengan pegas, lalu miring dan bergeser mengikuti posisi kursor
    // di atas tombol. Gerak kursor diredam pegas (kekakuan 100, redaman 15) seperti AnimatedTooltip Aceternity.
    Alpine.data("springTip", () => ({
        show: false,
        fine: window.matchMedia("(hover: hover) and (prefers-reduced-motion: no-preference)").matches,
        x: 0,
        r: 0,
        goalX: 0,
        goalR: 0,
        vx: 0,
        vr: 0,
        frame: null,
        last: 0,

        open() {
            this.show = true;
        },

        close() {
            this.show = false;
            this.aim(0);
        },

        focused(event) {
            if (event.target.matches(":focus-visible")) this.show = true;
        },

        move(event) {
            if (!this.fine || event.pointerType !== "mouse") return;
            const box = event.currentTarget.getBoundingClientRect();
            this.aim(event.clientX - box.left - box.width / 2);
        },

        aim(offset) {
            if (!this.fine) return;
            this.goalX = offset * 0.5;
            this.goalR = offset * 0.45;
            if (this.frame) return;
            this.last = performance.now();
            this.frame = requestAnimationFrame((now) => this.step(now));
        },

        step(now) {
            const dt = Math.min((now - this.last) / 1000, 1 / 30);
            this.last = now;
            const k = 100;
            const c = 15;
            this.vx += (-k * (this.x - this.goalX) - c * this.vx) * dt;
            this.vr += (-k * (this.r - this.goalR) - c * this.vr) * dt;
            this.x += this.vx * dt;
            this.r += this.vr * dt;

            const settled =
                Math.abs(this.x - this.goalX) < 0.02 &&
                Math.abs(this.r - this.goalR) < 0.02 &&
                Math.abs(this.vx) < 0.05 &&
                Math.abs(this.vr) < 0.05;
            if (settled) {
                this.x = this.goalX;
                this.r = this.goalR;
            }

            const style = this.$refs.tilt.style;
            style.setProperty("--tip-x", `${this.x.toFixed(2)}px`);
            style.setProperty("--tip-r", `${this.r.toFixed(2)}deg`);

            this.frame = settled ? null : requestAnimationFrame((t) => this.step(t));
        },
    }));

    // Musik latar. Browser memblokir suara otomatis sebelum pengunjung berinteraksi, jadi musik
    // mencoba mulai sendiri lalu, bila diblokir, mulai pada sentuhan/klik/tombol pertama.
    // Pilihan nyala/mati dan posisi lagu dibawa antar halaman.
    Alpine.data("bgmPlayer", (config = {}) => ({
        on: true,
        playing: false,
        ready: false,
        failed: false,
        player: null,
        audio: null,
        saveTimer: null,
        gesture: null,
        pending: null,
        volume: 35,

        init() {
            // Halaman Mars KORPRI membaca posisi lagu dari sini untuk menyorot lirik.
            window.kpriBgm = this;
            this.on = localStorage.getItem("kpri-bgm") !== "off";
            if (!this.on) return;
            if (!config.file) return this.loadOnFirstGesture();
            const start = () => this.load();
            if (document.readyState === "complete") setTimeout(start, 400);
            else window.addEventListener("load", () => setTimeout(start, 400), { once: true });
        },

        // Suara otomatis hampir selalu diblokir browser. Pemutar YouTube (sekitar 1 MB) dimuat saat sentuhan pertama saja.
        loadOnFirstGesture() {
            const names = ["pointerdown", "keydown", "touchstart"];
            const go = (event) => {
                if (event.target.closest && event.target.closest("[data-bgm-toggle]")) return;
                names.forEach((name) => document.removeEventListener(name, go, { capture: true }));
                if (this.on) this.load();
            };
            names.forEach((name) => document.addEventListener(name, go, { capture: true, passive: true }));
        },

        // Teks tombol menggambarkan apa yang terjadi bila ditekan.
        get action() {
            if (this.playing) return "Matikan suara";
            if (this.on && !this.ready) return "Matikan suara";
            return "Nyalakan suara";
        },

        savedTime() {
            return Number(sessionStorage.getItem("kpri-bgm-time")) || 0;
        },

        load() {
            if (this.player || this.audio) return Promise.resolve();
            // Satu permintaan saja, meski dipanggil dari sentuhan pertama dan tombol putar sekaligus.
            this.pending ??= config.file ? this.loadFile() : this.loadYouTube();
            return this.pending;
        },

        currentTime() {
            if (this.audio) return this.audio.currentTime || 0;
            return this.player && this.player.getCurrentTime ? this.player.getCurrentTime() : 0;
        },

        duration() {
            if (this.audio) return this.audio.duration || 0;
            return this.player && this.player.getDuration ? this.player.getDuration() : 0;
        },

        // Dipakai halaman lirik: nyalakan musik, atau lompat ke detik tertentu.
        async startPlayback(from = null) {
            this.on = true;
            localStorage.setItem("kpri-bgm", "on");
            this.disarmGesture();
            await this.load();
            if (from !== null) this.seek(from);
            if (this.ready) this.play();
        },

        seek(seconds) {
            if (this.audio) this.audio.currentTime = seconds;
            else if (this.player && this.player.seekTo) this.player.seekTo(seconds, true);
        },

        loadFile() {
            const audio = new Audio(config.file);
            audio.loop = true;
            audio.preload = "auto";
            audio.volume = this.volume / 100;
            audio.addEventListener("loadedmetadata", () => {
                const t = this.savedTime();
                if (t && t < audio.duration) audio.currentTime = t;
                this.ready = true;
                if (this.on) this.play();
            });
            audio.addEventListener("playing", () => this.markPlaying(true));
            audio.addEventListener("pause", () => this.markPlaying(false));
            audio.addEventListener("error", () => (this.failed = true));
            this.audio = audio;
            return Promise.resolve();
        },

        loadYouTube() {
            return new Promise((resolve) => {
                const build = () => {
                    const slot = document.createElement("div");
                    this.$refs.yt.appendChild(slot);
                    this.player = new window.YT.Player(slot, {
                        host: "https://www.youtube-nocookie.com",
                        width: 200,
                        height: 200,
                        videoId: config.videoId,
                        playerVars: {
                            autoplay: 1,
                            controls: 0,
                            disablekb: 1,
                            fs: 0,
                            iv_load_policy: 3,
                            playsinline: 1,
                            rel: 0,
                            loop: 1,
                            playlist: config.videoId,
                            start: this.savedTime(),
                            origin: window.location.origin,
                        },
                        events: {
                            onReady: () => {
                                this.ready = true;
                                this.player.setVolume(this.volume);
                                if (this.on) this.play();
                                resolve();
                            },
                            onStateChange: (e) => {
                                if (e.data === 1) this.markPlaying(true);
                                else if (e.data === 2) this.markPlaying(false);
                                else if (e.data === 0) this.player.playVideo();
                            },
                            onAutoplayBlocked: () => this.armGesture(),
                            onError: () => {
                                this.failed = true;
                                resolve();
                            },
                        },
                    });
                };

                if (window.YT && window.YT.Player) return build();
                const previous = window.onYouTubeIframeAPIReady;
                window.onYouTubeIframeAPIReady = () => {
                    if (typeof previous === "function") previous();
                    build();
                };
                if (!document.querySelector("script[data-yt-api]")) {
                    const script = document.createElement("script");
                    script.src = "https://www.youtube.com/iframe_api";
                    script.async = true;
                    script.dataset.ytApi = "";
                    script.onerror = () => {
                        this.failed = true;
                        resolve();
                    };
                    document.head.appendChild(script);
                }
            });
        },

        play() {
            if (this.audio) {
                this.audio.play().catch(() => this.armGesture());
            } else if (this.player) {
                this.player.playVideo();
            }
            // Bila belum jalan setelah jeda singkat, suara diblokir: tunggu interaksi pertama.
            setTimeout(() => {
                if (this.on && !this.playing) this.armGesture();
            }, 1500);
        },

        pause() {
            if (this.audio) this.audio.pause();
            else if (this.player && this.player.pauseVideo) this.player.pauseVideo();
        },

        markPlaying(value) {
            this.playing = value;
            clearInterval(this.saveTimer);
            if (!value) return;
            this.disarmGesture();
            this.saveTimer = setInterval(() => {
                const t = this.audio
                    ? this.audio.currentTime
                    : this.player && this.player.getCurrentTime
                      ? this.player.getCurrentTime()
                      : 0;
                sessionStorage.setItem("kpri-bgm-time", String(Math.floor(t)));
            }, 1000);
        },

        armGesture() {
            if (this.gesture || !this.on) return;
            this.gesture = (event) => {
                if (event.target.closest && event.target.closest("[data-bgm-toggle]")) return;
                this.disarmGesture();
                if (this.on && !this.playing) this.play();
            };
            ["pointerdown", "keydown", "touchstart"].forEach((name) =>
                document.addEventListener(name, this.gesture, { capture: true, passive: true })
            );
        },

        disarmGesture() {
            if (!this.gesture) return;
            ["pointerdown", "keydown", "touchstart"].forEach((name) =>
                document.removeEventListener(name, this.gesture, { capture: true })
            );
            this.gesture = null;
        },

        // Menyala sungguhan: matikan. Mati: nyalakan. Menyala tapi diblokir: putar sekarang.
        async toggle() {
            if (this.on && !this.playing && this.ready) {
                this.play();
                return;
            }
            this.on = !this.on;
            localStorage.setItem("kpri-bgm", this.on ? "on" : "off");
            if (!this.on) {
                this.disarmGesture();
                this.pause();
                return;
            }
            await this.load();
            if (this.ready) this.play();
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
