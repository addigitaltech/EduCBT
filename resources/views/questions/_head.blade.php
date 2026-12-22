<div class="page-header">
    <div><h1>Question bank</h1><p>{{ \App\Support\Profile\Profile::current()->isSchool() ? 'Your school\'s questions, and the approved questions that come from the central bank.' : 'The central question bank: write, review and approve questions for schools.' }}</p></div>
    <div class="row">
        @can('questions.manage')<a class="btn btn-primary" href="{{ route('questions.create') }}"><i data-lucide="plus" class="icon" aria-hidden="true"></i><span>Write a question</span></a>@endcan
    </div>
</div>
<nav class="tabs" aria-label="Question bank sections">
    <a href="{{ route('questions.index') }}" @if (request()->routeIs('questions.*') && ! request()->routeIs('questions.create')) aria-current="page" @endif>Questions</a>
    <a href="{{ route('topics.index') }}" @if (request()->routeIs('topics.*')) aria-current="page" @endif>Topics and categories</a>
    @if (\App\Support\Profile\Profile::current()->isSchool() && auth()->user()->can('questions.import'))
        <a href="{{ route('imports.create', 'questions') }}">Import</a>
    @endif
</nav>
@include('questions._errors')
