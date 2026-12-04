/*
 * Hitungan harga kasir offline. Aturannya sama dengan ProductUnit::effectivePrice() dan
 * Pos::resolveDiscountFromInputs() di server; tests/Feature/PosOfflineMathTest.php menjaga keduanya tetap sama.
 * Hanya fungsi murni tanpa akses DOM, jadi bisa dijalankan di browser maupun Node.
 */
(function (root) {
    function roundTo(value, decimals) {
        const factor = Math.pow(10, decimals);

        return Math.round((value + Number.EPSILON) * factor) / factor;
    }

    // Tier grosir dengan min_quantity tertinggi yang masih <= qty, selain itu harga tetap satuan.
    // Harga anggota dipakai bila anggota dipilih dan harga anggotanya diisi (sama dengan ProductUnit::effectivePrice).
    function effectivePrice(unit, quantity, isMember = false) {
        const tier = (unit.tiers || [])
            .filter((item) => item.min_quantity <= quantity)
            .sort((a, b) => b.min_quantity - a.min_quantity)[0];

        if (tier) {
            return Math.max(0, Number(isMember && tier.member_price != null ? tier.member_price : tier.price));
        }

        return Math.max(0, Number(isMember && unit.member_selling_price != null ? unit.member_selling_price : unit.selling_price));
    }

    function parseRupiah(value) {
        const digits = String(value ?? "").replace(/[^\d]/g, "");

        return digits === "" ? 0 : Number(digits);
    }

    // Nominal diskon mengalahkan persen, seperti di server.
    function cartTotals(lines, percentInput, amountInput) {
        const subtotal = lines.reduce((sum, line) => sum + Number(line.unit_price) * Number(line.quantity), 0);
        const amount = parseRupiah(amountInput);
        const percentRaw = String(percentInput ?? "").trim().replace(",", ".");
        const percent = percentRaw !== "" && !isNaN(percentRaw) ? Number(percentRaw) : 0;

        let discountAmount = 0;
        let discountPercentage = null;

        if (amount > 0) {
            discountAmount = Math.min(amount, subtotal);
            discountPercentage = subtotal > 0 ? roundTo((discountAmount / subtotal) * 100, 2) : null;
        } else if (percent > 0) {
            discountPercentage = Math.min(percent, 100);
            discountAmount = Math.min(roundTo((subtotal * discountPercentage) / 100, 0), subtotal);
        }

        return {
            subtotal,
            discountAmount,
            discountPercentage,
            grandTotal: Math.max(0, subtotal - discountAmount),
        };
    }

    const api = { effectivePrice, parseRupiah, cartTotals };

    if (typeof module !== "undefined" && module.exports) {
        module.exports = api;
    }

    root.PosOfflineMath = api;
})(typeof window !== "undefined" ? window : globalThis);
