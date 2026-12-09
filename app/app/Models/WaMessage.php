<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Mensagem de WhatsApp (entrada ou saída). O waId único evita processar duas vezes a mesma mensagem que a Meta reenvia. */
class WaMessage extends Model
{
    protected $table = 'wa_messages';
    protected $guarded = [];
}
