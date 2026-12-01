<?php

namespace App\Services\Contracts;

use App\Models\AssinafySetting;
use App\Models\Client;
use App\Models\Company;
use App\Models\Contract;
use App\Models\ContractSigner;
use App\Models\ContractTemplate;
use App\Services\Assinafy\AssinafyApi;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class ContractService
{
    /**
     * Default reusable contract templates seeded per company on first access.
     */
    public const DEFAULT_TEMPLATES = [
        [
            'name' => 'Contrato de Prestação de Serviços',
            'category' => 'Serviços',
            'content' => '<h2 style="text-align:center;">CONTRATO DE PRESTAÇÃO DE SERVIÇOS</h2>
<p><strong>CONTRATANTE:</strong> {{client.name}}, inscrito no CPF/CNPJ sob o nº {{client.cpf_cnpj}}, com endereço em {{client.address}}, e-mail {{client.email}}.</p>
<p><strong>CONTRATADO:</strong> {{company.name}}, doravante denominado simplesmente CONTRATADO.</p>
<h3>1. DO OBJETO</h3>
<p>O presente contrato tem como objeto a prestação de serviços conforme proposta comercial aprovada entre as partes.</p>
<h3>2. DO VALOR E FORMA DE PAGAMENTO</h3>
<p>Pelos serviços prestados, o CONTRATANTE pagará ao CONTRATADO o valor de <strong>{{contract.value}}</strong>, com início de vigência em <strong>{{contract.start_date}}</strong> e término previsto em <strong>{{contract.end_date}}</strong>.</p>
<h3>3. DA VIGÊNCIA E RESCISÃO</h3>
<p>O presente instrumento entra em vigor na data de sua assinatura eletrônica, podendo ser rescindido mediante aviso prévio de 30 (trinta) dias.</p>
<h3>4. DO FORO</h3>
<p>As partes elegem o foro da comarca da sede do CONTRATADO para dirimir quaisquer dúvidas oriundas deste contrato.</p>
<p style="margin-top:24px;">Firmado eletronicamente em {{today}}.</p>',
        ],
        [
            'name' => 'Termo de Confidencialidade (NDA)',
            'category' => 'Jurídico',
            'content' => '<h2 style="text-align:center;">ACORDO DE CONFIDENCIALIDADE E SIGILO (NDA)</h2>
<p>Pelo presente instrumento, <strong>{{client.name}}</strong> (CPF/CNPJ: {{client.cpf_cnpj}}) e <strong>{{company.name}}</strong> comprometem-se a manter em absoluto sigilo todas as informações técnicas, comerciais, financeiras e estratégicas compartilhadas durante a relação comercial.</p>
<p>As obrigações de confidencialidade permanecerão válidas pelo prazo de 5 (cinco) anos após o encerramento da relação entre as partes.</p>
<p style="margin-top:24px;">Firmado eletronicamente em {{today}}.</p>',
        ],
        [
            'name' => 'Contrato de Assinatura / Mensalidade Recorrente',
            'category' => 'Recorrência',
            'content' => '<h2 style="text-align:center;">CONTRATO DE ASSINATURA E LICENCIAMENTO</h2>
<p><strong>CONTRATANTE:</strong> {{client.name}}, CPF/CNPJ {{client.cpf_cnpj}}, e-mail {{client.email}}.</p>
<p><strong>CONTRATADA:</strong> {{company.name}}.</p>
<p><strong>1. OBJETO:</strong> Disponibilização contínua da plataforma e suporte técnico contratados.</p>
<p><strong>2. MENSALIDADE:</strong> O valor mensal acordado é de <strong>{{contract.value}}</strong>, com início em <strong>{{contract.start_date}}</strong>.</p>
<p><strong>3. RENOVAÇÃO:</strong> Renovado automaticamente por períodos sucessivos caso não haja manifestação contrária antes do vencimento do ciclo.</p>
<p style="margin-top:24px;">Firmado eletronicamente em {{today}}.</p>',
        ],
    ];

    public function ensureDefaultTemplates(Company $company, ?int $userId = null): void
    {
        if (ContractTemplate::withTrashed()->where('company_id', $company->id)->exists()) {
            return;
        }

        foreach (self::DEFAULT_TEMPLATES as $tpl) {
            ContractTemplate::create([
                'company_id' => $company->id,
                'user_id' => $userId,
                'name' => $tpl['name'],
                'category' => $tpl['category'],
                'content' => $tpl['content'],
                'is_active' => true,
            ]);
        }
    }

    public function generateNextNumber(Company $company): string
    {
        $count = Contract::withTrashed()->where('company_id', $company->id)->count() + 1;
        return 'CTR-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Interpolate template/contract variables with Client, Company & Contract data.
     */
    public function interpolateContent(string $html, Company $company, ?Client $client, array $contractFields = []): string
    {
        $cpfCnpj = '';
        $address = '';
        $email = '';
        $phone = '';
        $clientName = '';

        if ($client) {
            $clientName = (string) $client->name;
            $cpfCnpj = (string) ($client->custom_value1 ?: ($client->vat_number ?: ($client->id_number ?: 'Não informado')));
            $address = trim(implode(', ', array_filter([
                $client->address1,
                $client->address2,
                $client->city,
                $client->state,
                $client->postal_code,
            ]))) ?: 'Não informado';
            $contact = $client->primary_contact()->first();
            $email = $contact?->email ?: 'Não informado';
            $phone = $contact?->phone ?: ($client->phone ?: 'Não informado');
        }

        $valueFormatted = 'R$ ' . number_format((float) ($contractFields['value'] ?? 0), 2, ',', '.');
        $startFormatted = ! empty($contractFields['start_date']) ? Carbon::parse($contractFields['start_date'])->format('d/m/Y') : date('d/m/Y');
        $endFormatted = ! empty($contractFields['end_date']) ? Carbon::parse($contractFields['end_date'])->format('d/m/Y') : 'Indeterminado';

        $replacements = [
            '{{client.name}}' => e($clientName),
            '{{client.cpf_cnpj}}' => e($cpfCnpj),
            '{{client.address}}' => e($address),
            '{{client.email}}' => e($email),
            '{{client.phone}}' => e($phone),
            '{{company.name}}' => e($company->settings->name ?? ($company->name ?? 'GestoreMio')),
            '{{contract.number}}' => e((string) ($contractFields['number'] ?? '')),
            '{{contract.title}}' => e((string) ($contractFields['title'] ?? '')),
            '{{contract.value}}' => e($valueFormatted),
            '{{contract.start_date}}' => e($startFormatted),
            '{{contract.end_date}}' => e($endFormatted),
            '{{today}}' => date('d/m/Y'),
        ];

        return strtr($html, $replacements);
    }

    /**
     * Render Contract HTML into a PDF binary (reused for preview and persisted files).
     */
    public function renderHtmlToPdfBinary(Company $company, string $title, string $number, string $bodyHtml): string
    {
        $companyName = e($company->settings->name ?? ($company->name ?? 'GestoreMio'));
        $safeTitle = e($title ?: 'Contrato');
        $safeNumber = e($number ?: 'RASCUNHO');
        $safeBody = $bodyHtml ?: '<p>Contrato sem conteúdo.</p>';

        $fullHtml = <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>{$safeTitle}</title>
<style>
  @page { size: A4 portrait; margin: 20mm 18mm; }
  body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: 12px; line-height: 1.55; color: #1e293b; }
  .doc-header { border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 20px; }
  .doc-company { font-size: 14px; font-weight: bold; color: #0f172a; }
  .doc-meta { font-size: 10px; color: #64748b; margin-top: 2px; }
  h1, h2, h3 { color: #0f172a; margin-top: 14px; margin-bottom: 6px; }
  p { margin: 6px 0; text-align: justify; }
  .doc-footer { margin-top: 32px; border-top: 1px solid #cbd5e1; padding-top: 8px; font-size: 9px; color: #64748b; text-align: center; }
</style>
</head>
<body>
  <div class="doc-header">
    <div class="doc-company">{$companyName}</div>
    <div class="doc-meta">Contrato {$safeNumber} &bull; {$safeTitle}</div>
  </div>
  <div class="doc-body">{$safeBody}</div>
  <div class="doc-footer">Documento gerado pelo sistema {$companyName} para assinatura eletrônica via Assinafy</div>
</body>
</html>
HTML;

        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($fullHtml);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * Render Contract HTML into a clean PDF binary and store it under storage/app/contracts/.
     */
    public function buildAndStorePdfFromHtml(Contract $contract): string
    {
        $binary = $this->renderHtmlToPdfBinary(
            $contract->company,
            $contract->title,
            $contract->number ?: ('#' . $contract->id),
            $contract->content ?: '<p>Contrato sem conteúdo.</p>'
        );

        $dir = storage_path('app/contracts/company_' . $contract->company_id);
        if (! File::exists($dir)) {
            File::makeDirectory($dir, 0750, true);
        }

        $path = $dir . '/contract_' . $contract->id . '_original.pdf';
        file_put_contents($path, $binary);

        $contract->original_pdf_path = $path;
        $contract->save();

        return $path;
    }

    /**
     * Send contract PDF & signers to Assinafy API and request signature.
     */
    public function sendToAssinafy(Contract $contract, ?string $method = null, ?string $message = null): Contract
    {
        $setting = AssinafySetting::where('company_id', $contract->company_id)->first();
        if (! $setting) {
            throw new \RuntimeException('Configurações da Assinafy não encontradas para esta empresa.');
        }

        $api = AssinafyApi::fromSetting($setting);
        if (! $api->isConfigured()) {
            throw new \RuntimeException('API Key e Account ID da Assinafy ainda não estão configurados.');
        }

        $signers = $contract->signers()->get();
        if ($signers->isEmpty()) {
            throw new \RuntimeException('Adicione pelo menos um signatário (nome e e-mail) antes de enviar para assinatura.');
        }

        // Ensure PDF exists on disk
        if (! $contract->original_pdf_path || ! file_exists($contract->original_pdf_path)) {
            $this->buildAndStorePdfFromHtml($contract);
            $contract->refresh();
        }

        $pdfBinary = file_get_contents($contract->original_pdf_path);
        $safeFilename = preg_replace('/[^A-Za-z0-9_-]/', '_', $contract->number ?: ('contrato_' . $contract->id)) . '.pdf';

        // 1. Upload document to Assinafy
        $docRes = $api->uploadDocument($pdfBinary, $safeFilename);
        $documentId = (string) ($docRes['id'] ?? '');
        if ($documentId === '') {
            throw new \RuntimeException('Assinafy não retornou o ID do documento enviado.');
        }

        // 2. Register/find signers in Assinafy
        $signerIds = [];
        foreach ($signers as $signer) {
            $sRes = $api->createOrFindSigner($signer->full_name, $signer->email, $signer->phone, $signer->cpf_cnpj);
            $sId = (string) ($sRes['id'] ?? '');
            if ($sId === '') {
                throw new \RuntimeException("Assinafy não retornou ID para o signatário {$signer->email}.");
            }
            $signer->assinafy_signer_id = $sId;
            $signer->save();
            $signerIds[] = $sId;
        }

        // 3. Create assignment (request signature)
        $assignMethod = $method ?: ($setting->default_method ?: 'virtual');
        $assignRes = $api->createAssignment($documentId, $signerIds, $assignMethod, $message);

        $signingUrls = $assignRes['signing_urls'] ?? [];
        $firstUrl = null;

        foreach ($signingUrls as $entry) {
            $sId = (string) ($entry['signer_id'] ?? '');
            $url = (string) ($entry['url'] ?? '');
            if ($url !== '' && $firstUrl === null) {
                $firstUrl = $url;
            }
            if ($sId !== '' && $url !== '') {
                ContractSigner::where('contract_id', $contract->id)
                    ->where('assinafy_signer_id', $sId)
                    ->update(['signing_url' => $url]);
            }
        }

        if (! $firstUrl && ! empty($docRes['signing_url'])) {
            $firstUrl = (string) $docRes['signing_url'];
        }

        $contract->assinafy_document_id = $documentId;
        $contract->assinafy_status = (string) ($docRes['status'] ?? 'pending_signature');
        $contract->signing_url = $firstUrl;
        $contract->status = Contract::STATUS_PENDING_SIGNATURE;
        $contract->sent_at = now();
        $contract->save();

        return $contract->load(['client:id,name', 'signers']);
    }

    /**
     * Sync contract status & download certificated PDF if ready from Assinafy.
     */
    public function syncFromAssinafy(Contract $contract): Contract
    {
        if (! $contract->assinafy_document_id) {
            throw new \RuntimeException('Este contrato ainda não foi enviado para a Assinafy.');
        }

        $setting = AssinafySetting::where('company_id', $contract->company_id)->first();
        if (! $setting) {
            throw new \RuntimeException('Configurações da Assinafy não encontradas.');
        }

        $api = AssinafyApi::fromSetting($setting);
        $doc = $api->getDocument($contract->assinafy_document_id);

        $remoteStatus = strtolower((string) ($doc['status'] ?? ''));
        $contract->assinafy_status = $remoteStatus ?: $contract->assinafy_status;

        if (in_array($remoteStatus, ['certificated', 'ready', 'signed', 'completed'], true)) {
            $contract->status = Contract::STATUS_SIGNED;
            if (! $contract->signed_at) {
                $contract->signed_at = now();
            }
            $contract->signers()->update([
                'status' => 'signed',
                'signed_at' => now(),
            ]);

            $this->downloadAndStoreSignedPdf($contract, $api);

            if ($contract->auto_generate_billing && $contract->billing_type !== 'none') {
                try {
                    $this->generateBillingForContract($contract);
                } catch (\Throwable $be) {
                    Log::warning("ContractService auto billing failed for contract {$contract->id}: " . $be->getMessage());
                }
            }
        } elseif (in_array($remoteStatus, ['declined', 'rejected', 'cancelled'], true)) {
            $contract->status = Contract::STATUS_CANCELLED;
        }

        $contract->save();

        return $contract->load(['client:id,name', 'signers', 'cashbookCategory:id,name,color', 'cashbookSubcategory:id,name,color']);
    }

    /**
     * Generate an Invoice or RecurringInvoice linked to this contract,
     * cascading client, amount, dates, and cashbook_category_id / cashbook_subcategory_id.
     *
     * @return array{type: string, id: int, hashed_id: string, number: string|null}
     */
    public function generateBillingForContract(Contract $contract, ?string $type = null, ?int $frequencyId = null): array
    {
        if (! $contract->client_id || ! $contract->client) {
            throw new \RuntimeException('Vincule um cliente ao contrato antes de gerar uma fatura ou recorrência.');
        }

        $billingType = $type ?: ($contract->billing_type !== 'none' ? $contract->billing_type : 'invoice');
        $company = $contract->company;
        $client = $contract->client;
        $userId = $contract->user_id ?: ($company->owner()?->id ?? 1);

        $lineItem = (object) [
            'product_key' => $contract->number ?: 'CONTRATO',
            'notes' => $contract->title,
            'cost' => (float) $contract->value,
            'quantity' => 1,
            'tax_name1' => '',
            'tax_rate1' => 0,
            'tax_name2' => '',
            'tax_rate2' => 0,
            'tax_name3' => '',
            'tax_rate3' => 0,
            'discount' => 0,
            'type_id' => '1',
        ];

        if ($billingType === 'recurring_invoice') {
            if ($contract->recurring_invoice_id) {
                $existing = \App\Models\RecurringInvoice::find($contract->recurring_invoice_id);
                if ($existing && ! $existing->is_deleted) {
                    return [
                        'type' => 'recurring_invoice',
                        'id' => $existing->id,
                        'hashed_id' => $existing->hashed_id,
                        'number' => $existing->number,
                    ];
                }
            }

            $rec = \App\Factory\RecurringInvoiceFactory::create($company->id, $userId);
            $rec->client_id = $client->id;
            $rec->frequency_id = $frequencyId ?: ($contract->billing_frequency_id ?: \App\Models\RecurringInvoice::FREQUENCY_MONTHLY);
            $rec->next_send_date = $contract->start_date ?: now()->format('Y-m-d');
            $rec->next_send_date_client = $rec->next_send_date;
            $rec->remaining_cycles = -1;
            $rec->line_items = [$lineItem];
            $rec->public_notes = "Gerado automaticamente a partir do Contrato {$contract->number} - {$contract->title}";
            $rec->cashbook_category_id = $contract->cashbook_category_id;
            $rec->cashbook_subcategory_id = $contract->cashbook_subcategory_id;
            $rec = $rec->calc()->getRecurringInvoice();
            $rec->status_id = \App\Models\RecurringInvoice::STATUS_ACTIVE;
            $rec->save();

            $contract->recurring_invoice_id = $rec->id;
            $contract->billing_type = 'recurring_invoice';
            $contract->save();

            return [
                'type' => 'recurring_invoice',
                'id' => $rec->id,
                'hashed_id' => $rec->hashed_id,
                'number' => $rec->number,
            ];
        }

        if ($contract->invoice_id) {
            $existingInv = \App\Models\Invoice::find($contract->invoice_id);
            if ($existingInv && ! $existingInv->is_deleted) {
                return [
                    'type' => 'invoice',
                    'id' => $existingInv->id,
                    'hashed_id' => $existingInv->hashed_id,
                    'number' => $existingInv->number,
                ];
            }
        }

        $inv = \App\Factory\InvoiceFactory::create($company->id, $userId);
        $inv->client_id = $client->id;
        $inv->date = $contract->start_date ?: now()->format('Y-m-d');
        $inv->due_date = now()->addDays(5)->format('Y-m-d');
        $inv->line_items = [$lineItem];
        $inv->public_notes = "Gerado automaticamente a partir do Contrato {$contract->number} - {$contract->title}";
        $inv->cashbook_category_id = $contract->cashbook_category_id;
        $inv->cashbook_subcategory_id = $contract->cashbook_subcategory_id;
        $inv = $inv->calc()->getInvoice();
        $inv->status_id = \App\Models\Invoice::STATUS_SENT;
        $inv->save();

        $contract->invoice_id = $inv->id;
        $contract->billing_type = 'invoice';
        $contract->save();

        return [
            'type' => 'invoice',
            'id' => $inv->id,
            'hashed_id' => $inv->hashed_id,
            'number' => $inv->number,
        ];
    }

    public function downloadAndStoreSignedPdf(Contract $contract, AssinafyApi $api): ?string
    {
        if (! $contract->assinafy_document_id) {
            return null;
        }

        try {
            $binary = $api->downloadArtifact($contract->assinafy_document_id, 'certificated');
            $dir = storage_path('app/contracts/company_' . $contract->company_id);
            if (! File::exists($dir)) {
                File::makeDirectory($dir, 0750, true);
            }
            $path = $dir . '/contract_' . $contract->id . '_signed.pdf';
            file_put_contents($path, $binary);

            $contract->signed_pdf_path = $path;
            $contract->save();

            return $path;
        } catch (\Throwable $e) {
            Log::warning("ContractService downloadAndStoreSignedPdf failed for contract {$contract->id}: " . $e->getMessage());
            return null;
        }
    }
}
