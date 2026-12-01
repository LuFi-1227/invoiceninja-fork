<?php

namespace App\PaymentDrivers;

use App\Models\GatewayType;
use App\Models\Payment;
use App\Models\PaymentHash;
use App\Models\PaymentType;
use App\Models\SystemLog;
use App\Jobs\Util\SystemLogger;
use App\PaymentDrivers\Inter\BankTransfer;
use App\PaymentDrivers\Inter\InterApi;
use Illuminate\Support\Facades\Log;

class InterPaymentDriver extends BaseDriver
{
    public $refundable = false;

    public $token_billing = false;

    public $can_authorise_credit_card = false;

    public $payment_method;

    public static $methods = [
        GatewayType::BANK_TRANSFER => BankTransfer::class,
    ];

    public const SYSTEM_LOG_TYPE = SystemLog::TYPE_INTER;

    private ?InterApi $api = null;

    public function gatewayTypes(): array
    {
        return [
            GatewayType::BANK_TRANSFER,
        ];
    }

    public function setPaymentMethod($payment_method_id)
    {
        $class = self::$methods[$payment_method_id] ?? BankTransfer::class;
        $this->payment_method = new $class($this);

        return $this;
    }

    /**
     * Mandatory fields required by Banco Inter for Brazilian Boleto / Pix charges.
     */
    public function getClientRequiredFields(): array
    {
        $fields = [];

        $cpfLabel = 'CPF / CNPJ';
        if ($this->client && $this->client->company) {
            $customFields = (object) ($this->client->company->custom_fields ?? []);
            if (! empty($customFields->client1)) {
                $cpfLabel = $customFields->client1;
            }
        }

        $fields[] = [
            'name' => 'client_custom_value1',
            'label' => $cpfLabel,
            'type' => 'text',
            'validation' => 'required',
        ];

        $fields[] = [
            'name' => 'contact_email',
            'label' => ctrans('texts.email'),
            'type' => 'text',
            'validation' => 'required,email:rfc',
        ];

        return $fields;
    }

    /**
     * Get initialized InterApi instance.
     */
    public function getApi(): InterApi
    {
        if ($this->api === null) {
            $this->api = InterApi::fromCompanyGateway($this->company_gateway);
        }

        return $this->api;
    }

    /**
     * Test connection to Banco Inter API for gateway setup verification.
     */
    public function auth(): string
    {
        return $this->getApi()->verifyConnection() ? 'ok' : 'error';
    }

    public function authorizeView(array $data)
    {
        // Not supported for Inter Boleto / Pix
    }

    public function authorizeResponse($request)
    {
        // Not supported for Inter Boleto / Pix
    }

    public function processPaymentView(array $data)
    {
        return $this->payment_method->paymentView($data);
    }

    public function processPaymentResponse($request)
    {
        return $this->payment_method->paymentResponse($request);
    }

    /**
     * Process Webhooks from Banco Inter (Cobrança v3) and browser status polling checks.
     */
    public function processWebhookRequest($request)
    {
        // 1. Handle browser live polling GET check
        if ($request->isMethod('GET') && $request->has('check_status')) {
            $hash = (string) $request->input('payment_hash');
            $paymentHash = PaymentHash::where('hash', $hash)->first();

            if (! $paymentHash) {
                return response()->json(['status' => 'FAILED', 'message' => 'Payment hash not found'], 404);
            }

            $data = (array) $paymentHash->data;
            $status = $data['inter_status'] ?? 'EM_ABERTO';

            // If still open and we have codigoSolicitacao, do a live status check against Banco Inter API
            if (! in_array($status, ['RECEBIDO', 'MARCADO_RECEBIDO', 'PAGO', 'CONFIRMED'], true) && ! empty($data['inter_codigo_solicitacao'])) {
                try {
                    $cobranca = $this->getApi()->getCobranca((string) $data['inter_codigo_solicitacao']);
                    $apiSituacao = strtoupper((string) ($cobranca['cobranca']['situacao'] ?? $cobranca['situacao'] ?? $status));
                    if (in_array($apiSituacao, ['RECEBIDO', 'MARCADO_RECEBIDO', 'PAGO'], true)) {
                        $this->confirmPaymentFromCobranca($paymentHash, $cobranca);
                        $paymentHash->refresh();
                        $data = (array) $paymentHash->data;
                        $status = $data['inter_status'] ?? 'CONFIRMED';
                    }
                } catch (\Throwable $e) {
                    // Keep polling silently
                }
            }

            return response()->json([
                'status' => $status,
                'payment_record_id' => $data['inter_payment_record_id'] ?? null,
            ]);
        }

        // 2. Process Banco Inter Webhook POST payload (may be a single object or list of events)
        $raw = $request->all();
        $events = (isset($raw[0]) && is_array($raw[0])) ? $raw : [$raw];

        foreach ($events as $item) {
            if (! is_array($item)) {
                continue;
            }

            $codigoSolicitacao = (string) ($item['codigoSolicitacao'] ?? $item['nossoNumero'] ?? '');
            $seuNumero = (string) ($item['seuNumero'] ?? '');
            $situacao = strtoupper((string) ($item['situacao'] ?? ''));

            if ($codigoSolicitacao === '' && $seuNumero === '') {
                continue;
            }

            Log::info("Inter webhook received: codigoSolicitacao={$codigoSolicitacao}, seuNumero={$seuNumero}, situacao={$situacao}");

            $paymentHash = null;
            if ($codigoSolicitacao !== '') {
                $paymentHash = PaymentHash::where('data->inter_codigo_solicitacao', $codigoSolicitacao)->first();
            }
            if (! $paymentHash && $seuNumero !== '') {
                $paymentHash = PaymentHash::where('data->inter_seu_numero', $seuNumero)->first();
            }

            if (! $paymentHash) {
                Log::info("Inter webhook: paymentHash not found for codigoSolicitacao={$codigoSolicitacao}");
                continue;
            }

            // Security: always verify actual status directly with Banco Inter mTLS API
            $verifiedCobranca = $item;
            if ($codigoSolicitacao !== '') {
                try {
                    $verifiedCobranca = $this->getApi()->getCobranca($codigoSolicitacao);
                    $situacao = strtoupper((string) ($verifiedCobranca['cobranca']['situacao'] ?? $verifiedCobranca['situacao'] ?? $situacao));
                } catch (\Throwable $e) {
                    Log::warning('Inter webhook verification call failed: ' . $e->getMessage());
                }
            }

            if (in_array($situacao, ['RECEBIDO', 'MARCADO_RECEBIDO', 'PAGO'], true)) {
                $this->confirmPaymentFromCobranca($paymentHash, $verifiedCobranca);
            } else {
                $hashData = (array) $paymentHash->data;
                $hashData['inter_status'] = $situacao ?: ($hashData['inter_status'] ?? 'EM_ABERTO');
                $paymentHash->data = $hashData;
                $paymentHash->save();
            }
        }

        return response()->json(['status' => 'ok'], 200);
    }

    /**
     * Record a completed Ninja Payment idempotently from a verified Banco Inter Cobrança v3 payload.
     */
    private function confirmPaymentFromCobranca(PaymentHash $paymentHash, array $cobrancaPayload): void
    {
        $cobranca = $cobrancaPayload['cobranca'] ?? $cobrancaPayload;
        $codigoSolicitacao = (string) ($cobranca['codigoSolicitacao'] ?? ($paymentHash->data->inter_codigo_solicitacao ?? ''));
        $hashData = (array) $paymentHash->data;

        if ($codigoSolicitacao === '') {
            return;
        }

        $invoice = $paymentHash->fee_invoice;
        if (! $invoice) {
            return;
        }

        $this->client = $invoice->client;
        $this->setPaymentMethod(GatewayType::BANK_TRANSFER);
        $this->payment_hash = $paymentHash;

        $existingPayment = Payment::where('transaction_reference', $codigoSolicitacao)
            ->where('company_id', $this->company_gateway->company_id)
            ->first();

        if ($existingPayment) {
            $hashData['inter_payment_record_id'] = $existingPayment->hashed_id;
            $hashData['inter_status'] = 'CONFIRMED';
            $paymentHash->data = $hashData;
            $paymentHash->save();
            return;
        }

        $paidAmount = (float) ($cobranca['valorTotalRecebido'] ?? $cobranca['valorNominal'] ?? ($paymentHash->data->amount_with_fee ?? $invoice->balance));

        $pRecord = [
            'payment_method' => GatewayType::BANK_TRANSFER,
            'payment_type' => PaymentType::BANK_TRANSFER,
            'amount' => $paidAmount,
            'gateway_type_id' => GatewayType::BANK_TRANSFER,
            'transaction_reference' => $codigoSolicitacao,
        ];

        $payment = $this->createPayment($pRecord, Payment::STATUS_COMPLETED);

        if (! $payment->cashbook_category_id && $invoice->cashbook_category_id) {
            $payment->cashbook_category_id = $invoice->cashbook_category_id;
            $payment->cashbook_subcategory_id = $invoice->cashbook_subcategory_id;
            $payment->saveQuietly();
        }

        $hashData['inter_payment_record_id'] = $payment->hashed_id;
        $hashData['inter_status'] = 'CONFIRMED';
        $paymentHash->data = $hashData;
        $paymentHash->save();

        SystemLogger::dispatch(
            ['cobranca' => $cobranca, 'ninja_payment_id' => $payment->id],
            SystemLog::CATEGORY_GATEWAY_RESPONSE,
            SystemLog::EVENT_GATEWAY_SUCCESS,
            SystemLog::TYPE_INTER,
            $this->client,
            $this->client->company,
        );
    }
}
