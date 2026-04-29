<div style="display:flex; justify-content:center; align-items:center; min-height:100vh; background:#f3f4f6;">
    
    <div style="
        width:100%;
        max-width:420px;
        background:white;
        padding:30px;
        border-radius:12px;
        box-shadow:0 10px 25px rgba(0,0,0,0.1);
    ">
        <h2 style="text-align:center; margin-bottom:20px;">Register</h2>

        <form action="{{ route('auth.register') }}" method="POST">
            @csrf

            <!-- Name -->
            <div style="margin-bottom:15px;">
                <label>Name</label>
                <input type="text" name="name" value="{{ old('name') }}" required
                    style="width:100%; padding:10px; margin-top:5px; border:1px solid #ccc; border-radius:6px;">
                @error('name')
                    <div style="color:red; font-size:13px;">{{ $message }}</div>
                @enderror
            </div>

            <!-- Email -->
            <div style="margin-bottom:15px;">
                <label>Email</label>
                <input type="email" name="email" value="{{ old('email') }}" required
                    style="width:100%; padding:10px; margin-top:5px; border:1px solid #ccc; border-radius:6px;">
                @error('email')
                    <div style="color:red; font-size:13px;">{{ $message }}</div>
                @enderror
            </div>

            <!-- Password -->
            <div style="margin-bottom:15px;">
                <label>Password</label>
                <input type="password" name="password" required
                    style="width:100%; padding:10px; margin-top:5px; border:1px solid #ccc; border-radius:6px;">
                @error('password')
                    <div style="color:red; font-size:13px;">{{ $message }}</div>
                @enderror
            </div>

            <!-- Confirm Password -->
            <div style="margin-bottom:15px;">
                <label>Confirm Password</label>
                <input type="password" name="password_confirmation" required
                    style="width:100%; padding:10px; margin-top:5px; border:1px solid #ccc; border-radius:6px;">
                @error('password_confirmation')
                    <div style="color:red; font-size:13px;">{{ $message }}</div>
                @enderror
            </div>

            <!-- Grid for location -->
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                
                <div>
                    <label>City</label>
                    <input type="text" name="city" value="{{ old('city') }}" required
                        style="width:100%; padding:10px; margin-top:5px; border:1px solid #ccc; border-radius:6px;">
                </div>

                <div>
                    <label>State</label>
                    <input type="text" name="state" value="{{ old('state') }}" required
                        style="width:100%; padding:10px; margin-top:5px; border:1px solid #ccc; border-radius:6px;">
                </div>

                <div>
                    <label>Country</label>
                    <input type="text" name="country" value="{{ old('country') }}" required
                        style="width:100%; padding:10px; margin-top:5px; border:1px solid #ccc; border-radius:6px;">
                </div>

                <div>
                    <label>Postal Code</label>
                    <input type="text" name="postal_code" value="{{ old('postal_code') }}" required
                        style="width:100%; padding:10px; margin-top:5px; border:1px solid #ccc; border-radius:6px;">
                </div>

            </div>

            @error('city') <div style="color:red; font-size:13px;">{{ $message }}</div> @enderror
            @error('state') <div style="color:red; font-size:13px;">{{ $message }}</div> @enderror
            @error('country') <div style="color:red; font-size:13px;">{{ $message }}</div> @enderror
            @error('postal_code') <div style="color:red; font-size:13px;">{{ $message }}</div> @enderror

            <!-- Button -->
            <button type="submit" style="
                width:100%;
                margin-top:20px;
                padding:12px;
                background:#4f46e5;
                color:white;
                border:none;
                border-radius:6px;
                font-weight:bold;
                cursor:pointer;
                transition:0.3s;
            "
            onmouseover="this.style.background='#4338ca'"
            onmouseout="this.style.background='#4f46e5'"
            >
                Register
            </button>
        </form>
    </div>
</div>