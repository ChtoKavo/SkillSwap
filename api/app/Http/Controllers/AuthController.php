<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|min:2|max:255',
            'email' => 'required|email|max:255|unique:users',
            'password' => 'required|string|min:8|max:255|confirmed',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'balance' => 0,
            'verified_age' => false,
            'kyc_status' => 'pending',
        ]);

        // Assign default user role
        $userRole = Role::firstOrCreate(['name' => 'user']);
        $user->roles()->attach($userRole);

        return response()->json([
            'message' => 'User registered successfully',
            'user' => $user,
        ], 201);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email|max:255',
            'password' => 'required|string|max:255',
        ]);

        if (!Auth::attempt($credentials)) {
            return response()->json([
                'message' => 'Invalid credentials',
            ], 401);
        }

        /** @var User $user */
        $user = Auth::user();

        if ($user->is_banned) {
            $user->tokens()->delete();

            return response()->json([
                'message' => 'Ваш аккаунт заблокирован',
                'reason' => $user->banned_reason,
            ], 403);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user->load('roles'),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logged out successfully',
        ]);
    }

    public function me(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->is_banned) {
            $request->user()->currentAccessToken()?->delete();

            return response()->json([
                'message' => 'Ваш аккаунт заблокирован',
                'reason' => $user->banned_reason,
            ], 403);
        }

        return response()->json($user->load('roles'));
    }
}
