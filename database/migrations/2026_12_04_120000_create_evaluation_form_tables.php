<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Editable Internship evaluation form.
 *
 *  evaluation_form_versions  one row per form (draft or published). The newest published one is used for new evaluations.
 *  evaluation_form_areas     the areas of a version (title, order, max score per question)
 *  evaluation_form_criteria  the questions of an area (text, order)
 *  evaluation_scores         one row per answered question of an evaluation
 *  evaluations.evaluation_form_version_id  the version an evaluation was graded with
 *
 * The current 27-question form (config/evaluation_form.php) becomes version 1, and
 * every existing criterion_N_score is copied into evaluation_scores. The old
 * criterion_N_score columns are left in place (unused) so nothing is lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluation_form_versions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('status', 20)->default('draft'); // draft | published
            $t->timestamp('published_at')->nullable();
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('based_on_id')->nullable()->constrained('evaluation_form_versions')->nullOnDelete();
            $t->timestamps();

            $t->index(['status', 'published_at']);
        });

        Schema::create('evaluation_form_areas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evaluation_form_version_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->unsignedInteger('sort_order')->default(0);
            $t->decimal('max_score', 6, 2); // max score of EACH question in this area
            $t->timestamps();
        });

        Schema::create('evaluation_form_criteria', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evaluation_form_area_id')->constrained()->cascadeOnDelete();
            $t->text('text');
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('evaluation_scores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evaluation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('evaluation_form_criterion_id')->constrained('evaluation_form_criteria')->restrictOnDelete();
            $t->decimal('score', 6, 2);
            $t->timestamps();

            $t->unique(['evaluation_id', 'evaluation_form_criterion_id'], 'evaluation_scores_unique');
        });

        Schema::table('evaluations', function (Blueprint $t) {
            $t->foreignId('evaluation_form_version_id')->nullable()->after('deployment_id')
                ->constrained('evaluation_form_versions')->nullOnDelete();
        });

        $this->seedVersionOne();
    }

    /** Version 1 = the current form, with every saved score copied over. */
    private function seedVersionOne(): void
    {
        $areas = config('evaluation_form.areas', []);

        if (empty($areas)) {
            return;
        }

        $now = now();

        $versionId = DB::table('evaluation_form_versions')->insertGetId([
            'name'         => 'Teaching Skills and Competencies of a Student Teacher',
            'status'       => 'published',
            'published_at' => $now,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        $criterionIdByNumber = [];

        foreach (array_values($areas) as $i => $area) {
            $areaId = DB::table('evaluation_form_areas')->insertGetId([
                'evaluation_form_version_id' => $versionId,
                'title'                      => $area['title'],
                'sort_order'                 => $i + 1,
                'max_score'                  => $area['max'],
                'created_at'                 => $now,
                'updated_at'                 => $now,
            ]);

            $order = 0;
            foreach ($area['criteria'] as $number => $text) {
                $criterionIdByNumber[$number] = DB::table('evaluation_form_criteria')->insertGetId([
                    'evaluation_form_area_id' => $areaId,
                    'text'                    => $text,
                    'sort_order'              => ++$order,
                    'created_at'              => $now,
                    'updated_at'              => $now,
                ]);
            }
        }

        DB::table('evaluations')->update(['evaluation_form_version_id' => $versionId]);

        $columns = collect($criterionIdByNumber)->keys()
            ->map(fn ($n) => "criterion_{$n}_score")
            ->filter(fn ($c) => Schema::hasColumn('evaluations', $c))
            ->values()
            ->all();

        if (empty($columns)) {
            return;
        }

        DB::table('evaluations')->select(array_merge(['id'], $columns))->orderBy('id')
            ->chunk(200, function ($rows) use ($criterionIdByNumber, $now) {
                $insert = [];

                foreach ($rows as $row) {
                    foreach ($criterionIdByNumber as $number => $criterionId) {
                        $value = $row->{"criterion_{$number}_score"} ?? null;

                        if ($value !== null) {
                            $insert[] = [
                                'evaluation_id'                => $row->id,
                                'evaluation_form_criterion_id' => $criterionId,
                                'score'                        => $value,
                                'created_at'                   => $now,
                                'updated_at'                   => $now,
                            ];
                        }
                    }
                }

                foreach (array_chunk($insert, 500) as $part) {
                    DB::table('evaluation_scores')->insert($part);
                }
            });
    }

    public function down(): void
    {
        Schema::table('evaluations', function (Blueprint $t) {
            $t->dropConstrainedForeignId('evaluation_form_version_id');
        });

        Schema::dropIfExists('evaluation_scores');
        Schema::dropIfExists('evaluation_form_criteria');
        Schema::dropIfExists('evaluation_form_areas');
        Schema::dropIfExists('evaluation_form_versions');
    }
};
