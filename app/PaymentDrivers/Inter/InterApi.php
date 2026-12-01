<?php

namespace App\PaymentDrivers\Inter;

use App\Models\Client;
use App\Models\CompanyGateway;
use App\Models\Invoice;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * HTTP Client for Banco Inter API (OAuth2 + mTLS .crt/.key)
 * Supports both Production and Sandbox environments, Cobranças v3 (Bolepix/Boleto/Pix),
 * Webhooks v3, and Banking v2 (Saldo & Extrato).
 */
class InterApi
{
    public const GATEWAY_KEY = '4d2e8f1a9c3b47e6a5d019f8e2c7b3a1';

    private const PRODUCTION_URL = 'https://cdpj.partners.bancointer.com.br';
    private const SANDBOX_URL = 'https://cdpj-sandbox.partners.uatinter.co';

    public const DEFAULT_SCOPES = 'boleto-cobranca.read boleto-cobranca.write extrato.read cob.read cob.write pix.read pix.write webhook.read webhook.write';

    private string $clientId;
    private string $clientSecret;
    private string $contaCorrente;
    private string $certificatePath;
    private string $privateKeyPath;
    private bool $testMode;
    private string $baseUrl;

    public function __construct(
        string $clientId,
        string $clientSecret,
        string $certificatePath,
        string $privateKeyPath,
        string $contaCorrente = '',
        bool $testMode = false
    ) {
        $this->clientId = trim($clientId);
        $this->clientSecret = trim($clientSecret);
        $this->certificatePath = trim($certificatePath);
        $this->privateKeyPath = trim($privateKeyPath);
        $this->contaCorrente = trim($contaCorrente);
        $this->testMode = $testMode;
        $this->baseUrl = $testMode ? self::SANDBOX_URL : self::PRODUCTION_URL;
    }

    public static function fromCompanyGateway(CompanyGateway $gateway): self
    {
        return new self(
            (string) $gateway->getConfigField('clientId'),
            (string) $gateway->getConfigField('clientSecret'),
            (string) $gateway->getConfigField('certificatePath'),
            (string) $gateway->getConfigField('privateKeyPath'),
            (string) $gateway->getConfigField('contaCorrente'),
            (bool) $gateway->getConfigField('testMode')
        );
    }

    public function isConfigured(): bool
    {
        return $this->clientId !== ''
            && $this->clientSecret !== ''
            && $this->certificatePath !== ''
            && $this->privateKeyPath !== ''
            && file_exists($this->certificatePath)
            && file_exists($this->privateKeyPath);
    }

    public function isTestMode(): bool
    {
        return $this->testMode;
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Build a Guzzle-backed PendingRequest configured with mTLS client certificate.
     */
    private function mtlsClient(): PendingRequest
    {
        if (! $this->certificatePath || ! file_exists($this->certificatePath)) {
            throw new \RuntimeException('Certificado público (.crt) do Banco Inter não encontrado.');
        }
        if (! $this->privateKeyPath || ! file_exists($this->privateKeyPath)) {
            throw new \RuntimeException('Chave privada (.key) do Banco Inter não encontrada.');
        }

        return Http::withOptions([
            'cert' => $this->certificatePath,
            'ssl_key' => $this->privateKeyPath,
            'timeout' => 30,
            'connect_timeout' => 15,
        ]);
    }

    /**
     * Obtain and cache OAuth2 access_token using client_credentials + mTLS.
     */
    public function getAccessToken(bool $forceRefresh = false, string $scope = self::DEFAULT_SCOPES): string
    {
        if ($this->clientId === '' || $this->clientSecret === '') {
            throw new \RuntimeException('Client ID e Client Secret do Banco Inter são obrigatórios.');
        }

        $cacheKey = 'inter_oauth_token_' . md5($this->baseUrl . '|' . $this->clientId . '|' . $this->contaCorrente);

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->mtlsClient()
            ->asForm()
            ->post($this->baseUrl . '/oauth/v2/token', [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'scope' => $scope,
                'grant_type' => 'client_credentials',
            ]);

        if (! $response->successful()) {
            $body = $response->json();
            $msg = $body['error_description'] ?? $body['message'] ?? $body['title'] ?? $response->body();
            throw new \RuntimeException('Falha OAuth2 Banco Inter (' . $response->status() . '): ' . $msg);
        }

        $token = (string) $response->json('access_token');
        $expiresIn = (int) ($response->json('expires_in') ?? 3600);

        if ($token === '') {
            throw new \RuntimeException('Banco Inter não retornou access_token válido.');
        }

        // Cache slightly less than expires_in
        $ttlSeconds = max(60, $expiresIn - 300);
        Cache::put($cacheKey, $token, $ttlSeconds);

        return $token;
    }

    /**
     * Authenticated mTLS HTTP client with Bearer token and optional x-conta-corrente header.
     */
    private function authedClient(bool $forceRefresh = false): PendingRequest
    {
        $token = $this->getAccessToken($forceRefresh);
        $headers = [
            'Accept' => 'application/json',
        ];
        if ($this->contaCorrente !== '') {
            $headers['x-conta-corrente'] = $this->contaCorrente;
        }

        return $this->mtlsClient()
            ->withToken($token)
            ->withHeaders($headers);
    }

    /**
     * Test mTLS + OAuth2 connection and return balance info.
     *
     * @return array{ok: bool, environment: string, balance: float|null, message: string}
     */
    public function testConnection(): array
    {
        $envLabel = $this->testMode ? 'Sandbox' : 'Produção';

        try {
            $response = $this->authedClient(true)->get($this->baseUrl . '/banking/v2/saldo');

            if ($response->successful()) {
                $disponivel = $response->json('disponivel');
                return [
                    'ok' => true,
                    'environment' => $envLabel,
                    'balance' => $disponivel !== null ? (float) $disponivel : null,
                    'message' => "Conexão mTLS + OAuth2 validada com sucesso ({$envLabel}).",
                ];
            }

            // If /banking/v2/saldo returns 403 due to missing extrato/saldo scope, try cobrança listing as fallback
            if ($response->status() === 403) {
                $fallback = $this->authedClient()->get($this->baseUrl . '/cobranca/v3/cobrancas', [
                    'dataInicial' => date('Y-m-d', strtotime('-7 days')),
                    'dataFinal' => date('Y-m-d'),
                    'itensPorPagina' => 1,
                ]);
                if ($fallback->successful()) {
                    return [
                        'ok' => true,
                        'environment' => $envLabel,
                        'balance' => null,
                        'message' => "Conexão mTLS + OAuth2 validada ({$envLabel}). Escopo de cobranças ativo (escopo extrato.read não habilitado para saldo).",
                    ];
                }
            }

            $err = $response->json('detail') ?? $response->json('title') ?? $response->body();
            return [
                'ok' => false,
                'environment' => $envLabel,
                'balance' => null,
                'message' => "Erro {$response->status()} ({$envLabel}): {$err}",
            ];
        } catch (\Throwable $e) {
            Log::error('InterApi testConnection error: ' . $e->getMessage());
            return [
                'ok' => false,
                'environment' => $envLabel,
                'balance' => null,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function verifyConnection(): bool
    {
        return $this->testConnection()['ok'];
    }

    /**
     * Build Cobrança v3 payload (Bolepix: Boleto + Pix QR Code) from Client & Invoice.
     */
    public function buildCobrancaPayload(Client $client, Invoice $invoice, float $amount, string $dueDate, string $seuNumero): array
    {
        $cpfCnpj = preg_replace('/\D/', '', (string) ($client->custom_value1 ?: ($client->vat_number ?: $client->id_number ?: '')));
        if (strlen($cpfCnpj) !== 11 && strlen($cpfCnpj) !== 14) {
            throw new \RuntimeException('CPF ou CNPJ válido do cliente é obrigatório para emitir cobrança no Banco Inter.');
        }

        $tipoPessoa = strlen($cpfCnpj) === 14 ? 'JURIDICA' : 'FISICA';
        $contact = $client->primary_contact()->first();
        $nome = trim((string) ($client->name ?: ($contact ? trim($contact->first_name . ' ' . $contact->last_name) : 'Cliente')));
        $nome = mb_substr($nome, 0, 100);

        $cep = preg_replace('/\D/', '', (string) ($client->postal_code ?: '01001000'));
        if (strlen($cep) !== 8) {
            $cep = '01001000';
        }

        $uf = strtoupper(trim((string) ($client->state ?: 'SP')));
        if (strlen($uf) !== 2) {
            $uf = 'SP';
        }

        $endereco = trim((string) ($client->address1 ?: 'Não informado'));
        $bairro = trim((string) ($client->address2 ?: 'Centro'));
        $cidade = trim((string) ($client->city ?: 'São Paulo'));

        $payload = [
            'seuNumero' => mb_substr(preg_replace('/[^A-Za-z0-9_-]/', '', $seuNumero) ?: ('INV' . $invoice->id), 0, 15),
            'valorNominal' => round($amount, 2),
            'dataVencimento' => $dueDate,
            'numDiasAgenda' => 30,
            'pagador' => [
                'cpfCnpj' => $cpfCnpj,
                'tipoPessoa' => $tipoPessoa,
                'nome' => $nome,
                'endereco' => mb_substr($endereco, 0, 90),
                'bairro' => mb_substr($bairro, 0, 60),
                'cidade' => mb_substr($cidade, 0, 60),
                'uf' => $uf,
                'cep' => $cep,
            ],
        ];

        if ($contact && ! empty($contact->email)) {
            $payload['pagador']['email'] = mb_substr(trim((string) $contact->email), 0, 50);
        }

        if (! empty($invoice->number)) {
            $payload['mensagem'] = [
                'linha1' => mb_substr("Referente à Fatura #{$invoice->number}", 0, 78),
            ];
        }

        return $payload;
    }

    /**
     * Create a Cobrança v3 (Bolepix: Boleto + Pix) in Banco Inter.
     *
     * @return array{codigoSolicitacao: string}
     */
    public function createCobranca(array $payload): array
    {
        $response = $this->authedClient()->post($this->baseUrl . '/cobranca/v3/cobrancas', $payload);

        if (! $response->successful()) {
            $err = $response->json('detail') ?? $response->json('title') ?? $response->body();
            throw new \RuntimeException('Erro ao criar cobrança no Banco Inter (' . $response->status() . '): ' . $err);
        }

        return (array) $response->json();
    }

    /**
     * Retrieve full Cobrança v3 details (status, boleto linhaDigitavel/codigoBarras, pix copiaECola).
     */
    public function getCobranca(string $codigoSolicitacao): array
    {
        $response = $this->authedClient()->get($this->baseUrl . '/cobranca/v3/cobrancas/' . urlencode($codigoSolicitacao));

        if (! $response->successful()) {
            $err = $response->json('detail') ?? $response->json('title') ?? $response->body();
            throw new \RuntimeException('Erro ao consultar cobrança no Banco Inter (' . $response->status() . '): ' . $err);
        }

        return (array) $response->json();
    }

    /**
     * Download Cobrança v3 PDF binary from Banco Inter.
     */
    public function getCobrancaPdf(string $codigoSolicitacao): string
    {
        $response = $this->authedClient()->get($this->baseUrl . '/cobranca/v3/cobrancas/' . urlencode($codigoSolicitacao) . '/pdf');

        if (! $response->successful()) {
            throw new \RuntimeException('Erro ao baixar PDF do boleto no Banco Inter (' . $response->status() . ').');
        }

        $b64 = (string) $response->json('pdf');
        if ($b64 === '') {
            throw new \RuntimeException('Banco Inter retornou PDF vazio.');
        }

        $binary = base64_decode($b64, true);
        if ($binary === false) {
            throw new \RuntimeException('Falha ao decodificar PDF base64 do Banco Inter.');
        }

        return $binary;
    }

    /**
     * Cancel an open Cobrança v3 in Banco Inter.
     */
    public function cancelCobranca(string $codigoSolicitacao, string $motivo = 'ACERTOS'): array
    {
        $response = $this->authedClient()->post(
            $this->baseUrl . '/cobranca/v3/cobrancas/' . urlencode($codigoSolicitacao) . '/cancelar',
            ['motivoCancelamento' => $motivo]
        );

        if (! $response->successful()) {
            $err = $response->json('detail') ?? $response->json('title') ?? $response->body();
            throw new \RuntimeException('Erro ao cancelar cobrança no Banco Inter: ' . $err);
        }

        return (array) ($response->json() ?? ['status' => 'CANCELADO']);
    }

    /**
     * Register Cobrança v3 Webhook URL in Banco Inter.
     */
    public function registerWebhook(string $webhookUrl): array
    {
        $response = $this->authedClient()->put($this->baseUrl . '/cobranca/v3/cobrancas/webhook', [
            'webhookUrl' => $webhookUrl,
        ]);

        if (! $response->successful()) {
            $err = $response->json('detail') ?? $response->json('title') ?? $response->body();
            throw new \RuntimeException('Erro ao registrar webhook no Banco Inter (' . $response->status() . '): ' . $err);
        }

        return (array) ($response->json() ?? ['webhookUrl' => $webhookUrl, 'status' => 'ok']);
    }

    /**
     * Query current registered Cobrança v3 Webhook URL.
     */
    public function getWebhook(): ?array
    {
        $response = $this->authedClient()->get($this->baseUrl . '/cobranca/v3/cobrancas/webhook');

        if (! $response->successful()) {
            return null;
        }

        return (array) $response->json();
    }

    /**
     * Fetch bank statement (Extrato Bancário) for a date range (YYYY-MM-DD).
     * Automatically chunks ranges > 90 days as required by Banco Inter API.
     */
    public function getExtrato(string $dataInicio, string $dataFim): array
    {
        $start = Carbon::parse($dataInicio)->startOfDay();
        $end = Carbon::parse($dataFim)->startOfDay();

        if ($start->gt($end)) {
            return [];
        }

        $allTransactions = [];
        $cursor = $start->copy();

        while ($cursor->lte($end)) {
            $chunkEnd = $cursor->copy()->addDays(89);
            if ($chunkEnd->gt($end)) {
                $chunkEnd = $end->copy();
            }

            $page = 0;
            do {
                $response = $this->authedClient()->get($this->baseUrl . '/banking/v2/extrato/completo', [
                    'dataInicio' => $cursor->format('Y-m-d'),
                    'dataFim' => $chunkEnd->format('Y-m-d'),
                    'tamanhoPagina' => 100,
                    'pagina' => $page,
                ]);

                // Fallback to /banking/v2/extrato if /completo is unavailable
                if ($response->status() === 404) {
                    $response = $this->authedClient()->get($this->baseUrl . '/banking/v2/extrato', [
                        'dataInicio' => $cursor->format('Y-m-d'),
                        'dataFim' => $chunkEnd->format('Y-m-d'),
                    ]);
                    if (! $response->successful()) {
                        $err = $response->json('detail') ?? $response->json('title') ?? $response->body();
                        throw new \RuntimeException('Erro ao consultar extrato do Banco Inter (' . $response->status() . '): ' . $err);
                    }
                    $items = $response->json('transacoes') ?? [];
                    foreach ($items as $item) {
                        $allTransactions[] = $item;
                    }
                    break;
                }

                if (! $response->successful()) {
                    $err = $response->json('detail') ?? $response->json('title') ?? $response->body();
                    throw new \RuntimeException('Erro ao consultar extrato do Banco Inter (' . $response->status() . '): ' . $err);
                }

                $items = $response->json('transacoes') ?? [];
                foreach ($items as $item) {
                    $allTransactions[] = $item;
                }

                $ultimaPagina = (bool) ($response->json('ultimaPagina') ?? true);
                $page++;
            } while (! $ultimaPagina && ! empty($items));

            $cursor = $chunkEnd->copy()->addDay();
        }

        return $allTransactions;
    }
}
