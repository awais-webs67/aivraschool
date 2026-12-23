{{-- Student photo or initials. $s = student, $size = Tailwind size classes --}}
@if ($s->photo_path)
    <img src="{{ route('school.students.photo', $s) }}" alt="" class="{{ $size ?? 'size-10' }} shrink-0 rounded-full object-cover" loading="lazy">
@else
    <span class="{{ $size ?? 'size-10' }} grid shrink-0 place-items-center rounded-full bg-chip text-steel text-sm font-semibold" aria-hidden="true">{{ $s->initials() }}</span>
@endif
