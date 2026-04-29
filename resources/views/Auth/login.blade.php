<div style="display:flex; justify-content:center; align-items:center; min-height:100vh; background:#f3f4f6;">

```
<div style="
    width:100%;
    max-width:420px;
    background:white;
    padding:30px;
    border-radius:12px;
    box-shadow:0 10px 25px rgba(0,0,0,0.1);
">
    <h2 style="text-align:center; margin-bottom:20px;">Login</h2>

    <form action="{{ route('auth.login') }}" method="POST">
        @csrf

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
        onmouseout="this.style.background='#4f46e5'">
            Login
        </button>
    </form>

    <!-- Register Link -->
    <div style="text-align:center; margin-top:15px;">
        <a href="{{ route('auth.register.show') }}" style="color:#4f46e5; text-decoration:none;">
            Don't have an account? Register
        </a>
    </div>
</div>
```

</div>
