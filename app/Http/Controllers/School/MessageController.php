<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Section;
use App\Models\Student;
use App\Models\TeachingAssignment;
use App\Models\TimetableEntry;
use App\Models\User;
use App\Support\Notify;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * In-app messages between parents and teachers, one conversation per child and teacher.
 * Parents write to their child's class teacher and subject teachers; teachers to the parents of
 * their own classes; the principal can read every conversation.
 */
class MessageController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user('school');

        return view('school.messages.index', [
            'conversations' => Conversation::query()->for($user)->with('student.schoolClass', 'student.section', 'teacher', 'latestMessage')
                ->whereNotNull('last_message_at')->orderByDesc('last_message_at')->paginate(30),
            'unread' => Conversation::unreadCounts($user),
            'canStart' => ! $user->isPrincipal(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user('school');
        abort_if($user->isPrincipal(), 403);

        return view('school.messages.create', [
            'students' => $this->studentsFor($user),
            'teachers' => $user->isParent() ? $this->studentsFor($user)->mapWithKeys(fn (Student $s) => [$s->id => self::teachersOf($s)]) : collect(),
            'chosen' => (int) $request->integer('student'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user('school');
        abort_if($user->isPrincipal(), 403);

        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'teacher_id' => [$user->isParent() ? 'required' : 'nullable', 'integer'],
            'body' => ['required', 'string', 'max:2000'],
        ], ['teacher_id.required' => 'Choose the teacher.', 'body.required' => 'Write your message.']);

        $student = $this->studentsFor($user)->firstWhere('id', (int) $data['student_id'])
            ?? throw ValidationException::withMessages(['student_id' => 'Choose one of your students.']);

        $teacherId = $user->isTeacher() ? $user->id : (int) $data['teacher_id'];
        if ($user->isParent() && ! self::teachersOf($student)->contains('id', $teacherId)) {
            throw ValidationException::withMessages(['teacher_id' => 'Choose one of your child\'s teachers.']);
        }

        $conversation = Conversation::firstOrCreate(['student_id' => $student->id, 'teacher_id' => $teacherId]);
        $this->post($conversation, $user, $data['body']);

        return redirect()->route('school.messages.show', $conversation);
    }

    public function show(Request $request, Conversation $conversation): View
    {
        $user = $request->user('school');
        abort_unless($conversation->involves($user), 404);
        $conversation->markRead($user);
        NotificationController::seen($user->id, route('school.messages.show', $conversation, false));

        return view('school.messages.show', [
            'conversation' => $conversation->load('student.schoolClass', 'student.section', 'teacher'),
            'messages' => $conversation->messages()->with('sender')->get(),
            'parents' => $conversation->student->guardians()->get(),
            'canReply' => ! $user->isPrincipal(),
        ]);
    }

    public function reply(Request $request, Conversation $conversation): RedirectResponse
    {
        $user = $request->user('school');
        abort_unless($conversation->involves($user) && ! $user->isPrincipal(), 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']], ['body.required' => 'Write your message.']);

        $this->post($conversation, $user, $data['body']);

        return redirect()->route('school.messages.show', $conversation)->withFragment('latest');
    }

    /** New messages after the given id, for the open conversation page (checked every few seconds). */
    public function poll(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user('school');
        abort_unless($conversation->involves($user), 404);

        $new = $conversation->messages()->with('sender')->where('id', '>', $request->integer('after'))->get();
        if ($new->isNotEmpty()) {
            $conversation->markRead($user);
        }

        return response()->json([
            'last' => $new->last()?->id ?? $request->integer('after'),
            'html' => $new->map(fn (Message $m) => view('school.messages._message', ['m' => $m, 'me' => $user])->render())->join(''),
        ]);
    }

    /** Teachers a parent can write to about this child: the class teacher and the child's subject teachers. */
    public static function teachersOf(Student $student): Collection
    {
        $staffIds = collect([Section::query()->whereKey($student->section_id)->value('class_teacher_id')])
            ->merge(TimetableEntry::query()->where('section_id', $student->section_id)->whereNotNull('staff_id')->distinct()->pluck('staff_id'))
            ->merge(TeachingAssignment::query()->where('section_id', $student->section_id)->distinct()->pluck('staff_id'))
            ->filter()->unique();

        return User::query()->where('role', 'teacher')->where('is_active', true)
            ->whereHas('staff', fn ($q) => $q->whereIn('id', $staffIds))->orderBy('name')->get();
    }

    /** Children a parent has, or active students of a teacher's own classes. */
    protected function studentsFor(User $user): Collection
    {
        if ($user->isParent()) {
            return $user->children()->with('schoolClass', 'section')->where('status', 'active')->orderBy('name')->get();
        }

        return Student::query()->active()->with('schoolClass', 'section')->whereIn('section_id', $user->teachingSectionIds() ?? [])->orderBy('name')->get();
    }

    protected function post(Conversation $conversation, User $user, string $body): void
    {
        $conversation->messages()->create(['sender_id' => $user->id, 'body' => trim($body)]);
        $conversation->update(['last_message_at' => now()]);
        $conversation->markRead($user);

        // The teacher and every parent login of the child, except the sender
        $student = $conversation->student;
        Notify::users(collect([$conversation->teacher_id])->merge($student?->guardians()->where('is_active', true)->pluck('users.id') ?? []),
            'message', $user->name.' wrote about '.($student?->name ?? 'a student'), $body, route('school.messages.show', $conversation, false));
    }
}
