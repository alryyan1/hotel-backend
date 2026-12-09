<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Brings back the Costs (expenses) feature removed on 2026-11-05: recreates the
 * two tables in the exact shape they had before removal. Old expense rows are
 * not recoverable — they were dropped with the tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('cost_categories')) {
            Schema::create('cost_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('costs')) {
            Schema::create('costs', function (Blueprint $table) {
                $table->id();
                $table->string('description');
                $table->decimal('amount', 10, 2);
                $table->date('date');
                $table->string('category')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('cost_category_id')->nullable()->constrained('cost_categories')->nullOnDelete();
                $table->enum('payment_method', ['cash', 'bankak'])->nullable();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('costs');
        Schema::dropIfExists('cost_categories');
    }
};
