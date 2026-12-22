<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Reports\BusinessReport;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        [$from, $to, $cinemaId, $group] = $this->filters($request);
        $report = $this->report($request, $from, $to, $cinemaId);
        $summary = $report->summary();
        $trend = $report->trend($group);
        $maxTrend = max(1, (float) $trend->max(fn ($row) => $row['tickets'] + $row['food']));

        return view('admin.reports.index', [
            'from' => $from,
            'to' => $to,
            'cinemaId' => $cinemaId,
            'group' => $group,
            'groups' => BusinessReport::GROUPS,
            'cinemas' => $request->user()->assignedCinemas()->orderBy('name')->get(),
            'summary' => $summary,
            'trend' => $trend,
            'maxTrend' => $maxTrend,
            'cinemaRevenue' => $report->byCinema(),
            'movieRevenue' => $report->topMovies(),
            'foodByProduct' => $report->foodByProduct(),
            'roomOccupancy' => $report->occupancyByRoom(),
            'topShowtimes' => $report->topShowtimes(),
            'staffActivity' => $report->staffActivity(),
            'attention' => $report->attention(),
            'paymentMethods' => (clone $report->paidBookings())
                ->selectRaw("COALESCE(bookings.payment_method, 'Chưa ghi nhận') AS method, COUNT(*) AS transactions, SUM(bookings.total_amount - COALESCE(bookings.discount_amount, 0)) AS revenue")
                ->groupBy('bookings.payment_method')
                ->orderByDesc('revenue')
                ->get(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $to, $cinemaId, $group] = $this->filters($request);
        $report = $this->report($request, $from, $to, $cinemaId);
        $summary = $report->summary();
        $trend = $report->trend($group);
        $cinemas = $report->byCinema();
        $movies = $report->topMovies(50);
        $food = $report->foodByProduct(100);
        $rooms = $report->occupancyByRoom();
        $staff = $report->staffActivity();

        return response()->streamDownload(function () use ($from, $to, $summary, $trend, $cinemas, $movies, $food, $rooms, $staff) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                throw new \RuntimeException('Không thể tạo tệp báo cáo.');
            }
            $row = fn (array $cells) => fputcsv($out, array_map(fn ($cell) => is_string($cell) ? $this->safeCsvCell($cell) : $cell, $cells));

            fwrite($out, "\xEF\xBB\xBF");
            $row(['Báo cáo kinh doanh YUNFLIMS', $from->format('d/m/Y'), $to->format('d/m/Y')]);
            $row([]);
            $row(['TỔNG QUAN']);
            $row(['Tiền vé', $summary['ticket_revenue']]);
            $row(['Tiền đồ ăn', $summary['food_revenue']]);
            $row(['Giảm giá', $summary['discount']]);
            $row(['Thực thu', $summary['net_revenue']]);
            $row(['Đơn vé', $summary['bookings']]);
            $row(['Số vé', $summary['tickets']]);
            $row(['Đơn đồ ăn', $summary['food_orders']]);
            $row([]);
            $row(['THEO KỲ', 'Tiền vé', 'Tiền đồ ăn', 'Giảm giá', 'Thực thu']);
            foreach ($trend as $t) {
                $row([$t['label'], $t['tickets'], $t['food'], $t['discount'], $t['net']]);
            }
            $row([]);
            $row(['THEO RẠP', 'Đơn vé', 'Tiền vé', 'Tiền đồ ăn', 'Giảm giá', 'Thực thu']);
            foreach ($cinemas as $c) {
                $row([$c->name, $c->orders, $c->tickets, $c->food, $c->discount, $c->net]);
            }
            $row([]);
            $row(['PHIM', 'Đơn', 'Vé', 'Tiền vé']);
            foreach ($movies as $m) {
                $row([$m->title, (int) $m->orders, (int) $m->tickets, (float) $m->revenue]);
            }
            $row([]);
            $row(['ĐỒ ĂN', 'Số lượng', 'Doanh thu']);
            foreach ($food as $f) {
                $row([$f->product_name, (int) $f->quantity, (float) $f->revenue]);
            }
            $row([]);
            $row(['LẤP ĐẦY THEO PHÒNG', 'Phòng', 'Suất', 'Ghế bán', 'Sức chứa', 'Tỷ lệ %']);
            foreach ($rooms as $r) {
                $row([$r->cinema, $r->room, (int) $r->showtimes, (int) $r->sold, (int) $r->capacity, $r->occupancy]);
            }
            $row([]);
            $row(['NHÂN VIÊN', 'Đơn vé quầy', 'Tiền vé', 'Đơn đồ ăn', 'Tiền đồ ăn', 'Vé đã soát']);
            foreach ($staff as $s) {
                $row([$s->name, $s->ticket_orders, $s->ticket_revenue, $s->food_orders, $s->food_revenue, $s->scans]);
            }
            fclose($out);
        }, 'yunflims-bao-cao-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function report(Request $request, Carbon $from, Carbon $to, ?int $cinemaId): BusinessReport
    {
        return new BusinessReport($from, $to, $request->user()->assignedCinemaIds()->map(fn ($id) => (int) $id), $cinemaId);
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'cinema_id' => ['nullable', 'integer', 'exists:cinemas,id'],
            'group' => ['nullable', 'in:'.implode(',', array_keys(BusinessReport::GROUPS))],
        ]);
        if (isset($data['cinema_id']) && ! $request->user()->canAccessCinema((int) $data['cinema_id'])) {
            abort(403, 'Bạn không được xem dữ liệu của rạp này.');
        }
        $from = isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : now()->startOfMonth();
        $to = isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : now()->endOfDay();

        if ($from->greaterThan($to)) {
            throw ValidationException::withMessages([
                'from' => '"Từ ngày" phải trước hoặc bằng "Đến ngày".',
            ]);
        }
        if ($from->copy()->addYear()->lt($to->copy()->startOfDay())) {
            throw ValidationException::withMessages([
                'to' => 'Khoảng thời gian báo cáo tối đa 1 năm. Hãy chọn "Đến ngày" sớm hơn.',
            ]);
        }

        return [$from, $to, isset($data['cinema_id']) ? (int) $data['cinema_id'] : null, $data['group'] ?? 'day'];
    }

    private function safeCsvCell(string $value): string
    {
        return preg_match('/^[\s]*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
    }
}
