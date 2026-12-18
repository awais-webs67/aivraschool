<x-layouts.school :heading="'Edit family '.$family->code" subheading="These details are shared: saving updates every child's record in the family.">
    <x-slot:actions>
        <a href="{{ route('school.families.show', $family) }}" class="btn btn-ghost"><x-icon name="arrow-left" size="4" /> Back</a>
    </x-slot:actions>

    <form method="POST" action="{{ route('school.families.update', $family) }}" class="max-w-4xl space-y-6">
        @csrf
        @method('PUT')

        <section class="card">
            <div class="card-header"><h2 class="card-title">Family</h2></div>
            <div class="card-body grid gap-5 sm:grid-cols-2">
                <x-form.input name="code" label="Family no." :value="$family->code" required maxlength="20" hint="Change it if your school already uses its own family numbers." />
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h2 class="card-title">Parents & guardian</h2></div>
            <div class="card-body grid gap-5 sm:grid-cols-2">
                <x-form.input name="father_name" label="Father's name" :value="$family->father_name" maxlength="120" />
                <x-form.input name="father_phone" type="tel" label="Father's phone" :value="$family->father_phone" maxlength="30" hint="New children with this number join this family." />
                <x-form.input name="father_national_id" label="Father's CNIC / ID" :value="$family->father_national_id" maxlength="40" />
                <x-form.input name="father_occupation" label="Father's occupation" :value="$family->father_occupation" maxlength="80" />
                <x-form.input name="mother_name" label="Mother's name" :value="$family->mother_name" maxlength="120" />
                <x-form.input name="mother_phone" type="tel" label="Mother's phone" :value="$family->mother_phone" maxlength="30" />
                <x-form.input name="guardian_name" label="Guardian's name" :value="$family->guardian_name" maxlength="120" hint="If someone other than the parents looks after the children." />
                <x-form.input name="guardian_relation" label="Guardian's relation" :value="$family->guardian_relation" maxlength="40" placeholder="e.g. Uncle" />
                <x-form.input name="guardian_phone" type="tel" label="Guardian's phone" :value="$family->guardian_phone" maxlength="30" />
                <x-form.input name="email" type="email" label="Email" :value="$family->email" maxlength="150" />
                <x-form.input name="address" label="Address" :value="$family->address" maxlength="255" class="sm:col-span-2" />
                <x-form.input name="city" label="City" :value="$family->city" maxlength="80" />
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h2 class="card-title">Notes</h2></div>
            <div class="card-body">
                <x-form.textarea name="notes" label="Notes for the office" :value="$family->notes" rows="3" maxlength="2000" />
            </div>
        </section>

        <div class="flex justify-end"><button class="btn btn-primary">Save family</button></div>
    </form>
</x-layouts.school>
