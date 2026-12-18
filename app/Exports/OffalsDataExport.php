<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\FromCollection;

class OffalsDataExport implements FromCollection, withHeadings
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
                'Sno', 'Customer Name','product_code', 'Product','Scale Reading','Net Weight', 'Is Manual', 'Recorded By','Recorded DateTime'
            ];
    }
}
