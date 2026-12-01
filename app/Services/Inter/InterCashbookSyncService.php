<?php

namespace App\Services\Inter;

use App\Factory\ClientFactory;
use App\Factory\ExpenseFactory;
use App\Factory\PaymentFactory;
use App\Factory\VendorFactory;
use App\Models\Client;
use App\Models\Company;
use App\Models\CompanyGateway;
use App\Models\Expense;
use App\Models\GatewayType;
use App\Models\Payment;
use App\Models\PaymentType;
use App\Models\User;
use App\Models\Vendor;
use App\PaymentDrivers\Inter\InterApi;
use App\Services\Cashbook\CashbookCategoryService;
use App\Utils\Traits\GeneratesCounter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Synchronizes Banco Inter checking account statement (/banking/v2/extrato)
 * into GestoreMio Payments (C = crédito) and Expenses (D = débito)
 * with automatic Cashbook category & subcategory classification.
 */
class InterCashbookSyncService
{
    use GeneratesCounter;

    public const GATEWAY_KEY = InterApi::GATEWAY_KEY;

    private ?CompanyGateway $gateway = null;
    private ?InterApi $api = null;

    public function __construct(private Company $company) {}

    public static function forCompany(Company $company): self
    {
        return new self($company);
    }

    public function gateway(): ?CompanyGateway
    {
        if ($this->gateway === null) {
            $this->gateway = $this->company
                ->company_gateways()
                ->where('is_deleted', 0)
                ->whereNull('deleted_at')
                ->where('gateway_key', self::GATEWAY_KEY)
                ->orderByDesc('id')
                ->first();
        }

        return $this->gateway;
    }

    public function api(): ?InterApi
    {
        if ($this->api === null) {
            $gateway = $this->gateway();
            if (! $gateway) {
                return null;
            }
            $api = InterApi::fromCompanyGateway($gateway);
            if (! $api->isConfigured()) {
                return null;
            }
            $this->api = $api;
        }

        return $this->api;
    }

    /**
     * Synchronize Banco Inter statement transactions into Livro Caixa.
     */
    public function sync(array $options = []): array
    {
        $gateway = $this->gateway();
        $api = $this->api();

        if (! $gateway || ! $api) {
            return [
                'success' => false,
                'scanned' => 0,
                'income_created' => 0,
                'expense_created' => 0,
                'skipped' => 0,
                'message' => 'Gateway Banco Inter não configurado ou certificados ausentes para esta empresa.',
            ];
        }

        $startDate = ! empty($options['start_date'])
            ? (string) $options['start_date']
            : Carbon::now()->subDays(30)->format('Y-m-d');
        $endDate = ! empty($options['finish_date'])
            ? (string) $options['finish_date']
            : Carbon::now()->format('Y-m-d');

        try {
            $transactions = $api->getExtrato($startDate, $endDate);
        } catch (\Throwable $e) {
            Log::error('InterCashbookSyncService error: ' . $e->getMessage());
            return [
                'success' => false,
                'scanned' => 0,
                'income_created' => 0,
                'expense_created' => 0,
                'skipped' => 0,
                'message' => 'Erro ao consultar extrato do Banco Inter: ' . $e->getMessage(),
            ];
        }

        $user = $this->company->owner() ?: User::where('account_id', $this->company->account_id)->first();
        $currencyId = (int) ($this->company->settings->currency_id ?? 20);
        $categoryService = app(CashbookCategoryService::class);
        $categoryService->ensureDefaultCategoriesForCompany($this->company, $user?->id);

        $scanned = 0;
        $incomeCreated = 0;
        $expenseCreated = 0;
        $skipped = 0;

        foreach ($transactions as $tx) {
            $scanned++;
            $rawValue = (float) ($tx['valor'] ?? 0);
            if ($rawValue == 0.0) {
                continue;
            }

            $tipoOp = strtoupper((string) ($tx['tipoOperacao'] ?? ($rawValue >= 0 ? 'C' : 'D')));
            $tipoTransacao = strtoupper((string) ($tx['tipoTransacao'] ?? ''));
            $titulo = trim((string) ($tx['titulo'] ?? ''));
            $descricao = trim((string) ($tx['descricao'] ?? ''));
            $date = substr((string) ($tx['dataEntrada'] ?? $tx['dataInclusao'] ?? date('Y-m-d')), 0, 10);

            $rawTxId = (string) ($tx['idTransacao'] ?? '');
            $txRef = $rawTxId !== ''
                ? 'inter_' . $rawTxId
                : 'inter_' . md5($date . '|' . $tipoOp . '|' . $rawValue . '|' . $titulo . '|' . $descricao);

            $amount = abs($rawValue);

            if ($tipoOp === 'C') {
                $exists = Payment::where('company_id', $this->company->id)
                    ->where('transaction_reference', $txRef)
                    ->exists();
                if ($exists) {
                    $skipped++;
                    continue;
                }

                $clientName = $this->extractCounterparty($descricao, $titulo, 'Banco Inter - Recebimentos');
                $client = $this->findOrCreateClient($clientName, $user);

                $payment = PaymentFactory::create($this->company->id, $user->id, $client->id);
                $payment->amount = $amount;
                $payment->currency_id = $currencyId;
                $payment->date = $date;
                $payment->status_id = Payment::STATUS_COMPLETED;
                $payment->type_id = PaymentType::BANK_TRANSFER;
                $payment->gateway_type_id = GatewayType::BANK_TRANSFER;
                $payment->company_gateway_id = $gateway->id;
                $payment->transaction_reference = $txRef;
                $payment->private_notes = trim($titulo . ($descricao ? " - {$descricao}" : '')) ?: 'Recebimento Banco Inter';
                $payment->number = $this->getNextPaymentNumber($client, $payment);

                $pair = $this->resolveIncomeCategory($categoryService, $tipoTransacao, $titulo, $descricao);
                $payment->cashbook_category_id = $pair['category_id'];
                $payment->cashbook_subcategory_id = $pair['subcategory_id'];
                $payment->saveQuietly();

                $incomeCreated++;
            } else {
                $exists = Expense::where('company_id', $this->company->id)
                    ->where('transaction_reference', $txRef)
                    ->exists();
                if ($exists) {
                    $skipped++;
                    continue;
                }

                $vendorName = $this->extractCounterparty($descricao, $titulo, 'Banco Inter - Saídas');
                $vendor = $this->findOrCreateVendor($vendorName, $user);

                $expense = ExpenseFactory::create($this->company->id, $user->id);
                $expense->amount = $amount;
                $expense->currency_id = $currencyId;
                $expense->date = $date;
                $expense->payment_date = $date;
                $expense->payment_type_id = PaymentType::BANK_TRANSFER;
                $expense->vendor_id = $vendor->id;
                $expense->transaction_reference = $txRef;
                $expense->public_notes = trim($titulo . ($descricao ? " - {$descricao}" : '')) ?: 'Movimentação Banco Inter';
                $expense->private_notes = "Sincronizado via Banco Inter API (Tipo: {$tipoTransacao})";
                $expense->should_be_invoiced = false;
                $expense->number = $this->getNextExpenseNumber($expense);

                $pair = $this->resolveExpenseCategory($categoryService, $tipoTransacao, $titulo, $descricao);
                $expense->cashbook_category_id = $pair['category_id'];
                $expense->cashbook_subcategory_id = $pair['subcategory_id'];
                $expense->saveQuietly();

                $expenseCreated++;
            }
        }

        return [
            'success' => true,
            'scanned' => $scanned,
            'income_created' => $incomeCreated,
            'expense_created' => $expenseCreated,
            'skipped' => $skipped,
            'message' => "Sincronização Banco Inter concluída: {$incomeCreated} ganhos e {$expenseCreated} despesas importadas ({$skipped} já sincronizadas anteriormente).",
        ];
    }

    private function extractCounterparty(string $desc, string $title, string $fallback): string
    {
        $clean = trim($desc ?: $title);
        if ($clean === '') {
            return $fallback;
        }
        return mb_substr($clean, 0, 120);
    }

    private function findOrCreateClient(string $name, User $user): Client
    {
        $client = Client::where('company_id', $this->company->id)->where('name', $name)->first();
        if (! $client) {
            $client = ClientFactory::create($this->company->id, $user->id);
            $client->name = $name;
            $client->number = $this->getNextClientNumber($client);
            $client->saveQuietly();
        }
        return $client;
    }

    private function findOrCreateVendor(string $name, User $user): Vendor
    {
        $vendor = Vendor::where('company_id', $this->company->id)->where('name', $name)->first();
        if (! $vendor) {
            $vendor = VendorFactory::create($this->company->id, $user->id);
            $vendor->name = $name;
            $vendor->saveQuietly();
        }
        return $vendor;
    }

    private function resolveIncomeCategory(CashbookCategoryService $svc, string $tipo, string $titulo, string $desc): array
    {
        $haystack = mb_strtolower($tipo . ' ' . $titulo . ' ' . $desc);
        if (str_contains($haystack, 'pix')) {
            return $svc->findOrCreatePair($this->company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Recebimentos PIX');
        }
        if (str_contains($haystack, 'boleto') || str_contains($haystack, 'cobranca')) {
            return $svc->findOrCreatePair($this->company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Boletos Recebidos');
        }
        if (str_contains($haystack, 'estorno') || str_contains($haystack, 'devolucao')) {
            return $svc->findOrCreatePair($this->company, 'Receitas Financeiras', 'income', '#06b6d4', 'Estornos & Reembolsos');
        }
        if (str_contains($haystack, 'juros') || str_contains($haystack, 'rendimento') || str_contains($haystack, 'cashback')) {
            return $svc->findOrCreatePair($this->company, 'Receitas Financeiras', 'income', '#06b6d4', 'Rendimentos & Juros');
        }
        return $svc->findOrCreatePair($this->company, 'Receitas de Vendas & Serviços', 'income', '#10b981', 'Recebimentos Banco Inter');
    }

    private function resolveExpenseCategory(CashbookCategoryService $svc, string $tipo, string $titulo, string $desc): array
    {
        $haystack = mb_strtolower($tipo . ' ' . $titulo . ' ' . $desc);
        if (preg_match('/(tarifa|taxa|iof|juros|anuidade)/u', $haystack)) {
            return $svc->findOrCreatePair($this->company, 'Taxas & Tarifas', 'expense', '#f59e0b', 'Taxas Bancárias');
        }
        if (str_contains($haystack, 'pix') || str_contains($haystack, 'ted') || str_contains($haystack, 'transfer')) {
            return $svc->findOrCreatePair($this->company, 'Transferências & Pagamentos', 'expense', '#6366f1', 'Transferências PIX Enviadas');
        }
        if (preg_match('/(pagamento|boleto|darf|das|tributo|imposto|guia)/u', $haystack)) {
            if (preg_match('/(darf|das|tributo|imposto)/u', $haystack)) {
                return $svc->findOrCreatePair($this->company, 'Impostos & Contabilidade', 'expense', '#f97316', 'Impostos & Tributos');
            }
            return $svc->findOrCreatePair($this->company, 'Transferências & Pagamentos', 'expense', '#6366f1', 'Pagamento de Contas');
        }
        if (str_contains($haystack, 'cartao') || str_contains($haystack, 'cartão') || str_contains($haystack, 'debito')) {
            return $svc->findOrCreatePair($this->company, 'Cartão Corporativo', 'expense', '#ef4444', 'Compras Online');
        }
        return $svc->findOrCreatePair($this->company, 'Despesas Operacionais', 'expense', '#64748b', 'Despesas Gerais');
    }
}
