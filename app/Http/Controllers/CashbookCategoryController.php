<?php

namespace App\Http\Controllers;

use App\Models\CashbookCategory;
use App\Models\CashbookSubcategory;
use App\Models\Company;
use App\Models\Expense;
use App\Models\Payment;
use App\Services\Cashbook\CashbookCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CashbookCategoryController extends BaseController
{
    public function __construct(private CashbookCategoryService $categoryService)
    {
        parent::__construct();
    }

    /**
     * Safely resolve the active company.
     */
    protected function resolveCompany(Request $request): Company
    {
        $user = $request->user();
        if ($user) {
            try {
                return $user->company();
            } catch (\Throwable $e) {
                // Fallback to relations
            }

            $firstCompany = $user->companies()->first();
            if ($firstCompany) {
                return $firstCompany;
            }
        }

        $first = Company::first();
        if ($first) {
            return $first;
        }

        throw new \Exception('Nenhuma empresa encontrada no sistema.');
    }

    /**
     * List all categories & nested subcategories for the active company.
     * GET /api/v1/cashbook/categories
     */
    public function index(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $userId = $request->user()?->id;

        $tree = $this->categoryService->getCategoriesTree($company, $userId);

        return response()->json([
            'data' => $tree,
        ]);
    }

    /**
     * Create a new cashbook category.
     * POST /api/v1/cashbook/categories
     */
    public function store(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'type' => ['nullable', Rule::in(['income', 'expense', 'both'])],
            'color' => ['nullable', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'subcategories' => ['nullable', 'array'],
            'subcategories.*.name' => ['required_with:subcategories', 'string', 'min:1', 'max:120'],
            'subcategories.*.color' => ['nullable', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            'subcategories.*.description' => ['nullable', 'string', 'max:255'],
        ]);

        $name = trim($validated['name']);
        $exists = CashbookCategory::where('company_id', $company->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => 'Já existe uma categoria com este nome.',
                'errors' => ['name' => ['Já existe uma categoria com este nome.']],
            ], 422);
        }

        $userId = $request->user()?->id;

        $category = DB::transaction(function () use ($company, $userId, $validated, $name) {
            $maxSort = (int) CashbookCategory::where('company_id', $company->id)->max('sort_order');

            $category = CashbookCategory::create([
                'company_id' => $company->id,
                'user_id' => $userId,
                'name' => $name,
                'type' => $validated['type'] ?? CashbookCategory::TYPE_BOTH,
                'color' => $validated['color'] ?? '#6366f1',
                'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
                'sort_order' => $validated['sort_order'] ?? ($maxSort + 10),
            ]);

            if (! empty($validated['subcategories'])) {
                $subOrder = 10;
                $seen = [];
                foreach ($validated['subcategories'] as $sub) {
                    $subName = trim($sub['name']);
                    $key = mb_strtolower($subName);
                    if ($subName === '' || isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;

                    CashbookSubcategory::create([
                        'company_id' => $company->id,
                        'category_id' => $category->id,
                        'user_id' => $userId,
                        'name' => $subName,
                        'color' => $sub['color'] ?? $category->color,
                        'description' => isset($sub['description']) ? trim((string) $sub['description']) : null,
                        'sort_order' => $subOrder,
                    ]);
                    $subOrder += 10;
                }
            }

            return $category->load('subcategories');
        });

        return response()->json([
            'message' => 'Categoria criada com sucesso.',
            'data' => [
                'id' => $category->id,
                'name' => $category->name,
                'type' => $category->type,
                'color' => $category->color,
                'description' => $category->description,
                'sort_order' => $category->sort_order,
                'payments_count' => 0,
                'expenses_count' => 0,
                'total_count' => 0,
                'subcategories' => $category->subcategories->map(fn (CashbookSubcategory $s) => [
                    'id' => $s->id,
                    'category_id' => $s->category_id,
                    'name' => $s->name,
                    'color' => $s->color ?: $category->color,
                    'description' => $s->description,
                    'sort_order' => $s->sort_order,
                    'payments_count' => 0,
                    'expenses_count' => 0,
                    'total_count' => 0,
                ])->values()->all(),
            ],
        ], 201);
    }

    /**
     * Update an existing category.
     * PUT /api/v1/cashbook/categories/{id}
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);

        $category = CashbookCategory::where('company_id', $company->id)->findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:1', 'max:120'],
            'type' => ['sometimes', 'required', Rule::in(['income', 'expense', 'both'])],
            'color' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        if (isset($validated['name'])) {
            $name = trim($validated['name']);
            $exists = CashbookCategory::where('company_id', $company->id)
                ->where('id', '!=', $category->id)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->exists();

            if ($exists) {
                return response()->json([
                    'message' => 'Já existe outra categoria com este nome.',
                    'errors' => ['name' => ['Já existe outra categoria com este nome.']],
                ], 422);
            }
            $validated['name'] = $name;
        }

        if (array_key_exists('description', $validated)) {
            $validated['description'] = $validated['description'] !== null ? trim((string) $validated['description']) : null;
        }

        $category->fill($validated);
        $category->save();

        return response()->json([
            'message' => 'Categoria atualizada com sucesso.',
            'data' => $category->load('subcategories'),
        ]);
    }

    /**
     * Delete a category (soft delete + cleanly unassign transactions).
     * DELETE /api/v1/cashbook/categories/{id}
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $category = CashbookCategory::where('company_id', $company->id)->findOrFail($id);

        DB::transaction(function () use ($company, $category) {
            $subIds = CashbookSubcategory::where('company_id', $company->id)
                ->where('category_id', $category->id)
                ->pluck('id')
                ->all();

            Payment::where('company_id', $company->id)
                ->where('cashbook_category_id', $category->id)
                ->update([
                    'cashbook_category_id' => null,
                    'cashbook_subcategory_id' => null,
                ]);

            Expense::where('company_id', $company->id)
                ->where('cashbook_category_id', $category->id)
                ->update([
                    'cashbook_category_id' => null,
                    'cashbook_subcategory_id' => null,
                ]);

            if (! empty($subIds)) {
                Payment::where('company_id', $company->id)
                    ->whereIn('cashbook_subcategory_id', $subIds)
                    ->update(['cashbook_subcategory_id' => null]);

                Expense::where('company_id', $company->id)
                    ->whereIn('cashbook_subcategory_id', $subIds)
                    ->update(['cashbook_subcategory_id' => null]);

                CashbookSubcategory::where('company_id', $company->id)
                    ->whereIn('id', $subIds)
                    ->delete();
            }

            $category->delete();
        });

        return response()->json([
            'message' => 'Categoria removida com sucesso.',
        ]);
    }

    /**
     * Create a subcategory under a parent category.
     * POST /api/v1/cashbook/categories/{categoryId}/subcategories
     */
    public function storeSubcategory(Request $request, int $categoryId): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $category = CashbookCategory::where('company_id', $company->id)->findOrFail($categoryId);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'color' => ['nullable', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $name = trim($validated['name']);
        $exists = CashbookSubcategory::where('company_id', $company->id)
            ->where('category_id', $category->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => 'Já existe uma subcategoria com este nome nesta categoria.',
                'errors' => ['name' => ['Já existe uma subcategoria com este nome nesta categoria.']],
            ], 422);
        }

        $maxSort = (int) CashbookSubcategory::where('company_id', $company->id)
            ->where('category_id', $category->id)
            ->max('sort_order');

        $sub = CashbookSubcategory::create([
            'company_id' => $company->id,
            'category_id' => $category->id,
            'user_id' => $request->user()?->id,
            'name' => $name,
            'color' => $validated['color'] ?? $category->color,
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'sort_order' => $validated['sort_order'] ?? ($maxSort + 10),
        ]);

        return response()->json([
            'message' => 'Subcategoria criada com sucesso.',
            'data' => [
                'id' => $sub->id,
                'category_id' => $sub->category_id,
                'name' => $sub->name,
                'color' => $sub->color ?: $category->color,
                'description' => $sub->description,
                'sort_order' => $sub->sort_order,
                'payments_count' => 0,
                'expenses_count' => 0,
                'total_count' => 0,
            ],
        ], 201);
    }

    /**
     * Update a subcategory.
     * PUT /api/v1/cashbook/subcategories/{id}
     */
    public function updateSubcategory(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $sub = CashbookSubcategory::where('company_id', $company->id)->findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:1', 'max:120'],
            'category_id' => ['sometimes', 'required', 'integer'],
            'color' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $targetCategoryId = $validated['category_id'] ?? $sub->category_id;
        if ($targetCategoryId !== $sub->category_id) {
            $newCategory = CashbookCategory::where('company_id', $company->id)->findOrFail($targetCategoryId);
            $targetCategoryId = $newCategory->id;
        }

        if (isset($validated['name'])) {
            $name = trim($validated['name']);
            $exists = CashbookSubcategory::where('company_id', $company->id)
                ->where('category_id', $targetCategoryId)
                ->where('id', '!=', $sub->id)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->exists();

            if ($exists) {
                return response()->json([
                    'message' => 'Já existe outra subcategoria com este nome nesta categoria.',
                    'errors' => ['name' => ['Já existe outra subcategoria com este nome nesta categoria.']],
                ], 422);
            }
            $validated['name'] = $name;
        }

        if (array_key_exists('description', $validated)) {
            $validated['description'] = $validated['description'] !== null ? trim((string) $validated['description']) : null;
        }

        DB::transaction(function () use ($company, $sub, $validated, $targetCategoryId) {
            $categoryChanged = $targetCategoryId !== $sub->category_id;

            $sub->fill($validated);
            $sub->category_id = $targetCategoryId;
            $sub->save();

            // Keep existing transactions consistent if the subcategory moved to a new parent category
            if ($categoryChanged) {
                Payment::where('company_id', $company->id)
                    ->where('cashbook_subcategory_id', $sub->id)
                    ->update(['cashbook_category_id' => $targetCategoryId]);

                Expense::where('company_id', $company->id)
                    ->where('cashbook_subcategory_id', $sub->id)
                    ->update(['cashbook_category_id' => $targetCategoryId]);
            }
        });

        return response()->json([
            'message' => 'Subcategoria atualizada com sucesso.',
            'data' => $sub->fresh(),
        ]);
    }

    /**
     * Delete a subcategory (soft delete + unassign subcategory from transactions).
     * DELETE /api/v1/cashbook/subcategories/{id}
     */
    public function destroySubcategory(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $sub = CashbookSubcategory::where('company_id', $company->id)->findOrFail($id);

        DB::transaction(function () use ($company, $sub) {
            Payment::where('company_id', $company->id)
                ->where('cashbook_subcategory_id', $sub->id)
                ->update(['cashbook_subcategory_id' => null]);

            Expense::where('company_id', $company->id)
                ->where('cashbook_subcategory_id', $sub->id)
                ->update(['cashbook_subcategory_id' => null]);

            $sub->delete();
        });

        return response()->json([
            'message' => 'Subcategoria removida com sucesso.',
        ]);
    }
}
