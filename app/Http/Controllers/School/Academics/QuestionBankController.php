<?php

namespace App\Http\Controllers\School\Academics;

use App\Http\Controllers\Controller;
use App\Models\BankQuestion;
use App\Models\PaperQuestion;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The school's question bank: questions saved from papers, by subject, class and chapter.
 * Teachers see the questions of the classes they teach; approvers see all of them.
 */
class QuestionBankController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user('school');
        $filters = $request->validate([
            'subject_id' => ['nullable', 'integer'],
            'class_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in(array_keys(PaperQuestion::TYPES))],
            'chapter' => ['nullable', 'string', 'max:100'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $sections = $user->teachingSectionIds();
        $classIds = $sections === null ? null : Section::query()->whereIn('id', $sections)->pluck('class_id')->unique()->all();

        $visible = BankQuestion::query()
            ->when($classIds !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('class_id', $classIds)->orWhereNull('class_id')));

        return view('school.papers.bank', [
            'questions' => (clone $visible)->with('subject', 'schoolClass', 'author')
                ->when($filters['subject_id'] ?? null, fn ($q, $id) => $q->where('subject_id', $id))
                ->when($filters['class_id'] ?? null, fn ($q, $id) => $q->where('class_id', $id))
                ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
                ->when($filters['chapter'] ?? null, fn ($q, $c) => $q->where('chapter', $c))
                ->when($filters['q'] ?? null, fn ($q, $t) => $q->where('body', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $t).'%'))
                ->latest('id')->paginate(30)->withQueryString(),
            'filters' => $filters,
            'subjects' => Subject::query()->whereIn('id', (clone $visible)->select('subject_id'))->orderBy('name')->get(),
            'classes' => SchoolClass::query()->ordered()->when($classIds !== null, fn ($q) => $q->whereIn('id', $classIds))->get(),
            'chapters' => (clone $visible)->whereNotNull('chapter')->distinct()->orderBy('chapter')->limit(200)->pluck('chapter'),
            'total' => (clone $visible)->count(),
        ]);
    }

    public function destroy(Request $request, BankQuestion $bankQuestion): RedirectResponse
    {
        $user = $request->user('school');
        abort_unless($bankQuestion->created_by === $user->id || $user->allows('papers.approve'), 403);
        $bankQuestion->delete();
        Activity::log('bank.deleted', 'Removed a question from the question bank');

        return back()->with('success', 'Removed from the bank. Papers that used it keep their copy.');
    }
}
