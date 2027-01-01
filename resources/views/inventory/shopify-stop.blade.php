{{-- The way from Shopify broke off (ShopifySignInController). The person may not be signed in here. Needs $why. --}}
@extends('layouts.state')

@section('title', 'Open the app again')
@section('code', '')
@section('heading', 'Open the app in Shopify again')

@section('content')
    <p>{{ $why }} Nothing was connected and nothing was changed.</p>
    <p>In your Shopify admin go to Apps and open the app there. You come back here by yourself.</p>
@endsection

@section('actions')
    <a class="btn" href="https://admin.shopify.com/">Go to your Shopify admin</a>
@endsection
