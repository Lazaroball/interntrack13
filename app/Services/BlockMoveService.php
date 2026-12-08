<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\ProgramBlock;
use App\Models\Student;
use App\Models\StudentBlockChange;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Move a student to another block of the SAME program.
 *
 * - Program Head: free until the student is accepted in the current stage, then locked.
 * - Admin: can always move a student, and MUST give a reason once the student is accepted.
 * Every move is saved in student_block_changes and in the activity log.
 */
class BlockMoveService
{
    /** @throws RuntimeException with a message that is safe to show */
    public function move(Student $student, string $newBlock, User $by, ?string $reason = null): bool
    {
        $newBlock = strtoupper(trim($newBlock));
        $reason   = $reason !== null ? trim($reason) : null;
        $isAdmin  = $by->role === 'admin';

        if (! ProgramBlock::has((string) $student->program, $newBlock)) {
            throw new RuntimeException("Block {$newBlock} is not a block of {$student->program}.");
        }

        $old = $student->block;

        if ($old === $newBlock) {
            return false;   // nothing to do
        }

        if ($student->block_locked) {
            if (! $isAdmin) {
                throw new RuntimeException("{$student->student_number} is already accepted, so the block is locked. Ask the admin to change it.");
            }
            if ($reason === null || $reason === '') {
                throw new RuntimeException('A reason is required to change the block of an accepted student.');
            }
        }

        DB::transaction(function () use ($student, $old, $newBlock, $by, $isAdmin, $reason) {
            $student->forceFill(['block' => $newBlock])->save();

            StudentBlockChange::create([
                'student_id' => $student->id,
                'old_block'  => $old,
                'new_block'  => $newBlock,
                'changed_by' => $by->id,
                'by_admin'   => $isAdmin,
                'reason'     => $reason !== '' ? $reason : null,
            ]);

            ActivityLog::record(
                'update',
                'Student Block',
                "{$student->student_number} moved from " . ($old ? "Block {$old}" : 'no block') . " to Block {$newBlock}"
                    . ($reason ? " ({$reason})" : '') . '.',
                $student
            );
        });

        return true;
    }

    /**
     * Move many students. Returns [moved count, [error message, ...]].
     * Failures of one student never stop the others.
     *
     * @param iterable<Student> $students
     */
    public function moveMany(iterable $students, string $newBlock, User $by, ?string $reason = null): array
    {
        $moved  = 0;
        $errors = [];

        foreach ($students as $student) {
            try {
                if ($this->move($student, $newBlock, $by, $reason)) {
                    $moved++;
                }
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }

        return [$moved, $errors];
    }
}
