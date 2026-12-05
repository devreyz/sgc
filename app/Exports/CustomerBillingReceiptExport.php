<?php

namespace App\Exports;

use App\Models\CustomerBillingReceipt;
use App\Models\ProductionDelivery;
use App\Support\Decimal;
use Brick\Math\RoundingMode;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CustomerBillingReceiptExport implements FromArray, ShouldAutoSize, WithEvents, WithStyles, WithTitle
{
    // ── Colunas disponíveis ───────────────────────────────────────────────────
    public const AVAILABLE_COLUMNS = [
        'delivery_date' => 'Data Entrega',
        'product' => 'Produto',
        'customer' => 'Cliente / Destinatário',
        'associate' => 'Produtor',
        'quantity' => 'Quantidade',
        'unit' => 'Unidade',
        'unit_price' => 'Preço Unit. (R$)',
        'gross' => 'Valor Bruto (R$)',
        'fees' => 'Deduções (R$)',
        'net' => 'Valor Líquido (R$)',
        'receipt_number' => 'Nº Faturamento',
        'issued_at' => 'Data de Emissão',
        'project' => 'Projeto',
        'billing_status' => 'Status Dist.',
        'receipt_status' => 'Status Faturamento',
    ];

    public const DEFAULT_COLUMNS = [
        'delivery_date', 'product', 'customer', 'associate',
        'quantity', 'unit', 'unit_price', 'gross', 'fees', 'net',
    ];

    // Colunas numéricas (recebem formatação de número/moeda)
    private const NUMERIC_COLS = ['quantity', 'unit_price', 'gross', 'fees', 'net'];

    protected CustomerBillingReceipt $receipt;

    protected array $selectedColumns;

    protected array $allRows = [];

    // Índices de linha (1-based)
    protected int $titleRow = 1;

    protected int $metaRow = 2;

    protected int $spacerRow = 3;

    protected int $headRow = 4;

    protected int $dataStart = 5;

    protected int $dataCount = 0;

    protected int $footerRow = 0;

    protected int $colCount = 0;

    public function __construct(CustomerBillingReceipt $receipt, array $selectedColumns)
    {
        $this->receipt = $receipt;
        $this->selectedColumns = array_values($selectedColumns);
        $this->colCount = count($this->selectedColumns);
        $this->build();
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  Constrói o array de linhas
    // ─────────────────────────────────────────────────────────────────────────

    protected function build(): void
    {
        $receipt = $this->receipt;
        $cols = $this->selectedColumns;
        $colCount = $this->colCount;

        $customerName = $receipt->customer?->name
            ?? $receipt->organization?->name
            ?? '—';
        $projectName = $receipt->project_summary;
        $issuedAt = $receipt->issued_at?->format('d/m/Y') ?? '—';
        $totalNet = $receipt->total_net === null ? '—' : 'R$ '.Decimal::format(Decimal::of($receipt->total_net), 2, RoundingMode::HalfUp);

        // ── Linha de título (será mesclada) ──────────────────────────────────
        $pad = array_fill(0, max(0, $colCount - 1), null);
        $this->allRows[] = array_merge(
            ['Faturamento — Nº '.$receipt->formatted_number],
            $pad
        );

        // ── Linha de metadados ───────────────────────────────────────────────
        $meta = "Emissão: {$issuedAt}   |   Destinatário: {$customerName}   |   Projeto: {$projectName}   |   Total: {$totalNet}";
        $this->allRows[] = array_merge([$meta], $pad);

        // ── Spacer ───────────────────────────────────────────────────────────
        $this->allRows[] = array_fill(0, $colCount, null);

        // ── Cabeçalho das colunas ────────────────────────────────────────────
        $this->allRows[] = array_map(
            fn ($col) => self::AVAILABLE_COLUMNS[$col] ?? $col,
            $cols
        );

        // ── Linhas de dados ──────────────────────────────────────────────────
        $documentLines = collect($receipt->documentLines());
        $deliveryIds = $receipt->delivery_ids ?? [];

        // Compatibilidade de leitura para comprovantes legados. Novos
        // faturamentos sempre usam exclusivamente as linhas congeladas.
        if ($documentLines->isEmpty() && ! empty($deliveryIds)) {
            $distributions = ProductionDelivery::query()
                ->where('tenant_id', $receipt->tenant_id)
                ->whereIn('id', $deliveryIds)
                ->with(['salesProject:id,title', 'product', 'customer', 'associate.user'])
                ->orderBy('delivery_date')
                ->get();
            $documentLines = $distributions->map(function (ProductionDelivery $distribution) use ($receipt, $customerName): array {
                $gross = $receipt->isEditable() && $distribution->quantity !== null && $distribution->unit_price !== null
                    ? $distribution->exactGrossValue() : null;

                return [
                    'project' => $distribution->salesProject?->title ?? '—',
                    'product' => $distribution->product?->name ?? '—',
                    'unit' => $distribution->product?->unit ?? 'un',
                    'quantity' => $distribution->quantity,
                    'unit_price' => $distribution->unit_price,
                    'document_gross' => $gross,
                    'document_fees' => $gross === null ? null : '0.00',
                    'document_amount' => $gross,
                    'delivery_date' => $distribution->delivery_date?->format('d/m/Y') ?? '—',
                    'customer' => $distribution->customer?->report_name ?? $customerName,
                    'associate' => $distribution->associate?->display_name ?? '—',
                    'billing_status' => $distribution->billing_status?->getLabel() ?? '—',
                ];
            });
        }

        foreach ($documentLines as $line) {
            $gross = $line['document_gross'] ?? null;
            $fees = $line['document_fees'] ?? null;
            $net = $line['document_amount'] ?? null;

            $row = [];
            foreach ($cols as $col) {
                $row[] = match ($col) {
                    'receipt_number' => $receipt->formatted_number,
                    'issued_at' => $receipt->issued_at?->format('d/m/Y') ?? '—',
                    'project' => $line['project'] ?? $projectName,
                    'delivery_date' => $line['delivery_date'] ?? ($receipt->from_date?->format('d/m/Y').' a '.$receipt->to_date?->format('d/m/Y')),
                    'product' => $line['product'] ?? '—',
                    'customer' => $line['customer'] ?? $receipt->customer?->report_name ?? $customerName,
                    'associate' => $line['associate'] ?? 'Consolidado',
                    'quantity' => $line['quantity'] ?? null,
                    'unit' => $line['unit'] ?? 'un',
                    'unit_price' => $line['unit_price'] ?? null,
                    'gross' => $gross,
                    'fees' => $fees,
                    'net' => $net,
                    'billing_status' => $line['billing_status'] ?? 'Faturada',
                    'receipt_status' => $receipt->status?->getLabel() ?? '—',
                    default => '—',
                };
            }
            $this->allRows[] = $row;
        }

        $this->dataCount = $documentLines->count();
        $this->footerRow = $this->dataStart + $this->dataCount;

        // ── Linha de totais (rodapé) ─────────────────────────────────────────
        $footer = [];
        $labelSet = false;
        $units = $documentLines->groupBy(fn (array $line) => mb_strtolower(trim($line['unit'] ?? '')));
        $qtyTotal = $units->count() === 1 && $units->keys()->first() !== ''
            && $documentLines->every(fn (array $line) => filled($line['quantity'] ?? null))
            ? (string) Decimal::sum($documentLines->pluck('quantity')) : null;
        $totalGross = $receipt->total_gross;
        $totalFees = $receipt->total_fees;
        $netFromReceipt = $receipt->total_net;

        foreach ($cols as $col) {
            if (! $labelSet && ! in_array($col, self::NUMERIC_COLS)) {
                // Primeira coluna de texto → rótulo "TOTAL"
                $footer[] = 'TOTAL';
                $labelSet = true;
            } elseif ($col === 'quantity') {
                $footer[] = $qtyTotal;
            } elseif ($col === 'gross') {
                $footer[] = $totalGross;
            } elseif ($col === 'fees') {
                $footer[] = $totalFees !== null && bccomp($totalFees, '0', 2) !== 0 ? $totalFees : null;
            } elseif ($col === 'net') {
                $footer[] = $netFromReceipt;
            } else {
                // unit_price e outras colunas numéricas sem soma definida
                $footer[] = null;
            }
        }

        // Se todas as colunas são numéricas, coloca "TOTAL" na primeira
        if (! $labelSet && ! empty($footer)) {
            $footer[0] = 'TOTAL';
        }

        $this->allRows[] = $footer;
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  Interface maatwebsite/excel
    // ─────────────────────────────────────────────────────────────────────────

    public function array(): array
    {
        return $this->allRows;
    }

    public function title(): string
    {
        return 'Faturamento '.str_replace(['/', '\\', '?', '*', '[', ']', ':'], '-', $this->receipt->formatted_number ?? 'S-N');
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            // Título
            $this->titleRow => [
                'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F172A']],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ],
            // Metadados
            $this->metaRow => [
                'font' => ['italic' => true, 'size' => 9, 'color' => ['rgb' => '475569']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8FAFC']],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ],
            // Cabeçalho das colunas
            $this->headRow => [
                'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
                'borders' => [
                    'bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '475569']],
                ],
            ],
            // Rodapé de totais
            $this->footerRow => [
                'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '0F172A']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
                'borders' => [
                    'top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '64748B']],
                    'bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '64748B']],
                ],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastCol = Coordinate::stringFromColumnIndex($this->colCount);
                $footer = $this->footerRow;

                // ── Mesclar título e metadados ────────────────────────────────
                if ($this->colCount > 1) {
                    $sheet->mergeCells("A{$this->titleRow}:{$lastCol}{$this->titleRow}");
                    $sheet->mergeCells("A{$this->metaRow}:{$lastCol}{$this->metaRow}");
                }

                // ── Alturas de linha ──────────────────────────────────────────
                $sheet->getRowDimension($this->titleRow)->setRowHeight(28);
                $sheet->getRowDimension($this->metaRow)->setRowHeight(20);
                $sheet->getRowDimension($this->spacerRow)->setRowHeight(6);
                $sheet->getRowDimension($this->headRow)->setRowHeight(22);
                $sheet->getRowDimension($footer)->setRowHeight(22);

                // ── Congelar painel abaixo do cabeçalho ────────────────────────
                $sheet->freezePane('A'.($this->headRow + 1));

                // ── Cores alternadas nas linhas de dados ──────────────────────
                for ($row = $this->dataStart; $row < $footer; $row++) {
                    $bg = ($row % 2 === 0) ? 'FFFFFF' : 'F8FAFC';
                    $sheet->getStyle("A{$row}:{$lastCol}{$row}")
                        ->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setRGB($bg);

                    $sheet->getStyle("A{$row}:{$lastCol}{$row}")
                        ->getBorders()->getBottom()
                        ->setBorderStyle(Border::BORDER_THIN)
                        ->getColor()->setRGB('E2E8F0');
                }

                // ── Formatação numérica e alinhamento por coluna ─────────────
                $colIdx = 1;
                foreach ($this->selectedColumns as $col) {
                    $letter = Coordinate::stringFromColumnIndex($colIdx);
                    $dataRange = "{$letter}{$this->dataStart}:{$letter}{$footer}";

                    if ($col === 'quantity') {
                        $sheet->getStyle($dataRange)
                            ->getNumberFormat()
                            ->setFormatCode('#,##0.000');
                        $sheet->getStyle("{$letter}{$this->headRow}:{$letter}{$footer}")
                            ->getAlignment()
                            ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    } elseif (in_array($col, ['unit_price', 'gross', 'fees', 'net'])) {
                        $sheet->getStyle($dataRange)
                            ->getNumberFormat()
                            ->setFormatCode('"R$ "#,##0.00');
                        $sheet->getStyle("{$letter}{$this->headRow}:{$letter}{$footer}")
                            ->getAlignment()
                            ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    }
                    $colIdx++;
                }

                // ── Bordas da tabela (da linha de header ao rodapé) ────────────
                $tableRange = "A{$this->headRow}:{$lastCol}{$footer}";

                // Borda interna vertical (entre colunas)
                $sheet->getStyle($tableRange)
                    ->getBorders()->getVertical()
                    ->setBorderStyle(Border::BORDER_THIN)
                    ->getColor()->setRGB('CBD5E1');

                // Borda externa da tabela
                $sheet->getStyle($tableRange)
                    ->getBorders()->getOutline()
                    ->setBorderStyle(Border::BORDER_MEDIUM)
                    ->getColor()->setRGB('94A3B8');

                // ── Indentação nas células de texto do cabeçalho ─────────────
                $sheet->getStyle("A{$this->titleRow}")
                    ->getAlignment()->setIndent(1);
                $sheet->getStyle("A{$this->metaRow}")
                    ->getAlignment()->setIndent(1);
            },
        ];
    }
}
