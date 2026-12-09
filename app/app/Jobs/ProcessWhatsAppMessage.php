<?php

namespace App\Jobs;

use App\Services\WhatsApp\Handler;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Trata uma mensagem recebida do WhatsApp fora do pedido do webhook (a Meta exige resposta rápida; a IA pode demorar). */
class ProcessWhatsAppMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 120;

    /** @param array $message mensagem no formato do webhook da Meta */
    public function __construct(public array $message) {}

    public function handle(): void
    {
        Handler::handle($this->message);
    }
}
