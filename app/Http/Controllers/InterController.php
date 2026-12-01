<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanyGateway;
use App\PaymentDrivers\Inter\InterApi;
use App\Services\Inter\InterCashbookSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class InterController extends BaseController
{
    public function __construct()
    {
        parent::__construct();
    }

    protected function resolveCompany(Request $request): Company
    {
        $user = $request->user();
        if ($user) {
            try {
                return $user->company();
            } catch (\Throwable $e) {
            }
            $firstCompany = $user->companies()->first();
            if ($firstCompany) {
                return $firstCompany;
            }
        }
        return Company::firstOrFail();
    }

    /**
     * Upload and validate Banco Inter mTLS certificate (.crt/.pem) and private key (.key/.pem).
     * POST /api/v1/inter/upload_certificates
     */
    public function uploadCertificates(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);

        $request->validate([
            'certificate' => ['required', 'file', 'max:1024'],
            'private_key' => ['required', 'file', 'max:1024'],
        ]);

        $certContent = file_get_contents($request->file('certificate')->getRealPath());
        $keyContent = file_get_contents($request->file('private_key')->getRealPath());

        if (! $certContent || ! $keyContent) {
            return response()->json(['message' => 'Arquivos de certificado ou chave privada vazios.'], 422);
        }

        // Validate PEM certificate with OpenSSL
        $x509 = @openssl_x509_read($certContent);
        if (! $x509) {
            return response()->json([
                'message' => 'O arquivo de certificado (.crt) não é um certificado X.509 PEM válido.',
            ], 422);
        }

        $pkey = @openssl_pkey_get_private($keyContent);
        if (! $pkey) {
            return response()->json([
                'message' => 'O arquivo de chave privada (.key) não é uma chave privada PEM válida (verifique se não possui senha).',
            ], 422);
        }

        if (! @openssl_x509_check_private_key($x509, $pkey)) {
            return response()->json([
                'message' => 'A chave privada (.key) não corresponde ao certificado público (.crt) enviado.',
            ], 422);
        }

        $parsedCert = @openssl_x509_parse($x509) ?: [];
        $validTo = isset($parsedCert['validTo_time_t']) ? date('d/m/Y', (int) $parsedCert['validTo_time_t']) : null;
        $subjectCn = $parsedCert['subject']['CN'] ?? null;

        $dir = storage_path('app/inter/company_' . $company->id);
        if (! File::exists($dir)) {
            File::makeDirectory($dir, 0750, true);
        }

        $uuid = Str::uuid()->toString();
        $certPath = $dir . '/inter_' . $uuid . '.crt';
        $keyPath = $dir . '/inter_' . $uuid . '.key';

        file_put_contents($certPath, $certContent);
        file_put_contents($keyPath, $keyContent);
        @chmod($certPath, 0600);
        @chmod($keyPath, 0600);

        return response()->json([
            'message' => 'Certificado (.crt) e Chave Privada (.key) validados e salvos com segurança!',
            'data' => [
                'certificatePath' => $certPath,
                'privateKeyPath' => $keyPath,
                'subject_cn' => $subjectCn,
                'valid_to' => $validTo,
            ],
        ]);
    }

    /**
     * Test mTLS + OAuth2 connection against Banco Inter (Sandbox or Production).
     * POST /api/v1/inter/test_connection
     */
    public function testConnection(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'clientId' => ['required', 'string'],
            'clientSecret' => ['required', 'string'],
            'certificatePath' => ['required', 'string'],
            'privateKeyPath' => ['required', 'string'],
            'contaCorrente' => ['nullable', 'string'],
            'testMode' => ['nullable', 'boolean'],
        ]);

        $api = new InterApi(
            $validated['clientId'],
            $validated['clientSecret'],
            $validated['certificatePath'],
            $validated['privateKeyPath'],
            (string) ($validated['contaCorrente'] ?? ''),
            (bool) ($validated['testMode'] ?? false)
        );

        $result = $api->testConnection();

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    /**
     * Register the dynamic Webhook URL directly in Banco Inter via API v3.
     * POST /api/v1/inter/register_webhook
     */
    public function registerWebhook(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);

        $validated = $request->validate([
            'company_gateway_id' => ['required', 'string'],
            'webhook_url' => ['required', 'url'],
        ]);

        $gateway = $company->company_gateways()
            ->where('is_deleted', 0)
            ->where('gateway_key', InterApi::GATEWAY_KEY)
            ->get()
            ->first(fn (CompanyGateway $g) => $g->hashed_id === $validated['company_gateway_id'] || (string) $g->id === $validated['company_gateway_id']);

        if (! $gateway) {
            return response()->json(['message' => 'Gateway Banco Inter não encontrado para esta empresa. Salve o gateway primeiro.'], 404);
        }

        $api = InterApi::fromCompanyGateway($gateway);
        if (! $api->isConfigured()) {
            return response()->json(['message' => 'Credenciais e certificados do Banco Inter ainda não estão configurados/salvos.'], 422);
        }

        try {
            $res = $api->registerWebhook($validated['webhook_url']);
            return response()->json([
                'success' => true,
                'message' => 'Webhook registrado com sucesso no Banco Inter!',
                'data' => $res,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Sync Banco Inter statement into Livro Caixa.
     * POST /api/v1/inter/sync_cashbook
     */
    public function syncCashbook(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $service = InterCashbookSyncService::forCompany($company);

        $result = $service->sync([
            'start_date' => $request->input('start_date'),
            'finish_date' => $request->input('finish_date'),
        ]);

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }
}
