<?php

namespace App\Services\Documents;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

final class CprDeliveryImport
{
    public function __construct(private readonly DeliveryDocumentComparison $comparison) {}

    public function extract(UploadedFile $file): string
    {
        $binary = config('documents.pdftotext');
        if (! $binary) {
            throw ValidationException::withMessages(['file' => 'A leitura de PDFs CPR precisa do pdftotext configurado no servidor.']);
        }
        $process = new Process([$binary, '-f', '1', '-l', '51', '-layout', '-enc', 'UTF-8', $file->getRealPath(), '-'], timeout: 15);
        $contents = '';
        try {
            $process->mustRun(function (string $type, string $chunk) use (&$contents): void {
                if ($type === Process::OUT) {
                    $contents .= $chunk;
                    if (strlen($contents) > 700000) {
                        throw ValidationException::withMessages(['file' => 'O texto do PDF excede o limite de importação.']);
                    }
                }
            });
        } catch (ExceptionInterface) {
            throw ValidationException::withMessages(['file' => 'Não foi possível extrair a camada de texto do PDF.']);
        } finally {
            $process->stop();
        }
        if (substr_count($contents, "\f") > 50) {
            throw ValidationException::withMessages(['file' => 'O relatório deve ter até 50 páginas.']);
        }

        return $contents;
    }

    public function parse(string $text): array
    {
        $parseError = fn () => ValidationException::withMessages(['file' => 'O PDF não contém os campos e linhas esperados de um relatório CPR com camada de texto.']);
        if (! preg_match('/RELAT[ÓO]RIO\s+DE\s+ENTREGA\s+CPR\s*[:\-]?\s*([A-Z]{2}\/\d+\/\d+\/\d+)/iu', $text, $cpr)
            || ! preg_match('/\b(\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2})\b/u', $text, $cnpj)) {
            throw $parseError();
        }

        $members = preg_split('/Nome do Benefici[áa]rio Fornecedor[^\r\n]*/iu', $text);
        $header = array_shift($members);
        if (! preg_match('/Valor Total da Entrega.{0,150}?R\$\s*([\d.]+,\d{2})/isu', $header, $total)
            && ! preg_match('/R\$\s*([\d.]+,\d{2})/u', $header, $total)) {
            throw $parseError();
        }
        preg_match('/Código da Entrega\s*\R\s*([\d. ]+)/iu', $header, $code);
        preg_match('/Razão Social(?:\h{2,}CNPJ)?\h*\R\h*(.+?)(?:\h{2,}|\R|$)/iu', $header, $organization);
        $rows = [];
        foreach ($members as $index => $member) {
            if (! preg_match('/\b(\d{3}\.\d{3}\.\d{3}-\d{2})\b/u', $member, $cpf, PREG_OFFSET_CAPTURE)) {
                throw $parseError();
            }
            $name = preg_split('/\s{2,}|\R/u', trim(substr($member, 0, $cpf[1][1])))[0];
            $digits = preg_replace('/\D/', '', $cpf[1][0]);
            $matched = preg_match_all('/^\h*(.+?)\h+(1\h+)?([\p{L}][\p{L}.\/-]{0,19})\h+([\d.]+,\d{1,4})\h+([\d.]+,\d{1,4})\h+([\d.]+,\d{2})\h*$/mu', $member, $matches, PREG_SET_ORDER);
            if (! $matched) {
                throw $parseError();
            }
            foreach ($matches as $line => $match) {
                $product = trim($match[1]);
                $rows[] = [
                    'cpf' => $digits, 'name' => $name, 'product' => $product, 'unit' => $match[3],
                    'quantity' => $this->decimal($match[4]), 'price' => $this->decimal($match[5]), 'gross' => $this->decimal($match[6]),
                    'source' => ['beneficiary' => $index + 1, 'line' => $line + 1],
                ];
            }
        }
        if ($rows === [] || count($rows) > 5000) {
            throw $parseError();
        }

        return [
            'cpr' => strtoupper($cpr[1]), 'cnpj' => preg_replace('/\D/', '', $cnpj[1]),
            'delivery_code' => trim($code[1] ?? ''), 'organization' => trim($organization[1] ?? ''),
            'total' => $this->decimal($total[1]), 'rows' => $rows,
        ];
    }

    public function compare(array $report, array $external, ?string $organizationCnpj, ?string $expectedCpr): array
    {
        $results = [];
        $rowsTotal = array_reduce($external['rows'], fn ($sum, $row) => bcadd($sum, $row['gross'], 2), '0.00');
        foreach ([
            'CNPJ da organização' => [preg_replace('/\D/', '', (string) $organizationCnpj), $external['cnpj']],
            'Número da CPR' => [strtoupper(trim((string) $expectedCpr)), $external['cpr']],
            'Valor total da entrega' => [$report['total'], $external['total']],
            'Soma das linhas do PDF' => [$external['total'], $rowsTotal],
        ] as $label => [$expected, $actual]) {
            if ($expected !== $actual) {
                $results[] = ['label' => $label, 'status' => 'divergent', 'expected' => $expected, 'actual' => $actual];
            }
        }
        return [...$results, ...$this->comparison->compare($report, $external['rows'], true)];
    }

    private function decimal(string $value): string
    {
        return str_replace(',', '.', str_replace('.', '', $value));
    }
}
