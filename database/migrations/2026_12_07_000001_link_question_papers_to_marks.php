<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links an approved question paper to its exam paper (exam + class + subject), so marks can be
 * entered question by question: the total goes into exam_marks as before, and each question's marks
 * (and the option a student chose in a multiple-choice question) are kept for question analysis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_subjects', function (Blueprint $table) {
            $table->foreignId('question_paper_id')->nullable()->after('subject_id')->constrained('question_papers')->nullOnDelete();
        });

        Schema::table('exam_marks', function (Blueprint $table) {
            $table->char('paper_set', 1)->nullable()->after('is_absent'); // A, B or C: which set the student sat
        });

        Schema::create('exam_question_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('exam_subject_id')->constrained('exam_subjects')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('paper_question_id')->constrained('paper_questions')->cascadeOnDelete();
            $table->decimal('marks', 5, 2)->nullable();
            $table->unsignedTinyInteger('chosen')->nullable(); // MCQ: index of the option chosen (as written, set A order)
            $table->timestamps();

            $table->unique(['exam_subject_id', 'student_id', 'paper_question_id'], 'exam_question_marks_unique');
            $table->index(['exam_subject_id', 'paper_question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_question_marks');
        Schema::table('exam_marks', fn (Blueprint $table) => $table->dropColumn('paper_set'));
        Schema::table('exam_subjects', fn (Blueprint $table) => $table->dropConstrainedForeignId('question_paper_id'));
    }
};
