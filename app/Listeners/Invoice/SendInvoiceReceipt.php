<?php

namespace App\Listeners\Invoice;

use App\Events\Invoice\InvoiceWasPaid;
use App\Libraries\MultiDB;
use App\Models\Invoice;
use App\Services\Recibo\ReciboService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

class SendInvoiceReceipt implements ShouldQueue
{
    public $delay = 5;

    public function handle(InvoiceWasPaid $event): void
    {
        MultiDB::setDb($event->company->db);

        if ($event->company->is_disabled) {
            return;
        }

        $invoice = $event->invoice->fresh(['client', 'company', 'payments']);
        if (!$invoice) {
            return;
        }

        if ((int) $invoice->status_id !== Invoice::STATUS_PAID && (float) $invoice->balance > 0) {
            return;
        }

        $reciboService = new ReciboService();

        // If Asaas Nota Fiscal emission is enabled for this invoice, wait for NF authorization
        // so that NF and Receipt are sent together.
        if ($reciboService->shouldWaitForNotaFiscal($invoice)) {
            Log::info("SendInvoiceReceipt: waiting for Nota Fiscal authorization on invoice {$invoice->number}");
            return;
        }

        $payment = $event->payment ?? $invoice->payments()->where('is_deleted', false)->latest('id')->first();
        $reciboService->sendReciboToClient($invoice, $payment);
    }
}
