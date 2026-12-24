<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Question papers: teachers write a paper in sections (objective, short, long...), mark the right answers,
 * send it for approval and print it with its answer key. Questions can be kept in a question bank.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_papers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('exam_id')->nullable()->constrained('exams')->nullOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->string('title', 150);
            $table->date('paper_date')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->decimal('total_marks', 7, 2)->default(0); // kept in step with the questions
            $table->string('language', 5)->default('en');  // en | ur: Urdu papers read right to left
            $table->text('instructions')->nullable();
            $table->json('settings')->nullable();            // layout: header fields, MCQ columns, font size, sets
            $table->string('status', 12)->default('draft');  // draft | submitted | returned | approved
            $table->text('review_note')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'status']);
            $table->index(['school_id', 'class_id', 'subject_id']);
            $table->index(['school_id', 'created_by']);
        });

        Schema::create('paper_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('question_paper_id')->constrained('question_papers')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('title', 150);
            $table->string('kind', 20)->default('custom'); // objective | short | long | custom
            $table->string('instructions', 500)->nullable();
            $table->unsignedSmallInteger('attempt')->nullable(); // "attempt any N" of the questions
            $table->timestamps();

            $table->index(['question_paper_id', 'position']);
        });

        Schema::create('question_bank', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->string('chapter', 100)->nullable();
            $table->string('type', 20);
            $table->text('body');
            $table->json('options')->nullable();
            $table->text('answer')->nullable();
            $table->decimal('marks', 5, 2)->default(1);
            $table->string('difficulty', 10)->nullable(); // easy | medium | hard
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('times_used')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'subject_id', 'class_id', 'chapter']);
        });

        Schema::create('paper_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('question_paper_id')->constrained('question_papers')->cascadeOnDelete();
            $table->foreignId('paper_section_id')->constrained('paper_sections')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('type', 20); // mcq | fill | true_false | matching | short | long
            $table->text('body')->nullable();      // sanitised HTML from the editor
            $table->json('options')->nullable();   // MCQ: [{html, correct}]; matching: [{left, right}]
            $table->text('answer')->nullable();    // the answer / marking points (sanitised HTML)
            $table->decimal('marks', 5, 2)->default(1);
            $table->string('chapter', 100)->nullable();
            $table->string('difficulty', 10)->nullable();
            $table->foreignId('question_bank_id')->nullable()->constrained('question_bank')->nullOnDelete();
            $table->timestamps();

            $table->index(['paper_section_id', 'position']);
            $table->index(['question_paper_id']);
        });

        // Pictures and diagrams used in questions, served only to people allowed to see the paper.
        Schema::create('paper_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('question_paper_id')->nullable()->constrained('question_papers')->nullOnDelete();
            $table->string('path');
            $table->unsignedInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paper_images');
        Schema::dropIfExists('paper_questions');
        Schema::dropIfExists('question_bank');
        Schema::dropIfExists('paper_sections');
        Schema::dropIfExists('question_papers');
    }
};
