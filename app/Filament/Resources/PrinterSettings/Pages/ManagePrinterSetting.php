<?php

namespace App\Filament\Resources\PrinterSettings\Pages;

use App\Filament\Resources\PrinterSettings\PrinterSettingResource;
use App\Models\PrinterSetting;
use App\Services\DirectPrintService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;

/**
 * Setelan printer hanya satu per koperasi. Sambungan Bluetooth dibuat di browser perangkat
 * yang dipakai, sedangkan cara cetak bawaan dan nama printer kabel disimpan di database.
 *
 * @property-read Schema $form
 */
class ManagePrinterSetting extends Page
{
    protected static string $resource = PrinterSettingResource::class;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(PrinterSetting::forCooperative(Filament::getTenant()?->getKey())->attributesToArray());
    }

    public function getTitle(): string|Htmlable
    {
        return 'Pengaturan Printer';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Hubungkan printer struk dan coba cetak sebelum dipakai di kasir.';
    }

    /**
     * @return array<NavigationItem|NavigationGroup>
     */
    public function getSubNavigation(): array
    {
        $cluster = static::getCluster();

        return $cluster ? $this->generateNavigationItems($cluster::getClusteredComponents()) : [];
    }

    public function form(Schema $schema): Schema
    {
        return PrinterSettingResource::form($schema)
            ->statePath('data')
            ->disabled(fn (): bool => ! $this->canSave());
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.printer-settings.bluetooth-panel'),
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Simpan')
                            ->submit('save')
                            ->keyBindings(['mod+s'])
                            ->visible(fn (): bool => $this->canSave()),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless($this->canSave(), 403);

        $data = Arr::except($this->form->getState(), ['cooperative_id']);

        PrinterSetting::query()->updateOrCreate(
            ['cooperative_id' => Filament::getTenant()->getKey()],
            $data,
        );

        Notification::make()
            ->title('Pengaturan printer tersimpan')
            ->success()
            ->send();
    }

    /**
     * Mencetak struk contoh lewat printer Windows memakai nama pada formulir (belum perlu disimpan).
     */
    public function testCable(): void
    {
        $name = trim((string) ($this->data['cable_printer_name'] ?? ''));

        app(DirectPrintService::class)->printTest($name !== '' ? $name : null);
    }

    protected function canSave(): bool
    {
        $setting = PrinterSetting::query()
            ->where('cooperative_id', Filament::getTenant()?->getKey())
            ->first();

        return $setting
            ? PrinterSettingResource::canEdit($setting)
            : PrinterSettingResource::canCreate();
    }
}
