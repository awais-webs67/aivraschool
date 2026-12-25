<?php

namespace App\Http\Controllers\School\Academics;

use App\Http\Controllers\Controller;
use App\Models\Notice;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Support\Activity;
use App\Support\Notify;
use App\Support\Uploads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Announcements: everyone who works at the school reads them. The principal and admins with the
 * announcements module post to anyone; a teacher posts to the parents of their own classes.
 */
class NoticeController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user('school');
        $canPost = $user->allows('notices');
        $everyone = $canPost && ! $user->isTeacher();

        return view('school.notices.index', [
            'notices' => Notice::query()->with('section.schoolClass', 'author')
                ->when(! $everyone, fn ($q) => $q->where(fn ($q) => $q->where(fn ($q) => $q->live()->forStaff())->orWhere('created_by', $user->id)))
                ->orderByDesc('is_pinned')->latest('publish_on')->latest('id')->paginate(20),
            'canPost' => $canPost,
            'everyone' => $everyone,
            'groups' => $user->isTeacher() ? Section::grouped($user->teachingSectionIds()) : Section::grouped(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'audience' => ['required', Rule::in(array_keys(Notice::AUDIENCES))],
            'section_id' => ['required_if:audience,section', 'nullable', Rule::exists('sections', 'id')->where('school_id', current_school()->id)],
            'publish_on' => ['required', 'date'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:publish_on'],
            'attachment' => Uploads::FILE_RULES,
        ], ['section_id.required_if' => 'Choose the class.']);
        $file = $request->file('attachment');

        // A teacher writes to one of their own classes only.
        $user = $request->user('school');
        if ($user->isTeacher() && ($data['audience'] !== 'section' || ! in_array((int) $data['section_id'], $user->teachingSectionIds(), true))) {
            throw ValidationException::withMessages(['section_id' => 'Choose one of your own classes.']);
        }

        $notice = Notice::create(collect($data)->except('attachment')->all() + [
            'section_id' => $data['audience'] === 'section' ? $data['section_id'] : null,
            'is_pinned' => $request->boolean('is_pinned') && ! $user->isTeacher(),
            'attachment_path' => Uploads::store($file, 'notices'),
            'attachment_name' => $file?->getClientOriginalName(),
            'created_by' => $request->user('school')->id,
        ]);
        Activity::log('notice.created', "Posted announcement: {$notice->title}", $notice);
        self::tell($notice);

        return back()->with('success', 'Announcement posted.');
    }

    /** Who an announcement is for gets it under their bell (not ones set to appear later). */
    protected static function tell(Notice $notice): void
    {
        if ($notice->publish_on && $notice->publish_on->isFuture()) {
            return;
        }
        $parents = fn ($students) => DB::table('guardian_student')->join('users', 'users.id', '=', 'guardian_student.user_id')
            ->where('users.is_active', true)->whereIn('guardian_student.student_id', $students)->distinct()->pluck('users.id');
        $active = Student::query()->active();
        [$staff, $family] = match ($notice->audience) {
            'staff' => [true, collect()],
            'parents' => [false, $parents((clone $active)->select('id'))],
            'section' => [false, $parents((clone $active)->where('section_id', $notice->section_id)->select('id'))],
            default => [true, $parents((clone $active)->select('id'))],
        };
        if ($staff) {
            Notify::users(User::query()->where('is_active', true)->where('role', '!=', 'parent')->pluck('id'), 'notice', $notice->title, $notice->body, route('school.notices.index', [], false));
        }
        Notify::users($family, 'notice', $notice->title, $notice->body, route('school.parent.home', [], false));
    }

    public function destroy(Request $request, Notice $notice): RedirectResponse
    {
        $user = $request->user('school');
        abort_if($user->isTeacher() && $notice->created_by !== $user->id, 403);

        if ($notice->attachment_path) {
            Storage::delete($notice->attachment_path);
        }
        $notice->delete();

        return back()->with('success', 'Announcement deleted.');
    }

    public function attachment(Request $request, Notice $notice): Response
    {
        $user = $request->user('school');
        if ($user->isParent()) {
            $sections = $user->children()->pluck('section_id')->filter()->all();
            abort_unless(Notice::query()->live()->forParents($sections)->whereKey($notice->id)->exists(), 404);
        }

        abort_unless($notice->attachment_path && Storage::exists($notice->attachment_path), 404);

        return Storage::download($notice->attachment_path, $notice->attachment_name ?? 'attachment');
    }
}
