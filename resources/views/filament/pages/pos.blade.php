<x-filament-panels::page>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>

    <style>
        @keyframes modal-appear {
            from {
                opacity: 0;
                transform: scale(0.9);
            }

            to {
                opacity: 1;
                transform: scale(1);
            }
        }

        .animate-modal-appear {
            animation: modal-appear 0.3s ease-out forwards;
        }

    </style>

    @livewire('pos')

    <script>
        function paymentSuccessTimer() {
            return {
                seconds: 10,
                init() {
                    const interval = setInterval(() => {
                        this.seconds--;
                        if (this.seconds <= 0) {
                            clearInterval(interval);
                            this.$wire.set('showConfirmationModal', false);
                        }
                    }, 1000);
                }
            }
        }

        function posCartPricing(initial) {
            return {
                discountOpen: initial.discountOpen ?? false,
                lines: initial.lines ?? [],
                discountPercentInput: initial.discountPercentInput ?? '',
                discountAmountInput: initial.discountAmountInput ?? '',
                defaultImageUrl: initial.defaultImageUrl ?? '',
                checkoutLoading: false,

                bootstrap(wire) {
                    const syncFromServer = () => {
                        const items = Array.isArray(wire.order_items) ? wire.order_items : [];
                        this.lines = this.mapLines(items);
                    };

                    syncFromServer();

                    wire.$watch('order_items', () => {
                        syncFromServer();
                    });

                    if (typeof Livewire !== 'undefined') {
                        Livewire.hook('commit', ({ component, succeed }) => {
                            succeed(() => {
                                if (component.name === 'pos') {
                                    syncFromServer();
                                }
                            });
                        });
                    }
                },

                mapLines(items) {
                    return (items || []).map((item, index) => {
                        const unitId = parseInt(item.product_unit_id ?? 0, 10) || 0;
                        const lineKey = `${item.product_id}-${unitId}`;
                        const existing = (this.lines || []).find((line) => line.lineKey === lineKey);
                        const disc = parseFloat(item.discount_per_item ?? 0) || 0;

                        return {
                            lineKey,
                            index,
                            name: item.name ?? existing?.name ?? '',
                            imageUrl: item.image_display_url ?? existing?.imageUrl ?? this.defaultImageUrl,
                            price: parseFloat(item.price ?? 0) || 0,
                            qty: parseInt(item.quantity ?? 0, 10) || 0,
                            discountInput: existing?.discountInput ?? (disc > 0
                                ? this.formatCurrency(String(Math.round(disc)))
                                : ''),
                        };
                    });
                },

                formatCurrency(digits) {
                    if (!digits) {
                        return '';
                    }

                    return String(digits).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                },

                parseRupiah(value) {
                    const clean = String(value).replace(/\./g, '').replace(/\D/g, '');
                    if (clean === '') {
                        return 0;
                    }

                    const parsed = parseInt(clean, 10);

                    return Number.isNaN(parsed) ? 0 : parsed;
                },

                formatDisplay(amount) {
                    return this.formatCurrency(String(Math.round(Math.abs(amount))));
                },

                formatPercent(value) {
                    return Number(value).toLocaleString('id-ID', {
                        minimumFractionDigits: 0,
                        maximumFractionDigits: 2,
                    });
                },

                lineDiscountNumeric(line) {
                    return this.parseRupiah(line.discountInput);
                },

                lineNetUnit(line) {
                    return Math.max(0, line.price - this.lineDiscountNumeric(line));
                },

                lineSubtotal(line) {
                    return line.qty * this.lineNetUnit(line);
                },

                lineSubtotalAt(index) {
                    const line = this.lines[index];
                    if (! line) {
                        return 0;
                    }

                    return line.qty * this.lineNetUnit(line);
                },

                onLineQtyInput(index, event) {
                    const line = this.lines[index];
                    if (! line) {
                        return;
                    }

                    const raw = String(event.target.value).replace(/\D/g, '');
                    if (raw === '') {
                        line.qty = '';
                        return;
                    }

                    line.qty = Math.max(1, parseInt(raw, 10) || 1);
                    event.target.value = String(line.qty);
                },

                async syncLineQty(wire, index) {
                    const line = this.lines[index];
                    if (! line) {
                        return;
                    }

                    let qty = parseInt(String(line.qty), 10);
                    if (Number.isNaN(qty) || qty < 1) {
                        qty = 1;
                        line.qty = qty;
                    }

                    await wire.syncLineQuantity(index, qty);
                },

                async adjustLineQty(wire, index, delta) {
                    const line = this.lines[index];
                    if (! line) {
                        return;
                    }

                    const current = parseInt(String(line.qty), 10) || 1;
                    const next = current + delta;

                    if (next < 1) {
                        await wire.syncLineQuantity(index, 0);

                        return;
                    }

                    line.qty = next;
                    await wire.syncLineQuantity(index, next);
                },

                get cartSubtotal() {
                    return this.lines.reduce((sum, line) => sum + this.lineSubtotal(line), 0);
                },

                get appliedDiscountAmount() {
                    const subtotal = this.cartSubtotal;
                    const amountFromInput = this.parseRupiah(this.discountAmountInput);
                    const percentRaw = String(this.discountPercentInput).replace(',', '.').trim();
                    const percent = percentRaw !== '' && !Number.isNaN(parseFloat(percentRaw))
                        ? parseFloat(percentRaw)
                        : 0;

                    if (amountFromInput > 0) {
                        return Math.min(amountFromInput, subtotal);
                    }

                    if (percent > 0) {
                        const pct = Math.min(percent, 100);

                        return Math.min(Math.round(subtotal * pct / 100), subtotal);
                    }

                    return 0;
                },

                get appliedDiscountPercent() {
                    const subtotal = this.cartSubtotal;
                    const amountFromInput = this.parseRupiah(this.discountAmountInput);
                    const percentRaw = String(this.discountPercentInput).replace(',', '.').trim();
                    const percent = percentRaw !== '' && !Number.isNaN(parseFloat(percentRaw))
                        ? parseFloat(percentRaw)
                        : 0;

                    if (amountFromInput > 0) {
                        return subtotal > 0
                            ? Math.round((this.appliedDiscountAmount / subtotal) * 10000) / 100
                            : null;
                    }

                    if (percent > 0) {
                        return Math.min(percent, 100);
                    }

                    return null;
                },

                get grandTotal() {
                    return Math.max(0, this.cartSubtotal - this.appliedDiscountAmount);
                },

                onRupiahInput(model, event) {
                    const raw = event.target.value.replace(/\./g, '').replace(/\D/g, '');
                    this[model] = raw === '' ? '' : this.formatCurrency(raw);
                    event.target.value = this[model];
                },

                onLineDiscountInput(line, event) {
                    const raw = event.target.value.replace(/\./g, '').replace(/\D/g, '');
                    line.discountInput = raw === '' ? '' : this.formatCurrency(raw);
                    event.target.value = line.discountInput;
                },

                onPercentInput(event) {
                    const value = event.target.value.replace(/[^\d,.]/g, '');
                    this.discountPercentInput = value;
                    event.target.value = value;
                },

                async syncLineDiscount(wire, index) {
                    if (!this.lines[index]) {
                        return;
                    }

                    await wire.syncLineDiscount(index, this.lines[index].discountInput);
                },

                async syncTransactionDiscount(wire) {
                    await wire.syncTransactionDiscount(
                        this.discountPercentInput,
                        this.discountAmountInput,
                    );
                },

                async openCheckout(wire) {
                    if (this.checkoutLoading) {
                        return;
                    }

                    this.checkoutLoading = true;

                    try {
                        const payload = this.lines.map((line, index) => ({
                            index,
                            qty: parseInt(String(line.qty), 10) || 1,
                            discountInput: line.discountInput ?? '',
                        }));

                        await wire.prepareAndOpenCheckoutModal(
                            payload,
                            this.discountPercentInput,
                            this.discountAmountInput,
                        );
                    } finally {
                        this.checkoutLoading = false;
                    }
                },

                async clearDiscount(wire) {
                    this.discountPercentInput = '';
                    this.discountAmountInput = '';
                    await wire.clearDiscount();
                },
            };
        }
    </script>

    {{-- Script untuk handle printer --}}
    <script src="{{ asset('js/printer-thermal.js') }}"></script>

    {{-- Script untuk Layar Fullscreen --}}
    <script src="{{ asset('js/full-screen.js') }}"></script>

</x-filament-panels::page>