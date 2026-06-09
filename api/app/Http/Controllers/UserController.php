<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class UserController extends Controller
{
    public function show(Request $request)
    {
        return response()->json($request->user()->load('roles'));
    }

    public function update(Request $request)
    {
        if ($request->has('about') && is_array($request->input('about'))) {
            $request->merge(['about' => implode("\n", $request->input('about'))]);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|min:2|max:255',
            'email' => 'sometimes|email|unique:users,email,' . $request->user()->id,
            'avatar' => 'sometimes|image|mimes:jpg,jpeg,png,gif,webp|max:2048',
            'about' => 'sometimes|nullable|string|max:1000',
            'password' => 'sometimes|string|min:8|confirmed',
        ]);

        $user = $request->user();

        if ($request->hasFile('avatar')) {
            if ($user->avatar) {
                Storage::disk('public')->delete($user->avatar);
            }
            $validated['avatar'] = $request->file('avatar')->store('avatars', 'public');
        }

        if (isset($validated['password']) && $validated['password']) {
            $user->password = Hash::make($validated['password']);
        }

        $user->fill(array_filter([
            'name' => $validated['name'] ?? null,
            'email' => $validated['email'] ?? null,
            'about' => $validated['about'] ?? null,
            'avatar' => $validated['avatar'] ?? null,
        ], fn($value) => $value !== null));

        $user->save();

        return response()->json([
            'message' => 'Profile updated successfully',
            'user' => $user->load('roles'),
        ]);
    }
}
