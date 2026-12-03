/*
 * Layar kasir offline (komponen Alpine). Tampil menutupi halaman kasir saat koneksi putus, memakai
 * katalog di IndexedDB (lihat pos-offline.js) dan menaruh transaksi tunai ke antrean untuk dikirim nanti.
 */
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
        reserved: {},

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
            this.open = true;
            this.$nextTick(() => this.$refs.search?.focus());
        },

        close() {
            if (this.online) {
                this.open = false;
            }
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
                .reduce((sum, line) => sum + line.quantity * line.unit.conversion_factor, 0);

            return product.stock_quantity - (this.reserved[product.id] || 0) - inCart;
        },

        isLowStock(product) {
            const left = this.stockLeft(product);

            return left > 0 && left <= this.lowStockThreshold;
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
            const existing = this.cart.find(
                (line) => line.product.id === product.id && line.unit.id === unit.id && line.unit.label === unit.label,
            );

            if (existing) {
                existing.quantity += 1;
            } else {
                this.cart.push({ product, unit, quantity: 1 });
            }

            this.error = null;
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
            return math.effectivePrice(line.unit, line.quantity, this.member !== null);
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

            this.error = null;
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
                    unit_label: line.unit.label,
                    conversion_factor: line.unit.conversion_factor,
                    quantity: line.quantity,
                    unit_price: this.price(line),
                })),
            });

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
                    product_name: item.name,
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
