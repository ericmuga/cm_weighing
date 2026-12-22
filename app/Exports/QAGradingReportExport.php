<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class QAGradingReportExport implements FromCollection, WithHeadings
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
            'Carcass No (Agg)',
            'Settlement Weight',
            'Dentition',
            'Fat Cover',
            'Fat Color',
            'Meat Color',
            'Bruising',
            'Muscles',
            'QA Grade',
            'Weight Classification',
            'System Grade',
            'Verdict 1',
            'Verdict 2',
            'Narration',
            'Graded By',
            'First Graded At',
        ];
    }
}
