<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class SlaughterGradingReportExport implements FromCollection, WithHeadings
{
    public function __construct(private Collection $rows)
    {
    }

    public function collection(): Collection
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return [
            'Vendor No',
            'Vendor Name',
            'Receipt No',
            'Qty Supplied',
            'Total CDW (kg)',
            'Premium',
            'High Grade',
            'FAQ',
            'Standard',
            'Commercial',
            'Poor C',
            'Condemned',
            '1st Grade',
            '2nd Grade',
            'Class R',
            'Downgraded Count',
        ];
    }
}
