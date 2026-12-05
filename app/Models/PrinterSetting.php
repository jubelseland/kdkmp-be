<?php

namespace App\Models;

use Database\Factories\PrinterSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dasar halaman Pengaturan Printer per koperasi. Printer struk memakai Bluetooth saja, dan
 * printer yang dipilih tidak disimpan di sini: pairing Bluetooth hanya bisa dilakukan dari
 * browser, jadi diingat per perangkat.
 */
class PrinterSetting extends Model
{
    /** @use HasFactory<PrinterSettingFactory> */
    use HasFactory;

    protected $fillable = [
        'cooperative_id',
    ];

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }
}
