<?php

namespace App\Http\Controllers;

use App\Models\AssinafySetting;
use App\Models\Client;
use App\Models\Company;
use App\Models\Contract;
use App\Models\ContractSigner;
use App\Models\ContractTemplate;
use App\Services\Assinafy\AssinafyApi;
use App\Services\Contracts\ContractService;
use App\Services\WhatsApp\WhatsAppService;
use App\Utils\Traits\MakesHash;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;

class ContractController extends BaseController
{
    use MakesHash;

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

    protected function resolveClientId(Company $company, $rawClientId): ?int
    {
        if ($rawClientId === null || $rawClientId === '') {
            return null;
        }
        if (is_numeric($rawClientId)) {
            $id = (int) $rawClientId;
            return Client::where('company_id', $company->id)->where('id', $id)->exists() ? $id : null;
        }
        try {
            $decoded = $this->decodePrimaryKey((string) $rawClientId);
            if ($decoded && Client::where('company_id', $company->id)->where('id', $decoded)->exists()) {
                return (int) $decoded;
            }
        } catch (\Throwable $e) {
        }
        return null;
    }

    /**
     * List contracts for the company with optional filters (status, client, category, subcategory, search).
     * GET /api/v1/contracts
     */
    public function index(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $this->contractService->ensureDefaultTemplates($company, $request->user()?->id);

        $search = trim((string) $request->input('search', ''));
        $status = trim((string) $request->input('status', 'all'));
        $clientId = $this->resolveClientId($company, $request->input('client_id'));
        $catFilter = trim((string) $request->input('cashbook_category_id', ''));
        $subFilter = trim((string) $request->input('cashbook_subcategory_id', ''));

        $query = Contract::query()
            ->where('company_id', $company->id)
            ->with([
                'client:id,name',
                'signers',
                'invoice:id,number,status_id',
                'recurringInvoice:id,number,status_id',
                'cashbookCategory:id,name,color',
                'cashbookSubcategory:id,name,color',
            ])
            ->orderByDesc('id');

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($clientId) {
            $query->where('client_id', $clientId);
        }

        if ($catFilter !== '' && $catFilter !== 'all') {
            if ($catFilter === 'uncategorized' || $catFilter === 'none') {
                $query->whereNull('cashbook_category_id');
            } else {
                $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $catFilter)), fn ($v) => $v > 0)));
                if (! empty($ids)) {
                    $query->whereIn('cashbook_category_id', $ids);
                }
            }
        }

        if ($subFilter !== '' && $subFilter !== 'all') {
            if ($subFilter === 'uncategorized' || $subFilter === 'none') {
                $query->whereNull('cashbook_subcategory_id');
            } else {
                $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $subFilter)), fn ($v) => $v > 0)));
                if (! empty($ids)) {
                    $query->whereIn('cashbook_subcategory_id', $ids);
                }
            }
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('number', 'like', "%{$search}%")
                    ->orWhere('assinafy_document_id', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        $contracts = $query->get();

        $allForCounts = Contract::where('company_id', $company->id)
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status')
            ->all();

        return response()->json([
            'data' => $contracts,
            'meta' => [
                'counts' => [
                    'all' => array_sum($allForCounts),
                    'draft' => (int) ($allForCounts[Contract::STATUS_DRAFT] ?? 0),
                    'pending_signature' => (int) ($allForCounts[Contract::STATUS_PENDING_SIGNATURE] ?? 0),
                    'partially_signed' => (int) ($allForCounts[Contract::STATUS_PARTIALLY_SIGNED] ?? 0),
                    'signed' => (int) ($allForCounts[Contract::STATUS_SIGNED] ?? 0),
                    'cancelled' => (int) ($allForCounts[Contract::STATUS_CANCELLED] ?? 0),
                    'expired' => (int) ($allForCounts[Contract::STATUS_EXPIRED] ?? 0),
                ],
            ],
        ]);
    }

    /**
     * Create a new contract (from editor/template or uploaded PDF).
     * POST /api/v1/contracts
     */
    public function store(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'client_id' => ['nullable'],
            'template_id' => ['nullable', 'integer', Rule::exists('contract_templates', 'id')->where('company_id', $company->id)],
            'cashbook_category_id' => ['nullable', 'integer'],
            'cashbook_subcategory_id' => ['nullable', 'integer'],
            'content' => ['nullable', 'string'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'auto_renew' => ['nullable', 'boolean'],
            'auto_generate_billing' => ['nullable', 'boolean'],
            'billing_type' => ['nullable', Rule::in(['none', 'invoice', 'recurring_invoice'])],
            'billing_frequency_id' => ['nullable', 'integer', 'between:1,12'],
            'notes' => ['nullable', 'string'],
            'pdf_file' => ['nullable', 'file', 'mimes:pdf', 'max:15360'],
            'signers' => ['nullable', 'array'],
            'signers.*.full_name' => ['required_with:signers', 'string', 'max:160'],
            'signers.*.email' => ['required_with:signers', 'email', 'max:160'],
            'signers.*.phone' => ['nullable', 'string', 'max:40'],
            'signers.*.cpf_cnpj' => ['nullable', 'string', 'max:30'],
            'signers.*.role' => ['nullable', 'string', 'max:40'],
        ]);

        $clientId = $this->resolveClientId($company, $validated['client_id'] ?? null);

        $signersInput = $validated['signers'] ?? null;
        if ($signersInput === null && is_string($request->input('signers_json'))) {
            $decoded = json_decode($request->input('signers_json'), true);
            if (is_array($decoded)) {
                $signersInput = $decoded;
            }
        }

        $client = $clientId ? Client::where('company_id', $company->id)->find($clientId) : null;
        $number = $this->contractService->generateNextNumber($company);
        $rawContent = $validated['content'] ?? '';

        if ($rawContent === '' && ! empty($validated['template_id'])) {
            $tpl = ContractTemplate::where('company_id', $company->id)->find($validated['template_id']);
            $rawContent = $tpl ? $tpl->content : '';
        }

        $interpolated = $rawContent !== ''
            ? $this->contractService->interpolateContent($rawContent, $company, $client, [
                'number' => $number,
                'title' => $validated['title'],
                'value' => $validated['value'] ?? 0,
                'start_date' => $validated['start_date'] ?? null,
                'end_date' => $validated['end_date'] ?? null,
            ])
            : null;

        $contract = DB::transaction(function () use ($company, $request, $validated, $clientId, $number, $interpolated, $signersInput) {
            $contract = Contract::create([
                'company_id' => $company->id,
                'user_id' => $request->user()?->id,
                'client_id' => $clientId,
                'template_id' => $validated['template_id'] ?? null,
                'cashbook_category_id' => $validated['cashbook_category_id'] ?? null,
                'cashbook_subcategory_id' => $validated['cashbook_subcategory_id'] ?? null,
                'number' => $number,
                'title' => trim($validated['title']),
                'content' => $interpolated,
                'status' => Contract::STATUS_DRAFT,
                'value' => $validated['value'] ?? 0,
                'start_date' => $validated['start_date'] ?? null,
                'end_date' => $validated['end_date'] ?? null,
                'auto_renew' => (bool) ($validated['auto_renew'] ?? false),
                'auto_generate_billing' => (bool) ($validated['auto_generate_billing'] ?? false),
                'billing_type' => $validated['billing_type'] ?? 'none',
                'billing_frequency_id' => $validated['billing_frequency_id'] ?? null,
                'source_type' => $request->hasFile('pdf_file') ? 'upload' : 'editor',
                'notes' => $validated['notes'] ?? null,
            ]);

            if ($request->hasFile('pdf_file')) {
                $dir = storage_path('app/contracts/company_' . $company->id);
                if (! File::exists($dir)) {
                    File::makeDirectory($dir, 0750, true);
                }
                $path = $dir . '/contract_' . $contract->id . '_original.pdf';
                file_put_contents($path, file_get_contents($request->file('pdf_file')->getRealPath()));
                $contract->original_pdf_path = $path;
                $contract->save();
            } else {
                $this->contractService->buildAndStorePdfFromHtml($contract);
            }

            if (is_array($signersInput)) {
                foreach ($signersInput as $s) {
                    if (empty($s['full_name']) || empty($s['email'])) {
                        continue;
                    }
                    ContractSigner::create([
                        'contract_id' => $contract->id,
                        'full_name' => trim((string) $s['full_name']),
                        'email' => trim((string) $s['email']),
                        'phone' => isset($s['phone']) ? trim((string) $s['phone']) : null,
                        'cpf_cnpj' => isset($s['cpf_cnpj']) ? trim((string) $s['cpf_cnpj']) : null,
                        'role' => $s['role'] ?? 'contratante',
                        'status' => 'pending',
                    ]);
                }
            }

            return $contract;
        });

        return response()->json([
            'message' => 'Contrato criado com sucesso!',
            'data' => $contract->load(['client:id,name', 'signers', 'cashbookCategory:id,name,color', 'cashbookSubcategory:id,name,color']),
        ], 201);
    }

    /**
     * Update an existing contract.
     * PUT /api/v1/contracts/{id}
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $contract = Contract::where('company_id', $company->id)->findOrFail($id);

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'client_id' => ['nullable'],
            'cashbook_category_id' => ['nullable', 'integer'],
            'cashbook_subcategory_id' => ['nullable', 'integer'],
            'content' => ['nullable', 'string'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'auto_renew' => ['nullable', 'boolean'],
            'auto_generate_billing' => ['nullable', 'boolean'],
            'billing_type' => ['nullable', Rule::in(['none', 'invoice', 'recurring_invoice'])],
            'billing_frequency_id' => ['nullable', 'integer', 'between:1,12'],
            'status' => ['nullable', Rule::in([
                Contract::STATUS_DRAFT,
                Contract::STATUS_PENDING_SIGNATURE,
                Contract::STATUS_PARTIALLY_SIGNED,
                Contract::STATUS_SIGNED,
                Contract::STATUS_CANCELLED,
                Contract::STATUS_EXPIRED,
            ])],
            'notes' => ['nullable', 'string'],
            'signers' => ['nullable', 'array'],
            'signers.*.full_name' => ['required_with:signers', 'string', 'max:160'],
            'signers.*.email' => ['required_with:signers', 'email', 'max:160'],
            'signers.*.phone' => ['nullable', 'string', 'max:40'],
            'signers.*.cpf_cnpj' => ['nullable', 'string', 'max:30'],
            'signers.*.role' => ['nullable', 'string', 'max:40'],
        ]);

        if (array_key_exists('client_id', $validated)) {
            $validated['client_id'] = $this->resolveClientId($company, $validated['client_id']);
        }

        DB::transaction(function () use ($contract, $validated) {
            $signers = $validated['signers'] ?? null;
            unset($validated['signers']);

            $contract->fill($validated);
            $contract->save();

            if ($contract->source_type === 'editor' && array_key_exists('content', $validated)) {
                $this->contractService->buildAndStorePdfFromHtml($contract);
            }

            if (is_array($signers)) {
                $contract->signers()->delete();
                foreach ($signers as $s) {
                    if (empty($s['full_name']) || empty($s['email'])) {
                        continue;
                    }
                    ContractSigner::create([
                        'contract_id' => $contract->id,
                        'full_name' => trim((string) $s['full_name']),
                        'email' => trim((string) $s['email']),
                        'phone' => isset($s['phone']) ? trim((string) $s['phone']) : null,
                        'cpf_cnpj' => isset($s['cpf_cnpj']) ? trim((string) $s['cpf_cnpj']) : null,
                        'role' => $s['role'] ?? 'contratante',
                        'status' => 'pending',
                    ]);
                }
            }
        });

        return response()->json([
            'message' => 'Contrato atualizado com sucesso!',
            'data' => $contract->fresh()->load(['client:id,name', 'signers', 'cashbookCategory:id,name,color', 'cashbookSubcategory:id,name,color']),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $contract = Contract::where('company_id', $company->id)->findOrFail($id);
        $contract->delete();

        return response()->json(['message' => 'Contrato removido com sucesso.']);
    }

    /**
     * Live PDF preview before saving or sending.
     * POST /api/v1/contracts/preview_pdf
     */
    public function previewPdf(Request $request)
    {
        $company = $this->resolveCompany($request);
        $clientId = $this->resolveClientId($company, $request->input('client_id'));
        $client = $clientId ? Client::where('company_id', $company->id)->find($clientId) : null;

        $title = (string) $request->input('title', 'Pré-visualização de Contrato');
        $rawContent = (string) $request->input('content', '<p>Sem conteúdo.</p>');

        $interpolated = $this->contractService->interpolateContent($rawContent, $company, $client, [
            'number' => (string) $request->input('number', 'PRÉVIA'),
            'title' => $title,
            'value' => $request->input('value', 0),
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
        ]);

        $binary = $this->contractService->renderHtmlToPdfBinary($company, $title, 'PRÉVIA', $interpolated);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="preview_contrato.pdf"',
        ]);
    }

    /**
     * Duplicate / Renew a contract as a new draft.
     * POST /api/v1/contracts/{id}/duplicate
     */
    public function duplicate(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $source = Contract::where('company_id', $company->id)->with('signers')->findOrFail($id);

        $copy = DB::transaction(function () use ($company, $request, $source) {
            $newNumber = $this->contractService->generateNextNumber($company);
            $copy = Contract::create([
                'company_id' => $company->id,
                'user_id' => $request->user()?->id ?? $source->user_id,
                'client_id' => $source->client_id,
                'template_id' => $source->template_id,
                'cashbook_category_id' => $source->cashbook_category_id,
                'cashbook_subcategory_id' => $source->cashbook_subcategory_id,
                'number' => $newNumber,
                'title' => $source->title . ' (Cópia)',
                'content' => $source->content,
                'status' => Contract::STATUS_DRAFT,
                'value' => $source->value,
                'start_date' => now()->format('Y-m-d'),
                'end_date' => $source->end_date,
                'auto_renew' => $source->auto_renew,
                'auto_generate_billing' => $source->auto_generate_billing,
                'billing_type' => $source->billing_type,
                'billing_frequency_id' => $source->billing_frequency_id,
                'source_type' => 'editor',
                'notes' => $source->notes,
            ]);

            if ($source->original_pdf_path && file_exists($source->original_pdf_path)) {
                $dir = storage_path('app/contracts/company_' . $company->id);
                if (! File::exists($dir)) {
                    File::makeDirectory($dir, 0750, true);
                }
                $dest = $dir . '/contract_' . $copy->id . '_original.pdf';
                copy($source->original_pdf_path, $dest);
                $copy->original_pdf_path = $dest;
                $copy->save();
            } else {
                $this->contractService->buildAndStorePdfFromHtml($copy);
            }

            foreach ($source->signers as $s) {
                ContractSigner::create([
                    'contract_id' => $copy->id,
                    'full_name' => $s->full_name,
                    'email' => $s->email,
                    'phone' => $s->phone,
                    'cpf_cnpj' => $s->cpf_cnpj,
                    'role' => $s->role,
                    'status' => 'pending',
                ]);
            }

            return $copy;
        });

        return response()->json([
            'message' => 'Contrato duplicado com sucesso!',
            'data' => $copy->load(['client:id,name', 'signers', 'cashbookCategory:id,name,color', 'cashbookSubcategory:id,name,color']),
        ], 201);
    }

    /**
     * Cancel contract (and cancel document in Assinafy if pending).
     * POST /api/v1/contracts/{id}/cancel
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $contract = Contract::where('company_id', $company->id)->findOrFail($id);

        if ($contract->assinafy_document_id && $contract->status !== Contract::STATUS_SIGNED) {
            try {
                $setting = AssinafySetting::where('company_id', $company->id)->first();
                if ($setting) {
                    AssinafyApi::fromSetting($setting)->cancelDocument($contract->assinafy_document_id);
                }
            } catch (\Throwable $e) {
                // Continue local cancellation even if remote already cancelled
            }
        }

        $contract->status = Contract::STATUS_CANCELLED;
        $contract->save();

        return response()->json([
            'message' => 'Contrato cancelado.',
            'data' => $contract->load(['client:id,name', 'signers']),
        ]);
    }

    /**
     * Generate Invoice or RecurringInvoice from this contract.
     * POST /api/v1/contracts/{id}/generate_billing
     */
    public function generateBilling(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $contract = Contract::where('company_id', $company->id)->with('client')->findOrFail($id);

        $validated = $request->validate([
            'type' => ['required', Rule::in(['invoice', 'recurring_invoice'])],
            'frequency_id' => ['nullable', 'integer', 'between:1,12'],
        ]);

        try {
            $result = $this->contractService->generateBillingForContract(
                $contract,
                $validated['type'],
                $validated['frequency_id'] ?? null
            );

            return response()->json([
                'message' => $validated['type'] === 'recurring_invoice'
                    ? 'Fatura Recorrente gerada com sucesso a partir do contrato!'
                    : 'Fatura gerada com sucesso a partir do contrato!',
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Send contract signing link via WhatsApp (Evolution/Meta).
     * POST /api/v1/contracts/{id}/send_whatsapp
     */
    public function sendWhatsApp(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $contract = Contract::where('company_id', $company->id)->with(['signers', 'client.contacts'])->findOrFail($id);

        if (! $contract->signing_url) {
            return response()->json(['message' => 'Envie o contrato para a Assinafy primeiro para gerar o link de assinatura.'], 422);
        }

        $wa = new WhatsAppService($company);
        if (! $wa->isEnabled() || ! $wa->getDriver()) {
            return response()->json(['message' => 'Integração de WhatsApp não está configurada/habilitada para esta empresa.'], 422);
        }

        $sentCount = 0;
        $errors = [];

        foreach ($contract->signers as $signer) {
            $phone = preg_replace('/\D/', '', (string) ($signer->phone ?: ''));
            if ($phone === '' && $contract->client) {
                $phone = preg_replace('/\D/', '', (string) ($contract->client->primary_contact()->first()?->phone ?: $contract->client->phone));
            }
            if ($phone === '') {
                continue;
            }
            if (strlen($phone) <= 11 && ! str_starts_with($phone, '55')) {
                $phone = '55' . $phone;
            }

            $link = $signer->signing_url ?: $contract->signing_url;
            $companyName = $company->settings->name ?? ($company->name ?? 'GestoreMio');
            $msg = "Olá *{$signer->full_name}*! Você recebeu o contrato *{$contract->title}* ({$contract->number}) de *{$companyName}* para assinatura eletrônica.\n\nAcesse o link abaixo para assinar:\n{$link}";

            try {
                $res = $wa->getDriver()->sendTextMessage($phone, $msg);
                if (! empty($res['success']) || empty($res['error'])) {
                    $sentCount++;
                } else {
                    $errors[] = $res['error'];
                }
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }

        if ($sentCount === 0) {
            return response()->json([
                'message' => ! empty($errors)
                    ? ('Falha ao enviar WhatsApp: ' . $errors[0])
                    : 'Nenhum signatário possui telefone/WhatsApp cadastrado.',
            ], 422);
        }

        return response()->json([
            'message' => "Link de assinatura enviado via WhatsApp para {$sentCount} signatário(s)!",
            'sent_count' => $sentCount,
        ]);
    }

    public function sendToAssinafy(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $contract = Contract::where('company_id', $company->id)->findOrFail($id);

        try {
            $updated = $this->contractService->sendToAssinafy(
                $contract,
                $request->input('method'),
                $request->input('message')
            );

            return response()->json([
                'message' => 'Contrato enviado para assinatura na Assinafy!',
                'data' => $updated,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function syncAssinafy(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $contract = Contract::where('company_id', $company->id)->findOrFail($id);

        try {
            $updated = $this->contractService->syncFromAssinafy($contract);

            return response()->json([
                'message' => 'Status sincronizado com a Assinafy!',
                'data' => $updated,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function downloadPdf(Request $request, int $id)
    {
        $company = $this->resolveCompany($request);
        $contract = Contract::where('company_id', $company->id)->findOrFail($id);

        $type = $request->input('type', 'signed');
        $path = ($type === 'signed' && $contract->signed_pdf_path && file_exists($contract->signed_pdf_path))
            ? $contract->signed_pdf_path
            : $contract->original_pdf_path;

        if (! $path || ! file_exists($path)) {
            $path = $this->contractService->buildAndStorePdfFromHtml($contract);
        }

        $filename = preg_replace('/[^A-Za-z0-9_-]/', '_', $contract->number ?: ('contrato_' . $contract->id))
            . ($type === 'signed' && $contract->signed_pdf_path ? '_assinado' : '')
            . '.pdf';

        return response()->download($path, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function indexTemplates(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $this->contractService->ensureDefaultTemplates($company, $request->user()?->id);

        $templates = ContractTemplate::where('company_id', $company->id)
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $templates]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'category' => ['nullable', 'string', 'max:80'],
            'content' => ['required', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $tpl = ContractTemplate::create([
            'company_id' => $company->id,
            'user_id' => $request->user()?->id,
            'name' => trim($validated['name']),
            'category' => isset($validated['category']) ? trim((string) $validated['category']) : null,
            'content' => $validated['content'],
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'message' => 'Modelo de contrato criado!',
            'data' => $tpl,
        ], 201);
    }

    public function updateTemplate(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $tpl = ContractTemplate::where('company_id', $company->id)->findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'category' => ['nullable', 'string', 'max:80'],
            'content' => ['sometimes', 'required', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $tpl->fill($validated);
        $tpl->save();

        return response()->json([
            'message' => 'Modelo atualizado!',
            'data' => $tpl,
        ]);
    }

    public function destroyTemplate(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $tpl = ContractTemplate::where('company_id', $company->id)->findOrFail($id);
        $tpl->delete();

        return response()->json(['message' => 'Modelo removido.']);
    }
}
