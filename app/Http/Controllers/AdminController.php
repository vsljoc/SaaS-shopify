<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\Auth;

class AdminController extends Controller
{
    /**
     * Display the main Admin (Store Owner) dashboard.
     */
    public function dashboard(): View
    {
        $user = Auth::user();
        
        // Pass the user's plan and addons to the view so they can see what features they have unlocked
        return view('auth.admin_dashboard', compact('user'));
    }

    /**
     * Display the website/ecom builder setup screen.
     */
    public function setupStore(): View
    {
        // Here is where they will select themes, header, footer, etc.
        return view('auth.admin_setup_store');
    }
}