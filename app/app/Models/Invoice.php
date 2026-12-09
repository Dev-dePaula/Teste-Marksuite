<?php

namespace App\Models;

class Invoice extends TenantModel
{
    protected $table = 'invoices';
    /** Depois de emitido, nada com relevância fiscal muda nem se apaga (correcção só por nota de crédito). */
    private const LOCKED = ['docType', 'docNumber', 'serie', 'companyId', 'contactId', 'counterparty', 'clientNif', 'clientAddress', 'issueDate', 'systemEntryDate',
        'subtotal', 'ivaAmount', 'grossTotal', 'retAmount', 'cativoAmount', 'amount', 'hash', 'signature', 'signKeyVersion', 'eseq', 'draft'];

    protected static function booted(): void
    {
        static::updating(function (self $i) {
            if ($i->getOriginal('systemEntryDate') && $i->isDirty(self::LOCKED)) abort(409, 'Documento emitido: é imutável.');
        });
        static::deleting(function (self $i) {
            if (!$i->draft) abort(409, 'Um documento emitido não pode ser apagado.');
        });
    }

    protected function casts(): array
    {
        return ['amount' => 'float', 'subtotal' => 'float', 'ivaRate' => 'float', 'ivaAmount' => 'float', 'paidAmount' => 'float', 'gdiscPct' => 'float', 'retPct' => 'float', 'retAmount' => 'float', 'cativoPct' => 'float', 'cativoAmount' => 'float', 'grossTotal' => 'float', 'dueDate' => 'date', 'paidAt' => 'date', 'issueDate' => 'date', 'cancelledAt' => 'datetime', 'lastNotifiedAt' => 'datetime', 'draft' => 'boolean', 'archived' => 'boolean', 'transport' => 'array', 'delivery' => 'array'];
    }
    public function company() { return $this->belongsTo(Company::class, 'companyId'); }
    public function contact() { return $this->belongsTo(Contact::class, 'contactId'); }
    public function lines() { return $this->hasMany(InvoiceLine::class, 'invoiceId'); }
    public function receipts() { return $this->hasMany(Receipt::class, 'invoiceId'); }
    public function notifications() { return $this->hasMany(Notification::class, 'invoiceId'); }
}
