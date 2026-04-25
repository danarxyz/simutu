<?php

namespace App\Observers;

use App\Models\RevisionRequest;
use Illuminate\Support\Facades\Auth;

class RevisionRequestObserver
{
    public function updated(RevisionRequest $revisionRequest): void
    {
        if ($revisionRequest->wasChanged('status') && $revisionRequest->status === 'approved') {
            $revisionRequest->submissionPeriod->update([
                'is_open' => true,
                'opened_at' => now(),
                'opened_by' => Auth::id(),
                'open_reason' => $revisionRequest->admin_note,
            ]);
        }
    }
}
