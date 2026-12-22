@extends('layouts.admin', ['console' => true, 'nav' => 'editor-ai'])

@section('title', 'Editor AI')

@section('content')
<div class="page-head"><div><h1>Editor AI</h1><p>Connect an OpenAI Platform API key for the in-editor assistant. The key stays on this server. ChatGPT subscriptions and API billing are separate.</p></div></div>
@if (session('status'))<div class="alert" role="status">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert--bad" role="alert">Check the model and key values.</div>@endif
<section class="sheet"><form method="POST" action="{{ route('platform.editor-ai.update') }}" autocomplete="off">@csrf @method('PUT')
    <p><label><input type="checkbox" name="enabled" value="1" @checked($settings['enabled'])> Enable editor AI</label></p>
    <p><label><input type="checkbox" name="consent" value="1" @checked($settings['consent'])> Allow editor requests to be sent to OpenAI when a user submits them. Site page data stays on this server.</label></p>
    <p>API key: {{ $settings['has_key'] ? 'Saved' : 'Not set' }}. Enter a new key to replace it.</p>
    <p><label for="ai-key">OpenAI API key</label><input class="input" id="ai-key" name="api_key" type="password" autocomplete="new-password" maxlength="500"></p>
    <p><label for="ai-model">Model</label><input class="input" id="ai-model" name="model" value="{{ $settings['model'] }}" maxlength="100" required></p>
    <p><label><input type="checkbox" name="remove_key" value="1"> Remove saved key and disable AI</label></p>
    <button class="btn" type="submit">Save AI settings</button>
</form></section>
@endsection
