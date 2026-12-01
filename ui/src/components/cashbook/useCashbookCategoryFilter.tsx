/**
 * GestoreMio - Hook & Componente Reutilizável de Filtro por Categoria/Subcategoria para DataTables
 */

import { useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { Folder, Tag } from 'react-feather';
import { useColorScheme } from '$app/common/colors';
import { endpoint } from '$app/common/helpers';
import { request } from '$app/common/helpers/request';
import { CashbookCategory } from '$app/pages/cashbook/types';

export function useCashbookCategoryFilter(type: 'income' | 'expense' | 'both') {
  const colors = useColorScheme();
  const [categoryId, setCategoryId] = useState<string>('all');
  const [subcategoryId, setSubcategoryId] = useState<string>('all');

  const { data: categoriesResponse } = useQuery<{ data: CashbookCategory[] }>({
    queryKey: ['cashbook-categories'],
    queryFn: () =>
      request('GET', endpoint('/api/v1/cashbook/categories')).then(
        (res) => res.data
      ),
    staleTime: 60000,
  });

  const categories = useMemo(() => {
    const all = categoriesResponse?.data ?? [];
    if (type === 'both') return all;
    return all.filter((c) => c.type === 'both' || c.type === type);
  }, [categoriesResponse, type]);

  const selectedCategory = useMemo(
    () => categories.find((c) => String(c.id) === categoryId) ?? null,
    [categories, categoryId]
  );

  const subcategories = useMemo(() => {
    if (categoryId === 'uncategorized') return [];
    if (selectedCategory) return selectedCategory.subcategories;
    return categories.flatMap((c) => c.subcategories);
  }, [categories, categoryId, selectedCategory]);

  const querySuffix = useMemo(() => {
    const parts: string[] = [];
    if (categoryId !== 'all') {
      parts.push(`cashbook_category_id=${encodeURIComponent(categoryId)}`);
    }
    if (subcategoryId !== 'all') {
      parts.push(`cashbook_subcategory_id=${encodeURIComponent(subcategoryId)}`);
    }
    return parts.length ? `&${parts.join('&')}` : '';
  }, [categoryId, subcategoryId]);

  const FilterControls = (
    <div className="flex items-center gap-1.5 flex-wrap">
      <div className="relative">
        <Folder
          size={12}
          className="absolute left-2 top-1/2 -translate-y-1/2 pointer-events-none"
          style={{ color: selectedCategory?.color || '#6366f1' }}
        />
        <select
          value={categoryId}
          onChange={(e) => {
            setCategoryId(e.target.value);
            setSubcategoryId('all');
          }}
          className="pl-6 pr-5 py-1.5 text-xs rounded border focus:outline-none cursor-pointer max-w-[165px]"
          style={{
            borderColor:
              categoryId !== 'all'
                ? selectedCategory?.color || '#6366f1'
                : colors.$24,
            backgroundColor: colors.$1,
            color: colors.$3,
          }}
          title="Filtrar por Categoria do Livro Caixa"
        >
          <option value="all">Todas Categorias</option>
          <option value="uncategorized">Sem categoria</option>
          {categories.map((cat) => (
            <option key={cat.id} value={String(cat.id)}>
              {cat.name}
            </option>
          ))}
        </select>
      </div>

      <div className="relative">
        <Tag
          size={12}
          className="absolute left-2 top-1/2 -translate-y-1/2 pointer-events-none text-gray-400"
        />
        <select
          value={subcategoryId}
          onChange={(e) => setSubcategoryId(e.target.value)}
          disabled={categoryId === 'uncategorized'}
          className="pl-6 pr-5 py-1.5 text-xs rounded border focus:outline-none cursor-pointer disabled:opacity-50 max-w-[165px]"
          style={{
            borderColor: subcategoryId !== 'all' ? '#6366f1' : colors.$24,
            backgroundColor: colors.$1,
            color: colors.$3,
          }}
          title="Filtrar por Subcategoria do Livro Caixa"
        >
          <option value="all">Todas Subcategorias</option>
          <option value="uncategorized">Sem subcategoria</option>
          {subcategories.map((sub) => (
            <option key={sub.id} value={String(sub.id)}>
              {sub.name}
            </option>
          ))}
        </select>
      </div>
    </div>
  );

  return {
    categoryId,
    subcategoryId,
    setCategoryId,
    setSubcategoryId,
    querySuffix,
    FilterControls,
  };
}
