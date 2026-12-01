<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssinafySetting extends Model
{
    protected $table = 'assinafy_settings';

    protected $fillable = [
        'company_id',
        'api_key',
        'account_id',
        'webhook_secret',
        'test_mode',
        'default_method',
    ];

    protected $casts = [
        'company_id' => 'integer',
        'test_mode' => 'boolean',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function setApiKeyAttribute(?string $value): void
    {
        $this->attributes['api_key'] = ($value !== null && $value !== '') ? encrypt(trim($value)) : null;
    }

    public function getApiKeyAttribute(?string $value): ?string
    {
        if (! $value) {
            return null;
        }
        try {
            return decrypt($value);
        } catch (\Throwable $e) {
            return $value;
        }
    }

    public function setWebhookSecretAttribute(?string $value): void
    {
        $this->attributes['webhook_secret'] = ($value !== null && $value !== '') ? encrypt(trim($value)) : null;
    }

    public function getWebhookSecretAttribute(?string $value): ?string
    {
        if (! $value) {
            return null;
        }
        try {
            return decrypt($value);
        } catch (\Throwable $e) {
            return $value;
        }
    }
}
