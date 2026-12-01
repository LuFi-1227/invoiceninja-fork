<?php

namespace App\Services\Inter;

use App\Models\CompanyGateway;
use App\Models\Invoice;
use App\Models\PaymentHash;
use App\PaymentDrivers\Inter\InterApi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Resolves (or creates) a Banco Inter Cobrança v3 (Bolepix: Boleto + Pix)
 * for an Invoice so barcode + Pix QR Code can be rendered on PDFs.
 */
class InterBoletoService
{
    public const GATEWAY_KEY = InterApi::GATEWAY_KEY;

    private const CANCELLED_STATUSES = ['CANCELADO', 'EXPIRADO'];
    private const PAID_STATUSES = ['RECEBIDO', 'MARCADO_RECEBIDO', 'PAGO'];

    public function __construct(private Invoice $invoice) {}

    public static function forInvoice(Invoice $invoice): self
    {
        return new self($invoice);
    }

    public function gateway(): ?CompanyGateway
    {
        if (! $this->invoice->company) {
            return null;
        }

        return $this->invoice->company
            ->company_gateways()
            ->where('is_deleted', 0)
            ->whereNull('deleted_at')
            ->where('gateway_key', self::GATEWAY_KEY)
            ->orderByDesc('id')
            ->first();
    }

    public function isAvailable(): bool
    {
        $gateway = $this->gateway();
        if (! $gateway) {
            return false;
        }

        return InterApi::fromCompanyGateway($gateway)->isConfigured();
    }

    public function payableAmount(): float
    {
        if ($this->invoice->exists && (int) $this->invoice->status_id !== Invoice::STATUS_PAID) {
            $this->invoice->refresh();
        }

        if (in_array((int) $this->invoice->status_id, [Invoice::STATUS_PAID, Invoice::STATUS_CANCELLED], true)) {
            return 0.0;
        }

        $balance = (float) $this->invoice->balance;
        if ($balance > 0) {
            return round($balance, 2);
        }

        if ((int) $this->invoice->status_id === Invoice::STATUS_DRAFT) {
            $unpaid = (float) $this->invoice->amount - (float) $this->invoice->paid_to_date;
            if ($unpaid > 0) {
                return round($unpaid, 2);
            }
        }

        return 0.0;
    }

    /**
     * Resolve or create a Banco Inter Cobrança v3 for this invoice.
     *
     * @return array{codigo_solicitacao: string, linha_digitavel: string, codigo_barras: string, pix_payload: string, due_date: string, amount: float}|null
     */
    public function resolveCharge(): ?array
    {
        $gateway = $this->gateway();
        $client = $this->invoice->client;
        if (! $gateway || ! $client) {
            return null;
        }

        $api = InterApi::fromCompanyGateway($gateway);
        if (! $api->isConfigured()) {
            return null;
        }

        $amount = $this->payableAmount();
        if ($amount <= 0) {
            return null;
        }

        $dueDate = date('Y-m-d', strtotime('+3 days'));
        if (! empty($this->invoice->due_date)) {
            $invDue = Carbon::parse($this->invoice->due_date)->format('Y-m-d');
            if ($invDue >= date('Y-m-d')) {
                $dueDate = $invDue;
            }
        }

        $paymentHash = $this->findExistingPaymentHash();
        $codigoSolicitacao = $paymentHash ? ($paymentHash->data->inter_codigo_solicitacao ?? null) : null;
        $cobrancaDetails = null;

        if ($codigoSolicitacao) {
            try {
                $cobrancaDetails = $api->getCobranca((string) $codigoSolicitacao);
                $situacao = strtoupper((string) ($cobrancaDetails['cobranca']['situacao'] ?? $cobrancaDetails['situacao'] ?? ''));
                if (in_array($situacao, array_merge(self::CANCELLED_STATUSES, self::PAID_STATUSES), true)) {
                    $codigoSolicitacao = null;
                    $cobrancaDetails = null;
                }
            } catch (\Throwable $e) {
                $codigoSolicitacao = null;
                $cobrancaDetails = null;
            }
        }

        if (! $codigoSolicitacao) {
            try {
                $seuNumero = substr((string) ($this->invoice->number ?: ('INV' . $this->invoice->id)), 0, 15);
                $payload = $api->buildCobrancaPayload($client, $this->invoice, $amount, $dueDate, $seuNumero);
                $created = $api->createCobranca($payload);
                $codigoSolicitacao = (string) ($created['codigoSolicitacao'] ?? '');

                if ($codigoSolicitacao === '') {
                    return null;
                }

                $this->persistPaymentHash($paymentHash, $codigoSolicitacao, $payload['seuNumero'], $amount);
                $cobrancaDetails = $api->getCobranca($codigoSolicitacao);
            } catch (\Throwable $e) {
                Log::warning('InterBoletoService resolveCharge failed: ' . $e->getMessage());
                return null;
            }
        }

        $boleto = $cobrancaDetails['boleto'] ?? [];
        $pix = $cobrancaDetails['pix'] ?? [];
        $cobranca = $cobrancaDetails['cobranca'] ?? $cobrancaDetails ?? [];

        return [
            'codigo_solicitacao' => (string) $codigoSolicitacao,
            'linha_digitavel' => (string) ($boleto['linhaDigitavel'] ?? ''),
            'codigo_barras' => (string) ($boleto['codigoBarras'] ?? ''),
            'pix_payload' => (string) ($pix['pixCopiaECola'] ?? ''),
            'due_date' => (string) ($cobranca['dataVencimento'] ?? $dueDate),
            'amount' => $amount,
        ];
    }

    private function findExistingPaymentHash(): ?PaymentHash
    {
        return PaymentHash::query()
            ->where('fee_invoice_id', $this->invoice->id)
            ->whereNotNull('data->inter_codigo_solicitacao')
            ->orderByDesc('id')
            ->first();
    }

    private function persistPaymentHash(?PaymentHash $existing, string $codigoSolicitacao, string $seuNumero, float $amount): void
    {
        if ($existing) {
            $data = (array) $existing->data;
            $data['inter_codigo_solicitacao'] = $codigoSolicitacao;
            $data['inter_seu_numero'] = $seuNumero;
            $data['inter_status'] = 'EM_ABERTO';
            $existing->data = $data;
            $existing->save();
            return;
        }

        $hash = new PaymentHash();
        $hash->hash = Str::random(32);
        $hash->fee_invoice_id = $this->invoice->id;
        $hash->fee_total = 0;
        $hash->data = [
            'invoices' => [
                ['invoice_id' => $this->invoice->hashed_id, 'amount' => $amount],
            ],
            'amount_with_fee' => $amount,
            'inter_codigo_solicitacao' => $codigoSolicitacao,
            'inter_seu_numero' => $seuNumero,
            'inter_status' => 'EM_ABERTO',
        ];
        $hash->save();
    }
}
