<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Company;
use App\Models\Contract;
use App\Models\ContractSigner;
use App\Models\ContractTemplate;
use App\Services\Contracts\ContractService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;

class ContractController extends BaseController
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
     * List contracts for the company with optional filters.
     * GET /api/v1/contracts
     */
    public function index(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $this->contractService->ensureDefaultTemplates($company, $request->user()?->id);

        $search = trim((string) $request->input('search', ''));
        $status = trim((string) $request->input('status', 'all'));
        $clientId = $request->input('client_id');

        $query = Contract::query()
            ->where('company_id', $company->id)
            ->with([
                'client:id,name',
                'signers',
                'cashbookCategory:id,name,color',
                'cashbookSubcategory:id,name,color',
            ])
            ->orderByDesc('id');

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($clientId) {
            $query->where('client_id', (int) $clientId);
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

        // Status summary counts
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
            'client_id' => ['nullable', 'integer', Rule::exists('clients', 'id')->where('company_id', $company->id)],
            'template_id' => ['nullable', 'integer', Rule::exists('contract_templates', 'id')->where('company_id', $company->id)],
            'cashbook_category_id' => ['nullable', 'integer'],
            'cashbook_subcategory_id' => ['nullable', 'integer'],
            'content' => ['nullable', 'string'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'auto_renew' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string'],
            'pdf_file' => ['nullable', 'file', 'mimes:pdf', 'max:15360'],
            'signers' => ['nullable', 'array'],
            'signers.*.full_name' => ['required_with:signers', 'string', 'max:160'],
            'signers.*.email' => ['required_with:signers', 'email', 'max:160'],
            'signers.*.phone' => ['nullable', 'string', 'max:40'],
            'signers.*.cpf_cnpj' => ['nullable', 'string', 'max:30'],
            'signers.*.role' => ['nullable', 'string', 'max:40'],
        ]);

        // Handle signers passed as JSON string when sent via multipart/form-data
        $signersInput = $validated['signers'] ?? null;
        if ($signersInput === null && is_string($request->input('signers_json'))) {
            $decoded = json_decode($request->input('signers_json'), true);
            if (is_array($decoded)) {
                $signersInput = $decoded;
            }
        }

        $client = ! empty($validated['client_id'])
            ? Client::where('company_id', $company->id)->find($validated['client_id'])
            : null;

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

        $contract = DB::transaction(function () use ($company, $request, $validated, $number, $interpolated, $signersInput) {
            $contract = Contract::create([
                'company_id' => $company->id,
                'user_id' => $request->user()?->id,
                'client_id' => $validated['client_id'] ?? null,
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
     * Update an existing draft contract.
     * PUT /api/v1/contracts/{id}
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $contract = Contract::where('company_id', $company->id)->findOrFail($id);

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'client_id' => ['nullable', 'integer', Rule::exists('clients', 'id')->where('company_id', $company->id)],
            'cashbook_category_id' => ['nullable', 'integer'],
            'cashbook_subcategory_id' => ['nullable', 'integer'],
            'content' => ['nullable', 'string'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'auto_renew' => ['nullable', 'boolean'],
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

    /**
     * Delete a contract.
     * DELETE /api/v1/contracts/{id}
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $contract = Contract::where('company_id', $company->id)->findOrFail($id);
        $contract->delete();

        return response()->json(['message' => 'Contrato removido com sucesso.']);
    }

    /**
     * Send contract to Assinafy for electronic signature.
     * POST /api/v1/contracts/{id}/send_to_assinafy
     */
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
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Sync contract status & download signed PDF from Assinafy.
     * POST /api/v1/contracts/{id}/sync_assinafy
     */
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
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Download original or signed/certificated PDF.
     * GET /api/v1/contracts/{id}/download?type=signed|original
     */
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

    /**
     * List contract templates.
     * GET /api/v1/contract_templates
     */
    public function indexTemplates(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $this->contractService->ensureDefaultTemplates($company, $request->user()?->id);

        $templates = ContractTemplate::where('company_id', $company->id)
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $templates]);
    }

    /**
     * Create a contract template.
     * POST /api/v1/contract_templates
     */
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

    /**
     * Update a contract template.
     * PUT /api/v1/contract_templates/{id}
     */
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

    /**
     * Delete a contract template.
     * DELETE /api/v1/contract_templates/{id}
     */
    public function destroyTemplate(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $tpl = ContractTemplate::where('company_id', $company->id)->findOrFail($id);
        $tpl->delete();

        return response()->json(['message' => 'Modelo removido.']);
    }
}
