<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'cnic' => 'required|string|regex:/^[0-9]{5}-[0-9]{7}-[0-9]$/|unique:users,cnic',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
        ]);

        $user = User::create([
            'name' => $request->name,
            'cnic' => $request->cnic,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'must_change_password' => false,
            'is_active' => true,
        ]);

        $applicantRole = \App\Models\Role::where('name', 'applicant')->first();
        if ($applicantRole) {
            \App\Models\UserRole::create([
                'user_id' => $user->id,
                'role_id' => $applicantRole->id,
            ]);
        }

        return response()->json(['message' => 'Account created successfully'], 201);
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'role' => 'nullable|string|in:admin,principal,clerk,teacher,student,librarian,timetable,applicant,controller_examiner',
        ]);

        $failKey = 'login:'.$request->ip().':'.$request->email;

        if (RateLimiter::tooManyAttempts($failKey, 10)) {
            return response()->json([
                'message' => 'Too many failed sign-in attempts. Please wait 15 minutes and try again.'
            ], 429);
        }

        $user = User::with(['roles.permissions', 'permissions'])->where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            RateLimiter::hit($failKey, 15 * 60);
            return response()->json(['message' => 'Invalid email or password.'], 401);
        }

        RateLimiter::clear($failKey);

        if (! $user->is_active) {
            return response()->json(['message' => 'This account has been deactivated. Contact the college office.'], 403);
        }

        $userRoles = $user->roles->pluck('name')->toArray();

        if ($request->role && !in_array($request->role, $userRoles)) {
            return response()->json(['message' => "This account is not registered as a {$request->role}. Please use your own role's login tab."], 403);
        }

        // Collect all permissions
        $rolePermissions = $user->roles->flatMap(function($r) {
            return $r->permissions->pluck('name');
        })->toArray();
        
        $activeDirect = $user->permissions->filter(function($p) {
            return !$p->pivot->expires_at || \Carbon\Carbon::parse($p->pivot->expires_at)->isFuture();
        });

        $directPermissions = $activeDirect->pluck('name')->toArray();
        $allPermissions = array_values(array_unique(array_merge($rolePermissions, $directPermissions)));

        $temporaryPermissions = $activeDirect->filter(function($p) {
            return $p->pivot->expires_at != null;
        })->pluck('name')->toArray();

        $expirations = $activeDirect->filter(function($p) {
            return $p->pivot->expires_at != null;
        })->mapWithKeys(function($p) {
            return [$p->name => \Carbon\Carbon::parse($p->pivot->expires_at)->toIso8601String()];
        });

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => (string) $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'mustChangePassword' => $user->must_change_password,
                'roles' => $userRoles,
                'permissions' => $allPermissions,
                'temporaryPermissions' => $temporaryPermissions,
                'expirations' => $expirations
            ]
        ]);
    }

    public function me(Request $request)
    {
        $user = $request->user()->load(['roles.permissions', 'permissions']);

        $userRoles = $user->roles->pluck('name')->toArray();

        $rolePermissions = $user->roles->flatMap(function($r) {
            return $r->permissions->pluck('name');
        })->toArray();
        
        $activeDirect = $user->permissions->filter(function($p) {
            return !$p->pivot->expires_at || \Carbon\Carbon::parse($p->pivot->expires_at)->isFuture();
        });

        $directPermissions = $activeDirect->pluck('name')->toArray();
        $allPermissions = array_values(array_unique(array_merge($rolePermissions, $directPermissions)));

        $temporaryPermissions = $activeDirect->filter(function($p) {
            return $p->pivot->expires_at != null;
        })->pluck('name')->toArray();

        $expirations = $activeDirect->filter(function($p) {
            return $p->pivot->expires_at != null;
        })->mapWithKeys(function($p) {
            return [$p->name => \Carbon\Carbon::parse($p->pivot->expires_at)->toIso8601String()];
        });

        return response()->json([
            'user' => [
                'id' => (string) $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'mustChangePassword' => $user->must_change_password,
                'roles' => $userRoles,
                'permissions' => $allPermissions,
                'temporaryPermissions' => $temporaryPermissions,
                'expirations' => $expirations
            ]
        ]);
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'currentPassword' => 'required|string',
            'newPassword' => 'required|string|min:8',
        ]);

        $user = $request->user();
        if (! Hash::check($request->currentPassword, $user->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }

        $user->update([
            'password' => Hash::make($request->newPassword),
            'must_change_password' => false,
        ]);

        return response()->json(['message' => 'Your password has been updated.']);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user()->load('roles');
        $roles = $user->roles->pluck('name')->toArray();
        if (! in_array('admin', $roles) && ! in_array('principal', $roles)) {
            return response()->json(['message' => 'Only Admin or Principal can update their profile here.'], 403);
        }

        $request->validate([
            'name' => 'required|string|min:3|max:255',
            'email' => 'required|email|max:255|unique:users,email,' . $user->id,
        ]);

        $user->update([
            'name' => trim($request->name),
            'email' => trim($request->email),
        ]);

        return response()->json([
            'user' => [
                'id' => (string) $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'message' => 'Profile updated.',
        ]);
    }

    public function forgotPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'cnic' => 'required|string',
            'newPassword' => 'nullable|string|min:8',
        ]);

        $key = 'forgot:' . $request->ip() . ':' . strtolower($request->email);
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return response()->json(['message' => 'Too many attempts. Please wait 15 minutes and try again.'], 429);
        }

        $cnicNorm = preg_replace('/\D/', '', $request->cnic);
        $user = User::with(['roles', 'student', 'teacher'])
            ->where('email', trim($request->email))
            ->first();

        $userCnic = null;
        if ($user) {
            $userCnic = $user->cnic ?: ($user->student->cnic_bform ?? $user->teacher->cnic ?? null);
        }

        if (! $user || ! $userCnic || preg_replace('/\D/', '', $userCnic) !== $cnicNorm) {
            RateLimiter::hit($key, 15 * 60);
            return response()->json(['message' => 'Email and CNIC do not match any account.'], 422);
        }

        RateLimiter::clear($key);

        if (! $user->is_active) {
            return response()->json(['message' => 'This account has been deactivated. Contact the college office.'], 403);
        }

        $roles = $user->roles->pluck('name')->toArray();
        $isApplicantOnly = count($roles) === 1 && $roles[0] === 'applicant';

        if ($isApplicantOnly || empty($request->newPassword)) {
            $user->update([
                'password' => Hash::make('password'),
                'must_change_password' => true,
            ]);
            return response()->json([
                'message' => 'Your password has been reset to the temporary password "password". You will be asked to choose a new password after logging in.',
            ]);
        }

        $user->update([
            'password' => Hash::make($request->newPassword),
            'must_change_password' => false,
        ]);

        return response()->json(['message' => 'Your password has been updated. You can now sign in with your new password.']);
    }
}
