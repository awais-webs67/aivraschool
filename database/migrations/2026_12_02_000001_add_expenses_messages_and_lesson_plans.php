<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modules from the AivraSol architecture: expenses, parent–teacher messages, and diary entries
 * that are class notes or lesson plans as well as homework.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Money the school spends, with an optional receipt scan.
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->date('spent_on');
            $table->string('category', 60);
            $table->string('description', 200);
            $table->decimal('amount', 12, 2);
            $table->string('paid_to', 120)->nullable();
            $table->string('method', 20)->default('cash');
            $table->string('reference', 80)->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('receipt_name', 150)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'spent_on']);
            $table->index(['school_id', 'category']);
        });

        // One conversation per child and teacher; every parent login of the child takes part.
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'teacher_id']);
            $table->index(['school_id', 'teacher_id', 'last_message_at']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
        });

        // When each person last read a conversation (for unread counts).
        Schema::create('conversation_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('last_read_message_id')->default(0);
            $table->timestamps();

            $table->unique(['conversation_id', 'user_id']);
        });

        Schema::table('homework', function (Blueprint $table) {
            $table->string('type', 20)->default('homework')->after('subject_id'); // homework | classwork | lesson_plan
        });
    }

    public function down(): void
    {
        Schema::table('homework', function (Blueprint $table) {
            $table->dropColumn('type');
        });
        Schema::dropIfExists('conversation_reads');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('expenses');
    }
};
