<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use App\Models\Chat;
use App\Models\Message;
use App\Models\User;
use App\Services\NotificationService;

class ChatController extends Controller
{
    public function index(Request $request)
    {
        $chats = Chat::where('initiator_id', $request->user()->id)
            ->orWhere('recipient_id', $request->user()->id)
            ->with(['initiator', 'recipient', 'messages' => function ($q) {
                $q->latest()->take(1);
            }])
            ->latest()
            ->get();

        return response()->json($chats);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'recipient_id' => 'required|integer|exists:users,id',
            'type' => 'required|string|in:mentor,freelancer',
        ]);

        $user = $request->user();

        if ($validated['recipient_id'] === $user->id) {
            return response()->json(['message' => 'Cannot create chat with yourself'], 422);
        }

        $recipient = User::findOrFail($validated['recipient_id']);

        $chat = Chat::where(function ($query) use ($user, $recipient) {
            $query->where('initiator_id', $user->id)
                ->where('recipient_id', $recipient->id);
        })
        ->orWhere(function ($query) use ($user, $recipient) {
            $query->where('initiator_id', $recipient->id)
                ->where('recipient_id', $user->id);
        })
        ->where('type', $validated['type'])
        ->where('related_type', User::class)
        ->where('related_id', $recipient->id)
        ->first();

        if (!$chat) {
            $chat = Chat::create([
                'type' => $validated['type'],
                'initiator_id' => $user->id,
                'recipient_id' => $recipient->id,
                'related_type' => User::class,
                'related_id' => $recipient->id,
                'status' => 'active',
            ]);
        }

        return response()->json($chat->load(['initiator', 'recipient', 'messages' => function ($q) {
            $q->latest()->take(1);
        }]));
    }

    public function messages($chatId, Request $request)
    {
        $chat = Chat::findOrFail($chatId);

        if ($chat->initiator_id !== $request->user()->id && $chat->recipient_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $messages = $chat->messages()->with('sender')->orderBy('created_at')->get();

        return response()->json($messages);
    }

    public function storeMessage($chatId, Request $request)
    {
        $chat = Chat::findOrFail($chatId);

        if ($chat->initiator_id !== $request->user()->id && $chat->recipient_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'content' => 'nullable|string|max:5000',
            'attachments' => 'nullable|array|max:5',
            'attachments.*' => 'file|max:10240',
        ], [
            'content.max' => 'Сообщение должно быть не длиннее 5000 символов',
            'attachments.array' => 'Файлы переданы в неверном формате',
            'attachments.max' => 'Можно прикрепить не больше 5 файлов',
            'attachments.*.file' => 'Вложение должно быть файлом',
            'attachments.*.max' => 'Файл должен быть не больше 10 МБ',
            'attachments.*.uploaded' => 'Файл не загрузился: серверный лимит загрузки меньше размера файла. Перезапустите API с лимитом 10 МБ.',
        ]);

        if (empty(trim($validated['content'] ?? '')) && !$request->hasFile('attachments')) {
            return response()->json(['message' => 'Message content or attachment required'], 422);
        }

        $attachments = [];

        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('chat_attachments', 'public');
                $attachments[] = [
                    'path' => $path,
                    'name' => $file->getClientOriginalName(),
                    'mime' => $file->getClientMimeType(),
                    'size' => $file->getSize(),
                ];
            }
        }

        $message = $chat->messages()->create([
            'sender_id' => $request->user()->id,
            'content' => $validated['content'] ?? '',
            'attachments' => $attachments,
        ]);

        $recipientId = $chat->initiator_id === $request->user()->id
            ? $chat->recipient_id
            : $chat->initiator_id;

        NotificationService::notifyUser(
            $recipientId,
            'message_new',
            'Новое сообщение',
            "{$request->user()->name} отправил вам сообщение",
            ['chat_id' => $chat->id, 'message_id' => $message->id]
        );

        return response()->json($message->load('sender'), 201);
    }

    public function destroyMessage($chatId, $messageId, Request $request)
    {
        $chat = Chat::findOrFail($chatId);

        if ($chat->initiator_id !== $request->user()->id && $chat->recipient_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $message = $chat->messages()->findOrFail($messageId);

        if ($message->sender_id !== $request->user()->id) {
            return response()->json(['message' => 'Вы можете удалять только свои сообщения'], 403);
        }

        foreach ($message->attachments ?? [] as $attachment) {
            if (is_array($attachment)) {
                $attachment = $attachment['path'] ?? null;
            }

            if (!is_string($attachment) || $attachment === '') {
                continue;
            }

            $storageMatch = preg_match('/\/storage\/(.*)$/', $attachment, $matches);
            $path = $storageMatch ? $matches[1] : $attachment;
            $path = ltrim($path, '/');

            if (Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }

        $message->delete();

        return response()->json(['message' => 'Сообщение удалено']);
    }

    public function attachment($path, Request $request)
    {
        $token = $request->bearerToken() ?? $request->query('token');
        if (!$token) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $accessToken = PersonalAccessToken::findToken($token);
        if (!$accessToken) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $user = $accessToken->tokenable;
        $storageUrl = Storage::url($path);

        $message = Message::whereJsonContains('attachments', $path)
            ->orWhereJsonContains('attachments', $storageUrl)
            ->orWhereJsonContains('attachments', ['path' => $path])
            ->firstOrFail();

        $chat = $message->chat;
        if ($chat->initiator_id !== $user->id && $chat->recipient_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $filePath = $path;
        if (!Storage::disk('public')->exists($filePath)) {
            return response()->json(['message' => 'Attachment not found'], 404);
        }

        $absolutePath = Storage::disk('public')->path($filePath);
        return response()->file($absolutePath);
    }
}
