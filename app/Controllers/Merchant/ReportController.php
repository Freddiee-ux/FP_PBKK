<?php

namespace App\Controllers\Merchant;

use App\Controllers\ApiController;
use App\Exceptions\AppError;
use App\Filters\MerchantFilter;
use App\Services\ReportService;
use CodeIgniter\HTTP\ResponseInterface;

class ReportController extends ApiController
{
    public function show(string $type): ResponseInterface
    {
        return $this->run(function () use ($type) {
            $format = strtolower(trim((string) ($this->request->getGet('format') ?: 'json')));
            if (! in_array($format, ['json', 'csv', 'pdf'], true)) {
                throw new AppError('Format laporan harus json, csv, atau pdf', 422);
            }

            $filters = [
                'from'        => $this->request->getGet('from'),
                'to'          => $this->request->getGet('to'),
                'date'        => $this->request->getGet('date'),
                'merchant_id' => (int) MerchantFilter::$merchantId,
                'method'      => $this->request->getGet('method'),
                'status'      => $this->request->getGet('status'),
            ];

            $service = new ReportService();
            $report  = $service->generate($type, $filters);

            if ($format === 'csv') {
                return $this->response
                    ->setStatusCode(200)
                    ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
                    ->setHeader('Content-Disposition', "attachment; filename=\"{$type}.csv\"")
                    ->setBody($service->toCsv($report));
            }

            if ($format === 'pdf') {
                return $this->response
                    ->setStatusCode(200)
                    ->setHeader('Content-Type', 'application/pdf')
                    ->setHeader('Content-Disposition', "attachment; filename=\"{$type}.pdf\"")
                    ->setBody($service->toPdf($report));
            }

            return $this->respond($report);
        });
    }
}
