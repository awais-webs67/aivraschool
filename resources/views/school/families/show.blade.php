@php
    $ordinal = fn (int $n) => $n.([1 => 'st', 2 => 'nd', 3 => 'rd'][$n % 100 >= 11 && $n % 100 <= 13 ? 0 : $n % 10] ?? 'th');
    $total = $balances->sum();
@endphp
<x-layouts.school :heading="'Family '.$family->code" :subheading="collect([$family->headName(), $family->mainPhone()])->filter()->join(', ')">
    <x-slot:actions>
        <a href="{{ route('school.families.index') }}" class="btn btn-ghost"><x-icon name="arrow-left" size="4" /> Families</a>
        @if ($fees && $total > 0)
            <a href="{{ route('school.fees.family.print', ['family' => $family->id]) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" size="4" /> Family voucher</a>
        @endif
        @if ($canManage)
            <a href="{{ route('school.students.create', ['family' => $family->id]) }}" class="btn btn-secondary"><x-icon name="plus" size="4" /> Admit a child</a>
            <a href="{{ route('school.families.edit', $family) }}" class="btn btn-primary"><x-icon name="pencil" size="4" /> Edit</a>
        @endif
    </x-slot:actions>

    @if ($receipt = session('receipt'))
        <div class="alert alert-success mb-4"><x-icon name="check-circle" class="mt-px" /><p>Receipt {{ $receipt }} is ready. <a href="{{ route('school.fees.receipt', $receipt) }}" target="_blank" class="font-semibold underline">Print receipt</a></p></div>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <section class="card">
                <div class="card-header">
                    <div><h2 class="card-title">Children</h2><p class="mt-0.5 text-sm text-muted">{{ $children->count() }} studying, eldest first</p></div>
                </div>
                <ul class="divide-y divide-line">
                    @forelse ($children as $i => $child)
                        @php
                            $sibling = (float) ($discounts[$child->id] ?? 0);
                            $own = (float) $child->fee_discount;
                        @endphp
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3">
                            <a href="{{ student_url($child) ?? '#' }}" class="flex min-w-[12rem] flex-1 items-center gap-3">
                                @include('school.students._avatar', ['s' => $child])
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold text-ink hover:underline">{{ $child->name }}</span>
                                    <span class="block truncate text-xs text-muted">{{ $child->admission_no }}, {{ $child->classLabel() }}{{ $child->roll_no ? ', Roll '.$child->roll_no : '' }}</span>
                                </span>
                            </a>
                            <div class="flex flex-wrap gap-1">
                                <span class="badge badge-neutral">{{ $i === 0 ? 'Eldest' : $ordinal($i + 1).' child' }}</span>
                                @if ($fees && $sibling > 0 && $sibling >= $own)
                                    <span class="badge badge-success">{{ $sibling + 0 }}% sibling discount</span>
                                @elseif ($own > 0)
                                    <span class="badge badge-warning">{{ $own + 0 }}% discount{{ $child->category ? ', '.$child->category : '' }}</span>
                                @endif
                            </div>
                            @if ($fees)
                                <a href="{{ route('school.fees.student', $child) }}" class="w-24 text-right text-sm font-semibold tabular hover:underline {{ ($balances[$child->id] ?? 0) > 0 ? 'text-danger' : 'text-success' }}">{{ ($balances[$child->id] ?? 0) > 0 ? money($balances[$child->id]) : 'Clear' }}</a>
                            @endif
                            @if ($canManage && $family->students()->count() > 1)
                                <form method="POST" action="{{ route('school.families.students.separate', [$family, $child]) }}" data-confirm="Take {{ $child->name }} out of this family into a family of their own?">
                                    @csrf
                                    <button class="btn btn-ghost btn-sm" title="Not in this family? Move to a family of their own">Separate</button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="px-5 py-10 text-center text-sm text-muted">No studying children.</li>
                    @endforelse
                </ul>
                @if ($former->isNotEmpty())
                    <div class="border-t border-line px-5 py-3 text-sm text-muted">
                        Left or passed out:
                        @foreach ($former as $s)<a href="{{ student_url($s) ?? '#' }}" class="text-brand-text hover:underline">{{ $s->name }}</a> <span class="text-xs">({{ \App\Models\Student::STATUSES[$s->status] }})</span>@if (! $loop->last), @endif @endforeach
                    </div>
                @endif
                @if ($canManage)
                    <form method="POST" action="{{ route('school.families.students.add', $family) }}" class="flex flex-wrap items-end gap-2 border-t border-line px-5 py-4">
                        @csrf
                        <x-form.input name="admission_no" label="Add a child who is already at the school" placeholder="Admission no." class="min-w-[12rem] flex-1" maxlength="30" required />
                        <button class="btn btn-secondary">Add to family</button>
                    </form>
                @endif
            </section>

            @if ($fees)
                <section id="fees" class="card scroll-mt-20">
                    <div class="card-header">
                        <div><h2 class="card-title">Family fees</h2><p class="mt-0.5 text-sm text-muted">All children's unpaid vouchers together.</p></div>
                        <span class="font-display text-xl {{ $total > 0 ? 'text-danger' : 'text-success' }}">{{ money($total) }}</span>
                    </div>
                    @if ($rates[2] > 0 || $rates[3] > 0)
                        <p class="border-b border-line px-5 py-3 text-xs text-muted">Sibling discount on monthly fees: 2nd child {{ $rates[2] + 0 }}%, 3rd and more {{ $rates[3] + 0 }}%. Change it under <a href="{{ route('school.fees.setup') }}" class="text-brand-text hover:underline">Fee structure</a>.</p>
                    @else
                        <p class="border-b border-line px-5 py-3 text-xs text-muted">No sibling discount is set. Add one under <a href="{{ route('school.fees.setup') }}" class="text-brand-text hover:underline">Fee structure</a> to take it off monthly vouchers automatically.</p>
                    @endif
                    <h3 class="px-5 pt-4 text-xs font-semibold tracking-wide text-muted uppercase">Recent receipts</h3>
                    <ul class="divide-y divide-line">
                        @forelse ($receipts as $no => $group)
                            <li><a href="{{ route('school.fees.receipt', $no) }}" target="_blank" class="flex flex-wrap items-center gap-x-4 px-5 py-3 hover:bg-canvas">
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium text-ink">{{ $no }}</p>
                                    <p class="truncate text-xs text-muted">{{ $group->first()->paid_on->format('d M Y') }}, {{ \App\Models\FeePayment::METHODS[$group->first()->method] ?? '' }}, {{ $children->concat($former)->whereIn('id', $group->pluck('student_id'))->pluck('name')->join(', ') }}</p>
                                </div>
                                <p class="font-semibold text-success tabular">{{ money($group->sum('amount')) }}</p>
                                <x-icon name="printer" size="4" class="text-muted" />
                            </a></li>
                        @empty
                            <li class="px-5 py-6 text-sm text-muted">No payments yet.</li>
                        @endforelse
                    </ul>
                </section>
            @endif

            @if ($canManage)
                <section class="card">
                    <div class="card-header"><div><h2 class="card-title">Parent login</h2><p class="mt-0.5 text-sm text-muted">One login for the parent shows every child of the family.</p></div></div>
                    @if ($parents->isNotEmpty())
                        <ul class="divide-y divide-line border-b border-line">
                            @foreach ($parents as $p)
                                <li class="flex flex-wrap items-center gap-3 px-5 py-3 text-sm">
                                    <span class="min-w-0 flex-1"><span class="font-medium text-ink">{{ $p->name }}</span> <span class="text-muted">· phone {{ $p->phone }}{{ $p->email ? ', '.$p->email : '' }}</span></span>
                                    <span class="text-xs text-muted">last sign-in {{ $p->last_login_at?->diffForHumans() ?? 'never' }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <form method="POST" action="{{ route('school.families.parent.store', $family) }}" class="card-body grid gap-4 sm:grid-cols-2">
                        @csrf
                        <x-form.input name="name" id="parent-name" label="Parent's name" :value="$family->father_name ?: $family->guardian_name ?: $family->mother_name" required maxlength="120" />
                        <x-form.input name="phone" id="parent-phone" type="tel" label="Phone (used to sign in)" :value="$family->mainPhone()" required maxlength="30" />
                        <x-form.input name="email" id="parent-email" type="email" label="Email (optional)" :value="$family->email" />
                        <x-form.input name="password" id="parent-password" type="password" data-rules="{{ \App\Support\PasswordRules::SCHOOL }}" label="Password" autocomplete="new-password" :hint="$parents->isEmpty() ? 'At least 8 characters with letters and numbers. Share it with the parent.' : 'Leave blank to keep the current password.'" />
                        <div class="sm:col-span-2"><button class="btn btn-secondary">{{ $parents->isEmpty() ? 'Create parent login' : 'Update / add parent' }}</button></div>
                    </form>
                </section>
            @endif
        </div>

        <div class="space-y-6">
            @if ($fees)
                <form method="POST" action="{{ route('school.fees.family.collect', $family) }}" class="card">
                    @csrf
                    <div class="card-header">
                        <h2 class="card-title">Receive family payment</h2>
                        <span class="font-display text-xl {{ $total > 0 ? 'text-danger' : 'text-success' }}">{{ money($total) }}</span>
                    </div>
                    <div class="card-body space-y-4">
                        @if ($total > 0)
                            <x-form.input name="amount" type="number" min="0.01" step="0.01" label="Amount" :value="$total" required hint="One receipt. Goes to the oldest vouchers of all the children first." />
                            <x-form.select name="method" label="Paid by" :options="\App\Models\FeePayment::METHODS" value="cash" required />
                            <x-form.input name="reference" label="Reference (bank / transaction no.)" maxlength="80" />
                            <x-form.input name="paid_on" type="date" label="Date" :value="today()->toDateString()" required />
                            @if ($lateFee > 0)
                                <label class="flex items-center gap-2 text-sm text-body"><input type="checkbox" name="waive_fine" value="1" class="checkbox"> Don't charge the late fee ({{ money($lateFee) }} a voucher)</label>
                            @endif
                            <button class="btn btn-primary w-full"><x-icon name="banknotes" size="4" /> Save payment</button>
                        @else
                            <p class="text-sm text-muted">Nothing to pay. Every child's vouchers are cleared.</p>
                        @endif
                    </div>
                </form>
            @endif

            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">Parents & guardian</h2>
                    @if ($canManage)<a href="{{ route('school.families.edit', $family) }}" class="text-sm font-semibold text-brand-text hover:underline">Edit</a>@endif
                </div>
                <dl class="divide-y divide-line text-sm">
                    @foreach ([
                        'Family no.' => $family->code,
                        'Father' => $family->father_name,
                        'Father\'s phone' => $family->father_phone,
                        'Father\'s CNIC / ID' => $family->father_national_id,
                        'Occupation' => $family->father_occupation,
                        'Mother' => $family->mother_name,
                        'Mother\'s phone' => $family->mother_phone,
                        'Guardian' => $family->guardian_name ? $family->guardian_name.($family->guardian_relation ? ' ('.$family->guardian_relation.')' : '') : null,
                        'Guardian\'s phone' => $family->guardian_phone,
                        'Email' => $family->email,
                        'Address' => collect([$family->address, $family->city])->filter()->join(', '),
                    ] as $label => $value)
                        <div class="flex gap-3 px-5 py-2.5"><dt class="w-32 shrink-0 text-muted">{{ $label }}</dt><dd class="min-w-0 break-words text-ink">
                            @if ($value && str_contains($label, 'phone'))<a href="tel:{{ preg_replace('/[^0-9+]/', '', $value) }}" class="text-brand-text hover:underline">{{ $value }}</a>@else{{ $value ?: '—' }}@endif
                        </dd></div>
                    @endforeach
                </dl>
                @if ($family->notes)<p class="border-t border-line px-5 py-4 text-sm whitespace-pre-line text-body">{{ $family->notes }}</p>@endif
            </section>

            @if ($canManage)
                <section class="card">
                    <div class="card-header"><div><h2 class="card-title">Same family twice?</h2><p class="mt-0.5 text-sm text-muted">Children admitted with a different phone end up in separate families. Join them here.</p></div></div>
                    @if ($lookalikes->isNotEmpty())
                        <ul class="divide-y divide-line border-b border-line">
                            @foreach ($lookalikes as $other)
                                <li class="flex flex-wrap items-center gap-3 px-5 py-3 text-sm">
                                    <a href="{{ route('school.families.show', $other) }}" class="min-w-0 flex-1 truncate"><span class="font-mono font-semibold text-ink">{{ $other->code }}</span> <span class="text-muted">· {{ $other->headName() }}, {{ $other->active_students_count }} {{ str('child')->plural($other->active_students_count) }}</span></a>
                                    <form method="POST" action="{{ route('school.families.merge', $family) }}" data-confirm="Move every child of {{ $other->code }} into {{ $family->code }}? {{ $other->code }} will be removed.">
                                        @csrf
                                        <input type="hidden" name="code" value="{{ $other->code }}">
                                        <button class="btn btn-secondary btn-sm">Join here</button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <form method="POST" action="{{ route('school.families.merge', $family) }}" class="card-body flex items-end gap-2" data-confirm="Move every child of that family into {{ $family->code }}? The other family number will be removed.">
                        @csrf
                        <x-form.input name="code" label="Other family no." placeholder="e.g. F-0042" class="min-w-0 flex-1" maxlength="20" required />
                        <button class="btn btn-secondary">Join</button>
                    </form>
                </section>
            @endif
        </div>
    </div>
</x-layouts.school>
