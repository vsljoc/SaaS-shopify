@extends('layouts.app')

@section('content')
    <div class="container">
        <h1>Create {{ $slot }} Store</h1>
        <p>Welcome to the  {{ $slot }} Store creation page!</p>
    </div>

    <form action="{{route($method)}}" method="post">
        @csrf
        @method('POST')
        <div class="form-group">
            <label class="form-label" for="store_name">Store Name:</label>
            <input class="form-control" type="text" id="store_name" value="{{old('store_name')}}" name="store_name" required>
            <div>
                @error('store_name')
                    <span class="text-danger">{{ $message }}</span>
                @enderror
            </div>
        </div>
        <div class="form-group">
            <label class="form-label" for="domain">Domain Name:</label>
            <input class="form-control" type="text" id="domain" value="{{old('domain')}}" name="domain" required>
            <div>
                @error('domain')
                    <span class="text-danger">{{ $message }}</span>
                @enderror
            </div>
        </div>
        <button class="btn btn-primary" type="submit">Create E-commerce Store</button>
    </form>
@endsection
