<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\MentorApplication;
use App\Models\MentorRequest;
use App\Models\Order;
use App\Models\OrderApplication;
use App\Models\Role;
use App\Models\User;
use App\Models\Transaction;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;

class MentorController extends Controller
{
    public function apply(Request $request)
    {
        $validated = $request->validate([
            'diploma_photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
            'categories' => 'required',
            'categories.*' => 'nullable|string|max:80',
            'experience_description' => 'required|string|min:50|max:5000',
        ]);

        $user = $request->user();

        if ($user->mentorApplications()->where('status', 'pending')->exists()) {
            return response()->json(['message' => 'Вы уже отправили заявку на менторство'], 422);
        }

        $categories = $this->normalizeDirections($request->input('categories'));

        if (!is_array($categories) || count($categories) === 0) {
            return response()->json(['message' => 'Укажите хотя бы одно направление'], 422);
        }

        $application = $user->mentorApplications()->create([
            'diploma_photo' => $request->file('diploma_photo')->store('diplomas', 'public'),
            'categories' => $categories,
            'experience_description' => $validated['experience_description'],
            'status' => 'pending',
        ]);

        NotificationService::notifyRoles(
            ['admin', 'moderator'],
            'mentor_application_new',
            'Новая заявка ментора',
            "{$user->name} отправил заявку на роль ментора",
            ['application_id' => $application->id, 'user_id' => $user->id],
            [$user->id]
        );

        return response()->json([
            'message' => 'Mentor application submitted',
            'application' => $application,
        ], 201);
    }

    public function myApplications(Request $request)
    {
        $applications = $request->user()->mentorApplications()->orderBy('created_at', 'desc')->get();

        return response()->json($applications);
    }

    public function students(Request $request)
    {
        $students = MentorRequest::where('mentor_id', $request->user()->id)
            ->where('status', 'in_progress')
            ->with('student')
            ->get();

        return response()->json($students);
    }

    public function requests(Request $request)
    {
        $requests = MentorRequest::where('mentor_id', $request->user()->id)
            ->whereIn('status', ['pending', 'in_progress'])
            ->with('student')
            ->latest()
            ->get();

        return response()->json($requests);
    }

    public function approveRequest(Request $request, $id)
    {
        $requestModel = MentorRequest::where('mentor_id', $request->user()->id)
            ->findOrFail($id);

        if ($requestModel->status !== 'pending') {
            return response()->json(['message' => 'Заявка уже обработана'], 422);
        }

        $requestModel->status = 'in_progress';
        $requestModel->save();

        NotificationService::notifyUser(
            $requestModel->student_id,
            'mentor_request_approved',
            'Заявка на обучение одобрена',
            'Ментор одобрил вашу заявку на обучение',
            ['mentor_request_id' => $requestModel->id]
        );

        return response()->json([
            'message' => 'Заявка одобрена',
            'request' => $requestModel,
        ]);
    }

    public function rejectRequest(Request $request, $id)
    {
        $requestModel = MentorRequest::where('mentor_id', $request->user()->id)
            ->findOrFail($id);

        if ($requestModel->status !== 'pending') {
            return response()->json(['message' => 'Заявка уже обработана'], 422);
        }

        $requestModel->status = 'rejected';
        $requestModel->save();

        NotificationService::notifyUser(
            $requestModel->student_id,
            'mentor_request_rejected',
            'Заявка на обучение отклонена',
            'Ментор отклонил вашу заявку на обучение',
            ['mentor_request_id' => $requestModel->id]
        );

        return response()->json([
            'message' => 'Заявка отклонена',
            'request' => $requestModel,
        ]);
    }

    public function index(Request $request)
    {
        $perPage = $request->query('per_page', 12);
        $page = $request->query('page', 1);

        $query = User::where('id', '<>', $request->user()->id)
            ->whereHas('roles', fn($query) => $query->where('name', 'mentor'))
            ->with(['mentorApplications' => fn($query) => $query->where('status', 'approved')->latest()]);

        $total = $query->count();
        $mentors = $query->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'data' => $mentors->items(),
            'pagination' => [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => $mentors->lastPage(),
                'from' => $mentors->firstItem(),
                'to' => $mentors->lastItem(),
            ],
        ]);
    }

    public function sendRequest(Request $request)
    {
        $validated = $request->validate([
            'mentor_id' => 'required|integer|exists:users,id',
            'goal_description' => 'required|string|min:20|max:5000',
            'price' => 'nullable|numeric|min:0|max:10000000',
        ]);

        if ($request->user()->id === $validated['mentor_id']) {
            return response()->json(['message' => 'Нельзя отправить запрос самому себе'], 422);
        }

        $mentor = User::whereHas('roles', fn($query) => $query->where('name', 'mentor'))
            ->find($validated['mentor_id']);

        if (!$mentor) {
            return response()->json(['message' => 'Ментор не найден'], 404);
        }

        if (MentorRequest::where('student_id', $request->user()->id)
            ->where('mentor_id', $validated['mentor_id'])
            ->whereIn('status', ['pending', 'in_progress'])
            ->exists()) {
            return response()->json(['message' => 'Вы уже отправили запрос этому ментору'], 422);
        }

        $mentorRequest = MentorRequest::create([
            'student_id' => $request->user()->id,
            'mentor_id' => $validated['mentor_id'],
            'goal_description' => $validated['goal_description'],
            'status' => 'pending',
            'price' => $validated['price'] ?? 0,
        ]);

        NotificationService::notifyUser(
            $mentor->id,
            'mentor_request_new',
            'Новая заявка на обучение',
            "{$request->user()->name} отправил заявку на обучение",
            ['mentor_request_id' => $mentorRequest->id, 'student_id' => $request->user()->id]
        );

        return response()->json([
            'message' => 'Заявка на обучение отправлена',
            'request' => $mentorRequest,
        ], 201);
    }

    public function studentRequests(Request $request)
    {
        $requests = MentorRequest::where('student_id', $request->user()->id)
            ->with('mentor')
            ->latest()
            ->get();

        return response()->json($requests);
    }

    public function orderResponses(Request $request)
    {
        $orderIds = Order::where('client_id', $request->user()->id)->pluck('id');

        $applications = OrderApplication::with(['user', 'order'])
            ->whereIn('order_id', $orderIds)
            ->latest()
            ->get();

        return response()->json($applications);
    }

    public function updatePrice(Request $request, $id)
    {
        $validated = $request->validate([
            'price' => 'required|numeric|min:0|max:10000000',
        ]);

        $mentorRequest = MentorRequest::findOrFail($id);

        if ($mentorRequest->mentor_id !== $request->user()->id) {
            return response()->json(['message' => 'Only the mentor can update the price'], 403);
        }

        $mentorRequest->price = $validated['price'];
        $mentorRequest->save();

        return response()->json([
            'message' => 'Price updated successfully',
            'request' => $mentorRequest,
        ]);
    }

    public function completeTraining(Request $request, $id)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01|max:10000000',
        ]);

        $mentorRequest = MentorRequest::findOrFail($id);

        if ($mentorRequest->student_id !== $request->user()->id) {
            return response()->json(['message' => 'Only the student can complete and pay for the training'], 403);
        }

        if ($mentorRequest->status !== 'in_progress') {
            return response()->json(['message' => 'Training is not in progress'], 422);
        }

        $amount = $validated['amount'];
        $student = $request->user();
        $mentor = $mentorRequest->mentor;

        if ($student->balance < $amount) {
            return response()->json(['message' => 'Insufficient balance'], 400);
        }

        DB::beginTransaction();
        try {
            $student->decrement('balance', $amount);
            $mentor->increment('balance', $amount);

            $student->transactions()->create([
                'type' => 'payment',
                'amount' => $amount,
                'commission' => 0,
                'net_amount' => $amount,
                'status' => 'completed',
            ]);

            $mentor->transactions()->create([
                'type' => 'income',
                'amount' => $amount,
                'commission' => 0,
                'net_amount' => $amount,
                'status' => 'completed',
            ]);

            $mentorRequest->status = 'completed';
            $mentorRequest->save();

            NotificationService::notifyUser(
                $mentor->id,
                'mentor_training_completed',
                'Обучение завершено',
                'Студент завершил обучение, оплата зачислена',
                ['mentor_request_id' => $mentorRequest->id]
            );

            DB::commit();
            return response()->json(['message' => 'Training completed and payment transferred']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => 'Payment failed', 'error' => $e->getMessage()], 500);
        }
    }

    private function normalizeDirections($directions): array
    {
        if (is_string($directions)) {
            $decoded = json_decode($directions, true);
            $directions = json_last_error() === JSON_ERROR_NONE ? $decoded : [$directions];
        }

        if (!is_array($directions)) {
            return [];
        }

        $normalized = [];
        foreach ($directions as $direction) {
            if (!is_scalar($direction)) {
                continue;
            }

            $value = preg_replace('/\s+/u', ' ', strip_tags((string) $direction));
            $value = trim($value);

            if ($value === '') {
                continue;
            }

            $key = mb_strtolower($value, 'UTF-8');
            $normalized[$key] = mb_substr($value, 0, 80, 'UTF-8');
        }

        return array_slice(array_values($normalized), 0, 12);
    }
}
