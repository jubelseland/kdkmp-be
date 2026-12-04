<?php

namespace App\Filament\Resources\DeliverySettings\Pages;

use App\Filament\Resources\DeliverySettings\DeliverySettingResource;
use App\Models\DeliverySetting;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;

/**
 * Setelan ongkos kirim hanya satu per koperasi, jadi halamannya langsung berupa formulir:
 * dibuat saat pertama kali disimpan, sesudahnya diperbarui.
 *
 * @property-read Schema $form
 */
class ManageDeliverySetting extends Page
{
    protected static string $resource = DeliverySettingResource::class;

    /** Kolom rupiah diisi bilangan bulat karena masukan bertopeng tidak memakai desimal. */
    private const RUPIAH_FIELDS = ['price_per_km', 'minimum_fee', 'additional_fee'];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $setting = $this->currentSetting();

        if (! $setting) {
            $this->form->fill();

            return;
        }

        $state = $setting->attributesToArray();

        foreach (self::RUPIAH_FIELDS as $field) {
            $state[$field] = (int) round((float) $state[$field]);
        }

        $this->form->fill($state);
    }

    public function getTitle(): string|Htmlable
    {
        return static::getResource()::getNavigationLabel();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->currentSetting()
            ? null
            : 'Belum pernah disimpan, sehingga ongkos kirim pesanan online masih Rp0.';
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
        return DeliverySettingResource::form($schema)
            ->statePath('data')
            ->disabled(fn (): bool => ! $this->canSave());
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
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

        DeliverySetting::query()->updateOrCreate(
            ['cooperative_id' => Filament::getTenant()->getKey()],
            $data,
        );

        Notification::make()
            ->title('Ongkos kirim tersimpan')
            ->success()
            ->send();
    }

    protected function canSave(): bool
    {
        $setting = $this->currentSetting();

        return $setting
            ? DeliverySettingResource::canEdit($setting)
            : DeliverySettingResource::canCreate();
    }

    protected function currentSetting(): ?DeliverySetting
    {
        $tenant = Filament::getTenant();

        return $tenant
            ? DeliverySetting::query()->where('cooperative_id', $tenant->getKey())->first()
            : null;
    }
}
