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
