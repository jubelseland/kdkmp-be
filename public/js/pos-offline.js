/*
 * Dasar mode offline kasir: mendaftarkan service worker dan menyimpan salinan katalog di IndexedDB.
 * Konfigurasi dikirim halaman lewat window.PosOfflineConfig = { catalogUrl, swUrl, cooperativeId, userId }.
 */
(function () {
    const config = window.PosOfflineConfig;

    if (!config) {
        return;
    }

    const DB_NAME = "kdmp-pos-offline";
    const DB_VERSION = 3;
    const REFRESH_MS = 10 * 60 * 1000;
    const state = {
        online: navigator.onLine,
        products: 0,
        syncedAt: null,
        syncing: false,
        error: null,
        pending: 0,
        failed: 0,
        sending: false,
        authError: false,
    };
    const SYNCED_KEEP_MS = 24 * 60 * 60 * 1000;
    const RETRY_MS = 30 * 1000;
    let retryTimer = null;

    function announce() {
        window.dispatchEvent(new CustomEvent("pos-offline", { detail: { ...state } }));
    }

    function openDb() {
        return new Promise((resolve, reject) => {
            const request = indexedDB.open(DB_NAME, DB_VERSION);

            request.onupgradeneeded = () => {
                const db = request.result;
                const has = (name) => db.objectStoreNames.contains(name);

                if (!has("meta")) {
                    db.createObjectStore("meta", { keyPath: "key" });
                }
                if (!has("products")) {
                    const products = db.createObjectStore("products", { keyPath: "id" });
                    products.createIndex("sku", "sku");
                    products.createIndex("barcode", "barcode");
                }
                if (!has("categories")) {
                    db.createObjectStore("categories", { keyPath: "id" });
                }
                if (!has("payment_methods")) {
                    db.createObjectStore("payment_methods", { keyPath: "id" });
                }
                // Anggota aktif (nama dan nomor saja) untuk transaksi anggota saat offline.
                if (!has("members")) {
                    db.createObjectStore("members", { keyPath: "id" });
                }
                // Transaksi yang dibuat saat offline, menunggu dikirim ke server.
                if (!has("queue")) {
                    db.createObjectStore("queue", { keyPath: "uuid" }).createIndex("status", "status");
                }
            };
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
        });
    }

    function transact(db, stores, mode, work) {
        return new Promise((resolve, reject) => {
            const tx = db.transaction(stores, mode);
            let result;

            tx.oncomplete = () => resolve(result);
            tx.onerror = () => reject(tx.error);
            tx.onabort = () => reject(tx.error);
            result = work(tx);
        });
    }

    function readAll(db, store) {
        return new Promise((resolve, reject) => {
            const request = db.transaction(store, "readonly").objectStore(store).getAll();

            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
        });
    }

    function readMeta(db) {
        return new Promise((resolve, reject) => {
            const request = db.transaction("meta", "readonly").objectStore("meta").get("catalog");

            request.onsuccess = () => resolve(request.result ?? null);
            request.onerror = () => reject(request.error);
        });
    }

    // Gambar QRIS disimpan di perangkat (data URL) agar tetap tampil saat internet mati.
    async function embedQrImages(catalog) {
        await Promise.all(
            catalog.payment_methods
                .filter((method) => method.qr_url)
                .map(async (method) => {
                    try {
                        const response = await fetch(method.qr_url);

                        if (!response.ok) {
                            return;
                        }

                        const blob = await response.blob();

                        method.qr_data = await new Promise((resolve, reject) => {
                            const reader = new FileReader();

                            reader.onload = () => resolve(reader.result);
                            reader.onerror = () => reject(reader.error);
                            reader.readAsDataURL(blob);
                        });
                    } catch (error) {
                        console.warn("Gambar QRIS tidak dapat disimpan untuk mode offline", error);
                    }
                }),
        );
    }

    async function writeCatalog(db, catalog) {
        await transact(db, ["meta", "products", "categories", "payment_methods", "members"], "readwrite", (tx) => {
            ["products", "categories", "payment_methods", "members"].forEach((name) => tx.objectStore(name).clear());
            catalog.products.forEach((item) => tx.objectStore("products").put(item));
            catalog.categories.forEach((item) => tx.objectStore("categories").put(item));
            catalog.payment_methods.forEach((item) => tx.objectStore("payment_methods").put(item));
            (catalog.members ?? []).forEach((item) => tx.objectStore("members").put(item));
            tx.objectStore("meta").put({
                key: "catalog",
                version: catalog.version,
                schema: catalog.schema,
                cooperativeId: catalog.cooperative_id,
                userId: config.userId,
                store: catalog.store,
                maxChangeAmount: catalog.max_change_amount,
                syncedAt: Date.now(),
            });
        });
    }

    async function clearCatalog(db) {
        await transact(db, ["meta", "products", "categories", "payment_methods", "members"], "readwrite", (tx) => {
            ["meta", "products", "categories", "payment_methods", "members"].forEach((name) => tx.objectStore(name).clear());
        });
    }

    // Mengunduh katalog bila ada versi baru. Aman dipanggil berulang dan saat offline.
    async function syncCatalog() {
        if (state.syncing || !state.online) {
            return state;
        }

        state.syncing = true;
        state.error = null;
        announce();

        try {
            const db = await openDb();
            let meta = await readMeta(db);

            // Katalog milik pengguna atau koperasi lain tidak boleh tersisa di perangkat ini.
            if (meta && (meta.cooperativeId !== config.cooperativeId || meta.userId !== config.userId)) {
                await clearCatalog(db);
                meta = null;
            }

            const url = new URL(config.catalogUrl, window.location.origin);

            if (meta?.version) {
                url.searchParams.set("version", meta.version);
            }

            const response = await fetch(url, {
                headers: { Accept: "application/json" },
                credentials: "same-origin",
            });

            if (!response.ok) {
                throw new Error("Katalog gagal diunduh (" + response.status + ")");
            }

            const catalog = await response.json();

            // Token CSRF terbaru, supaya antrean bisa dikirim dari halaman yang sudah lama terbuka.
            if (catalog.csrf) {
                config.csrf = catalog.csrf;
            }

            if (catalog.unchanged) {
                // Cukup perbarui waktu sinkron.
                await transact(db, ["meta"], "readwrite", (tx) => {
                    tx.objectStore("meta").put({ ...meta, syncedAt: Date.now() });
                });
            } else {
                await embedQrImages(catalog);
                await writeCatalog(db, catalog);
            }

            await refreshState(db);
        } catch (error) {
            state.error = error.message;
            console.warn("Sinkron katalog offline gagal", error);
        } finally {
            state.syncing = false;
            announce();
        }

        return state;
    }

    async function refreshState(db) {
        const meta = await readMeta(db);

        state.products = meta ? (await readAll(db, "products")).length : 0;
        state.syncedAt = meta?.syncedAt ?? null;
    }

    async function getCatalog() {
        const db = await openDb();
        const meta = await readMeta(db);

        if (!meta || meta.cooperativeId !== config.cooperativeId) {
            return null;
        }

        return {
            meta,
            products: await readAll(db, "products"),
            categories: await readAll(db, "categories"),
            paymentMethods: await readAll(db, "payment_methods"),
            members: await readAll(db, "members"),
        };
    }

    // Folder tempat pos-sw.js dilayani: "/" di akar situs, "/kdkmp-cms/" bila aplikasi di subpath.
    function workerScope() {
        return new URL("./", config.swUrl).pathname;
    }

    async function registerWorker() {
        if (!("serviceWorker" in navigator)) {
            return;
        }

        try {
            await navigator.serviceWorker.register(config.swUrl, { scope: workerScope() });
        } catch (error) {
            console.warn("Service worker kasir gagal didaftarkan", error);
        }
    }

    // Dipanggil saat logout agar salinan halaman dan katalog tidak tertinggal di perangkat bersama.
    async function wipe() {
        const registration = await navigator.serviceWorker?.getRegistration(workerScope());

        registration?.active?.postMessage("clear-pos-cache");
        await clearCatalog(await openDb());
        state.products = 0;
        state.syncedAt = null;
        announce();
    }

    /*
     * navigator.onLine tidak bisa diandalkan: Wi-Fi diputus tetapi adaptor virtual (WSL/Hyper-V)
     * masih aktif, atau Wi-Fi tersambung tanpa internet, tetap terbaca "online". Karena itu status
     * ditentukan dari apakah server benar-benar bisa dijangkau.
     */
    const PROBE_ONLINE_MS = 15 * 1000;
    const PROBE_OFFLINE_MS = 5 * 1000;
    const PROBE_TIMEOUT_MS = 4 * 1000;
    const PROBE_FAILURES_TO_OFFLINE = 2;
    let probeTimer = null;
    let failedProbes = 0;

    function setOnline(online) {
        if (state.online === online) {
            return;
        }

        state.online = online;
        announce();

        if (online) {
            syncCatalog().then(syncQueue);
        }
    }

    async function serverReachable() {
        if (!navigator.onLine) {
            return false;
        }

        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), PROBE_TIMEOUT_MS);

        try {
            await fetch(config.healthUrl + "?t=" + Date.now(), {
                method: "HEAD",
                cache: "no-store",
                credentials: "omit",
                signal: controller.signal,
            });

            // Respons apa pun (termasuk 5xx) berarti jaringan tersambung; hanya kegagalan jaringan yang dianggap offline.
            return true;
        } catch (error) {
            return false;
        } finally {
            clearTimeout(timeout);
        }
    }

    async function probe() {
        clearTimeout(probeTimer);

        if (await serverReachable()) {
            failedProbes = 0;
            setOnline(true);
        } else if (++failedProbes >= PROBE_FAILURES_TO_OFFLINE || !navigator.onLine) {
            // Satu cek lambat di koneksi lemah belum dianggap offline; tunggu gagal berturut-turut.
            setOnline(false);
        }

        // Setelah satu cek gagal, cek ulang lebih cepat agar offline sungguhan tetap cepat terdeteksi.
        probeTimer = setTimeout(probe, state.online && failedProbes === 0 ? PROBE_ONLINE_MS : PROBE_OFFLINE_MS);
    }

    window.addEventListener("online", probe);
    window.addEventListener("offline", () => {
        setOnline(false);
        probe();
    });
    document.addEventListener("visibilitychange", () => {
        if (document.visibilityState === "visible") {
            probe();
        }
    });

    // Nomor sementara unik per perangkat; nomor resmi diberikan server saat transaksi dikirim.
    function deviceCode() {
        let code = localStorage.getItem("pos-device-code");

        if (!code) {
            code = Math.random().toString(36).slice(2, 6).toUpperCase();
            localStorage.setItem("pos-device-code", code);
        }

        return code;
    }

    async function nextTransactionNumber() {
        const db = await openDb();
        const stamp = new Date().toISOString().slice(2, 10).replace(/-/g, "");
        const todays = (await readAll(db, "queue")).filter((item) => item.number.startsWith("OFF-" + stamp)).length;

        return "OFF-" + stamp + "-" + deviceCode() + "-" + String(todays + 1).padStart(3, "0");
    }

    async function enqueueTransaction(transaction) {
        const db = await openDb();
        // Data dari layar kasir bisa berupa proxy reaktif Alpine yang tidak bisa disimpan IndexedDB
        // (DataCloneError); salin menjadi objek biasa dulu.
        const record = {
            ...JSON.parse(JSON.stringify(transaction)),
            uuid: crypto.randomUUID(),
            status: "pending",
            createdAt: Date.now(),
            cooperativeId: config.cooperativeId,
            userId: config.userId,
        };

        await transact(db, ["queue"], "readwrite", (tx) => {
            tx.objectStore("queue").put(record);
        });

        await updateQueueState();
        announce();
        syncQueue();

        return record;
    }

    async function listQueue() {
        return readAll(await openDb(), "queue");
    }

    async function updateQueueState() {
        const queue = (await listQueue()).filter((item) => item.userId === config.userId);

        state.pending = queue.filter((item) => item.status === "pending").length;
        state.failed = queue.filter((item) => item.status === "failed").length;
    }

    // Transaksi yang ditolak server bisa dikirim ulang setelah penyebabnya diperbaiki (misalnya produk dibuat lagi).
    async function retryTransaction(uuid) {
        const record = (await listQueue()).find((item) => item.uuid === uuid);

        if (record?.status === "failed") {
            await saveQueueRecord({ ...record, status: "pending", error: null });
            await updateQueueState();
            announce();
            syncQueue();
        }
    }

    // Menghapus catatan transaksi gagal dari perangkat; penjualannya tidak tercatat di server.
    async function discardTransaction(uuid) {
        const db = await openDb();

        await transact(db, ["queue"], "readwrite", (tx) => {
            tx.objectStore("queue").delete(uuid);
        });
        await updateQueueState();
        announce();
    }

    function saveQueueRecord(record) {
        return openDb().then((db) =>
            transact(db, ["queue"], "readwrite", (tx) => {
                tx.objectStore("queue").put(record);
            }),
        );
    }

    function payloadFor(record) {
        return {
            uuid: record.uuid,
            number: record.number,
            created_at: record.createdAt,
            payment_method_id: record.payment_method_id,
            member_id: record.member_id ?? null,
            discount_percentage: record.discount_percentage,
            discount_amount: record.discount_amount,
            cash_received: record.cash_received,
            items: record.items.map((item) => ({
                product_id: item.product_id,
                product_unit_id: item.product_unit_id,
                quantity: item.quantity,
                unit_price: item.unit_price,
                weight_grams: item.weight_grams ?? null,
            })),
        };
    }

    // Mengirim transaksi antrean satu per satu, urut waktu. 422 = ditolak permanen (ditandai gagal),
    // 401/419 = sesi berakhir (berhenti sampai kasir masuk lagi), lainnya dicoba lagi nanti.
    async function syncQueue() {
        if (state.sending || !state.online) {
            return state;
        }

        state.sending = true;
        clearTimeout(retryTimer);

        try {
            const queue = (await listQueue()).sort((a, b) => a.createdAt - b.createdAt);

            for (const record of queue.filter((item) => item.status === "synced" && Date.now() - item.syncedAt > SYNCED_KEEP_MS)) {
                await openDb().then((db) => transact(db, ["queue"], "readwrite", (tx) => tx.objectStore("queue").delete(record.uuid)));
            }

            // Hanya transaksi milik akun yang sedang masuk; punya akun lain menunggu akunnya masuk lagi.
            for (const record of queue.filter((item) => item.status === "pending" && item.userId === config.userId)) {
                const response = await fetch(config.transactionsUrl, {
                    method: "POST",
                    credentials: "same-origin",
                    headers: {
                        "Content-Type": "application/json",
                        Accept: "application/json",
                        "X-CSRF-TOKEN": config.csrf,
                        "X-Requested-With": "XMLHttpRequest",
                    },
                    body: JSON.stringify(payloadFor(record)),
                });

                if (response.status === 401 || response.status === 419) {
                    state.authError = true;
                    break;
                }

                state.authError = false;

                if (response.status === 422) {
                    const body = await response.json().catch(() => ({}));

                    await saveQueueRecord({ ...record, status: "failed", error: body.message ?? "Ditolak server" });
                    continue;
                }

                if (!response.ok) {
                    throw new Error("Server menjawab " + response.status);
                }

                const body = await response.json();

                await saveQueueRecord({
                    ...record,
                    status: "synced",
                    syncedAt: Date.now(),
                    serverNumber: body.transaction_number,
                    needsReview: body.needs_review,
                });
            }
        } catch (error) {
            console.warn("Pengiriman antrean offline tertunda", error);
            retryTimer = setTimeout(syncQueue, RETRY_MS);
        } finally {
            state.sending = false;
            await updateQueueState();
            announce();
        }

        return state;
    }

    window.PosOffline = {
        state,
        syncCatalog,
        syncQueue,
        getCatalog,
        wipe,
        nextTransactionNumber,
        enqueueTransaction,
        listQueue,
        retryTransaction,
        discardTransaction,
        checkConnection: serverReachable,
    };

    registerWorker();
    openDb()
        .then(refreshState)
        .then(updateQueueState)
        .then(announce)
        .then(syncCatalog)
        .then(syncQueue);
    probe();
    setInterval(() => {
        if (document.visibilityState === "visible") {
            syncCatalog().then(syncQueue);
        }
    }, REFRESH_MS);
})();
