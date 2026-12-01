<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\CashbookSubcategory
 *
 * @property int $id
 * @property int $company_id
 * @property int $category_id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $color
 * @property string|null $description
 * @property int $sort_order
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 */
class CashbookSubcategory extends Model
{
    use SoftDeletes;

    protected $table = 'cashbook_subcategories';

    protected $fillable = [
        'company_id',
        'category_id',
        'user_id',
        'name',
        'color',
        'description',
        'sort_order',
    ];

    protected $casts = [
        'company_id' => 'integer',
        'category_id' => 'integer',
        'user_id' => 'integer',
        'sort_order' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CashbookCategory::class, 'category_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'cashbook_subcategory_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'cashbook_subcategory_id');
    }
}
