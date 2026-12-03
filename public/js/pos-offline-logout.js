/*
 * Dipasang di semua halaman panel saat pengguna masuk. Ketika pengguna keluar, salinan halaman kasir dan
 * katalog offline dihapus dari perangkat. Transaksi offline yang belum terkirim tidak pernah dihapus:
 * pengguna diperingatkan lebih dulu, dan antrean hanya dikirim oleh akun yang membuatnya.
 */
(function () {
    const DB_NAME = "kdmp-pos-offline";
    const CLEARED = ["meta", "products", "categories", "payment_methods"];

    function request(req) {
        return new Promise((resolve, reject) => {
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error);
        });
    }

    async function databaseExists() {
        if (!window.indexedDB?.databases) {
            return false;
        }

        return (await indexedDB.databases()).some((db) => db.name === DB_NAME);
    }

    async function unsentCount(db) {
        if (!db.objectStoreNames.contains("queue")) {
            return 0;
        }

        const queue = await request(db.transaction("queue", "readonly").objectStore("queue").getAll());

        return queue.filter((item) => item.status === "pending" || item.status === "failed").length;
    }

    async function clearLocalCopies(db) {
        const stores = CLEARED.filter((name) => db.objectStoreNames.contains(name));

        if (stores.length > 0) {
            const tx = db.transaction(stores, "readwrite");

            stores.forEach((name) => tx.objectStore(name).clear());
            await new Promise((resolve) => {
                tx.oncomplete = resolve;
                tx.onerror = resolve;
            });
        }

        if (window.caches) {
            const names = await caches.keys();

            await Promise.all(names.filter((name) => name.startsWith("pos-")).map((name) => caches.delete(name)));
        }
    }

    document.addEventListener(
        "submit",
        async (event) => {
            const form = event.target;

            if (!(form instanceof HTMLFormElement) || !/\/logout\/?$/.test(form.action) || form.dataset.posChecked) {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();

            let proceed = true;

            try {
                if (await databaseExists()) {
                    const db = await request(indexedDB.open(DB_NAME));
                    const unsent = await unsentCount(db);

                    if (unsent > 0) {
                        proceed = window.confirm(
                            unsent +
                                " transaksi kasir offline belum terkirim ke server. Data tetap tersimpan di perangkat ini dan akan " +
                                "dikirim saat akun yang sama masuk lagi dengan koneksi aktif. Tetap keluar?",
                        );
                    }

                    if (proceed) {
                        await clearLocalCopies(db);
                    }

                    db.close();
                }
            } catch (error) {
                console.warn("Pembersihan data kasir offline dilewati", error);
            }

            if (proceed) {
                form.dataset.posChecked = "1";
                form.submit();
            }
        },
        true,
    );
})();
