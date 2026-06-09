<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Transaction;
use App\Models\PaymentCard;
use App\Jobs\CompleteWithdrawalTransaction;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    public function index(Request $request)
    {
        $transactions = $request->user()->transactions()->latest()->get();

        return response()->json($transactions);
    }

    public function cards(Request $request)
    {
        return response()->json(
            $request->user()->paymentCards()->latest()->get()
        );
    }

    public function topup(Request $request)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1|max:10000000',
            'payment_method' => 'required|in:card,sbp',
            'save_card' => 'sometimes|boolean',
            'card_number' => 'required_if:payment_method,card|digits:16',
            'card_holder' => 'required_if:payment_method,card|string|min:2|max:255',
            'card_exp_month' => 'required_if:payment_method,card|integer|min:1|max:12',
            'card_exp_year' => 'required_if:payment_method,card|integer|min:' . now()->year . '|max:' . (now()->year + 30),
            'card_cvc' => 'required_if:payment_method,card|digits_between:3,4',
        ]);

        $user = $request->user();

        $metadata = null;

        if ($validated['payment_method'] === 'card') {
            $this->ensureCardIsNotExpired(
                (int) $validated['card_exp_month'],
                (int) $validated['card_exp_year']
            );

            $cardNumber = preg_replace('/\D+/', '', $validated['card_number']);
            $metadata = [
                'card_last4' => substr($cardNumber, -4),
                'card_brand' => $this->detectCardBrand($cardNumber),
            ];

            if ($request->boolean('save_card')) {
                PaymentCard::updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'last4' => $metadata['card_last4'],
                        'exp_month' => (int) $validated['card_exp_month'],
                        'exp_year' => (int) $validated['card_exp_year'],
                    ],
                    [
                        'brand' => $metadata['card_brand'],
                        'holder_name' => $validated['card_holder'],
                    ]
                );
            }
        }

        $transaction = $user->transactions()->create([
            'type' => 'top_up',
            'amount' => $validated['amount'],
            'commission' => 0,
            'net_amount' => $validated['amount'],
            'status' => 'completed',
            'payment_method' => $validated['payment_method'],
            'metadata' => $metadata,
        ]);

        $user->increment('balance', $validated['amount']);
        $user->refresh();

        return response()->json([
            'message' => 'Top up successful',
            'transaction' => $transaction,
            'user' => $user->load('roles'),
        ], 201);
    }

    private function ensureCardIsNotExpired(int $month, int $year): void
    {
        $expiresAt = now()->setDate($year, $month, 1)->endOfMonth();

        if ($expiresAt->isPast()) {
            throw ValidationException::withMessages([
                'card_exp_month' => ['Срок действия карты истёк'],
            ]);
        }
    }

    private function detectCardBrand(string $cardNumber): string
    {
        if (str_starts_with($cardNumber, '4')) {
            return 'Visa';
        }

        if (preg_match('/^5[1-5]/', $cardNumber)) {
            return 'Mastercard';
        }

        if (preg_match('/^2/', $cardNumber)) {
            return 'Мир';
        }

        return 'Карта';
    }

    public function withdraw(Request $request)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1|max:10000000',
        ]);

        $user = $request->user();

        if ($user->balance < $validated['amount']) {
            return response()->json(['message' => 'Insufficient balance'], 400);
        }

        $commission = $validated['amount'] * 0.10;
        $netAmount = $validated['amount'] - $commission;

        $transaction = $user->transactions()->create([
            'type' => 'withdrawal',
            'amount' => $validated['amount'],
            'commission' => $commission,
            'net_amount' => $netAmount,
            'status' => 'pending',
        ]);

        $user->decrement('balance', $validated['amount']);

        // Автоматическое завершение вывода через 20 секунд
        dispatch(new CompleteWithdrawalTransaction($transaction->id))
            ->delay(\Illuminate\Support\Carbon::now()->addSeconds(20));

        return response()->json([
            'message' => 'Withdrawal request submitted',
            'transaction' => $transaction,
        ], 201);
    }
}
