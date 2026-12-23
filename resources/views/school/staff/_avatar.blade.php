{{-- Staff photo, or a drawn man / woman when there is none. $m = staff member, $size = Tailwind size classes --}}
@if ($m->photo_path)
    <img src="{{ route('school.staff.photo', $m) }}" alt="" class="{{ $size ?? 'size-10' }} shrink-0 rounded-full object-cover" loading="lazy">
@else
    <x-avatar :gender="$m->gender" adult class="{{ $size ?? 'size-10' }}" aria-hidden="true" />
@endif
