<?php

namespace App\Exports\Concerns;

use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

/**
 * The government header on every Excel export (Canva "ALL": documents carry the government header), like the PDFs:
 * Republic of the Philippines, Mountain Province, Bontoc, OMAG, then the document's title and date. Six rows go above
 * the column names, so the column names are on row 7 and the records start on row 8.
 */
trait GovHeader
{
    public const HEADER_ROWS = 6;

    /** The document's name under the header, e.g. "Beneficiary List". */
    abstract protected function documentTitle(): string;

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event) {
            $sheet = $event->sheet->getDelegate();
            $lastColumn = $sheet->getHighestColumn();
            $sheet->insertNewRowBefore(1, self::HEADER_ROWS);
            $lines = ['Republic of the Philippines', 'Province of Mountain Province', 'Municipality of Bontoc', 'OFFICE OF THE MUNICIPAL AGRICULTURIST',
                $this->documentTitle().' · generated '.now()->format('M j, Y g:i A')];
            foreach ($lines as $i => $line) {
                $row = $i + 1;
                $sheet->setCellValueExplicit("A{$row}", $line, DataType::TYPE_STRING);
                $sheet->mergeCells("A{$row}:{$lastColumn}{$row}");
                $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("A{$row}")->getFont()->setBold($row >= 4)->setSize($row === 4 ? 12 : 10);
            }
            $sheet->getStyle('A'.(self::HEADER_ROWS + 1).":{$lastColumn}".(self::HEADER_ROWS + 1))->getFont()->setBold(true);
        }];
    }
}
