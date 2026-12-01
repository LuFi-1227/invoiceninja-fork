/**
 * GestoreMio - Célula Interativa de Categoria e Subcategoria no Livro Caixa
 */

import classNames from 'classnames';
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import {
  Check,
  ChevronRight,
  Edit2,
  Folder,
  Plus,
  Search,
  Settings,
  Tag,
  X,
} from 'react-feather';
import { useColorScheme } from '$app/common/colors';
import { endpoint } from '$app/common/helpers';
import { request } from '$app/common/helpers/request';
import { toast } from '$app/common/helpers/toast/toast';
import { Spinner } from '$app/components/Spinner';
import {
  CashbookCategory,
  CashbookItem,
  hexToRgba,
} from './types';

interface InlineCategoryCellProps {
  item: CashbookItem;
  categories: CashbookCategory[];
  onUpdated: () => void;
  onCategoriesChanged: () => void;
  onOpenManager: () => void;
}

export function InlineCategoryCell({
  item,
  categories,
  onUpdated,
  onCategoriesChanged,
  onOpenManager,
}: InlineCategoryCellProps) {
  const colors = useColorScheme();
  const triggerRef = useRef<HTMLButtonElement | null>(null);
  const popoverRef = useRef<HTMLDivElement | null>(null);

  const [open, setOpen] = useState(false);
  const [saving, setSaving] = useState(false);
  const [searchTerm, setSearchTerm] = useState('');
  const [showAllTypes, setShowAllTypes] = useState(false);
  const [selectedCategoryId, setSelectedCategoryId] = useState<number | null>(
    item.cashbook_category_id
  );
  const [quickSubName, setQuickSubName] = useState('');
  const [creatingSub, setCreatingSub] = useState(false);

  const [popoverCoords, setPopoverCoords] = useState<{
    top: number;
    left: number;
    openUpward: boolean;
  }>({ top: 0, left: 0, openUpward: false });

  // Sync selected category when opening
  useEffect(() => {
    if (open) {
      setSelectedCategoryId(item.cashbook_category_id);
      setSearchTerm('');
      setQuickSubName('');
      setShowAllTypes(false);
    }
  }, [open, item.cashbook_category_id]);

  // Compute smart viewport-aware position for the portal popover
  useLayoutEffect(() => {
    if (!open || !triggerRef.current) return;

    const updatePosition = () => {
      if (!triggerRef.current) return;
      const rect = triggerRef.current.getBoundingClientRect();
      const popoverWidth = 320;
      const estimatedHeight = 360;
      const margin = 12;

      const spaceBelow = window.innerHeight - rect.bottom;
      const openUpward = spaceBelow < estimatedHeight && rect.top > spaceBelow;

      let left = rect.left;
      if (left + popoverWidth > window.innerWidth - margin) {
        left = Math.max(margin, window.innerWidth - popoverWidth - margin);
      }

      const top = openUpward
        ? Math.max(margin, rect.top - 6)
        : Math.min(window.innerHeight - margin, rect.bottom + 6);

      setPopoverCoords({ top, left, openUpward });
    };

    updatePosition();
    window.addEventListener('scroll', updatePosition, true);
    window.addEventListener('resize', updatePosition);
    return () => {
      window.removeEventListener('scroll', updatePosition, true);
      window.removeEventListener('resize', updatePosition);
    };
  }, [open]);

  // Close on click outside or Escape
  useEffect(() => {
    if (!open) return;

    const handleClickOutside = (e: MouseEvent) => {
      const target = e.target as Node;
      if (
        popoverRef.current?.contains(target) ||
        triggerRef.current?.contains(target)
      ) {
        return;
      }
      setOpen(false);
    };

    const handleKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setOpen(false);
    };

    document.addEventListener('mousedown', handleClickOutside);
    document.addEventListener('keydown', handleKey);
    return () => {
      document.removeEventListener('mousedown', handleClickOutside);
      document.removeEventListener('keydown', handleKey);
    };
  }, [open]);

  const filteredCategories = useMemo(() => {
    const q = searchTerm.trim().toLowerCase();
    return categories.filter((cat) => {
      const typeMatches =
        showAllTypes || cat.type === 'both' || cat.type === item.type;
      if (!typeMatches && cat.id !== item.cashbook_category_id) {
        return false;
      }
      if (!q) return true;
      if (cat.name.toLowerCase().includes(q)) return true;
      return cat.subcategories.some((sub) => sub.name.toLowerCase().includes(q));
    });
  }, [categories, showAllTypes, item.type, item.cashbook_category_id, searchTerm]);

  const saveAssignment = async (
    categoryId: number | null,
    subcategoryId: number | null
  ) => {
    setSaving(true);
    try {
      await request(
        'PUT',
        endpoint(`/api/v1/cashbook/transactions/${item.type}/${item.raw_id}/categorize`),
        {
          cashbook_category_id: categoryId,
          cashbook_subcategory_id: subcategoryId,
        }
      );
      setOpen(false);
      toast.success(
        categoryId
          ? 'Categoria do lançamento atualizada!'
          : 'Categoria removida do lançamento.'
      );
      onUpdated();
    } catch (error: any) {
      toast.error(
        error?.response?.data?.message || 'Não foi possível salvar a categoria.'
      );
    } finally {
      setSaving(false);
    }
  };

  const handleQuickAddSubcategory = async (cat: CashbookCategory) => {
    const trimmed = quickSubName.trim();
    if (!trimmed) return;

    setCreatingSub(true);
    try {
      const res = await request(
        'POST',
        endpoint(`/api/v1/cashbook/categories/${cat.id}/subcategories`),
        {
          name: trimmed,
          color: cat.color || '#6366f1',
        }
      );
      const createdSub = res?.data?.data;
      setQuickSubName('');
      onCategoriesChanged();
      if (createdSub?.id) {
        await saveAssignment(cat.id, createdSub.id);
      }
    } catch (error: any) {
      toast.error(
        error?.response?.data?.message || 'Erro ao criar subcategoria.'
      );
    } finally {
      setCreatingSub(false);
    }
  };

  const catColor = item.cashbook_category_color || '#6366f1';
  const subColor = item.cashbook_subcategory_color || catColor;

  return (
    <div className="inline-flex flex-col items-start gap-1 max-w-[260px]">
      <button
        ref={triggerRef}
        type="button"
        onClick={() => setOpen((prev) => !prev)}
        disabled={saving}
        className={classNames(
          'group inline-flex items-center gap-1.5 text-left rounded-lg transition focus:outline-none',
          item.cashbook_category_name
            ? 'px-2 py-1 hover:ring-1 hover:ring-indigo-400/60'
            : 'px-2.5 py-1 border border-dashed text-gray-400 hover:text-indigo-500 hover:border-indigo-400'
        )}
        style={
          item.cashbook_category_name
            ? {
                backgroundColor: hexToRgba(catColor, 0.12),
                border: `1px solid ${hexToRgba(catColor, 0.28)}`,
              }
            : { borderColor: colors.$24 }
        }
        title="Clique para definir ou alterar Categoria e Subcategoria"
      >
        {saving ? (
          <span className="inline-flex w-3 h-3">
            <Spinner />
          </span>
        ) : item.cashbook_category_name ? (
          <div className="flex items-center gap-1.5 flex-wrap">
            <span className="inline-flex items-center gap-1.5 font-semibold text-[11px] leading-tight">
              <span
                className="w-2 h-2 rounded-full shrink-0"
                style={{ backgroundColor: catColor }}
              />
              <span style={{ color: colors.$3 }} className="truncate max-w-[140px]">
                {item.cashbook_category_name}
              </span>
            </span>

            {item.cashbook_subcategory_name && (
              <>
                <ChevronRight size={11} className="text-gray-400 shrink-0" />
                <span
                  className="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium truncate max-w-[130px]"
                  style={{
                    backgroundColor: hexToRgba(subColor, 0.16),
                    color: colors.$3,
                  }}
                >
                  {item.cashbook_subcategory_name}
                </span>
              </>
            )}

            <Edit2
              size={10}
              className="text-gray-400 opacity-0 group-hover:opacity-100 transition shrink-0 ml-0.5"
            />
          </div>
        ) : (
          <span className="inline-flex items-center gap-1 text-[11px] font-medium">
            <Plus size={11} />
            <span>Categorizar</span>
          </span>
        )}
      </button>

      {/* Secondary muted origin / method label if informative */}
      {item.payment_method &&
        item.payment_method !== item.cashbook_category_name &&
        item.payment_method !== item.cashbook_subcategory_name && (
          <span className="text-[10px] text-gray-400 dark:text-gray-500 pl-1 truncate max-w-[220px]">
            {item.payment_method}
          </span>
        )}

      {/* Portal Popover */}
      {open &&
        createPortal(
          <div
            ref={popoverRef}
            className="fixed z-[9999] w-[320px] rounded-xl shadow-2xl border overflow-hidden flex flex-col"
            style={{
              top: popoverCoords.top,
              left: popoverCoords.left,
              transform: popoverCoords.openUpward ? 'translateY(-100%)' : undefined,
              backgroundColor: colors.$1,
              borderColor: colors.$24,
              color: colors.$3,
              maxHeight: '380px',
            }}
          >
            {/* Popover Search Header */}
            <div
              className="p-2.5 border-b space-y-2"
              style={{ borderColor: colors.$24, backgroundColor: colors.$2 }}
            >
              <div className="flex items-center justify-between">
                <span className="text-[11px] font-bold flex items-center gap-1.5">
                  <Tag size={12} className="text-indigo-500" />
                  <span>Categorizar Lançamento</span>
                </span>
                <button
                  type="button"
                  onClick={() => setShowAllTypes((v) => !v)}
                  className="text-[10px] font-medium text-indigo-500 hover:underline"
                >
                  {showAllTypes
                    ? item.type === 'income'
                      ? 'Só Receitas'
                      : 'Só Despesas'
                    : 'Mostrar todas'}
                </button>
              </div>

              <div className="relative">
                <Search
                  size={12}
                  className="absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400"
                />
                <input
                  type="text"
                  value={searchTerm}
                  onChange={(e) => setSearchTerm(e.target.value)}
                  placeholder="Buscar categoria ou subcategoria..."
                  autoFocus
                  className="w-full pl-7 pr-6 py-1.5 text-xs rounded-lg border focus:outline-none focus:ring-1 focus:ring-indigo-500"
                  style={{
                    borderColor: colors.$24,
                    backgroundColor: colors.$1,
                    color: colors.$3,
                  }}
                />
                {searchTerm && (
                  <button
                    type="button"
                    onClick={() => setSearchTerm('')}
                    className="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
                  >
                    <X size={11} />
                  </button>
                )}
              </div>
            </div>

            {/* Category & Subcategory Picker List */}
            <div className="flex-1 overflow-y-auto p-2 space-y-1">
              {filteredCategories.length === 0 ? (
                <div className="py-6 text-center text-[11px] text-gray-500">
                  Nenhuma categoria compatível encontrada.
                </div>
              ) : (
                filteredCategories.map((cat) => {
                  const isCatSelected = selectedCategoryId === cat.id;
                  const isCurrentCat = item.cashbook_category_id === cat.id;
                  const q = searchTerm.trim().toLowerCase();
                  const visibleSubs = q
                    ? cat.subcategories.filter(
                        (s) =>
                          s.name.toLowerCase().includes(q) ||
                          cat.name.toLowerCase().includes(q)
                      )
                    : cat.subcategories;

                  return (
                    <div
                      key={cat.id}
                      className="rounded-lg overflow-hidden border transition"
                      style={{
                        borderColor: isCatSelected
                          ? hexToRgba(cat.color, 0.5)
                          : 'transparent',
                        backgroundColor: isCatSelected
                          ? hexToRgba(cat.color, 0.06)
                          : 'transparent',
                      }}
                    >
                      {/* Category Row */}
                      <button
                        type="button"
                        onClick={() => {
                          if (isCatSelected && cat.subcategories.length === 0) {
                            saveAssignment(cat.id, null);
                          } else {
                            setSelectedCategoryId(
                              isCatSelected ? null : cat.id
                            );
                          }
                        }}
                        className="w-full px-2.5 py-1.5 flex items-center justify-between gap-2 text-left text-xs hover:bg-gray-100/70 dark:hover:bg-gray-800/50 transition"
                      >
                        <div className="flex items-center gap-2 min-w-0">
                          <span
                            className="w-2.5 h-2.5 rounded-full shrink-0"
                            style={{ backgroundColor: cat.color || '#6366f1' }}
                          />
                          <span className="font-semibold truncate">
                            {cat.name}
                          </span>
                        </div>
                        <div className="flex items-center gap-1 shrink-0">
                          {isCurrentCat && (
                            <Check size={12} className="text-emerald-500" />
                          )}
                          <ChevronRight
                            size={12}
                            className={classNames(
                              'text-gray-400 transition-transform',
                              { 'rotate-90': isCatSelected || q.length > 0 }
                            )}
                          />
                        </div>
                      </button>

                      {/* Subcategories */}
                      {(isCatSelected || q.length > 0) && (
                        <div className="px-2 pb-2 pt-1 space-y-1">
                          {/* Option: Category only (no subcategory) */}
                          <button
                            type="button"
                            onClick={() => saveAssignment(cat.id, null)}
                            className={classNames(
                              'w-full px-2.5 py-1 rounded-md text-left text-[11px] flex items-center justify-between transition hover:bg-gray-200/60 dark:hover:bg-gray-700/50',
                              isCurrentCat && !item.cashbook_subcategory_id
                                ? 'font-bold text-indigo-500'
                                : 'text-gray-500'
                            )}
                          >
                            <span className="flex items-center gap-1.5">
                              <Folder size={11} />
                              <span>Apenas "{cat.name}" (sem subcategoria)</span>
                            </span>
                            {isCurrentCat && !item.cashbook_subcategory_id && (
                              <Check size={11} />
                            )}
                          </button>

                          {visibleSubs.map((sub) => {
                            const isCurrentSub =
                              item.cashbook_subcategory_id === sub.id;
                            return (
                              <button
                                key={sub.id}
                                type="button"
                                onClick={() => saveAssignment(cat.id, sub.id)}
                                className={classNames(
                                  'w-full px-2.5 py-1.5 rounded-md text-left text-[11px] flex items-center justify-between transition hover:bg-gray-200/70 dark:hover:bg-gray-700/60',
                                  isCurrentSub
                                    ? 'font-bold bg-indigo-500/15 text-indigo-500'
                                    : ''
                                )}
                              >
                                <span className="flex items-center gap-2 min-w-0">
                                  <span
                                    className="w-2 h-2 rounded-full shrink-0"
                                    style={{
                                      backgroundColor: sub.color || cat.color,
                                    }}
                                  />
                                  <span className="truncate">{sub.name}</span>
                                </span>
                                {isCurrentSub && (
                                  <Check size={12} className="shrink-0" />
                                )}
                              </button>
                            );
                          })}

                          {/* Quick inline add subcategory */}
                          {isCatSelected && (
                            <div className="flex items-center gap-1 pt-1">
                              <input
                                type="text"
                                value={quickSubName}
                                onChange={(e) => setQuickSubName(e.target.value)}
                                onKeyDown={(e) => {
                                  if (e.key === 'Enter') {
                                    e.preventDefault();
                                    handleQuickAddSubcategory(cat);
                                  }
                                }}
                                placeholder="+ Nova subcategoria..."
                                className="flex-1 px-2 py-1 text-[11px] rounded border focus:outline-none focus:ring-1 focus:ring-indigo-500"
                                style={{
                                  borderColor: colors.$24,
                                  backgroundColor: colors.$1,
                                  color: colors.$3,
                                }}
                              />
                              <button
                                type="button"
                                disabled={!quickSubName.trim() || creatingSub}
                                onClick={() => handleQuickAddSubcategory(cat)}
                                className="px-2 py-1 text-[11px] font-semibold rounded text-white disabled:opacity-40"
                                style={{
                                  backgroundColor: cat.color || '#6366f1',
                                }}
                              >
                                {creatingSub ? '...' : <Plus size={12} />}
                              </button>
                            </div>
                          )}
                        </div>
                      )}
                    </div>
                  );
                })
              )}
            </div>

            {/* Popover Footer */}
            <div
              className="px-2.5 py-2 border-t flex items-center justify-between gap-2 text-[11px]"
              style={{ borderColor: colors.$24, backgroundColor: colors.$2 }}
            >
              {item.cashbook_category_id ? (
                <button
                  type="button"
                  onClick={() => saveAssignment(null, null)}
                  className="text-rose-500 hover:underline font-medium flex items-center gap-1"
                >
                  <X size={11} />
                  <span>Remover</span>
                </button>
              ) : (
                <span />
              )}

              <button
                type="button"
                onClick={() => {
                  setOpen(false);
                  onOpenManager();
                }}
                className="text-indigo-500 hover:underline font-semibold flex items-center gap-1"
              >
                <Settings size={11} />
                <span>Gerenciar Categorias</span>
              </button>
            </div>
          </div>,
          document.body
        )}
    </div>
  );
}
