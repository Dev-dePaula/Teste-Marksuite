<?php

namespace App\Models;

class Prospect extends TenantModel
{
    protected $table = 'prospects';
    protected $appends = ['whatsapp'];

    protected function casts(): array
    {
        return ['approved' => 'boolean', 'optOut' => 'boolean'];
    }

    public function run() { return $this->belongsTo(ProspectRun::class, 'runId'); }

    /** Número de telemóvel de Angola em dígitos (244 9XX XXX XXX) para o link wa.me; null se não for telemóvel (fixos não usam WhatsApp). */
    public static function whatsappNumber(?string $phone): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $phone);
        if (preg_match('/^(?:244)?(9\d{8})$/', $d, $m)) return '244' . $m[1];
        return null;
    }

    public function getWhatsappAttribute(): ?string
    {
        return self::whatsappNumber($this->phone);
    }
}
