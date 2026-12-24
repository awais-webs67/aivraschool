<x-layouts.school heading="Paper design" subheading="How your school's question papers look when printed. Each paper can still change these.">
    <x-slot:actions><a href="{{ route('school.papers.index') }}" class="btn btn-ghost"><x-icon name="arrow-left" size="4" /> Question papers</a></x-slot:actions>

    <form method="POST" action="{{ route('school.papers.design.save') }}" class="card max-w-3xl">
        @csrf @method('PUT')
        <div class="card-body grid gap-5 sm:grid-cols-2">
            <x-form.select name="header" label="Heading style" :value="$layout['header']" :options="['classic' => 'Classic: logo and name in the centre', 'boxed' => 'Boxed: heading inside a border', 'compact' => 'Compact: logo beside the name']" />
            <x-form.select name="mcq_columns" label="Multiple-choice options" :value="$layout['mcq_columns']" :options="[1 => 'One under another', 2 => 'Two in a row', 4 => 'Four in a row']" />
            <x-form.select name="font_size" label="Text size" :value="$layout['font_size']" :options="[12 => 'Small (fits more on a page)', 13 => 'Normal', 14 => 'Large', 15 => 'Extra large (junior classes)']" />
            <x-form.select name="sets" label="Sets" :value="$layout['sets']" :options="[1 => 'One set', 2 => 'Sets A and B', 3 => 'Sets A, B and C']" hint="Sets B and C mix the order of multiple-choice questions and their options. Each set gets its own answer key." />
            <fieldset class="sm:col-span-2">
                <legend class="label">Lines for the student to fill in</legend>
                <div class="grid gap-2 sm:grid-cols-3">
                    @foreach (\App\Models\QuestionPaper::HEADER_FIELDS as $key => $label)
                        <label class="flex items-center gap-2 text-sm text-body"><input type="checkbox" class="checkbox" name="fields[]" value="{{ $key }}" @checked(in_array($key, $layout['fields'], true))> {{ $label }}</label>
                    @endforeach
                </div>
            </fieldset>
            <div class="space-y-2 sm:col-span-2">
                <input type="hidden" name="show_logo" value="0"><label class="flex items-center gap-2 text-sm text-body"><input type="checkbox" class="checkbox" name="show_logo" value="1" @checked($layout['show_logo'])> Print the school logo</label>
                <input type="hidden" name="show_marks" value="0"><label class="flex items-center gap-2 text-sm text-body"><input type="checkbox" class="checkbox" name="show_marks" value="1" @checked($layout['show_marks'])> Marks beside each question and section</label>
                <input type="hidden" name="objective_separate" value="0"><label class="flex items-center gap-2 text-sm text-body"><input type="checkbox" class="checkbox" name="objective_separate" value="1" @checked($layout['objective_separate'])> Objective part on its own sheet (to collect it first)</label>
            </div>
            <x-form.input name="footer" label="Line at the end of the paper" :value="$layout['footer']" maxlength="120" class="sm:col-span-2" />
        </div>
        <div class="flex justify-end border-t border-line px-5 py-4"><button class="btn btn-primary">Save design</button></div>
    </form>
</x-layouts.school>
