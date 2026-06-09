<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Role;
use App\Models\MentorApplication;
use App\Models\FreelancerApplication;
use App\Models\Complaint;
use App\Models\Warning;
use App\Models\Order;
use App\Models\Review;
use App\Services\NotificationService;
use App\Services\UserModerationService;

class ModeratorController extends Controller
{
    protected function ensureModerator(Request $request)
    {
        if (!$request->user()->roles()->where('name', 'moderator')->exists()) {
            abort(403, 'Forbidden');
        }
    }

    public function mentorApplications(Request $request)
    {
        $this->ensureModerator($request);

        $applications = MentorApplication::with('user')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($applications);
    }

    public function approveMentorApplication(Request $request, $id)
    {
        $this->ensureModerator($request);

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
        $this->ensureModerator($request);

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
        $this->ensureModerator($request);

        $applications = FreelancerApplication::with('user')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($applications);
    }

    public function approveFreelancerApplication(Request $request, $id)
    {
        $this->ensureModerator($request);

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
        $this->ensureModerator($request);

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

    public function orders(Request $request)
    {
        $this->ensureModerator($request);

        $status = $request->query('status');

        $orders = Order::with(['client', 'freelancer'])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->where('is_deleted', false)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($orders);
    }

    public function approveOrder(Request $request, $id)
    {
        $this->ensureModerator($request);

        $order = Order::findOrFail($id);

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
        $this->ensureModerator($request);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $order = Order::findOrFail($id);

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

    public function complaints(Request $request)
    {
        $this->ensureModerator($request);

        $complaints = Complaint::with(['complainant', 'accused'])
            ->whereIn('status', ['pending', 'reviewing'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($complaints);
    }

    public function warnComplaint(Request $request, $id)
    {
        $this->ensureModerator($request);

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

        $result = UserModerationService::issueWarning(
            $complaint->accused,
            $request->user(),
            $complaint->id,
            $validated['reason'],
            'Warning issued by moderator'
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
        $this->ensureModerator($request);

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

    public function reviews(Request $request)
    {
        $this->ensureModerator($request);

        $reviews = Review::with(['reviewer', 'reviewedUser'])
            ->where('moderation_status', 'pending')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($reviews);
    }

    public function approveReview(Request $request, $id)
    {
        $this->ensureModerator($request);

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

        return response()->json([
            'message' => 'Отзыв одобрен',
            'review' => $review,
        ]);
    }

    public function rejectReview(Request $request, $id)
    {
        $this->ensureModerator($request);

        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $review = Review::findOrFail($id);

        $review->update([
            'moderation_status' => 'rejected',
            'moderation_reason' => $validated['reason'],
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

        return response()->json([
            'message' => 'Отзыв отклонен',
            'review' => $review,
        ]);
    }
}
