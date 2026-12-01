/**
 * Invoice Ninja (https://invoiceninja.com).
 * GestoreMio - Módulo Livro Caixa (com Categorias e Subcategorias)
 */

import { useQuery, useQueryClient } from '@tanstack/react-query';
import classNames from 'classnames';
import dayjs from 'dayjs';
import { useCallback, useEffect, useMemo, useState } from 'react';
import {
  ArrowDownRight,
  ArrowUpRight,
  BarChart2,
  Calendar,
  Check,
  Download,
  Filter,
  Folder,
  Layers,
  PieChart,
  RefreshCw,
  Search,
  Tag,
  TrendingDown,
  TrendingUp,
  X,
} from 'react-feather';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { useColorScheme } from '$app/common/colors';
import { endpoint } from '$app/common/helpers';
import { request } from '$app/common/helpers/request';
import { toast } from '$app/common/helpers/toast/toast';
import { useFormatMoney } from '$app/common/hooks/money/useFormatMoney';
import { useCurrentCompany } from '$app/common/hooks/useCurrentCompany';
import { useTitle } from '$app/common/hooks/useTitle';
import { Badge } from '$app/components/Badge';
import { Card } from '$app/components/cards';
import { Default } from '$app/components/layouts/Default';
import { Spinner } from '$app/components/Spinner';
import { CategoryManagerModal } from './CategoryManagerModal';
import { CategorySummaryPanel } from './CategorySummaryPanel';
import { InlineCategoryCell } from './InlineCategoryCell';
import {
  CashbookCategory,
  CashbookItem,
  CashbookMeta,
  hexToRgba,
} from './types';

export type { CashbookItem, CashbookMeta };

interface ApiResponse {
  data: CashbookItem[];
  meta: CashbookMeta;
}

interface CategoriesApiResponse {
  data: CashbookCategory[];
}

type PeriodPreset =
  | '7d'
  | '14d'
  | '1m'
  | '2m'
  | '6m'
  | '1y'
  | 'all'
  | 'custom';

const PERIOD_OPTIONS: { id: PeriodPreset; label: string }[] = [
  { id: '7d', label: '7 Dias' },
  { id: '14d', label: '14 Dias' },
  { id: '1m', label: '1 Mês' },
  { id: '2m', label: '2 Meses' },
  { id: '6m', label: '6 Meses' },
  { id: '1y', label: '1 Ano' },
  { id: 'all', label: 'Tudo' },
  { id: 'custom', label: 'Personalizado' },
];

export default function Cashbook() {
  const [t] = useTranslation();
  useTitle(String(t('cashbook', { defaultValue: 'Livro Caixa' })));

  const colors = useColorScheme();
  const formatMoney = useFormatMoney();
  const company = useCurrentCompany();
  const queryClient = useQueryClient();

  // Estados dos filtros
  const [period, setPeriod] = useState<PeriodPreset>('1m');
  const [startDate, setStartDate] = useState<string>('');
  const [endDate, setEndDate] = useState<string>('');
  const [search, setSearch] = useState<string>('');
  const [typeFilter, setTypeFilter] = useState<'all' | 'income' | 'expense'>('all');
  const [categoryFilter, setCategoryFilter] = useState<string>('all');
  const [subcategoryFilter, setSubcategoryFilter] = useState<string>('all');

  // Estados de UI
  const [isExporting, setIsExporting] = useState<string | null>(null);
  const [isSyncingAsaas, setIsSyncingAsaas] = useState<boolean>(false);
  const [isSyncingInter, setIsSyncingInter] = useState<boolean>(false);
  const [showCategoryModal, setShowCategoryModal] = useState<boolean>(false);
  const [showCategorySummary, setShowCategorySummary] = useState<boolean>(false);

  // Seleção em massa para categorização rápida
  const [selectedIds, setSelectedIds] = useState<Set<string>>(new Set());
  const [bulkCategoryId, setBulkCategoryId] = useState<string>('');
  const [bulkSubcategoryId, setBulkSubcategoryId] = useState<string>('');
  const [isBulkSaving, setIsBulkSaving] = useState<boolean>(false);

  // Paginação
  const [currentPage, setCurrentPage] = useState<number>(1);
  const pageSize = 25;

  // Carregamento da árvore de Categorias e Subcategorias
  const { data: categoriesResponse, refetch: refetchCategories } =
    useQuery<CategoriesApiResponse>({
      queryKey: ['cashbook-categories'],
      queryFn: () =>
        request('GET', endpoint('/api/v1/cashbook/categories')).then(
          (response) => response.data
        ),
      staleTime: 60000,
    });

  const categories = categoriesResponse?.data ?? [];

  // Categorias filtradas conforme tipo selecionado (para os filtros)
  const filterableCategories = useMemo(() => {
    if (typeFilter === 'all') return categories;
    return categories.filter(
      (cat) => cat.type === 'both' || cat.type === typeFilter
    );
  }, [categories, typeFilter]);

  // Subcategorias disponíveis no filtro de subcategoria (cascata inteligente)
  const availableFilterSubcategories = useMemo(() => {
    if (categoryFilter === 'uncategorized') {
      return [];
    }
    if (categoryFilter !== 'all') {
      const selectedCat = categories.find(
        (c) => String(c.id) === categoryFilter
      );
      return selectedCat
        ? selectedCat.subcategories.map((sub) => ({
            ...sub,
            parentName: selectedCat.name,
            parentColor: selectedCat.color,
          }))
        : [];
    }

    return filterableCategories.flatMap((cat) =>
      cat.subcategories.map((sub) => ({
        ...sub,
        parentName: cat.name,
        parentColor: cat.color,
      }))
    );
  }, [categories, filterableCategories, categoryFilter]);

  // Subcategorias disponíveis na barra de ação em massa
  const bulkSubcategories = useMemo(() => {
    if (!bulkCategoryId) return [];
    const cat = categories.find((c) => String(c.id) === bulkCategoryId);
    return cat?.subcategories ?? [];
  }, [categories, bulkCategoryId]);

  // Montagem da query string
  const queryParams = useMemo(() => {
    const params = new URLSearchParams();
    params.set('period', period);
    if (period === 'custom') {
      if (startDate) params.set('start_date', startDate);
      if (endDate) params.set('end_date', endDate);
    }
    if (search.trim()) {
      params.set('search', search.trim());
    }
    if (typeFilter !== 'all') {
      params.set('type', typeFilter);
    }
    if (categoryFilter !== 'all') {
      params.set('category_id', categoryFilter);
    }
    if (subcategoryFilter !== 'all') {
      params.set('subcategory_id', subcategoryFilter);
    }
    return params.toString();
  }, [
    period,
    startDate,
    endDate,
    search,
    typeFilter,
    categoryFilter,
    subcategoryFilter,
  ]);

  // Carregamento dos dados do Livro Caixa
  const {
    data: apiResponse,
    isLoading,
    isFetching,
    refetch,
  } = useQuery<ApiResponse>({
    queryKey: ['cashbook', queryParams],
    queryFn: () =>
      request('GET', endpoint(`/api/v1/cashbook?${queryParams}`)).then(
        (response) => response.data
      ),
    staleTime: 30000,
  });

  const items = apiResponse?.data ?? [];
  const meta = apiResponse?.meta;
  const totals = meta?.totals ?? {
    income: 0,
    expense: 0,
    net_profit: 0,
    profit_margin: 0,
    expense_ratio: 0,
    income_count: 0,
    expense_count: 0,
    total_count: 0,
    uncategorized_count: 0,
  };
  const categorySummary = meta?.category_summary ?? [];

  // Limpar seleções quando os filtros mudam
  useEffect(() => {
    setSelectedIds(new Set());
  }, [queryParams]);

  // Itens paginados
  const totalPages = Math.ceil(items.length / pageSize) || 1;
  const paginatedItems = useMemo(() => {
    const start = (currentPage - 1) * pageSize;
    return items.slice(start, start + pageSize);
  }, [items, currentPage, pageSize]);

  // Helpers para atualizar dados e categorias juntos
  const refreshAll = useCallback(() => {
    queryClient.invalidateQueries({ queryKey: ['cashbook'] });
    queryClient.invalidateQueries({ queryKey: ['cashbook-categories'] });
  }, [queryClient]);

  // Troca de período
  const handlePeriodChange = (newPeriod: PeriodPreset) => {
    setPeriod(newPeriod);
    setCurrentPage(1);
    if (newPeriod !== 'custom') {
      setStartDate('');
      setEndDate('');
    }
  };

  // Troca de categoria no filtro (reseta subcategoria se incompatível)
  const handleCategoryFilterChange = (newCatId: string) => {
    setCategoryFilter(newCatId);
    setSubcategoryFilter('all');
    setCurrentPage(1);
  };

  // Troca de subcategoria no filtro
  const handleSubcategoryFilterChange = (newSubId: string) => {
    setSubcategoryFilter(newSubId);
    setCurrentPage(1);
  };

  // Limpar todos os filtros (exceto período)
  const hasActiveFilters =
    typeFilter !== 'all' ||
    categoryFilter !== 'all' ||
    subcategoryFilter !== 'all' ||
    search.trim().length > 0;

  const clearAllFilters = () => {
    setTypeFilter('all');
    setCategoryFilter('all');
    setSubcategoryFilter('all');
    setSearch('');
    setCurrentPage(1);
  };

  // Seleção em massa
  const allPageSelected =
    paginatedItems.length > 0 &&
    paginatedItems.every((item) => selectedIds.has(item.id));

  const toggleSelectPage = () => {
    setSelectedIds((prev) => {
      const next = new Set(prev);
      if (allPageSelected) {
        paginatedItems.forEach((item) => next.delete(item.id));
      } else {
        paginatedItems.forEach((item) => next.add(item.id));
      }
      return next;
    });
  };

  const toggleSelectItem = (id: string) => {
    setSelectedIds((prev) => {
      const next = new Set(prev);
      if (next.has(id)) {
        next.delete(id);
      } else {
        next.add(id);
      }
      return next;
    });
  };

  const selectAllFiltered = () => {
    setSelectedIds(new Set(items.map((i) => i.id)));
  };

  const handleBulkCategorize = async (clearCategory = false) => {
    if (selectedIds.size === 0) return;
    if (!clearCategory && !bulkCategoryId) {
      toast.error('Selecione uma categoria para aplicar em massa.');
      return;
    }

    const selectedTransactions = items
      .filter((i) => selectedIds.has(i.id))
      .map((i) => ({ type: i.type, raw_id: i.raw_id }));

    if (selectedTransactions.length === 0) return;

    setIsBulkSaving(true);
    try {
      const res = await request(
        'POST',
        endpoint('/api/v1/cashbook/transactions/bulk_categorize'),
        {
          transactions: selectedTransactions,
          cashbook_category_id: clearCategory ? null : Number(bulkCategoryId),
          cashbook_subcategory_id:
            clearCategory || !bulkSubcategoryId
              ? null
              : Number(bulkSubcategoryId),
        }
      );
      toast.success(
        res?.data?.message ||
          `${selectedTransactions.length} lançamento(s) categorizado(s) com sucesso!`
      );
      setSelectedIds(new Set());
      setBulkCategoryId('');
      setBulkSubcategoryId('');
      refreshAll();
    } catch (error: any) {
      toast.error(
        error?.response?.data?.message ||
          'Erro ao aplicar categoria em massa.'
      );
    } finally {
      setIsBulkSaving(false);
    }
  };

  // Exportação (XLSX ou PDF)
  const handleExport = useCallback(
    (format: 'xlsx' | 'pdf') => {
      setIsExporting(format);
      toast.processing();

      const exportParams = new URLSearchParams(queryParams);
      exportParams.set('format', format);

      request(
        'GET',
        endpoint(`/api/v1/cashbook/export?${exportParams.toString()}`),
        {},
        { responseType: 'blob' }
      )
        .then((response) => {
          const mimeType =
            format === 'xlsx'
              ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
              : 'application/pdf';

          const blob = new Blob([response.data], { type: mimeType });
          const url = window.URL.createObjectURL(blob);
          const link = document.createElement('a');
          link.href = url;

          const contentDisposition = response.headers['content-disposition'];
          let filename = `livro_caixa_${dayjs().format('YYYY-MM-DD')}.${format}`;
          if (contentDisposition) {
            const filenameMatch = contentDisposition.match(
              /filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/
            );
            if (filenameMatch?.[1]) {
              filename = filenameMatch[1].replace(/['"]/g, '');
            }
          }

          link.setAttribute('download', filename);
          document.body.appendChild(link);
          link.click();
          link.remove();
          window.URL.revokeObjectURL(url);

          toast.success(
            String(
              t('export_success', {
                defaultValue: `Arquivo ${format.toUpperCase()} exportado com sucesso!`,
              })
            )
          );
        })
        .catch((error) => {
          console.error('Export error:', error);
          toast.error(
            String(
              t('export_failed', {
                defaultValue: 'Não foi possível exportar o arquivo.',
              })
            )
          );
        })
        .finally(() => {
          setIsExporting(null);
        });
    },
    [queryParams, t]
  );

  // Sincronização direta com a API do Asaas (Receitas e Despesas)
  const handleSyncAsaas = useCallback(
    (mode: 'both' | 'income' | 'expense' = 'both') => {
      setIsSyncingAsaas(true);
      request('POST', endpoint('/api/v1/cashbook/sync_asaas'), {
        period,
        start_date: period === 'custom' ? startDate : undefined,
        end_date: period === 'custom' ? endDate : undefined,
        mode,
      })
        .then((response) => {
          const resData = response.data;
          const msg =
            resData?.message || 'Sincronização com Asaas concluída com sucesso!';
          toast.success(msg);
          refreshAll();
        })
        .catch((error) => {
          console.error('Asaas sync error:', error);
          const errMsg =
            error?.response?.data?.message || 'Erro ao sincronizar com Asaas.';
          toast.error(errMsg);
        })
        .finally(() => {
          setIsSyncingAsaas(false);
        });
    },
    [period, startDate, endDate, refreshAll]
  );

  // Sincronização direta com o extrato do Banco Inter
  const handleSyncInter = useCallback(() => {
    setIsSyncingInter(true);
    request('POST', endpoint('/api/v1/cashbook/sync_inter'), {
      period,
      start_date: period === 'custom' ? startDate : undefined,
      end_date: period === 'custom' ? endDate : undefined,
    })
      .then((response) => {
        const msg =
          response.data?.message ||
          'Sincronização com Banco Inter concluída com sucesso!';
        toast.success(msg);
        refreshAll();
      })
      .catch((error) => {
        const errMsg =
          error?.response?.data?.message ||
          'Erro ao sincronizar com Banco Inter.';
        toast.error(errMsg);
      })
      .finally(() => {
        setIsSyncingInter(false);
      });
  }, [period, startDate, endDate, refreshAll]);

  // Formatação segura de moeda
  const formatVal = (val: number): string => {
    return String(
      formatMoney(
        val,
        company?.settings.country_id,
        company?.settings.currency_id
      )
    );
  };

  // Resolve nomes/cores ativos para chips de filtro
  const selectedCategoryObj = useMemo(
    () => categories.find((c) => String(c.id) === categoryFilter) ?? null,
    [categories, categoryFilter]
  );
  const selectedSubcategoryObj = useMemo(
    () =>
      availableFilterSubcategories.find(
        (s) => String(s.id) === subcategoryFilter
      ) ?? null,
    [availableFilterSubcategories, subcategoryFilter]
  );

  return (
    <Default
      title={t('cashbook', { defaultValue: 'Livro Caixa' })}
      breadcrumbs={[
        { name: t('dashboard', { defaultValue: 'Início' }), href: '/dashboard' },
        { name: t('cashbook', { defaultValue: 'Livro Caixa' }), href: '/cashbook' },
      ]}
      topRight={
        <div className="flex items-center flex-wrap gap-2">
          {/* Botão Gerenciar Categorias */}
          <button
            type="button"
            onClick={() => setShowCategoryModal(true)}
            className="flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded text-white shadow-sm transition hover:opacity-90"
            style={{ backgroundColor: '#6366f1' }}
            title="Criar, editar e organizar Categorias e Subcategorias do Livro Caixa"
          >
            <Layers size={14} />
            <span>Categorias</span>
          </button>

          {/* Botão Sincronizar Asaas */}
          <button
            type="button"
            onClick={() => handleSyncAsaas('both')}
            disabled={isSyncingAsaas || isFetching}
            className="flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded text-white shadow-sm transition hover:opacity-90 disabled:opacity-50"
            style={{ backgroundColor: '#0284c7' }}
            title="Sincronizar receitas e despesas diretamente da conta Asaas"
          >
            {isSyncingAsaas ? (
              <span className="inline-flex w-3.5 h-3.5">
                <Spinner variant="light" />
              </span>
            ) : (
              <RefreshCw
                size={14}
                className={classNames({ 'animate-spin': isSyncingAsaas })}
              />
            )}
            <span>Sincronizar Asaas</span>
          </button>

          {/* Botão Sincronizar Banco Inter */}
          <button
            type="button"
            onClick={handleSyncInter}
            disabled={isSyncingInter || isFetching}
            className="flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded text-white shadow-sm transition hover:opacity-90 disabled:opacity-50"
            style={{ backgroundColor: '#ea580c' }}
            title="Sincronizar extrato (entradas, saídas e Pix) diretamente da conta Banco Inter"
          >
            {isSyncingInter ? (
              <span className="inline-flex w-3.5 h-3.5">
                <Spinner variant="light" />
              </span>
            ) : (
              <RefreshCw
                size={14}
                className={classNames({ 'animate-spin': isSyncingInter })}
              />
            )}
            <span>Sincronizar Inter</span>
          </button>

          {/* Botão de Atualizar */}
          <button
            type="button"
            onClick={() => {
              refetch();
              refetchCategories();
            }}
            disabled={isFetching}
            className="flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded border transition shadow-sm hover:opacity-80"
            style={{
              borderColor: colors.$24,
              backgroundColor: colors.$1,
              color: colors.$3,
            }}
            title={String(t('refresh', { defaultValue: 'Atualizar' }))}
          >
            <RefreshCw
              size={14}
              className={classNames({ 'animate-spin': isFetching })}
            />
            <span className="hidden sm:inline">
              {t('refresh', { defaultValue: 'Atualizar' })}
            </span>
          </button>

          {/* Botão Exportar XLSX */}
          <button
            type="button"
            onClick={() => handleExport('xlsx')}
            disabled={isExporting !== null}
            className="flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded text-white shadow-sm transition hover:opacity-90 disabled:opacity-50"
            style={{ backgroundColor: '#15803d' }}
          >
            {isExporting === 'xlsx' ? (
              <span className="inline-flex w-3.5 h-3.5">
                <Spinner variant="light" />
              </span>
            ) : (
              <Download size={14} />
            )}
            <span>Exportar XLSX</span>
          </button>

          {/* Botão Exportar PDF */}
          <button
            type="button"
            onClick={() => handleExport('pdf')}
            disabled={isExporting !== null}
            className="flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded text-white shadow-sm transition hover:opacity-90 disabled:opacity-50"
            style={{ backgroundColor: '#dc2626' }}
          >
            {isExporting === 'pdf' ? (
              <span className="inline-flex w-3.5 h-3.5">
                <Spinner variant="light" />
              </span>
            ) : (
              <Download size={14} />
            )}
            <span>Exportar PDF</span>
          </button>
        </div>
      }
    >
      <div className="space-y-5">
        {/* CARDS DE RESUMO (KPIs) */}
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          {/* Card 1: Ganhos */}
          <Card
            className="p-5 shadow-sm rounded-lg border transition-all"
            style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}
          >
            <div className="flex items-center justify-between">
              <div>
                <span className="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                  Total Ganhos (Entradas)
                </span>
                <div className="text-2xl font-bold mt-1 text-emerald-600 dark:text-emerald-400">
                  {formatVal(totals.income)}
                </div>
              </div>
              <div className="w-10 h-10 rounded-full flex items-center justify-center bg-emerald-100 dark:bg-emerald-950 text-emerald-600 dark:text-emerald-400">
                <ArrowUpRight size={22} />
              </div>
            </div>
            <div className="mt-3 flex items-center text-xs text-gray-500 dark:text-gray-400">
              <span className="font-medium text-emerald-600 dark:text-emerald-400 mr-1">
                {totals.income_count}
              </span>
              <span>lançamento(s) de receita</span>
            </div>
          </Card>

          {/* Card 2: Gastos */}
          <Card
            className="p-5 shadow-sm rounded-lg border transition-all"
            style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}
          >
            <div className="flex items-center justify-between">
              <div>
                <span className="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                  Total Gastos (Despesas)
                </span>
                <div className="text-2xl font-bold mt-1 text-rose-600 dark:text-rose-400">
                  {formatVal(totals.expense)}
                </div>
              </div>
              <div className="w-10 h-10 rounded-full flex items-center justify-center bg-rose-100 dark:bg-rose-950 text-rose-600 dark:text-rose-400">
                <ArrowDownRight size={22} />
              </div>
            </div>
            <div className="mt-3 flex items-center text-xs text-gray-500 dark:text-gray-400">
              <span className="font-medium text-rose-600 dark:text-rose-400 mr-1">
                {totals.expense_count}
              </span>
              <span>despesa(s) registradas</span>
            </div>
          </Card>

          {/* Card 3: Lucro Líquido */}
          <Card
            className="p-5 shadow-sm rounded-lg border transition-all"
            style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}
          >
            <div className="flex items-center justify-between">
              <div>
                <span className="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                  Lucro Líquido / Saldo
                </span>
                <div
                  className={classNames('text-2xl font-bold mt-1', {
                    'text-emerald-600 dark:text-emerald-400':
                      totals.net_profit >= 0,
                    'text-rose-600 dark:text-rose-400': totals.net_profit < 0,
                  })}
                >
                  {formatVal(totals.net_profit)}
                </div>
              </div>
              <div
                className={classNames(
                  'w-10 h-10 rounded-full flex items-center justify-center',
                  {
                    'bg-emerald-100 dark:bg-emerald-950 text-emerald-600 dark:text-emerald-400':
                      totals.net_profit >= 0,
                    'bg-rose-100 dark:bg-rose-950 text-rose-600 dark:text-rose-400':
                      totals.net_profit < 0,
                  }
                )}
              >
                {totals.net_profit >= 0 ? (
                  <TrendingUp size={22} />
                ) : (
                  <TrendingDown size={22} />
                )}
              </div>
            </div>
            <div className="mt-3 flex items-center text-xs text-gray-500 dark:text-gray-400">
              <span>Resultado do período apurado</span>
            </div>
          </Card>

          {/* Card 4: Margem e Índices */}
          <Card
            className="p-5 shadow-sm rounded-lg border transition-all"
            style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}
          >
            <div className="flex items-center justify-between">
              <div>
                <span className="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                  Margem de Lucro
                </span>
                <div
                  className={classNames('text-2xl font-bold mt-1', {
                    'text-emerald-600 dark:text-emerald-400':
                      totals.profit_margin >= 0,
                    'text-rose-600 dark:text-rose-400':
                      totals.profit_margin < 0,
                  })}
                >
                  {totals.profit_margin}%
                </div>
              </div>
              <div className="w-10 h-10 rounded-full flex items-center justify-center bg-blue-100 dark:bg-blue-950 text-blue-600 dark:text-blue-400">
                <PieChart size={22} />
              </div>
            </div>

            <div className="mt-3">
              <div className="w-full bg-gray-200 dark:bg-gray-700 h-1.5 rounded-full overflow-hidden">
                <div
                  className={classNames('h-full transition-all', {
                    'bg-emerald-500': totals.profit_margin >= 0,
                    'bg-rose-500': totals.profit_margin < 0,
                  })}
                  style={{
                    width: `${Math.min(Math.max(totals.profit_margin, 0), 100)}%`,
                  }}
                />
              </div>
              <div className="mt-1.5 flex justify-between text-[11px] text-gray-500 dark:text-gray-400">
                <span>Índice Despesas: {totals.expense_ratio}%</span>
                <span>Total: {totals.total_count} itens</span>
              </div>
            </div>
          </Card>
        </div>

        {/* BARRA DE FILTROS INTEGRADA (PERÍODO, TIPO, CATEGORIA, SUBCATEGORIA E BUSCA) */}
        <Card
          className="p-4 rounded-lg shadow-sm border space-y-3.5"
          style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}
        >
          {/* Linha 1: Períodos Rápidos + Tipo + Toggle Resumo por Categoria */}
          <div
            className="flex flex-wrap items-center justify-between gap-3 border-b pb-3"
            style={{ borderColor: colors.$24 }}
          >
            <div className="flex items-center gap-2 flex-wrap">
              <span className="text-xs font-semibold text-gray-500 dark:text-gray-400 flex items-center gap-1">
                <Calendar size={13} />
                <span>Período:</span>
              </span>
              {PERIOD_OPTIONS.map((opt) => (
                <button
                  key={opt.id}
                  type="button"
                  onClick={() => handlePeriodChange(opt.id)}
                  className={classNames(
                    'px-2.5 py-1 text-xs rounded-md font-medium transition',
                    {
                      'bg-primary-500 text-white shadow-xs font-semibold':
                        period === opt.id,
                      'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800':
                        period !== opt.id,
                    }
                  )}
                  style={
                    period === opt.id
                      ? { backgroundColor: colors.$3, color: colors.$1 }
                      : {}
                  }
                >
                  {opt.label}
                </button>
              ))}
            </div>

            <div className="flex items-center gap-2 flex-wrap">
              {/* Toggle Resumo por Categoria */}
              <button
                type="button"
                onClick={() => setShowCategorySummary((v) => !v)}
                className={classNames(
                  'flex items-center gap-1.5 px-2.5 py-1 text-xs rounded-lg border font-medium transition',
                  showCategorySummary
                    ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                    : 'text-gray-600 dark:text-gray-300 hover:border-indigo-400'
                )}
                style={
                  !showCategorySummary
                    ? { borderColor: colors.$24, backgroundColor: colors.$1 }
                    : undefined
                }
                title="Exibir ou ocultar o resumo financeiro agrupado por categoria e subcategoria"
              >
                <BarChart2 size={13} />
                <span>Resumo por Categoria</span>
              </button>

              {/* Filtro por Tipo (Todos, Ganhos, Gastos) */}
              <div
                className="flex items-center rounded-lg border p-0.5"
                style={{ borderColor: colors.$24 }}
              >
                <button
                  type="button"
                  onClick={() => {
                    setTypeFilter('all');
                    setCurrentPage(1);
                  }}
                  className={classNames(
                    'px-3 py-1 text-xs rounded font-medium transition',
                    {
                      'bg-gray-200 dark:bg-gray-700 font-semibold shadow-xs':
                        typeFilter === 'all',
                      'text-gray-500': typeFilter !== 'all',
                    }
                  )}
                >
                  Todos
                </button>
                <button
                  type="button"
                  onClick={() => {
                    setTypeFilter('income');
                    setCurrentPage(1);
                  }}
                  className={classNames(
                    'px-3 py-1 text-xs rounded font-medium transition',
                    {
                      'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 font-semibold shadow-xs':
                        typeFilter === 'income',
                      'text-gray-500': typeFilter !== 'income',
                    }
                  )}
                >
                  Ganhos
                </button>
                <button
                  type="button"
                  onClick={() => {
                    setTypeFilter('expense');
                    setCurrentPage(1);
                  }}
                  className={classNames(
                    'px-3 py-1 text-xs rounded font-medium transition',
                    {
                      'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300 font-semibold shadow-xs':
                        typeFilter === 'expense',
                      'text-gray-500': typeFilter !== 'expense',
                    }
                  )}
                >
                  Gastos
                </button>
              </div>
            </div>
          </div>

          {/* Linha 2: Busca + Filtro Categoria + Filtro Subcategoria + Datas */}
          <div className="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
            {/* Input de Busca */}
            <div className="relative md:col-span-5">
              <Search
                size={15}
                className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"
              />
              <input
                type="text"
                value={search}
                onChange={(e) => {
                  setSearch(e.target.value);
                  setCurrentPage(1);
                }}
                placeholder="Pesquisar cliente, fornecedor, categoria, subcategoria, referência..."
                className="w-full pl-9 pr-8 py-2 text-xs rounded-lg border focus:outline-none focus:ring-1 focus:ring-indigo-500 transition shadow-2xs"
                style={{
                  borderColor: colors.$24,
                  backgroundColor: colors.$1,
                  color: colors.$3,
                }}
              />
              {search && (
                <button
                  type="button"
                  onClick={() => {
                    setSearch('');
                    setCurrentPage(1);
                  }}
                  className="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
                >
                  <X size={14} />
                </button>
              )}
            </div>

            {/* Filtro por Categoria */}
            <div className="md:col-span-3">
              <div className="relative">
                <Folder
                  size={13}
                  className="absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none"
                  style={{
                    color: selectedCategoryObj?.color || '#6366f1',
                  }}
                />
                <select
                  value={categoryFilter}
                  onChange={(e) => handleCategoryFilterChange(e.target.value)}
                  className="w-full pl-8 pr-7 py-2 text-xs rounded-lg border focus:outline-none focus:ring-1 focus:ring-indigo-500 transition shadow-2xs cursor-pointer"
                  style={{
                    borderColor:
                      categoryFilter !== 'all'
                        ? selectedCategoryObj?.color || '#6366f1'
                        : colors.$24,
                    backgroundColor: colors.$1,
                    color: colors.$3,
                  }}
                  aria-label="Filtrar por Categoria"
                >
                  <option value="all">Todas as categorias</option>
                  <option value="uncategorized">Sem categoria</option>
                  {filterableCategories.map((cat) => (
                    <option key={cat.id} value={String(cat.id)}>
                      {cat.name} ({cat.total_count})
                    </option>
                  ))}
                </select>
              </div>
            </div>

            {/* Filtro por Subcategoria (cascata) */}
            <div className="md:col-span-4">
              <div className="relative">
                <Tag
                  size={13}
                  className="absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none"
                  style={{
                    color:
                      selectedSubcategoryObj?.color ||
                      selectedCategoryObj?.color ||
                      '#94a3b8',
                  }}
                />
                <select
                  value={subcategoryFilter}
                  onChange={(e) => handleSubcategoryFilterChange(e.target.value)}
                  disabled={categoryFilter === 'uncategorized'}
                  className="w-full pl-8 pr-7 py-2 text-xs rounded-lg border focus:outline-none focus:ring-1 focus:ring-indigo-500 transition shadow-2xs cursor-pointer disabled:opacity-50"
                  style={{
                    borderColor:
                      subcategoryFilter !== 'all'
                        ? selectedSubcategoryObj?.color ||
                          selectedCategoryObj?.color ||
                          '#6366f1'
                        : colors.$24,
                    backgroundColor: colors.$1,
                    color: colors.$3,
                  }}
                  aria-label="Filtrar por Subcategoria"
                >
                  <option value="all">
                    {categoryFilter !== 'all' &&
                    categoryFilter !== 'uncategorized'
                      ? 'Todas as subcategorias desta categoria'
                      : 'Todas as subcategorias'}
                  </option>
                  <option value="uncategorized">Sem subcategoria</option>
                  {categoryFilter !== 'all' &&
                  categoryFilter !== 'uncategorized'
                    ? availableFilterSubcategories.map((sub) => (
                        <option key={sub.id} value={String(sub.id)}>
                          {sub.name} ({sub.total_count})
                        </option>
                      ))
                    : filterableCategories
                        .filter((cat) => cat.subcategories.length > 0)
                        .map((cat) => (
                          <optgroup key={cat.id} label={cat.name}>
                            {cat.subcategories.map((sub) => (
                              <option key={sub.id} value={String(sub.id)}>
                                {sub.name} ({sub.total_count})
                              </option>
                            ))}
                          </optgroup>
                        ))}
                </select>
              </div>
            </div>
          </div>

          {/* Datas customizadas */}
          {period === 'custom' && (
            <div className="flex flex-wrap items-center gap-3 pt-1">
              <div className="flex items-center gap-1.5">
                <span className="text-xs text-gray-500 whitespace-nowrap">
                  De:
                </span>
                <input
                  type="date"
                  value={startDate}
                  onChange={(e) => {
                    setStartDate(e.target.value);
                    setCurrentPage(1);
                  }}
                  className="px-2.5 py-1.5 text-xs rounded-lg border focus:outline-none shadow-2xs"
                  style={{
                    borderColor: colors.$24,
                    backgroundColor: colors.$1,
                    color: colors.$3,
                  }}
                />
              </div>
              <div className="flex items-center gap-1.5">
                <span className="text-xs text-gray-500 whitespace-nowrap">
                  Até:
                </span>
                <input
                  type="date"
                  value={endDate}
                  onChange={(e) => {
                    setEndDate(e.target.value);
                    setCurrentPage(1);
                  }}
                  className="px-2.5 py-1.5 text-xs rounded-lg border focus:outline-none shadow-2xs"
                  style={{
                    borderColor: colors.$24,
                    backgroundColor: colors.$1,
                    color: colors.$3,
                  }}
                />
              </div>
            </div>
          )}

          {/* Chips de Filtros Ativos */}
          {hasActiveFilters && (
            <div className="flex flex-wrap items-center gap-2 pt-1">
              <span className="text-[11px] font-medium text-gray-500">
                Filtros ativos:
              </span>

              {typeFilter !== 'all' && (
                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-gray-100 dark:bg-gray-800 border border-gray-300 dark:border-gray-700">
                  <span>
                    Tipo: {typeFilter === 'income' ? 'Ganhos' : 'Gastos'}
                  </span>
                  <button
                    type="button"
                    onClick={() => {
                      setTypeFilter('all');
                      setCurrentPage(1);
                    }}
                    className="hover:text-rose-500"
                  >
                    <X size={11} />
                  </button>
                </span>
              )}

              {categoryFilter !== 'all' && (
                <span
                  className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border"
                  style={{
                    backgroundColor: hexToRgba(
                      selectedCategoryObj?.color || '#64748b',
                      0.14
                    ),
                    borderColor: hexToRgba(
                      selectedCategoryObj?.color || '#64748b',
                      0.4
                    ),
                  }}
                >
                  <span
                    className="w-2 h-2 rounded-full"
                    style={{
                      backgroundColor: selectedCategoryObj?.color || '#64748b',
                    }}
                  />
                  <span>
                    Categoria:{' '}
                    {categoryFilter === 'uncategorized'
                      ? 'Sem categoria'
                      : selectedCategoryObj?.name || `#${categoryFilter}`}
                  </span>
                  <button
                    type="button"
                    onClick={() => handleCategoryFilterChange('all')}
                    className="hover:text-rose-500"
                  >
                    <X size={11} />
                  </button>
                </span>
              )}

              {subcategoryFilter !== 'all' && (
                <span
                  className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border"
                  style={{
                    backgroundColor: hexToRgba(
                      selectedSubcategoryObj?.color ||
                        selectedCategoryObj?.color ||
                        '#6366f1',
                      0.14
                    ),
                    borderColor: hexToRgba(
                      selectedSubcategoryObj?.color ||
                        selectedCategoryObj?.color ||
                        '#6366f1',
                      0.4
                    ),
                  }}
                >
                  <Tag size={10} />
                  <span>
                    Subcategoria:{' '}
                    {subcategoryFilter === 'uncategorized'
                      ? 'Sem subcategoria'
                      : selectedSubcategoryObj?.name || `#${subcategoryFilter}`}
                  </span>
                  <button
                    type="button"
                    onClick={() => handleSubcategoryFilterChange('all')}
                    className="hover:text-rose-500"
                  >
                    <X size={11} />
                  </button>
                </span>
              )}

              {search.trim() && (
                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-gray-100 dark:bg-gray-800 border border-gray-300 dark:border-gray-700">
                  <span>Busca: "{search.trim()}"</span>
                  <button
                    type="button"
                    onClick={() => {
                      setSearch('');
                      setCurrentPage(1);
                    }}
                    className="hover:text-rose-500"
                  >
                    <X size={11} />
                  </button>
                </span>
              )}

              <button
                type="button"
                onClick={clearAllFilters}
                className="text-[11px] font-semibold text-indigo-500 hover:underline ml-1"
              >
                Limpar filtros
              </button>
            </div>
          )}
        </Card>

        {/* PAINEL VISUAL DE RESUMO POR CATEGORIA (COLAPSÁVEL) */}
        {showCategorySummary && !isLoading && (
          <CategorySummaryPanel
            summary={categorySummary}
            activeCategoryFilter={categoryFilter}
            activeSubcategoryFilter={subcategoryFilter}
            formatVal={formatVal}
            onSelectCategory={(catVal) => handleCategoryFilterChange(catVal)}
            onSelectSubcategory={(catVal, subVal) => {
              setCategoryFilter(catVal);
              setSubcategoryFilter(subVal);
              setCurrentPage(1);
            }}
          />
        )}

        {/* BARRA DE CATEGORIZAÇÃO EM MASSA */}
        {selectedIds.size > 0 && (
          <div
            className="p-3 rounded-xl border shadow-md flex flex-wrap items-center justify-between gap-3"
            style={{
              borderColor: hexToRgba('#6366f1', 0.45),
              backgroundColor: hexToRgba('#6366f1', 0.08),
            }}
          >
            <div className="flex items-center gap-2.5 text-xs">
              <span className="px-2 py-0.5 rounded-full bg-indigo-600 text-white font-bold">
                {selectedIds.size}
              </span>
              <span className="font-semibold">
                {selectedIds.size === 1
                  ? 'lançamento selecionado'
                  : 'lançamentos selecionados'}
              </span>
              {selectedIds.size < items.length && (
                <button
                  type="button"
                  onClick={selectAllFiltered}
                  className="text-[11px] text-indigo-500 hover:underline font-semibold"
                >
                  Selecionar todos os {items.length} filtrados
                </button>
              )}
            </div>

            <div className="flex flex-wrap items-center gap-2">
              <select
                value={bulkCategoryId}
                onChange={(e) => {
                  setBulkCategoryId(e.target.value);
                  setBulkSubcategoryId('');
                }}
                className="px-2.5 py-1.5 text-xs rounded-lg border focus:outline-none focus:ring-1 focus:ring-indigo-500"
                style={{
                  borderColor: colors.$24,
                  backgroundColor: colors.$1,
                  color: colors.$3,
                }}
              >
                <option value="">Escolher categoria...</option>
                {categories.map((cat) => (
                  <option key={cat.id} value={String(cat.id)}>
                    {cat.name}
                  </option>
                ))}
              </select>

              <select
                value={bulkSubcategoryId}
                onChange={(e) => setBulkSubcategoryId(e.target.value)}
                disabled={!bulkCategoryId || bulkSubcategories.length === 0}
                className="px-2.5 py-1.5 text-xs rounded-lg border focus:outline-none focus:ring-1 focus:ring-indigo-500 disabled:opacity-50"
                style={{
                  borderColor: colors.$24,
                  backgroundColor: colors.$1,
                  color: colors.$3,
                }}
              >
                <option value="">Sem subcategoria</option>
                {bulkSubcategories.map((sub) => (
                  <option key={sub.id} value={String(sub.id)}>
                    {sub.name}
                  </option>
                ))}
              </select>

              <button
                type="button"
                disabled={isBulkSaving || !bulkCategoryId}
                onClick={() => handleBulkCategorize(false)}
                className="flex items-center gap-1 px-3 py-1.5 text-xs font-semibold rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white transition disabled:opacity-50"
              >
                {isBulkSaving ? (
                  <span className="inline-flex w-3.5 h-3.5">
                    <Spinner variant="light" />
                  </span>
                ) : (
                  <Check size={13} />
                )}
                <span>Aplicar</span>
              </button>

              <button
                type="button"
                disabled={isBulkSaving}
                onClick={() => handleBulkCategorize(true)}
                className="px-2.5 py-1.5 text-xs font-medium rounded-lg border text-rose-500 border-rose-500/30 hover:bg-rose-500/10 transition"
                title="Remover categoria dos itens selecionados"
              >
                Limpar cat.
              </button>

              <button
                type="button"
                onClick={() => setSelectedIds(new Set())}
                className="p-1.5 rounded-lg text-gray-500 hover:text-gray-700 dark:hover:text-gray-200"
                title="Cancelar seleção"
              >
                <X size={15} />
              </button>
            </div>
          </div>
        )}

        {/* TABELA DE LANÇAMENTOS */}
        <Card
          className="rounded-lg shadow-sm border overflow-hidden"
          style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}
        >
          {isLoading ? (
            <div className="py-20 flex flex-col items-center justify-center space-y-3">
              <Spinner />
              <span className="text-xs text-gray-500">
                Carregando registros do livro caixa...
              </span>
            </div>
          ) : items.length === 0 ? (
            <div className="py-16 text-center space-y-2.5">
              <div className="w-12 h-12 mx-auto rounded-full bg-gray-100 dark:bg-gray-800 flex items-center justify-center text-gray-400">
                <Filter size={20} />
              </div>
              <h3 className="text-sm font-semibold text-gray-800 dark:text-gray-200">
                Nenhum lançamento encontrado
              </h3>
              <p className="text-xs text-gray-500 max-w-sm mx-auto">
                Não há ganhos ou despesas registrados para os filtros selecionados.
                Tente alterar o período, categoria, subcategoria ou termo de busca.
              </p>
              {hasActiveFilters && (
                <button
                  type="button"
                  onClick={clearAllFilters}
                  className="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 transition"
                >
                  <X size={12} />
                  <span>Limpar filtros</span>
                </button>
              )}
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead>
                  <tr
                    className="border-b uppercase tracking-wider text-[11px] font-semibold"
                    style={{
                      borderColor: colors.$24,
                      backgroundColor: colors.$2,
                      color: colors.$4,
                    }}
                  >
                    <th className="py-3 pl-4 pr-2 w-8">
                      <input
                        type="checkbox"
                        checked={allPageSelected}
                        onChange={toggleSelectPage}
                        className="rounded border-gray-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                        title="Selecionar todos desta página"
                      />
                    </th>
                    <th className="py-3 px-3">Data / Horário</th>
                    <th className="py-3 px-3">Tipo</th>
                    <th className="py-3 px-3">Descrição / Contato</th>
                    <th className="py-3 px-3">Categoria / Subcategoria</th>
                    <th className="py-3 px-3">Referência / Nº</th>
                    <th className="py-3 px-3 text-right">Valor</th>
                    <th className="py-3 px-4 text-right">Saldo Acumulado</th>
                  </tr>
                </thead>
                <tbody className="divide-y" style={{ borderColor: colors.$24 }}>
                  {paginatedItems.map((item) => {
                    const isIncome = item.type === 'income';
                    const isSelected = selectedIds.has(item.id);
                    return (
                      <tr
                        key={item.id}
                        className={classNames(
                          'transition-colors',
                          isSelected
                            ? 'bg-indigo-50/70 dark:bg-indigo-950/25'
                            : 'hover:bg-gray-50 dark:hover:bg-gray-800/50'
                        )}
                      >
                        {/* Checkbox */}
                        <td className="py-3 pl-4 pr-2 w-8">
                          <input
                            type="checkbox"
                            checked={isSelected}
                            onChange={() => toggleSelectItem(item.id)}
                            className="rounded border-gray-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                          />
                        </td>

                        {/* Data e Horário */}
                        <td className="py-3 px-3 whitespace-nowrap">
                          <div className="font-semibold text-gray-800 dark:text-gray-200">
                            {dayjs(item.datetime || item.date).format(
                              'DD/MM/YYYY'
                            )}
                          </div>
                          <div className="text-[11px] text-gray-500 dark:text-gray-400 font-mono">
                            {item.time ||
                              dayjs(item.datetime || item.date).format('HH:mm')}
                          </div>
                        </td>

                        {/* Tipo */}
                        <td className="py-3 px-3 whitespace-nowrap">
                          {isIncome ? (
                            <Badge variant="green">Ganho</Badge>
                          ) : (
                            <Badge variant="red">Despesa</Badge>
                          )}
                        </td>

                        {/* Descrição / Contato */}
                        <td className="py-3 px-3">
                          <div className="font-semibold text-gray-900 dark:text-gray-100">
                            {item.link ? (
                              <Link
                                to={item.link}
                                className="hover:underline transition text-inherit"
                              >
                                {item.description}
                              </Link>
                            ) : (
                              item.description
                            )}
                          </div>
                          {item.notes && item.notes !== item.description && (
                            <div className="text-[11px] text-gray-500 truncate max-w-xs mt-0.5">
                              {item.notes}
                            </div>
                          )}
                        </td>

                        {/* Categoria & Subcategoria (Interativa Inline) */}
                        <td className="py-3 px-3">
                          <InlineCategoryCell
                            item={item}
                            categories={categories}
                            onUpdated={refreshAll}
                            onCategoriesChanged={() => refetchCategories()}
                            onOpenManager={() => setShowCategoryModal(true)}
                          />
                        </td>

                        {/* Referência */}
                        <td className="py-3 px-3 whitespace-nowrap text-gray-500 font-mono text-[11px]">
                          {item.reference || '—'}
                        </td>

                        {/* Valor */}
                        <td className="py-3 px-3 whitespace-nowrap text-right font-bold text-sm">
                          <span
                            className={classNames({
                              'text-emerald-600 dark:text-emerald-400': isIncome,
                              'text-rose-600 dark:text-rose-400': !isIncome,
                            })}
                          >
                            {isIncome ? '+ ' : '- '}
                            {formatVal(item.amount)}
                          </span>
                        </td>

                        {/* Saldo Acumulado */}
                        <td className="py-3 px-4 whitespace-nowrap text-right font-bold text-xs">
                          <span
                            className={classNames({
                              'text-emerald-600 dark:text-emerald-400':
                                item.balance >= 0,
                              'text-rose-600 dark:text-rose-400':
                                item.balance < 0,
                            })}
                          >
                            {formatVal(item.balance)}
                          </span>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          )}

          {/* RODAPÉ DA TABELA / PAGINAÇÃO */}
          {!isLoading && items.length > 0 && (
            <div
              className="px-4 py-3 border-t flex flex-col sm:flex-row items-center justify-between gap-3 text-xs"
              style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}
            >
              <div className="text-gray-500">
                Mostrando{' '}
                <span className="font-semibold text-gray-800 dark:text-gray-200">
                  {Math.min((currentPage - 1) * pageSize + 1, items.length)}
                </span>{' '}
                até{' '}
                <span className="font-semibold text-gray-800 dark:text-gray-200">
                  {Math.min(currentPage * pageSize, items.length)}
                </span>{' '}
                de{' '}
                <span className="font-semibold text-gray-800 dark:text-gray-200">
                  {items.length}
                </span>{' '}
                lançamentos
              </div>

              {totalPages > 1 && (
                <div className="flex items-center space-x-1">
                  <button
                    type="button"
                    onClick={() => setCurrentPage((p) => Math.max(p - 1, 1))}
                    disabled={currentPage === 1}
                    className="px-2.5 py-1 rounded border transition disabled:opacity-40"
                    style={{ borderColor: colors.$24 }}
                  >
                    Anterior
                  </button>

                  <span className="px-3 py-1 font-medium text-gray-600 dark:text-gray-400">
                    Página {currentPage} de {totalPages}
                  </span>

                  <button
                    type="button"
                    onClick={() =>
                      setCurrentPage((p) => Math.min(p + 1, totalPages))
                    }
                    disabled={currentPage === totalPages}
                    className="px-2.5 py-1 rounded border transition disabled:opacity-40"
                    style={{ borderColor: colors.$24 }}
                  >
                    Próxima
                  </button>
                </div>
              )}
            </div>
          )}
        </Card>
      </div>

      {/* MODAL DE GERENCIAMENTO DE CATEGORIAS E SUBCATEGORIAS */}
      <CategoryManagerModal
        visible={showCategoryModal}
        onClose={() => setShowCategoryModal(false)}
        categories={categories}
        onChanged={refreshAll}
      />
    </Default>
  );
}
