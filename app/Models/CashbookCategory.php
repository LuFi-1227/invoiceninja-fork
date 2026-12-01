<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\CashbookCategory
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $user_id
 * @property string $name
 * @property string $type ('income'|'expense'|'both')
 * @property string $color
 * @property string|null $description
 * @property int $sort_order
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 */
class CashbookCategory extends Model
{
    use SoftDeletes;

    public const TYPE_BOTH = 'both';
    public const TYPE_INCOME = 'income';
    public const TYPE_EXPENSE = 'expense';

    protected $table = 'cashbook_categories';

    protected $fillable = [
        'company_id',
        'user_id',
        'name',
        'type',
        'color',
        'description',
        'sort_order',
    ];

    protected $casts = [
        'company_id' => 'integer',
        'user_id' => 'integer',
        'sort_order' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function subcategories(): HasMany
    {
        return $this->hasMany(CashbookSubcategory::class, 'category_id')
            ->orderBy('sort_order')
            ->orderBy('name');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'cashbook_category_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'cashbook_category_id');
    }
}
