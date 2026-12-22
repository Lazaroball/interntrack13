<?php

/*
| Texts for the notices about blocks, course codes and stage dates: [title, message].
| Placeholders in {braces} are filled in automatically. Change the words, keep the {names}.
| To switch a notice off, delete its line.
*/

return [
    // ── Blocks and course codes ──
    'student.block_changed' => ['Your block changed', 'You are now in Block {block}{code_text}.'],
    'student.code_assigned' => ['Course code for your block', 'Your course code for {stage} is {code} ({program} Block {block}).'],
    'head.block_changed_by_admin' => ['Block changed by the admin', 'The admin moved {student} from {old} to Block {block}. Reason: {reason}'],
    'head.blocks_changed'   => ['Your blocks were updated', 'The admin updated the blocks of {program}: {blocks}.'],
    'head.programs_changed' => ['Your programs were updated', 'The admin changed your programs. You now handle: {programs}.'],
    'head.students_added'   => ['Students added to {program} Block {block}', '{count} student(s) were added to {program} Block {block}.'],
    'teacher.codes_changed'    => ['Your course codes were updated', 'The Program Head updated the course codes of {programs}. Open a student to see the code.'],
    'teacher.programs_changed' => ['Your programs were updated', 'The admin changed your programs. You now handle: {programs}.'],
    'teacher.students_added'   => ['New students in {program} Block {block}', '{count} student(s) were added to {program} Block {block}.'],

    // ── Daily Time Record (DTR) ──
    'dtr.submitted' => ['DTR to check: {student}', '{teacher} signed the {stage} DTR of {student}. Please check the hours.'],
    'dtr.returned'  => ['DTR returned: {student}', 'The {stage} DTR of {student} was returned. Reason: {reason}'],
    'dtr.validated' => ['Your hours were validated', 'Your {stage} Daily Time Record ({hours}) was checked and your hours are validated.'],

    // ── Stage dates set by the admin ──
    'coordinator.dates_changed' => ['Admin set the {stage} dates', 'The {stage} dates are now {start} to {end}. Your Requirements and Activities dates must stay inside them.'],
    'coordinator.dates_outside' => ['Your stage dates need fixing', '{label} ({kind}) is outside the admin\'s {stage} dates ({start} to {end}). Please change it.'],

    // ── Stage reminders (sent once each by the daily job) ──
    'student.stage_starting' => ['{stage} starts soon', '{stage} starts on {start}.'],
    'student.stage_ending'   => ['{stage} ends in {days} days', '{stage} ends on {end}. Finish and submit what is still missing.'],
    'student.stage_grace'    => ['Last day of the {stage} closing week', 'Today is the last day to finish {stage}. After today the stage is closed. Submit what is still missing.'],
    'student.stage_closed'   => ['{stage} is closed', '{stage} has closed and your record was archived. Nothing was deleted.'],
    'head.stage_ending'      => ['{stage} ends in {days} days', '{stage} ends on {end}. {open} student(s) of your program(s) have not finished.'],
    'head.stage_closed'      => ['{stage} closed', '{archived} finished student(s) were archived. {open} unfinished student(s) stay active.'],
    'head.no_block'          => ['Students without a block', '{count} student(s) in your program(s) have no block yet. Assign them on the Students page.'],
    'head.student_completed' => ['Student completed {stage}', '{student} ({program}) completed {stage}.'],
    'teacher.stage_ending'   => ['{stage} ends in {days} days', '{stage} ends on {end}.'],
    'teacher.stage_closed'   => ['{stage} closed', '{archived} finished student(s) were archived. {open} unfinished student(s) stay active.'],
    'coordinator.stage_closed' => ['{stage} closed', '{archived} finished student(s) were archived. {open} unfinished student(s) stay active.'],
    'supervisor.stage_ending'  => ['{stage} ends in {days} days', '{stage} ends on {end}.'],
    'supervisor.stage_closed'  => ['{stage} closed', '{stage} for {year} has closed.'],
    'cooperating.stage_ending' => ['{stage} ends in {days} days', '{stage} ends on {end}.'],
    'cooperating.stage_closed' => ['{stage} closed', '{stage} for {year} has closed.'],
];
