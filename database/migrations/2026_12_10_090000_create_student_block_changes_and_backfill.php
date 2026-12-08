<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_block_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->string('old_block', 20)->nullable();
            $t->string('new_block', 20);
            $t->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('by_admin')->default(false);
            $t->string('reason', 255)->nullable();
            $t->timestamps();

            $t->index(['student_id', 'created_at']);
        });

        // Old students typed their own block (1 to 10). Keep it only when it matches a block the admin
        // created for the student's program. Anything else is cleared so the Program Head assigns it
        // (a wrong guess is worse than a blank).
        $valid = DB::table('program_blocks')->get()->map(fn ($b) => $b->program . '|' . $b->name)->flip();

        DB::table('students')->select('id', 'program', 'block')->orderBy('id')->chunkById(500, function ($rows) use ($valid) {
            foreach ($rows as $s) {
                if ($s->block === null || $s->block === '') {
                    continue;
                }

                $block = strtoupper(trim((string) $s->block));

                if ($valid->has($s->program . '|' . $block)) {
                    if ($block !== $s->block) {
                        DB::table('students')->where('id', $s->id)->update(['block' => $block]);
                    }
                } else {
                    DB::table('students')->where('id', $s->id)->update(['block' => null]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_block_changes');
    }
};
