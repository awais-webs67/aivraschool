@php $me = auth('school')->user(); @endphp
<x-layouts.school heading="New message" :subheading="$me->isParent() ? 'Choose your child and their teacher.' : 'Choose the student; their parents will see it.'">
    <x-slot:actions>
        <a href="{{ route('school.messages.index') }}" class="btn btn-ghost"><x-icon name="arrow-left" size="4" /> Messages</a>
    </x-slot:actions>

    @if ($students->isEmpty())
        <div class="card px-5 py-10 text-center text-sm text-muted">{{ $me->isParent() ? 'No children are linked to your login yet. Ask the school office.' : 'You have no classes yet. Ask the principal to make you a class teacher or add your lessons to the timetable.' }}</div>
    @else
        <form method="POST" action="{{ route('school.messages.store') }}" class="card max-w-2xl">
            @csrf
            <div class="card-body space-y-4">
                <x-form.select name="student_id" :label="$me->isParent() ? 'Child' : 'Student'" required :value="$chosen ?: null" placeholder="Choose"
                    :options="$students->mapWithKeys(fn ($s) => [$s->id => $s->name.', '.$s->classLabel()])->all()" />
                @if ($me->isParent())
                    @php $all = $teachers->flatten()->unique('id'); @endphp
                    <x-form.select name="teacher_id" label="Teacher" required placeholder="Choose" :options="$all->mapWithKeys(fn ($t) => [$t->id => $t->name])->all()"
                        :hint="$all->isEmpty() ? 'Your child\'s class has no teacher with a login yet.' : 'Their class teacher and subject teachers.'" />
                @endif
                <x-form.textarea name="body" label="Message" rows="5" maxlength="2000" required />
                <button class="btn btn-primary"><x-icon name="send" size="4" /> Send</button>
            </div>
        </form>
    @endif
</x-layouts.school>
