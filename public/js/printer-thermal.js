const connectButton = document.getElementById("connect-button");

if (connectButton) {
    connectButton.addEventListener("click", async () => {
        window.connectedPrinter = await getPrinter();

        if (window.connectedPrinter) {
            console.log("Berhasil menyambungkan ke printer.");
        } else {
            console.error("Gagal menyambungkan ke printer.");
        }
    });
}

// fungsi ini untuk mencari jaringan printer bluetooth
async function getPrinter() {
    try {
        const device = await navigator.bluetooth.requestDevice({
            filters: [
                {
                    namePrefix: "RPP",
                },
                {
                    namePrefix: "Thermal",
                },
                {
                    namePrefix: "POS",
                },
            ],
            optionalServices: [
                "000018f0-0000-1000-8000-00805f9b34fb",
                "0000fff0-0000-1000-8000-00805f9b34fb",
                "0000ffe0-0000-1000-8000-00805f9b34fb",
            ],
        });

        // Status di bar atas kasir.
        const announce = (connected) =>
            window.dispatchEvent(
                new CustomEvent("pos-printer", { detail: { connected } }),
            );
        device.addEventListener?.("gattserverdisconnected", () => announce(false));
        announce(true);

        alert("Perangkat berhasil tersambung: " + device.name);
        return device;
    } catch (e) {
        alert("Perangkat gagal tersambung");
        console.error("Perangkat gagal tersambung, Erorr :", e);
        return null;
    }
}

document.addEventListener("livewire:init", () => {
    Livewire.on("doPrintReceipt", async (...payload) => {
        const data = payload && payload.length === 1 ? payload[0] : payload;
        await printThermalReceipt(data);
    });
});

// Fungsi ini untuk mencetak struk
async function printThermalReceipt(data) {
    try {
        if (!window.connectedPrinter) {
            window.connectedPrinter = await getPrinter();
        }

        console.log("Menyambungkan ke printer...");
        const server = await window.connectedPrinter.gatt.connect();
        const characteristic = await getPrinterCharacteristic(server);

        console.log("Printer siap, mengirim struk...");

        const encoder = new TextEncoder();

        let receipt = "\x1B\x40"; // Reset printer
        receipt += "\x1B\x61\x01"; // Perataan Tengah
        receipt += "\x1B\x21\x10"; // Text tebal dan besar
        receipt +=
            (data.store && data.store.name ? data.store.name : "") + "\n";
        receipt += "\x1B\x21\x00"; // Normal text
        receipt +=
            (data.store && data.store.address ? data.store.address : "") + "\n";
        receipt +=
            "Telp: " +
            (data.store && data.store.phone ? data.store.phone : "") +
            "\n";
        receipt += "================================\n";
        receipt += "\x1B\x61\x00"; // Kembalikan ke rata kiri

        // Detail Transaksi
        receipt += "Nama Kasir: " + (data.name_kasir || "") + "\n";
        receipt +=
            "Kode Transaksi: " +
            (data.order && data.order.transaction_number
                ? data.order.transaction_number
                : "") +
            "\n";
        receipt +=
            "Pembayaran: " +
            (data.order &&
            data.order.payment_method &&
            data.order.payment_method.name
                ? data.order.payment_method.name
                : "-") +
            "\n";
        receipt += "Tanggal: " + (data.date || "") + "\n";
        receipt += "================================\n";
        receipt += formatRow("Nama Barang", "Qty", "Harga") + "\n";
        receipt += "--------------------------------\n";

        (data.items || []).forEach((item) => {
            const name =
                item.product_name || (item.product && item.product.name) || "";
            const qty = item.quantity || 0;
            const gross = Number(item.unit_price || 0);
            const disc = Number(item.discount_per_item || 0);
            const netUnit = Math.max(0, gross - disc);
            receipt += formatRow(name, qty, formatRibuan(netUnit)) + "\n";
        });

        receipt += "--------------------------------\n";
        const subtotalVal =
            data.order && data.order.subtotal != null
                ? data.order.subtotal
                : data.order && data.order.total_amount
                  ? data.order.total_amount
                  : 0;
        receipt += formatRow("Subtotal", "", formatRibuan(subtotalVal)) + "\n";
        const discVal =
            data.order && data.order.discount_amount
                ? Number(data.order.discount_amount)
                : 0;
        if (discVal > 0) {
            receipt +=
                formatRow("Diskon", "", "-" + formatRibuan(discVal)) + "\n";
        }
        receipt +=
            formatRow(
                "Total",
                "",
                formatRibuan(
                    data.order && data.order.total_amount
                        ? data.order.total_amount
                        : 0,
                ),
            ) + "\n";
        receipt +=
            formatRow(
                "Nominal Bayar",
                "",
                formatRibuan(
                    data.order && data.order.cash_received
                        ? data.order.cash_received
                        : 0,
                ),
            ) + "\n";
        receipt +=
            formatRow(
                "Kembalian",
                "",
                formatRibuan(
                    data.order && data.order.change_amount
                        ? data.order.change_amount
                        : 0,
                ),
            ) + "\n";
        receipt += "================================\n";
        receipt += "\x1B\x61\x01"; // Perataan Tengah
        receipt += "Terima Kasih!\n";
        receipt += "================================\n";
        receipt += "\x1B\x61\x00"; // Kembalikan ke rata kiri

        receipt += "\x1D\x56\x00"; // ESC/POS cut paper
        await sendChunks(characteristic, encoder.encode(receipt));

        console.log("Sukses mencetak struk");
    } catch (e) {
        console.error("Failed to print thermal", e);
    }
}

window.printPosThermalReceipt = printThermalReceipt;

//  Fungsi untuk Mengirim Data dalam Potongan Kecil agar tidak ada batasan print
async function sendChunks(characteristic, data) {
    const chunkSize = 180; // BLE limit
    let offset = 0;

    while (offset < data.length) {
        let chunk = data.slice(offset, offset + chunkSize);
        await characteristic.writeValue(chunk);
        offset += chunkSize;
    }
}

function formatRibuan(number) {
    return Number(number ?? 0).toLocaleString("id-ID");
}

//  Fungsi untuk Format Teks agar Rapi
function formatRow(name, qty, price) {
    const nameWidth = 16,
        qtyWidth = 6,
        priceWidth = 10;
    let nameLines = name.match(new RegExp(".{1," + nameWidth + "}", "g")) || [];
    let output = "";

    for (let i = 0; i < nameLines.length - 1; i++) {
        output += nameLines[i].padEnd(32) + "\n";
    }

    let lastLine = nameLines[nameLines.length - 1].padEnd(nameWidth);
    qty = (qty ?? 0).toString().padStart(qtyWidth);
    price = (price ?? "").toString().padStart(priceWidth);
    output += lastLine + qty + price;

    return output;
}

async function getPrinterCharacteristic(server) {
    const pairs = [
        {
            service: "000018f0-0000-1000-8000-00805f9b34fb",
            characteristic: "00002af1-0000-1000-8000-00805f9b34fb",
        },
        {
            service: "0000fff0-0000-1000-8000-00805f9b34fb",
            characteristic: "0000fff1-0000-1000-8000-00805f9b34fb",
        },
        {
            service: "0000ffe0-0000-1000-8000-00805f9b34fb",
            characteristic: "0000ffe1-0000-1000-8000-00805f9b34fb",
        },
    ];
    for (const p of pairs) {
        try {
            const service = await server.getPrimaryService(p.service);
            const characteristic = await service.getCharacteristic(
                p.characteristic,
            );
            return characteristic;
        } catch (e) {}
    }
    throw new Error("Characteristic not found for known services");
}
