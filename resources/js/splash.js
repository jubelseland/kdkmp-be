import gsap from "gsap";

/**
 * Splash beranda Koperasi Hub. Tampil di setiap pemuatan halaman,
 * dilewati bila pengguna memilih "reduce motion".
 */
const root = document.querySelector("[data-splash]");

if (root) {
    const html = document.documentElement;

    const finish = () => {
        html.classList.remove("hub-splash");
        root.remove();
    };

    if (!html.classList.contains("hub-splash")) {
        root.remove();
    } else {
        const q = (s) => root.querySelectorAll(s);
        const ring = root.querySelector("[data-ring]");
        const chips = [...q("[data-chip]")];
        const box = root.querySelector("[data-box]");
        const radius = () => box.offsetWidth / 2 - 30;

        // Tempatkan logo platform di sepanjang lingkaran orbit.
        const spot = (i) => {
            const a = (i / chips.length) * Math.PI * 2 - Math.PI / 2;
            const r = radius();
            return { x: Math.cos(a) * r, y: Math.sin(a) * r };
        };
        let arrived = false;
        const place = () => {
            const r = radius();
            if (arrived) chips.forEach((c, i) => gsap.set(c, spot(i)));
            gsap.set(q("[data-orbit]"), { width: r * 2, height: r * 2 });
        };
        place();

        gsap.set(q("[data-letter]"), { yPercent: 110 });
        gsap.set(q("[data-fade]"), { autoAlpha: 0, y: 14 });
        gsap.set("[data-mark]", { scale: 0.4, autoAlpha: 0 });
        // logo platform mulai dari pusat, tersembunyi di balik logo utama
        gsap.set(chips, { x: 0, y: 0, scale: 0.35, autoAlpha: 0 });
        gsap.set("[data-orbit]", { scale: 0.6, autoAlpha: 0 });
        gsap.set("[data-bar]", { scaleX: 0 });

        const spin = gsap.to(ring, { rotation: 360, duration: 28, ease: "none", repeat: -1 });
        gsap.to(chips, { rotation: -360, duration: 28, ease: "none", repeat: -1 }); // logo tetap tegak

        const tl = gsap.timeline({ defaults: { ease: "power3.out" }, onComplete: finish });
        tl.to("[data-orbit]", { scale: 1, autoAlpha: 1, duration: 1.1, stagger: 0.12, ease: "expo.out" }, 0)
            .to("[data-mark]", { scale: 1, autoAlpha: 1, duration: 0.9, ease: "back.out(1.7)" }, 0.15)
            .set(chips, { autoAlpha: 1 }, 0.5)
            .to(chips, { x: (i) => spot(i).x, y: (i) => spot(i).y, scale: 1, duration: 1.1, stagger: 0.08, ease: "expo.out", onComplete: () => { arrived = true; } }, 0.55)
            .to(q("[data-letter]"), { yPercent: 0, duration: 0.7, stagger: 0.035, ease: "power4.out" }, 0.7)
            .to(q("[data-fade]"), { autoAlpha: 1, y: 0, duration: 0.6, stagger: 0.1 }, 1.1)
            .to("[data-bar]", { scaleX: 1, duration: 1.5, ease: "power2.inOut" }, 0.4)
            // keluar: isi naik dan memudar, tirai menyapu ke atas
            .to("[data-stage]", { y: -40, autoAlpha: 0, duration: 0.5, ease: "power2.in" }, 2.2)
            .to(root, { clipPath: "inset(0% 0% 100% 0%)", duration: 0.9, ease: "power4.inOut" }, 2.4)
            .add(() => spin.kill(), ">");

        const skip = () => {
            if (tl.time() < 2.2) tl.seek(2.2); // loncat ke fase keluar
        };
        root.querySelector("[data-skip]")?.addEventListener("click", skip);
        window.addEventListener("keydown", (e) => { if (e.key === "Escape") skip(); });
        window.addEventListener("resize", place);
    }
}
