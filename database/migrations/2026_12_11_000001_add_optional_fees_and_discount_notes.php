<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Charges only some students pay (transport, hostel, computer lab): a fee head marked optional is
 * billed only to the students given it, at the class amount or their own. And a voucher keeps
 * the name of its discount ("Sibling discount 10%") so it prints what it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_heads', function (Blueprint $table) {
            $table->boolean('optional')->default(false)->after('frequency');
        });
        // Transport was billed to whole classes; it is a per-student charge.
        DB::table('fee_heads')->where(fn ($q) => $q->where('name', 'like', '%transport%')->orWhere('name', 'like', '%van%')->orWhere('name', 'like', '%bus %'))
            ->update(['optional' => true]);

        Schema::create('student_fee_heads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('fee_head_id')->constrained('fee_heads')->cascadeOnDelete();
            $table->decimal('amount', 12, 2)->nullable(); // null: the class amount
            $table->timestamps();
            $table->unique(['student_id', 'fee_head_id']);
        });

        Schema::table('fee_invoices', function (Blueprint $table) {
            $table->string('discount_note', 60)->nullable()->after('discount');
        });
    }

    public function down(): void
    {
        Schema::table('fee_invoices', fn (Blueprint $table) => $table->dropColumn('discount_note'));
        Schema::dropIfExists('student_fee_heads');
        Schema::table('fee_heads', fn (Blueprint $table) => $table->dropColumn('optional'));
    }
};
