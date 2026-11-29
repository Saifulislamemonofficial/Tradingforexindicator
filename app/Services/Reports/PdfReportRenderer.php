<?php

namespace App\Services\Reports;

use Barryvdh\DomPDF\Facade\Pdf;
use Brick\Math\BigDecimal;

/**
 * PDF performance report (A4). Charts are drawn as static SVG from the same
 * series the dashboard uses; no JavaScript is involved.
 */
class PdfReportRenderer
{
    /**
     * @param  array<string, mixed>  $data  ReportBuilder::performance()
     */
    public function render(array $data): string
    {
        $data['equitySvg'] = $this->lineChart($data['report']['charts']['equity']['values']);
        $data['monthlyMax'] = $this->maxAbs($data['report']['charts']['monthly']['values']);

        return Pdf::loadView('reports.performance-pdf', $data)
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->output();
    }

    /**
     * @param  list<string>  $values
     */
    public function lineChart(array $values, int $width = 700, int $height = 180): ?string
    {
        if (count($values) < 2) {
            return null;
        }

        $nums = array_map('floatval', $values); // drawing coordinates only
        $min = min($nums);
        $max = max($nums);
        $span = $max - $min ?: 1.0;
        $pad = 6;
        $points = [];
        foreach ($nums as $i => $v) {
            $x = $pad + $i * ($width - 2 * $pad) / (count($nums) - 1);
            $y = $pad + ($max - $v) * ($height - 2 * $pad) / $span;
            $points[] = round($x, 1).','.round($y, 1);
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="'.$height.'" viewBox="0 0 '.$width.' '.$height.'">'
            .'<rect width="100%" height="100%" fill="#ffffff"/>'
            .'<line x1="0" y1="'.($height - 1).'" x2="'.$width.'" y2="'.($height - 1).'" stroke="#e2e8f0" stroke-width="1"/>'
            .'<polyline fill="none" stroke="#2563eb" stroke-width="2" stroke-linejoin="round" points="'.implode(' ', $points).'"/>'
            .'</svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * @param  list<string>  $values
     */
    private function maxAbs(array $values): string
    {
        $max = BigDecimal::zero();
        foreach ($values as $v) {
            $abs = BigDecimal::of($v)->abs();
            if ($abs->isGreaterThan($max)) {
                $max = $abs;
            }
        }

        return (string) $max;
    }
}
