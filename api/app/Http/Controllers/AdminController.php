<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Role;
use App\Models\User;
use App\Models\MentorApplication;
use App\Models\FreelancerApplication;
use App\Models\Order;
use App\Models\OrderApplication;
use App\Models\Transaction;
use App\Models\Complaint;
use App\Models\Review;
use App\Services\NotificationService;
use App\Services\UserModerationService;

class AdminController extends Controller
{
    protected function ensureAdmin(Request $request)
    {
        if (!$request->user()->roles()->where('name', 'admin')->exists()) {
            abort(403, 'Forbidden');
        }
    }

    public function dashboardStats(Request $request)
    {
        $this->ensureAdmin($request);

        $orderStatuses = Order::where('is_deleted', false)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $mentorApplicationStatuses = MentorApplication::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $freelancerApplicationStatuses = FreelancerApplication::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $orderApplicationStatuses = OrderApplication::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return response()->json([
            'totalUsers' => User::count(),
            'admins' => User::whereHas('roles', fn($query) => $query->where('name', 'admin'))->count(),
            'bannedUsers' => User::where('is_banned', true)->count(),
            'pendingMentorApplications' => MentorApplication::where('status', 'pending')->count(),
            'pendingFreelancerApplications' => FreelancerApplication::where('status', 'pending')->count(),
            'orders' => [
                'total' => Order::where('is_deleted', false)->count(),
                'byStatus' => $orderStatuses,
            ],
            'applications' => [
                'mentor' => [
                    'total' => MentorApplication::count(),
                    'byStatus' => $mentorApplicationStatuses,
                ],
                'freelancer' => [
                    'total' => FreelancerApplication::count(),
                    'byStatus' => $freelancerApplicationStatuses,
                ],
                'orders' => [
                    'total' => OrderApplication::count(),
                    'byStatus' => $orderApplicationStatuses,
                ],
            ],
            'commission' => [
                'total' => (float) Transaction::where('status', 'completed')->sum('commission'),
                'pending' => (float) Transaction::where('status', 'pending')->sum('commission'),
            ],
        ]);
    }

    public function users(Request $request)
    {
        $this->ensureAdmin($request);

        $perPage = $request->query('per_page', 15);
        $page = $request->query('page', 1);
        $role = $request->query('role');
        $status = $request->query('status'); // active, banned
        $search = $request->query('search');

        $query = User::with('roles');

        // Role filter
        if ($role) {
            $query->whereHas('roles', fn($q) => $q->where('name', $role));
        }

        // Status filter
        if ($status === 'banned') {
            $query->where('is_banned', true);
        } elseif ($status === 'active') {
            $query->where('is_banned', false);
        }

        // Search by name or email
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $total = $query->count();
        $users = $query->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'data' => $users->items(),
            'pagination' => [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => $users->lastPage(),
                'from' => $users->firstItem(),
                'to' => $users->lastItem(),
            ],
        ]);
    }

    public function showUser(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $user = User::with(['roles', 'mentorApplications', 'freelancerApplications'])->findOrFail($id);

        return response()->json($user);
    }

    public function updateUserRoles(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'roles' => ['required', 'array'],
            'roles.*' => ['required', 'string', 'in:user,mentor,freelancer,moderator,admin'],
        ]);

        $user = User::findOrFail($id);
        $validRoles = Role::whereIn('name', $validated['roles'])->pluck('id')->toArray();
        $user->roles()->sync($validRoles);

        return response()->json([
            'message' => 'Roles updated successfully',
            'roles' => $user->roles()->pluck('name'),
        ]);
    }

    public function banUser(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $user = User::findOrFail($id);

        if ((int) $request->user()->id === (int) $user->id) {
            return response()->json([
                'message' => 'Вы не можете заблокировать свой аккаунт',
            ], 422);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $user->update([
            'is_banned' => true,
            'banned_reason' => $validated['reason'],
        ]);

        return response()->json(['message' => 'User banned successfully']);
    }

    public function unbanUser(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $user = User::findOrFail($id);
        $user->update([
            'is_banned' => false,
            'banned_reason' => null,
        ]);

        return response()->json(['message' => 'User unbanned successfully']);
    }

    public function orders(Request $request)
    {
        $this->ensureAdmin($request);

        $orders = Order::with(['client', 'freelancer'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($orders);
    }

    public function mentorApplications(Request $request)
    {
        $this->ensureAdmin($request);

        $perPage = $request->query('per_page', 15);
        $page = $request->query('page', 1);
        $status = $request->query('status'); // pending, approved, rejected
        $search = $request->query('search');

        $query = MentorApplication::with('user');

        // Status filter
        if ($status && in_array($status, ['pending', 'approved', 'rejected'])) {
            $query->where('status', $status);
        }

        // Search by user name or email
        if ($search) {
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $total = $query->count();
        $applications = $query->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'data' => $applications->items(),
            'pagination' => [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => $applications->lastPage(),
                'from' => $applications->firstItem(),
                'to' => $applications->lastItem(),
            ],
        ]);
    }

    public function approveMentorApplication(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $application = MentorApplication::with('user')->findOrFail($id);
        $application->status = 'approved';
        $application->save();

        $role = Role::firstOrCreate(['name' => 'mentor']);
        $application->user->roles()->syncWithoutDetaching($role->id);

        NotificationService::notifyUser(
            $application->user_id,
            'mentor_application_approved',
            'Заявка ментора одобрена',
            'Ваша заявка на роль ментора одобрена',
            ['application_id' => $application->id]
        );

        return response()->json([
            'message' => 'Mentor application approved',
            'application' => $application,
        ]);
    }

    public function rejectMentorApplication(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $application = MentorApplication::findOrFail($id);
        $application->status = 'rejected';
        $application->save();

        NotificationService::notifyUser(
            $application->user_id,
            'mentor_application_rejected',
            'Заявка ментора отклонена',
            'Ваша заявка на роль ментора отклонена',
            ['application_id' => $application->id]
        );

        return response()->json([
            'message' => 'Mentor application rejected',
            'application' => $application,
        ]);
    }

    public function freelancerApplications(Request $request)
    {
        $this->ensureAdmin($request);

        $perPage = $request->query('per_page', 15);
        $page = $request->query('page', 1);
        $status = $request->query('status'); // pending, approved, rejected
        $search = $request->query('search');

        $query = FreelancerApplication::with('user');

        // Status filter
        if ($status && in_array($status, ['pending', 'approved', 'rejected'])) {
            $query->where('status', $status);
        }

        // Search by user name or email
        if ($search) {
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $total = $query->count();
        $applications = $query->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'data' => $applications->items(),
            'pagination' => [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => $applications->lastPage(),
                'from' => $applications->firstItem(),
                'to' => $applications->lastItem(),
            ],
        ]);
    }

    public function approveFreelancerApplication(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $application = FreelancerApplication::with('user')->findOrFail($id);
        $application->status = 'approved';
        $application->save();

        $role = Role::firstOrCreate(['name' => 'freelancer']);
        $application->user->roles()->syncWithoutDetaching($role->id);

        NotificationService::notifyUser(
            $application->user_id,
            'freelancer_application_approved',
            'Заявка фрилансера одобрена',
            'Ваша заявка на роль фрилансера одобрена',
            ['application_id' => $application->id]
        );

        return response()->json([
            'message' => 'Freelancer application approved',
            'application' => $application,
        ]);
    }

    public function rejectFreelancerApplication(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $application = FreelancerApplication::findOrFail($id);
        $application->status = 'rejected';
        $application->save();

        NotificationService::notifyUser(
            $application->user_id,
            'freelancer_application_rejected',
            'Заявка фрилансера отклонена',
            'Ваша заявка на роль фрилансера отклонена',
            ['application_id' => $application->id]
        );

        return response()->json([
            'message' => 'Freelancer application rejected',
            'application' => $application,
        ]);
    }

    public function complaints(Request $request)
    {
        $this->ensureAdmin($request);

        $complaints = Complaint::with(['complainant', 'accused'])
            ->withCount('warnings')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($complaints);
    }

    public function warnComplaint(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $complaint = Complaint::with(['accused', 'complainant'])->findOrFail($id);

        if ($complaint->warnings()->exists()) {
            return response()->json([
                'message' => 'По этой жалобе уже выдано предупреждение',
            ], 422);
        }

        $complaint->status = 'resolved';
        $complaint->resolution_notes = $validated['reason'];
        $complaint->save();

        $accused = $complaint->accused;
        $result = UserModerationService::issueWarning(
            $accused,
            $request->user(),
            $complaint->id,
            $validated['reason'],
            'Warning issued by administrator'
        );

        $message = $result['user_banned']
            ? 'Предупреждение выдано. Пользователь автоматически заблокирован (5 предупреждений).'
            : 'Предупреждение выдано';

        NotificationService::notifyUser(
            $complaint->complainant_id,
            'complaint_warning_issued',
            'Жалоба рассмотрена',
            'По вашей жалобе пользователю выдано предупреждение',
            ['complaint_id' => $complaint->id, 'warning_id' => $result['warning']->id]
        );

        NotificationService::notifyUser(
            $complaint->accused_id,
            'complaint_received_warning',
            'Получена жалоба',
            'По жалобе на ваш аккаунт выдано предупреждение',
            ['complaint_id' => $complaint->id, 'warning_id' => $result['warning']->id]
        );

        return response()->json([
            'message' => $message,
            'warning' => $result['warning'],
            'user_banned' => $result['user_banned'],
            'warnings_count' => $result['warnings_count'],
        ]);
    }

    public function rejectComplaint(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $complaint = Complaint::findOrFail($id);

        if ($complaint->warnings()->exists()) {
            return response()->json([
                'message' => 'Жалобу с выданным предупреждением нельзя отклонить',
            ], 422);
        }

        if ($complaint->status === 'rejected') {
            return response()->json([
                'message' => 'Жалоба уже отклонена',
            ], 422);
        }

        $complaint->status = 'rejected';
        $complaint->resolution_notes = $validated['reason'] ?? 'Жалоба отклонена';
        $complaint->save();

        NotificationService::notifyUser(
            $complaint->complainant_id,
            'complaint_rejected',
            'Жалоба отклонена',
            'Ваша жалоба отклонена после рассмотрения',
            ['complaint_id' => $complaint->id]
        );

        return response()->json([
            'message' => 'Жалоба отклонена',
            'complaint' => $complaint->fresh(['complainant', 'accused']),
        ]);
    }

    public function adminOrders(Request $request)
    {
        $this->ensureAdmin($request);

        $perPage = $request->query('per_page', 15);
        $page = $request->query('page', 1);
        $status = $request->query('status'); // pending, open, in_progress, completed, cancelled
        $search = $request->query('search');
        $showDeleted = $request->boolean('show_deleted');

        $query = Order::with(['client', 'freelancer']);

        // Don't show deleted orders by default
        if (!$showDeleted) {
            $query->where('is_deleted', false);
        }

        // Status filter
        if ($status) {
            $query->where('status', $status);
        }

        // Search by title or description
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $total = $query->count();
        $orders = $query->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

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

    public function deleteOrder(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $order = Order::findOrFail($id);
        $order->update(['is_deleted' => true]);

        return response()->json([
            'message' => 'Заказ удалён',
            'order' => $order->fresh(['client', 'freelancer']),
        ]);
    }

    public function restoreOrder(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $order = Order::findOrFail($id);
        $order->update(['is_deleted' => false]);

        return response()->json([
            'message' => 'Заказ восстановлен',
            'order' => $order->fresh(['client', 'freelancer']),
        ]);
    }

    public function approveOrder(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $order = Order::with('client')->findOrFail($id);

        if ($order->is_deleted) {
            return response()->json(['message' => 'Удалённый заказ нельзя одобрить'], 422);
        }

        if ($order->status !== 'pending') {
            return response()->json(['message' => 'Заказ уже обработан'], 422);
        }

        $order->update(['status' => 'open']);

        NotificationService::notifyUser(
            $order->client_id,
            'order_moderation_approved',
            'Заказ одобрен',
            "Ваш заказ «{$order->title}» прошёл модерацию и опубликован",
            ['order_id' => $order->id]
        );

        NotificationService::notifyRoles(
            ['freelancer'],
            'order_new',
            'Новый заказ',
            "Опубликован новый заказ: {$order->title}",
            ['order_id' => $order->id],
            [$order->client_id]
        );

        return response()->json([
            'message' => 'Заказ одобрен',
            'order' => $order->fresh(['client', 'freelancer']),
        ]);
    }

    public function rejectOrder(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $order = Order::with('client')->findOrFail($id);

        if ($order->is_deleted) {
            return response()->json(['message' => 'Удалённый заказ нельзя отклонить'], 422);
        }

        if ($order->status !== 'pending') {
            return response()->json(['message' => 'Заказ уже обработан'], 422);
        }

        $order->update(['status' => 'cancelled']);

        NotificationService::notifyUser(
            $order->client_id,
            'order_moderation_rejected',
            'Заказ отклонён',
            $validated['reason'] ?? "Ваш заказ «{$order->title}» не прошёл модерацию",
            ['order_id' => $order->id]
        );

        return response()->json([
            'message' => 'Заказ отклонён',
            'order' => $order->fresh(['client', 'freelancer']),
        ]);
    }

    public function reviews(Request $request)
    {
        $this->ensureAdmin($request);

        $perPage = $request->query('per_page', 15);
        $page = $request->query('page', 1);
        $moderationStatus = $request->query('moderation_status'); // pending, approved, rejected
        $search = $request->query('search');

        $query = Review::with(['reviewer', 'reviewedUser', 'moderatedBy']);

        // Moderation status filter
        if ($moderationStatus && in_array($moderationStatus, ['pending', 'approved', 'rejected'])) {
            $query->where('moderation_status', $moderationStatus);
        }

        // Search by reviewer or reviewed user name
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('reviewer', function ($r) use ($search) {
                    $r->where('name', 'like', "%{$search}%");
                })
                ->orWhereHas('reviewedUser', function ($r) use ($search) {
                    $r->where('name', 'like', "%{$search}%");
                });
            });
        }

        $total = $query->count();
        $reviews = $query->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'data' => $reviews->items(),
            'pagination' => [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => $reviews->lastPage(),
                'from' => $reviews->firstItem(),
                'to' => $reviews->lastItem(),
            ],
        ]);
    }

    public function approveReview(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $review = Review::findOrFail($id);
        $review->update([
            'moderation_status' => 'approved',
            'moderated_by_id' => $request->user()->id,
            'moderated_at' => now(),
        ]);

        NotificationService::notifyUser(
            $review->reviewed_user_id,
            'review_approved',
            'Новый отзыв',
            'На вашей странице опубликован новый отзыв',
            ['review_id' => $review->id]
        );

        NotificationService::notifyUser(
            $review->reviewer_id,
            'review_moderation_approved',
            'Отзыв одобрен',
            'Ваш отзыв прошёл модерацию',
            ['review_id' => $review->id]
        );

        return response()->json(['message' => 'Review approved']);
    }

    public function rejectReview(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $review = Review::findOrFail($id);
        $review->update([
            'moderation_status' => 'rejected',
            'moderation_reason' => $validated['reason'] ?? null,
            'moderated_by_id' => $request->user()->id,
            'moderated_at' => now(),
        ]);

        NotificationService::notifyUser(
            $review->reviewer_id,
            'review_moderation_rejected',
            'Отзыв отклонён',
            'Ваш отзыв не прошёл модерацию',
            ['review_id' => $review->id]
        );

        return response()->json(['message' => 'Review rejected']);
    }
}
