<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Enums\Permission;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Services\Reports\ReportService;
use App\Support\Audit\AuditLogger;
use App\Support\Export\XlsxWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports, private readonly AuditLogger $audit)
    {
    }

    public function show(Request $request, string $type): JsonResponse
    {
        return response()->json(['data' => $this->build($request, $type)]);
    }

    public function export(Request $request, string $type): StreamedResponse|BinaryFileResponse
    {
        abort_unless($request->user()->hasPermissionTo(Permission::ReportsExport->value), 403);
        $format = $request->validate(['format' => ['required', Rule::in(['csv', 'xlsx'])]])['format'];
        $report = $this->build($request, $type);

        $headers = array_map(fn ($c) => $c['label'], $report['columns']);
        $keys = array_map(fn ($c) => $c['key'], $report['columns']);
        $rows = collect($report['rows'])->map(fn ($r) => array_map(fn ($k) => $r[$k] ?? null, $keys));
        $filename = "fleetflow-{$type}-{$report['from']}-to-{$report['to']}.{$format}";

        $this->audit->log('report.exported', null, new: ['type' => $type, 'format' => $format, 'from' => $report['from'], 'to' => $report['to'], 'rows' => $rows->count()]);

        if ($format === 'xlsx') {
            if (! XlsxWriter::available()) {
                throw new BusinessRuleException('Excel export needs the PHP zip extension on the server. Use CSV, or enable ext-zip.', 'XLSX_UNAVAILABLE');
            }
            $path = tempnam(sys_get_temp_dir(), 'ffx');
            XlsxWriter::write($path, $report['title'], $headers, $rows);

            return response()->download($path, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
        }

        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens accents correctly
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                // Neutralise spreadsheet formula injection.
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $row));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    private function build(Request $request, string $type): array
    {
        abort_unless(in_array($type, ReportService::TYPES, true), 404);
        $user = $request->user();
        abort_unless($user->hasPermissionTo(Permission::ReportsView->value), 403);
        $financial = $user->hasPermissionTo(Permission::ReportsFinancial->value);
        abort_if($type === 'financial' && ! $financial, 403, 'Financial reports need the financial reports permission.');

        $data = $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
            'branch_id' => ['nullable', 'integer'], 'vehicle_id' => ['nullable', 'integer'], 'driver_id' => ['nullable', 'integer'],
        ]);
        $to = isset($data['to']) ? Carbon::parse($data['to']) : today();
        $from = isset($data['from']) ? Carbon::parse($data['from']) : $to->copy()->subDays(29);
        if ($from->diffInDays($to) > 731) {
            throw new BusinessRuleException('Reports cover at most two years.', 'VALIDATION_FAILED', ['from' => ['Range too large.']]);
        }

        $report = $this->reports->build($type, [
            'from' => $from, 'to' => $to,
            'branch_id' => isset($data['branch_id']) ? (int) $data['branch_id'] : null,
            'vehicle_id' => isset($data['vehicle_id']) ? (int) $data['vehicle_id'] : null,
            'driver_id' => isset($data['driver_id']) ? (int) $data['driver_id'] : null,
        ]);

        // Cost figures are only for users allowed to see financial data.
        if (! $financial) {
            $moneyKeys = collect($report['columns'])->where('type', 'money')->pluck('key')->all();
            $report['columns'] = array_values(array_filter($report['columns'], fn ($c) => $c['type'] !== 'money'));
            $report['rows'] = collect($report['rows'])->map(fn ($r) => array_diff_key($r, array_flip($moneyKeys)))->values();
            $report['summary'] = array_values(array_filter($report['summary'], fn ($s) => $s['type'] !== 'money'));
            $report['costs_hidden'] = true;
        }

        return $report;
    }
}
