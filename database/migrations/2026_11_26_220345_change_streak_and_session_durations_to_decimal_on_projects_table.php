<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Streak and session durations are entered in quarter-hour steps, so they need to keep fractions.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->decimal('streak_duration', 6, 2)->nullable()->change();
            $table->decimal('session_duration', 6, 2)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->integer('streak_duration')->nullable()->change();
            $table->integer('session_duration')->nullable()->change();
        });
    }
};
