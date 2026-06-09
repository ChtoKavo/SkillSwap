<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->string('moderation_status')->default('pending')->after('comment'); // pending, approved, rejected
            $table->text('moderation_reason')->nullable()->after('moderation_status');
            $table->foreignId('moderated_by_id')->nullable()->constrained('users')->onDelete('set null')->after('moderation_reason');
            $table->timestamp('moderated_at')->nullable()->after('moderated_by_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropForeign(['moderated_by_id']);
            $table->dropColumn('moderation_status', 'moderation_reason', 'moderated_by_id', 'moderated_at');
        });
    }
};
