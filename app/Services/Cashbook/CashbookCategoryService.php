<?php

namespace App\Services\Cashbook;

use App\Models\CashbookCategory;
use App\Models\CashbookSubcategory;
use App\Models\Company;
use App\Models\Expense;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

class CashbookCategoryService
{
    /**
     * Default chart of categories & subcategories seeded for a company on first use.
     */
    public const DEFAULT_TREE = [
        // RECEITAS (income)
        [
            'name' => 'Receitas de Vendas & Serviços',
            'type' => CashbookCategory::TYPE_INCOME,
            'color' => '#10b981',
            'description' => 'Recebimentos de clientes, vendas, mensalidades e cobranças',
            'sort_order' => 10,
            'subcategories' => [
                ['name' => 'Recebimentos PIX', 'color' => '#059669'],
                ['name' => 'Boletos Recebidos', 'color' => '#10b981'],
                ['name' => 'Cartão de Crédito', 'color' => '#34d399'],
                ['name' => 'Recebimentos Asaas', 'color' => '#0ea5e9'],
                ['name' => 'Mensalidades / Recorrência', 'color' => '#14b8a6'],
                ['name' => 'Serviços & Vendas', 'color' => '#22c55e'],
            ],
        ],
        [
            'name' => 'Receitas Financeiras',
            'type' => CashbookCategory::TYPE_INCOME,
            'color' => '#06b6d4',
            'description' => 'Transferências recebidas, juros, rendimentos e estornos',
            'sort_order' => 20,
            'subcategories' => [
                ['name' => 'Transferências Recebidas', 'color' => '#0891b2'],
                ['name' => 'Rendimentos & Juros', 'color' => '#06b6d4'],
                ['name' => 'Estornos & Reembolsos', 'color' => '#22d3ee'],
            ],
        ],
        [
            'name' => 'Outras Receitas',
            'type' => CashbookCategory::TYPE_INCOME,
            'color' => '#14b8a6',
            'description' => 'Entradas eventuais e receitas diversas',
            'sort_order' => 30,
            'subcategories' => [
                ['name' => 'Receitas Diversas', 'color' => '#0d9488'],
            ],
        ],

        // DESPESAS (expense)
        [
            'name' => 'Taxas & Tarifas',
            'type' => CashbookCategory::TYPE_EXPENSE,
            'color' => '#f59e0b',
            'description' => 'Tarifas de cobrança, notificações, transferências e banco',
            'sort_order' => 40,
            'subcategories' => [
                ['name' => 'Tarifas de Cobrança Asaas', 'color' => '#d97706'],
                ['name' => 'Notificações & Mensagens', 'color' => '#f59e0b'],
                ['name' => 'Tarifas de Transferência', 'color' => '#fbbf24'],
                ['name' => 'Emissão de NFS-e', 'color' => '#eab308'],
                ['name' => 'Taxas Bancárias', 'color' => '#ca8a04'],
            ],
        ],
        [
            'name' => 'Cartão Corporativo',
            'type' => CashbookCategory::TYPE_EXPENSE,
            'color' => '#ef4444',
            'description' => 'Compras e débitos realizados no cartão corporativo',
            'sort_order' => 50,
            'subcategories' => [
                ['name' => 'Cartão Asaas', 'color' => '#dc2626'],
                ['name' => 'Compras Online', 'color' => '#ef4444'],
                ['name' => 'Viagens & Alimentação', 'color' => '#f87171'],
            ],
        ],
        [
            'name' => 'Tecnologia & Software',
            'type' => CashbookCategory::TYPE_EXPENSE,
            'color' => '#8b5cf6',
            'description' => 'Servidores, nuvem, domínios e assinaturas SaaS',
            'sort_order' => 60,
            'subcategories' => [
                ['name' => 'Servidores & Assinaturas', 'color' => '#7c3aed'],
                ['name' => 'Ferramentas & Licenças', 'color' => '#8b5cf6'],
                ['name' => 'Infraestrutura & Domínios', 'color' => '#a78bfa'],
            ],
        ],
        [
            'name' => 'Marketing & Aquisição',
            'type' => CashbookCategory::TYPE_EXPENSE,
            'color' => '#ec4899',
            'description' => 'Tráfego pago, anúncios, design e divulgação',
            'sort_order' => 70,
            'subcategories' => [
                ['name' => 'Anúncios & Tráfego Pago', 'color' => '#db2777'],
                ['name' => 'Conteúdo & Design', 'color' => '#ec4899'],
                ['name' => 'Eventos & Parcerias', 'color' => '#f472b6'],
            ],
        ],
        [
            'name' => 'Despesas Operacionais',
            'type' => CashbookCategory::TYPE_EXPENSE,
            'color' => '#64748b',
            'description' => 'Custos operacionais, fornecedores e escritório',
            'sort_order' => 80,
            'subcategories' => [
                ['name' => 'Fornecedores', 'color' => '#475569'],
                ['name' => 'Escritório & Utilidades', 'color' => '#64748b'],
                ['name' => 'Despesas Gerais', 'color' => '#94a3b8'],
            ],
        ],
        [
            'name' => 'Pessoal & Pró-Labore',
            'type' => CashbookCategory::TYPE_EXPENSE,
            'color' => '#e11d48',
            'description' => 'Equipe, salários, pró-labore e terceirizados',
            'sort_order' => 90,
            'subcategories' => [
                ['name' => 'Salários & Pró-Labore', 'color' => '#be123c'],
                ['name' => 'Freelancers & Terceiros', 'color' => '#e11d48'],
                ['name' => 'Benefícios & Encargos', 'color' => '#fb7185'],
            ],
        ],
        [
            'name' => 'Impostos & Contabilidade',
            'type' => CashbookCategory::TYPE_EXPENSE,
            'color' => '#f97316',
            'description' => 'Tributos fiscais, guias e honorários contábeis',
            'sort_order' => 100,
            'subcategories' => [
                ['name' => 'Impostos & Tributos', 'color' => '#ea580c'],
                ['name' => 'Honorários Contábeis', 'color' => '#f97316'],
            ],
        ],

        // AMBOS (both)
        [
            'name' => 'Movimentações Internas',
            'type' => CashbookCategory::TYPE_BOTH,
            'color' => '#6366f1',
            'description' => 'Transferências entre contas, aportes e ajustes de caixa',
            'sort_order' => 110,
            'subcategories' => [
                ['name' => 'Transferência entre Contas', 'color' => '#4f46e5'],
                ['name' => 'Aporte / Retirada', 'color' => '#6366f1'],
                ['name' => 'Ajuste de Caixa', 'color' => '#818cf8'],
            ],
        ],
    ];

    /**
     * Ensures a company has default categories seeded on first use.
     * Returns true if defaults were newly created.
     */
    public function ensureDefaultCategoriesForCompany(Company $company, ?int $userId = null): bool
    {
        $hasAny = CashbookCategory::withTrashed()
            ->where('company_id', $company->id)
            ->exists();

        if ($hasAny) {
            return false;
        }

        DB::transaction(function () use ($company, $userId) {
            foreach (self::DEFAULT_TREE as $catDef) {
                $category = CashbookCategory::create([
                    'company_id' => $company->id,
                    'user_id' => $userId,
                    'name' => $catDef['name'],
                    'type' => $catDef['type'],
                    'color' => $catDef['color'],
                    'description' => $catDef['description'] ?? null,
                    'sort_order' => $catDef['sort_order'] ?? 0,
                ]);

                $subOrder = 10;
                foreach ($catDef['subcategories'] as $subDef) {
                    CashbookSubcategory::create([
                        'company_id' => $company->id,
                        'category_id' => $category->id,
                        'user_id' => $userId,
                        'name' => $subDef['name'],
                        'color' => $subDef['color'] ?? $catDef['color'],
                        'sort_order' => $subOrder,
                    ]);
                    $subOrder += 10;
                }
            }
        });

        return true;
    }

    /**
     * Find or create a category/subcategory pair for a company by name.
     *
     * @return array{category_id: int, subcategory_id: int|null}
     */
    public function findOrCreatePair(
        Company $company,
        string $categoryName,
        string $type = CashbookCategory::TYPE_BOTH,
        string $color = '#6366f1',
        ?string $subcategoryName = null,
        ?int $userId = null
    ): array {
        $category = CashbookCategory::where('company_id', $company->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($categoryName))])
            ->first();

        if (! $category) {
            $category = CashbookCategory::create([
                'company_id' => $company->id,
                'user_id' => $userId,
                'name' => trim($categoryName),
                'type' => $type,
                'color' => $color,
                'sort_order' => 999,
            ]);
        }

        $subcategoryId = null;
        if ($subcategoryName !== null && trim($subcategoryName) !== '') {
            $subcategory = CashbookSubcategory::where('company_id', $company->id)
                ->where('category_id', $category->id)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($subcategoryName))])
                ->first();

            if (! $subcategory) {
                $subcategory = CashbookSubcategory::create([
                    'company_id' => $company->id,
                    'category_id' => $category->id,
                    'user_id' => $userId,
                    'name' => trim($subcategoryName),
                    'color' => $category->color,
                    'sort_order' => 999,
                ]);
            }

            $subcategoryId = $subcategory->id;
        }

        return [
            'category_id' => $category->id,
            'subcategory_id' => $subcategoryId,
        ];
    }

    /**
     * Resolve suggested category & subcategory for a Payment.
     *
     * @return array{category_id: int, subcategory_id: int|null}
     */
    public function resolvePairForPayment(Company $company, Payment $payment): array
    {
        $this->ensureDefaultCategoriesForCompany($company);

        $haystack = mb_strtolower(implode(' ', array_filter([
            $payment->private_notes,
            $payment->transaction_reference,
            $payment->number,
            $payment->type ? $payment->type->name : '',
        ])));

        if (preg_match('/(estorno.*taxa|cobran[çc]as gratuitas|free_payment_use)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Receitas Financeiras', 'income', '#06b6d4', 'Estornos de Taxas (Cobranças Gratuitas)');
        }

        if (preg_match('/(estorno.*pix|pix_transaction_debit_refund)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Receitas Financeiras', 'income', '#06b6d4', 'Estornos de PIX');
        }

        if (preg_match('/(estorno.*cart[aã]o|asaas_card_transaction_refund)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Receitas Financeiras', 'income', '#06b6d4', 'Estornos de Cartão');
        }

        if (preg_match('/(antecipac|antecipa[çc][aã]o|receivable_anticipation_gross_credit)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Receitas Financeiras', 'income', '#06b6d4', 'Antecipações Recebidas');
        }

        if (preg_match('/(estorno|reembolso|refund|reversal)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Receitas Financeiras', 'income', '#06b6d4', 'Estornos & Reembolsos');
        }

        if (preg_match('/(rendimento|juros|yield|interest)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Receitas Financeiras', 'income', '#06b6d4', 'Rendimentos & Juros');
        }

        if (preg_match('/(venda de cart[aã]o|card_sale_received)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Vendas no Cartão (Asaas)');
        }

        if (preg_match('/(cobran[çc]a recebida|payment_received)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Cobranças Recebidas (Asaas)');
        }

        if (preg_match('/(pix)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Recebimentos PIX');
        }

        if (preg_match('/(boleto)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Boletos Recebidos');
        }

        if (preg_match('/(credit|cart[aã]o|card)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Cartão de Crédito');
        }

        if (preg_match('/(transfer|ted|doc)/u', $haystack) && ! str_contains($haystack, 'bank transfer')) {
            return $this->findOrCreatePair($company, 'Receitas Financeiras', 'income', '#06b6d4', 'Transferências Recebidas');
        }

        if (preg_match('/(asaas|pay_)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Recebimentos Asaas');
        }

        if (preg_match('/(mensal|recorren|assinatura)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Mensalidades / Recorrência');
        }

        return $this->findOrCreatePair($company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Serviços & Vendas');
    }

    /**
     * Resolve suggested category & subcategory for an Expense.
     *
     * @return array{category_id: int, subcategory_id: int|null}
     */
    public function resolvePairForExpense(Company $company, Expense $expense): array
    {
        $this->ensureDefaultCategoriesForCompany($company);

        $expenseCategoryName = $expense->category ? $expense->category->name : '';
        $vendorName = $expense->vendor ? $expense->vendor->name : '';

        $haystack = mb_strtolower(implode(' ', array_filter([
            $expenseCategoryName,
            $vendorName,
            $expense->public_notes,
            $expense->private_notes,
            $expense->transaction_reference,
            $expense->number,
        ])));

        // 1. Taxas & Tarifas (Asaas fees or bank fees)
        if (preg_match('/(taxa|tarifa|fee|dunning|mensalidade da conta)/u', $haystack)) {
            if (preg_match('/(whatsapp|instant_text)/u', $haystack)) {
                return $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Notificações WhatsApp');
            }
            if (preg_match('/(rob[oô] de voz|phone_call|sms|correios|postal)/u', $haystack)) {
                return $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Notificações Voz / SMS');
            }
            if (preg_match('/(mensageria|mensagem|messaging|notifica)/u', $haystack)) {
                return $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Taxa de Mensageria');
            }
            if (preg_match('/(antecipa[çc][aã]o|receivable_anticipation_fee)/u', $haystack)) {
                return $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Taxa de Antecipação');
            }
            if (preg_match('/(taxa de cart[aã]o|card_sale_item_fee)/u', $haystack)) {
                return $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Taxa de Venda no Cartão');
            }
            if (preg_match('/(transfer|ted|pix_fee|transfer_fee)/u', $haystack)) {
                return $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Tarifas de Transferência');
            }
            if (preg_match('/(invoice_fee|nfs-e|nf-e|nota fiscal)/u', $haystack)) {
                return $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Emissão de NFS-e');
            }
            if (preg_match('/(asaas|payment_fee|cobran|boleto)/u', $haystack)) {
                return $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Tarifas de Cobrança Asaas');
            }

            return $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Taxas Bancárias');
        }

        // 2. Marketing & Anúncios
        if (preg_match('/(facebook|meta ads|google ads|instagram|tiktok|an[uú]ncio|tr[aá]fego|marketing|facebk)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Marketing & Aquisição', 'expense', '#ec4899', 'Anúncios & Tráfego Pago');
        }

        // 3. Tecnologia & Software
        if (preg_match('/(\baws\b|amazon web|digitalocean|cloudflare|vercel|hetzner|vultr|hostinger|hostgator|godaddy|registro\.br|openai|chatgpt|anthropic|claude|github|gitlab|adobe|microsoft|google workspace|google cloud|notion|slack|zoom|figma|canva|zapier|make\.com|\bn8n\b|stripe|twilio|brevo|mailgun|sendgrid|\bsoftware\b|\bsaas\b|\bservidor\b|dom[ií]nio|hospedagem)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Tecnologia & Software', 'expense', '#8b5cf6', 'Servidores & Assinaturas');
        }

        // 4. Impostos & Contabilidade
        if (preg_match('/(imposto|tributo|simples nacional|\bdas\b|\bdarf\b|\biss\b|\binss\b|\bfgts\b|\birpf\b|\birpj\b|\bcsll\b|\bpis\b|\bcofins\b|contabil|contador)/u', $haystack)) {
            if (str_contains($haystack, 'contabil') || str_contains($haystack, 'contador')) {
                return $this->findOrCreatePair($company, 'Impostos & Contabilidade', 'expense', '#f97316', 'Honorários Contábeis');
            }
            return $this->findOrCreatePair($company, 'Impostos & Contabilidade', 'expense', '#f97316', 'Impostos & Tributos');
        }

        // 5. Pessoal & Pró-Labore
        if (preg_match('/(sal[aá]rio|folha|pr[oó]-?labore|freelancer|aut[oô]nomo|benef[ií]cio)/u', $haystack)) {
            if (str_contains($haystack, 'freelancer') || str_contains($haystack, 'autônomo') || str_contains($haystack, 'autonomo')) {
                return $this->findOrCreatePair($company, 'Pessoal & Pró-Labore', 'expense', '#e11d48', 'Freelancers & Terceiros');
            }
            return $this->findOrCreatePair($company, 'Pessoal & Pró-Labore', 'expense', '#e11d48', 'Salários & Pró-Labore');
        }

        // 6. Cartão Asaas / Corporativo
        if (preg_match('/(cart[aã]o asaas|asaas_card|card_transaction|cart[aã]o)/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Cartão Corporativo', 'expense', '#ef4444', 'Cartão Asaas');
        }

        // 7. Viagens & Alimentação
        if (preg_match('/(uber|99pop|ifood|restaurante|almo[cç]o|hotel|airbnb|passagem|combust[ií]vel|posto )/u', $haystack)) {
            return $this->findOrCreatePair($company, 'Cartão Corporativo', 'expense', '#ef4444', 'Viagens & Alimentação');
        }

        // Fallback: Despesas Operacionais
        if ($vendorName !== '') {
            return $this->findOrCreatePair($company, 'Despesas Operacionais', 'expense', '#64748b', 'Fornecedores');
        }

        return $this->findOrCreatePair($company, 'Despesas Operacionais', 'expense', '#64748b', 'Despesas Gerais');
    }

    /**
     * Auto-classifies uncategorized payments and expenses for a company.
     *
     * @return array{payments_updated: int, expenses_updated: int}
     */
    public function autoClassifyCompanyTransactions(Company $company): array
    {
        $this->ensureDefaultCategoriesForCompany($company);

        $paymentsUpdated = 0;
        $expensesUpdated = 0;

        $payments = Payment::query()
            ->where('company_id', $company->id)
            ->where('is_deleted', false)
            ->whereNotIn('status_id', [Payment::STATUS_CANCELLED, Payment::STATUS_FAILED])
            ->whereNull('cashbook_category_id')
            ->with(['type:id,name'])
            ->get();

        foreach ($payments as $payment) {
            $pair = $this->resolvePairForPayment($company, $payment);
            Payment::where('id', $payment->id)->update([
                'cashbook_category_id' => $pair['category_id'],
                'cashbook_subcategory_id' => $pair['subcategory_id'],
            ]);
            $paymentsUpdated++;
        }

        $expenses = Expense::query()
            ->where('company_id', $company->id)
            ->where('is_deleted', false)
            ->whereNull('cashbook_category_id')
            ->with(['vendor:id,name', 'category:id,name'])
            ->get();

        foreach ($expenses as $expense) {
            $pair = $this->resolvePairForExpense($company, $expense);
            Expense::where('id', $expense->id)->update([
                'cashbook_category_id' => $pair['category_id'],
                'cashbook_subcategory_id' => $pair['subcategory_id'],
            ]);
            $expensesUpdated++;
        }

        return [
            'payments_updated' => $paymentsUpdated,
            'expenses_updated' => $expensesUpdated,
        ];
    }

    /**
     * Resolve category & subcategory pair directly from a raw Asaas financial transaction item.
     *
     * @return array{category_id: int, subcategory_id: int|null, type: 'income'|'expense'}
     */
    public function resolvePairFromAsaasTransaction(Company $company, array $item): array
    {
        $itemType = strtoupper((string) ($item['type'] ?? ''));
        $val = (float) ($item['value'] ?? 0);
        $desc = mb_strtolower((string) ($item['description'] ?? ''));

        // Positive / Income transactions
        if ($val > 0) {
            $pair = match ($itemType) {
                'PAYMENT_RECEIVED' => $this->findOrCreatePair($company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Cobranças Recebidas (Asaas)'),
                'CARD_SALE_RECEIVED' => $this->findOrCreatePair($company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Vendas no Cartão (Asaas)'),
                'PIX_TRANSACTION_CREDIT' => $this->findOrCreatePair($company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Recebimentos PIX'),
                'TRANSFER' => $this->findOrCreatePair($company, 'Receitas Financeiras', 'income', '#06b6d4', 'Transferências Recebidas'),
                'RECEIVABLE_ANTICIPATION_GROSS_CREDIT' => $this->findOrCreatePair($company, 'Receitas Financeiras', 'income', '#06b6d4', 'Antecipações Recebidas'),
                'FREE_PAYMENT_USE' => $this->findOrCreatePair($company, 'Receitas Financeiras', 'income', '#06b6d4', 'Estornos de Taxas (Cobranças Gratuitas)'),
                'PIX_TRANSACTION_DEBIT_REFUND' => $this->findOrCreatePair($company, 'Receitas Financeiras', 'income', '#06b6d4', 'Estornos de PIX'),
                'ASAAS_CARD_TRANSACTION_REFUND' => $this->findOrCreatePair($company, 'Receitas Financeiras', 'income', '#06b6d4', 'Estornos de Cartão'),
                'REVERSAL' => $this->findOrCreatePair($company, 'Receitas Financeiras', 'income', '#06b6d4', 'Estornos & Reembolsos'),
                default => str_contains($desc, 'pix')
                    ? $this->findOrCreatePair($company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Recebimentos PIX')
                    : $this->findOrCreatePair($company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Recebimentos Asaas'),
            };
            $pair['type'] = 'income';
            return $pair;
        }

        // Negative / Expense transactions
        $pair = match ($itemType) {
            'PAYMENT_FEE' => $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Tarifas de Cobrança Asaas'),
            'PAYMENT_MESSAGING_NOTIFICATION_FEE' => $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Taxa de Mensageria'),
            'INSTANT_TEXT_MESSAGE_FEE' => $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Notificações WhatsApp'),
            'PHONE_CALL_NOTIFICATION_FEE', 'PAYMENT_SMS_NOTIFICATION_FEE', 'POSTAL_SERVICE_FEE' => $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Notificações Voz / SMS'),
            'INVOICE_FEE' => $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Emissão de NFS-e'),
            'RECEIVABLE_ANTICIPATION_FEE' => $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Taxa de Antecipação'),
            'CARD_SALE_ITEM_FEE' => $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Taxa de Venda no Cartão'),
            'TRANSFER_FEE', 'BILL_PAYMENT_FEE' => $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Tarifas de Transferência'),
            'ASAAS_CARD_TRANSACTION_FEE', 'ASAAS_CARD_RECHARGE_FEE', 'ASAAS_DEBIT_CARD_REQUEST_FEE', 'ASAAS_PREPAID_CARD_REQUEST_FEE', 'PAYMENT_DUNNING_REQUEST_FEE', 'PAYMENT_DUNNING_RECEIVED_FEE', 'MONTHLY_FEE' => $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Taxas Bancárias'),
            'ASAAS_CARD_TRANSACTION' => $this->findOrCreatePair($company, 'Cartão Corporativo', 'expense', '#ef4444', 'Cartão Asaas'),
            'TRANSFER', 'PIX_TRANSACTION_DEBIT' => $this->findOrCreatePair($company, 'Transferências & Pagamentos', 'expense', '#6366f1', 'Transferências PIX Enviadas'),
            'BILL_PAYMENT' => $this->findOrCreatePair($company, 'Transferências & Pagamentos', 'expense', '#6366f1', 'Pagamento de Contas'),
            'RECEIVABLE_ANTICIPATION_DEBIT' => $this->findOrCreatePair($company, 'Transferências & Pagamentos', 'expense', '#6366f1', 'Baixa de Antecipação'),
            default => str_ends_with($itemType, '_FEE')
                ? $this->findOrCreatePair($company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Taxas Bancárias')
                : $this->findOrCreatePair($company, 'Despesas Operacionais', 'expense', '#64748b', 'Despesas Gerais'),
        };
        $pair['type'] = 'expense';

        return $pair;
    }

    /**
     * Queries the Asaas API financial transactions for a company, populates all
     * discovered categories & subcategories in the database, and updates existing
     * synced payments & expenses to match the exact Asaas classification.
     *
     * @return array{success: bool, scanned: int, pairs_discovered: int, payments_updated: int, expenses_updated: int, message: string}
     */
    public function syncCategoriesFromAsaasApi(Company $company, int $maxPages = 15): array
    {
        $this->ensureDefaultCategoriesForCompany($company);

        $incomeSvc = \App\Services\Asaas\AsaasIncomeService::forCompany($company);
        $api = $incomeSvc->api();
        if (! $api) {
            return [
                'success' => false,
                'scanned' => 0,
                'pairs_discovered' => 0,
                'payments_updated' => 0,
                'expenses_updated' => 0,
                'message' => 'Gateway Asaas não configurado para esta empresa.',
            ];
        }

        $scanned = 0;
        $offset = 0;
        $limit = 100;
        $pages = 0;
        $discoveredPairs = [];
        $txMap = []; // txId => ['category_id' => int, 'subcategory_id' => int|null, 'type' => 'income'|'expense']

        do {
            try {
                $response = $api->getFinancialTransactions([
                    'offset' => $offset,
                    'limit' => $limit,
                ]);
            } catch (\Throwable $e) {
                break;
            }

            $items = $response['data'] ?? [];
            if (empty($items)) {
                break;
            }

            foreach ($items as $item) {
                $scanned++;
                $txId = (string) ($item['id'] ?? '');
                $pair = $this->resolvePairFromAsaasTransaction($company, $item);
                $pairKey = $pair['category_id'] . ':' . ($pair['subcategory_id'] ?? 'null');
                $discoveredPairs[$pairKey] = true;

                if ($txId !== '') {
                    $txMap[$txId] = $pair;
                }
                if (! empty($item['paymentId'])) {
                    $payId = (string) $item['paymentId'];
                    if ($pair['type'] === 'income' && ! isset($txMap[$payId])) {
                        $txMap[$payId] = $pair;
                    }
                }
            }

            $hasMore = (bool) ($response['hasMore'] ?? false);
            $offset += count($items);
            $pages++;
        } while ($hasMore && count($items) === $limit && $pages < $maxPages);

        // Update existing Payments & Expenses matched by transaction_reference
        $paymentsUpdated = 0;
        $expensesUpdated = 0;

        if (! empty($txMap)) {
            $payments = Payment::query()
                ->where('company_id', $company->id)
                ->where('is_deleted', false)
                ->whereIn('transaction_reference', array_keys($txMap))
                ->get(['id', 'transaction_reference', 'cashbook_category_id', 'cashbook_subcategory_id']);

            foreach ($payments as $p) {
                $mapped = $txMap[$p->transaction_reference] ?? null;
                if ($mapped && $mapped['type'] === 'income') {
                    if ($p->cashbook_category_id !== $mapped['category_id'] || $p->cashbook_subcategory_id !== $mapped['subcategory_id']) {
                        Payment::where('id', $p->id)->update([
                            'cashbook_category_id' => $mapped['category_id'],
                            'cashbook_subcategory_id' => $mapped['subcategory_id'],
                        ]);
                        $paymentsUpdated++;
                    }
                }
            }

            $expenses = Expense::query()
                ->where('company_id', $company->id)
                ->where('is_deleted', false)
                ->whereIn('transaction_reference', array_keys($txMap))
                ->get(['id', 'transaction_reference', 'cashbook_category_id', 'cashbook_subcategory_id']);

            foreach ($expenses as $e) {
                $mapped = $txMap[$e->transaction_reference] ?? null;
                if ($mapped && $mapped['type'] === 'expense') {
                    if ($e->cashbook_category_id !== $mapped['category_id'] || $e->cashbook_subcategory_id !== $mapped['subcategory_id']) {
                        Expense::where('id', $e->id)->update([
                            'cashbook_category_id' => $mapped['category_id'],
                            'cashbook_subcategory_id' => $mapped['subcategory_id'],
                        ]);
                        $expensesUpdated++;
                    }
                }
            }
        }

        // Also ensure any remaining uncategorized items are classified
        $fallback = $this->autoClassifyCompanyTransactions($company);
        $paymentsUpdated += $fallback['payments_updated'];
        $expensesUpdated += $fallback['expenses_updated'];

        return [
            'success' => true,
            'scanned' => $scanned,
            'pairs_discovered' => count($discoveredPairs),
            'payments_updated' => $paymentsUpdated,
            'expenses_updated' => $expensesUpdated,
            'message' => "Categorias Asaas populadas com sucesso ({$scanned} transações analisadas na API, " . count($discoveredPairs) . " categorias/subcategorias mapeadas, {$paymentsUpdated} ganhos e {$expensesUpdated} despesas atualizadas).",
        ];
    }

    /**
     * Returns the full category & subcategory tree for a company with usage counts.
     */
    public function getCategoriesTree(Company $company, ?int $userId = null): array
    {
        $created = $this->ensureDefaultCategoriesForCompany($company, $userId);
        if ($created) {
            $this->autoClassifyCompanyTransactions($company);
        }

        $categories = CashbookCategory::query()
            ->where('company_id', $company->id)
            ->with(['subcategories' => function ($q) {
                $q->orderBy('sort_order')->orderBy('name');
            }])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        // Aggregate counts in 4 lightweight SQL queries (avoids N+1)
        $paymentCatCounts = Payment::query()
            ->where('company_id', $company->id)
            ->where('is_deleted', false)
            ->whereNotIn('status_id', [Payment::STATUS_CANCELLED, Payment::STATUS_FAILED])
            ->whereNotNull('cashbook_category_id')
            ->selectRaw('cashbook_category_id, COUNT(*) as cnt')
            ->groupBy('cashbook_category_id')
            ->pluck('cnt', 'cashbook_category_id')
            ->all();

        $expenseCatCounts = Expense::query()
            ->where('company_id', $company->id)
            ->where('is_deleted', false)
            ->whereNotNull('cashbook_category_id')
            ->selectRaw('cashbook_category_id, COUNT(*) as cnt')
            ->groupBy('cashbook_category_id')
            ->pluck('cnt', 'cashbook_category_id')
            ->all();

        $paymentSubCounts = Payment::query()
            ->where('company_id', $company->id)
            ->where('is_deleted', false)
            ->whereNotIn('status_id', [Payment::STATUS_CANCELLED, Payment::STATUS_FAILED])
            ->whereNotNull('cashbook_subcategory_id')
            ->selectRaw('cashbook_subcategory_id, COUNT(*) as cnt')
            ->groupBy('cashbook_subcategory_id')
            ->pluck('cnt', 'cashbook_subcategory_id')
            ->all();

        $expenseSubCounts = Expense::query()
            ->where('company_id', $company->id)
            ->where('is_deleted', false)
            ->whereNotNull('cashbook_subcategory_id')
            ->selectRaw('cashbook_subcategory_id, COUNT(*) as cnt')
            ->groupBy('cashbook_subcategory_id')
            ->pluck('cnt', 'cashbook_subcategory_id')
            ->all();

        return $categories->map(function (CashbookCategory $cat) use (
            $paymentCatCounts,
            $expenseCatCounts,
            $paymentSubCounts,
            $expenseSubCounts
        ) {
            $pCount = (int) ($paymentCatCounts[$cat->id] ?? 0);
            $eCount = (int) ($expenseCatCounts[$cat->id] ?? 0);

            return [
                'id' => $cat->id,
                'name' => $cat->name,
                'type' => $cat->type,
                'color' => $cat->color ?: '#6366f1',
                'description' => $cat->description,
                'sort_order' => $cat->sort_order,
                'payments_count' => $pCount,
                'expenses_count' => $eCount,
                'total_count' => $pCount + $eCount,
                'subcategories' => $cat->subcategories->map(function (CashbookSubcategory $sub) use (
                    $cat,
                    $paymentSubCounts,
                    $expenseSubCounts
                ) {
                    $spCount = (int) ($paymentSubCounts[$sub->id] ?? 0);
                    $seCount = (int) ($expenseSubCounts[$sub->id] ?? 0);

                    return [
                        'id' => $sub->id,
                        'category_id' => $sub->category_id,
                        'name' => $sub->name,
                        'color' => $sub->color ?: ($cat->color ?: '#6366f1'),
                        'description' => $sub->description,
                        'sort_order' => $sub->sort_order,
                        'payments_count' => $spCount,
                        'expenses_count' => $seCount,
                        'total_count' => $spCount + $seCount,
                    ];
                })->values()->all(),
            ];
        })->values()->all();
    }
}
