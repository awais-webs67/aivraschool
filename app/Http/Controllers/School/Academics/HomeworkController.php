<?php

namespace App\Http\Controllers\School\Academics;

use App\Http\Controllers\Controller;
use App\Models\Homework;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Support\Activity;
use App\Support\Notify;
use App\Support\Uploads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Daily diary / homework. Teachers write it for their sections; the principal sees every section
 * and which ones have no diary yet today.
 */
class HomeworkController extends Controller
{
    public function index(Request $request): View
    {
        $date = rescue(fn () => Carbon::parse((string) $request->query('date', today()->toDateString()))->startOfDay(), today(), false);
        $ids = $request->user('school')->teachingSectionIds();
        $sections = Section::query()->with('schoolClass')->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->get()
            ->sortBy(fn ($s) => [$s->schoolClass?->sort_order, $s->name])->values();
        $sectionId = $request->integer('section') ?: null;

        $homework = Homework::query()->with('section.schoolClass', 'subject', 'author')->whereOn('date', $date)
            ->whereIn('section_id', $sections->pluck('id'))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->latest('id')->get();

        return view('school.homework.index', [
            'date' => $date,
            'sections' => $sections,
            'sectionId' => $sectionId,
            'homework' => $homework->groupBy('section_id'),
            'missing' => $sections->whereNotIn('id', $homework->pluck('section_id'))->values(),
            'subjects' => $this->subjectChoices($request, $sections),
        ]);
    }

    /** Every subject, or for a subject teacher only the subjects they teach in their classes. */
    protected function subjectChoices(Request $request, $sections)
    {
        $user = $request->user('school');
        $allowed = $sections->map(fn ($s) => $user->teachingSubjectIds($s->id));

        return Subject::query()->orderBy('name')
            ->when($allowed->isNotEmpty() && ! $allowed->contains(null), fn ($q) => $q->whereIn('id', $allowed->flatten()->unique()->all()))
            ->pluck('name', 'id');
    }

    /**
     * The class diary sheet: one line per subject of the class for one day, saved at once, the way
     * a school writes its diary. A subject teacher gets only the subjects they teach there.
     */
    public function sheet(Request $request): View
    {
        $sections = $this->mySections($request);
        abort_if($sections->isEmpty(), 403, 'You have no classes yet.');
        $section = $sections->firstWhere('id', $request->integer('section')) ?? $sections->first();
        $date = rescue(fn () => Carbon::parse((string) $request->query('date', today()->toDateString()))->startOfDay(), today(), false);
        [$subjects, $general] = $this->sheetSubjects($request, $section);

        return view('school.homework.sheet', [
            'sections' => $sections,
            'section' => $section,
            'date' => $date,
            'subjects' => $subjects,
            'general' => $general,
            'entries' => $this->sheetEntries($section, $date, $subjects->pluck('id')->all(), $general),
        ]);
    }

    public function saveSheet(Request $request): RedirectResponse
    {
        $sections = $this->mySections($request);
        $data = $request->validate([
            'section_id' => ['required', 'integer'],
            'date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:date'],
            'line' => ['array'],
            'line.*' => ['nullable', 'string', 'max:150'],
        ], ['line.*.max' => 'Keep each line under 150 characters.']);
        $section = $sections->firstWhere('id', (int) $data['section_id']);
        abort_unless($section, 403, 'This is not one of your classes.');
        $date = Carbon::parse($data['date'])->startOfDay();
        [$subjects, $general] = $this->sheetSubjects($request, $section);
        $allowed = $subjects->pluck('id')->map(fn ($id) => (int) $id)->all();
        $entries = $this->sheetEntries($section, $date, $allowed, $general);
        $userId = $request->user('school')->id;
        $saved = 0;

        DB::transaction(function () use ($data, $allowed, $general, $entries, $section, $date, $userId, &$saved) {
            foreach (array_merge($allowed, $general ? [0] : []) as $key) {
                $text = trim((string) ($data['line'][$key] ?? ''));
                $entry = $entries[$key] ?? null;
                if ($text === '') {
                    if ($entry) {
                        if ($entry->attachment_path) {
                            Storage::delete($entry->attachment_path);
                        }
                        $entry->delete();
                    }

                    continue;
                }
                $values = ['title' => $text] + (filled($data['due_date'] ?? null) ? ['due_date' => $data['due_date']] : []);
                $entry ? $entry->update($values) : Homework::create($values + [
                    'section_id' => $section->id, 'subject_id' => $key ?: null, 'date' => $date->toDateString(),
                    'type' => 'homework', 'created_by' => $userId,
                ]);
                $saved++;
            }
        });
        Activity::log('homework.created', 'Diary sheet for '.$section->label().', '.$date->format('d M Y'));
        if ($saved) {
            self::tellParents($section->id, $date);
        }

        return redirect()->route('school.homework.sheet', ['section' => $section->id, 'date' => $date->toDateString()])
            ->with('success', $saved ? "Diary saved for {$section->label()}: {$saved} ".str('line')->plural($saved).'.' : "Diary for {$section->label()} cleared.");
    }

    /** Parents of the section's children: the day's diary is written (one line per child, refreshed on changes). */
    public static function tellParents(int $sectionId, Carbon $date): void
    {
        $lines = Homework::query()->with('subject')->where('section_id', $sectionId)->whereOn('date', $date)->forParents()->orderBy('id')->get()
            ->map(fn ($h) => ($h->subject?->name ?? 'General').': '.$h->title)->join(' · ');
        $kids = Student::query()->active()->where('section_id', $sectionId)->pluck('id');
        Notify::parentsOf($kids, 'diary', fn ($kid) => 'Diary for '.$kid->name.', '.$date->format('d M'), $lines, 'homework');
    }

    /** Sections this user writes the diary for, in class order. */
    protected function mySections(Request $request)
    {
        $ids = $request->user('school')->teachingSectionIds();

        return Section::query()->with('schoolClass')->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->get()
            ->sortBy(fn ($s) => [$s->schoolClass?->sort_order, $s->name])->values();
    }

    /**
     * The class's subjects this user may write (all subjects when the class has none set), and
     * whether they may write the "General" line (notes for the whole class): not subject teachers.
     */
    protected function sheetSubjects(Request $request, Section $section): array
    {
        $allowed = $request->user('school')->teachingSubjectIds($section->id);
        $subjects = $section->schoolClass?->subjects()->get() ?? collect();
        if ($subjects->isEmpty()) {
            $subjects = Subject::query()->orderBy('name')->get();
        }

        return [$subjects->when($allowed !== null, fn ($c) => $c->whereIn('id', $allowed))->values(), $allowed === null];
    }

    /** The homework line already written for each subject (0: General) that day. */
    protected function sheetEntries(Section $section, Carbon $date, array $subjectIds, bool $general)
    {
        return Homework::query()->where('section_id', $section->id)->whereOn('date', $date)->where('type', 'homework')
            ->where(fn ($q) => $q->whereIn('subject_id', $subjectIds)->when($general, fn ($q) => $q->orWhereNull('subject_id')))
            ->orderBy('id')->get()->groupBy(fn ($h) => (int) $h->subject_id)->map->first();
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $file = $request->file('attachment');

        Homework::create($data + [
            'attachment_path' => Uploads::store($file, 'homework'),
            'attachment_name' => $file?->getClientOriginalName(),
            'created_by' => $request->user('school')->id,
        ]);

        if (($data['type'] ?? 'homework') !== 'lesson_plan') {
            self::tellParents((int) $data['section_id'], Carbon::parse($data['date']));
        }

        return redirect()->route('school.homework.index', ['date' => $data['date']])->with('success', 'Diary saved.');
    }

    public function destroy(Request $request, Homework $homework): RedirectResponse
    {
        $user = $request->user('school');
        abort_unless($homework->created_by === $user->id || $user->hasPermission('homework'), 403);
        if ($homework->attachment_path) {
            Storage::delete($homework->attachment_path);
        }
        $homework->delete();

        return back()->with('success', 'Diary entry deleted.');
    }

    public function attachment(Request $request, Homework $homework): Response
    {
        $ids = $request->user('school')->teachingSectionIds();
        abort_if($ids !== null && ! in_array($homework->section_id, $ids, true), 404);

        abort_unless($homework->attachment_path && Storage::exists($homework->attachment_path), 404);

        return Storage::download($homework->attachment_path, $homework->attachment_name ?? 'attachment');
    }

    protected function validated(Request $request): array
    {
        $ids = $request->user('school')->teachingSectionIds();

        $data = $request->validate([
            'section_id' => ['required', Rule::exists('sections', 'id')->where('school_id', current_school()->id)],
            'subject_id' => ['nullable', Rule::exists('subjects', 'id')->where('school_id', current_school()->id)],
            'date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:date'],
            'type' => ['nullable', Rule::in(array_keys(Homework::TYPES))],
            'title' => ['required', 'string', 'max:150'],
            'details' => ['nullable', 'string', 'max:5000'],
            'attachment' => Uploads::FILE_RULES,
        ]);
        abort_if($ids !== null && ! in_array((int) $data['section_id'], $ids, true), 403, 'This is not one of your classes.');
        $subjects = $request->user('school')->teachingSubjectIds((int) $data['section_id']);
        if ($subjects !== null && ! in_array((int) ($data['subject_id'] ?? 0), $subjects, true)) {
            throw ValidationException::withMessages(['subject_id' => 'Choose a subject you teach in this class.']);
        }

        Activity::log('homework.created', 'Diary added for '.Section::find($data['section_id'])?->label());

        return collect($data)->except('attachment')->all() + ['type' => $data['type'] ?? 'homework'];
    }
}
