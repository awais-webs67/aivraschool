<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "This month's vouchers" (fee overview, voucher making) looks vouchers up by school and month.
 * Without this index it read every open voucher of the school, a number that grows every year.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_invoices', function (Blueprint $table) {
            $table->index(['school_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::table('fee_invoices', function (Blueprint $table) {
            $table->dropIndex(['school_id', 'month']);
        });
    }
};
