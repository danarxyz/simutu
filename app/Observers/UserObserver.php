<?php

namespace App\Observers;

use App\Models\Unit;
use App\Models\User;

class UserObserver
{
    public function deleted(User $user): void
    {
        Unit::where('pic_user_id', $user->id)->update(['pic_user_id' => null]);
    }
}
