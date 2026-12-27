const connectButton = document.getElementById("connect-button");

if (connectButton) {
    connectButton.addEventListener("click", async () => {
        window.connectedPrinter = await getPrinter();
    });
}

// Pesan untuk kasir tanpa dialog browser, yang menghentikan alur sampai ditutup.
function notifyPrinter(status, title, body = "") {
    if (!window.FilamentNotification) {
        console.warn(title, body);
        return;
    }

    const notification = new window.FilamentNotification()
        .title(title)
        .body(body);

    notification[status]();
    notification.send();
}

// Status di bar atas kasir.
function announcePrinter(connected) {
    window.dispatchEvent(
        new CustomEvent("pos-printer", { detail: { connected } }),
    );
}

// fungsi ini untuk mencari jaringan printer bluetooth
async function getPrinter() {
    if (!navigator.bluetooth) {
        notifyPrinter(
            "danger",
            "Browser tidak mendukung printer Bluetooth",
            "Gunakan Chrome atau Edge lewat HTTPS atau localhost.",
        );
        return null;
    }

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

        device.addEventListener?.("gattserverdisconnected", () =>
            announcePrinter(false),
        );
        announcePrinter(true);

        rememberPrinter(device);
        notifyPrinter("success", "Printer tersambung", device.name ?? "");
        return device;
    } catch (e) {
        notifyPrinter(
            "danger",
            "Printer belum tersambung",
            "Nyalakan printer, lalu tekan tombol Printer dan pilih perangkatnya.",
        );
        console.error("Perangkat gagal tersambung:", e);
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

        // getPrinter() sudah menampilkan alasannya.
        if (!window.connectedPrinter) {
            return false;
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
        if (data.credit) {
            // Belanja kredit anggota: tidak ada uang diterima, tampilkan tagihannya.
            receipt += "================================\n";
            receipt += "\x1B\x61\x01"; // Perataan Tengah
            receipt += "\x1B\x21\x10"; // Text tebal dan besar
            receipt += "KREDIT\n";
            receipt += "\x1B\x21\x00"; // Normal text
            receipt += "\x1B\x61\x00"; // Kembalikan ke rata kiri
            receipt +=
                "Anggota: " +
                (data.credit.member_name || "") +
                (data.credit.member_number
                    ? " (" + data.credit.member_number + ")"
                    : "") +
                "\n";
            receipt += "Jatuh tempo: " + (data.credit.due_date || "-") + "\n";
            receipt +=
                formatRow(
                    "Total piutang",
                    "",
                    formatRibuan(data.credit.total_outstanding || 0),
                ) + "\n";
            receipt += "\n\nTtd anggota: ...............\n";
        } else {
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
        }
        receipt += "================================\n";
        receipt += "\x1B\x61\x01"; // Perataan Tengah
        receipt += "Terima Kasih!\n";
        receipt += "================================\n";
        receipt += "\x1B\x61\x00"; // Kembalikan ke rata kiri

        receipt += "\x1D\x56\x00"; // ESC/POS cut paper
        await sendChunks(characteristic, encoder.encode(receipt));

        announcePrinter(true);
        notifyPrinter("success", "Struk dikirim ke printer");
        return true;
    } catch (e) {
        console.error("Failed to print thermal", e);
        announcePrinter(false);
        notifyPrinter(
            "danger",
            "Struk gagal dicetak",
            "Pastikan printer menyala dan dekat, lalu cetak ulang.",
        );
        return false;
    }
}

window.printPosThermalReceipt = printThermalReceipt;

// Cetak laporan teks yang sudah disusun server (mis. rekap tutup kasir): judul di tengah, baris rata kiri.
async function printThermalReport(data) {
    try {
        if (!window.connectedPrinter) {
            window.connectedPrinter = await getPrinter();
        }

        if (!window.connectedPrinter) {
            return false;
        }

        const server = await window.connectedPrinter.gatt.connect();
        const characteristic = await getPrinterCharacteristic(server);

        let text = "\x1B\x40"; // Reset printer
        text += "\x1B\x61\x01"; // Perataan Tengah
        text += "\x1B\x21\x08"; // Tebal
        text += (data.title || "") + "\n";
        text += "\x1B\x21\x00"; // Normal
        text += (data.store || "") + "\n";
        text += "================================\n";
        text += "\x1B\x61\x00"; // Rata kiri
        (data.lines || []).forEach((line) => {
            text += line + "\n";
        });
        text += "\n\n\n";
        text += "\x1D\x56\x00"; // Potong kertas
        text = text.repeat(Math.max(1, data.copies || 1)); // Nota titip dicetak dua lembar

        await sendChunks(characteristic, new TextEncoder().encode(text));

        announcePrinter(true);
        notifyPrinter("success", "Dikirim ke printer", data.title || "");
        return true;
    } catch (e) {
        console.error("Failed to print report", e);
        announcePrinter(false);
        notifyPrinter(
            "danger",
            "Gagal dicetak",
            "Pastikan printer menyala dan dekat, lalu cetak ulang.",
        );
        return false;
    }
}

window.printPosThermalReport = printThermalReport;

// Label barang titipan: nama, harga, dan barcode CODE128 yang bisa dipindai kasir.
// Tiap label { name, price, code, copies }.
async function printThermalLabels(labels) {
    const items = (labels || []).filter((label) => label.code && label.copies > 0);

    if (items.length === 0) {
        notifyPrinter("warning", "Tidak ada label yang dicetak", "Isi jumlah lembarnya dulu.");
        return false;
    }

    try {
        window.connectedPrinter ??= await getPrinter();

        if (!window.connectedPrinter) {
            return false;
        }

        const server = await window.connectedPrinter.gatt.connect();
        const characteristic = await getPrinterCharacteristic(server);

        for (const label of items) {
            const one = new TextEncoder().encode(labelText(label));

            for (let copy = 0; copy < Math.min(200, label.copies); copy++) {
                await sendChunks(characteristic, one);
            }
        }

        announcePrinter(true);
        notifyPrinter("success", "Label dikirim ke printer");
        return true;
    } catch (e) {
        console.error("Failed to print labels", e);
        announcePrinter(false);
        notifyPrinter(
            "danger",
            "Label gagal dicetak",
            "Pastikan printer menyala dan dekat, lalu cetak ulang.",
        );
        return false;
    }
}

function labelText(label) {
    // Kertas 58 mm muat 384 titik; kode yang panjang memakai garis lebih tipis.
    const width = (label.code.length + 3) * 11 * 2 + 4 <= 384 ? 2 : 1;
    const data = "{B" + label.code.replaceAll("{", "{{");

    return (
        "\x1B\x40" + // Reset printer
        "\x1B\x61\x01" + // Rata tengah
        label.name + "\n" +
        "\x1B\x21\x08" + label.price + "\n" + "\x1B\x21\x00" +
        "\x1D\x68\x50" + // Tinggi barcode 80 titik
        "\x1D\x77" + String.fromCharCode(width) +
        "\x1D\x48\x02" + // Angka di bawah barcode
        "\x1D\x6B\x49" + String.fromCharCode(data.length) + data +
        "\n\n\n"
    );
}

window.printPosThermalLabels = printThermalLabels;

document.addEventListener("livewire:init", () => {
    Livewire.on("doPrintReport", async (...payload) => {
        const data = payload && payload.length === 1 ? payload[0] : payload;
        await printThermalReport(data.report ?? data);
    });
});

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
    let nameLines = name.match(new RegExp(".{1," + nameWidth + "}", "g")) || [""];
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

const PRINTER_NAME_KEY = "pos-bluetooth-printer";
const PRINTER_ID_KEY = "pos-bluetooth-printer-id";

function rememberPrinter(device) {
    try {
        localStorage.setItem(PRINTER_NAME_KEY, device.name ?? "Printer Bluetooth");
        localStorage.setItem(PRINTER_ID_KEY, device.id ?? "");
    } catch (e) {}
}

function forgetPrinter() {
    try {
        localStorage.removeItem(PRINTER_NAME_KEY);
        localStorage.removeItem(PRINTER_ID_KEY);
    } catch (e) {}
    window.connectedPrinter = null;
    announcePrinter(false);
}

// Menyambung ulang printer yang pernah diizinkan tanpa dialog pemilihan (setelah halaman dimuat ulang).
// Hanya jalan di browser yang mendukung navigator.bluetooth.getDevices(); bila gagal, kasir cukup
// menekan tombol Printer. Mengembalikan perangkat yang tersambung, atau null.
let restoreInFlight = null;

// Pemanggilan bersamaan (skrip dan halaman) berbagi satu proses agar watchAdvertisements tidak ganda.
function restorePrinter() {
    restoreInFlight ??= restorePrinterOnce().finally(() => {
        restoreInFlight = null;
    });

    return restoreInFlight;
}

async function restorePrinterOnce() {
    if (window.connectedPrinter?.gatt?.connected) {
        return window.connectedPrinter;
    }

    if (!navigator.bluetooth || typeof navigator.bluetooth.getDevices !== "function") {
        console.info("Browser belum mendukung sambung ulang otomatis (getDevices).");
        return null;
    }

    const savedId = localStorage.getItem(PRINTER_ID_KEY);
    const savedName = localStorage.getItem(PRINTER_NAME_KEY);

    if (!savedId && !savedName) {
        return null;
    }

    try {
        const devices = await navigator.bluetooth.getDevices();
        const device =
            devices.find((item) => savedId && item.id === savedId) ??
            devices.find((item) => savedName && item.name === savedName);

        if (!device) {
            console.info("Printer tersimpan belum diizinkan ulang oleh browser.", devices.length);
            return null;
        }

        const connected =
            (await connectQuietly(device)) ?? (await connectWhenAdvertising(device));

        if (!connected) {
            return null;
        }

        device.addEventListener?.("gattserverdisconnected", () =>
            announcePrinter(false),
        );
        window.connectedPrinter = device;
        announcePrinter(true);

        return device;
    } catch (e) {
        console.warn("Printer belum bisa disambung ulang otomatis", e);
        return null;
    }
}

// Langsung menyambung ke GATT; gagal bila printer belum terdeteksi browser.
async function connectQuietly(device) {
    try {
        await Promise.race([
            device.gatt.connect(),
            new Promise((_, reject) =>
                setTimeout(() => reject(new Error("timeout")), 6000),
            ),
        ]);

        return device;
    } catch (e) {
        return null;
    }
}

// Cadangan: tunggu printer memancarkan sinyal (advertisement), baru menyambung.
async function connectWhenAdvertising(device) {
    if (typeof device.watchAdvertisements !== "function") {
        return null;
    }

    const abort = new AbortController();

    try {
        const seen = new Promise((resolve, reject) => {
            device.addEventListener("advertisementreceived", resolve, { once: true });
            setTimeout(() => reject(new Error("tidak terdeteksi")), 15000);
        });

        await device.watchAdvertisements({ signal: abort.signal });
        await seen;
        abort.abort();

        return await connectQuietly(device);
    } catch (e) {
        abort.abort();
        console.info("Printer tidak memancarkan sinyal:", e.message);

        return null;
    }
}

window.restorePrinter = restorePrinter;
window.forgetPrinter = forgetPrinter;
window.getPrinter = getPrinter;

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", restorePrinter);
} else {
    restorePrinter();
}
