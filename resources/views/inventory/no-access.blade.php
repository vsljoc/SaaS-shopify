@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'Inventory')
@section('content')
<div class="page-head"><div><h1>Inventory</h1></div></div>
<div class="empty"><h2>Only owners and admins manage the stock</h2><p>Ask the owner of your workspace to make you an admin if you need to change it.</p></div>
@endsection
