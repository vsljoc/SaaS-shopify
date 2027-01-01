{{-- Many products at once from a CSV file: check first, then import. --}}
@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'products'])
@section('title', 'Import products')
@section('content')
<div class="page-head"><div><p><a class="link" href="{{ route('sites.products', $site->id) }}">Products</a></p><h1>Import products</h1><p>From a CSV file, such as one saved from Excel or exported from Shopify.</p></div>
<div class="page-head__actions"><a class="btn btn--secondary" href="{{ route('sites.products.import.sample', $site->id) }}">Download a sample file</a></div></div>
@if ($errors->any())<div class="alert alert--bad" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
@if ($result)
<section class="sheet cal-sheet" aria-labelledby="import-result" role="status"><div class="cal-head"><h2 id="import-result">{{ $result['saved'] ? 'Done' : 'Checked, nothing is saved yet' }}</h2></div>
<p>{{ $result['added'] }} {{ $result['saved'] ? 'added' : 'new' }}, {{ $result['updated'] }} {{ $result['saved'] ? 'updated' : 'to update' }}, {{ count($result['problems']) + $result['more'] }} with a problem.@unless ($result['saved']) Choose the file again below to import it. @endunless</p>
@if ($result['problems'])<div class="table-wrap"><table class="table table--stack"><thead><tr><th scope="col">Line</th><th scope="col">Product</th><th scope="col">What is wrong</th></tr></thead><tbody>@foreach ($result['problems'] as $p)<tr><td data-label="Line">{{ $p['line'] }}</td><td data-label="Product">{{ $p['name'] ?: '—' }}</td><td data-label="What is wrong">{{ $p['why'] }}</td></tr>@endforeach</tbody></table></div>@if ($result['more'])<p class="hint">And {{ $result['more'] }} more.</p>@endif @endif
</section>
@endif
<section class="sheet cal-sheet" aria-labelledby="import-title"><div class="cal-head"><h2 id="import-title">Choose the file</h2></div>
<form method="POST" action="{{ route('sites.products.import.run', $site->id) }}" enctype="multipart/form-data">@csrf
<div class="field"><label class="label" for="file">CSV file</label><input class="input" id="file" name="file" type="file" accept=".csv,text/csv" required><p class="hint">Up to {{ \App\Services\ProductImport::MOST }} products and 4 MB.</p></div>
<div class="form-actions"><button class="btn btn--secondary" name="do" value="check">Check the file</button><button class="btn" name="do" value="import">Import</button></div></form></section>
<section class="sheet cal-sheet" aria-labelledby="import-how"><div class="cal-head"><h2 id="import-how">Good to know</h2></div>
<ul class="hint"><li>The first line holds the headings. Name and Price are needed, the rest may be left out.</li><li>A product comes in as a draft unless its status says published.</li><li>If an SKU is in your shop already, that product is updated with the columns that are filled in.</li><li>Rows with the same name become one product with variants, when the option columns are filled in.</li><li>Pictures don’t come along. Add them in the product.</li></ul></section>
@endsection
