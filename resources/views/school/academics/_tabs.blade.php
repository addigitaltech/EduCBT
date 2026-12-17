<div class="page-header"><div><h1>Academics</h1></div></div>
<nav class="tabs" aria-label="Academics sections">
    <a href="{{ route('academics.sessions') }}" @if (request()->routeIs('academics.sessions')) aria-current="page" @endif>Sessions and terms</a>
    <a href="{{ route('academics.classes') }}" @if (request()->routeIs('academics.classes*')) aria-current="page" @endif>Classes and arms</a>
    <a href="{{ route('academics.subjects') }}" @if (request()->routeIs('academics.subjects*')) aria-current="page" @endif>Subjects</a>
</nav>
@if ($errors->any())
    <div class="alert alert--bad" role="alert">
        <i data-lucide="circle-alert" class="icon" aria-hidden="true"></i>
        <div>
            <strong>Please fix the following:</strong>
            <ul style="margin: 0.25rem 0 0; padding-left: 1.25rem">
                @foreach (array_unique($errors->all()) as $message)<li>{{ $message }}</li>@endforeach
            </ul>
        </div>
    </div>
@endif
