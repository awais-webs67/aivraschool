<?php

// Load-test data: LOAD_SCHOOLS schools of 2,000 students each, written with bulk SQL. Never run on a live database.
// Needs MariaDB (uses its seq_1_to_30 table). Run with the test database in the DB_* variables:
//   DB_DATABASE=sk_load LOAD_SCHOOLS=500 php artisan migrate --force && php artisan db:seed --class=PlanSeeder --force
//   DB_DATABASE=sk_load LOAD_SCHOOLS=500 php artisan tinker --execute="require 'scripts/load/seed.php';"
use App\Models\Plan;
use App\Models\School;
use App\Services\SchoolProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$schools = (int) (getenv('LOAD_SCHOOLS') ?: 50);
$hash = Hash::make('password');
$now = now()->toDateTimeString();
$plan = Plan::where('slug', 'premium')->first();
$t0 = microtime(true);

for ($n = 1; $n <= $schools; $n++) {
    $school = app(SchoolProvisioner::class)->create(['name' => "Load School $n", 'slug' => "load$n"], $plan,
        ['name' => "Principal $n", 'email' => "p$n@load.test", 'password' => $hash], ['mode' => 'paid', 'starts_at' => now()->toDateString(), 'amount' => 0, 'payment_status' => 'paid']);
    $sid = $school->id;

    // Classes, sections, teachers (one class teacher per section)
    $sections = [];
    foreach (range(1, 10) as $c) {
        $classId = DB::table('classes')->insertGetId(['school_id' => $sid, 'name' => "Class $c", 'sort_order' => $c, 'created_at' => $now, 'updated_at' => $now]);
        foreach (['A', 'B', 'C', 'D', 'E'] as $s) {
            $userId = DB::table('users')->insertGetId(['school_id' => $sid, 'name' => "Teacher $c$s", 'email' => "t$c$s@load$n.test", 'password' => $hash, 'role' => 'teacher', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $staffId = DB::table('staff')->insertGetId(['school_id' => $sid, 'user_id' => $userId, 'employee_no' => "E$c$s", 'name' => "Teacher $c$s", 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
            $sections[] = ['id' => DB::table('sections')->insertGetId(['school_id' => $sid, 'class_id' => $classId, 'name' => $s, 'class_teacher_id' => $staffId, 'created_at' => $now, 'updated_at' => $now]), 'class' => $classId];
        }
    }

    // 1,400 families, 2,000 students (40 a section), one parent login per family
    $families = [];
    foreach (range(1, 1400) as $f) {
        $families[] = ['school_id' => $sid, 'code' => 'F-'.str_pad((string) $f, 4, '0', STR_PAD_LEFT), 'father_name' => "Father $f", 'father_phone' => '0300'.str_pad((string) ($n * 10000 + $f), 7, '0', STR_PAD_LEFT), 'phone_key' => '300'.str_pad((string) ($n * 10000 + $f), 7, '0', STR_PAD_LEFT), 'created_at' => $now, 'updated_at' => $now];
    }
    foreach (array_chunk($families, 500) as $chunk) {
        DB::table('families')->insert($chunk);
    }
    $familyIds = DB::table('families')->where('school_id', $sid)->orderBy('id')->pluck('id', 'code')->values()->all();

    $students = [];
    foreach (range(0, 1999) as $i) {
        $sec = $sections[intdiv($i, 40)];
        $fam = $familyIds[(int) floor($i * 0.7)];
        $students[] = ['school_id' => $sid, 'admission_no' => "A$i", 'roll_no' => (string) ($i % 40 + 1), 'name' => "Student $n-$i", 'gender' => $i % 2 ? 'male' : 'female', 'class_id' => $sec['class'], 'section_id' => $sec['id'], 'family_id' => $fam, 'father_name' => 'Father', 'father_phone' => '0300', 'status' => 'active', 'fee_discount' => 0, 'admission_date' => '2026-04-01', 'created_at' => $now, 'updated_at' => $now];
    }
    foreach (array_chunk($students, 500) as $chunk) {
        DB::table('students')->insert($chunk);
    }

    DB::statement("insert into users (school_id, name, phone, password, role, is_active, created_at, updated_at)
        select school_id, father_name, phone_key, ?, 'parent', 1, ?, ? from families where school_id = ?", [$hash, $now, $now, $sid]);
    DB::statement("insert into guardian_student (user_id, student_id, created_at, updated_at)
        select u.id, s.id, ?, ? from students s join families f on f.id = s.family_id join users u on u.school_id = s.school_id and u.phone = f.phone_key and u.role = 'parent' where s.school_id = ?", [$now, $now, $sid]);

    // 30 school days of attendance (about 9% absent)
    DB::statement("insert into student_attendance (school_id, student_id, section_id, date, status, created_at, updated_at)
        select s.school_id, s.id, s.section_id, date_sub(curdate(), interval q.seq day), if((s.id + q.seq) % 11 = 0, 'absent', 'present'), ?, ?
        from students s join seq_1_to_30 q where s.school_id = ?", [$now, $now, $sid]);

    // Diary: one entry per section per day
    DB::statement("insert into homework (school_id, section_id, type, date, title, created_at, updated_at)
        select se.school_id, se.id, 'homework', date_sub(curdate(), interval q.seq day), 'Exercise', ?, ? from sections se join seq_1_to_30 q where se.school_id = ?", [$now, $now, $sid]);

    // Fees: 3 monthly vouchers per student, two of them paid
    $head = DB::table('fee_heads')->insertGetId(['school_id' => $sid, 'name' => 'Tuition fee', 'frequency' => 'monthly', 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now]);
    foreach ([2, 1, 0] as $back) {
        $month = now()->startOfMonth()->subMonths($back);
        DB::statement("insert into fee_invoices (school_id, student_id, invoice_no, month, title, issue_date, due_date, subtotal, discount, fine, total, paid, status, created_at, updated_at)
            select school_id, id, concat('FV-', ?, '-', id), ?, 'Fee', ?, ?, 3000, 0, 0, 3000, if(? > 0, 3000, 0), if(? > 0, 'paid', 'unpaid'), ?, ? from students where school_id = ?",
            [$back, $month->toDateString(), $month->toDateString(), $month->copy()->addDays(9)->toDateString(), $back, $back, $now, $now, $sid]);
    }
    DB::statement("insert into fee_invoice_items (fee_invoice_id, fee_head_id, description, amount)
        select id, ?, 'Tuition fee', 3000 from fee_invoices where school_id = ?", [$head, $sid]);
    DB::statement("insert into fee_payments (school_id, receipt_no, fee_invoice_id, student_id, amount, method, paid_on, created_at, updated_at)
        select school_id, concat('RC-', id), id, student_id, 3000, 'cash', due_date, ?, ? from fee_invoices where school_id = ? and status = 'paid'", [$now, $now, $sid]);

    if ($n % 10 === 0) {
        echo "$n schools, ".round(microtime(true) - $t0)."s\n";
    }
}
echo 'done in '.round(microtime(true) - $t0)."s\n";
