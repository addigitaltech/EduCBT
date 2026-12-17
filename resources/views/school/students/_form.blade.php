@php($isNew = $student === null)
@if ($isNew)
    <x-field name="admission_no" label="Admission number" required autocomplete="off" hint="Letters, numbers and . _ @ / - only. This is the student's sign-in ID and cannot be changed later." />
@else
    <x-field name="admission_display" label="Admission number" :value="$student->admission_no" readonly hint="The admission number cannot be changed." />
@endif
<div class="grid-2">
    <x-field name="first_name" label="First name" required :value="$student?->first_name" autocomplete="off" />
    <x-field name="last_name" label="Last name" required :value="$student?->last_name" autocomplete="off" />
</div>
<x-field name="other_names" label="Other names" :value="$student?->other_names" autocomplete="off" />
<div class="grid-2">
    <div class="field">
        <label for="gender">Gender <span class="optional">(optional)</span></label>
        <select id="gender" name="gender">
            <option value="">Not stated</option>
            @foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $value => $label)
                <option value="{{ $value }}" @selected(old('gender', $student?->gender) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('gender')<p class="error" role="alert">{{ $message }}</p>@enderror
    </div>
    <x-field name="date_of_birth" label="Date of birth" type="date" :value="$student?->date_of_birth?->toDateString()" />
</div>
<x-field name="admitted_on" label="Date admitted" type="date" :value="$student?->admitted_on?->toDateString()" />
