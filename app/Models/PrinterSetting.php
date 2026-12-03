<?php

namespace App\Models;

use Database\Factories\PrinterSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengaturan printer struk per koperasi. Printer Bluetooth yang dipilih tidak disimpan di sini:
 * pairing Bluetooth hanya bisa dilakukan dari browser, jadi diingat per perangkat.
 */
class PrinterSetting extends Model
{
    /** @use HasFactory<PrinterSettingFactory> */
    use HasFactory;

    public const METHOD_BLUETOOTH = 'bluetooth';

    public const METHOD_CABLE = 'cable';

    /**
     * @var array<string, string>
     */
    public const METHODS = [
        self::METHOD_BLUETOOTH => 'Bluetooth',
        self::METHOD_CABLE => 'Kabel (printer Windows)',
    ];

    protected $fillable = [
        'cooperative_id',
        'default_method',
        'cable_printer_name',
    ];

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Pengaturan koperasi, atau nilai bawaan bila belum pernah disimpan.
     */
    public static function forCooperative(?int $cooperativeId): self
    {
        $setting = $cooperativeId
            ? self::query()->where('cooperative_id', $cooperativeId)->first()
            : null;

        return $setting ?? new self([
            'cooperative_id' => $cooperativeId,
            'default_method' => self::METHOD_BLUETOOTH,
        ]);
    }

    public function usesBluetoothByDefault(): bool
    {
        return $this->default_method !== self::METHOD_CABLE;
    }

    public function cablePrinterName(): string
    {
        return filled($this->cable_printer_name)
            ? (string) $this->cable_printer_name
            : (string) config('pos.printer_name', 'POS-PRINTER');
    }
}
