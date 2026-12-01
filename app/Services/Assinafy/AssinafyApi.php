<?php

namespace App\Services\Assinafy;

use App\Models\AssinafySetting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * HTTP Client for Assinafy Electronic Signature API v1.
 * Production: https://api.assinafy.com.br/v1
 * Sandbox:    https://sandbox.assinafy.com.br/v1
 */
class AssinafyApi
{
    private const PRODUCTION_URL = 'https://api.assinafy.com.br/v1';
    private const SANDBOX_URL = 'https://sandbox.assinafy.com.br/v1';

    private string $apiKey;
    private string $accountId;
    private bool $testMode;
    private ?string $webhookSecret;
    private string $baseUrl;

    public function __construct(
        string $apiKey,
        string $accountId,
        bool $testMode = false,
        ?string $webhookSecret = null
    ) {
        $this->apiKey = trim($apiKey);
        $this->accountId = trim($accountId);
        $this->testMode = $testMode;
        $this->webhookSecret = $webhookSecret ? trim($webhookSecret) : null;
        $this->baseUrl = $testMode ? self::SANDBOX_URL : self::PRODUCTION_URL;
    }

    public static function fromSetting(AssinafySetting $setting): self
    {
        return new self(
            (string) $setting->api_key,
            (string) $setting->account_id,
            (bool) $setting->test_mode,
            $setting->webhook_secret
        );
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '' && $this->accountId !== '';
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function getAccountId(): string
    {
        return $this->accountId;
    }

    private function client(): PendingRequest
    {
        return Http::withHeaders([
            'X-Api-Key' => $this->apiKey,
            'Accept' => 'application/json',
        ])->timeout(45)->connectTimeout(15);
    }

    /**
     * Test connection to Assinafy API.
     *
     * @return array{ok: bool, environment: string, message: string}
     */
    public function testConnection(): array
    {
        $envLabel = $this->testMode ? 'Sandbox' : 'Produção';

        if (! $this->isConfigured()) {
            return [
                'ok' => false,
                'environment' => $envLabel,
                'message' => 'API Key e Account ID (Workspace ID) são obrigatórios.',
            ];
        }

        try {
            $response = $this->client()->get($this->baseUrl . '/accounts/' . urlencode($this->accountId) . '/documents', [
                'per_page' => 1,
            ]);

            if ($response->successful()) {
                return [
                    'ok' => true,
                    'environment' => $envLabel,
                    'message' => "Conexão com a Assinafy validada com sucesso ({$envLabel})!",
                ];
            }

            $err = $response->json('message') ?? $response->json('error') ?? $response->body();
            return [
                'ok' => false,
                'environment' => $envLabel,
                'message' => "Erro {$response->status()} ({$envLabel}): {$err}",
            ];
        } catch (\Throwable $e) {
            Log::error('AssinafyApi testConnection error: ' . $e->getMessage());
            return [
                'ok' => false,
                'environment' => $envLabel,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Upload a PDF document to Assinafy workspace.
     * POST /v1/accounts/{account_id}/documents
     */
    public function uploadDocument(string $pdfBinary, string $filename): array
    {
        $response = Http::withHeaders([
            'X-Api-Key' => $this->apiKey,
            'Accept' => 'application/json',
        ])->timeout(60)
            ->attach('file', $pdfBinary, $filename)
            ->post($this->baseUrl . '/accounts/' . urlencode($this->accountId) . '/documents');

        if (! $response->successful()) {
            $err = $response->json('message') ?? $response->json('error') ?? $response->body();
            throw new \RuntimeException('Erro ao enviar PDF para a Assinafy (' . $response->status() . '): ' . $err);
        }

        $json = (array) $response->json();
        return $json['data'] ?? $json;
    }

    /**
     * Get document metadata & status from Assinafy.
     * GET /v1/documents/{document_id}
     */
    public function getDocument(string $documentId): array
    {
        $response = $this->client()->get($this->baseUrl . '/documents/' . urlencode($documentId));

        if (! $response->successful()) {
            $err = $response->json('message') ?? $response->json('error') ?? $response->body();
            throw new \RuntimeException('Erro ao consultar documento na Assinafy (' . $response->status() . '): ' . $err);
        }

        $json = (array) $response->json();
        return $json['data'] ?? $json;
    }

    /**
     * Create or retrieve a signer in the Assinafy account.
     * POST /v1/accounts/{account_id}/signers
     */
    public function createOrFindSigner(string $fullName, string $email, ?string $phone = null, ?string $cpfCnpj = null): array
    {
        $payload = [
            'full_name' => trim($fullName),
            'email' => trim($email),
        ];

        $cleanPhone = $phone ? preg_replace('/\D/', '', $phone) : '';
        if ($cleanPhone !== '') {
            $payload['whatsapp_number'] = $cleanPhone;
        }

        $cleanDoc = $cpfCnpj ? preg_replace('/\D/', '', $cpfCnpj) : '';
        if ($cleanDoc !== '') {
            $payload['document_number'] = $cleanDoc;
        }

        $response = $this->client()->post(
            $this->baseUrl . '/accounts/' . urlencode($this->accountId) . '/signers',
            $payload
        );

        if ($response->successful()) {
            $json = (array) $response->json();
            return $json['data'] ?? $json;
        }

        // Fallback: if signer already exists by email, list/search signers
        if (in_array($response->status(), [400, 409, 422], true)) {
            $search = $this->client()->get(
                $this->baseUrl . '/accounts/' . urlencode($this->accountId) . '/signers',
                ['search' => trim($email)]
            );
            if ($search->successful()) {
                $list = $search->json('data') ?? $search->json() ?? [];
                foreach ($list as $item) {
                    if (is_array($item) && mb_strtolower((string) ($item['email'] ?? '')) === mb_strtolower(trim($email))) {
                        return $item;
                    }
                }
            }
        }

        $err = $response->json('message') ?? $response->json('error') ?? $response->body();
        throw new \RuntimeException('Erro ao cadastrar signatário na Assinafy (' . $response->status() . '): ' . $err);
    }

    /**
     * Request signature (Assignment) on an uploaded document.
     * POST /v1/documents/{document_id}/assignments
     */
    public function createAssignment(
        string $documentId,
        array $signerIds,
        string $method = 'virtual',
        ?string $message = null
    ): array {
        $payload = [
            'method' => $method ?: 'virtual',
            'signers' => array_map(fn (string $id) => ['id' => $id], array_values($signerIds)),
        ];

        if ($message !== null && trim($message) !== '') {
            $payload['message'] = trim($message);
        }

        $response = $this->client()->post(
            $this->baseUrl . '/documents/' . urlencode($documentId) . '/assignments',
            $payload
        );

        if (! $response->successful()) {
            $err = $response->json('message') ?? $response->json('error') ?? $response->body();
            throw new \RuntimeException('Erro ao solicitar assinatura na Assinafy (' . $response->status() . '): ' . $err);
        }

        $json = (array) $response->json();
        return $json['data'] ?? $json;
    }

    /**
     * Download document artifact ('original', 'certificated', 'certificate-page', 'pades', 'bundle').
     * GET /v1/documents/{id}/download/{artifactName}
     */
    public function downloadArtifact(string $documentId, string $artifact = 'certificated'): string
    {
        $response = Http::withHeaders([
            'X-Api-Key' => $this->apiKey,
        ])->timeout(60)->get(
            $this->baseUrl . '/documents/' . urlencode($documentId) . '/download/' . urlencode($artifact)
        );

        if (! $response->successful()) {
            throw new \RuntimeException('Erro ao baixar artefato "' . $artifact . '" da Assinafy (' . $response->status() . ').');
        }

        return $response->body();
    }

    /**
     * Cancel/delete a pending document in Assinafy.
     * DELETE /v1/documents/{document_id}
     */
    public function cancelDocument(string $documentId): bool
    {
        $response = $this->client()->delete($this->baseUrl . '/documents/' . urlencode($documentId));
        return $response->successful() || $response->status() === 404;
    }

    /**
     * Verify Standard Webhooks HMAC-SHA256 signature (webhook-id, webhook-timestamp, webhook-signature).
     */
    public function verifyWebhookSignature(
        string $rawPayload,
        ?string $webhookId,
        ?string $timestamp,
        ?string $signatureHeader
    ): bool {
        if (! $this->webhookSecret) {
            return true; // Secret not configured — accept
        }

        if (! $webhookId || ! $timestamp || ! $signatureHeader) {
            return false;
        }

        $secret = $this->webhookSecret;
        if (str_starts_with($secret, 'whsec_')) {
            $secretBytes = base64_decode(substr($secret, 6), true);
            if ($secretBytes === false) {
                $secretBytes = $secret;
            }
        } else {
            $secretBytes = $secret;
        }

        $signedContent = "{$webhookId}.{$timestamp}.{$rawPayload}";
        $expectedSignature = base64_encode(hash_hmac('sha256', $signedContent, $secretBytes, true));

        // Signature header may contain multiple space-separated entries like "v1,<b64>"
        foreach (preg_split('/\s+/', trim($signatureHeader)) as $part) {
            if (str_contains($part, ',')) {
                [, $sig] = explode(',', $part, 2);
                if (hash_equals($expectedSignature, $sig)) {
                    return true;
                }
            } elseif (hash_equals($expectedSignature, $part)) {
                return true;
            }
        }

        return false;
    }
}
