<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HotelSetting;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Monthly reservations report (التقرير الشهري): one row per day of the month with
 * occupied / vacant apartments, occupancy rate, and amounts in SDG and USD on their
 * actual dates: stay charges spread over the nights they cover and accumulated over
 * all time (all bookings up to that day), payments on the day they were received,
 * remaining = all bookings so far − all payments so far.
 * Amounts come from reservation transactions (same source as كشف الحساب).
 */
class MonthlyReportController extends Controller
{
    private const CURRENCIES = ['SDG', 'USD'];

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->build($request));
    }

    public function export(Request $request): StreamedResponse
    {
        $report = $this->build($request);
        $hotel = HotelSetting::first();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('التقرير الشهري');
        $sheet->setRightToLeft(true);
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);

        $lastCol = 'J';
        $row = 1;

        $hotelName = $hotel?->official_name ?? $hotel?->trade_name ?? 'الفندق';
        $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
        $sheet->setCellValue("A{$row}", $hotelName);
        $sheet->getStyle("A{$row}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 18, 'color' => ['rgb' => '1F4E78']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(30);
        $row++;

        $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
        $sheet->setCellValue("A{$row}", 'التقرير الشهري للحجوزات — ' . $report['month']);
        $sheet->getStyle("A{$row}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 15, 'color' => ['rgb' => '1F4E78']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $row++;

        $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
        $sheet->setCellValue(
            "A{$row}",
            'إجمالي الشقق: ' . $report['total_rooms'] . ' — تاريخ الطباعة: ' . Carbon::now()->format('Y-m-d H:i')
        );
        $sheet->getStyle("A{$row}")->applyFromArray([
            'font' => ['size' => 10, 'color' => ['rgb' => '666666']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $row += 2;

        // Total cards above the table (same as the page): title row + one line per currency
        $totals = $report['totals'];
        $cardTop = $row;
        $cards = [
            ['A', 'C', 'متوسط نسبة الإشغال', [
                [$totals['occupancy_rate'] / 100, '0.0%'],
                [$totals['occupied'] . ' ليلة مشغولة من ' . ($totals['occupied'] + $totals['vacant']), null],
            ], false],
            ['D', 'E', 'إجمالي الحجوزات', $this->moneyLines($totals['total']), false],
            ['F', 'G', 'إجمالي المدفوع', $this->moneyLines($totals['paid']), false],
            ['H', 'J', 'إجمالي المتبقي', $this->moneyLines($totals['remaining']), true],
        ];
        foreach ($cards as [$from, $to, $title, $lines, $highlight]) {
            $r = $cardTop;
            $sheet->mergeCells("{$from}{$r}:{$to}{$r}");
            $sheet->setCellValue("{$from}{$r}", $title);
            $sheet->getStyle("{$from}{$r}:{$to}{$r}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '1F4E78']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DDEBF7']],
            ]);
            foreach ($lines as [$value, $format]) {
                $r++;
                $sheet->mergeCells("{$from}{$r}:{$to}{$r}");
                $sheet->setCellValue("{$from}{$r}", $value);
                $style = $sheet->getStyle("{$from}{$r}:{$to}{$r}");
                $style->getFont()->setBold($format !== null)->setSize($format !== null ? 11 : 9);
                if ($format) {
                    $style->getNumberFormat()->setFormatCode($format);
                }
                if ($highlight && is_numeric($value) && $value > 0) {
                    $style->getFont()->getColor()->setRGB('C00000');
                }
            }
            $sheet->getStyle("{$from}{$cardTop}:{$to}{$r}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['outline' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '4472C4']]],
            ]);
        }
        $sheet->getRowDimension($cardTop)->setRowHeight(17);
        $sheet->getRowDimension($cardTop + 1)->setRowHeight(17);
        $sheet->getRowDimension($cardTop + 2)->setRowHeight(17);
        $row = $cardTop + 4;

        $headers = [
            'التاريخ', 'الشقق المشغولة', 'الشقق الشاغرة', 'نسبة الإشغال',
            'إجمالي الحجوزات (جنيه)', 'إجمالي الحجوزات (دولار)',
            'المدفوع (جنيه)', 'المدفوع (دولار)', 'المتبقي (جنيه)', 'المتبقي (دولار)',
        ];
        $headerRow = $row;
        $sheet->fromArray($headers, null, "A{$headerRow}");
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
            'font' => ['color' => ['rgb' => 'FFFFFF'], 'bold' => true, 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4472C4']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(32);
        $sheet->freezePane('A' . ($headerRow + 1));

        $line = fn (array $r) => [
            $r['occupied'], $r['vacant'], $r['occupancy_rate'] / 100,
            $r['total']['SDG'], $r['total']['USD'],
            $r['paid']['SDG'], $r['paid']['USD'],
            $r['remaining']['SDG'], $r['remaining']['USD'],
        ];

        $row = $headerRow + 1;
        $firstDataRow = $row;
        foreach ($report['days'] as $day) {
            $sheet->setCellValue("A{$row}", $day['date']);
            $sheet->fromArray($line($day), null, "B{$row}", true);
            $row++;
        }
        $lastDataRow = $row - 1;

        $sheet->getStyle("A{$firstDataRow}:{$lastCol}{$lastDataRow}")->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle("A{$firstDataRow}:A{$lastDataRow}")->getFont()->setBold(true);

        // Totals row: amounts only (occupancy totals are in the card above)
        $sheet->setCellValue("A{$row}", 'الإجمالي');
        $sheet->fromArray(array_slice($line($totals), 3), null, "E{$row}", true);
        $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F4E78']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THICK, 'color' => ['rgb' => '000000']]],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(25);

        $sheet->getStyle("D{$firstDataRow}:D{$row}")->getNumberFormat()->setFormatCode('0.0%');
        $sheet->getStyle("E{$firstDataRow}:J{$row}")->getNumberFormat()->setFormatCode('#,##0.00');

        foreach (['A' => 13, 'B' => 13, 'C' => 13, 'D' => 12, 'E' => 18, 'F' => 18, 'G' => 16, 'H' => 16, 'I' => 16, 'J' => 16] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
        $sheet->getPageSetup()->setPrintArea("A1:{$lastCol}{$row}");

        $filename = 'monthly_report_' . $report['month'] . '.xlsx';
        $writer = new Xlsx($spreadsheet);

        return new StreamedResponse(function () use ($writer) {
            $writer->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /** One numeric card line per currency, formatted with its Arabic label. */
    private function moneyLines(array $money): array
    {
        return [
            [$money['SDG'], '#,##0.00 "جنيه"'],
            [$money['USD'], '#,##0.00 "دولار"'],
        ];
    }

    /**
     * Builds the per-day rows for the requested month (?month=YYYY-MM, default current).
     */
    private function build(Request $request): array
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        $start = $request->input('month')
            ? Carbon::createFromFormat('Y-m-d', $request->input('month') . '-01')->startOfDay()
            : Carbon::now()->startOfMonth();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $from = $start->toDateString();
        $to = $end->toDateString();
        $today = Carbon::now()->toDateString();

        $totalRooms = Room::count();

        $reservations = Reservation::with(['stayRooms', 'transactions'])
            ->where('status', '<>', 'cancelled')
            ->where(function ($q) use ($from, $to) {
                $q->where(fn ($x) => $x->where('check_in_date', '<=', $to)->where('check_out_date', '>=', $from))
                    ->orWhere('status', 'checked_in');
            })
            ->get();

        $toDate = fn ($value) => $value
            ? substr((string) ($value instanceof Carbon ? $value->toDateString() : $value), 0, 10)
            : null;

        $zero = fn () => array_fill_keys(self::CURRENCIES, 0.0);
        $days = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $days[$d->toDateString()] = [
                'date' => $d->toDateString(),
                'rooms' => [],
                'total' => $zero(),
                'paid' => $zero(),
            ];
        }

        foreach ($reservations as $reservation) {
            // Occupied nights: each room counts on every night of its stay; an in-house
            // guest past the departure date still holds the room up to today.
            foreach ($reservation->stayRooms as $room) {
                $ci = $toDate($room->pivot->check_in_date) ?? $toDate($reservation->check_in_date);
                $co = $toDate($room->pivot->check_out_date) ?? $toDate($reservation->check_out_date);
                $inHouse = $reservation->status === 'checked_in' && !$room->pivot->transferred_at;

                foreach ($days as $date => $_) {
                    $holds = ($ci <= $date && $date < $co)
                        || ($inHouse && $co <= $date && $date <= $today);
                    if ($holds) {
                        $days[$date]['rooms'][$room->id] = true;
                    }
                }
            }

        }

        // Amounts on their actual dates: a stay charge is spread over the nights it
        // covers; other charges and every payment go on the day they were recorded.
        // Everything dated before the month goes into the opening balance, so the
        // bookings total is all bookings ever up to each day, not just this month's.
        $opening = ['total' => $zero(), 'paid' => $zero()];
        $transactions = Transaction::with('reservation:id,status,check_in_date,check_out_date')
            ->whereHas('reservation', fn ($q) => $q->where('status', '<>', 'cancelled'))
            ->where(function ($q) use ($to) {
                $q->where('transaction_date', '<=', $to . ' 23:59:59')
                    ->orWhere(fn ($x) => $x->where('type', 'debit')->where('check_in_date', '<=', $to))
                    ->orWhere(fn ($x) => $x->where('type', 'debit')->whereNotNull('room_id')->whereNull('check_in_date')
                        ->whereHas('reservation', fn ($r) => $r->where('check_in_date', '<=', $to)));
            })
            ->get();

        $add = function (?string $date, string $key, string $currency, float $amount) use (&$days, &$opening, $from) {
            if (!$date) {
                return;
            }
            if ($date < $from) {
                $opening[$key][$currency] += $amount;
            } elseif (isset($days[$date])) {
                $days[$date][$key][$currency] += $amount;
            }
        };

        foreach ($transactions as $t) {
            $currency = in_array($t->currency, self::CURRENCIES, true) ? $t->currency : 'SDG';
            $amount = (float) $t->amount;
            $recordedOn = $toDate($t->transaction_date ?? $t->created_at);

            if ($t->type === 'credit') {
                $add($recordedOn, 'paid', $currency, $amount);
                continue;
            }
            if ($t->type !== 'debit') {
                continue;
            }

            $ci = $toDate($t->check_in_date) ?? ($t->room_id ? $toDate($t->reservation?->check_in_date) : null);
            $co = $toDate($t->check_out_date) ?? ($t->room_id ? $toDate($t->reservation?->check_out_date) : null);

            if ($ci && $co && $ci < $co) {
                $nights = Carbon::parse($ci)->diffInDays(Carbon::parse($co));
                $perNight = $amount / max(1, $nights);
                for ($n = Carbon::parse($ci); $n->toDateString() < $co; $n->addDay()) {
                    $add($n->toDateString(), 'total', $currency, $perNight);
                }
            } else {
                $add($recordedOn, 'total', $currency, $amount);
            }
        }

        $rows = [];
        $totals = [
            'occupied' => 0, 'vacant' => 0, 'occupancy_rate' => 0,
            'total' => $zero(), 'paid' => $zero(), 'remaining' => $zero(),
        ];

        // Bookings total is cumulative: all bookings ever, up to that day. Paid stays per
        // day; remaining = all bookings so far − all payments so far (balance on that day).
        $runTotal = $opening['total'];
        $runPaid = $opening['paid'];
        foreach ($days as $day) {
            $occupied = min(count($day['rooms']), $totalRooms);
            $cumulative = [];
            $remaining = [];
            foreach (self::CURRENCIES as $c) {
                $runTotal[$c] += $day['total'][$c];
                $runPaid[$c] += $day['paid'][$c];
                $totals['paid'][$c] += $day['paid'][$c];
                $cumulative[$c] = round($runTotal[$c], 2);
                $remaining[$c] = round($runTotal[$c] - $runPaid[$c], 2);
                $totals['total'][$c] = $cumulative[$c];
                $totals['remaining'][$c] = $remaining[$c];
            }
            $day['total'] = $cumulative;
            $totals['occupied'] += $occupied;
            $totals['vacant'] += $totalRooms - $occupied;

            $rows[] = [
                'date' => $day['date'],
                'occupied' => $occupied,
                'vacant' => $totalRooms - $occupied,
                'occupancy_rate' => $totalRooms > 0 ? round($occupied / $totalRooms * 100, 1) : 0,
                'total' => $day['total'],
                'paid' => $day['paid'],
                'remaining' => $remaining,
            ];
        }

        // Totals: room-nights for occupied/vacant, average occupancy over the month
        $roomNights = $totalRooms * count($rows);
        $totals['occupancy_rate'] = $roomNights > 0 ? round($totals['occupied'] / $roomNights * 100, 1) : 0;

        return [
            'month' => $start->format('Y-m'),
            'total_rooms' => $totalRooms,
            'days' => $rows,
            'totals' => $totals,
        ];
    }
}
