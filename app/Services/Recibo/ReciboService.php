<?php

namespace App\Services\Recibo;

use App\Jobs\Mail\NinjaMailerJob;
use App\Jobs\Mail\NinjaMailerObject;
use App\Mail\Client\ReciboMail;
use App\Models\Company;
use App\Models\CompanyGateway;
use App\Models\Design;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentHash;
use App\Models\User;
use App\Services\Template\TemplateService;
use App\Services\WhatsApp\WhatsAppService;
use App\Utils\Traits\MakesHash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ReciboService
{
    use MakesHash;

    public const ASAAS_GATEWAY_KEY = '07e4d88e0bbf4ad1b7dfeb21434c76b7';
    public const DEFAULT_DESIGN_NAME = 'Recibo Padrão';

    /**
     * Resolve the configured receipt Design for the invoice/company, or create the default one.
     */
    public function getOrCreateDefaultDesign(Invoice $invoice): Design
    {
        $company = $invoice->company;
        $designId = $invoice->client
            ? $invoice->client->getSetting('payment_receipt_design_id')
            : ($company->settings->payment_receipt_design_id ?? '');

        if (!empty($designId)) {
            $decodedId = $this->decodePrimaryKey($designId);
            if ($decodedId) {
                $design = Design::withTrashed()->find($decodedId);
                if ($design) {
                    $this->upgradeDefaultDesignIfNeeded($design);
                    return $design;
                }
            }
        }

        $existing = Design::where('company_id', $company->id)
            ->where('is_template', true)
            ->where('entities', 'payment')
            ->where('is_deleted', false)
            ->first();

        if ($existing) {
            $this->upgradeDefaultDesignIfNeeded($existing);
            $this->ensureCompanySettingDesign($company, $existing);
            return $existing;
        }

        $design = new Design();
        $design->company_id = $company->id;
        $design->user_id = $company->owner()?->id ?? 1;
        $design->name = self::DEFAULT_DESIGN_NAME;
        $design->is_custom = true;
        $design->is_active = true;
        $design->is_template = true;
        $design->entities = 'payment';
        $design->design = self::defaultDesignObject();
        $design->save();

        $this->ensureCompanySettingDesign($company, $design);

        return $design;
    }

    /**
     * Upgrade older default receipt design records missing the <ninja> Twig block wrapper.
     */
    private function upgradeDefaultDesignIfNeeded(Design $design): void
    {
        if (
            $design->name === self::DEFAULT_DESIGN_NAME
            && is_object($design->design)
            && (
                !str_contains((string) ($design->design->body ?? ''), '<ninja>')
                || str_contains((string) ($design->design->body ?? ''), '|raw')
                || str_contains((string) ($design->design->body ?? ''), 'src="{{ company.logo }}"')
            )
        ) {
            $design->design = self::defaultDesignObject();
            $design->save();
        }
    }

    /**
     * Set payment_receipt_design_id on company settings if still empty.
     */
    private function ensureCompanySettingDesign(Company $company, Design $design): void
    {
        $settings = $company->settings;
        if (empty($settings->payment_receipt_design_id)) {
            $settings->payment_receipt_design_id = $design->hashed_id;
            $company->settings = $settings;
            $company->saveQuietly();
        }
    }

    /**
     * Generate the PDF bytes for an invoice receipt.
     */
    public function generatePdf(Invoice $invoice, ?Payment $payment = null): string
    {
        $invoice->loadMissing(['client', 'company', 'payments']);
        $company = $invoice->company;

        if (!$payment) {
            $payment = $invoice->payments()
                ->where('is_deleted', false)
                ->latest('id')
                ->first();
        }

        // Fallback transient payment if invoice was marked paid without a persisted payment
        if (!$payment) {
            $payment = new Payment();
            $payment->id = 0;
            $payment->company_id = $company->id;
            $payment->client_id = $invoice->client_id;
            $payment->user_id = $invoice->user_id;
            $payment->number = 'REC-' . ($invoice->number ?: $invoice->id);
            $payment->date = now()->format('Y-m-d');
            $payment->amount = (float) ($invoice->paid_to_date > 0 ? $invoice->paid_to_date : $invoice->amount);
            $payment->applied = $payment->amount;
            $payment->refunded = 0;
            $payment->status_id = Payment::STATUS_COMPLETED;
            $payment->is_manual = true;
            $payment->setRelation('client', $invoice->client);
            $payment->setRelation('company', $company);
            $payment->setRelation('invoices', collect([$this->attachSyntheticPivot($invoice, $payment->amount)]));
            $payment->setRelation('credits', collect([]));
            $payment->setRelation('tags', collect([]));
        } else {
            $payment->loadMissing(['client', 'company', 'invoices', 'credits', 'tags']);
            if ($payment->invoices->isEmpty()) {
                $payment->setRelation('invoices', collect([$this->attachSyntheticPivot($invoice, (float) $payment->amount)]));
            }
        }

        $design = $this->getOrCreateDefaultDesign($invoice);
        $currencyCode = $invoice->client?->currency()?->code ?? $company->currency()->code;

        $ts = (new TemplateService($design))
            ->setCompany($company)
            ->setSettings($invoice->client ? $invoice->client->getMergedSettings() : $company->settings)
            ->setEntity($payment)
            ->addGlobal(['currency_code' => $currencyCode])
            ->build(['payments' => collect([$payment])]);

        return $ts->getPdf();
    }

    /**
     * Attach a synthetic pivot object to an invoice clone when no persisted paymentable exists.
     */
    private function attachSyntheticPivot(Invoice $invoice, float $amount): Invoice
    {
        $clone = clone $invoice;
        $now = now();
        $clone->setRelation('pivot', (object) [
            'amount' => $amount,
            'refunded' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $clone;
    }

    /**
     * Determine whether this invoice should wait for automatic NFS-e emission
     * before sending the receipt (so both are sent together).
     */
    public function shouldWaitForNotaFiscal(Invoice $invoice, ?Payment $payment = null): bool
    {
        $invoice->loadMissing(['client', 'company', 'user', 'assigned_user']);

        if ($invoice->client && method_exists($invoice->client, 'shouldEmitNotaFiscal') && !$invoice->client->shouldEmitNotaFiscal()) {
            return false;
        }

        $user = $invoice->assigned_user
            ?: $invoice->user
            ?: ($invoice->user_id ? User::find($invoice->user_id) : null);

        if ($user && method_exists($user, 'shouldEmitNotaFiscal') && !$user->shouldEmitNotaFiscal()) {
            return false;
        }

        // Check if the payment actually came from Asaas
        $payment = $payment ?: $invoice->payments()->where('is_deleted', false)->latest('id')->first();
        $isAsaasPayment = false;

        if ($payment && $payment->company_gateway_id) {
            $cg = CompanyGateway::find($payment->company_gateway_id);
            if ($cg && $cg->gateway_key === self::ASAAS_GATEWAY_KEY) {
                $isAsaasPayment = true;
                $emitNfe = $cg->getConfigField('emitNfeAutomatically');
                if ($emitNfe === false || $emitNfe === '0' || $emitNfe === 'false') {
                    return false;
                }
            }
        }

        if (!$isAsaasPayment) {
            $hasAsaasHash = PaymentHash::where('invoice_id', $invoice->id)
                ->whereNotNull('data->asaas_payment_id')
                ->exists();

            if (!$hasAsaasHash) {
                return false;
            }

            $asaasGateway = CompanyGateway::where('company_id', $invoice->company_id)
                ->where('gateway_key', self::ASAAS_GATEWAY_KEY)
                ->where('is_deleted', false)
                ->first();

            if (!$asaasGateway) {
                return false;
            }

            $emitNfe = $asaasGateway->getConfigField('emitNfeAutomatically');
            if ($emitNfe === false || $emitNfe === '0' || $emitNfe === 'false') {
                return false;
            }
        }

        return true;
    }

    /**
     * Attach the generated receipt PDF to the invoice documents (idempotent).
     */
    public function attachReciboToInvoice(Invoice $invoice, string $pdfBytes): ?Document
    {
        try {
            $filename = $this->getReceiptFilename($invoice);

            $existing = $invoice->documents()
                ->where('name', $filename)
                ->first();

            if ($existing) {
                return $existing;
            }

            $hash = Str::random(40) . '.pdf';
            $companyId = $invoice->company_id;
            $disk = config('filesystems.default', 'local');
            $storagePath = "documents/{$companyId}/{$hash}";

            Storage::disk($disk)->put($storagePath, $pdfBytes);

            $document = new Document();
            $document->user_id = $invoice->user_id ?: ($invoice->company?->owner()?->id ?? 1);
            $document->company_id = $companyId;
            $document->url = $storagePath;
            $document->name = $filename;
            $document->type = 'pdf';
            $document->disk = $disk;
            $document->hash = $hash;
            $document->size = strlen($pdfBytes);
            $document->is_public = 1;

            $invoice->documents()->save($document);

            return $document;
        } catch (\Throwable $e) {
            Log::error("Failed to attach Recibo PDF to invoice {$invoice->id}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Check if a receipt document has already been generated/attached for this invoice.
     */
    public function hasReceiptDocument(Invoice $invoice): bool
    {
        return $invoice->documents()
            ->where('name', $this->getReceiptFilename($invoice))
            ->exists();
    }

    public function getReceiptFilename(Invoice $invoice): string
    {
        $number = $invoice->number ?: $invoice->id;
        return "Recibo_Fatura_{$number}.pdf";
    }

    /**
     * Send the standalone Receipt to the client via their configured contact_method (Email / WhatsApp).
     */
    public function sendReciboToClient(Invoice $invoice, ?Payment $payment = null, ?string $paymentMethodLabel = null): array
    {
        $invoice->loadMissing(['client', 'company', 'user', 'assigned_user', 'payments']);

        if ($this->hasReceiptDocument($invoice)) {
            Log::info("Recibo already dispatched/attached for invoice {$invoice->number}. Skipping duplicate send.");
            return ['skipped' => true, 'reason' => 'already_sent'];
        }

        $pdfBytes = $this->generatePdf($invoice, $payment);
        $this->attachReciboToInvoice($invoice, $pdfBytes);

        $user = $invoice->assigned_user
            ?: $invoice->user
            ?: ($invoice->user_id ? User::find($invoice->user_id) : null)
            ?: ($invoice->company ? $invoice->company->owner() : null);

        $client = $invoice->client;
        $contactMethod = ($client && $client->hasContactMethod())
            ? $client->contact_method
            : ($user ? ($user->contact_method ?: 'whatsapp_and_email') : 'whatsapp_and_email');
        $method = strtolower(trim((string) $contactMethod));

        $shouldSendEmail = str_contains($method, 'email') || $method === 'both' || $method === 'all' || empty($method);
        $shouldSendWhatsApp = str_contains($method, 'whatsapp') || $method === 'both' || $method === 'all';

        if (!$payment) {
            $payment = $invoice->payments()->where('is_deleted', false)->latest('id')->first();
        }
        $paymentMethod = $paymentMethodLabel ?: ($payment?->translatedType() ?: '');

        $results = [
            'email' => null,
            'whatsapp' => null,
        ];

        if ($shouldSendWhatsApp) {
            try {
                $whatsAppService = new WhatsAppService($invoice->company);
                if ($whatsAppService->isConfigured()) {
                    $results['whatsapp'] = $whatsAppService->sendRecibo($invoice, $pdfBytes, $payment, $paymentMethod);
                    Log::info("Dispatched Recibo via WhatsApp for invoice {$invoice->number}: " . json_encode($results['whatsapp']));
                } else {
                    $results['whatsapp'] = ['success' => false, 'message' => 'WhatsApp not configured'];
                }
            } catch (\Throwable $e) {
                Log::error("Failed to send Recibo via WhatsApp for invoice {$invoice->number}: " . $e->getMessage());
                $results['whatsapp'] = ['success' => false, 'error' => $e->getMessage()];
            }
        }

        if ($shouldSendEmail) {
            try {
                $contact = $client?->contacts()->where('send_email', true)->first()
                    ?: $client?->contacts()->first();

                if ($contact && !empty($contact->email)) {
                    $nmo = new NinjaMailerObject();
                    $nmo->mailable = new ReciboMail($invoice, $pdfBytes, $payment, $paymentMethod);
                    $nmo->to_user = $contact;
                    $nmo->company = $invoice->company;
                    $nmo->settings = $invoice->company->settings;

                    NinjaMailerJob::dispatch($nmo);

                    $results['email'] = ['success' => true, 'recipient' => $contact->email];
                    Log::info("Dispatched Recibo via Email for invoice {$invoice->number} to {$contact->email}");
                } else {
                    $results['email'] = ['success' => false, 'message' => 'Client has no contact email'];
                }
            } catch (\Throwable $e) {
                Log::error("Failed to send Recibo via Email for invoice {$invoice->number}: " . $e->getMessage());
                $results['email'] = ['success' => false, 'error' => $e->getMessage()];
            }
        }

        return $results;
    }

    /**
     * Default configurable Twig/HTML receipt design object.
     */
    public static function defaultDesignObject(): object
    {
        $includes = <<<'HTML'
<style>
  * { box-sizing: border-box; }
  body {
    font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
    color: #1f2937;
    font-size: 13px;
    line-height: 1.5;
    margin: 0;
    padding: 28px 32px;
    background: #ffffff;
  }
  .receipt-container {
    max-width: 800px;
    margin: 0 auto;
  }
  .header-table {
    width: 100%;
    border-collapse: collapse;
    border-bottom: 2px solid #1e3a8a;
    padding-bottom: 16px;
    margin-bottom: 22px;
  }
  .header-table td {
    vertical-align: top;
    padding-bottom: 16px;
  }
  .company-logo {
    max-height: 68px;
    max-width: 190px;
    margin-bottom: 8px;
    display: block;
  }
  .company-name {
    font-size: 18px;
    font-weight: 700;
    color: #111827;
    margin: 0 0 4px 0;
  }
  .company-meta {
    font-size: 11.5px;
    color: #4b5563;
    line-height: 1.45;
  }
  .receipt-title-box {
    text-align: right;
  }
  .receipt-title {
    font-size: 22px;
    font-weight: 800;
    color: #1e3a8a;
    letter-spacing: 0.5px;
    margin: 0 0 6px 0;
    text-transform: uppercase;
  }
  .receipt-badge {
    display: inline-block;
    background: #dcfce7;
    color: #166534;
    font-weight: 700;
    font-size: 11px;
    padding: 3px 10px;
    border-radius: 12px;
    text-transform: uppercase;
    margin-bottom: 8px;
  }
  .receipt-meta-table {
    margin-left: auto;
    font-size: 12px;
    color: #374151;
  }
  .receipt-meta-table td {
    padding: 2px 0 2px 12px;
  }
  .info-box {
    background: #f9fafb;
    border: 1px solid #e5e7eb;
    border-radius: 6px;
    padding: 14px 16px;
    margin-bottom: 22px;
  }
  .info-box-title {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.6px;
    color: #6b7280;
    font-weight: 700;
    margin: 0 0 6px 0;
  }
  .client-name {
    font-size: 14px;
    font-weight: 700;
    color: #111827;
    margin-bottom: 2px;
  }
  .items-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 20px;
  }
  .items-table thead th {
    background: #1e3a8a;
    color: #ffffff;
    font-size: 11.5px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    padding: 10px 12px;
    text-align: left;
  }
  .items-table thead th.right {
    text-align: right;
  }
  .items-table tbody td {
    padding: 10px 12px;
    border-bottom: 1px solid #e5e7eb;
    vertical-align: top;
    font-size: 12.5px;
  }
  .items-table tbody tr:nth-child(even) {
    background: #f9fafb;
  }
  .items-table tbody td.right {
    text-align: right;
    white-space: nowrap;
  }
  .item-name {
    font-weight: 600;
    color: #111827;
  }
  .item-notes {
    font-size: 11.5px;
    color: #6b7280;
    margin-top: 2px;
  }
  .totals-wrapper {
    width: 100%;
    margin-bottom: 28px;
  }
  .totals-table {
    width: 320px;
    margin-left: auto;
    border-collapse: collapse;
  }
  .totals-table td {
    padding: 6px 10px;
    font-size: 13px;
    border-bottom: 1px solid #f3f4f6;
  }
  .totals-table td.label {
    color: #4b5563;
    text-align: left;
  }
  .totals-table td.value {
    color: #111827;
    text-align: right;
    font-weight: 600;
  }
  .totals-table tr.discount td {
    color: #b91c1c;
  }
  .totals-table tr.paid-total td {
    background: #eff6ff;
    color: #1e3a8a;
    font-size: 15px;
    font-weight: 800;
    padding: 10px;
    border-top: 2px solid #1e3a8a;
    border-bottom: 2px solid #1e3a8a;
  }
  .footer-classic {
    margin-top: 32px;
    padding-top: 14px;
    border-top: 1px solid #d1d5db;
    text-align: center;
    font-size: 11.5px;
    color: #6b7280;
    line-height: 1.6;
  }
  .footer-classic strong {
    color: #374151;
  }
</style>
HTML;

        $body = <<<'HTML'
<ninja>
<div class="receipt-container">
  {% set payment = payments|first %}
  {% set inv = payment.invoices|first %}

  <!-- Cabeçalho da Empresa com Logo -->
  <table class="header-table">
    <tr>
      <td style="width: 55%;">
        {% if company.logo %}
          <img class="company-logo" src="$company.logo" alt="{{ company.name }}">
        {% endif %}
        <div class="company-name">{{ company.name }}</div>
        <div class="company-meta">
          {% if company.id_number %}<div>CNPJ/CPF: {{ company.id_number }}</div>{% endif %}
          {% if company.vat_number %}<div>Insc./VAT: {{ company.vat_number }}</div>{% endif %}
          {% if company.address1 %}<div>{{ company.address1 }}{% if company.address2 %}, {{ company.address2 }}{% endif %}</div>{% endif %}
          {% if company.city_state_postal %}<div>{{ company.city_state_postal }}</div>{% endif %}
          {% if company.phone or company.email %}
            <div>
              {% if company.phone %}Tel: {{ company.phone }}{% endif %}
              {% if company.phone and company.email %} &bull; {% endif %}
              {% if company.email %}{{ company.email }}{% endif %}
            </div>
          {% endif %}
        </div>
      </td>
      <td class="receipt-title-box" style="width: 45%;">
        <div class="receipt-title">Recibo de Pagamento</div>
        <div class="receipt-badge">Pago</div>
        <table class="receipt-meta-table">
          {% if payment.number %}
            <tr><td><strong>Recibo Nº:</strong></td><td>{{ payment.number }}</td></tr>
          {% endif %}
          {% if inv.number %}
            <tr><td><strong>Fatura Nº:</strong></td><td>#{{ inv.number }}</td></tr>
          {% endif %}
          <tr><td><strong>Data do Pagamento:</strong></td><td>{{ payment.date }}</td></tr>
          {% if payment.method %}
            <tr><td><strong>Forma de Pagamento:</strong></td><td>{{ payment.method }}</td></tr>
          {% endif %}
          {% if payment.transaction_reference %}
            <tr><td><strong>Referência:</strong></td><td>{{ payment.transaction_reference }}</td></tr>
          {% endif %}
        </table>
      </td>
    </tr>
  </table>

  <!-- Dados do Cliente -->
  <div class="info-box">
    <div class="info-box-title">Recebemos de</div>
    <div class="client-name">{{ payment.client.name }}</div>
    <div class="company-meta">
      {% if payment.client.id_number %}<div>CPF/CNPJ: {{ payment.client.id_number }}</div>{% endif %}
      {% if payment.client.location.address1 %}
        <div>{{ payment.client.location.address1 }}{% if payment.client.location.address2 %}, {{ payment.client.location.address2 }}{% endif %}</div>
      {% endif %}
      {% if payment.client.location.city or payment.client.location.state %}
        <div>{{ payment.client.location.city }}{% if payment.client.location.state %} - {{ payment.client.location.state }}{% endif %}{% if payment.client.location.postal_code %} ({{ payment.client.location.postal_code }}){% endif %}</div>
      {% endif %}
    </div>
  </div>

  <!-- Lista de Itens da Fatura em Tabela -->
  <table class="items-table">
    <thead>
      <tr>
        <th style="width: 50%;">Item / Descrição</th>
        <th class="right" style="width: 12%;">Qtd.</th>
        <th class="right" style="width: 19%;">Valor Unit.</th>
        <th class="right" style="width: 19%;">Total</th>
      </tr>
    </thead>
    <tbody>
      {% if inv.line_items is defined and inv.line_items|length > 0 %}
        {% for item in inv.line_items %}
          <tr>
            <td>
              {% if item.product_key %}<div class="item-name">{{ item.product_key }}</div>{% endif %}
              {% if item.notes %}<div class="item-notes">{{ item.notes }}</div>{% endif %}
            </td>
            <td class="right">{{ item.quantity }}</td>
            <td class="right">{{ item.cost }}</td>
            <td class="right">{{ item.line_total }}</td>
          </tr>
        {% endfor %}
      {% else %}
        <tr>
          <td colspan="4" style="text-align: center; color: #6b7280;">
            Pagamento referente à Fatura #{{ inv.number|default(payment.number) }}
          </td>
        </tr>
      {% endif %}
    </tbody>
  </table>

  <!-- Totais: Valor Total, Valor do Desconto e Valor Pago -->
  <div class="totals-wrapper">
    <table class="totals-table">
      {% if inv %}
        <tr>
          <td class="label">Valor Total da Fatura:</td>
          <td class="value">{{ inv.subtotal }}</td>
        </tr>
        <tr class="discount">
          <td class="label">Valor do Desconto:</td>
          <td class="value">- {{ inv.discount_amount }}</td>
        </tr>
        {% if inv.total_taxes_raw > 0 %}
          <tr>
            <td class="label">Impostos:</td>
            <td class="value">{{ inv.total_taxes }}</td>
          </tr>
        {% endif %}
      {% endif %}
      <tr class="paid-total">
        <td class="label">Valor Pago:</td>
        <td class="value">{{ payment.amount }}</td>
      </tr>
    </table>
  </div>

  <!-- Rodapé Clássico da Empresa -->
  <div class="footer-classic">
    <div><strong>{{ company.name }}</strong></div>
    <div>
      {% if company.address1 %}{{ company.address1 }}{% endif %}
      {% if company.city_state_postal %} &bull; {{ company.city_state_postal }}{% endif %}
    </div>
    <div>
      {% if company.phone %}Tel: {{ company.phone }}{% endif %}
      {% if company.phone and company.email %} &bull; {% endif %}
      {% if company.email %}{{ company.email }}{% endif %}
      {% if company.website %} &bull; {{ company.website }}{% endif %}
    </div>
    <div style="margin-top: 6px;">Obrigado pela preferência! Este recibo comprova a quitação do pagamento acima discriminado.</div>
  </div>
</div>
</ninja>
HTML;

        return (object) [
            'includes' => $includes,
            'header' => '',
            'body' => $body,
            'product' => '',
            'task' => '',
            'footer' => '',
        ];
    }
}
