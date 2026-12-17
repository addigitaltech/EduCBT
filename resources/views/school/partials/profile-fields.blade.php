<x-field name="name" label="School name" required :value="$profile->name" autocomplete="organization" />
<x-field name="short_name" label="Short name" :value="$profile->short_name" hint="Used where space is small, for example on report cards." />
<x-field name="address" label="Address" :value="$profile->address" />
<div class="grid-2">
    <x-field name="phone" label="Phone" :value="$profile->phone" />
    <x-field name="email" label="Email" type="email" :value="$profile->email" />
</div>
<div class="field">
    <label for="time_zone">Time zone</label>
    <select id="time_zone" name="time_zone">
        @foreach (['Africa/Lagos' => 'Nigeria (Africa/Lagos)', 'UTC' => 'UTC'] as $zone => $label)
            <option value="{{ $zone }}" @selected(old('time_zone', $profile->time_zone ?: 'Africa/Lagos') === $zone)>{{ $label }}</option>
        @endforeach
    </select>
    @error('time_zone')<p class="error" role="alert">{{ $message }}</p>@enderror
</div>
<div class="field">
    <span class="label">Logo <span class="optional">(optional)</span></span>
    @if ($profile->logo_path)
        <img class="logo-preview" src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($profile->logo_path) }}" alt="Current school logo">
        <label class="check"><input type="checkbox" name="remove_logo" value="1"><span>Remove the current logo</span></label>
    @endif
    <input id="logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp" aria-label="Upload a logo">
    <p class="hint">PNG, JPG or WebP, smaller than 1 MB.</p>
    @error('logo')<p class="error" role="alert">{{ $message }}</p>@enderror
</div>
