<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A record of every backup: what, where, how big, its checksum, and whether it worked. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_runs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);              // database | files
            $table->string('trigger', 10);           // schedule | manual
            $table->string('status', 10);            // running | ok | failed | pruned
            $table->string('filename')->nullable();
            $table->string('disk', 40)->nullable();
            $table->string('offsite', 10)->nullable(); // null (not set up) | ok | failed | pruned
            $table->boolean('encrypted')->default(false);
            $table->unsignedBigInteger('size')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->json('details')->nullable();       // tables and rows, or file count
            $table->text('error')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['kind', 'status', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_runs');
    }
};
