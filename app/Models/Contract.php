<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contract extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING_SIGNATURE = 'pending_signature';
    public const STATUS_PARTIALLY_SIGNED = 'partially_signed';
    public const STATUS_SIGNED = 'signed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';

    protected $table = 'contracts';

    protected $fillable = [
        'company_id',
        'client_id',
        'user_id',
        'template_id',
        'cashbook_category_id',
        'cashbook_subcategory_id',
        'invoice_id',
        'recurring_invoice_id',
        'number',
        'title',
        'content',
        'status',
        'value',
        'start_date',
        'end_date',
        'auto_renew',
        'auto_generate_billing',
        'billing_type',
        'billing_frequency_id',
        'source_type',
        'original_pdf_path',
        'signed_pdf_path',
        'assinafy_document_id',
        'assinafy_status',
        'signing_url',
        'sent_at',
        'signed_at',
        'notes',
    ];

    protected $casts = [
        'company_id' => 'integer',
        'client_id' => 'integer',
        'user_id' => 'integer',
        'template_id' => 'integer',
        'cashbook_category_id' => 'integer',
        'cashbook_subcategory_id' => 'integer',
        'invoice_id' => 'integer',
        'recurring_invoice_id' => 'integer',
        'value' => 'float',
        'auto_renew' => 'boolean',
        'auto_generate_billing' => 'boolean',
        'billing_frequency_id' => 'integer',
        'sent_at' => 'datetime',
        'signed_at' => 'datetime',
    ];

    protected $appends = [
        'client_hashed_id',
        'invoice_hashed_id',
        'recurring_invoice_hashed_id',
    ];

    public function getClientHashedIdAttribute(): ?string
    {
        return $this->client ? $this->client->hashed_id : null;
    }

    public function getInvoiceHashedIdAttribute(): ?string
    {
        return $this->invoice ? $this->invoice->hashed_id : null;
    }

    public function getRecurringInvoiceHashedIdAttribute(): ?string
    {
        return $this->recurringInvoice ? $this->recurringInvoice->hashed_id : null;
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }

    public function recurringInvoice(): BelongsTo
    {
        return $this->belongsTo(RecurringInvoice::class, 'recurring_invoice_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ContractTemplate::class, 'template_id');
    }

    public function signers(): HasMany
    {
        return $this->hasMany(ContractSigner::class, 'contract_id')->orderBy('id');
    }

    public function cashbookCategory(): BelongsTo
    {
        return $this->belongsTo(CashbookCategory::class, 'cashbook_category_id');
    }

    public function cashbookSubcategory(): BelongsTo
    {
        return $this->belongsTo(CashbookSubcategory::class, 'cashbook_subcategory_id');
    }
}
