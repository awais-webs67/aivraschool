<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Parent / guardian details a family shares with its children's records. */
    private const PARENT_FIELDS = [
        'father_name', 'father_phone', 'father_national_id', 'father_occupation', 'mother_name', 'mother_phone',
        'guardian_name', 'guardian_relation', 'guardian_phone', 'email', 'address', 'city',
    ];

    public function up(): void
    {
        // A family: brothers and sisters share one family number, parents, fee account and parent login.
        Schema::create('families', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('code', 20); // family no., e.g. F-0042
            $table->string('father_name', 120)->nullable();
            $table->string('father_phone', 30)->nullable();
            $table->string('father_national_id', 40)->nullable();
            $table->string('father_occupation', 80)->nullable();
            $table->string('mother_name', 120)->nullable();
            $table->string('mother_phone', 30)->nullable();
            $table->string('guardian_name', 120)->nullable();
            $table->string('guardian_relation', 40)->nullable();
            $table->string('guardian_phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address')->nullable();
            $table->string('city', 80)->nullable();
            $table->string('phone_key', 20)->nullable(); // last 10 digits of the main phone, to find the family again
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'code']);
            $table->index(['school_id', 'phone_key']);
        });

        Schema::table('students', function (Blueprint $table) {
            $table->foreignId('family_id')->nullable()->after('medical_notes')->constrained('families')->nullOnDelete();
        });

        $this->groupExistingStudents();

        // The family_id replaces the old phone-based family code.
        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex(['school_id', 'family_code']);
            $table->dropColumn('family_code');
        });
    }

    /** Students who already shared a family code (same parent phone) become one family. */
    private function groupExistingStudents(): void
    {
        $now = now();

        foreach (DB::table('students')->distinct()->orderBy('school_id')->pluck('school_id') as $schoolId) {
            $groups = DB::table('students')->where('school_id', $schoolId)->orderBy('id')->get()
                ->groupBy(fn ($s) => $s->family_code ?: 'single-'.$s->id);
            $n = 0;

            foreach ($groups as $key => $students) {
                $head = $students->first();
                $familyId = DB::table('families')->insertGetId([
                    'school_id' => $schoolId,
                    'code' => 'F-'.str_pad((string) ++$n, 4, '0', STR_PAD_LEFT),
                    'phone_key' => str_starts_with((string) $key, 'single-') ? null : $key,
                    'created_at' => $now,
                    'updated_at' => $now,
                ] + collect(self::PARENT_FIELDS)->mapWithKeys(fn ($f) => [$f => $head->{$f}])->all());

                DB::table('students')->whereIn('id', $students->pluck('id'))->update(['family_id' => $familyId]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('family_code', 40)->nullable();
            $table->index(['school_id', 'family_code']);
        });

        DB::table('students')->whereNotNull('family_id')->update([
            'family_code' => DB::raw('(select phone_key from families where families.id = students.family_id)'),
        ]);

        Schema::table('students', function (Blueprint $table) {
            $table->dropConstrainedForeignId('family_id');
        });
        Schema::dropIfExists('families');
    }
};
