<?php

namespace App\Services;

use App\Models\{Company, Invoice, Receipt};
use DOMDocument;
use DOMElement;

/** Exportação do SAF-T (AO) de facturação, versão 1.01_01. Só entram documentos emitidos no esquema assinado. */
class Saft
{
    private const NS = 'urn:OECD:StandardAuditFile-Tax:AO_1.01_01';
    private const INVOICE_TYPES = ['FT' => 'FT', 'FR' => 'FR', 'FA' => 'FT', 'ND' => 'ND', 'AF' => 'AF', 'FG' => 'FG', 'NC' => 'NC'];
    private const WORK_TYPES = ['PF' => 'PF', 'EN' => 'NE'];
    private const MECHANISM = ['transferencia' => 'TB', 'dinheiro' => 'NU', 'multicaixa' => 'MB', 'cheque' => 'CH'];

    private DOMDocument $doc;

    private static function n($v): string { return number_format((float) $v, 2, '.', ''); }
    private static function cut($v, int $max, string $empty = 'Desconhecido'): string { $s = trim((string) $v); return mb_substr($s === '' ? $empty : $s, 0, $max); }

    /** Cria filhos a partir de um array; valores null são omitidos; listas repetem o elemento. */
    private function add(DOMElement $parent, string $name, $value): void
    {
        if ($value === null) return;
        if (is_array($value) && array_is_list($value)) { foreach ($value as $v) $this->add($parent, $name, $v); return; }
        $el = $parent->appendChild($this->doc->createElementNS(self::NS, $name));
        if (is_array($value)) foreach ($value as $k => $v) $this->add($el, $k, $v);
        else $el->appendChild($this->doc->createTextNode((string) $value));
    }

    private static function taxCode(float $rate): string { return $rate == 14 ? 'NOR' : ($rate == 0 ? 'ISE' : ($rate < 14 ? 'RED' : 'OUT')); }

    private static function productCode($line): string { return self::cut($line->code ?: 'ART' . substr(md5($line->description), 0, 10), 60); }

    private static function lines(Invoice $d, string $side, bool $movement = false): array
    {
        $out = [];
        foreach ($d->lines as $i => $l) {
            $rate = (float) $l->ivaRate; $qty = (float) $l->qty;
            $row = ['LineNumber' => $i + 1,
                'OrderReferences' => $d->origin && $d->docType !== 'NC' ? ['OriginatingON' => $d->origin->docNumber, 'OrderDate' => $d->origin->issueDate->toDateString()] : null,
                'ProductCode' => self::productCode($l), 'ProductDescription' => self::cut($l->description, 200), 'Quantity' => $qty + 0, 'UnitOfMeasure' => 'UN',
                'UnitPrice' => $qty > 0 ? round($l->net / $qty, 6) : 0];
            if (!$movement) $row['TaxPointDate'] = substr((string) ($d->taxPointDate ?: $d->issueDate->toDateString()), 0, 10);
            if ($d->docType === 'NC') $row['References'] = ['Reference' => $d->refNumber, 'Reason' => self::cut($d->originId ? $d->description : 'Anulação', 50)];
            $row['Description'] = self::cut($l->description, 200);
            $row[$side] = self::n($l->net);
            $row['Tax'] = ['TaxType' => 'IVA', 'TaxCountryRegion' => 'AO', 'TaxCode' => self::taxCode($rate), 'TaxPercentage' => self::n($rate)];
            if ($rate == 0) { $row['TaxExemptionReason'] = $l->exemptionReason; $row['TaxExemptionCode'] = $l->exemptionCode; }
            $disc = Fiscal::r2($qty * $l->price - $l->net);
            if ($disc > 0) $row['SettlementAmount'] = self::n($disc);
            $out[] = $row;
        }
        return $out;
    }

    private static function totals(Invoice $d): array
    {
        return ['TaxPayable' => self::n($d->ivaAmount), 'NetTotal' => self::n($d->subtotal), 'GrossTotal' => self::n($d->grossTotal)];
    }

    private static function luanda($at): string { return $at->copy()->setTimezone('Africa/Luanda')->format('Y-m-d\TH:i:s'); }

    private static function status(Invoice $d, string $prefix): array
    {
        // Um documento fiscal rectificado por nota de crédito continua "N"; os restantes cancelados ficam "A".
        $cancel = !Fiscal::TYPES[$d->docType]['fisc'] && $d->cancelledAt;
        return ["{$prefix}Status" => $cancel ? 'A' : 'N', "{$prefix}StatusDate" => $cancel ? self::luanda($d->cancelledAt) : $d->systemEntryDate,
            'SourceID' => self::cut($d->createdBy, 30), 'SourceBilling' => 'P'];
    }

    private static function head(Invoice $d): array
    {
        return ['Hash' => $d->signature ?: '0', 'HashControl' => (string) ($d->signKeyVersion ?: 0), 'Period' => $d->issueDate->month];
    }

    public static function export(Company $co, string $from, string $to): string
    {
        $nif = preg_replace('/\s+/', '', (string) $co->nif);
        if (strlen($nif) < 10) abort(422, 'Preencha o NIF da empresa (10 dígitos) antes de exportar o SAF-T.');

        $docs = Invoice::with(['lines' => fn ($q) => $q->orderBy('pos')])->where('companyId', $co->id)->where('kind', 'RECEBER')->where('draft', false)
            ->whereNotNull('systemEntryDate')->whereDate('issueDate', '>=', $from)->whereDate('issueDate', '<=', $to)->orderBy('docType')->orderBy('eseq')->get();
        $origins = Invoice::whereIn('id', $docs->pluck('originId')->filter())->whereNotNull('systemEntryDate')->get()->keyBy('id');
        $docs->each(fn ($d) => $d->setRelation('origin', $origins->get($d->originId)));
        $receipts = Receipt::with('invoice')->whereDate('paymentDate', '>=', $from)->whereDate('paymentDate', '<=', $to)
            ->whereHas('invoice', fn ($q) => $q->where('companyId', $co->id)->where('kind', 'RECEBER')->where('docType', '!=', 'FR')->whereNotNull('systemEntryDate'))->orderBy('id')->get();

        $s = new self;
        $s->doc = new DOMDocument('1.0', 'UTF-8');
        $s->doc->formatOutput = true;
        $root = $s->doc->appendChild($s->doc->createElementNS(self::NS, 'AuditFile'));

        $s->add($root, 'Header', ['AuditFileVersion' => '1.01_01', 'CompanyID' => $nif, 'TaxRegistrationNumber' => $nif, 'TaxAccountingBasis' => 'F',
            'CompanyName' => self::cut($co->name, 200),
            'CompanyAddress' => ['AddressDetail' => self::cut($co->address, 250), 'City' => self::cut($co->city, 50), 'Country' => 'AO'],
            'FiscalYear' => (int) substr($from, 0, 4), 'StartDate' => $from, 'EndDate' => $to, 'CurrencyCode' => 'AOA', 'DateCreated' => now('Africa/Luanda')->toDateString(),
            'TaxEntity' => 'Global', 'ProductCompanyTaxID' => self::cut(config('agt.producer_nif'), 20, '0'),
            'SoftwareValidationNumber' => config('agt.certificate_number') ?: '0', 'ProductID' => config('agt.product_id'), 'ProductVersion' => config('agt.product_version')]);

        // ---- tabelas mestras: só o que aparece nos documentos do período
        $customers = $docs->concat($receipts->pluck('invoice'))->unique('contactId')->map(fn ($d) => ['CustomerID' => (string) ($d->contactId ?: 0), 'AccountID' => 'Desconhecido',
            'CustomerTaxID' => self::cut($d->clientNif, 30, '999999999'), 'CompanyName' => self::cut($d->counterparty, 200),
            'BillingAddress' => ['AddressDetail' => self::cut($d->clientAddress, 250), 'City' => 'Desconhecido', 'Country' => 'AO'], 'SelfBillingIndicator' => 0])->values()->all();
        $products = []; $rates = [];
        $goods = \App\Models\Item::whereIn('id', $docs->flatMap->lines->pluck('itemId')->filter())->where('kind', 'Produto')->pluck('id')->flip();
        foreach ($docs as $d) foreach ($d->lines as $l) {
            $code = self::productCode($l);
            $products[$code] ??= ['ProductType' => $goods->has($l->itemId) ? 'P' : 'S', 'ProductCode' => $code, 'ProductDescription' => self::cut($l->description, 200), 'ProductNumberCode' => $code];
            $rate = (float) $l->ivaRate;
            $rates[self::n($rate)] = ['TaxType' => 'IVA', 'TaxCountryRegion' => 'AO', 'TaxCode' => self::taxCode($rate), 'Description' => 'IVA ' . self::n($rate) . '%', 'TaxPercentage' => self::n($rate)];
        }
        $master = $root->appendChild($s->doc->createElementNS(self::NS, 'MasterFiles'));
        $s->add($master, 'Customer', $customers);
        $s->add($master, 'Product', array_values($products));
        if ($rates) $s->add($master, 'TaxTable', ['TaxTableEntry' => array_values($rates)]);

        $source = $root->appendChild($s->doc->createElementNS(self::NS, 'SourceDocuments'));

        // ---- 4.1 documentos comerciais
        $sales = $docs->filter(fn ($d) => isset(self::INVOICE_TYPES[$d->docType]));
        if ($sales->count()) $s->add($source, 'SalesInvoices', ['NumberOfEntries' => $sales->count(),
            'TotalDebit' => self::n($sales->where('docType', 'NC')->sum('subtotal')), 'TotalCredit' => self::n($sales->where('docType', '!=', 'NC')->sum('subtotal')),
            'Invoice' => $sales->map(fn ($d) => ['InvoiceNo' => $d->docNumber, 'DocumentStatus' => self::status($d, 'Invoice')] + self::head($d) + [
                'InvoiceDate' => $d->issueDate->toDateString(), 'InvoiceType' => self::INVOICE_TYPES[$d->docType],
                'SpecialRegimes' => ['SelfBillingIndicator' => $d->docType === 'AF' ? 1 : 0, 'CashVATSchemeIndicator' => 0, 'ThirdPartiesBillingIndicator' => 0],
                'SourceID' => self::cut($d->createdBy, 30), 'SystemEntryDate' => $d->systemEntryDate, 'CustomerID' => (string) ($d->contactId ?: 0),
                'Line' => self::lines($d, $d->docType === 'NC' ? 'DebitAmount' : 'CreditAmount'), 'DocumentTotals' => self::totals($d),
                'WithholdingTax' => $d->retAmount > 0 ? ['WithholdingTaxType' => 'II', 'WithholdingTaxAmount' => self::n($d->retAmount)] : null])->values()->all()]);

        // ---- 4.2 documentos de movimentação de mercadorias
        $moves = $docs->where('docType', 'GT');
        $address = fn ($p) => ['Address' => ['AddressDetail' => self::cut($p['addr'] ?? null, 250), 'City' => self::cut($p['city'] ?? null, 50), 'Country' => 'AO']];
        if ($moves->count()) $s->add($source, 'MovementOfGoods', [
            'NumberOfMovementLines' => $moves->sum(fn ($d) => $d->lines->count()),
            'TotalQuantityIssued' => $moves->reject(fn ($d) => $d->cancelledAt)->sum(fn ($d) => $d->lines->sum(fn ($l) => (float) $l->qty)) + 0,
            'StockMovement' => $moves->map(fn ($d) => ['DocumentNumber' => $d->docNumber, 'DocumentStatus' => self::status($d, 'Movement')] + self::head($d) + [
                'MovementDate' => $d->issueDate->toDateString(), 'MovementType' => 'GT', 'SystemEntryDate' => $d->systemEntryDate, 'CustomerID' => (string) ($d->contactId ?: 0),
                'SourceID' => self::cut($d->createdBy, 30), 'ShipTo' => $address($d->transport['to'] ?? []), 'ShipFrom' => $address($d->transport['from'] ?? []),
                'MovementStartTime' => substr((string) ($d->transport['loadDate'] ?? $d->systemEntryDate), 0, 10) . 'T00:00:00',
                'Line' => self::lines($d, 'CreditAmount', true), 'DocumentTotals' => self::totals($d)])->values()->all()]);

        // ---- 4.3 documentos de conferência
        $work = $docs->filter(fn ($d) => isset(self::WORK_TYPES[$d->docType]));
        if ($work->count()) $s->add($source, 'WorkingDocuments', ['NumberOfEntries' => $work->count(), 'TotalDebit' => '0.00',
            'TotalCredit' => self::n($work->reject(fn ($d) => $d->cancelledAt)->sum('subtotal')),
            'WorkDocument' => $work->map(fn ($d) => ['DocumentNumber' => $d->docNumber, 'DocumentStatus' => self::status($d, 'Work')] + self::head($d) + [
                'WorkDate' => $d->issueDate->toDateString(), 'WorkType' => self::WORK_TYPES[$d->docType], 'SourceID' => self::cut($d->createdBy, 30),
                'SystemEntryDate' => $d->systemEntryDate, 'CustomerID' => (string) ($d->contactId ?: 0),
                'Line' => self::lines($d, 'CreditAmount'), 'DocumentTotals' => self::totals($d)])->values()->all()]);

        // ---- 4.4 recibos
        if ($receipts->count()) $s->add($source, 'Payments', ['NumberOfEntries' => $receipts->count(), 'TotalDebit' => '0.00', 'TotalCredit' => self::n($receipts->sum('amount')),
            'Payment' => $receipts->map(function ($r) {
                $at = self::luanda($r->createdAt); $by = self::cut($r->invoice->createdBy, 30);
                return ['PaymentRefNo' => $r->docNumber, 'Period' => $r->paymentDate->month, 'TransactionDate' => $r->paymentDate->toDateString(), 'PaymentType' => 'RC',
                    'DocumentStatus' => ['PaymentStatus' => 'N', 'PaymentStatusDate' => $at, 'SourceID' => $by, 'SourcePayment' => 'P'],
                    'PaymentMethod' => ['PaymentMechanism' => self::MECHANISM[$r->paymentMethod] ?? 'OU', 'PaymentAmount' => self::n($r->amount), 'PaymentDate' => $r->paymentDate->toDateString()],
                    'SourceID' => $by, 'SystemEntryDate' => $at, 'CustomerID' => (string) ($r->invoice->contactId ?: 0),
                    'Line' => ['LineNumber' => 1, 'SourceDocumentID' => ['OriginatingON' => $r->invoice->docNumber, 'InvoiceDate' => $r->invoice->issueDate->toDateString()], 'CreditAmount' => self::n($r->amount)],
                    'DocumentTotals' => ['TaxPayable' => '0.00', 'NetTotal' => self::n($r->amount), 'GrossTotal' => self::n($r->amount)]];
            })->values()->all()]);

        if (!$source->hasChildNodes()) $root->removeChild($source);
        return $s->doc->saveXML();
    }

    /** Valida contra o XSD; devolve a lista de erros (vazia = válido). */
    public static function validate(string $xml): array
    {
        $prev = libxml_use_internal_errors(true);
        $d = new DOMDocument; $d->loadXML($xml);
        $ok = $d->schemaValidate(resource_path('saft/SAFTAO1.01_01.xsd'));
        $errors = $ok ? [] : array_map(fn ($e) => "linha {$e->line}: " . trim($e->message), libxml_get_errors());
        libxml_clear_errors(); libxml_use_internal_errors($prev);
        return $errors;
    }
}
