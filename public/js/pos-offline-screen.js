/*
 * Layar kasir offline (komponen Alpine). Tampil menutupi halaman kasir saat koneksi putus, memakai
 * katalog di IndexedDB (lihat pos-offline.js) dan menaruh transaksi tunai ke antrean untuk dikirim nanti.
 */
const POS_MOVED_CART_KEY = "pos-online-cart-moved";

/**
 * Menjalankan pembayaran kasir online. Bila server tak terjangkau (permintaan gagal karena jaringan atau
 * tidak menjawab 8 detik), modal Pembayaran diberi tahu lewat event agar menawarkan simpan offline.
 */
async function posGuardPayment(call) {
    let reported = false;
    const report = async () => {
        if (reported || (await window.PosOffline?.checkConnection?.()) !== false) {
            return;
        }

        reported = true;
        window.dispatchEvent(new CustomEvent("pos-payment-connection-lost"));
    };
    const watchdog = setTimeout(report, 8000);

    try {
        return await call();
    } catch (error) {
        // Livewire menolak dengan status null untuk kegagalan jaringan; status lain (mis. 422) dibiarkan apa adanya.
        if (error?.status != null) {
            throw error;
        }

        await report();
    } finally {
        clearTimeout(watchdog);
    }
}

// Pecahan uang lewat keyboard, untuk kasir online dan offline: panah bawah memilih, Enter mengisi nominal,
// Enter sekali lagi membayar. Enter yang ditahan diabaikan supaya tidak langsung membayar. Didengar di window
// karena kursor bisa lepas dari kolom nominal, misalnya setelah layar diklik.
function posQuickCashKeys(event, box) {
    const offlineScreen = document.querySelector(".app-pos-offline");
    const isCovered = ! offlineScreen?.contains(box) && offlineScreen?.getClientRects().length > 0;

    if (box.getClientRects().length === 0 || isCovered) {
        return;
    }

    const input = box.querySelector("input");
    const buttons = [...box.querySelectorAll(".app-pos-quick")];
    const position = buttons.indexOf(event.target);

    if (event.key === "Enter") {
        if (event.repeat) {
            event.preventDefault();
        } else if (position >= 0) {
            event.preventDefault();
            buttons[position].click();
            input.focus();
        }

        return;
    }

    // Di kolom nominal, panah kiri dan kanan tetap menggeser kursor.
    const step = { ArrowDown: 1, ArrowUp: -1, ...(position >= 0 ? { ArrowRight: 1, ArrowLeft: -1 } : {}) }[event.key];

    // Daftar pilihan memakai panahnya sendiri.
    if (! step || buttons.length === 0 || event.target.tagName === "SELECT") {
        return;
    }

    event.preventDefault();
    const next = position + step;

    (next < 0 ? input : buttons[Math.min(next, buttons.length - 1)]).focus();
}

window.posQuickCashKeys = posQuickCashKeys;

/** Salinan keranjang kasir online (komponen Livewire "pos") yang belum dibayar, atau null bila kosong. */
function posReadOnlineSale() {
    const wire = window.Livewire?.getByName?.("pos")?.[0];
    const items = Array.isArray(wire?.order_items) ? wire.order_items : [];

    if (items.length === 0) {
        return null;
    }

    const toId = (value) => (value === null || value === undefined || value === "" ? null : Number(value));

    return {
        items: items.map((item) => ({
            productId: Number(item.product_id),
            unitId: toId(item.product_unit_id),
            name: item.name ?? "",
            quantity: Number(item.quantity) || 0,
            grams: item.is_weighed ? Number(item.conversion_factor) || 0 : null,
            discountPerItem: Number(item.discount_per_item) || 0,
        })),
        memberId: toId(wire.member_id),
        paymentMethodId: toId(wire.payment_method_id),
        discountPercentage: wire.applied_discount_percentage === null ? null : Number(wire.applied_discount_percentage),
        discountAmount: Number(wire.applied_discount_amount) || 0,
        cash: String(wire.cash_received ?? ""),
    };
}

function posOfflineScreen(options = {}) {
    const math = window.PosOfflineMath;

    return {
        lowStockThreshold: options.lowStock ?? 5,
        discountOpen: false,
        checkoutOpen: false,
        methodId: null,
        member: null,
        memberMode: false,
        memberQuery: "",
        memberListOpen: false,
        open: false,
        online: navigator.onLine,
        catalog: null,
        search: "",
        categoryId: null,
        cart: [],
        percent: "",
        amount: "",
        cash: "",
        done: null,
        error: null,
        pending: [],
        failed: [],
        showQueue: false,
        onlineSale: null,
        fromOnline: false,
        reserved: {},
        weighing: null,
        weight: "",
        weightError: null,
        lineNumber: 0,

        init() {
            window.addEventListener("pos-offline", (event) => {
                const wasOnline = this.online;

                this.online = event.detail.online;

                if (wasOnline && !this.online) {
                    this.show();
                } else if (this.open) {
                    // Antrean berubah (terkirim atau ditolak): perbarui hitungan stok dan jumlah menunggu.
                    this.refreshQueue();
                }
            });
            window.addEventListener("pos-offline-open", () => this.show());
            window.addEventListener("pos-offline-takeover", () => this.takeover());
            document.addEventListener("livewire:initialized", () => this.clearMovedOnlineCart());
            setTimeout(() => this.clearMovedOnlineCart(), 0);

            if (!navigator.onLine) {
                this.show();
            }
        },

        async show() {
            this.catalog = await window.PosOffline?.getCatalog();

            if (!this.catalog) {
                // Belum pernah mengunduh katalog di perangkat ini; tetap di halaman kasir biasa.
                return;
            }

            await this.refreshQueue();
            // Keranjang online yang belum dibayar ditawarkan untuk dipindah (mis. koneksi putus saat melayani).
            this.onlineSale = this.cart.length === 0 ? posReadOnlineSale() : null;
            this.open = true;
            this.$nextTick(() => this.$refs.search?.focus());
        },

        close() {
            if (this.online) {
                this.open = false;
                this.clearMovedOnlineCart();
            }
        },

        // Dipanggil modal Pembayaran online saat server tak terjangkau: pindahkan keranjang lalu langsung bayar.
        async takeover() {
            await this.show();

            if (!this.open || !this.onlineSale) {
                return;
            }

            this.importOnlineSale();

            if (this.cart.length > 0) {
                const cash = this.cash;
                const methodId = this.methodId;

                this.openCheckout();
                this.cash = cash;
                this.methodId = methodId ?? this.methodId;
            }
        },

        importOnlineSale() {
            const sale = this.onlineSale;

            if (!sale) {
                return;
            }

            const products = this.catalog?.products ?? [];
            const missing = [];
            let itemDiscount = 0;

            this.cart = [];

            for (const item of sale.items) {
                const product = products.find((candidate) => candidate.id === item.productId);
                const unit = product
                    ? (product.units.find((candidate) => (candidate.id ?? null) === item.unitId) ??
                      (item.unitId === null ? this.defaultUnit(product) : null))
                    : null;

                if (!product || !unit || item.quantity <= 0) {
                    missing.push(item.name || "#" + item.productId);
                    continue;
                }

                this.pushLine(product, unit, item.quantity, item.grams);
                itemDiscount += item.discountPerItem * item.quantity;
            }

            const member = (this.catalog?.members ?? []).find((candidate) => candidate.id === sale.memberId);

            if (member) {
                this.pickMember(member);
                this.memberMode = true;
            } else {
                this.useGeneral();
            }

            // Diskon per barang tidak ada di kasir offline, jadi digabung ke diskon transaksi (nominal).
            this.clearDiscount();

            if (itemDiscount === 0 && sale.discountPercentage) {
                this.percent = String(sale.discountPercentage).replace(".", ",");
            } else if (itemDiscount + sale.discountAmount > 0) {
                this.amount = String(Math.round(itemDiscount + sale.discountAmount));
                this.formatInput("amount");
            }

            this.methodId = this.methods.some((method) => method.id === sale.paymentMethodId) ? sale.paymentMethodId : null;
            this.cash = sale.cash;
            this.fromOnline = this.cart.length > 0;
            this.onlineSale = null;
            this.error = missing.length > 0 ? "Tidak ada di katalog offline: " + missing.join(", ") : null;
        },

        // Setelah keranjang online dibayar di kasir offline, kosongkan keranjang online begitu server terjangkau.
        clearMovedOnlineCart() {
            const wire = window.Livewire?.getByName?.("pos")?.[0];

            if (!wire || localStorage.getItem(POS_MOVED_CART_KEY) !== String(window.PosOfflineConfig?.userId)) {
                return;
            }

            wire.discardCartMovedOffline().then(() => localStorage.removeItem(POS_MOVED_CART_KEY), () => {});
        },

        async refreshQueue() {
            const mine = (await window.PosOffline.listQueue()).filter(
                (item) => item.userId === window.PosOfflineConfig.userId,
            );

            this.pending = mine.filter((item) => item.status === "pending");
            this.failed = mine.filter((item) => item.status === "failed");
            this.reserved = {};

            this.pending.forEach((record) => {
                record.items.forEach((item) => {
                    this.reserved[item.product_id] =
                        (this.reserved[item.product_id] || 0) + item.quantity * item.conversion_factor;
                });
            });
        },

        async retry(record) {
            await window.PosOffline.retryTransaction(record.uuid);
            await this.refreshQueue();
        },

        async discard(record) {
            const confirmed = window.confirm(
                "Hapus " + record.number + " dari perangkat ini? Penjualan ini tidak akan tercatat di server.",
            );

            if (confirmed) {
                await window.PosOffline.discardTransaction(record.uuid);
                await this.refreshQueue();
            }
        },

        queueTotal(record) {
            return this.money(record.total_amount);
        },

        get products() {
            const term = this.search.trim().toLowerCase();

            return (this.catalog?.products ?? [])
                .filter((product) => this.categoryId === null || product.category_ids.includes(this.categoryId))
                .filter(
                    (product) =>
                        term === "" ||
                        product.name.toLowerCase().includes(term) ||
                        (product.sku ?? "").toLowerCase().includes(term) ||
                        (product.barcode ?? "").toLowerCase().includes(term),
                )
                .slice(0, 60);
        },

        stockLeft(product) {
            const inCart = this.cart
                .filter((line) => line.product.id === product.id)
                .reduce((sum, line) => sum + line.quantity * this.lineFactor(line), 0);

            return product.stock_quantity - this.expiredQuantity(product) - (this.reserved[product.id] || 0) - inCart;
        },

        // Titipan yang lewat tanggal menurut jam perangkat ini, termasuk yang lewat setelah koneksi putus.
        expiredQuantity(product) {
            const now = new Date();
            const today = [now.getFullYear(), now.getMonth() + 1, now.getDate()].map((part) => String(part).padStart(2, "0")).join("-");

            return (product.expiries ?? [])
                .filter((item) => item.expires_on < today)
                .reduce((sum, item) => sum + item.quantity, 0);
        },

        stockLabel(product) {
            const left = this.stockLeft(product);

            return product.is_weighed
                ? "stok " + (left / 1000).toLocaleString("id-ID", { maximumFractionDigits: 3 }) + " kg"
                : "stok " + left;
        },

        isLowStock(product) {
            const left = this.stockLeft(product);

            return !product.is_weighed && left > 0 && left <= this.lowStockThreshold;
        },

        // Pita "Harga Anggota": anggota dipilih dan satuan bawaan punya harga anggota.
        hasMemberPrice(product) {
            const unit = this.defaultUnit(product);

            return this.member !== null && unit?.member_selling_price != null;
        },

        defaultUnit(product) {
            return product.units.find((unit) => unit.is_default) ?? product.units[0];
        },

        add(product, unit = null) {
            unit = unit ?? this.defaultUnit(product);
            this.error = null;

            if (this.expiredQuantity(product) > 0 && this.stockLeft(product) <= 0) {
                this.error = product.name + " tidak bisa dijual karena sisanya sudah lewat tanggal kedaluwarsa.";

                return;
            }

            if (product.is_weighed) {
                this.weighing = { product, unit };
                this.weight = "";
                this.weightError = null;
                // x-show menampilkan jendelanya lewat setTimeout; sebelum itu kolomnya belum bisa difokus.
                setTimeout(() => this.$refs.weightInput?.focus(), 50);

                return;
            }

            const existing = this.cart.find(
                (line) => line.product.id === product.id && line.unit.id === unit.id && line.unit.label === unit.label,
            );

            if (existing) {
                existing.quantity += 1;
            } else {
                this.pushLine(product, unit, 1);
            }
        },

        // Satu penimbangan satu baris, seperti di kasir online.
        pushLine(product, unit, quantity, grams = null) {
            this.cart.push({ key: ++this.lineNumber, product, unit, quantity, grams: product.is_weighed ? grams : null });
        },

        addWeighed() {
            const grams = math.parseGrams(this.weight);

            if (grams === null) {
                this.weightError = "Tulis beratnya dengan angka, misalnya 1,25. Paling teliti 1 gram.";

                return;
            }

            this.pushLine(this.weighing.product, this.weighing.unit, 1, grams);
            this.weighing = null;
            this.$nextTick(() => this.$refs.search?.focus());
        },

        // Isi satu satuan dalam satuan dasar: gram untuk timbangan.
        lineFactor(line) {
            return line.grams ?? line.unit.conversion_factor;
        },

        unitLabel(line) {
            return line.grams === null
                ? line.unit.label
                : (line.grams / 1000).toLocaleString("id-ID", { maximumFractionDigits: 3 }) + " kg";
        },

        // Enter di kolom cari: barcode atau SKU yang persis sama langsung masuk keranjang (pemindai barcode).
        submitSearch() {
            const term = this.search.trim().toLowerCase();
            const exact = (this.catalog?.products ?? []).find(
                (product) => term !== "" && ((product.barcode ?? "").toLowerCase() === term || (product.sku ?? "").toLowerCase() === term),
            );

            if (exact) {
                this.add(exact);
                this.search = "";
            } else if (this.products.length === 1) {
                this.add(this.products[0]);
                this.search = "";
            }
        },

        setQuantity(line, value) {
            const quantity = Math.floor(Number(value));

            if (!Number.isFinite(quantity) || quantity < 1) {
                return;
            }

            line.quantity = quantity;
        },

        adjustQuantity(line, delta) {
            this.setQuantity(line, line.quantity + delta);
        },

        remove(line) {
            this.cart = this.cart.filter((item) => item !== line);
        },

        clearCart() {
            if (this.cart.length > 0 && window.confirm("Kosongkan keranjang?")) {
                this.cart = [];
                this.fromOnline = false;
                this.clearDiscount();
            }
        },

        // Persen dan nominal saling menggantikan: mengisi satu mengosongkan yang lain.
        onPercentInput() {
            this.percent = this.percent.replace(/[^\d,.]/g, "");

            if (this.percent !== "") {
                this.amount = "";
            }
        },

        onAmountInput() {
            this.formatInput("amount");

            if (this.amount !== "") {
                this.percent = "";
            }
        },

        clearDiscount() {
            this.percent = "";
            this.amount = "";
        },

        price(line) {
            const price = math.effectivePrice(line.unit, line.quantity, this.member !== null);

            return line.grams === null ? price : math.weighedPrice(price, line.grams);
        },

        // Harga satuan bawaan di kartu produk; memakai harga anggota bila anggota dipilih.
        unitPrice(product) {
            return math.effectivePrice(this.defaultUnit(product), 1, this.member !== null);
        },

        // Anggota aktif yang tersimpan di perangkat; dicari lewat nama atau nomor anggota.
        get memberResults() {
            const term = this.memberQuery.trim().toLowerCase();

            return (this.catalog?.members ?? [])
                .filter((item) => term === "" || item.name.toLowerCase().includes(term) || item.number.toLowerCase().includes(term))
                .slice(0, 8);
        },

        get syncedLabel() {
            const at = this.catalog?.meta?.syncedAt;

            return at
                ? new Date(at).toLocaleString("id-ID", { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" })
                : "-";
        },

        useGeneral() {
            this.member = null;
            this.memberMode = false;
            this.memberQuery = "";
            this.memberListOpen = false;
        },

        // Hanya menampilkan kolom cari; daftar baru terbuka saat kolomnya diklik atau diketik (sama seperti online).
        useMember() {
            this.memberMode = true;
            this.memberListOpen = false;
        },

        pickMember(item) {
            this.member = item;
            this.memberQuery = "";
            this.memberListOpen = false;
        },

        lineTotal(line) {
            return this.price(line) * line.quantity;
        },

        get totals() {
            return math.cartTotals(
                this.cart.map((line) => ({ unit_price: this.price(line), quantity: line.quantity })),
                this.percent,
                this.amount,
            );
        },

        // Pesan bila diskonnya memakan hak penitip; aturannya sama dengan kasir online.
        get discountProblem() {
            const discount = this.totals.discountAmount;

            if (discount <= 0) {
                return null;
            }

            const limit = Math.floor(math.maxDiscount(this.cart.map((line) => ({
                subtotal: this.lineTotal(line),
                payable: this.linePayable(line),
            }))));

            return discount > limit
                ? "Diskon terlalu besar. Paling banyak " + this.money(limit) + " untuk belanja ini, supaya hak penitip tidak berkurang."
                : null;
        },

        linePayable(line) {
            if (!line.product.consignment) {
                return null;
            }

            const units = line.grams === null
                ? line.quantity * line.unit.conversion_factor
                : (line.quantity * line.grams) / 1000;
            const normal = Number(line.unit.selling_price) * (line.grams === null ? line.quantity : units);

            return math.consignorPayable(line.product.consignment, normal, units);
        },

        get cashNumeric() {
            return math.parseRupiah(this.cash);
        },

        get change() {
            return Math.max(0, this.cashNumeric - this.totals.grandTotal);
        },

        get hasInput() {
            return this.cash.trim() !== "";
        },

        get shortfall() {
            return this.hasInput && this.cashNumeric < this.totals.grandTotal
                ? this.totals.grandTotal - this.cashNumeric
                : 0;
        },

        get canPay() {
            if (this.cart.length === 0) {
                return false;
            }

            // Non-tunai dibayar pas, jadi tidak ada nominal yang perlu diisi.
            return this.totals.grandTotal <= 0 || ! this.isCash || (this.hasInput && this.shortfall === 0);
        },

        // Tunai dan metode manual saja; metode otomatis (gateway) tidak dikirim ke layar ini oleh server.
        get methods() {
            return this.catalog?.paymentMethods ?? [];
        },

        get method() {
            return this.methods.find((item) => item.id === this.methodId) ?? this.methods[0] ?? null;
        },

        get isCash() {
            return this.method ? (this.method.is_cash ?? this.method.type === "cash") : true;
        },

        get quickCash() {
            const total = this.totals.grandTotal;

            if (total <= 0) {
                return [];
            }

            const rounded = [10000, 20000, 50000, 100000].map((step) => Math.ceil(total / step) * step);

            return [...new Set([total, ...rounded])].slice(0, 4);
        },

        openCheckout() {
            if (this.cart.length === 0 || this.checkoutOpen) {
                return;
            }

            this.error = this.discountProblem;

            if (this.error) {
                return;
            }

            this.cash = "";
            this.methodId = this.methods[0]?.id ?? null;
            this.checkoutOpen = true;
            this.$nextTick(() => this.$refs.cashInput?.focus());
        },

        closeCheckout() {
            this.checkoutOpen = false;
            this.error = null;
        },

        formatInput(field) {
            const digits = String(this[field]).replace(/[^\d]/g, "");

            this[field] = digits === "" ? "" : Number(digits).toLocaleString("id-ID");
        },

        money(value) {
            return "Rp " + Math.round(value).toLocaleString("id-ID");
        },

        async pay() {
            const totals = this.totals;
            const method = this.method;
            const isCash = this.isCash;

            this.error = null;

            if (this.cart.length === 0) {
                this.error = "Keranjang kosong";
            } else if (this.discountProblem) {
                this.error = this.discountProblem;
            } else if (!method) {
                this.error = "Metode pembayaran belum diatur";
            } else if (isCash && totals.grandTotal > 0 && this.cash === "") {
                this.error = "Nominal bayar harus diisi";
            } else if (isCash && this.cashNumeric < totals.grandTotal) {
                this.error = "Nominal bayar kurang dari total belanja";
            } else if (isCash && this.cashNumeric - totals.grandTotal > (this.catalog.meta.maxChangeAmount ?? 10000000)) {
                this.error = "Nominal bayar tidak wajar. Periksa kembali angkanya.";
            }

            if (this.error) {
                return;
            }

            const record = await window.PosOffline.enqueueTransaction({
                number: await window.PosOffline.nextTransactionNumber(),
                payment_method_id: method.id,
                payment_method_name: method.name,
                member_id: this.member?.id ?? null,
                member_name: this.member?.name ?? null,
                member_number: this.member?.number ?? null,
                subtotal: totals.subtotal,
                discount_percentage: totals.discountPercentage,
                discount_amount: totals.discountAmount,
                total_amount: totals.grandTotal,
                cash_received: totals.grandTotal > 0 ? (isCash ? this.cashNumeric : totals.grandTotal) : 0,
                change_amount: totals.grandTotal > 0 && isCash ? this.change : 0,
                cashier_name: window.PosOfflineConfig.userName,
                store: this.catalog.meta.store,
                items: this.cart.map((line) => ({
                    product_id: line.product.id,
                    product_unit_id: line.unit.id,
                    name: line.product.name,
                    sku: line.product.sku,
                    unit_label: this.unitLabel(line),
                    conversion_factor: this.lineFactor(line),
                    weight_grams: line.grams,
                    quantity: line.quantity,
                    unit_price: this.price(line),
                })),
            });

            if (this.fromOnline) {
                localStorage.setItem(POS_MOVED_CART_KEY, String(window.PosOfflineConfig?.userId));
                this.fromOnline = false;
            }

            this.checkoutOpen = false;
            this.done = record;
            this.cart = [];
            this.useGeneral();
            this.percent = "";
            this.amount = "";
            this.cash = "";
            await this.refreshQueue();
        },

        async printReceipt() {
            const record = this.done;

            if (!record || typeof window.printPosThermalReceipt !== "function") {
                return;
            }

            await window.printPosThermalReceipt({
                name_kasir: record.cashier_name,
                store: record.store,
                date: new Date(record.createdAt).toLocaleString("id-ID").replace(/\./g, ":").replace(",", ""),
                order: {
                    transaction_number: record.number,
                    subtotal: record.subtotal,
                    discount_amount: record.discount_amount,
                    total_amount: record.total_amount,
                    cash_received: record.cash_received,
                    change_amount: record.change_amount,
                    payment_method: { name: record.payment_method_name },
                },
                items: record.items.map((item) => ({
                    product_name: item.weight_grams ? item.name + " " + item.unit_label : item.name,
                    quantity: item.quantity,
                    unit_price: item.unit_price,
                    discount_per_item: 0,
                })),
            });
        },

        newSale() {
            this.done = null;
            this.$nextTick(() => this.$refs.search?.focus());
        },
    };
}
