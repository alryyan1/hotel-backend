<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Explicit name: the generated one is longer than MySQL's 64-character limit. */
    private const STAFF_UNIQUE = 'cleaning_record_staff_unique';

    /**
     * Cleaning staff, and who cleaned which room when — with a supervisor's
     * rating (1-5) for each staff member on each cleaning.
     *
     * Idempotent: an earlier version of this migration failed half-way (on the
     * over-long unique index name) after creating the tables, so each piece is
     * only created when missing.
     */
    public function up(): void
    {
        if (!Schema::hasTable('cleaning_staff')) {
            Schema::create('cleaning_staff', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('phone', 50)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('cleaning_records')) {
            Schema::create('cleaning_records', function (Blueprint $table) {
                $table->id();
                $table->foreignId('room_id')->constrained()->cascadeOnDelete();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('cleaned_at');
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index('cleaned_at');
            });
        }

        if (!Schema::hasTable('cleaning_record_staff')) {
            Schema::create('cleaning_record_staff', function (Blueprint $table) {
                $table->id();
                $table->foreignId('cleaning_record_id')->constrained()->cascadeOnDelete();
                $table->foreignId('cleaning_staff_id')->constrained('cleaning_staff')->cascadeOnDelete();
                $table->unsignedTinyInteger('rating')->nullable();
                $table->foreignId('rated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('rated_at')->nullable();
                $table->timestamps();

                $table->unique(['cleaning_record_id', 'cleaning_staff_id'], self::STAFF_UNIQUE);
            });
        } elseif (!Schema::hasIndex('cleaning_record_staff', self::STAFF_UNIQUE)) {
            Schema::table('cleaning_record_staff', function (Blueprint $table) {
                $table->unique(['cleaning_record_id', 'cleaning_staff_id'], self::STAFF_UNIQUE);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cleaning_record_staff');
        Schema::dropIfExists('cleaning_records');
        Schema::dropIfExists('cleaning_staff');
    }
};
