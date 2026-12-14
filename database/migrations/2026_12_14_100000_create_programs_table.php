<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The programs the admin manages. `code` is stored UPPERCASE exactly like students.program
        // and never changes once created. Name and group heading are only labels.
        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('name', 100);
            $table->string('group_label', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Start with the programs that were in config/programs.php, so nothing changes for anyone.
        $order = 0;
        foreach ((array) config('programs.groups', []) as $group) {
            foreach ((array) ($group['programs'] ?? []) as $name) {
                DB::table('programs')->insertOrIgnore([
                    'code'        => strtoupper($name),
                    'name'        => $name,
                    'group_label' => $group['label'] ?? null,
                    'is_active'   => true,
                    'sort_order'  => $order++,
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('programs');
    }
};
