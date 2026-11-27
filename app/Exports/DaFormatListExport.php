<?php

namespace App\Exports;

use App\Models\Beneficiary;
use App\Models\DistributionCycle;
use App\Models\Intervention;
use App\Models\InterventionRecord;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The lists the offices exchange, in the formats of the manuscript's Appendix C:
 *   final:     DA-CAR's "Final List of Beneficiaries" of one program and season (title block, then NO, SYSTEM GENERATED
 *              RSBSA NUMBER, LAST NAME, FIRST NAME, MIDDLE NAME, SUFFIX AND EXTENSION, BARANGAY, MUNICIPALITY, AREA TO BE
 *              PLANTED, and the quantity)
 *   unclaimed: OMAG's "UNCLAIMED <program> AS OF <date>" (NO., RSBSA SYSTEM GENERATED NO., FIRST NAME, MIDDLE NAME,
 *              LAST NAME, ADDRESS)
 * Every cell is text, so RSBSA numbers keep their dashes and zeros.
 */
class DaFormatListExport implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithStyles, WithTitle
{
    public const FINAL = 'final';

    public const UNCLAIMED = 'unclaimed';

    private int $titleRows = 0;

    public function __construct(private readonly string $kind, private readonly DistributionCycle $cycle, private readonly Intervention $intervention) {}

    public function bindValue(Cell $cell, mixed $value): bool
    {
        $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

        return true;
    }

    public function title(): string
    {
        return $this->kind === self::FINAL ? 'Final List' : 'Unclaimed';
    }

    public function array(): array
    {
        $records = $this->records();
        $program = $this->intervention->name;

        if ($this->kind === self::UNCLAIMED) {
            $titles = [['UNCLAIMED '.mb_strtoupper($program).' AS OF '.mb_strtoupper(now()->format('F j, Y'))]];
            $header = ['NO.', 'RSBSA SYSTEM GENERATED NO.', 'FIRST NAME', 'MIDDLE NAME', 'LAST NAME', 'ADDRESS'];
            $rows = $records->values()->map(fn (InterventionRecord $r, int $i) => [
                $i + 1, $r->beneficiary->rsbsaDisplay(), $r->beneficiary->first_name, (string) $r->beneficiary->middle_name,
                trim($r->beneficiary->last_name.' '.$r->beneficiary->name_extension), mb_strtoupper((string) $r->beneficiary->barangay?->name),
            ])->all();
        } else {
            $titles = [
                [$this->intervention->source === Intervention::SOURCE_DA ? 'Department of Agriculture - Cordillera Administrative Region' : 'Municipal Government of Bontoc - Office of the Municipal Agriculturist'],
                ['Final List of Beneficiaries'],
                [$program],
                [$this->cycle->label.' ('.$this->cycle->code.')'],
                ['Province of Mountain Province'],
            ];
            $unit = $this->intervention->unit ? ' ('.mb_strtoupper($this->intervention->unit).')' : '';
            $header = ['NO', 'SYSTEM GENERATED RSBSA NUMBER', 'LAST NAME', 'FIRST NAME', 'MIDDLE NAME', 'SUFFIX AND EXTENSION', 'BARANGAY',
                'MUNICIPALITY', 'AREA TO BE PLANTED', 'QUANTITY'.$unit];
            $rows = $records->values()->map(fn (InterventionRecord $r, int $i) => [
                $i + 1, $r->beneficiary->rsbsaDisplay(), $r->beneficiary->last_name, $r->beneficiary->first_name, (string) $r->beneficiary->middle_name,
                (string) $r->beneficiary->name_extension, mb_strtoupper((string) $r->beneficiary->barangay?->name), mb_strtoupper(Beneficiary::MUNICIPALITY),
                $r->beneficiary->farm_area_ha === null ? '' : number_format((float) $r->beneficiary->farm_area_ha, 2),
                $r->quantity === null ? '' : rtrim(rtrim((string) $r->quantity, '0'), '.'),
            ])->all();
        }
        $this->titleRows = count($titles) + 1;   // a blank row before the header

        return [...$titles, [''], $header, ...$rows];
    }

    public function styles(Worksheet $sheet): array
    {
        $styles = [$this->titleRows + 1 => ['font' => ['bold' => true]]];
        for ($row = 1; $row < $this->titleRows; $row++) {
            $styles[$row] = ['font' => ['bold' => true, 'size' => $row === 1 ? 12 : 11]];
        }

        return $styles;
    }

    /** @return Collection<int, InterventionRecord> the program's farmers in the cycle (unclaimed: still to claim), by barangay and name */
    private function records(): Collection
    {
        return InterventionRecord::with('beneficiary.barangay:id,name')
            ->where(['distribution_cycle_id' => $this->cycle->id, 'intervention_id' => $this->intervention->id])
            ->whereIn('beneficiary_id', Beneficiary::select('id'))
            ->when($this->kind === self::UNCLAIMED, fn ($q) => $q->where('claim_status', InterventionRecord::CLAIM_UNCLAIMED)
                ->whereIn('validation_status', InterventionRecord::CLAIMABLE))
            ->get()
            ->sortBy(fn (InterventionRecord $r) => [$r->beneficiary->barangay?->name, $r->beneficiary->last_name, $r->beneficiary->first_name])
            ->values();
    }
}
