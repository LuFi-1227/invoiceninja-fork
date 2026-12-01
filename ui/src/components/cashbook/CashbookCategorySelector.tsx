/**
 * GestoreMio - Seletor em Cascata de Categoria e Subcategoria do Livro Caixa
 */

import { useQuery } from '@tanstack/react-query';
import { useMemo } from 'react';
import { Folder, Tag } from 'react-feather';
import { useColorScheme } from '$app/common/colors';
import { endpoint } from '$app/common/helpers';
import { request } from '$app/common/helpers/request';
import { Element } from '$app/components/cards';
import { ErrorMessage } from '$app/components/ErrorMessage';
import { CashbookCategory } from '$app/pages/cashbook/types';

interface CashbookCategorySelectorProps {
  categoryId?: number | null;
  subcategoryId?: number | null;
  type: 'income' | 'expense' | 'both';
  onChange: (categoryId: number | null, subcategoryId: number | null) => void;
  categoryError?: string | string[];
  subcategoryError?: string | string[];
  disabled?: boolean;
}

export function CashbookCategorySelector({
  categoryId,
  subcategoryId,
  type,
  onChange,
  categoryError,
  subcategoryError,
  disabled = false,
}: CashbookCategorySelectorProps) {
  const colors = useColorScheme();

  const { data: categoriesResponse } = useQuery<{ data: CashbookCategory[] }>({
    queryKey: ['cashbook-categories'],
    queryFn: () =>
      request('GET', endpoint('/api/v1/cashbook/categories')).then(
        (res) => res.data
      ),
    staleTime: 60000,
  });

  const categories = categoriesResponse?.data ?? [];

  const filteredCategories = useMemo(() => {
    return categories.filter(
      (cat) =>
        type === 'both' ||
        cat.type === 'both' ||
        cat.type === type ||
        cat.id === categoryId
    );
  }, [categories, type, categoryId]);

  const selectedCategory = useMemo(
    () => categories.find((cat) => cat.id === categoryId) ?? null,
    [categories, categoryId]
  );

  const subcategories = selectedCategory?.subcategories ?? [];

  const selectedSubcategory = useMemo(
    () => subcategories.find((sub) => sub.id === subcategoryId) ?? null,
    [subcategories, subcategoryId]
  );

  const normalizeErr = (err?: string | string[]) =>
    Array.isArray(err) ? err[0] : err;

  return (
    <>
      <Element leftSide="Categoria (Livro Caixa)">
        <div className="space-y-1">
          <div className="relative">
            <Folder
              size={14}
              className="absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none"
              style={{
                color: selectedCategory?.color || '#6366f1',
              }}
            />
            <select
              value={categoryId ? String(categoryId) : ''}
              disabled={disabled}
              onChange={(e) => {
                const nextCatId = e.target.value ? Number(e.target.value) : null;
                onChange(nextCatId, null);
              }}
              className="w-full pl-8 pr-7 py-2 text-sm rounded-md border focus:outline-none focus:ring-1 focus:ring-indigo-500 transition disabled:opacity-50"
              style={{
                borderColor: colors.$24,
                backgroundColor: colors.$1,
                color: colors.$3,
                colorScheme: colors.$0,
              }}
            >
              <option value="">Sem categoria</option>
              {filteredCategories.map((cat) => (
                <option key={cat.id} value={String(cat.id)}>
                  {cat.name}
                </option>
              ))}
            </select>
          </div>
          {normalizeErr(categoryError) && (
            <ErrorMessage>{normalizeErr(categoryError)}</ErrorMessage>
          )}
        </div>
      </Element>

      <Element leftSide="Subcategoria">
        <div className="space-y-1">
          <div className="relative">
            <Tag
              size={14}
              className="absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none"
              style={{
                color:
                  selectedSubcategory?.color ||
                  selectedCategory?.color ||
                  '#94a3b8',
              }}
            />
            <select
              value={subcategoryId ? String(subcategoryId) : ''}
              disabled={disabled || !categoryId || subcategories.length === 0}
              onChange={(e) => {
                const nextSubId = e.target.value ? Number(e.target.value) : null;
                onChange(categoryId ?? null, nextSubId);
              }}
              className="w-full pl-8 pr-7 py-2 text-sm rounded-md border focus:outline-none focus:ring-1 focus:ring-indigo-500 transition disabled:opacity-50"
              style={{
                borderColor: colors.$24,
                backgroundColor: colors.$1,
                color: colors.$3,
                colorScheme: colors.$0,
              }}
            >
              <option value="">
                {!categoryId
                  ? 'Selecione uma categoria primeiro'
                  : subcategories.length === 0
                    ? 'Nenhuma subcategoria nesta categoria'
                    : 'Sem subcategoria'}
              </option>
              {subcategories.map((sub) => (
                <option key={sub.id} value={String(sub.id)}>
                  {sub.name}
                </option>
              ))}
            </select>
          </div>
          {normalizeErr(subcategoryError) && (
            <ErrorMessage>{normalizeErr(subcategoryError)}</ErrorMessage>
          )}
        </div>
      </Element>
    </>
  );
}
