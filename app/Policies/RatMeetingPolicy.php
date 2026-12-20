<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\RatMeeting;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class RatMeetingPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:RatMeeting');
    }

    public function view(AuthUser $authUser, RatMeeting $ratMeeting): bool
    {
        return $authUser->can('View:RatMeeting');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:RatMeeting');
    }

    public function update(AuthUser $authUser, RatMeeting $ratMeeting): bool
    {
        return $authUser->can('Update:RatMeeting');
    }

    public function delete(AuthUser $authUser, RatMeeting $ratMeeting): bool
    {
        return $authUser->can('Delete:RatMeeting') && $ratMeeting->isDraft();
    }
}
