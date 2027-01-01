<section class="sale-sec sale-sec--white" id="questions"><div class="wrap sale-stack">
    <h2>Questions</h2>
    <div class="sale-faq">@foreach ($faq as [$question, $answer])<div><h3>{{ $question }}</h3><p>{{ $answer }}</p></div>@endforeach</div>
</div></section>
