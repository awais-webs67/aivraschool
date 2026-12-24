@php
    $registerOn = \App\Services\RegistrationService::enabled();
    $ready = collect($modules)->reject(fn ($m) => ! empty($m['soon']));
    $soon = collect($modules)->filter(fn ($m) => ! empty($m['soon']))->pluck('label');
    $cur = \App\Models\Setting::currency();
    $today = now();
    $register = [[1, 'Ayesha Khan', 'P'], [2, 'Bilal Ahmed', 'P'], [3, 'Fatima Noor', 'P'], [4, 'Hamza Ali', 'A'], [5, 'Maryam Iqbal', 'P'], [6, 'Usman Tariq', 'P'], [7, 'Zainab Raza', 'P']];
@endphp
<x-layouts.marketing title="All-in-One School Management System" description="AivraSol is a school management system for admissions, attendance, fees, exams and question papers, timetable, diary and parent communication. Every school gets its own private portal. Book a free demo.">
    @push('head')
        <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    @endpush

    {{-- Hero: the register a class teacher fills in every morning --}}
    <section class="site-hero">
        <div class="container-x grid items-center gap-12 px-4 pt-12 pb-16 sm:px-6 md:pt-16 lg:grid-cols-[1.05fr_1fr] lg:gap-16 lg:px-8 lg:pt-20 lg:pb-24">
            <div class="max-w-[36rem]">
                <h1 class="site-h1">{{ trim($content['hero_title'].' '.$content['hero_highlight']) }}</h1>
                <p class="mt-6 text-lg leading-relaxed text-body">{{ $content['hero_subtitle'] }}</p>
                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    @if ($registerOn)
                        <a href="{{ route('register') }}" class="btn btn-primary btn-lg">Register your school</a>
                        <a href="#demo" class="btn btn-secondary btn-lg">Book a free demo</a>
                    @else
                        <a href="#demo" class="btn btn-primary btn-lg">Book a free demo</a>
                        <a href="#pricing" class="btn btn-secondary btn-lg">See pricing</a>
                    @endif
                </div>
                <ul class="mt-8 flex flex-wrap gap-x-6 gap-y-2 text-sm text-body">
                    @foreach ($content['hero_points'] as $point)
                        <li class="flex items-center gap-2"><x-icon name="check" size="4" class="shrink-0 text-success" /> {{ $point }}</li>
                    @endforeach
                </ul>
            </div>

            <figure class="register" data-register>
                <figcaption class="register-head">
                    <span>
                        <span class="block text-base font-semibold text-ink">Class 7-B attendance</span>
                        <span class="block text-sm text-muted">{{ $today->format('l, j F') }}</span>
                    </span>
                    <span class="text-sm text-muted">Try it: tap P or A</span>
                </figcaption>
                <ol class="register-rows">
                    @foreach ($register as [$roll, $name, $mark])
                        <li class="register-row">
                            <span class="register-roll tabular">{{ $roll }}</span>
                            <span class="register-name">{{ $name }}</span>
                            <fieldset class="register-mark">
                                <legend class="sr-only">{{ $name }}</legend>
                                @foreach (['P' => 'Present', 'A' => 'Absent'] as $value => $label)
                                    <label>
                                        <input type="radio" name="r{{ $roll }}" value="{{ $value }}" data-name="{{ $name }}" @checked($mark === $value)>
                                        <span aria-hidden="true">{{ $value }}</span>
                                        <span class="sr-only">{{ $label }}</span>
                                    </label>
                                @endforeach
                            </fieldset>
                        </li>
                    @endforeach
                </ol>
                <div class="register-foot" aria-live="polite">
                    <p class="text-sm text-ink"><strong data-present class="tabular">6</strong> present, <strong data-absent class="tabular">1</strong> absent</p>
                    <p class="text-sm text-body" data-register-note>Hamza Ali's parents see the absence in their parent portal.</p>
                </div>
            </figure>
        </div>
    </section>

    {{-- A school day: a real sequence, by the clock --}}
    <section id="features" class="bg-canvas py-16 sm:py-20 lg:py-28" aria-labelledby="day-title">
        <div class="container-x grid gap-12 px-4 sm:px-6 lg:grid-cols-[22rem_1fr] lg:gap-16 lg:px-8">
            <div class="lg:sticky lg:top-28 lg:self-start">
                <h2 id="day-title" class="site-h2">A school day, on one system</h2>
                <p class="mt-4 text-body">Teachers, the office, the principal and parents each sign in and see their part of the same day. Nothing is typed twice.</p>
            </div>
            <ol class="day">
                @foreach ([
                    ['7:45 am', 'Attendance', 'Class teachers mark the register on their phone. The principal sees which classes are done; parents see absences in their portal.',
                        ['Class 7-B: 38 present, 2 absent', 'Class 8-A: not marked yet', 'Staff: 41 of 43 in']],
                    ['8:20 am', 'Cover for a teacher on leave', 'The office approves Ms Sana\'s leave, picks free teachers for her periods, and the timetable shows the substitutes.',
                        ['Period 2, Class 6-A English: Mr Imran', 'Period 5, Class 7-B English: Ms Hira']],
                    ['1:30 pm', 'Diary and homework', 'Each subject teacher posts the day\'s homework for their class. Parents read it the same afternoon.',
                        ['Maths: Exercise 4.2, questions 1 to 6', 'Urdu:|سبق نمبر ۵ کی مشق']],
                    ['2:15 pm', 'Fee counter', 'A father pays for two children at once. The family statement clears both, and the receipt prints with the balance.',
                        ['Received '.$cur.' 12,700 for 2 children', 'Family balance: 0']],
                    ['8:00 pm', 'Parents at home', 'From any phone: attendance, diary, results and fee balance, and a message to the class teacher if something is wrong.',
                        ['Message to Ms Ayesha: Hamza has a fever today']],
                ] as [$time, $title, $text, $lines])
                    <li class="day-item">
                        <p class="day-time tabular">{{ $time }}</p>
                        <div class="min-w-0">
                            <h3 class="text-lg font-semibold text-ink">{{ $title }}</h3>
                            <p class="mt-1.5 max-w-[60ch] text-body">{{ $text }}</p>
                            <ul class="day-screen" aria-label="On screen">
                                @foreach ($lines as $line)
                                    @if (str_contains($line, '|'))
                                        @php [$label, $urdu] = explode('|', $line, 2); @endphp
                                        <li>{{ $label }} <span class="font-urdu" lang="ur" dir="rtl">{{ $urdu }}</span></li>
                                    @else
                                        <li>{{ $line }}</li>
                                    @endif
                                @endforeach
                            </ul>
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- Exams: the strongest part of the product, shown as the paper itself --}}
    <section id="exams" class="bg-navy py-16 text-white sm:py-20 lg:py-28" aria-labelledby="exams-title">
        <div class="container-x grid items-start gap-12 px-4 sm:px-6 lg:grid-cols-2 lg:gap-16 lg:px-8">
            <div>
                <h2 id="exams-title" class="site-h2 text-white">From question paper to report card</h2>
                <p class="mt-4 max-w-[52ch] text-white/75">Teachers build the paper in AivraSol with the right answers marked, so the answer key, the marking and the analysis come from the same paper.</p>
                <ol class="steps mt-10">
                    @foreach ([
                        ['Write', 'Sections and questions one by one: multiple choice, true/false, fill in the blank, matching, short and long. Equations, tables and diagrams. English or Urdu.'],
                        ['Approve', 'The teacher sends it to the principal, who approves it or sends it back with a note. Approved papers are locked.'],
                        ['Print', 'The paper and its answer key, in sets A, B and C with the multiple-choice questions in a different order.'],
                        ['Mark', 'Enter marks by question. For multiple choice, type the letters the student chose; they are checked against the key of their set.'],
                        ['Results', 'Totals go to the result sheet and report cards, with positions and grades, and a view of which questions and chapters students found hard.'],
                    ] as [$title, $text])
                        <li><h3 class="font-semibold">{{ $title }}</h3><p class="mt-1 text-sm leading-relaxed text-white/70">{{ $text }}</p></li>
                    @endforeach
                </ol>
            </div>

            <div class="space-y-4" aria-label="A printed question paper">
                <div class="paper-sheet-demo">
                    <div class="flex items-start justify-between gap-4 border-b-2 border-ink pb-3">
                        <div>
                            <p class="font-bold text-ink">Greenfield Grammar School</p>
                            <p class="text-sm text-ink">Mid-term examination, Science</p>
                        </div>
                        <span class="shrink-0 border-2 border-ink px-2 py-0.5 text-sm font-bold text-ink">Set B</span>
                    </div>
                    <p class="mt-2 flex justify-between text-xs text-body"><span>Class 7</span><span>Time allowed: 2 h</span><span>Total marks: 50</span></p>
                    <p class="mt-4 flex justify-between border-b border-ink pb-1 text-sm font-semibold text-ink"><span>Section A: Objective</span><span>10 × 1 = 10</span></p>
                    <div class="mt-3 grid grid-cols-[1.5rem_1fr_auto] gap-x-2 text-sm text-ink">
                        <span class="font-semibold">1.</span>
                        <div>
                            <p>Which part of a plant makes its food?</p>
                            <p class="mt-1 grid grid-cols-2 gap-x-6 gap-y-0.5 text-body"><span>(a) Root</span><span>(b) Stem</span><span>(c) Leaf</span><span>(d) Flower</span></p>
                        </div>
                        <span class="text-xs">(1)</span>
                    </div>
                    <div class="mt-3 grid grid-cols-[1.5rem_1fr_auto] gap-x-2 text-sm text-ink">
                        <span class="font-semibold">2.</span>
                        <p>Water boils at <span class="whitespace-nowrap">100&nbsp;°C</span> at sea level. <span class="text-body">True / False</span></p>
                        <span class="text-xs">(1)</span>
                    </div>
                </div>
                <div class="paper-sheet-demo" lang="ur" dir="rtl">
                    <p class="flex justify-between border-b border-ink pb-1 text-sm font-semibold text-ink"><span class="font-urdu">حصہ الف: معروضی حصہ</span><bdi>10 × 1 = 10</bdi></p>
                    <p class="font-urdu mt-2 text-ink">۱. پاکستان کا قومی پھول کون سا ہے؟</p>
                    <p class="font-urdu grid grid-cols-4 text-body"><span>(الف) گلاب</span><span>(ب) چنبیلی</span><span>(ج) کنول</span><span>(د) سورج مکھی</span></p>
                </div>
                <p class="text-sm text-white/60">Urdu papers print right to left in Nastaliq; equations stay left to right.</p>
            </div>
        </div>
    </section>

    {{-- Fees: the three-part voucher every parent knows --}}
    <section class="py-16 sm:py-20 lg:py-28" aria-labelledby="fees-title">
        <div class="container-x px-4 sm:px-6 lg:px-8">
            <div class="grid gap-6 lg:grid-cols-[1fr_1.2fr] lg:items-end lg:gap-16">
                <h2 id="fees-title" class="site-h2">Fee vouchers for the whole school in one go</h2>
                <p class="text-body">Generate the month's invoices for every class, print three-part vouchers for the bank, and record payments at the counter. Sibling discounts, scholarships and late fees are worked out for you, and the defaulters list is always current.</p>
            </div>
            <div class="voucher mt-10" aria-label="A three-part fee voucher">
                @foreach (['Bank copy', 'School copy', 'Parent copy'] as $copy)
                    <div class="voucher-copy {{ $loop->index > 0 ? 'hidden md:block' : '' }}">
                        <p class="flex items-center justify-between gap-2 text-sm"><span class="font-semibold text-ink">Greenfield Grammar School</span><span class="rounded bg-ink px-1.5 py-0.5 text-[11px] font-semibold text-white">{{ $copy }}</span></p>
                        <dl class="mt-3 grid grid-cols-2 gap-y-1 text-xs text-body"><dt>Student</dt><dd class="text-right text-ink">Ayesha Khan, 7-B</dd><dt>Month</dt><dd class="text-right text-ink">{{ $today->format('F Y') }}</dd><dt>Due date</dt><dd class="text-right text-ink">10 {{ $today->format('M') }}</dd></dl>
                        <table class="mt-3 w-full text-sm">
                            <tbody class="text-body">
                                <tr><td>Tuition fee</td><td class="text-right tabular">6,500</td></tr>
                                <tr><td>Computer lab</td><td class="text-right tabular">500</td></tr>
                                <tr><td>Sibling discount</td><td class="text-right tabular">−650</td></tr>
                            </tbody>
                            <tfoot>
                                <tr class="border-t border-ink font-semibold text-ink"><td class="pt-1.5">Payable ({{ $cur }})</td><td class="pt-1.5 text-right tabular">6,350</td></tr>
                                <tr class="text-xs text-muted"><td>After due date</td><td class="text-right tabular">6,850</td></tr>
                            </tfoot>
                        </table>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- What is in it today, and what is not yet --}}
    <section id="modules" class="border-t border-line bg-canvas py-16 sm:py-20 lg:py-28" aria-labelledby="modules-title">
        <div class="container-x px-4 sm:px-6 lg:px-8">
            <h2 id="modules-title" class="site-h2 max-w-2xl">What you get</h2>
            <p class="mt-4 max-w-[60ch] text-body">All of this is in AivraSol today. Your plan decides which parts your school uses.</p>
            <div class="included mt-12">
                @foreach ([
                    'Students and families' => ['Student profiles and guardians', 'Families: siblings on one account and one statement', 'Admissions and enquiries with follow-ups', 'Promotion to the next class', 'Leaving and character certificates, ID cards'],
                    'Daily work' => ['Student and staff attendance', 'Timetable and substitutions', 'Diary and homework', 'Lesson plans', 'Discipline and teacher observations'],
                    'Exams and results' => ['Question papers with answer keys, in English or Urdu', 'Marks by question or by total', 'Grades, positions and report cards', 'Result and question analysis'],
                    'Fees and money' => ['Monthly invoices for the whole school', 'Three-part vouchers, receipts, family statements', 'Discounts, scholarships and late fees', 'Defaulters list', 'School expenses'],
                    'Office' => ['Front desk: visitors and complaints', 'Leave requests and approvals', 'Reports you can download'],
                    'People and access' => ['A login for the principal, school admins, teachers and parents', 'Admins see only the modules you give them', 'Teachers see only their own classes', 'Two-step sign-in for staff'],
                    'Talking to parents' => ['Notices and circulars', 'Messages between parents and teachers', 'Parent portal on any phone'],
                ] as $group => $items)
                    <div>
                        <h3 class="font-semibold text-ink">{{ $group }}</h3>
                        <ul class="mt-3 space-y-2 text-sm text-body">
                            @foreach ($items as $item)<li>{{ $item }}</li>@endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
            @if ($soon->isNotEmpty())
                <p class="mt-12 max-w-[72ch] border-t border-line pt-6 text-sm text-body"><span class="font-semibold text-ink">Not built yet:</span> {{ $soon->join(', ', ' and ') }}, and SMS or WhatsApp messages. We'll tell you before we promise a date.</p>
            @endif
        </div>
    </section>

    {{-- Pricing --}}
    <section id="pricing" class="py-16 sm:py-20 lg:py-28" aria-labelledby="pricing-title">
        <div class="container-x px-4 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-end justify-between gap-6">
                <div>
                    <h2 id="pricing-title" class="site-h2">Pricing</h2>
                    <p class="mt-4 max-w-[56ch] text-body">Monthly, yearly, lifetime or per student. Every plan starts with a free trial.</p>
                </div>
                @if ($plans->isNotEmpty() && count($currencies) > 1)
                    <script type="application/json" id="currency-data">{!! json_encode(['base' => $currencies[0]['code'], 'currencies' => $currencies, 'default' => \App\Models\Setting::get('website_default_currency', 'auto')], JSON_HEX_TAG) !!}</script>
                    <div class="relative">
                        <button type="button" class="btn btn-secondary" data-menu="#currency-menu" aria-haspopup="true" aria-expanded="false">
                            <x-icon name="globe" size="4" /> Prices in <span class="font-bold" data-currency-label>{{ $currencies[0]['code'] }}</span> <x-icon name="chevron-down" size="4" />
                        </button>
                        <div id="currency-menu" hidden class="menu right-0" role="menu" aria-label="Currency">
                            @foreach ($currencies as $currency)
                                <button type="button" class="menu-item" role="menuitemradio" data-currency="{{ $currency['code'] }}" aria-checked="{{ $loop->first ? 'true' : 'false' }}">
                                    <span class="truncate">{{ $currency['name'] }}</span><span class="font-semibold">{{ $currency['code'] }}</span>
                                </button>
                            @endforeach
                        </div>
                        <p data-currency-note hidden class="mt-1 text-right text-xs text-muted">Prices shown in your currency.</p>
                    </div>
                @endif
            </div>

            @if ($plans->isEmpty())
                <p class="mt-10 text-body">Pricing is set for each school. <a href="#demo" class="font-semibold text-brand-text underline underline-offset-2">Ask us for a quote</a>.</p>
            @else
                <div class="plans mt-10 {{ $plans->count() >= 3 ? 'lg:grid-cols-3' : '' }}">
                    @foreach ($plans as $plan)
                        @php
                            $amount = $plan->headlinePrice();
                            $ctaUrl = $plan->cta_mode !== 'contact' && $registerOn ? route('register', ['plan' => $plan->slug]) : '#demo';
                            $included = collect($plan->modules)->filter(fn ($key) => $ready->has($key));
                        @endphp
                        <article class="plan {{ $plan->is_featured ? 'plan-featured' : '' }}">
                            <div class="flex items-baseline justify-between gap-3">
                                <h3 class="text-xl font-semibold">{{ $plan->name }}</h3>
                                @if ($plan->is_featured)<span class="text-sm font-medium opacity-80">Most chosen</span>@endif
                            </div>
                            <p class="mt-1 min-h-10 text-sm opacity-80">{{ $plan->tagline }}</p>
                            <p class="mt-6 flex flex-wrap items-baseline gap-x-1.5 gap-y-1">
                                <span class="tabular text-4xl font-semibold tracking-tight" data-price="{{ (float) $amount }}" @foreach ($plan->prices ?? [] as $code => $fixed) @if ($fixed !== null && $fixed !== '') data-price-{{ strtolower($code) }}="{{ (float) $fixed }}" @endif @endforeach>{{ money($amount) }}</span>
                                <span class="text-sm opacity-75">{{ $plan->priceUnit() }}</span>
                            </p>
                            <p class="mt-2 text-sm opacity-75">{{ $plan->max_students ? 'Up to '.number_format($plan->max_students).' students' : 'Any number of students' }}</p>
                            <ul class="plan-list">
                                @foreach ($included->take(9) as $key)
                                    <li>{{ $modules[$key]['label'] }}</li>
                                @endforeach
                                @if ($included->count() > 9)<li class="opacity-75">and {{ $included->count() - 9 }} more</li>@endif
                            </ul>
                            <a href="{{ $ctaUrl }}" class="btn mt-8 w-full {{ $plan->is_featured ? 'bg-white text-navy hover:bg-brand-tint' : 'btn-primary' }}">{{ $plan->ctaLabel() }}</a>
                        </article>
                    @endforeach
                </div>
            @endif
            <p class="mt-8 text-sm text-body">A large school, a college or several campuses? <a href="#demo" class="font-semibold text-brand-text underline underline-offset-2">Ask for a custom plan</a>, including lifetime licences.</p>
        </div>
    </section>

    {{-- Each school's own portal, and how its data is kept --}}
    <section id="security" class="border-t border-line bg-canvas py-16 sm:py-20 lg:py-28" aria-labelledby="security-title">
        <div class="container-x grid gap-12 px-4 sm:px-6 lg:grid-cols-[1fr_1.2fr] lg:gap-16 lg:px-8">
            <div>
                <h2 id="security-title" class="site-h2">Your school's own portal. Your school's data.</h2>
                <p class="mt-4 max-w-[52ch] text-body">When your school joins, it gets its own address with your name and logo on the login page. Staff and parents sign in there, and no other school can see your records.</p>
                <p class="url-bar mt-8"><x-icon name="lock" size="4" class="shrink-0 text-success" /><span class="truncate">{{ $appHost }}/<strong class="text-ink">yourschool</strong></span></p>
            </div>
            <dl class="facts">
                @foreach ([
                    'Kept apart' => 'Every record belongs to one school. Each page and each file checks the school and the person signed in.',
                    'Only what each person needs' => 'Admins get the modules you give them, teachers their own classes, parents their own children.',
                    'Safer sign-in' => 'Passwords that must have letters and numbers, lockout after repeated wrong tries, and two-step sign-in for staff.',
                    'Backed up every night' => 'Each backup is read back before it is kept, can be encrypted, and can be copied to a second location.',
                    'A record of changes' => 'Approvals, marks, fee payments and settings changes are logged with who made them and when.',
                ] as $term => $detail)
                    <div><dt class="font-semibold text-ink">{{ $term }}</dt><dd class="mt-1 text-sm leading-relaxed text-body">{{ $detail }}</dd></div>
                @endforeach
            </dl>
        </div>
    </section>

    @if ($content['testimonials'])
        <section class="py-16 sm:py-20" aria-labelledby="testimonials-title">
            <div class="container-x px-4 sm:px-6 lg:px-8">
                <h2 id="testimonials-title" class="site-h2">What schools say</h2>
                <div class="mt-10 grid gap-x-12 gap-y-10 md:grid-cols-2 lg:grid-cols-3">
                    @foreach ($content['testimonials'] as $t)
                        <figure class="border-l-2 border-brand pl-5">
                            <blockquote class="text-body"><p class="leading-relaxed break-words">“{{ $t['quote'] }}”</p></blockquote>
                            <figcaption class="mt-4 text-sm"><span class="block font-semibold text-ink">{{ $t['name'] }}</span><span class="block text-muted">{{ collect([$t['role'] ?? null, $t['school'] ?? null])->filter()->join(', ') }}</span></figcaption>
                        </figure>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- FAQ --}}
    <section id="faq" class="py-16 sm:py-20 lg:py-28" aria-labelledby="faq-title">
        <div class="container-x grid gap-10 px-4 sm:px-6 lg:grid-cols-[22rem_1fr] lg:gap-16 lg:px-8">
            <div>
                <h2 id="faq-title" class="site-h2">Questions schools ask</h2>
                <p class="mt-4 text-body">Something else? <a href="#demo" class="font-semibold text-brand-text underline underline-offset-2">Ask our team</a>.</p>
            </div>
            <div class="faq">
                @foreach ($faqs as [$q, $a])
                    <details @if ($loop->first) open @endif>
                        <summary>{{ $q }}<x-icon name="chevron-down" size="5" class="shrink-0 text-muted" /></summary>
                        <p>{{ $a }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Demo request --}}
    <section id="demo" class="bg-navy py-16 text-white sm:py-20 lg:py-24" aria-labelledby="demo-title">
        <div class="container-x grid gap-12 px-4 sm:px-6 lg:grid-cols-[1fr_1.15fr] lg:gap-16 lg:px-8">
            <div>
                <h2 id="demo-title" class="site-h2 text-white">See it with your own school</h2>
                <p class="mt-4 max-w-[48ch] text-white/75">Tell us about your school. We'll call to set up a walkthrough for your staff and a free trial, and help bring in your students and fee data from Excel.</p>
            </div>
            <div class="rounded-lg bg-white p-6 text-ink sm:p-8">
                @if (session('demo_success'))
                    <div class="py-10 text-center" role="status">
                        <x-icon name="check-circle" size="8" class="mx-auto text-success" />
                        <p class="mt-4 text-2xl font-semibold text-ink">Request received</p>
                        <p class="mx-auto mt-2 max-w-sm text-body">{{ session('demo_success') }}</p>
                    </div>
                @else
                    <form method="POST" action="{{ route('demo-request') }}" class="grid gap-4 sm:grid-cols-2">
                        @csrf
                        <x-form.input name="name" label="Your name" required autocomplete="name" />
                        <x-form.input name="school_name" label="School name" required autocomplete="organization" />
                        <x-form.input name="phone" type="tel" label="Phone / WhatsApp" required autocomplete="tel" placeholder="Include country code" />
                        <x-form.input name="email" type="email" label="Email" autocomplete="email" />
                        <x-form.input name="city" label="City and country" autocomplete="address-level2" />
                        <x-form.input name="students" type="number" min="1" label="Number of students" />
                        <x-form.textarea name="message" label="Anything we should know?" class="sm:col-span-2" rows="3" />
                        <button class="btn btn-primary btn-lg sm:col-span-2">Request a demo</button>
                        <p class="text-xs text-muted sm:col-span-2">We only use your details to contact you about AivraSol.</p>
                    </form>
                @endif
            </div>
        </div>
    </section>
</x-layouts.marketing>
