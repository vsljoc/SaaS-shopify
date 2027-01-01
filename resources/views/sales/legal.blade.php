@extends('layouts.public')
@section('title', $page['title'])
@section('description', $page['title'].' of '.config('platform.name').'.')
@section('content')
<section class="sale-sec sale-sec--white"><div class="wrap">@include('partials.policy', ['policy' => $page])</div></section>
@endsection
