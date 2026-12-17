<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Couriers\Pages\CreateCourier;
use App\Models\Cooperative;
use App\Models\User;
use App\Support\UploadHelper;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

it('membatasi jenis file pada setiap unggahan di panel', function (): void {
    $unrestricted = [];

    foreach (File::allFiles(app_path('Filament')) as $file) {
        $blocks = preg_split('/(?=FileUpload::make\()/', $file->getContents());

        foreach (array_slice($blocks, 1) as $block) {
            $chain = preg_split('/\n\s*(?=[A-Z]\w+::make\()/', $block)[0];

            if (! str_contains($chain, 'acceptedFileTypes(') || str_contains($chain, 'image/*') || str_contains($chain, 'svg')) {
                preg_match("/make\('([^']+)'/", $chain, $name);
                $unrestricted[] = $file->getRelativePathname().': '.($name[1] ?? '?');
            }
        }
    }

    expect($unrestricted)->toBe([]);
});

it('hanya menerima gambar raster dan PDF untuk KTP kurir', function (): void {
    Gate::before(fn (): bool => true);

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-unggah',
        'name' => 'Koperasi Unggah',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $this->actingAs(User::factory()->ops()->create(['status' => User::STATUS_APPROVED]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative);

    Livewire::test(CreateCourier::class)
        ->assertFormFieldExists('ktp', fn (FileUpload $field): bool => $field->getAcceptedFileTypes() === UploadHelper::IMAGE_AND_PDF_TYPES);
});

it('tidak menerima SVG untuk foto profil di panel', function (string $panelId): void {
    $component = Filament::getPanel($panelId)->getPlugin('filament-breezy')->getAvatarUploadComponent();

    expect($component->getAcceptedFileTypes())->toBe(UploadHelper::IMAGE_TYPES);
})->with(['admin', 'koperasi', 'ops', 'pimpinan', 'superadmin', 'superadmin-umum']);
