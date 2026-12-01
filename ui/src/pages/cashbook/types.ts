/**
 * GestoreMio - Tipos do Módulo Livro Caixa (Categorias e Subcategorias)
 */

export type CashbookCategoryType = 'income' | 'expense' | 'both';

export interface CashbookSubcategory {
  id: number;
  category_id: number;
  name: string;
  color: string;
  description?: string | null;
  sort_order: number;
  payments_count: number;
  expenses_count: number;
  total_count: number;
}

export interface CashbookCategory {
  id: number;
  name: string;
  type: CashbookCategoryType;
  color: string;
  description?: string | null;
  sort_order: number;
  payments_count: number;
  expenses_count: number;
  total_count: number;
  subcategories: CashbookSubcategory[];
}

export interface CashbookItem {
  id: string;
  raw_id: number;
  type: 'income' | 'expense';
  type_label: string;
  date: string;
  datetime?: string;
  time?: string;
  created_at?: string;
  amount: number;
  gross_amount: number;
  refunded: number;
  description: string;
  entity_name: string | null;
  category: string;
  payment_method?: string;
  cashbook_category_id: number | null;
  cashbook_category_name: string | null;
  cashbook_category_color: string | null;
  cashbook_subcategory_id: number | null;
  cashbook_subcategory_name: string | null;
  cashbook_subcategory_color: string | null;
  reference: string;
  notes: string;
  link: string;
  balance: number;
}

export interface CategorySummarySubcategory {
  id: number | null;
  name: string;
  color: string;
  income: number;
  expense: number;
  net: number;
  volume: number;
  count: number;
}

export interface CategorySummaryItem {
  id: number | null;
  key: string;
  name: string;
  color: string;
  income: number;
  expense: number;
  net: number;
  volume: number;
  count: number;
  subcategories: CategorySummarySubcategory[];
}

export interface CashbookMeta {
  totals: {
    income: number;
    expense: number;
    net_profit: number;
    profit_margin: number;
    expense_ratio: number;
    income_count: number;
    expense_count: number;
    total_count: number;
    uncategorized_count?: number;
  };
  category_summary?: CategorySummaryItem[];
  currency: {
    code: string;
    symbol: string;
    decimal_separator: string;
    thousand_separator: string;
  };
  filters: {
    period: string;
    start_date: string | null;
    end_date: string | null;
    search: string;
    type: string;
    category_id?: string | null;
    subcategory_id?: string | null;
    category_label?: string | null;
    subcategory_label?: string | null;
  };
  company_name: string;
}

export const CATEGORY_COLOR_PALETTE = [
  '#10b981', // Emerald
  '#14b8a6', // Teal
  '#06b6d4', // Cyan
  '#0ea5e9', // Sky
  '#3b82f6', // Blue
  '#6366f1', // Indigo
  '#8b5cf6', // Violet
  '#a855f7', // Purple
  '#ec4899', // Pink
  '#e11d48', // Rose
  '#ef4444', // Red
  '#f97316', // Orange
  '#f59e0b', // Amber
  '#64748b', // Slate
];

export const CATEGORY_TYPE_LABELS: Record<CashbookCategoryType, string> = {
  income: 'Receita',
  expense: 'Despesa',
  both: 'Ambos',
};

/**
 * Helper to create a subtle RGBA background from a hex color.
 */
export function hexToRgba(hex: string | null | undefined, alpha = 0.14): string {
  const safe = (hex || '#6366f1').replace('#', '');
  const full =
    safe.length === 3
      ? safe
          .split('')
          .map((c) => c + c)
          .join('')
      : safe.padEnd(6, '0').slice(0, 6);

  const r = Number.parseInt(full.slice(0, 2), 16) || 99;
  const g = Number.parseInt(full.slice(2, 4), 16) || 102;
  const b = Number.parseInt(full.slice(4, 6), 16) || 241;

  return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}
