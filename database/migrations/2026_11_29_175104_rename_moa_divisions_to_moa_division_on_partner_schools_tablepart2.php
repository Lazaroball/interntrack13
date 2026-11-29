<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasOld = Schema::hasColumn('partner_schools', 'moa_divisions');
        $hasNew = Schema::hasColumn('partner_schools', 'moa_division');

        $source = $hasOld ? 'moa_divisions' : ($hasNew ? 'moa_division' : null);

        // Read the current values first (a division used to be stored as a JSON list).
        $values = [];

        if ($source) {
            foreach (DB::table('partner_schools')->select('id', $source)->get() as $row) {
                $values[$row->id] = $this->plain($row->{$source});
            }
        }

        Schema::table('partner_schools', function (Blueprint $table) use ($hasOld, $hasNew) {
            if ($hasNew) {
                $table->dropColumn('moa_division');
            }

            if ($hasOld) {
                $table->dropColumn('moa_divisions');
            }
        });

        Schema::table('partner_schools', function (Blueprint $table) {
            $table->string('moa_division', 255)->nullable()->after('moa_expires_at');
        });

        foreach ($values as $id => $value) {
            if ($value !== null) {
                DB::table('partner_schools')->where('id', $id)->update(['moa_division' => $value]);
            }
        }
    }

    public function down(): void
    {
        $values = DB::table('partner_schools')->pluck('moa_division', 'id');

        Schema::table('partner_schools', function (Blueprint $table) {
            $table->dropColumn('moa_division');
        });

        Schema::table('partner_schools', function (Blueprint $table) {
            $table->json('moa_divisions')->nullable()->after('moa_expires_at');
        });

        foreach ($values as $id => $value) {
            if (filled($value)) {
                DB::table('partner_schools')->where('id', $id)->update(['moa_divisions' => json_encode([$value])]);
            }
        }
    }

    /** Old values were JSON lists like ["Division A"]. Keep the first one as plain text. */
    private function plain(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $decoded = json_decode((string) $value, true);

        if (is_array($decoded)) {
            $value = $decoded[0] ?? null;
        } elseif (is_string($decoded)) {
            $value = $decoded;
        }

        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, 255);
    }
};