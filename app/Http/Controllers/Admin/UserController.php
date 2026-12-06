<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::query()
            ->with('supplierProfile:id,user_id,business_name,status,profile_picture')
            ->withCount(['bookings', 'reviewsGiven']);

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhereHas('supplierProfile', function ($sq) use ($search) {
                        $sq->where('business_name', 'like', "%{$search}%");
                    });
            });
        }

        $role = $request->input('role', 'all');
        if ($role && $role !== 'all') {
            $query->where('role', $role);
        }

        $users = $query->latest()->paginate(15)->withQueryString();

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'filters' => [
                'search' => $request->input('search', ''),
                'role' => $role ?: 'all',
            ],
            'stats' => [
                'total' => User::count(),
                'admin' => User::where('role', 'admin')->count(),
                'supplier' => User::where('role', 'supplier')->count(),
                'customer' => User::where('role', 'customer')->count(),
            ],
        ]);
    }

    public function destroy(User $user)
    {
        abort_if(
            $user->role === 'admin' || $user->id === Auth::id(),
            403,
            'Cannot delete admin accounts.'
        );

        if ($user->role === 'customer') {
            $avatarPath = $user->localAvatarPath();
            if ($avatarPath && Storage::disk('public')->exists($avatarPath)) {
                Storage::disk('public')->delete($avatarPath);
            }
        }

        $user->delete();

        return back()->with('success', 'User deleted successfully.');
    }
}
