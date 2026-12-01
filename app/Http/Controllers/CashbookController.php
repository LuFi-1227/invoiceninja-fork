<?php

namespace App\Http\Controllers;

use App\Models\CashbookCategory;
use App\Models\CashbookSubcategory;
use App\Models\Currency;
use App\Models\Expense;
use App\Models\Payment;
use App\Services\Cashbook\CashbookCategoryService;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CashbookController extends BaseController
{
    public function __construct(private CashbookCategoryService $categoryService)
    {
        parent::__construct();
    }

    /**
     * Resolve date boundaries based on period and custom dates.
     */
    protected function resolveDates(Request $request): array
    {
        $period = $request->input('period', '1m');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        if ($period && $period !== 'custom') {
            $today = Carbon::today();
            switch ($period) {
                case '7d':
                    $startDate = $today->copy()->subDays(6)->toDateString();
                    $endDate = $today->toDateString();
                    break;
                case '14d':
                    $startDate = $today->copy()->subDays(13)->toDateString();
                    $endDate = $today->toDateString();
                    break;
                case '1m':
                    $startDate = $today->copy()->subDays(30)->toDateString();
                    $endDate = $today->toDateString();
                    break;
                case '2m':
                    $startDate = $today->copy()->subDays(60)->toDateString();
                    $endDate = $today->toDateString();
                    break;
                case '6m':
                    $startDate = $today->copy()->subDays(180)->toDateString();
                    $endDate = $today->toDateString();
                    break;
                case '1y':
                    $startDate = $today->copy()->subDays(365)->toDateString();
                    $endDate = $today->toDateString();
                    break;
                case 'all':
                    $startDate = null;
                    $endDate = null;
                    break;
            }
        }

        return [$startDate, $endDate, $period];
    }

    /**
     * Safely resolve the active company.
     */
    protected function resolveCompany(Request $request): \App\Models\Company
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

        $first = \App\Models\Company::first();
        if ($first) {
            return $first;
        }

        throw new \Exception('Nenhuma empresa encontrada no sistema.');
    }

    /**
     * Parse filter value which may be null, 'all', 'uncategorized', single numeric ID, or comma-separated IDs.
     *
     * @return array{mode: 'all'|'uncategorized'|'ids', ids: int[], raw: string|null}
     */
    protected function parseHierarchyFilter(?string $raw): array
    {
        $raw = $raw !== null ? trim($raw) : '';
        if ($raw === '' || $raw === 'all') {
            return ['mode' => 'all', 'ids' => [], 'raw' => null];
        }
        if ($raw === 'uncategorized' || $raw === 'none') {
            return ['mode' => 'uncategorized', 'ids' => [], 'raw' => 'uncategorized'];
        }

        $ids = array_values(array_unique(array_filter(
            array_map('intval', explode(',', $raw)),
            fn (int $v) => $v > 0
        )));

        if (empty($ids)) {
            return ['mode' => 'all', 'ids' => [], 'raw' => null];
        }

        return ['mode' => 'ids', 'ids' => $ids, 'raw' => implode(',', $ids)];
    }

    /**
     * Apply category & subcategory filters to an Eloquent query builder (Payment or Expense).
     */
    protected function applyCategoryFilters($query, array $catFilter, array $subFilter): void
    {
        if ($catFilter['mode'] === 'uncategorized') {
            $query->whereNull('cashbook_category_id');
        } elseif ($catFilter['mode'] === 'ids') {
            $query->whereIn('cashbook_category_id', $catFilter['ids']);
        }

        if ($subFilter['mode'] === 'uncategorized') {
            $query->whereNull('cashbook_subcategory_id');
        } elseif ($subFilter['mode'] === 'ids') {
            $query->whereIn('cashbook_subcategory_id', $subFilter['ids']);
        }
    }

    /**
     * Validate and normalize a (category_id, subcategory_id) assignment for a company.
     *
     * @return array{category_id: int|null, subcategory_id: int|null, category: CashbookCategory|null, subcategory: CashbookSubcategory|null, error: string|null}
     */
    protected function resolveValidatedAssignment(\App\Models\Company $company, $categoryId, $subcategoryId): array
    {
        $catId = ($categoryId !== null && $categoryId !== '') ? (int) $categoryId : null;
        $subId = ($subcategoryId !== null && $subcategoryId !== '') ? (int) $subcategoryId : null;

        $category = null;
        $subcategory = null;

        if ($subId !== null) {
            $subcategory = CashbookSubcategory::where('company_id', $company->id)->find($subId);
            if (! $subcategory) {
                return [
                    'category_id' => null,
                    'subcategory_id' => null,
                    'category' => null,
                    'subcategory' => null,
                    'error' => 'Subcategoria selecionada não encontrada para esta empresa.',
                ];
            }

            if ($catId === null) {
                $catId = $subcategory->category_id;
            } elseif ((int) $subcategory->category_id !== $catId) {
                return [
                    'category_id' => null,
                    'subcategory_id' => null,
                    'category' => null,
                    'subcategory' => null,
                    'error' => 'A subcategoria selecionada não pertence à categoria informada.',
                ];
            }
        }

        if ($catId !== null) {
            $category = CashbookCategory::where('company_id', $company->id)->find($catId);
            if (! $category) {
                return [
                    'category_id' => null,
                    'subcategory_id' => null,
                    'category' => null,
                    'subcategory' => null,
                    'error' => 'Categoria selecionada não encontrada para esta empresa.',
                ];
            }
        }

        return [
            'category_id' => $catId,
            'subcategory_id' => $subId,
            'category' => $category,
            'subcategory' => $subcategory,
            'error' => null,
        ];
    }

    /**
     * Fetch raw data, calculate totals, category summaries, and running balance.
     */
    protected function getCashbookData(Request $request): array
    {
        $company = $this->resolveCompany($request);

        // Ensure default categories exist on first access and auto-classify existing uncategorized items
        $seeded = $this->categoryService->ensureDefaultCategoriesForCompany($company, $request->user()?->id);
        if ($seeded) {
            $this->categoryService->autoClassifyCompanyTransactions($company);
        }

        [$startDate, $endDate, $period] = $this->resolveDates($request);
        $search = trim((string) $request->input('search', ''));
        $type = $request->input('type', 'all'); // 'all', 'income', 'expense'

        $catFilter = $this->parseHierarchyFilter($request->input('category_id'));
        $subFilter = $this->parseHierarchyFilter($request->input('subcategory_id'));

        // Obter timezone da empresa para garantir horários locais exatos
        $tz = 'America/Sao_Paulo';
        if ($company) {
            try {
                $tz = $company->timezone()->name ?? 'America/Sao_Paulo';
            } catch (\Throwable $e) {
                $tz = 'America/Sao_Paulo';
            }
        }

        // Função utilitária para converter timestamps (Carbon, Unix timestamp int ou string) para Carbon com timezone
        $resolveCarbon = function ($val) use ($tz) {
            if (empty($val)) {
                return null;
            }
            if ($val instanceof \Carbon\Carbon) {
                return $val->copy()->setTimezone($tz);
            }
            if (is_numeric($val)) {
                return \Carbon\Carbon::createFromTimestamp($val, $tz);
            }
            try {
                return \Carbon\Carbon::parse($val)->setTimezone($tz);
            } catch (\Throwable $e) {
                return null;
            }
        };

        $transactions = [];

        // 1. Ganhos / Entradas (Payments)
        if ($type !== 'expense') {
            $paymentsQuery = Payment::query()
                ->where('company_id', $company->id)
                ->where('is_deleted', false)
                ->whereNotIn('status_id', [Payment::STATUS_CANCELLED, Payment::STATUS_FAILED])
                ->with([
                    'client:id,name',
                    'type:id,name',
                    'cashbookCategory:id,name,color,type',
                    'cashbookSubcategory:id,category_id,name,color',
                ]);

            if ($startDate) {
                $paymentsQuery->where('date', '>=', $startDate);
            }
            if ($endDate) {
                $paymentsQuery->where('date', '<=', $endDate);
            }

            $this->applyCategoryFilters($paymentsQuery, $catFilter, $subFilter);

            if (! empty($search)) {
                $paymentsQuery->where(function ($q) use ($search) {
                    $q->where('number', 'like', "%{$search}%")
                        ->orWhere('transaction_reference', 'like', "%{$search}%")
                        ->orWhere('private_notes', 'like', "%{$search}%")
                        ->orWhereHas('client', function ($cq) use ($search) {
                            $cq->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('cashbookCategory', function ($ccq) use ($search) {
                            $ccq->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('cashbookSubcategory', function ($csq) use ($search) {
                            $csq->where('name', 'like', "%{$search}%");
                        });
                });
            }

            $payments = $paymentsQuery->get();

            foreach ($payments as $payment) {
                $netAmount = (float) ($payment->amount - $payment->refunded);

                // Resolver data e hora de chegada com timezone da empresa
                $createdTz = $resolveCarbon($payment->created_at);
                $date = $payment->date ? substr($payment->date, 0, 10) : ($createdTz ? $createdTz->format('Y-m-d') : date('Y-m-d'));
                $time = $createdTz ? $createdTz->format('H:i:s') : '00:00:00';
                $datetime = $date . ' ' . $time;

                $cbCat = $payment->cashbookCategory;
                $cbSub = $payment->cashbookSubcategory;
                $paymentMethod = $payment->type ? $payment->type->name : 'Pagamento';

                $transactions[] = [
                    'id' => 'income_' . $payment->id,
                    'raw_id' => $payment->id,
                    'type' => 'income',
                    'type_label' => 'Ganho',
                    'date' => $date,
                    'datetime' => $datetime,
                    'time' => substr($time, 0, 5),
                    'created_at' => $createdTz ? $createdTz->toDateTimeString() : $datetime,
                    'amount' => $netAmount,
                    'gross_amount' => (float) $payment->amount,
                    'refunded' => (float) $payment->refunded,
                    'description' => $payment->client ? $payment->client->name : 'Pagamento de Cliente',
                    'entity_name' => $payment->client ? $payment->client->name : 'Cliente Avulso',
                    'category' => $cbCat ? $cbCat->name : $paymentMethod,
                    'payment_method' => $paymentMethod,
                    'cashbook_category_id' => $cbCat ? $cbCat->id : null,
                    'cashbook_category_name' => $cbCat ? $cbCat->name : null,
                    'cashbook_category_color' => $cbCat ? ($cbCat->color ?: '#6366f1') : null,
                    'cashbook_subcategory_id' => $cbSub ? $cbSub->id : null,
                    'cashbook_subcategory_name' => $cbSub ? $cbSub->name : null,
                    'cashbook_subcategory_color' => $cbSub ? ($cbSub->color ?: ($cbCat?->color ?: '#6366f1')) : null,
                    'reference' => $payment->number ?: ($payment->transaction_reference ?: ('#' . $payment->id)),
                    'notes' => $payment->private_notes ?: '',
                    'link' => '/payments/' . $payment->hashed_id . '/edit',
                ];
            }
        }

        // 2. Gastos / Despesas (Expenses)
        if ($type !== 'income') {
            $expensesQuery = Expense::query()
                ->where('company_id', $company->id)
                ->where('is_deleted', false)
                ->with([
                    'vendor:id,name',
                    'category:id,name',
                    'payment_type:id,name',
                    'cashbookCategory:id,name,color,type',
                    'cashbookSubcategory:id,category_id,name,color',
                ]);

            if ($startDate) {
                $expensesQuery->where('date', '>=', $startDate);
            }
            if ($endDate) {
                $expensesQuery->where('date', '<=', $endDate);
            }

            $this->applyCategoryFilters($expensesQuery, $catFilter, $subFilter);

            if (! empty($search)) {
                $expensesQuery->where(function ($q) use ($search) {
                    $q->where('number', 'like', "%{$search}%")
                        ->orWhere('transaction_reference', 'like', "%{$search}%")
                        ->orWhere('public_notes', 'like', "%{$search}%")
                        ->orWhere('private_notes', 'like', "%{$search}%")
                        ->orWhereHas('vendor', function ($vq) use ($search) {
                            $vq->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('category', function ($cq) use ($search) {
                            $cq->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('cashbookCategory', function ($ccq) use ($search) {
                            $ccq->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('cashbookSubcategory', function ($csq) use ($search) {
                            $csq->where('name', 'like', "%{$search}%");
                        });
                });
            }

            $expenses = $expensesQuery->get();

            foreach ($expenses as $expense) {
                $amount = (float) $expense->amount;

                // Resolver data e hora de chegada com timezone da empresa
                $createdTz = $resolveCarbon($expense->created_at);
                $date = $expense->date ? substr($expense->date, 0, 10) : ($expense->payment_date ? substr($expense->payment_date, 0, 10) : ($createdTz ? $createdTz->format('Y-m-d') : date('Y-m-d')));
                $time = $createdTz ? $createdTz->format('H:i:s') : '00:00:00';
                $datetime = $date . ' ' . $time;

                $desc = $expense->vendor ? $expense->vendor->name : ($expense->category ? $expense->category->name : ($expense->public_notes ?: 'Despesa'));
                $legacyMethod = $expense->category ? $expense->category->name : ($expense->payment_type ? $expense->payment_type->name : 'Despesa');

                $cbCat = $expense->cashbookCategory;
                $cbSub = $expense->cashbookSubcategory;

                $transactions[] = [
                    'id' => 'expense_' . $expense->id,
                    'raw_id' => $expense->id,
                    'type' => 'expense',
                    'type_label' => 'Despesa',
                    'date' => $date,
                    'datetime' => $datetime,
                    'time' => substr($time, 0, 5),
                    'created_at' => $createdTz ? $createdTz->toDateTimeString() : $datetime,
                    'amount' => $amount,
                    'gross_amount' => $amount,
                    'refunded' => 0.0,
                    'description' => $desc,
                    'entity_name' => $expense->vendor ? $expense->vendor->name : null,
                    'category' => $cbCat ? $cbCat->name : $legacyMethod,
                    'payment_method' => $legacyMethod,
                    'cashbook_category_id' => $cbCat ? $cbCat->id : null,
                    'cashbook_category_name' => $cbCat ? $cbCat->name : null,
                    'cashbook_category_color' => $cbCat ? ($cbCat->color ?: '#6366f1') : null,
                    'cashbook_subcategory_id' => $cbSub ? $cbSub->id : null,
                    'cashbook_subcategory_name' => $cbSub ? $cbSub->name : null,
                    'cashbook_subcategory_color' => $cbSub ? ($cbSub->color ?: ($cbCat?->color ?: '#6366f1')) : null,
                    'reference' => $expense->number ?: ($expense->transaction_reference ?: ('#' . $expense->id)),
                    'notes' => $expense->public_notes ?: ($expense->private_notes ?: ''),
                    'link' => '/expenses/' . $expense->hashed_id . '/edit',
                ];
            }
        }

        // Ordenar cronologicamente crescente por data e horário exato de chegada para calcular saldo acumulado (running balance)
        usort($transactions, function ($a, $b) {
            $cmp = strcmp($a['datetime'], $b['datetime']);
            if ($cmp === 0) {
                return $a['raw_id'] <=> $b['raw_id'];
            }
            return $cmp;
        });

        $runningBalance = 0.0;
        $totalIncome = 0.0;
        $totalExpense = 0.0;
        $incomeCount = 0;
        $expenseCount = 0;
        $uncategorizedCount = 0;
        $categorySummaryMap = [];

        foreach ($transactions as &$item) {
            if ($item['type'] === 'income') {
                $runningBalance += $item['amount'];
                $totalIncome += $item['amount'];
                $incomeCount++;
            } else {
                $runningBalance -= $item['amount'];
                $totalExpense += $item['amount'];
                $expenseCount++;
            }
            $item['balance'] = round($runningBalance, 2);

            if ($item['cashbook_category_id'] === null) {
                $uncategorizedCount++;
            }

            // Build category & subcategory breakdown summary
            $catKey = $item['cashbook_category_id'] !== null
                ? 'cat_' . $item['cashbook_category_id']
                : 'uncategorized';

            if (! isset($categorySummaryMap[$catKey])) {
                $categorySummaryMap[$catKey] = [
                    'id' => $item['cashbook_category_id'],
                    'key' => $catKey,
                    'name' => $item['cashbook_category_name'] ?? 'Sem categoria',
                    'color' => $item['cashbook_category_color'] ?? '#94a3b8',
                    'income' => 0.0,
                    'expense' => 0.0,
                    'net' => 0.0,
                    'count' => 0,
                    'subcategories' => [],
                ];
            }

            if ($item['type'] === 'income') {
                $categorySummaryMap[$catKey]['income'] += $item['amount'];
                $categorySummaryMap[$catKey]['net'] += $item['amount'];
            } else {
                $categorySummaryMap[$catKey]['expense'] += $item['amount'];
                $categorySummaryMap[$catKey]['net'] -= $item['amount'];
            }
            $categorySummaryMap[$catKey]['count']++;

            $subKey = $item['cashbook_subcategory_id'] !== null
                ? 'sub_' . $item['cashbook_subcategory_id']
                : 'none';

            if (! isset($categorySummaryMap[$catKey]['subcategories'][$subKey])) {
                $categorySummaryMap[$catKey]['subcategories'][$subKey] = [
                    'id' => $item['cashbook_subcategory_id'],
                    'name' => $item['cashbook_subcategory_name'] ?? 'Sem subcategoria',
                    'color' => $item['cashbook_subcategory_color'] ?? $categorySummaryMap[$catKey]['color'],
                    'income' => 0.0,
                    'expense' => 0.0,
                    'net' => 0.0,
                    'count' => 0,
                ];
            }

            if ($item['type'] === 'income') {
                $categorySummaryMap[$catKey]['subcategories'][$subKey]['income'] += $item['amount'];
                $categorySummaryMap[$catKey]['subcategories'][$subKey]['net'] += $item['amount'];
            } else {
                $categorySummaryMap[$catKey]['subcategories'][$subKey]['expense'] += $item['amount'];
                $categorySummaryMap[$catKey]['subcategories'][$subKey]['net'] -= $item['amount'];
            }
            $categorySummaryMap[$catKey]['subcategories'][$subKey]['count']++;
        }
        unset($item);

        // Finalize & sort category breakdown by total volume descending
        $categorySummary = array_values(array_map(function ($entry) {
            $entry['income'] = round($entry['income'], 2);
            $entry['expense'] = round($entry['expense'], 2);
            $entry['net'] = round($entry['net'], 2);
            $entry['volume'] = round($entry['income'] + $entry['expense'], 2);
            $subs = array_values(array_map(function ($s) {
                $s['income'] = round($s['income'], 2);
                $s['expense'] = round($s['expense'], 2);
                $s['net'] = round($s['net'], 2);
                $s['volume'] = round($s['income'] + $s['expense'], 2);
                return $s;
            }, $entry['subcategories']));
            usort($subs, fn ($a, $b) => $b['volume'] <=> $a['volume']);
            $entry['subcategories'] = $subs;
            return $entry;
        }, $categorySummaryMap));

        usort($categorySummary, fn ($a, $b) => $b['volume'] <=> $a['volume']);

        // Resolve human-readable filter labels for export headers
        $filterCategoryLabel = null;
        if ($catFilter['mode'] === 'uncategorized') {
            $filterCategoryLabel = 'Sem categoria';
        } elseif ($catFilter['mode'] === 'ids') {
            $names = CashbookCategory::where('company_id', $company->id)
                ->whereIn('id', $catFilter['ids'])
                ->pluck('name')
                ->all();
            $filterCategoryLabel = ! empty($names) ? implode(', ', $names) : null;
        }

        $filterSubcategoryLabel = null;
        if ($subFilter['mode'] === 'uncategorized') {
            $filterSubcategoryLabel = 'Sem subcategoria';
        } elseif ($subFilter['mode'] === 'ids') {
            $names = CashbookSubcategory::where('company_id', $company->id)
                ->whereIn('id', $subFilter['ids'])
                ->pluck('name')
                ->all();
            $filterSubcategoryLabel = ! empty($names) ? implode(', ', $names) : null;
        }

        // Inverter para apresentação (mais recente primeiro)
        $itemsDescending = array_reverse($transactions);

        $netProfit = $totalIncome - $totalExpense;
        $profitMargin = $totalIncome > 0 ? round(($netProfit / $totalIncome) * 100, 2) : 0;
        $expenseRatio = $totalIncome > 0 ? round(($totalExpense / $totalIncome) * 100, 2) : ($totalExpense > 0 ? 100 : 0);

        $currencyId = $company->settings->currency_id ?? $company->currency_id ?? 20;
        $currency = Currency::find($currencyId) ?: Currency::find(20);

        return [
            'items' => $itemsDescending,
            'items_asc' => $transactions,
            'totals' => [
                'income' => round($totalIncome, 2),
                'expense' => round($totalExpense, 2),
                'net_profit' => round($netProfit, 2),
                'profit_margin' => $profitMargin,
                'expense_ratio' => $expenseRatio,
                'income_count' => $incomeCount,
                'expense_count' => $expenseCount,
                'total_count' => count($transactions),
                'uncategorized_count' => $uncategorizedCount,
            ],
            'category_summary' => $categorySummary,
            'currency' => [
                'code' => $currency->code ?? 'BRL',
                'symbol' => $currency->symbol ?? 'R$',
                'decimal_separator' => $currency->decimal_separator ?? ',',
                'thousand_separator' => $currency->thousand_separator ?? '.',
            ],
            'filters' => [
                'period' => $period,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'search' => $search,
                'type' => $type,
                'category_id' => $catFilter['raw'],
                'subcategory_id' => $subFilter['raw'],
                'category_label' => $filterCategoryLabel,
                'subcategory_label' => $filterSubcategoryLabel,
            ],
            'company_name' => $company->settings->name ?? ($company->name ?? 'GestoreMio'),
        ];
    }

    /**
     * Endpoint API para listagem e estatísticas.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $this->getCashbookData($request);

        return response()->json([
            'data' => $data['items'],
            'meta' => [
                'totals' => $data['totals'],
                'category_summary' => $data['category_summary'],
                'currency' => $data['currency'],
                'filters' => $data['filters'],
                'company_name' => $data['company_name'],
            ],
        ]);
    }

    /**
     * Categorizar uma única transação (ganho/payment ou despesa/expense).
     * PUT /api/v1/cashbook/transactions/{type}/{id}/categorize
     */
    public function categorizeTransaction(Request $request, string $type, int $id): JsonResponse
    {
        if (! in_array($type, ['income', 'expense'], true)) {
            return response()->json([
                'message' => 'Tipo de transação inválido. Use "income" ou "expense".',
            ], 422);
        }

        $company = $this->resolveCompany($request);

        $validated = $request->validate([
            'cashbook_category_id' => ['nullable', 'integer'],
            'cashbook_subcategory_id' => ['nullable', 'integer'],
        ]);

        $assignment = $this->resolveValidatedAssignment(
            $company,
            $validated['cashbook_category_id'] ?? null,
            $validated['cashbook_subcategory_id'] ?? null
        );

        if ($assignment['error'] !== null) {
            return response()->json(['message' => $assignment['error']], 422);
        }

        if ($type === 'income') {
            $updated = Payment::where('company_id', $company->id)
                ->where('id', $id)
                ->where('is_deleted', false)
                ->update([
                    'cashbook_category_id' => $assignment['category_id'],
                    'cashbook_subcategory_id' => $assignment['subcategory_id'],
                ]);
        } else {
            $updated = Expense::where('company_id', $company->id)
                ->where('id', $id)
                ->where('is_deleted', false)
                ->update([
                    'cashbook_category_id' => $assignment['category_id'],
                    'cashbook_subcategory_id' => $assignment['subcategory_id'],
                ]);
        }

        if ($updated === 0) {
            return response()->json([
                'message' => 'Transação não encontrada para esta empresa.',
            ], 404);
        }

        $cat = $assignment['category'];
        $sub = $assignment['subcategory'];

        return response()->json([
            'message' => 'Categoria atualizada com sucesso.',
            'data' => [
                'id' => $type . '_' . $id,
                'raw_id' => $id,
                'type' => $type,
                'cashbook_category_id' => $cat?->id,
                'cashbook_category_name' => $cat?->name,
                'cashbook_category_color' => $cat?->color,
                'cashbook_subcategory_id' => $sub?->id,
                'cashbook_subcategory_name' => $sub?->name,
                'cashbook_subcategory_color' => $sub ? ($sub->color ?: $cat?->color) : null,
            ],
        ]);
    }

    /**
     * Categorizar múltiplas transações em massa.
     * POST /api/v1/cashbook/transactions/bulk_categorize
     */
    public function bulkCategorize(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);

        $validated = $request->validate([
            'transactions' => ['required', 'array', 'min:1'],
            'transactions.*.type' => ['required', 'in:income,expense'],
            'transactions.*.raw_id' => ['required', 'integer', 'min:1'],
            'cashbook_category_id' => ['nullable', 'integer'],
            'cashbook_subcategory_id' => ['nullable', 'integer'],
        ]);

        $assignment = $this->resolveValidatedAssignment(
            $company,
            $validated['cashbook_category_id'] ?? null,
            $validated['cashbook_subcategory_id'] ?? null
        );

        if ($assignment['error'] !== null) {
            return response()->json(['message' => $assignment['error']], 422);
        }

        $paymentIds = [];
        $expenseIds = [];

        foreach ($validated['transactions'] as $tx) {
            if ($tx['type'] === 'income') {
                $paymentIds[] = (int) $tx['raw_id'];
            } else {
                $expenseIds[] = (int) $tx['raw_id'];
            }
        }

        $paymentIds = array_values(array_unique($paymentIds));
        $expenseIds = array_values(array_unique($expenseIds));

        $updatedCount = 0;

        DB::transaction(function () use ($company, $paymentIds, $expenseIds, $assignment, &$updatedCount) {
            if (! empty($paymentIds)) {
                $updatedCount += Payment::where('company_id', $company->id)
                    ->where('is_deleted', false)
                    ->whereIn('id', $paymentIds)
                    ->update([
                        'cashbook_category_id' => $assignment['category_id'],
                        'cashbook_subcategory_id' => $assignment['subcategory_id'],
                    ]);
            }

            if (! empty($expenseIds)) {
                $updatedCount += Expense::where('company_id', $company->id)
                    ->where('is_deleted', false)
                    ->whereIn('id', $expenseIds)
                    ->update([
                        'cashbook_category_id' => $assignment['category_id'],
                        'cashbook_subcategory_id' => $assignment['subcategory_id'],
                    ]);
            }
        });

        return response()->json([
            'message' => "{$updatedCount} lançamento(s) atualizado(s) com sucesso.",
            'updated_count' => $updatedCount,
        ]);
    }

    /**
     * Auto-categorizar lançamentos ainda sem categoria com base em regras inteligentes.
     * POST /api/v1/cashbook/auto_categorize
     */
    public function autoCategorize(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $result = $this->categoryService->autoClassifyCompanyTransactions($company);
        $total = $result['payments_updated'] + $result['expenses_updated'];

        return response()->json([
            'message' => $total > 0
                ? "Auto-categorização concluída: {$result['payments_updated']} ganho(s) e {$result['expenses_updated']} despesa(s) classificados."
                : 'Todos os lançamentos já possuem categoria definida.',
            'data' => $result,
        ]);
    }

    /**
     * Exportação para XLSX ou PDF.
     */
    public function export(Request $request)
    {
        $format = strtolower($request->input('format', 'xlsx'));
        $data = $this->getCashbookData($request);

        if ($format === 'xlsx' || $format === 'excel') {
            return $this->exportXlsx($data);
        }

        return $this->exportPdf($data);
    }

    /**
     * Gera planilha XLSX estilizada com PhpSpreadsheet.
     */
    protected function exportXlsx(array $data): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Livro Caixa');

        // Estilos gerais
        $sheet->setShowGridLines(true);

        // 1. Título e cabeçalho da empresa
        $sheet->mergeCells('A1:I1');
        $sheet->setCellValue('A1', mb_strtoupper($data['company_name']) . ' - LIVRO CAIXA');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FFFFFF'));
        $sheet->getStyle('A1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('1E293B');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(32);

        // 2. Subtítulo com período, filtros e data de geração
        $sheet->mergeCells('A2:I2');
        $periodInfo = 'Período: '
            . ($data['filters']['start_date'] ? Carbon::parse($data['filters']['start_date'])->format('d/m/Y') : 'Início')
            . ' até '
            . ($data['filters']['end_date'] ? Carbon::parse($data['filters']['end_date'])->format('d/m/Y') : 'Hoje');

        if (! empty($data['filters']['category_label'])) {
            $periodInfo .= ' | Categoria: ' . $data['filters']['category_label'];
        }
        if (! empty($data['filters']['subcategory_label'])) {
            $periodInfo .= ' | Subcategoria: ' . $data['filters']['subcategory_label'];
        }
        $periodInfo .= ' | Emitido em: ' . date('d/m/Y H:i:s');

        $sheet->setCellValue('A2', $periodInfo);
        $sheet->getStyle('A2')->getFont()->setSize(10)->setItalic(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('64748B'));
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getRowDimension(2)->setRowHeight(20);

        // 3. Bloco de Resumo (KPIs)
        $sheet->setCellValue('A4', 'Total Ganhos:');
        $sheet->setCellValue('B4', $data['totals']['income']);
        $sheet->setCellValue('C4', 'Total Gastos:');
        $sheet->setCellValue('D4', $data['totals']['expense']);
        $sheet->setCellValue('E4', 'Lucro Líquido:');
        $sheet->setCellValue('F4', $data['totals']['net_profit']);
        $sheet->setCellValue('G4', 'Margem:');
        $sheet->setCellValue('H4', $data['totals']['profit_margin'] . '%');
        $sheet->setCellValue('I4', $data['totals']['total_count'] . ' lançamentos');

        $sheet->getStyle('A4:I4')->getFont()->setBold(true);
        $sheet->getStyle('B4')->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('16A34A'));
        $sheet->getStyle('D4')->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('DC2626'));
        $sheet->getStyle('F4')->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color($data['totals']['net_profit'] >= 0 ? '16A34A' : 'DC2626'));
        $sheet->getStyle('B4')->getNumberFormat()->setFormatCode('"R$ "#,##0.00');
        $sheet->getStyle('D4')->getNumberFormat()->setFormatCode('"R$ "#,##0.00');
        $sheet->getStyle('F4')->getNumberFormat()->setFormatCode('"R$ "#,##0.00');
        $sheet->getStyle('A4:I4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('F1F5F9');

        // 4. Cabeçalho da Tabela
        $row = 6;
        $headers = [
            'A' => 'Data / Horário',
            'B' => 'Tipo',
            'C' => 'Descrição / Contato',
            'D' => 'Categoria',
            'E' => 'Subcategoria',
            'F' => 'Referência / Nº',
            'G' => 'Entrada (R$)',
            'H' => 'Saída (R$)',
            'I' => 'Saldo Acumulado (R$)',
        ];

        foreach ($headers as $col => $title) {
            $sheet->setCellValue($col . $row, $title);
        }

        $sheet->getStyle("A{$row}:I{$row}")->getFont()->setBold(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FFFFFF'));
        $sheet->getStyle("A{$row}:I{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('0F172A');
        $sheet->getStyle("A{$row}:I{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getRowDimension($row)->setRowHeight(24);

        // 5. Linhas de Dados
        $row++;
        foreach ($data['items'] as $item) {
            $dateFormatted = Carbon::parse($item['datetime'] ?? $item['date'])->format('d/m/Y H:i');
            $sheet->setCellValue("A{$row}", $dateFormatted);
            $sheet->setCellValue("B{$row}", $item['type_label']);
            $sheet->setCellValue("C{$row}", $item['description']);
            $sheet->setCellValue("D{$row}", $item['cashbook_category_name'] ?: 'Sem categoria');
            $sheet->setCellValue("E{$row}", $item['cashbook_subcategory_name'] ?: '—');
            $sheet->setCellValue("F{$row}", $item['reference']);

            if ($item['type'] === 'income') {
                $sheet->setCellValue("G{$row}", $item['amount']);
                $sheet->setCellValue("H{$row}", 0);
                $sheet->getStyle("G{$row}")->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('16A34A'))->setBold(true);
            } else {
                $sheet->setCellValue("G{$row}", 0);
                $sheet->setCellValue("H{$row}", $item['amount']);
                $sheet->getStyle("H{$row}")->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('DC2626'))->setBold(true);
            }

            $sheet->setCellValue("I{$row}", $item['balance']);
            $sheet->getStyle("I{$row}")->getFont()->setBold(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color($item['balance'] >= 0 ? '16A34A' : 'DC2626'));

            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("G{$row}:I{$row}")->getNumberFormat()->setFormatCode('"R$ "#,##0.00');

            // Zebra styling
            if ($row % 2 === 0) {
                $sheet->getStyle("A{$row}:I{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('F8FAFC');
            }

            $row++;
        }

        // 6. Linha Totalizadora
        $sheet->setCellValue("A{$row}", 'TOTAIS');
        $sheet->mergeCells("A{$row}:F{$row}");
        $sheet->setCellValue("G{$row}", $data['totals']['income']);
        $sheet->setCellValue("H{$row}", $data['totals']['expense']);
        $sheet->setCellValue("I{$row}", $data['totals']['net_profit']);

        $sheet->getStyle("A{$row}:I{$row}")->getFont()->setBold(true);
        $sheet->getStyle("A{$row}:I{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('E2E8F0');
        $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("G{$row}")->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('16A34A'));
        $sheet->getStyle("H{$row}")->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('DC2626'));
        $sheet->getStyle("I{$row}")->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color($data['totals']['net_profit'] >= 0 ? '16A34A' : 'DC2626'));
        $sheet->getStyle("G{$row}:I{$row}")->getNumberFormat()->setFormatCode('"R$ "#,##0.00');
        $sheet->getRowDimension($row)->setRowHeight(24);

        // Bordas
        $styleArray = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'CBD5E1'],
                ],
            ],
        ];
        $sheet->getStyle("A6:I{$row}")->applyFromArray($styleArray);

        // Ajuste automático de largura de colunas
        foreach (range('A', 'I') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = 'livro_caixa_' . date('Ymd_His') . '.xlsx';

        return new StreamedResponse(
            function () use ($spreadsheet) {
                $writer = new Xlsx($spreadsheet);
                $writer->save('php://output');
            },
            200,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'Cache-Control' => 'max-age=0',
            ]
        );
    }

    /**
     * Gera relatório PDF estilizado com Dompdf.
     */
    protected function exportPdf(array $data)
    {
        $companyName = htmlspecialchars($data['company_name'], ENT_QUOTES, 'UTF-8');
        $startDate = $data['filters']['start_date'] ? Carbon::parse($data['filters']['start_date'])->format('d/m/Y') : 'Início';
        $endDate = $data['filters']['end_date'] ? Carbon::parse($data['filters']['end_date'])->format('d/m/Y') : 'Hoje';
        $now = date('d/m/Y H:i');

        $extraFilters = '';
        if (! empty($data['filters']['category_label'])) {
            $extraFilters .= ' | Categoria: ' . htmlspecialchars($data['filters']['category_label'], ENT_QUOTES, 'UTF-8');
        }
        if (! empty($data['filters']['subcategory_label'])) {
            $extraFilters .= ' | Subcategoria: ' . htmlspecialchars($data['filters']['subcategory_label'], ENT_QUOTES, 'UTF-8');
        }

        $fmt = function ($val) {
            return 'R$ ' . number_format($val, 2, ',', '.');
        };

        $rowsHtml = '';
        foreach ($data['items'] as $item) {
            $date = Carbon::parse($item['datetime'] ?? $item['date'])->format('d/m/Y H:i');
            $isIncome = $item['type'] === 'income';
            $badgeColor = $isIncome ? '#16a34a' : '#dc2626';
            $badgeBg = $isIncome ? '#dcfce7' : '#fee2e2';
            $amountColor = $isIncome ? '#16a34a' : '#dc2626';
            $prefix = $isIncome ? '+' : '-';
            $balanceColor = $item['balance'] >= 0 ? '#16a34a' : '#dc2626';

            $desc = htmlspecialchars($item['description'], ENT_QUOTES, 'UTF-8');
            $cat = htmlspecialchars($item['cashbook_category_name'] ?: 'Sem categoria', ENT_QUOTES, 'UTF-8');
            $sub = htmlspecialchars($item['cashbook_subcategory_name'] ?: '—', ENT_QUOTES, 'UTF-8');
            $catColor = htmlspecialchars($item['cashbook_category_color'] ?: '#64748b', ENT_QUOTES, 'UTF-8');
            $ref = htmlspecialchars($item['reference'], ENT_QUOTES, 'UTF-8');

            $rowsHtml .= "
                <tr>
                    <td style=\"text-align:center;\">{$date}</td>
                    <td style=\"text-align:center;\">
                        <span style=\"display:inline-block; padding:2px 8px; font-size:10px; font-weight:bold; border-radius:12px; background:{$badgeBg}; color:{$badgeColor};\">
                            {$item['type_label']}
                        </span>
                    </td>
                    <td><strong>{$desc}</strong></td>
                    <td>
                        <span style=\"display:inline-block; width:7px; height:7px; border-radius:50%; background:{$catColor}; margin-right:4px;\"></span>
                        {$cat}
                    </td>
                    <td style=\"color:#475569;\">{$sub}</td>
                    <td style=\"text-align:center;\">{$ref}</td>
                    <td style=\"text-align:right; color:{$amountColor}; font-weight:bold;\">{$prefix} {$fmt($item['amount'])}</td>
                    <td style=\"text-align:right; color:{$balanceColor}; font-weight:bold;\">{$fmt($item['balance'])}</td>
                </tr>
            ";
        }

        $html = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset=\"utf-8\">
            <title>Livro Caixa - {$companyName}</title>
            <style>
                @page { size: A4 landscape; margin: 15mm; }
                body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: 11px; color: #1e293b; margin: 0; padding: 0; }
                .header { border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 16px; }
                .title { font-size: 20px; font-weight: bold; color: #0f172a; margin: 0; }
                .subtitle { font-size: 11px; color: #64748b; margin-top: 4px; }
                .kpi-container { width: 100%; margin-bottom: 16px; }
                .kpi-table { width: 100%; border-collapse: separate; border-spacing: 8px 0; }
                .kpi-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px; text-align: center; }
                .kpi-label { font-size: 10px; color: #64748b; text-transform: uppercase; font-weight: bold; margin-bottom: 4px; }
                .kpi-val { font-size: 15px; font-weight: bold; }
                .green { color: #16a34a; }
                .red { color: #dc2626; }
                .table-main { width: 100%; border-collapse: collapse; margin-top: 10px; }
                .table-main th { background: #0f172a; color: #ffffff; padding: 7px 6px; font-size: 10px; text-transform: uppercase; font-weight: bold; border: 1px solid #0f172a; }
                .table-main td { padding: 6px; border: 1px solid #e2e8f0; font-size: 10px; }
                .table-main tr:nth-child(even) { background-color: #f8fafc; }
                .footer-row { background: #e2e8f0 !important; font-weight: bold; }
                .footer-row td { border-top: 2px solid #94a3b8; }
                .print-footer { position: fixed; bottom: -10mm; left: 0; right: 0; text-align: center; font-size: 9px; color: #94a3b8; }
            </style>
        </head>
        <body>
            <div class=\"header\">
                <table style=\"width:100%;\">
                    <tr>
                        <td>
                            <div class=\"title\">{$companyName} - LIVRO CAIXA</div>
                            <div class=\"subtitle\">Período: {$startDate} até {$endDate}{$extraFilters} | Emitido em: {$now}</div>
                        </td>
                        <td style=\"text-align:right;\">
                            <span style=\"font-size:12px; font-weight:bold; color:#0f172a;\">GestoreMio</span>
                        </td>
                    </tr>
                </table>
            </div>

            <div class=\"kpi-container\">
                <table class=\"kpi-table\">
                    <tr>
                        <td class=\"kpi-card\">
                            <div class=\"kpi-label\">Total Ganhos ({$data['totals']['income_count']})</div>
                            <div class=\"kpi-val green\">{$fmt($data['totals']['income'])}</div>
                        </td>
                        <td class=\"kpi-card\">
                            <div class=\"kpi-label\">Total Gastos ({$data['totals']['expense_count']})</div>
                            <div class=\"kpi-val red\">{$fmt($data['totals']['expense'])}</div>
                        </td>
                        <td class=\"kpi-card\">
                            <div class=\"kpi-label\">Lucro Líquido</div>
                            <div class=\"kpi-val " . ($data['totals']['net_profit'] >= 0 ? 'green' : 'red') . "\">{$fmt($data['totals']['net_profit'])}</div>
                        </td>
                        <td class=\"kpi-card\">
                            <div class=\"kpi-label\">Margem de Lucro</div>
                            <div class=\"kpi-val " . ($data['totals']['profit_margin'] >= 0 ? 'green' : 'red') . "\">{$data['totals']['profit_margin']}%</div>
                        </td>
                        <td class=\"kpi-card\">
                            <div class=\"kpi-label\">Índice de Gastos</div>
                            <div class=\"kpi-val\">{$data['totals']['expense_ratio']}%</div>
                        </td>
                    </tr>
                </table>
            </div>

            <table class=\"table-main\">
                <thead>
                    <tr>
                        <th style=\"width:95px;\">Data / Horário</th>
                        <th style=\"width:60px;\">Tipo</th>
                        <th>Descrição / Contato</th>
                        <th>Categoria</th>
                        <th>Subcategoria</th>
                        <th style=\"width:80px;\">Referência</th>
                        <th style=\"width:95px; text-align:right;\">Valor</th>
                        <th style=\"width:100px; text-align:right;\">Saldo Acumulado</th>
                    </tr>
                </thead>
                <tbody>
                    {$rowsHtml}
                    <tr class=\"footer-row\">
                        <td colspan=\"6\" style=\"text-align:center;\">TOTAIS DO PERÍODO ({$data['totals']['total_count']} lançamentos)</td>
                        <td style=\"text-align:right; color:" . ($data['totals']['net_profit'] >= 0 ? '#16a34a' : '#dc2626') . "; font-size:11px;\">{$fmt($data['totals']['net_profit'])}</td>
                        <td style=\"text-align:right; color:" . ($data['totals']['net_profit'] >= 0 ? '#16a34a' : '#dc2626') . "; font-size:11px;\">{$fmt($data['totals']['net_profit'])}</td>
                    </tr>
                </tbody>
            </table>

            <div class=\"print-footer\">
                Documento gerado automaticamente pelo sistema GestoreMio - Página gerada em {$now}
            </div>
        </body>
        </html>
        ";

        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $filename = 'livro_caixa_' . date('Ymd_His') . '.pdf';

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Sincronizar transações da Asaas diretamente a partir do Livro Caixa.
     * POST /api/v1/cashbook/sync_asaas
     * Suporta: mode = 'both' | 'income' | 'expense'
     */
    public function syncAsaas(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        [$startDate, $endDate, $period] = $this->resolveDates($request);

        $mode = $request->input('mode', 'both'); // 'both', 'income', 'expense'
        $allTime = ($period === 'all');

        $options = [
            'start_date' => $startDate,
            'finish_date' => $endDate,
            'all_time' => $allTime,
            'auto_create_client' => true,
            'auto_create_vendor' => true,
        ];

        $results = [
            'success' => true,
            'company_id' => $company->id,
            'mode' => $mode,
            'period' => $period,
            'income' => null,
            'expense' => null,
        ];

        // Sincronizar Ganhos (Incomes / Recebimentos)
        if ($mode === 'both' || $mode === 'income') {
            $incomeService = \App\Services\Asaas\AsaasIncomeService::forCompany($company);
            $incomeResult = $incomeService->sync($options);
            $results['income'] = $incomeResult;
            if (! ($incomeResult['success'] ?? false)) {
                $results['success'] = false;
            }
        }

        // Sincronizar Débitos / Despesas (Expenses)
        if ($mode === 'both' || $mode === 'expense') {
            $expenseService = \App\Services\Asaas\AsaasCardExpenseService::forCompany($company);
            $expenseResult = $expenseService->sync($options);
            $results['expense'] = $expenseResult;
            if (! ($expenseResult['success'] ?? false)) {
                $results['success'] = false;
            }
        }

        // Classificar automaticamente quaisquer lançamentos recém-sincronizados sem categoria usando dados da API Asaas
        try {
            $this->categoryService->syncCategoriesFromAsaasApi($company, 5);
        } catch (\Throwable $e) {
            try {
                $this->categoryService->autoClassifyCompanyTransactions($company);
            } catch (\Throwable $e2) {
                // Non-blocking
            }
        }

        $totalSkipped = ($results['income']['skipped'] ?? 0) + ($results['expense']['skipped'] ?? 0);
        $incomeCreated = $results['income']['created'] ?? 0;
        $expenseCreated = $results['expense']['created'] ?? 0;
        $expenseFees = $results['expense']['created_fees'] ?? 0;

        $feeDetail = $expenseFees > 0 ? " (incluindo {$expenseFees} taxas/tarifas Asaas)" : '';
        $results['message'] = "Sincronização Asaas concluída: {$incomeCreated} ganhos e {$expenseCreated} despesas criadas{$feeDetail} ({$totalSkipped} já sincronizados anteriormente).";

        return response()->json($results, $results['success'] ? 200 : 207);
    }

    /**
     * Popular categorias e subcategorias diretamente com base nos dados da API do Asaas.
     * POST /api/v1/cashbook/sync_asaas_categories
     */
    public function syncAsaasCategories(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        $result = $this->categoryService->syncCategoriesFromAsaasApi($company, 20);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Sincronizar extrato do Banco Inter diretamente a partir do Livro Caixa.
     * POST /api/v1/cashbook/sync_inter
     */
    public function syncInter(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        [$startDate, $endDate] = $this->resolveDates($request);

        $service = \App\Services\Inter\InterCashbookSyncService::forCompany($company);
        $result = $service->sync([
            'start_date' => $startDate,
            'finish_date' => $endDate,
        ]);

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }
}
