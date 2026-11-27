<?php

namespace App\Exports;

use App\Exports\Concerns\GovHeader;
use App\Models\FarmerNeed;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

/** The farmer needs survey of one year, for the planning workshop; every cell is text. */
class FarmerNeedsExport implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithEvents, WithHeadings
{
    use GovHeader;

    public function __construct(private readonly int $year) {}

    protected function documentTitle(): string
    {
        return "Farmer Needs Survey {$this->year}";
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

        return true;
    }

    public function headings(): array
    {
        return ['Date', 'Barangay', 'Farmer', 'Need', 'Program', 'Quantity', 'Crop', 'Source', 'Notes', 'Recorded By'];
    }

    public function array(): array
    {
        return FarmerNeed::with(['barangay:id,name', 'beneficiary', 'intervention:id,source,name', 'recorder:id,username'])
            ->where('year', $this->year)->orderBy('surveyed_on')->orderBy('id')->get()
            ->map(fn (FarmerNeed $n) => [
                $n->surveyed_on->format('M j, Y'), (string) $n->barangay?->name, (string) $n->beneficiary?->fullName(), $n->need,
                (string) $n->intervention?->sourcedName(), $n->quantity === null ? '' : rtrim(rtrim((string) $n->quantity, '0'), '.'),
                (string) $n->crop, FarmerNeed::SOURCES[$n->source] ?? $n->source, (string) $n->notes, (string) $n->recorder?->username,
            ])->all();
    }
}
