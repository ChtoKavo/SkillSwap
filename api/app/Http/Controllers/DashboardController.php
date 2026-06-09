<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function stats(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'balance' => $user->balance,
            'totalEarnings' => 0, // TODO: Calculate from transactions
            'activeOrders' => 0, // TODO: Count active orders
            'activeStudents' => 0, // TODO: Count active students
        ]);
    }
}
