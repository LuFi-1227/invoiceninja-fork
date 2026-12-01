<?php

namespace App\Http\Controllers;

use App\Models\AssinafySetting;
use App\Models\Company;
use App\Models\Contract;
use App\Models\ContractSigner;
use App\Services\Assinafy\AssinafyApi;
use App\Services\Contracts\ContractService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AssinafyController extends BaseController
{
    public function __construct(private ContractService $contractService)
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
     * Get Assinafy settings for the active company (masked secrets).
     * GET /api/v1/assinafy/settings
     */
    public function getSettings(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $setting = AssinafySetting::where('company_id', $company->id)->first();

        return response()->json([
            'data' => [
                'configured' => $setting ? AssinafyApi::fromSetting($setting)->isConfigured() : false,
                'has_api_key' => ! empty($setting?->api_key),
                'api_key_masked' => $setting?->api_key ? (substr($setting->api_key, 0, 6) . '••••' . substr($setting->api_key, -4)) : '',
                'account_id' => $setting?->account_id ?? '',
                'has_webhook_secret' => ! empty($setting?->webhook_secret),
                'test_mode' => (bool) ($setting?->test_mode ?? false),
                'default_method' => $setting?->default_method ?? 'virtual',
                'company_key' => $company->company_key,
                'company_defaults' => [
                    'full_name' => $company->settings->name ?? ($company->name ?? 'Minha Empresa'),
                    'email' => $company->settings->email ?? ($request->user()?->email ?? ''),
                    'phone' => $company->settings->phone ?? '',
                    'cpf_cnpj' => $company->settings->id_number ?? ($company->settings->vat_number ?? ''),
                ],
            ],
        ]);
    }

    /**
     * Save Assinafy settings for the active company.
     * POST /api/v1/assinafy/settings
     */
    public function saveSettings(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);

        $validated = $request->validate([
            'api_key' => ['nullable', 'string', 'max:500'],
            'account_id' => ['required', 'string', 'max:120'],
            'webhook_secret' => ['nullable', 'string', 'max:500'],
            'test_mode' => ['nullable', 'boolean'],
            'default_method' => ['nullable', 'in:virtual,whatsapp,email'],
        ]);

        $setting = AssinafySetting::firstOrNew(['company_id' => $company->id]);

        if (! empty($validated['api_key']) && ! str_contains($validated['api_key'], '••••')) {
            $setting->api_key = $validated['api_key'];
        }
        $setting->account_id = trim($validated['account_id']);

        if (! empty($validated['webhook_secret']) && ! str_contains($validated['webhook_secret'], '••••')) {
            $setting->webhook_secret = $validated['webhook_secret'];
        }
        $setting->test_mode = (bool) ($validated['test_mode'] ?? false);
        $setting->default_method = $validated['default_method'] ?? 'virtual';
        $setting->save();

        return response()->json([
            'message' => 'Configurações da Assinafy salvas com sucesso!',
            'data' => [
                'configured' => AssinafyApi::fromSetting($setting)->isConfigured(),
                'account_id' => $setting->account_id,
                'test_mode' => $setting->test_mode,
                'default_method' => $setting->default_method,
            ],
        ]);
    }

    /**
     * Test Assinafy connection (using submitted values or saved settings).
     * POST /api/v1/assinafy/test_connection
     */
    public function testConnection(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $saved = AssinafySetting::where('company_id', $company->id)->first();

        $apiKey = $request->input('api_key');
        if (! $apiKey || str_contains((string) $apiKey, '••••')) {
            $apiKey = $saved?->api_key ?? '';
        }

        $accountId = $request->input('account_id') ?: ($saved?->account_id ?? '');
        $testMode = $request->has('test_mode') ? (bool) $request->input('test_mode') : (bool) ($saved?->test_mode ?? false);

        $api = new AssinafyApi((string) $apiKey, (string) $accountId, $testMode);
        $res = $api->testConnection();

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    /**
     * Public Webhook endpoint for Assinafy events (Standard Webhooks HMAC-SHA256).
     * POST /api/v1/webhooks/assinafy/{company_key}
     */
    public function webhook(Request $request, string $company_key): JsonResponse
    {
        $company = Company::where('company_key', $company_key)->first();
        if (! $company) {
            return response()->json(['message' => 'Empresa não encontrada.'], 404);
        }

        $setting = AssinafySetting::where('company_id', $company->id)->first();
        $rawBody = $request->getContent();

        if ($setting && $setting->webhook_secret) {
            $api = AssinafyApi::fromSetting($setting);
            $valid = $api->verifyWebhookSignature(
                $rawBody,
                $request->header('webhook-id'),
                $request->header('webhook-timestamp'),
                $request->header('webhook-signature')
            );

            if (! $valid) {
                Log::warning("Assinafy webhook rejected for company {$company->id}: invalid signature.");
                return response()->json(['message' => 'Invalid webhook signature'], 401);
            }
        }

        $payload = $request->all();
        $event = strtolower((string) ($payload['event'] ?? $payload['type'] ?? ''));
        $docData = $payload['object'] ?? $payload['document'] ?? $payload['data'] ?? [];
        $documentId = (string) ($docData['id'] ?? $payload['document_id'] ?? '');

        Log::info("Assinafy webhook received: company={$company->id}, event={$event}, document_id={$documentId}");

        if ($documentId === '') {
            return response()->json(['status' => 'ignored'], 200);
        }

        $contract = Contract::where('company_id', $company->id)
            ->where('assinafy_document_id', $documentId)
            ->first();

        if (! $contract) {
            return response()->json(['status' => 'ignored', 'message' => 'Contract not found'], 200);
        }

        if (in_array($event, ['document_ready', 'document_certificated', 'document_signed', 'document.completed'], true)) {
            $contract->status = Contract::STATUS_SIGNED;
            $contract->assinafy_status = 'certificated';
            $contract->signed_at = $contract->signed_at ?: now();
            $contract->signers()->update([
                'status' => 'signed',
                'signed_at' => now(),
            ]);
            $contract->save();

            if ($setting) {
                $this->contractService->downloadAndStoreSignedPdf($contract, AssinafyApi::fromSetting($setting));
            }

            if ($contract->auto_generate_billing && $contract->billing_type !== 'none') {
                try {
                    $this->contractService->generateBillingForContract($contract);
                } catch (\Throwable $be) {
                    Log::warning("Assinafy webhook auto billing failed for contract {$contract->id}: " . $be->getMessage());
                }
            }
        } elseif (in_array($event, ['signer_signed_document', 'signer.signed'], true)) {
            $signerId = (string) ($payload['signer']['id'] ?? $docData['signer_id'] ?? '');
            if ($signerId !== '') {
                ContractSigner::where('contract_id', $contract->id)
                    ->where('assinafy_signer_id', $signerId)
                    ->update(['status' => 'signed', 'signed_at' => now()]);
            }
            $contract->status = Contract::STATUS_PARTIALLY_SIGNED;
            $contract->save();
        } elseif (in_array($event, ['document_declined', 'document_rejected', 'document_cancelled'], true)) {
            $contract->status = Contract::STATUS_CANCELLED;
            $contract->assinafy_status = $event;
            $contract->save();
        }

        return response()->json(['status' => 'ok'], 200);
    }
}
