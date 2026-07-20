@extends('layouts.app')

@section('content')
<div>
    <!-- Header -->
    <header style="background:#4f46e5; padding:15px; color:white; text-align:center;">
        <h1>Dashboard</h1>
    </header>

    <!-- Main Content -->
    <div style="display:flex; justify-content:center; gap:30px; margin-top:50px;">

        <!-- Card 1 -->
            <div style="
                width:250px;
                padding:25px;
                border-radius:12px;
                background:linear-gradient(135deg, #6366f1, #4f46e5);
                color:white;
                box-shadow:0 4px 15px rgba(0,0,0,0.2);
                transition:0.3s;
            "
            onmouseover="this.style.transform='scale(1.05)'"
            onmouseout="this.style.transform='scale(1)'"
             onclick="makecommerce()">
                <h3>🛒 E-commerce</h3>
                <p>Create your online store easily and start selling.</p>
            </div>
        </a>

        <!-- Card 2 -->
            <div style="
                width:250px;
                padding:25px;
                border-radius:12px;
                background:linear-gradient(135deg, #10b981, #059669);
                color:white;
                box-shadow:0 4px 15px rgba(0,0,0,0.2);
                transition:0.3s;
            "
            onmouseover="this.style.transform='scale(1.05)'"
            onmouseout="this.style.transform='scale(1)'"
            onclick="makewebsite()">
                <h3>🌐 Dynamic Website</h3>
                <p>Build dynamic web pages with flexible content.</p>
            </div>
        </a>

    </div>

    <!-- Footer -->
    <footer style="margin-top:60px; text-align:center; color:#555;">
        <p>© {{ date('Y') }} Your App Name</p>
    </footer>
</div>

@endsection
@push('js')
<script>
    function makecommerce() {
        window.location.href = "{{ route('makecommerce') }}";
    }
    function makewebsite() {
        window.location.href = "{{ route('makewebsite') }}";
    }
</script>
@endpush
