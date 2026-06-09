<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mentor_requests', function (Blueprint $table) {
            $table->decimal('price', 10, 2)->default(0)->after('goal_description');
        });
    }

    public function down(): void
    {
        Schema::table('mentor_requests', function (Blueprint $table) {
            $table->dropColumn('price');
        });
    }
};
