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

                bootstrap(wire) {
                    // Re-sync baris keranjang setiap kali order_items di server berubah
                    // (mis. qty +/- lewat Livewire) agar subtotal Alpine tidak basi.
                    wire.$watch('order_items', (items) => {
                        this.lines = this.mapLines(items);
                    });
                },

                mapLines(items) {
                    return (items || []).map((item, index) => {
                        const disc = parseFloat(item.discount_per_item ?? 0) || 0;

                        return {
                            index,
                            price: parseFloat(item.price ?? 0) || 0,
                            qty: parseInt(item.quantity ?? 0, 10) || 0,
                            discountInput: disc > 0 ? this.formatCurrency(String(Math.round(disc))) : '',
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

                async syncAllPricing(wire) {
                    for (let i = 0; i < this.lines.length; i++) {
                        await wire.syncLineDiscount(i, this.lines[i].discountInput);
                    }

                    await this.syncTransactionDiscount(wire);
                },

                async openCheckout(wire) {
                    await this.syncAllPricing(wire);
                    await wire.openCheckoutModal();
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