{{-- Student photo, or a drawn boy / girl when there is none. $s = student, $size = Tailwind size classes --}}
@if ($s->photo_path)
    <img src="{{ route('school.students.photo', $s) }}" alt="" class="{{ $size ?? 'size-10' }} shrink-0 rounded-full object-cover" loading="lazy">
@else
    <x-avatar :gender="$s->gender" class="{{ $size ?? 'size-10' }}" aria-hidden="true" />
@endif
