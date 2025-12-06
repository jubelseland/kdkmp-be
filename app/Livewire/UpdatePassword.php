<?php

namespace App\Livewire;

use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Jeffgreco13\FilamentBreezy\Livewire\MyProfileComponent;

class UpdatePassword extends MyProfileComponent
{
  protected string $view = 'filament-breezy::livewire.update-password';

  public ?array $data = [];

  public $user;

  public static $sort = 20;

  public function mount(): void
  {
    $this->user = Filament::getCurrentOrDefaultPanel()->auth()->user();
  }

  public function form(Schema $schema): Schema
  {
    return $schema
      ->components([
        TextInput::make('current_password')
          ->label(__('filament-breezy::default.password_confirm.current_password'))
          ->required()
          ->password()
          ->rule('current_password')
          ->visible(filament('filament-breezy')->getPasswordUpdateRequiresCurrent()),
        TextInput::make('new_password')
          ->label(__('filament-breezy::default.fields.new_password'))
          ->password()
          ->rules(filament('filament-breezy')->getPasswordUpdateRules())
          ->required(),
        TextInput::make('new_password_confirmation')
          ->label(__('filament-breezy::default.fields.new_password_confirmation'))
          ->password()
          ->same('new_password')
          ->required(),
      ])
      ->statePath('data');
  }

  public function submit(): void
  {
    $data = collect($this->form->getState())->only('new_password')->all();

    try {
      // Fix: Karena User model punya cast 'hashed', kita tidak perlu Hash::make()
      // Laravel akan otomatis hash password karena cast 'hashed'
      // Gunakan updateQuietly() untuk bypass events dan pastikan save ke database
      $updated = $this->user->updateQuietly([
        'password' => $data['new_password'], // Biarkan cast 'hashed' yang handle hashing
        'remember_token' => Str::random(60),
      ]);

      // Refresh model untuk memastikan data ter-update
      $this->user->refresh();

      session()->forget('password_hash_' . Auth::getDefaultDriver());
      $this->reset(['data']);

      Notification::make()
        ->success()
        ->title(__('filament-breezy::default.profile.password.notify'))
        ->send();
    } catch (\Exception $e) {
      // Log error untuk debugging jika terjadi masalah
      Log::error('UpdatePassword: Failed to update password', [
        'user_id' => $this->user->id ?? 'unknown',
        'error' => $e->getMessage(),
      ]);

      Notification::make()
        ->danger()
        ->title('Gagal memperbarui password')
        ->body('Terjadi kesalahan saat memperbarui password. Silakan coba lagi.')
        ->send();
    }
  }
}
