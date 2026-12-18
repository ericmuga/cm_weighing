<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\FromCollection;

class IDTLinesExport implements FromCollection, withHeadings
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
        return
            [
                'IDT No.',
                'Item Code',
                'Item Description',
                'Total Weight',
                'Total Pieces',
                'From Location',
                'To Location',
                'Issuer',
                'Narration',
                'Recorded Date Time',
            ];
    }
}
