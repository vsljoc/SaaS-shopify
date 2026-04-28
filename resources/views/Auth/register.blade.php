<div>
    <form action="{{ route('auth.register') }}" method="POST">
        @csrf
        @method('POST')

        <div>
            <label for="name">Name</label>
            <input type="text" name="name" id="name" value="{{ old('name') }}" required>
            @error('name')
                <div>{{ $message }}</div>
            @enderror
        </div>
        <div>
            <label for="email">Email</label>
            <input type="email" name="email" id="email" value="{{ old('email') }}" required>
            @error('email')
                <div>{{ $message }}</div>
            @enderror
        </div>
        <div></div>
            <label for="password">Password</label>
            <input type="password" name="password" id="password" required>
            @error('password')
                <div>{{ $message }}</div>
            @enderror
        </div>          
        <div>
            <label for="password_confirmation">Confirm Password</label>
            <input type="password" name="password_confirmation" id="password_confirmation" required>
            @error('password_confirmation')
                <div>{{ $message }}</div>
            @enderror
        </div>
        <div>
            <label for="city">City</label>
            <input type="text" name="city" id="city" value="{{ old('city') }}" required>
            @error('city')
                <div>{{ $message }}</div>
            @enderror
        </div>
        <div>
            <label for="country">Country</label>
            <input type="text" name="country" id="country" value="{{ old('country') }}" required>
            @error('country')
                <div>{{ $message }}</div>
            @enderror
        </div>
        <div>
            <label for="state">State</label>
            <input type="text" name="state" id="state" value="{{ old('state') }}" required>
            @error('state')
                <div>{{ $message }}</div>
            @enderror
        </div>
        <div>
            <label for="postal_code">Postal Code</label>
            <input type="text" name="postal_code" id="postal_code" value="{{ old('postal_code') }}" required>
            @error('postal_code')
                <div>{{ $message }}</div>
            @enderror
        </div>
        <button type="submit">Register</button>
    </form>
</div>
