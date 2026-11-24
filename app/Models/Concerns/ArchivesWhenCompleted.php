<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Automatic archive for a student who finished Field Study or Internship.
 * Same fields the admin archive uses, so the Student Records page shows them as usual.
 */
trait ArchivesWhenCompleted
{
    public function archiveAutomatically(string $reason): void
    {
        if ($this->archived_at !== null) {
            return;
        }

        $user = $this->user;

        DB::transaction(function () use ($reason, $user) {
            $this->forceFill([
                'archived_at'                => now(),
                'archived_by'                => null,            // done by the system
                'archive_reason'             => $reason,
                'archive_remarks'            => 'Archived automatically.',
                'archive_batch'              => null,
                'user_status_before_archive' => $user ? (bool) $user->status : null,
            ])->save();

            // Disable the login. EnsureStudentNotArchived also ends open sessions.
            $user?->update(['status' => false]);
        });
    }
}