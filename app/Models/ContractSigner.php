<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractSigner extends Model
{
    protected $table = 'contract_signers';

    protected $fillable = [
        'contract_id',
        'full_name',
        'email',
        'phone',
        'cpf_cnpj',
        'role',
        'assinafy_signer_id',
        'signing_url',
        'status',
        'signed_at',
    ];

    protected $casts = [
        'contract_id' => 'integer',
        'signed_at' => 'datetime',
    ];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class, 'contract_id');
    }
}
