<?php

namespace App\Services;

use App\Exceptions\AppError;
use Dompdf\Dompdf;
use Dompdf\Options;

class ReportService extends BaseService
{
    public const REVENUE_STATUSES = ['PAID', 'PROCESSING', 'READY', 'COMPLETED', 'NOT_COLLECTED'];

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function generate(string $type, array $filters = []): array
    {
        $now   = now_wib();
        $today = $now->toDateString();

        $from = $this->normalizeDate($filters['from'] ?? null, $today);
        $to   = $this->normalizeDate($filters['to'] ?? null, $today);
        $date = $this->normalizeDate($filters['date'] ?? null, $today);

        $merchantId = isset($filters['merchant_id']) && $filters['merchant_id'] !== '' && is_numeric($filters['merchant_id'])
            ? (int) $filters['merchant_id']
            : null;
        $method = isset($filters['method']) ? strtoupper(trim((string) $filters['method'])) : '';
        $status = isset($filters['status']) ? strtoupper(trim((string) $filters['status'])) : '';

        return match ($type) {
            'sales_by_tenant'    => $this->salesByTenant($from, $to, $merchantId),
            'sales_by_menu'      => $this->salesByMenu($from, $to, $merchantId),
            'payments'           => $this->payments($from, $to, $merchantId, $method, $status),
            'unfulfilled_orders' => $this->unfulfilledOrders($from, $to, $merchantId),
            'refunds'            => $this->refunds($from, $to, $merchantId, $status),
            'daily_inventory'    => $this->dailyInventory($date, $merchantId),
            default              => throw new AppError('Jenis laporan tidak dikenal', 404),
        };
    }

    /**
     * @param array<string, mixed> $report
     */
    public function toCsv(array $report): string
    {
        $fp = fopen('php://temp', 'r+');
        fwrite($fp, "\xEF\xBB\xBF");

        $headers = array_map(fn ($v) => $this->sanitizeCsvCell((string) $v), $report['headers'] ?? []);
        fputcsv($fp, $headers, ';', '"', '\\');

        foreach ($report['rows'] ?? [] as $row) {
            $cells = [];
            foreach ($row as $val) {
                $cells[] = $this->sanitizeCsvCell((string) ($val ?? ''));
            }
            fputcsv($fp, $cells, ';', '"', '\\');
        }

        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);

        return $csv === false ? '' : $csv;
    }

    /**
     * @param array<string, mixed> $report
     */
    public function toPdf(array $report): string
    {
        $title   = esc((string) ($report['title'] ?? 'Laporan'));
        $headers = $report['headers'] ?? [];
        $rows    = $report['rows'] ?? [];
        $summary = $report['summary'] ?? [];

        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>'
            . 'body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#222;}'
            . 'h2{margin:0 0 6px 0;font-size:16px;}'
            . '.meta{margin-bottom:10px;color:#555;font-size:10px;}'
            . 'table{width:100%;border-collapse:collapse;margin-top:8px;}'
            . 'th,td{border:1px solid #ccc;padding:5px 6px;text-align:left;}'
            . 'th{background:#f2f2f2;font-weight:bold;}'
            . '.summary{margin-top:10px;font-size:11px;font-weight:bold;}'
            . '</style></head><body>';

        $html .= "<h2>{$title}</h2>";
        $html .= '<div class="meta">Dicetak: ' . esc(now_wib()->toDateTimeString()) . ' WIB</div>';
        $html .= '<table><thead><tr>';
        foreach ($headers as $h) {
            $html .= '<th>' . esc((string) $h) . '</th>';
        }
        $html .= '</tr></thead><tbody>';

        if ($rows === []) {
            $colspan = max(1, count($headers));
            $html .= "<tr><td colspan=\"{$colspan}\">Tidak ada data</td></tr>";
        } else {
            foreach ($rows as $row) {
                $html .= '<tr>';
                foreach ($row as $cell) {
                    $html .= '<td>' . esc((string) ($cell ?? '')) . '</td>';
                }
                $html .= '</tr>';
            }
        }
        $html .= '</tbody></table>';

        if ($summary !== []) {
            $parts = [];
            foreach ($summary as $k => $v) {
                $parts[] = esc((string) $k) . ': ' . esc((string) $v);
            }
            $html .= '<div class="summary">' . implode(' | ', $parts) . '</div>';
        }

        $html .= '</body></html>';

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * @return array<string, mixed>
     */
    private function salesByTenant(string $from, string $to, ?int $merchantId): array
    {
        $fromDt = $from . ' 00:00:00';
        $toDt   = $to . ' 23:59:59';

        $statuses = implode(',', array_map(fn ($s) => $this->db->escape($s), self::REVENUE_STATUSES));
        $params   = [$fromDt, $toDt];
        $whereSql = "o.status IN ({$statuses}) AND o.paid_at >= ? AND o.paid_at <= ?";

        if ($merchantId !== null) {
            $whereSql .= ' AND o.merchant_id = ?';
            $params[]  = $merchantId;
        }

        $sql = "SELECT m.id AS merchant_id, m.name AS merchant_name, "
            . "COUNT(o.id) AS order_count, "
            . "COALESCE(SUM(oi_sum.portions), 0) AS portions_sold, "
            . "COALESCE(SUM(o.subtotal), 0) AS subtotal, "
            . "COALESCE(SUM(o.service_fee), 0) AS service_fee, "
            . "COALESCE(SUM(o.total_amount), 0) AS total_amount "
            . "FROM orders o "
            . "JOIN merchants m ON m.id = o.merchant_id "
            . "LEFT JOIN (SELECT order_id, SUM(quantity) AS portions FROM order_items GROUP BY order_id) oi_sum ON oi_sum.order_id = o.id "
            . "WHERE {$whereSql} "
            . "GROUP BY m.id, m.name "
            . "ORDER BY total_amount DESC, m.name ASC";

        $data = $this->db->query($sql, $params)->getResultArray();

        $rows          = [];
        $totalOrders   = 0;
        $totalPortions = 0;
        $totalRevenue  = 0.0;

        foreach ($data as $d) {
            $orders   = (int) $d['order_count'];
            $portions = (int) $d['portions_sold'];
            $subtotal = (float) $d['subtotal'];
            $fee      = (float) $d['service_fee'];
            $total    = (float) $d['total_amount'];

            $totalOrders   += $orders;
            $totalPortions += $portions;
            $totalRevenue  += $total;

            $rows[] = [
                'merchant_name' => $d['merchant_name'],
                'order_count'   => $orders,
                'portions_sold' => $portions,
                'subtotal'      => number_format($subtotal, 2, '.', ''),
                'service_fee'   => number_format($fee, 2, '.', ''),
                'total_amount'  => number_format($total, 2, '.', ''),
            ];
        }

        return [
            'type'    => 'sales_by_tenant',
            'title'   => 'Laporan Penjualan per Tenant',
            'filters' => ['from' => $from, 'to' => $to, 'merchant_id' => $merchantId],
            'headers' => ['Tenant', 'Jumlah Pesanan', 'Porsi Terjual', 'Subtotal', 'Biaya Layanan', 'Total'],
            'rows'    => $rows,
            'summary' => [
                'total_orders'   => $totalOrders,
                'total_portions' => $totalPortions,
                'total_revenue'  => number_format($totalRevenue, 2, '.', ''),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function salesByMenu(string $from, string $to, ?int $merchantId): array
    {
        $builder = $this->db->table('order_items oi')
            ->select('oi.menu_name, m.name AS merchant_name, SUM(oi.quantity) AS portions_sold, SUM(oi.line_total) AS revenue')
            ->join('orders o', 'o.id = oi.order_id')
            ->join('merchants m', 'm.id = o.merchant_id')
            ->whereIn('o.status', self::REVENUE_STATUSES)
            ->where('o.paid_at >=', $from . ' 00:00:00')
            ->where('o.paid_at <=', $to . ' 23:59:59');

        if ($merchantId !== null) {
            $builder->where('o.merchant_id', $merchantId);
        }

        $data = $builder
            ->groupBy(['oi.menu_id', 'oi.menu_name', 'm.name'])
            ->orderBy('portions_sold', 'DESC')
            ->orderBy('revenue', 'DESC')
            ->get()
            ->getResultArray();

        $rows          = [];
        $totalPortions = 0;
        $totalRevenue  = 0.0;

        foreach ($data as $d) {
            $portions = (int) $d['portions_sold'];
            $revenue  = (float) $d['revenue'];

            $totalPortions += $portions;
            $totalRevenue  += $revenue;

            $rows[] = [
                'menu_name'     => $d['menu_name'],
                'merchant_name' => $d['merchant_name'],
                'portions_sold' => $portions,
                'revenue'       => number_format($revenue, 2, '.', ''),
            ];
        }

        return [
            'type'    => 'sales_by_menu',
            'title'   => 'Laporan Penjualan per Menu',
            'filters' => ['from' => $from, 'to' => $to, 'merchant_id' => $merchantId],
            'headers' => ['Menu', 'Tenant', 'Porsi Terjual', 'Pendapatan'],
            'rows'    => $rows,
            'summary' => [
                'total_portions' => $totalPortions,
                'total_revenue'  => number_format($totalRevenue, 2, '.', ''),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payments(string $from, string $to, ?int $merchantId, string $method, string $status): array
    {
        $fromDt = $from . ' 00:00:00';
        $toDt   = $to . ' 23:59:59';

        $builder = $this->db->table('payments p')
            ->select('p.payment_reference, o.order_code, m.name AS merchant_name, p.attempt_no, p.method, p.amount, p.status, p.paid_at')
            ->join('orders o', 'o.id = p.order_id')
            ->join('merchants m', 'm.id = o.merchant_id')
            ->where('COALESCE(p.paid_at, p.created_at) >=', $fromDt)
            ->where('COALESCE(p.paid_at, p.created_at) <=', $toDt);

        if ($merchantId !== null) {
            $builder->where('o.merchant_id', $merchantId);
        }
        if ($method !== '') {
            $builder->where('p.method', $method);
        }
        if ($status !== '') {
            $builder->where('p.status', $status);
        }

        $data = $builder->orderBy('p.id', 'DESC')->get()->getResultArray();

        $rows        = [];
        $totalAmount = 0.0;
        foreach ($data as $d) {
            $amt          = (float) $d['amount'];
            $totalAmount += $amt;
            $rows[]       = [
                'payment_reference' => $d['payment_reference'],
                'order_code'        => $d['order_code'],
                'merchant_name'     => $d['merchant_name'],
                'attempt_no'        => (int) $d['attempt_no'],
                'method'            => $d['method'],
                'amount'            => number_format($amt, 2, '.', ''),
                'status'            => $d['status'],
                'paid_at'           => $d['paid_at'] ?? '-',
            ];
        }

        return [
            'type'    => 'payments',
            'title'   => 'Laporan Transaksi Pembayaran',
            'filters' => [
                'from'        => $from,
                'to'          => $to,
                'merchant_id' => $merchantId,
                'method'      => $method !== '' ? $method : null,
                'status'      => $status !== '' ? $status : null,
            ],
            'headers' => ['Referensi', 'Kode Pesanan', 'Tenant', 'Percobaan Ke', 'Metode', 'Nominal', 'Status', 'Waktu Bayar'],
            'rows'    => $rows,
            'summary' => [
                'count'        => count($rows),
                'total_amount' => number_format($totalAmount, 2, '.', ''),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function unfulfilledOrders(string $from, string $to, ?int $merchantId): array
    {
        $builder = $this->db->table('orders o')
            ->select('o.order_code, m.name AS merchant_name, o.status, o.rejected_reason, o.total_amount, o.created_at')
            ->join('merchants m', 'm.id = o.merchant_id')
            ->whereIn('o.status', ['CANCELLED', 'EXPIRED', 'REJECTED', 'NOT_COLLECTED'])
            ->where('o.created_at >=', $from . ' 00:00:00')
            ->where('o.created_at <=', $to . ' 23:59:59');

        if ($merchantId !== null) {
            $builder->where('o.merchant_id', $merchantId);
        }

        $data = $builder->orderBy('o.id', 'DESC')->get()->getResultArray();

        $rows        = [];
        $totalAmount = 0.0;
        foreach ($data as $d) {
            $amt          = (float) $d['total_amount'];
            $totalAmount += $amt;
            $rows[]       = [
                'order_code'    => $d['order_code'],
                'merchant_name' => $d['merchant_name'],
                'status'        => $d['status'],
                'reason'        => $d['rejected_reason'] ?? '-',
                'total_amount'  => number_format($amt, 2, '.', ''),
                'created_at'    => $d['created_at'],
            ];
        }

        return [
            'type'    => 'unfulfilled_orders',
            'title'   => 'Laporan Pesanan Tidak Terpenuhi',
            'filters' => ['from' => $from, 'to' => $to, 'merchant_id' => $merchantId],
            'headers' => ['Kode Pesanan', 'Tenant', 'Status', 'Alasan', 'Nominal', 'Waktu Dibuat'],
            'rows'    => $rows,
            'summary' => [
                'count'        => count($rows),
                'total_amount' => number_format($totalAmount, 2, '.', ''),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function refunds(string $from, string $to, ?int $merchantId, string $status): array
    {
        $builder = $this->db->table('refunds r')
            ->select('o.order_code, m.name AS merchant_name, r.amount, r.reason_type, r.status, u.name AS processor_name, r.failure_reason, r.processed_at')
            ->join('orders o', 'o.id = r.order_id')
            ->join('merchants m', 'm.id = o.merchant_id')
            ->join('users u', 'u.id = r.processed_by', 'left')
            ->where('r.created_at >=', $from . ' 00:00:00')
            ->where('r.created_at <=', $to . ' 23:59:59');

        if ($merchantId !== null) {
            $builder->where('o.merchant_id', $merchantId);
        }
        if ($status !== '') {
            $builder->where('r.status', $status);
        }

        $data = $builder->orderBy('r.id', 'DESC')->get()->getResultArray();

        $rows        = [];
        $totalAmount = 0.0;
        foreach ($data as $d) {
            $amt          = (float) $d['amount'];
            $totalAmount += $amt;
            $rows[]       = [
                'order_code'     => $d['order_code'],
                'merchant_name'  => $d['merchant_name'],
                'amount'         => number_format($amt, 2, '.', ''),
                'reason_type'    => $d['reason_type'],
                'status'         => $d['status'],
                'processor_name' => $d['processor_name'] ?? '-',
                'failure_reason' => $d['failure_reason'] ?? '-',
                'processed_at'   => $d['processed_at'] ?? '-',
            ];
        }

        return [
            'type'    => 'refunds',
            'title'   => 'Laporan Refund',
            'filters' => [
                'from'        => $from,
                'to'          => $to,
                'merchant_id' => $merchantId,
                'status'      => $status !== '' ? $status : null,
            ],
            'headers' => ['Kode Pesanan', 'Tenant', 'Nominal', 'Jenis Alasan', 'Status', 'Pemroses', 'Alasan Gagal', 'Waktu Diproses'],
            'rows'    => $rows,
            'summary' => [
                'count'        => count($rows),
                'total_amount' => number_format($totalAmount, 2, '.', ''),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function dailyInventory(string $date, ?int $merchantId): array
    {
        $today = now_wib()->toDateString();
        if ($date === $today && $merchantId !== null) {
            (new InventoryService($this->db))->ensureDay($merchantId, $date);
        }

        $builder = $this->db->table('menu_inventory_daily inv')
            ->select('mn.name AS menu_name, mc.name AS merchant_name, inv.stock_date, inv.daily_stock, inv.reserved_qty, inv.sold_qty, inv.waste_qty')
            ->join('menus mn', 'mn.id = inv.menu_id')
            ->join('merchants mc', 'mc.id = mn.merchant_id')
            ->where('inv.stock_date', $date);

        if ($merchantId !== null) {
            $builder->where('mn.merchant_id', $merchantId);
        }

        $data = $builder->orderBy('mc.name', 'ASC')->orderBy('mn.name', 'ASC')->get()->getResultArray();

        $rows = [];
        foreach ($data as $d) {
            $daily    = (int) $d['daily_stock'];
            $reserved = (int) $d['reserved_qty'];
            $sold     = (int) $d['sold_qty'];
            $waste    = (int) $d['waste_qty'];
            $rem      = $daily - $reserved - $sold - $waste;

            $rows[] = [
                'menu_name'     => $d['menu_name'],
                'merchant_name' => $d['merchant_name'],
                'stock_date'    => $d['stock_date'],
                'daily_stock'   => $daily,
                'reserved_qty'  => $reserved,
                'sold_qty'      => $sold,
                'waste_qty'     => $waste,
                'remaining_qty' => $rem,
            ];
        }

        return [
            'type'    => 'daily_inventory',
            'title'   => 'Laporan Stok Harian',
            'filters' => ['date' => $date, 'merchant_id' => $merchantId],
            'headers' => ['Menu', 'Tenant', 'Tanggal', 'Stok Harian', 'Direservasi', 'Terjual', 'Terbuang', 'Sisa'],
            'rows'    => $rows,
            'summary' => ['count' => count($rows)],
        ];
    }

    private function normalizeDate(mixed $val, string $fallback): string
    {
        $str = trim((string) ($val ?? ''));
        if ($str === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $str)) {
            return $fallback;
        }
        return $str;
    }

    private function sanitizeCsvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }
}
