<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\JournalFailure;
use App\Models\User;

/** Daftar jurnal gagal dilihat dan dicoba ulang oleh yang berhak mengelola jurnal. */
class JournalFailurePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:JournalEntry');
    }

    public function view(User $user, JournalFailure $failure): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, JournalFailure $failure): bool
    {
        return $user->can('Update:JournalEntry');
    }

    public function delete(User $user, JournalFailure $failure): bool
    {
        return false;
    }
}
