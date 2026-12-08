<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\ReservationGuest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Moves guests that were booked as separate individual customers onto their
 * company's single statement: their reservations, payments, transactions and
 * documents move to the company, each guest joins the company's guest list (and is
 * named on the reservations moved), and the individual record is soft-deleted.
 *
 *   php artisan customers:merge-into-company 12 45 46 47
 *   php artisan customers:merge-into-company "شركة الأمل" --from-guest-list
 */
class MergeGuestsIntoCompany extends Command
{
    protected $signature = 'customers:merge-into-company
        {company : رقم الشركة أو اسمها}
        {customers?* : أرقام العملاء الأفراد المراد دمجهم}
        {--from-guest-list : دمج كل عميل فرد يطابق اسمه اسماً في قائمة نزلاء الشركة}
        {--force : تنفيذ بدون تأكيد}';

    protected $description = 'دمج نزلاء شركة (المسجلين كعملاء أفراد) في كشف حساب الشركة الموحد';

    public function handle(): int
    {
        $company = $this->findCompany($this->argument('company'));
        if (!$company) {
            return self::FAILURE;
        }

        $sources = $this->resolveSources($company);
        if ($sources->isEmpty()) {
            $this->warn('لا يوجد عملاء لدمجهم.');
            return self::SUCCESS;
        }

        $this->info("الشركة: {$company->name} (#{$company->id})");
        $this->table(
            ['#', 'الاسم', 'الهاتف', 'الحجوزات', 'الدفعات', 'الحركات'],
            $sources->map(fn (Customer $c) => [
                $c->id,
                $c->name,
                $c->phone,
                DB::table('reservations')->where('customer_id', $c->id)->count(),
                DB::table('payments')->where('customer_id', $c->id)->count(),
                DB::table('transactions')->where('customer_id', $c->id)->count(),
            ])->all()
        );

        if (!$this->option('force') && !$this->confirm('سيتم نقل كل ما سبق إلى كشف حساب الشركة وحذف العملاء الأفراد (حذف مؤقت قابل للاستعادة). متابعة؟')) {
            $this->info('تم الإلغاء.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($company, $sources) {
            foreach ($sources as $customer) {
                $this->mergeOne($company, $customer);
            }
        });

        $this->info("تم دمج {$sources->count()} عميل في كشف حساب {$company->name}.");

        return self::SUCCESS;
    }

    private function mergeOne(Customer $company, Customer $customer): void
    {
        $reservationIds = DB::table('reservations')->where('customer_id', $customer->id)->pluck('id');

        // Name the guest on each moved reservation, so the company statement shows who stayed
        foreach ($reservationIds as $reservationId) {
            if (!ReservationGuest::where('reservation_id', $reservationId)->exists()) {
                ReservationGuest::create([
                    'reservation_id' => $reservationId,
                    'name' => $customer->name,
                    'phone' => $customer->phone,
                ]);
            }
        }

        // DB::table so soft-deleted transactions move too and stay with their reservations
        DB::table('reservations')->where('customer_id', $customer->id)->update(['customer_id' => $company->id]);
        DB::table('payments')->where('customer_id', $customer->id)->update(['customer_id' => $company->id]);
        DB::table('transactions')->where('customer_id', $customer->id)->update(['customer_id' => $company->id]);
        DB::table('customer_documents')->where('customer_id', $customer->id)->update(['customer_id' => $company->id]);

        $company->rememberGuest($customer->name, $customer->phone);
        $customer->delete();

        $this->line("  ✓ {$customer->name} (#{$customer->id}) — {$reservationIds->count()} حجز");
    }

    private function findCompany(string $key): ?Customer
    {
        $matches = Customer::where('type', 'company')
            ->where(fn ($q) => ctype_digit($key) ? $q->where('id', (int) $key) : $q->where('name', 'like', "%{$key}%"))
            ->get();

        if ($matches->isEmpty()) {
            $this->error("لا توجد شركة مطابقة لـ \"{$key}\".");
            return null;
        }
        if ($matches->count() > 1) {
            $this->error('أكثر من شركة مطابقة، استخدم الرقم بدل الاسم:');
            $this->table(['#', 'الاسم'], $matches->map(fn ($c) => [$c->id, $c->name])->all());
            return null;
        }

        return $matches->first();
    }

    /** @return \Illuminate\Support\Collection<int, Customer> */
    private function resolveSources(Customer $company)
    {
        $ids = collect($this->argument('customers'))->map(fn ($id) => (int) $id)->filter();

        if ($this->option('from-guest-list')) {
            $names = $company->guests->map(fn ($g) => mb_strtolower(trim($g->name)))->filter()->all();
            $ids = $ids->merge(
                Customer::where('type', '!=', 'company')->orWhereNull('type')->get()
                    ->filter(fn ($c) => in_array(mb_strtolower(trim($c->name)), $names, true))
                    ->pluck('id')
            );
        }

        $customers = Customer::whereIn('id', $ids->unique()->all())->get();

        foreach ($customers as $c) {
            if ($c->id === $company->id || $c->type === 'company') {
                $this->warn("تم تجاهل {$c->name} (#{$c->id}): ليس عميلاً فرداً.");
            }
        }
        $missing = $ids->unique()->diff($customers->pluck('id'));
        if ($missing->isNotEmpty()) {
            $this->warn('أرقام غير موجودة: ' . $missing->implode(', '));
        }

        return $customers
            ->reject(fn ($c) => $c->id === $company->id || $c->type === 'company')
            ->values();
    }
}
