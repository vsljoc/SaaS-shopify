@extends('layouts.storefront')
@section('title', $policy['title'])
@section('description', $policy['title'].' of '.$content['brand_name'].'.')
@section('content')
<div class="sf-page"><div class="wrap">@include('partials.policy')</div></div>
@endsection
