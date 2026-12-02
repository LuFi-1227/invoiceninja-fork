<?php

namespace App\Mail\Client;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ReciboMail extends Mailable
{
    use Queueable, SerializesModels;

    public Invoice $invoice;
    public ?Payment $payment;
    public string $pdfBase64;
    public string $paymentMethod;

    public function __construct(Invoice $invoice, string $pdfBytes, ?Payment $payment = null, string $paymentMethod = '')
    {
        $this->invoice = $invoice;
        $this->pdfBase64 = base64_encode($pdfBytes);
        $this->payment = $payment;
        $this->paymentMethod = $paymentMethod;
    }

    public function build()
    {
        $company = $this->invoice->company;
        $settings = $company ? $company->settings : new \stdClass();
        $client = $this->invoice->client;
        $contact = $client ? $client->contacts()->first() : null;

        $paidAmount = $this->payment
            ? (float) $this->payment->amount
            : (float) ($this->invoice->paid_to_date > 0 ? $this->invoice->paid_to_date : $this->invoice->amount);

        $paymentDate = $this->payment && $this->payment->date
            ? \Illuminate\Support\Carbon::parse($this->payment->date)->format('d/m/Y')
            : now()->format('d/m/Y');

        $subject = "Recibo de Pagamento - Fatura #{$this->invoice->number}";

        $mail = $this->subject($subject)
            ->view('email.client.recibo', [
                'invoice' => $this->invoice,
                'payment' => $this->payment,
                'client' => $client,
                'contact' => $contact,
                'company' => $company,
                'settings' => $settings,
                'logo' => $company ? $company->present()->logo() : '',
                'greeting' => 'Olá, ' . ($client ? $client->present()->name() : 'Cliente') . '!',
                'value' => $paidAmount,
                'payment_date' => $paymentDate,
                'payment_method' => $this->paymentMethod,
                'signature' => $company ? ($company->owner() ? $company->owner()->signature : '') : '',
            ]);

        $pdfBytes = base64_decode($this->pdfBase64, true);
        if (!empty($pdfBytes)) {
            $filename = 'Recibo_Fatura_' . ($this->invoice->number ?: $this->invoice->id) . '.pdf';
            $mail->attachData($pdfBytes, $filename, [
                'mime' => 'application/pdf',
            ]);
        }

        return $mail;
    }
}
