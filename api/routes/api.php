<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\MentorController;
use App\Http\Controllers\FreelancerController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ModeratorController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderApplicationController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\NotificationController;

// Public routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::get('/reviews/latest', [ReviewController::class, 'latest']);

// Protected routes
Route::middleware(['auth:sanctum', 'not.banned'])->group(function () {
    // Auth
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // User profile
    Route::get('/profile', [UserController::class, 'show']);
    Route::put('/profile', [UserController::class, 'update']);
    Route::post('/profile', [UserController::class, 'update']);

    // Dashboard
    Route::get('/dashboard/stats', [DashboardController::class, 'stats']);

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead']);
    Route::delete('/notifications', [NotificationController::class, 'clear']);

    // Chat
    Route::get('/chats', [ChatController::class, 'index']);
    Route::post('/chats', [ChatController::class, 'store']);
    Route::get('/chats/{chatId}/messages', [ChatController::class, 'messages']);
    Route::post('/chats/{chatId}/messages', [ChatController::class, 'storeMessage']);
    Route::delete('/chats/{chatId}/messages/{messageId}', [ChatController::class, 'destroyMessage']);
    Route::get('/chat-attachments/{path}', [ChatController::class, 'attachment'])->where('path', '.*');

    // Transactions
    Route::get('/transactions', [TransactionController::class, 'index']);
    Route::get('/payment-cards', [TransactionController::class, 'cards']);
    Route::post('/transactions/topup', [TransactionController::class, 'topup']);
    Route::post('/transactions/withdraw', [TransactionController::class, 'withdraw']);

    // Mentor
    Route::post('/mentor/apply', [MentorController::class, 'apply']);
    Route::get('/mentor/applications', [MentorController::class, 'myApplications']);
    Route::get('/mentor/students', [MentorController::class, 'students']);
    Route::get('/mentor/requests', [MentorController::class, 'requests']);
    Route::post('/mentor/requests/{id}/approve', [MentorController::class, 'approveRequest']);
    Route::post('/mentor/requests/{id}/reject', [MentorController::class, 'rejectRequest']);
    Route::patch('/mentor/requests/{id}/price', [MentorController::class, 'updatePrice']);
    Route::post('/mentor/request', [MentorController::class, 'sendRequest']);
    Route::get('/mentors', [MentorController::class, 'index']);
    Route::get('/student/mentor-requests', [MentorController::class, 'studentRequests']);
    Route::get('/student/order-responses', [MentorController::class, 'orderResponses']);

    // Freelancer
    Route::post('/freelancer/apply', [FreelancerController::class, 'apply']);
    Route::get('/freelancer/applications', [FreelancerController::class, 'myApplications']);
    Route::get('/freelancer/orders', [FreelancerController::class, 'orders']);
    Route::get('/orders', [FreelancerController::class, 'orders']);

    // Admin
    Route::prefix('admin')->group(function () {
        Route::get('/orders', [AdminController::class, 'adminOrders']);
        Route::post('/orders/{id}/approve', [AdminController::class, 'approveOrder']);
        Route::post('/orders/{id}/reject', [AdminController::class, 'rejectOrder']);
        Route::post('/orders/{id}/delete', [AdminController::class, 'deleteOrder']);
        Route::post('/orders/{id}/restore', [AdminController::class, 'restoreOrder']);
        
        Route::get('/reviews', [AdminController::class, 'reviews']);
        Route::post('/reviews/{id}/approve', [AdminController::class, 'approveReview']);
        Route::post('/reviews/{id}/reject', [AdminController::class, 'rejectReview']);
        
        Route::get('/dashboard-stats', [AdminController::class, 'dashboardStats']);
        Route::get('/users', [AdminController::class, 'users']);
        Route::get('/users/{id}', [AdminController::class, 'showUser']);
        Route::put('/users/{id}/roles', [AdminController::class, 'updateUserRoles']);
        Route::post('/users/{id}/ban', [AdminController::class, 'banUser']);
        Route::post('/users/{id}/unban', [AdminController::class, 'unbanUser']);

        Route::get('/mentor-applications', [AdminController::class, 'mentorApplications']);
        Route::post('/mentor-applications/{id}/approve', [AdminController::class, 'approveMentorApplication']);
        Route::post('/mentor-applications/{id}/reject', [AdminController::class, 'rejectMentorApplication']);

        Route::get('/freelancer-applications', [AdminController::class, 'freelancerApplications']);
        Route::post('/freelancer-applications/{id}/approve', [AdminController::class, 'approveFreelancerApplication']);
        Route::post('/freelancer-applications/{id}/reject', [AdminController::class, 'rejectFreelancerApplication']);

        Route::get('/complaints', [AdminController::class, 'complaints']);
        Route::post('/complaints/{id}/warn', [AdminController::class, 'warnComplaint']);
        Route::post('/complaints/{id}/reject', [AdminController::class, 'rejectComplaint']);
    });

    // Order Management
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::get('/orders/{order}/applications', [OrderApplicationController::class, 'getOrderApplications']);
    Route::post('/order-applications', [OrderApplicationController::class, 'store']);
    Route::get('/my-applications', [OrderApplicationController::class, 'myApplications']);
    Route::post('/order-applications/{application}/approve', [OrderApplicationController::class, 'approve']);
    Route::post('/order-applications/{application}/reject', [OrderApplicationController::class, 'reject']);
    Route::post('/orders/{order}/complete', [OrderController::class, 'complete']);
    Route::post('/mentor/requests/{id}/complete', [MentorController::class, 'completeTraining']);

    Route::prefix('moderator')->group(function () {
        Route::get('/orders', [ModeratorController::class, 'orders']);
        Route::post('/orders/{id}/approve', [ModeratorController::class, 'approveOrder']);
        Route::post('/orders/{id}/reject', [ModeratorController::class, 'rejectOrder']);
        Route::get('/mentor-applications', [ModeratorController::class, 'mentorApplications']);
        Route::post('/mentor-applications/{id}/approve', [ModeratorController::class, 'approveMentorApplication']);
        Route::post('/mentor-applications/{id}/reject', [ModeratorController::class, 'rejectMentorApplication']);

        Route::get('/freelancer-applications', [ModeratorController::class, 'freelancerApplications']);
        Route::post('/freelancer-applications/{id}/approve', [ModeratorController::class, 'approveFreelancerApplication']);
        Route::post('/freelancer-applications/{id}/reject', [ModeratorController::class, 'rejectFreelancerApplication']);

        Route::get('/complaints', [ModeratorController::class, 'complaints']);
        Route::post('/complaints/{id}/warn', [ModeratorController::class, 'warnComplaint']);
        Route::post('/complaints/{id}/reject', [ModeratorController::class, 'rejectComplaint']);

        Route::get('/reviews', [ReviewController::class, 'pendingReviews']);
        Route::post('/reviews/{id}/approve', [ReviewController::class, 'approveReview']);
        Route::post('/reviews/{id}/reject', [ReviewController::class, 'rejectReview']);
    });

    // Reviews
    Route::get('/users/{userId}', [ReviewController::class, 'getUser']);
    Route::get('/users/{userId}/reviews', [ReviewController::class, 'getUserReviews']);
    Route::post('/reviews', [ReviewController::class, 'store']);
    Route::put('/reviews/{reviewId}', [ReviewController::class, 'update']);
    Route::delete('/reviews/{reviewId}', [ReviewController::class, 'destroy']);

    // Complaints
    Route::post('/complaints', [ComplaintController::class, 'store']);
});

Route::get('/chat-attachments/{path}', [ChatController::class, 'attachment'])->where('path', '.*');
