<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expenses are attributed to the user and the open shift (BelongsToShift). A costs
 * table imported from an older backup lacks these columns — add them when missing.
 * Imported rows stay unattributed (null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('costs', function (Blueprint $table) {
            if (!Schema::hasColumn('costs', 'user_id')) {
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('costs', 'shift_id')) {
                $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        // Columns belong to the costs table's normal shape; leave them in place.
    }
};
