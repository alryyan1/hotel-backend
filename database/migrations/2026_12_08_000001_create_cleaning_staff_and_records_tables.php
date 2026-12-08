<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cleaning staff, and who cleaned which room when — with a supervisor's
     * rating (1-5) for each staff member on each cleaning.
     */
    public function up(): void
    {
        Schema::create('cleaning_staff', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('cleaning_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cleaned_at');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('cleaned_at');
        });

        Schema::create('cleaning_record_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cleaning_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cleaning_staff_id')->constrained('cleaning_staff')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->foreignId('rated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rated_at')->nullable();
            $table->timestamps();

            $table->unique(['cleaning_record_id', 'cleaning_staff_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cleaning_record_staff');
        Schema::dropIfExists('cleaning_records');
        Schema::dropIfExists('cleaning_staff');
    }
};
