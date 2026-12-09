<?php

namespace App\Services;

use App\Models\{Company, Contact, Invoice, Item, JournalEntry, Movement, Receipt, Setting};
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Núcleo de facturação (porta de billing.js + documents.js): emissão, hash, recebimentos, anulação por NC. */
class Billing
{
    public const METHODS = ['transferencia', 'dinheiro', 'multicaixa', 'cheque'];
    private const LATE_KEYS = ['lateFeePct', 'lateInterestMonthly', 'lateGraceDays'];

    public static function bankCode(?string $m): string { return $m === 'dinheiro' ? Accounting::ACC['CAIXA'] : Accounting::ACC['BANCOS']; }

    // ---------- encargos por atraso (configuração) ----------
    public static function lateConfig(): array
    {
        $s = Setting::whereIn('key', self::LATE_KEYS)->pluck('value', 'key');
        $n = fn ($v, $d) => is_numeric($v) && $v >= 0 ? (float) $v : $d;
        return ['feePct' => $n($s['lateFeePct'] ?? null, 0), 'monthlyPct' => $n($s['lateInterestMonthly'] ?? null, 0), 'graceDays' => (int) round($n($s['lateGraceDays'] ?? null, 0))];
    }

    public static function saveLateConfig(array $d): array
    {
        foreach (['feePct' => 'lateFeePct', 'monthlyPct' => 'lateInterestMonthly', 'graceDays' => 'lateGraceDays'] as $k => $key) {
            if (isset($d[$k])) Rules::setSetting($key, $d[$k]);
        }
        return self::lateConfig();
    }

    public static function lateOf($open, $dueDate, array $cfg): array { return Fiscal::lateCharges(['open' => $open, 'dueDate' => $dueDate] + $cfg); }

    // ---------- totais de facturas simples ----------
    public static function computeTotals(array $d): array
    {
        if (isset($d['subtotal'])) {
            $rate = $d['ivaRate'] ?? Accounting::taxSettings()['ivaRate'];
            $sub = Accounting::r2($d['subtotal']); $iva = Accounting::r2($sub * $rate / 100);
            return ['subtotal' => $sub, 'ivaRate' => $rate, 'ivaAmount' => $iva, 'amount' => Accounting::r2($sub + $iva)];
        }
        return ['subtotal' => Accounting::r2($d['amount']), 'ivaRate' => 0, 'ivaAmount' => 0, 'amount' => Accounting::r2($d['amount'])];
    }

    /** Factura simples (Finanças) + lançamento contabilístico, numa transacção. */
    public static function createInvoice(array $in, $user): Invoice
    {
        if (($in['kind'] ?? 'RECEBER') === 'RECEBER') return self::createSale($in, $user);
        $t = self::computeTotals($in);
        $issue = isset($in['issueDate']) ? Carbon::parse($in['issueDate']) : Rules::today();
        return DB::transaction(function () use ($in, $t, $issue, $user) {
            $receber = ($in['kind'] ?? 'RECEBER') === 'RECEBER';
            $docNumber = $in['docNumber'] ?? Accounting::nextDocNumber($receber ? 'FT' : 'FC', $issue);
            $inv = Invoice::create(['kind' => $receber ? 'RECEBER' : 'PAGAR', 'docType' => $receber ? 'FT' : 'FC', 'counterparty' => $in['counterparty'],
                'docNumber' => $docNumber, 'companyId' => $in['companyId'], 'dueDate' => $in['dueDate'], 'issueDate' => $issue,
                'clientNif' => $in['clientNif'] ?? null, 'description' => $in['description'] ?? null] + $t);
            $A = Accounting::ACC;
            $lines = $receber
                ? [['code' => $A['CLIENTES'], 'debit' => $t['amount']], ['code' => $A['RECEITA'], 'credit' => $t['subtotal']], ['code' => $A['IVA_LIQUIDADO'], 'credit' => $t['ivaAmount']]]
                : [['code' => $A['DESPESA'], 'debit' => $t['subtotal']], ['code' => $A['IVA_DEDUTIVEL'], 'debit' => $t['ivaAmount']], ['code' => $A['FORNECEDORES'], 'credit' => $t['amount']]];
            Accounting::postEntry(['companyId' => $inv->companyId, 'date' => $issue, 'lines' => $lines, 'source' => 'billing', 'sourceType' => 'invoice',
                'sourceId' => $inv->id, 'user' => $user->name,
                'description' => ($receber ? 'Factura' : 'Factura de fornecedor') . " $docNumber — {$inv->counterparty}"]);
            return $inv;
        });
    }

    /** Venda registada em Finanças: é uma factura como as outras (numeração do sistema, assinatura, SAF-T). */
    private static function createSale(array $in, $user): Invoice
    {
        $t = self::computeTotals($in);
        $contact = Contact::where('companyId', $in['companyId'])->where('name', $in['counterparty'])->first()
            ?? Contact::create(['companyId' => $in['companyId'], 'name' => $in['counterparty'], 'nif' => $in['clientNif'] ?? null]);
        $issue = isset($in['issueDate']) ? Carbon::parse($in['issueDate'])->startOfDay() : Rules::today();
        return DB::transaction(function () use ($in, $t, $issue, $contact, $user) {
            $text = $in['description'] ?? 'Serviços';
            $inv = Invoice::create(['kind' => 'RECEBER', 'docType' => 'FT', 'serie' => (string) $issue->year, 'draft' => true, 'docNumber' => 'Rascunho',
                'companyId' => $in['companyId'], 'contactId' => $contact->id, 'counterparty' => mb_substr($contact->name, 0, 120), 'clientNif' => $contact->nif ?: ($in['clientNif'] ?? null),
                'issueDate' => $issue, 'dueDate' => $in['dueDate'], 'description' => $text, 'createdBy' => $user->name,
                'subtotal' => $t['subtotal'], 'ivaRate' => $t['ivaRate'], 'ivaAmount' => $t['ivaAmount'], 'grossTotal' => $t['amount'], 'amount' => $t['amount']]);
            $inv->lines()->create(['pos' => 0, 'description' => mb_substr($text, 0, 500), 'qty' => 1, 'price' => $t['subtotal'], 'discPct' => 0,
                'ivaRate' => $t['ivaRate'], 'net' => $t['subtotal'], 'tax' => $t['ivaAmount']]);
            return self::emitTx($inv->id, $user);
        });
    }

    /** Recibo + lançamento + movimento de caixa. Usado por /receipts e pela factura-recibo. Corre dentro de transacção. */
    public static function registerPayment(Invoice $inv, array $o): Invoice
    {
        $recv = $inv->kind === 'RECEBER';
        $late = Accounting::r2($o['lateAmount'] ?? 0);
        $amount = $o['amount']; $date = Carbon::parse($o['date'])->startOfDay();
        $receipt = Receipt::create(['docNumber' => Accounting::nextDocNumber($recv ? 'RC' : 'PG', $date), 'invoiceId' => $inv->id, 'amount' => $amount,
            'lateAmount' => $late, 'paymentDate' => $date, 'paymentMethod' => $o['method']]);
        $bank = self::bankCode($o['method']); $A = Accounting::ACC;
        Accounting::postEntry(['companyId' => $inv->companyId, 'date' => $date, 'source' => 'billing', 'sourceType' => 'receipt', 'sourceId' => $receipt->id, 'user' => $o['user']->name,
            'description' => ($recv ? 'Recebimento' : 'Pagamento') . " {$receipt->docNumber} — factura {$inv->docNumber}",
            'lines' => $recv ? [['code' => $bank, 'debit' => Accounting::r2($amount + $late)], ['code' => $A['CLIENTES'], 'credit' => $amount], ['code' => $A['JUROS'], 'credit' => $late]]
                : [['code' => $A['FORNECEDORES'], 'debit' => $amount], ['code' => $bank, 'credit' => $amount]]]);
        Movement::create(['date' => $date, 'description' => ($recv ? 'Recebimento' : 'Pagamento') . " — {$inv->counterparty}", 'companyId' => $inv->companyId,
            'category' => $recv ? 'Recebimentos' : 'Fornecedores', 'amount' => $recv ? Accounting::r2($amount + $late) : -$amount]);
        $paid = Accounting::r2($inv->paidAmount + $amount);
        $inv->update(['paidAmount' => $paid, 'paidAt' => $paid >= $inv->amount ? $date : null]);
        return $inv->fresh();
    }

    /** Regista pagamento/recebimento (total ou parcial). */
    public static function payInvoice(int $id, array $in, $user): Invoice
    {
        $out = DB::transaction(function () use ($id, $in, $user) {
            $inv = Invoice::where('draft', false)->whereNull('cancelledAt')->find($id);
            if (!$inv) abort(404, 'Factura não encontrada.');
            if (in_array($inv->docType, ['NC', 'PF', 'GT', 'EN'])) abort(409, 'Este tipo de documento não tem pagamentos.');
            if ($inv->paidAt) abort(409, 'Factura já liquidada.');
            $open = Accounting::r2($inv->amount - $inv->paidAmount);
            $amount = Accounting::r2($in['amount'] ?? $open);
            if ($amount <= 0 || $amount > $open) abort(422, "Valor inválido: em aberto $open.");
            $when = isset($in['paymentDate']) ? Carbon::parse($in['paymentDate']) : Rules::today();
            $late = (!empty($in['chargeLate']) && $inv->kind === 'RECEBER')
                ? Fiscal::lateCharges(['open' => $amount, 'dueDate' => $inv->dueDate, 'today' => $when] + self::lateConfig())['total'] : 0;
            return self::registerPayment($inv, ['amount' => $amount, 'date' => $when, 'method' => $in['paymentMethod'] ?? 'transferencia', 'user' => $user, 'lateAmount' => $late]);
        });
        if ($out->kind === 'RECEBER') Notify::later($out->id, $out->paidAt ? 'PAGA' : 'PARCIAL');
        return $out;
    }

    // ---------- documentos (rascunho → emitido) ----------
    private static function resolveContact(array $d): ?Contact
    {
        if (!empty($d['contactId'])) return Contact::find($d['contactId']) ?? abort(404, 'Cliente não encontrado.');
        $n = $d['newClient'] ?? null;
        if ($n && !empty($n['name'])) return Contact::create(['companyId' => $d['companyId']] + array_intersect_key($n, array_flip(['name', 'nif', 'email', 'phone', 'whatsapp', 'address'])));
        return null;
    }

    public static function validateForEmit(array $d, ?Contact $contact, array $lines): void
    {
        if (!$contact) abort(400, 'Escolha ou crie um cliente.');
        if (!$lines) abort(400, 'Adicione pelo menos uma linha com descrição.');
        foreach ($lines as $l) if (!(($l['qty'] ?? 0) > 0) || !(($l['price'] ?? 0) > 0)) abort(400, 'Quantidade e preço têm de ser superiores a zero.');
        if ($d['docType'] === 'GT') {
            if (empty($d['transport']['loadDate'])) abort(400, 'Indique a data de carga.');
            if (empty($d['transport']['from']['addr']) || empty($d['transport']['to']['addr'])) abort(400, 'Indique o endereço do local de carga e do local de entrega.');
        }
        if ($d['docType'] === 'EN' && empty($d['delivery']['date'])) abort(400, 'Indique a data de entrega.');
    }

    /** Cria/actualiza um rascunho e, se pedido, emite — numa transacção. */
    public static function saveDocument(array $in, $user, ?int $id = null): Invoice
    {
        $inv = DB::transaction(function () use ($in, $user, $id) {
            $existing = null;
            if ($id) {
                $existing = Invoice::find($id) ?? abort(404, 'Documento não encontrado.');
                if (!$existing->draft) abort(409, 'Documento emitido: é imutável. Corrija com nota de crédito ou cancelamento.');
            }
            $contact = self::resolveContact($in);
            $company = Company::findOrFail($in['companyId']);
            $regime = $company->ivaRegime ?: 'geral';
            $lines = array_values(array_filter($in['lines'], fn ($l) => trim($l['description'] ?? '') !== '' || ($l['price'] ?? 0) > 0 || trim($l['code'] ?? '') !== ''));
            if (!empty($in['emit'])) self::validateForEmit($in, $contact, $lines);
            foreach ($lines as $l) if (trim($l['description'] ?? '') === '') abort(400, 'Todas as linhas precisam de descrição.');

            foreach ($lines as &$l) {
                if (!empty($l['newItem']) && !empty($l['code']) && empty($l['itemId'])) {
                    $dup = Item::where('companyId', $in['companyId'])->where('ref', $l['code'])->first();
                    $l['itemId'] = $dup?->id ?? Item::create(['companyId' => $in['companyId'], 'ref' => $l['code'], 'description' => $l['description'],
                        'kind' => 'Produto', 'price' => $l['price'], 'ivaRate' => $l['ivaRate'] ?? 14])->id;
                }
            }
            unset($l);
            $c = Fiscal::calc(['lines' => $lines, 'gdiscPct' => $in['gdiscPct'] ?? 0, 'retPct' => $in['retPct'] ?? 0, 'cativoPct' => $contact?->cativoPct ?? 0, 'regime' => $regime, 'type' => $in['docType']]);
            $terms = $in['terms'] ?? ($in['docType'] === 'PF' ? 'Pronto pagamento' : '45 dias');
            $issue = Carbon::parse($in['issueDate'])->startOfDay();
            $maxRate = max(0, ...array_column($c['rows'], 'ivaRate') ?: [0]);
            $data = ['kind' => 'RECEBER', 'docType' => $in['docType'], 'serie' => $in['serie'] ?? (string) $issue->year, 'draft' => true, 'companyId' => $in['companyId'],
                'contactId' => $contact?->id, 'counterparty' => $contact ? mb_substr($contact->name, 0, 120) : '—', 'clientNif' => $contact?->nif,
                'issueDate' => $issue, 'dueDate' => Fiscal::calcDue($in['docType'], $issue, $terms), 'terms' => $terms, 'vref' => $in['vref'] ?? null,
                'place' => $in['place'] ?? null, 'taxPointDate' => $in['taxPointDate'] ?? null, 'notes' => $in['notes'] ?? null, 'gdiscPct' => $in['gdiscPct'] ?? 0, 'retPct' => $in['retPct'] ?? 0,
                'retAmount' => $c['ret'], 'cativoPct' => $c['cativoPct'], 'cativoAmount' => $c['cativo'], 'subtotal' => $c['net'], 'ivaRate' => $maxRate,
                'ivaAmount' => $c['tax'], 'grossTotal' => $c['total'], 'amount' => $c['recv'],
                'transport' => $in['docType'] === 'GT' ? ($in['transport'] ?? []) : null, 'delivery' => $in['docType'] === 'EN' ? ($in['delivery'] ?? []) : null,
                'originId' => $in['originId'] ?? $existing?->originId, 'createdBy' => $existing?->createdBy ?: $user->name, 'description' => $lines[0]['description'] ?? null];
            $lineRows = array_map(fn ($r, $i) => ['pos' => $i, 'code' => $r['code'] ?? null, 'description' => $r['description'], 'qty' => $r['qty'], 'price' => $r['price'],
                'discPct' => $r['discPct'] ?? 0, 'ivaRate' => $r['ivaRate'], 'net' => $r['net'], 'tax' => $r['tax'], 'itemId' => $r['itemId'] ?? null,
                'exemptionCode' => $r['exemptionCode'] ?? null, 'exemptionReason' => $r['exemptionReason'] ?? null], $c['rows'], array_keys($c['rows']));
            if ($existing) { $existing->lines()->delete(); $existing->update($data); $inv = $existing; }
            else $inv = Invoice::create($data + ['docNumber' => 'Rascunho']);
            foreach ($lineRows as $lr) $inv->lines()->create($lr);
            return !empty($in['emit']) ? self::emitTx($inv->id, $user) : $inv->fresh();
        });
        if (!$inv->draft && $inv->kind === 'RECEBER' && (Fiscal::TYPES[$inv->docType]['fisc'] ?? false) && $inv->docType !== 'NC') Notify::later($inv->id, 'EMITIDA');
        return $inv;
    }

    private static function postSale(Invoice $inv, $user): void
    {
        $A = Accounting::ACC;
        Accounting::postEntry(['companyId' => $inv->companyId, 'date' => $inv->issueDate, 'source' => 'billing', 'sourceType' => 'invoice', 'sourceId' => $inv->id, 'user' => $user->name,
            'description' => Fiscal::TYPES[$inv->docType]['n'] . " {$inv->docNumber} — {$inv->counterparty}",
            'lines' => [['code' => $A['CLIENTES'], 'debit' => $inv->amount], ['code' => $A['RETENCOES'], 'debit' => $inv->retAmount], ['code' => $A['IVA_DEDUTIVEL'], 'debit' => $inv->cativoAmount],
                ['code' => $inv->docType === 'FA' ? $A['ADIANTAMENTOS'] : $A['RECEITA'], 'credit' => Accounting::r2($inv->subtotal)], ['code' => $A['IVA_LIQUIDADO'], 'credit' => Accounting::r2($inv->ivaAmount)]]]);
    }

    /** Datas por ordem dentro de cada série, e nunca no futuro. */
    private static function assertChronology(Invoice $inv): void
    {
        if ($inv->issueDate->toDateString() > now('Africa/Luanda')->toDateString()) abort(422, 'A data do documento não pode ser futura.');
        $last = Invoice::where('companyId', $inv->companyId)->where('docType', $inv->docType)->where('serie', $inv->serie)->where('draft', false)->max('issueDate');
        if ($last && $inv->issueDate->toDateString() < substr((string) $last, 0, 10)) {
            abort(422, 'A data é anterior à do último documento desta série (' . Carbon::parse($last)->format('d/m/Y') . ').');
        }
    }

    /** Linhas sem IVA levam o motivo: o da linha ou, na falta, o definido na empresa. */
    private static function applyExemptions(Invoice $inv): void
    {
        $co = $inv->company;
        foreach ($inv->lines as $l) {
            if ((float) $l->ivaRate !== 0.0) continue;
            $code = $l->exemptionCode ?: $co->exemptionCode; $reason = $l->exemptionReason ?: $co->exemptionReason;
            if ($code && $reason) $l->update(['exemptionCode' => $code, 'exemptionReason' => $reason]);
            elseif (Signing::certified()) abort(422, 'Há linhas sem IVA: defina o código e o motivo de isenção nos dados fiscais da empresa.');
        }
    }

    /** Emite um rascunho: número por série, hash encadeado e (se fiscal) lançamento. Corre dentro de transacção. */
    public static function emitTx(int $id, $user): Invoice
    {
        $inv = Invoice::find($id);
        if (!$inv || !$inv->draft) abort(404, 'Rascunho não encontrado.');
        $T = Fiscal::TYPES[$inv->docType];
        self::assertChronology($inv);
        self::applyExemptions($inv);
        $docNumber = Accounting::nextDocNumber($inv->docType, $inv->issueDate, $inv->serie);
        $eseq = Accounting::bump('ESEQ');
        // todos os documentos emitidos (facturas, guias, pró-formas, encomendas) são assinados e encadeados por tipo e série
        $prev = Invoice::where('companyId', $inv->companyId)->where('docType', $inv->docType)->where('serie', $inv->serie)
            ->whereNotNull('systemEntryDate')->orderByDesc('eseq')->lockForUpdate()->first();
        $inv->systemEntryDate = now('Africa/Luanda')->format('Y-m-d\TH:i:s');
        $msg = Signing::message($inv, $docNumber, $prev ? ($prev->signature ?: $prev->hash) : '');
        $sig = Signing::sign($msg);
        $address = $inv->contact?->address;
        $inv->fill(['docNumber' => $docNumber, 'draft' => false, 'eseq' => $eseq, 'hash' => hash('sha256', $msg), 'signature' => $sig, 'prevHash' => $prev ? $prev->hash : '0',
            'signKeyVersion' => $sig ? (string) config('agt.key_version') : null, 'clientAddress' => $address])->save();
        $out = $inv->fresh();
        if ($T['fisc'] && $out->docType !== 'NC') self::postSale($out, $user);
        if ($T['autopaid'] ?? false) self::registerPayment($out, ['amount' => $out->amount, 'date' => $out->issueDate, 'method' => 'dinheiro', 'user' => $user]);
        if ($out->originId && $out->docType !== 'NC') Invoice::where('id', $out->originId)->update(['convertedTo' => $docNumber]);
        return $out->fresh();
    }

    /**
     * Nota de crédito parcial: credita quantidades de linhas da factura, nunca mais do que foi facturado nem do que está em aberto.
     * O valor creditado abate à dívida (paidAmount/creditedAmount), sem gerar recibo.
     */
    public static function creditPartial(int $id, array $items, string $reason, $user): Invoice
    {
        return DB::transaction(function () use ($id, $items, $reason, $user) {
            $inv = Invoice::with(['lines', 'company'])->lockForUpdate()->find($id);
            if (!$inv || $inv->draft || $inv->cancelledAt) abort(404, 'Documento não encontrado, em rascunho ou já anulado.');
            if (!(Fiscal::TYPES[$inv->docType]['pay'] ?? false) || $inv->kind !== 'RECEBER') abort(409, 'Só se creditam facturas e notas de débito.');

            $ncIds = Invoice::where('originId', $inv->id)->where('docType', 'NC')->where('draft', false)->pluck('id');
            $done = \App\Models\InvoiceLine::whereIn('invoiceId', $ncIds)->get()->groupBy('originLineId')->map(fn ($g) => $g->sum(fn ($l) => (float) $l->qty));
            $lines = [];
            foreach (collect($items)->groupBy('lineId') as $lineId => $g) {
                $l = $inv->lines->firstWhere('id', (int) $lineId) ?? abort(422, 'Linha que não pertence a este documento.');
                $qty = (float) $g->sum('qty');
                $left = round((float) $l->qty - ($done[$l->id] ?? 0), 4);
                if ($qty <= 0 || $qty > $left + 1e-9) abort(422, "Quantidade inválida em «{$l->description}»: por creditar $left.");
                $lines[] = ['originLineId' => $l->id, 'code' => $l->code, 'description' => $l->description, 'qty' => $qty, 'price' => (float) $l->price,
                    'discPct' => (float) $l->discPct, 'ivaRate' => (float) $l->ivaRate, 'itemId' => $l->itemId, 'exemptionCode' => $l->exemptionCode, 'exemptionReason' => $l->exemptionReason];
            }
            if (!$lines) abort(422, 'Indique pelo menos uma linha a creditar.');
            $c = Fiscal::calc(['lines' => $lines, 'gdiscPct' => $inv->gdiscPct, 'retPct' => $inv->retPct, 'cativoPct' => $inv->cativoPct,
                'regime' => $inv->company->ivaRegime ?: 'geral', 'type' => 'NC']);
            $open = Accounting::r2($inv->amount - $inv->paidAmount);
            if ($c['recv'] > $open + 0.01) abort(422, "O valor a creditar ({$c['recv']}) excede o que está em aberto ($open).");

            $today = Rules::today();
            $nc = Invoice::create(['kind' => 'RECEBER', 'docType' => 'NC', 'serie' => (string) $today->year, 'draft' => true, 'docNumber' => 'Rascunho', 'companyId' => $inv->companyId,
                'contactId' => $inv->contactId, 'counterparty' => $inv->counterparty, 'clientNif' => $inv->clientNif, 'issueDate' => $today, 'dueDate' => $today,
                'terms' => 'Pronto pagamento', 'notes' => $reason, 'refNumber' => $inv->docNumber, 'originId' => $inv->id, 'gdiscPct' => $inv->gdiscPct, 'retPct' => $inv->retPct,
                'retAmount' => $c['ret'], 'cativoPct' => $c['cativoPct'], 'cativoAmount' => $c['cativo'], 'subtotal' => $c['net'], 'ivaRate' => max(array_column($c['rows'], 'ivaRate')),
                'ivaAmount' => $c['tax'], 'grossTotal' => $c['total'], 'amount' => $c['recv'], 'createdBy' => $user->name, 'description' => $reason]);
            foreach ($c['rows'] as $i => $r) $nc->lines()->create(['pos' => $i] + array_intersect_key($r, array_flip(['originLineId', 'code', 'description', 'qty', 'price', 'discPct', 'ivaRate', 'net', 'tax', 'itemId', 'exemptionCode', 'exemptionReason'])));
            $nc = self::emitTx($nc->id, $user);

            $A = Accounting::ACC;
            Accounting::postEntry(['companyId' => $inv->companyId, 'date' => $today, 'source' => 'billing', 'sourceType' => 'invoice', 'sourceId' => $nc->id, 'user' => $user->name,
                'description' => "Nota de crédito {$nc->docNumber} — {$inv->docNumber}",
                'lines' => [['code' => $inv->docType === 'FA' ? $A['ADIANTAMENTOS'] : $A['RECEITA'], 'debit' => $c['net']], ['code' => $A['IVA_LIQUIDADO'], 'debit' => $c['tax']],
                    ['code' => $A['CLIENTES'], 'credit' => $c['recv']], ['code' => $A['RETENCOES'], 'credit' => $c['ret']], ['code' => $A['IVA_DEDUTIVEL'], 'credit' => $c['cativo']]]]);

            $paid = Accounting::r2(min($inv->amount, $inv->paidAmount + $c['recv']));
            $inv->update(['paidAmount' => $paid, 'creditedAmount' => Accounting::r2($inv->creditedAmount + $c['recv']), 'paidAt' => $paid >= $inv->amount ? $today : null]);
            return $nc;
        });
    }

    /** Anula: documento fiscal → emite nota de crédito (estorna o lançamento); outros → cancelamento simples. */
    public static function cancelDocument(int $id, $user): ?Invoice
    {
        return DB::transaction(function () use ($id, $user) {
            $inv = Invoice::with(['lines' => fn ($q) => $q->orderBy('pos')])->where('draft', false)->whereNull('cancelledAt')->find($id);
            if (!$inv) abort(404, 'Documento não encontrado, em rascunho ou já anulado.');
            if ($inv->docType === 'NC') abort(409, 'Uma nota de crédito não pode ser anulada.');
            if ($inv->paidAmount > 0) abort(409, 'Documento com pagamentos não pode ser anulado.');
            if ($inv->docType === 'FR') abort(409, 'Factura-recibo já paga: emita a devolução por outro meio.');
            $T = Fiscal::TYPES[$inv->docType] ?? ['fisc' => $inv->kind === 'RECEBER'];
            $created = null;
            if ($inv->kind === 'RECEBER' && $T['fisc']) {
                $lines = $inv->lines->count() ? $inv->lines : collect([(object) ['code' => null, 'description' => $inv->description ?: "Anulação de {$inv->docNumber}", 'qty' => 1,
                    'price' => $inv->subtotal ?? $inv->amount, 'discPct' => 0, 'ivaRate' => $inv->ivaRate, 'net' => $inv->subtotal ?? $inv->amount, 'tax' => $inv->ivaAmount, 'itemId' => null]]);
                $today = Rules::today();
                $draft = Invoice::create(['kind' => 'RECEBER', 'docType' => 'NC', 'serie' => (string) $today->year, 'draft' => true, 'docNumber' => 'Rascunho', 'companyId' => $inv->companyId,
                    'contactId' => $inv->contactId, 'counterparty' => $inv->counterparty, 'clientNif' => $inv->clientNif, 'issueDate' => $today, 'dueDate' => $today,
                    'terms' => 'Pronto pagamento', 'notes' => "Anula {$inv->docNumber}", 'refNumber' => $inv->docNumber, 'gdiscPct' => $inv->gdiscPct, 'retPct' => $inv->retPct,
                    'retAmount' => $inv->retAmount, 'cativoPct' => $inv->cativoPct, 'cativoAmount' => $inv->cativoAmount, 'subtotal' => $inv->subtotal, 'ivaRate' => $inv->ivaRate,
                    'ivaAmount' => $inv->ivaAmount, 'grossTotal' => $inv->grossTotal ?? $inv->amount, 'amount' => $inv->amount, 'createdBy' => $user->name, 'description' => "Anula {$inv->docNumber}"]);
                foreach ($lines as $i => $l) $draft->lines()->create(['pos' => $i, 'code' => $l->code, 'description' => $l->description, 'qty' => $l->qty, 'price' => $l->price,
                    'discPct' => $l->discPct, 'ivaRate' => $l->ivaRate, 'net' => $l->net, 'tax' => $l->tax, 'itemId' => $l->itemId,
                    'exemptionCode' => $l->exemptionCode ?? null, 'exemptionReason' => $l->exemptionReason ?? null]);
                $created = self::emitTx($draft->id, $user);
            }
            $e = JournalEntry::where('sourceType', 'invoice')->where('sourceId', $inv->id)->whereNull('reversedOfId')->where('reversed', false)->first();
            if ($e) Accounting::reverseEntry($e->id, $user->name);
            $inv->update(['cancelledAt' => now()]);
            return $created;
        });
    }
}
