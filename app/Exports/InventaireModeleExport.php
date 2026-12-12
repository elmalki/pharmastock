<?php

namespace App\Exports;

use App\Models\Produit;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/** Modèle d'inventaire : les produits déjà connus de l'officine, colonnes Quantité / Péremption / Lot à remplir. */
class InventaireModeleExport extends DefaultValueBinder implements FromArray, WithHeadings, ShouldAutoSize, WithEvents, WithCustomValueBinder
{
    public function headings(): array
    {
        return ['Code-barres', 'Désignation', 'Quantité', 'Péremption (MM/AA)', 'Lot', 'Prix de vente'];
    }

    public function array(): array
    {
        return Produit::orderBy('label')->get(['barcode', 'label', 'prix_public'])
            ->map(fn ($p) => [(string) $p->barcode, $p->label, null, null, null, $p->prix_public ? (float) $p->prix_public : null])
            ->all();
    }

    /** Codes-barres et dates en texte : Excel ne doit pas les transformer en nombres (6,11E+12) ni en dates. */
    public function bindValue(Cell $cell, $value): bool
    {
        if (in_array($cell->getColumn(), ['A', 'D', 'E'], true)) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $e) {
            $s = $e->sheet->getDelegate();
            $s->getStyle('A1:F1')->getFont()->setBold(true);
            $s->getStyle('A1:F1')->getFill()->setFillType('solid')->getStartColor()->setRGB('E0E7FF');
            $s->getStyle('A:A')->getNumberFormat()->setFormatCode('@');
            $s->getStyle('D:E')->getNumberFormat()->setFormatCode('@');
            $s->freezePane('A2');
        }];
    }
}
