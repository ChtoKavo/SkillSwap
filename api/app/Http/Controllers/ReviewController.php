<?php

namespace App\Http\Controllers;

use App\Models\Review;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\UserInteractionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReviewController extends Controller
{
    /**
     * Latest reviews for the landing page (public).
     */
    public function latest(Request $request)
    {
        $limit = min(max((int) $request->query('limit', 3), 1), 12);

        $reviews = Review::with('reviewer:id,name,avatar')
            ->where('moderation_status', 'approved')
            ->latest()
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $reviews,
        ]);
    }

    /**
     * Get reviews for a specific user
     */
    public function getUserReviews($userId)
    {
        $reviews = Review::where('reviewed_user_id', $userId)
            ->where('moderation_status', 'approved')
            ->with('reviewer:id,name,avatar')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $reviews,
        ]);
    }

    /**
     * Get user details by ID
     */
    public function getUser(Request $request, $userId)
    {
        $user = User::find($userId);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Пользователь не найден',
            ], 404);
        }

        // Get average rating for approved reviews only
        $avgRating = Review::where('reviewed_user_id', $userId)
            ->where('moderation_status', 'approved')
            ->avg('rating');
        $reviewCount = Review::where('reviewed_user_id', $userId)
            ->where('moderation_status', 'approved')
            ->count();
        $currentUserId = $request->user()?->id;
        $canInteract = $currentUserId
            ? UserInteractionService::hasApprovedInteraction((int) $currentUserId, (int) $userId)
            : false;

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $user->avatar,
                'avatar_url' => $user->avatar_url,
                'about' => $user->about,
                'avg_rating' => round($avgRating, 1) ?? 0,
                'review_count' => $reviewCount,
                'can_interact' => $canInteract,
                'created_at' => $user->created_at,
            ],
        ]);
    }

    /**
     * Create a new review
     */
    public function store(Request $request)
    {
        $userId = Auth::id();

        $validated = $request->validate([
            'reviewed_user_id' => 'required|exists:users,id',
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:1000',
        ]);

        if ((int) $validated['reviewed_user_id'] === (int) $userId) {
            return response()->json([
                'success' => false,
                'message' => 'Вы не можете оставить отзыв самому себе',
            ], 422);
        }

        if (!UserInteractionService::hasApprovedInteraction((int) $userId, (int) $validated['reviewed_user_id'])) {
            return response()->json([
                'success' => false,
                'message' => 'Оставить отзыв можно только после одобренной заявки или заказа',
            ], 403);
        }

        // Check if user already reviewed this person
        $existingReview = Review::where('reviewer_id', $userId)
            ->where('reviewed_user_id', $validated['reviewed_user_id'])
            ->first();

        if ($existingReview) {
            return response()->json([
                'success' => false,
                'message' => 'Вы уже оставили отзыв для этого пользователя',
            ], 422);
        }

        $review = Review::create([
            'reviewer_id' => $userId,
            'reviewed_user_id' => $validated['reviewed_user_id'],
            'reviewable_type' => User::class,
            'reviewable_id' => $validated['reviewed_user_id'],
            'rating' => $validated['rating'],
            'comment' => $validated['comment'] ?? null,
            'moderation_status' => 'pending',
        ]);

        $reviewer = $request->user();
        NotificationService::notifyRoles(
            ['admin', 'moderator'],
            'review_new',
            'Новый отзыв',
            "{$reviewer->name} оставил отзыв, ожидающий модерации",
            ['review_id' => $review->id, 'reviewed_user_id' => $validated['reviewed_user_id']],
            [$userId]
        );

        return response()->json([
            'success' => true,
            'message' => 'Отзыв успешно добавлен',
            'data' => $review->load('reviewer:id,name,avatar'),
        ], 201);
    }

    /**
     * Update an existing review
     */
    public function update(Request $request, $reviewId)
    {
        $review = Review::find($reviewId);

        if (!$review) {
            return response()->json([
                'success' => false,
                'message' => 'Отзыв не найден',
            ], 404);
        }

        if ($review->reviewer_id != Auth::id()) {
            return response()->json([
                'success' => false,
                'message' => 'Вы не можете редактировать чужой отзыв',
            ], 403);
        }

        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:1000',
        ]);

        $review->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Отзыв обновлен',
            'data' => $review->load('reviewer:id,name,avatar'),
        ]);
    }

    /**
     * Delete a review
     */
    public function destroy($reviewId)
    {
        $review = Review::find($reviewId);

        if (!$review) {
            return response()->json([
                'success' => false,
                'message' => 'Отзыв не найден',
            ], 404);
        }

        if ($review->reviewer_id != Auth::id()) {
            return response()->json([
                'success' => false,
                'message' => 'Вы не можете удалить чужой отзыв',
            ], 403);
        }

        $review->delete();

        return response()->json([
            'success' => true,
            'message' => 'Отзыв удален',
        ]);
    }

    /**
     * Get pending reviews for moderation
     */
    public function pendingReviews(Request $request)
    {
        $reviews = Review::with(['reviewer', 'reviewedUser'])
            ->where('moderation_status', 'pending')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($reviews);
    }

    /**
     * Approve a review
     */
    public function approveReview(Request $request, $id)
    {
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

    /**
     * Reject a review
     */
    public function rejectReview(Request $request, $id)
    {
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
