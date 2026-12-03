<?php

namespace App\Services\Documents;

use Illuminate\Validation\ValidationException;
use SimpleXMLElement;

final class InvoiceXmlImport
{
    private const NS = 'http://www.portalfiscal.inf.br/nfe';

    public function __construct(private readonly DeliveryDocumentComparison $comparison) {}

    public function parse(string $original): array
    {
        if (strlen($original) > 2_097_152 || ! mb_check_encoding($original, 'UTF-8') || str_contains($original, "\0")
            || preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $original)) {
            throw ValidationException::withMessages(['xml' => 'Use um XML UTF-8 de até 2 MB, sem DTD ou entidades.']);
        }
        $xml = @simplexml_load_string($original, SimpleXMLElement::class, LIBXML_NONET);
        if (! $xml || $xml->getName() !== 'nfeProc' || ($xml->getDocNamespaces()[''] ?? '') !== self::NS) {
            throw ValidationException::withMessages(['xml' => 'Envie o XML processado da NF-e, com protocolo.']);
        }
        $root = $xml->children(self::NS);
        $invoice = $root->NFe->infNFe ?? null;
        $protocol = $root->protNFe->infProt ?? null;
        $key = (string) ($protocol->chNFe ?? '');
        if (! $invoice || ! preg_match('/^\d{44}$/D', $key) || (string) $invoice->attributes()['Id'] !== 'NFe'.$key
            || ! in_array((string) $protocol->cStat, ['100', '150'], true)
            || ! preg_match('/^\d{15}$/D', (string) $protocol->nProt)) {
            throw ValidationException::withMessages(['xml' => 'A chave e o protocolo de autorização da NF-e precisam estar presentes e coincidir.']);
        }

        $rows = [];
        foreach ($invoice->det as $item) {
            $product = $item->prod;
            $row = [
                'code' => trim((string) $product->cProd), 'product' => trim((string) $product->xProd),
                'unit' => trim((string) $product->uCom), 'quantity' => (string) $product->qCom,
                'price' => (string) $product->vUnCom, 'gross' => (string) $product->vProd,
                'source' => (int) $item->attributes()['nItem'],
            ];
            if ($row['product'] === '' || $row['code'] === '' || $row['unit'] === '' || $row['source'] < 1) {
                throw ValidationException::withMessages(['xml' => 'Um item da NF-e está sem identificação ou unidade.']);
            }
            foreach (['quantity', 'price', 'gross'] as $field) {
                if (! preg_match('/^\d{1,15}(?:\.\d{1,10})?$/D', $row[$field])) {
                    throw ValidationException::withMessages(['xml' => 'Quantidade ou valor inválido em um item da NF-e.']);
                }
            }
            if (isset($rows[$row['source']])) {
                throw ValidationException::withMessages(['xml' => 'A NF-e contém itens com numeração duplicada.']);
            }
            $rows[$row['source']] = $row;
        }

        $productsTotal = (string) ($invoice->total->ICMSTot->vProd ?? '');
        if ($rows === [] || ! preg_match('/^\d{1,15}\.\d{2}$/D', $productsTotal)
            || ! isset($invoice->emit, $invoice->dest, $invoice->ide)) {
            throw ValidationException::withMessages(['xml' => 'A NF-e não contém itens ou total de produtos válido.']);
        }

        return [
            'key' => $key, 'protocol' => (string) $protocol->nProt, 'number' => (string) $invoice->ide->nNF,
            'series' => (string) $invoice->ide->serie, 'issued_at' => (string) ($invoice->ide->dhEmi ?: $invoice->ide->dEmi),
            'issuer' => ['name' => (string) $invoice->emit->xNome, 'document' => (string) ($invoice->emit->CNPJ ?: $invoice->emit->CPF)],
            'recipient' => ['name' => (string) $invoice->dest->xNome, 'document' => (string) ($invoice->dest->CNPJ ?: $invoice->dest->CPF)],
            'carrier' => ['name' => (string) ($invoice->transp->transporta->xNome ?? ''), 'plate' => (string) ($invoice->transp->veicTransp->placa ?? '')],
            'additional_info' => (string) ($invoice->infAdic->infCpl ?? ''),
            'products_total' => $productsTotal, 'invoice_total' => (string) ($invoice->total->ICMSTot->vNF ?? ''),
            'rows' => array_values($rows),
        ];
    }

    public function compare(array $report, array $invoice, ?string $organizationCnpj): array
    {
        $differences = [];
        $rowsTotal = array_reduce($invoice['rows'], fn ($sum, $row) => bcadd($sum, $row['gross'], 2), '0.00');
        foreach ([
            'Documento do emitente' => [preg_replace('/\D/', '', (string) $organizationCnpj), $invoice['issuer']['document']],
            'Valor dos produtos' => [$report['total'], $invoice['products_total']],
            'Soma das linhas do XML' => [$invoice['products_total'], $rowsTotal],
        ] as $label => [$expected, $actual]) {
            if ($expected === '' || $expected !== $actual) {
                $differences[] = ['label' => $label, 'status' => 'divergent', 'expected' => $expected, 'actual' => $actual];
            }
        }

        return [...$differences, ...$this->comparison->compare($report, $invoice['rows'], false)];
    }
}
