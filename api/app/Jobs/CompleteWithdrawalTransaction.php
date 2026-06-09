<?php

namespace App\Jobs;

use App\Models\Transaction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class CompleteWithdrawalTransaction implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $transactionId
    ) {}

    public function handle(): void
    {
        $transaction = Transaction::find($this->transactionId);

        if ($transaction) {
            $transaction->update(['status' => 'completed']);
            Log::info('Withdrawal transaction ' . $transaction->id . ' completed automatically');
        }
    }
}
