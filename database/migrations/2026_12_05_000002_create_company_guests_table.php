<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A company's own list of guests (its staff who stay at the hotel). Replaces the
     * fixed "العميل 1 / العميل 2" fields: their names are copied in as the first
     * entries, and the old columns are left in place, no longer used.
     */
    public function up(): void
    {
        Schema::create('company_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 50)->nullable();
            $table->timestamps();
        });

        $now = now();
        DB::table('customers')
            ->where('type', 'company')
            ->where(fn ($q) => $q->whereNotNull('contact_name_1')->orWhereNotNull('contact_name_2'))
            ->orderBy('id')
            ->get(['id', 'contact_name_1', 'contact_name_2'])
            ->each(function ($customer) use ($now) {
                $names = collect([$customer->contact_name_1, $customer->contact_name_2])
                    ->map(fn ($n) => trim((string) $n))
                    ->filter()
                    ->unique();
                foreach ($names as $name) {
                    DB::table('company_guests')->insert([
                        'customer_id' => $customer->id,
                        'name' => $name,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_guests');
    }
};
