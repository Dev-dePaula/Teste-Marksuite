<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Conversa de WhatsApp com um cliente do agente de vendas (uma por número). */
class WaSession extends Model
{
    protected $table = 'wa_sessions';
    protected $guarded = [];
    protected $casts = ['handoff' => 'boolean', 'handoffAcked' => 'boolean', 'ad' => 'array', 'history' => 'array', 'lastInboundAt' => 'datetime'];
}
