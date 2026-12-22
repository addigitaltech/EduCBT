{{-- Question content is stored as a sanitised HTML subset; it is cleaned again here before it is shown. Formulas between $ signs are drawn in the browser by the bundled library. --}}
<div class="q-text q-html" data-math>{!! \App\Domain\QuestionBank\Support\HtmlBasic::sanitize((string) $html) !!}</div>
