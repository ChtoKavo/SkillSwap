<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\FreelancerApplication;
use App\Models\Order;
use App\Models\Role;
use App\Services\NotificationService;

class FreelancerController extends Controller
{
    public function apply(Request $request)
    {
        $validated = $request->validate([
            'portfolio_link' => 'required|url|max:2048',
            'skills' => 'required',
            'skills.*' => 'nullable|string|max:80',
        ]);

        $user = $request->user();

        if ($user->freelancerApplications()->where('status', 'pending')->exists()) {
            return response()->json(['message' => 'Вы уже отправили заявку на фрилансера'], 422);
        }

        $skills = $validated['skills'];
        if (is_string($skills)) {
            $skills = json_decode($skills, true);
        }

        if (!is_array($skills)) {
            $skills = [];
        }

        $skills = array_slice(array_values(array_unique(array_filter(array_map(function ($skill) {
            return is_scalar($skill)
                ? mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $skill))), 0, 80, 'UTF-8')
                : '';
        }, $skills)))), 0, 12);

        if (count($skills) === 0) {
            return response()->json(['message' => 'Skills must be a non-empty array'], 422);
        }

        $application = $user->freelancerApplications()->create([
            'portfolio_link' => $validated['portfolio_link'],
            'skills' => $skills,
            'status' => 'pending',
        ]);

        NotificationService::notifyRoles(
            ['admin', 'moderator'],
            'freelancer_application_new',
            'Новая заявка фрилансера',
            "{$user->name} отправил заявку на роль фрилансера",
            ['application_id' => $application->id, 'user_id' => $user->id],
            [$user->id]
        );

        return response()->json([
            'message' => 'Freelancer application submitted',
            'application' => $application,
        ], 201);
    }

    public function myApplications(Request $request)
    {
        $applications = $request->user()->freelancerApplications()->orderBy('created_at', 'desc')->get();

        return response()->json($applications);
    }

    public function orders(Request $request)
    {
        $mine = $request->boolean('mine');
        $status = $request->query('status');
        $search = $request->query('search');
        $direction = $request->query('direction');
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        $query = Order::with('client')
            ->where('is_deleted', false)
            ->when($mine, fn ($q) => $q->where('freelancer_id', $request->user()->id))
            ->when(!$mine && !$status, fn ($q) => $q->where('status', 'open'))
            ->when($status, function ($q, $status) {
                if ($status === 'assigned') {
                    $q->whereIn('status', ['in_progress', 'completed']);
                } elseif (strpos($status, ',') !== false) {
                    $statuses = array_map('trim', explode(',', $status));
                    $q->whereIn('status', $statuses);
                } else {
                    $q->where('status', $status);
                }
            })
            ->when($direction, fn ($q, $direction) => $q->where('direction', 'like', "%{$direction}%"))
            ->when($search, function ($q, $search) {
                $q->where(function ($searchQuery) use ($search) {
                    $searchQuery->where('title', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('client', fn ($sub) => $sub->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest();

        $total = $query->count();
        $orders = $query->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'data' => $orders->items(),
            'pagination' => [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => $orders->lastPage(),
                'from' => $orders->firstItem(),
                'to' => $orders->lastItem(),
            ],
        ]);
    }
}
