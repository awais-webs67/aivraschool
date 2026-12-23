<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * School access follows the AivraSol architecture: one principal (owner), school admins who each get
 * the modules the principal chooses, teachers and parents. The old fixed office roles become school admins.
 */
return new class extends Migration
{
    /** Old role => [new role, modules]. */
    private const MOVE = [
        'admin' => ['principal', null],
        'vice_principal' => ['admin', ['attendance', 'timetable', 'homework', 'exams', 'announcements', 'discipline', 'observations', 'reports']],
        'accountant' => ['admin', ['fees', 'expenses', 'reports']],
        'receptionist' => ['admin', ['admissions', 'students', 'front_office', 'certificates']],
        'staff' => ['admin', []],
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('permissions')->nullable()->after('role'); // modules a school admin may use
        });

        foreach (self::MOVE as $old => [$role, $modules]) {
            DB::table('users')->where('role', $old)->update(['role' => $role, 'permissions' => $modules === null ? null : json_encode($modules)]);
        }
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'admin')->update(['role' => 'staff']);
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('permissions');
        });
    }
};
