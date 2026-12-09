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
            ['#', 'النوع', 'الاسم', 'الهاتف', 'الحجوزات', 'الدفعات', 'الحركات'],
            $sources->map(fn (Customer $c) => [
                $c->id,
                $c->type === 'company' ? 'شركة مكررة' : 'نزيل',
                $c->name,
                $c->phone,
                DB::table('reservations')->where('customer_id', $c->id)->count(),
                DB::table('payments')->where('customer_id', $c->id)->count(),
                DB::table('transactions')->where('customer_id', $c->id)->count(),
            ])->all()
        );

        if (!$this->option('force') && !$this->confirmed('سيتم نقل كل ما سبق إلى كشف حساب الشركة وحذف السجلات المدمجة (حذف مؤقت قابل للاستعادة). متابعة؟ اكتب yes أو نعم')) {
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
        $isDuplicateCompany = $customer->type === 'company';

        // A duplicate company's guest list joins the kept company's list
        if ($isDuplicateCompany) {
            foreach ($customer->guests as $guest) {
                $company->rememberGuest($guest->name, $guest->phone);
            }
        }

        // Name the guests on each moved reservation, so the company statement shows who
        // stayed: an individual is the guest; a duplicate company record's guests are its
        // العميل 1 / العميل 2 (older records) — reservations that already carry guests keep them
        $guestsForReservation = $isDuplicateCompany
            ? collect([$customer->contact_name_1, $customer->contact_name_2])
                ->map(fn ($n) => trim((string) $n))->filter()
                ->map(fn ($n) => ['name' => $n, 'phone' => null])->values()->all()
            : [['name' => $customer->name, 'phone' => $customer->phone]];

        foreach ($reservationIds as $reservationId) {
            if (ReservationGuest::where('reservation_id', $reservationId)->exists()) {
                continue;
            }
            foreach ($guestsForReservation as $guest) {
                ReservationGuest::create(['reservation_id' => $reservationId] + $guest);
            }
        }

        // DB::table so soft-deleted transactions move too and stay with their reservations
        DB::table('reservations')->where('customer_id', $customer->id)->update(['customer_id' => $company->id]);
        DB::table('payments')->where('customer_id', $customer->id)->update(['customer_id' => $company->id]);
        DB::table('transactions')->where('customer_id', $customer->id)->update(['customer_id' => $company->id]);
        DB::table('customer_documents')->where('customer_id', $customer->id)->update(['customer_id' => $company->id]);

        if (!$isDuplicateCompany) {
            $company->rememberGuest($customer->name, $customer->phone);
        }
        $customer->delete();

        $kind = $isDuplicateCompany ? 'نسخة مكررة من الشركة' : 'نزيل';
        $this->line("  ✓ {$customer->name} (#{$customer->id}, {$kind}) — {$reservationIds->count()} حجز");
    }

    /**
     * Laravel's confirm() rejects "yes" typed in an RTL / non-UTF-8 Windows console,
     * where the input arrives with invisible direction marks — strip them first.
     */
    private function confirmed(string $question): bool
    {
        $answer = (string) $this->ask($question, 'no');
        $answer = mb_strtolower(trim(preg_replace('/[^\p{L}]/u', '', $answer) ?? ''));

        return in_array($answer, ['y', 'yes', 'نعم', 'ن'], true);
    }

    /**
     * Spelling variants of one name compare equal: "اللجنة العليا" = "اللجنه  العليا" =
     * "اللجنه العلیا". Ta marbuta/ha, hamza forms of alef, alef maqsura/ya, diacritics,
     * tatweel and extra spaces are ignored.
     */
    private function normalizeName(?string $name): string
    {
        $name = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}\x{200E}\x{200F}]/u', '', (string) $name);
        $name = strtr($name, [
            'ة' => 'ه', 'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
            'ى' => 'ي', 'ی' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي',
        ]);

        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }

    /** Other company records carrying exactly the same name — duplicates to fold in */
    private function duplicateCompanies(Customer $company)
    {
        $name = $this->normalizeName($company->name);

        return Customer::where('type', 'company')->where('id', '!=', $company->id)->get()
            ->filter(fn ($c) => $this->normalizeName($c->name) === $name)
            ->values();
    }

    private function findCompany(string $key): ?Customer
    {
        // Matched in PHP, not SQL LIKE, so "اللجنة" also finds "اللجنه"
        $needle = $this->normalizeName($key);
        $matches = Customer::where('type', 'company')->orderBy('id')->get()
            ->filter(fn ($c) => ctype_digit($key)
                ? $c->id === (int) $key
                : str_contains($this->normalizeName($c->name), $needle))
            ->values();

        if ($matches->isEmpty()) {
            $this->error("لا توجد شركة مطابقة لـ \"{$key}\".");
            return null;
        }
        // Same company entered several times: keep the oldest record, the rest are merged into it
        if ($matches->map(fn ($c) => $this->normalizeName($c->name))->unique()->count() === 1) {
            return $matches->first();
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
            // Guest names from the company and from all its duplicate records
            $names = DB::table('company_guests')
                ->whereIn('customer_id', $this->duplicateCompanies($company)->pluck('id')->push($company->id))
                ->pluck('name')
                ->map(fn ($n) => $this->normalizeName($n))->filter()->unique()->all();
            $ids = $ids->merge(
                Customer::where(fn ($q) => $q->where('type', '!=', 'company')->orWhereNull('type'))->get()
                    ->filter(fn ($c) => in_array($this->normalizeName($c->name), $names, true))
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

        $individuals = $customers->reject(fn ($c) => $c->id === $company->id || $c->type === 'company');

        // Duplicate records of the same company go first, so their guest lists are
        // in place before --from-guest-list individuals are matched against them
        return $this->duplicateCompanies($company)->concat($individuals)->values();
    }
}
