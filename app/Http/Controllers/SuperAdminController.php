<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SuperAdminController extends Controller
{
    /**
     * Display the main Super Admin dashboard.
     */
    public function dashboard(): View
    {
        // Here you can fetch platform-wide stats to pass to the view
        // $totalUsers = User::where('role', 'admin')->count();
        // $totalGuests = User::where('role', 'guest')->count();
        
        return view('auth.super_admin_dashboard');
    }

    /**
     * Display the user management/permissions screen.
     */
    public function manageUsers(): View
    {
        // Example: Fetch admins and their current plans
        $admins = User::where('role', 'admin')->get();
        
        return view('auth.super_admin_users', compact('admins'));
    }
}