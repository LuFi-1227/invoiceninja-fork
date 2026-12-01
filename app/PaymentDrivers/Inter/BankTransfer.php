<?php

namespace App\PaymentDrivers\Inter;

use App\Exceptions\PaymentFailed;
use App\Http\Requests\ClientPortal\Payments\PaymentResponseRequest;
use App\Jobs\Util\SystemLogger;
use App\Models\PaymentHash;
use App\Models\SystemLog;
use App\PaymentDrivers\Common\LivewireMethodInterface;
use App\PaymentDrivers\Common\MethodInterface;
use App\PaymentDrivers\InterPaymentDriver;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class BankTransfer implements MethodInterface, LivewireMethodInterface
{
    public function __construct(protected InterPaymentDriver $driver)
    {
        $this->driver->init();
    }

    public function authorizeView(array $data)
    {
        // Pre-authorization not supported for Inter Bolepix
    }

    public function authorizeResponse(Request $request)
    {
        // Pre-authorization not supported for Inter Bolepix
    }

    public function paymentView(array $data)
    {
        $data = $this->paymentData($data);

        return render('gateways.inter.pay', $data);
    }

    public function paymentResponse(PaymentResponseRequest $request)
    {
        $paymentHash = PaymentHash::where('hash', $request->payment_hash)->first();

        if (! $paymentHash) {
            throw new PaymentFailed(ctrans('texts.payment_hash_not_found') ?: 'Payment hash not found.');
        }

        $data = (array) $paymentHash->data;
        $status = $data['inter_status'] ?? 'EM_ABERTO';

        if (in_array($status, ['RECEBIDO', 'MARCADO_RECEBIDO', 'PAGO', 'CONFIRMED'], true) && isset($data['inter_payment_record_id'])) {
            return redirect()->route('client.payments.show', [
                'payment' => $data['inter_payment_record_id'],
            ]);
        }

        throw new PaymentFailed(ctrans('texts.payment_was_not_completed') ?: 'Pagamento ainda não confirmado.');
    }

    public function livewirePaymentView(array $data): string
    {
        return 'gateways.inter.pay_livewire';
    }

    public function paymentData(array $data): array
    {
        $data['gateway'] = $this->driver;
        $data['amount'] = $data['total']['amount_with_fee'] ?? ($this->driver->payment_hash->fee_total + array_sum(array_column($this->driver->payment_hash->invoices(), 'amount')));
        $data['currency'] = $this->driver->client->getCurrencyCode();

        try {
            $api = $this->driver->getApi();
            $client = $this->driver->client;
            $invoices = $this->driver->payment_hash->invoices();
            $firstInvoice = collect($invoices)->first();

            $dueDate = date('Y-m-d', strtotime('+3 days'));
            if ($firstInvoice && ! empty($firstInvoice->due_date)) {
                $invDue = Carbon::parse($firstInvoice->due_date)->format('Y-m-d');
                if ($invDue >= date('Y-m-d')) {
                    $dueDate = $invDue;
                }
            }

            $hashData = (array) $this->driver->payment_hash->data;
            $codigoSolicitacao = $hashData['inter_codigo_solicitacao'] ?? null;
            $cobrancaDetails = null;

            if ($codigoSolicitacao) {
                try {
                    $cobrancaDetails = $api->getCobranca((string) $codigoSolicitacao);
                    $situacao = strtoupper((string) ($cobrancaDetails['cobranca']['situacao'] ?? $cobrancaDetails['situacao'] ?? ''));
                    if (in_array($situacao, ['CANCELADO', 'EXPIRADO'], true)) {
                        $codigoSolicitacao = null;
                        $cobrancaDetails = null;
                    }
                } catch (\Throwable $e) {
                    $codigoSolicitacao = null;
                    $cobrancaDetails = null;
                }
            }

            if (! $codigoSolicitacao && $firstInvoice) {
                $seuNumero = substr((string) ($firstInvoice->number ?: ('INV' . $firstInvoice->id)), 0, 15);
                $payload = $api->buildCobrancaPayload($client, $firstInvoice, (float) $data['amount'], $dueDate, $seuNumero);
                $created = $api->createCobranca($payload);
                $codigoSolicitacao = (string) ($created['codigoSolicitacao'] ?? '');

                if ($codigoSolicitacao === '') {
                    throw new \RuntimeException('Banco Inter não retornou codigoSolicitacao.');
                }

                $hashData['inter_codigo_solicitacao'] = $codigoSolicitacao;
                $hashData['inter_seu_numero'] = $payload['seuNumero'];
                $hashData['inter_status'] = 'EM_ABERTO';
                $this->driver->payment_hash->data = $hashData;
                $this->driver->payment_hash->save();

                // Fetch full details (boleto linhaDigitavel + pix copiaECola)
                $cobrancaDetails = $api->getCobranca($codigoSolicitacao);
            }

            $boleto = $cobrancaDetails['boleto'] ?? [];
            $pix = $cobrancaDetails['pix'] ?? [];
            $cobranca = $cobrancaDetails['cobranca'] ?? $cobrancaDetails ?? [];

            $pixPayload = (string) ($pix['pixCopiaECola'] ?? '');
            $pixQrImage = '';
            if ($pixPayload !== '') {
                $qr = QrCode::create($pixPayload)->setSize(220)->setMargin(6);
                $result = (new PngWriter())->write($qr);
                $pixQrImage = base64_encode($result->getString());
            }

            $data['codigo_solicitacao'] = $codigoSolicitacao;
            $data['pix_payload'] = $pixPayload;
            $data['pix_qr_image'] = $pixQrImage;
            $data['linha_digitavel'] = (string) ($boleto['linhaDigitavel'] ?? '');
            $data['codigo_barras'] = (string) ($boleto['codigoBarras'] ?? '');
            $data['nosso_numero'] = (string) ($boleto['nossoNumero'] ?? '');
            $data['due_date'] = (string) ($cobranca['dataVencimento'] ?? $dueDate);
            $data['inter_status'] = (string) ($cobranca['situacao'] ?? 'EM_ABERTO');
            $data['payment_hash'] = $this->driver->payment_hash->hash;
            $data['payment_method_id'] = \App\Models\GatewayType::BANK_TRANSFER;
            $data['company_logo'] = $this->driver->client->company->present()->logo() ?? '';
            $data['company_name'] = $this->driver->client->company->present()->name() ?? 'GestoreMio';
            $data['webhook_status_url'] = route('payment_webhook', [
                'company_key' => $this->driver->client->company->company_key,
                'company_gateway_id' => $this->driver->company_gateway->hashed_id,
            ]);
            $data['error'] = null;
        } catch (\Throwable $e) {
            SystemLogger::dispatch(
                ['error' => $e->getMessage()],
                SystemLog::CATEGORY_GATEWAY_RESPONSE,
                SystemLog::EVENT_GATEWAY_FAILURE,
                SystemLog::TYPE_INTER,
                $this->driver->client,
                $this->driver->client->company,
            );
            $data['error'] = $e->getMessage();
            $data['pix_payload'] = '';
            $data['pix_qr_image'] = '';
            $data['linha_digitavel'] = '';
            $data['codigo_barras'] = '';
            $data['nosso_numero'] = '';
            $data['due_date'] = '';
            $data['payment_hash'] = $this->driver->payment_hash->hash;
            $data['payment_method_id'] = \App\Models\GatewayType::BANK_TRANSFER;
            $data['webhook_status_url'] = '';
        }

        return $data;
    }
}
