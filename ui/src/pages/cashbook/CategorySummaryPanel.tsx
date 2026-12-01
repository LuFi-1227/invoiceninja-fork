/**
 * GestoreMio - Painel Visual de Resumo por Categoria e Subcategoria
 */

import classNames from 'classnames';
import { ChevronRight, Layers } from 'react-feather';
import { useColorScheme } from '$app/common/colors';
import { Card } from '$app/components/cards';
import { CategorySummaryItem, hexToRgba } from './types';

interface CategorySummaryPanelProps {
  summary: CategorySummaryItem[];
  activeCategoryFilter: string;
  activeSubcategoryFilter: string;
  formatVal: (val: number) => string | number;
  onSelectCategory: (categoryId: string) => void;
  onSelectSubcategory: (categoryId: string, subcategoryId: string) => void;
}

export function CategorySummaryPanel({
  summary,
  activeCategoryFilter,
  activeSubcategoryFilter,
  formatVal,
  onSelectCategory,
  onSelectSubcategory,
}: CategorySummaryPanelProps) {
  const colors = useColorScheme();

  const totalVolume = summary.reduce((acc, item) => acc + item.volume, 0) || 1;

  if (summary.length === 0) {
    return null;
  }

  return (
    <Card
      className="p-4 rounded-lg shadow-sm border space-y-3"
      style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}
    >
      <div className="flex items-center justify-between">
        <div className="flex items-center gap-2">
          <Layers size={14} className="text-indigo-500" />
          <h3 className="text-xs font-bold uppercase tracking-wider text-gray-600 dark:text-gray-300">
            Resumo por Categoria e Subcategoria
          </h3>
        </div>
        <span className="text-[11px] text-gray-500 dark:text-gray-400">
          Clique em uma categoria ou subcategoria para filtrar
        </span>
      </div>

      <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
        {summary.map((cat) => {
          const catFilterVal = cat.id !== null ? String(cat.id) : 'uncategorized';
          const isSelectedCat = activeCategoryFilter === catFilterVal;
          const pct = Math.min(Math.round((cat.volume / totalVolume) * 100), 100);

          return (
            <div
              key={cat.key}
              className={classNames(
                'rounded-xl border p-3 transition-all space-y-2.5',
                isSelectedCat ? 'ring-2 ring-indigo-500 shadow-sm' : 'hover:shadow-xs'
              )}
              style={{
                borderColor: isSelectedCat
                  ? cat.color
                  : colors.$24,
                backgroundColor: isSelectedCat
                  ? hexToRgba(cat.color, 0.06)
                  : colors.$1,
              }}
            >
              {/* Category Header */}
              <button
                type="button"
                onClick={() =>
                  onSelectCategory(isSelectedCat ? 'all' : catFilterVal)
                }
                className="w-full text-left flex items-start justify-between gap-2 group"
              >
                <div className="flex items-center gap-2 min-w-0">
                  <span
                    className="w-3 h-3 rounded-full shrink-0"
                    style={{ backgroundColor: cat.color }}
                  />
                  <div className="min-w-0">
                    <div className="text-xs font-bold truncate group-hover:text-indigo-500 transition">
                      {cat.name}
                    </div>
                    <div className="text-[10px] text-gray-500 dark:text-gray-400">
                      {cat.count} {cat.count === 1 ? 'lançamento' : 'lançamentos'} • {pct}% do volume
                    </div>
                  </div>
                </div>

                <div className="text-right shrink-0">
                  {cat.income > 0 && (
                    <div className="text-xs font-bold text-emerald-600 dark:text-emerald-400">
                      + {formatVal(cat.income)}
                    </div>
                  )}
                  {cat.expense > 0 && (
                    <div className="text-xs font-bold text-rose-600 dark:text-rose-400">
                      - {formatVal(cat.expense)}
                    </div>
                  )}
                </div>
              </button>

              {/* Share Progress Bar */}
              <div className="w-full h-1.5 rounded-full bg-gray-200/70 dark:bg-gray-700/70 overflow-hidden">
                <div
                  className="h-full rounded-full transition-all duration-300"
                  style={{
                    width: `${Math.max(pct, 3)}%`,
                    backgroundColor: cat.color,
                  }}
                />
              </div>

              {/* Subcategories Chips */}
              {cat.subcategories.length > 0 && (
                <div className="flex flex-wrap gap-1.5 pt-0.5">
                  {cat.subcategories.map((sub) => {
                    const subFilterVal =
                      sub.id !== null ? String(sub.id) : 'uncategorized';
                    const isSelectedSub =
                      isSelectedCat && activeSubcategoryFilter === subFilterVal;

                    return (
                      <button
                        key={`${cat.key}_${sub.id ?? 'none'}`}
                        type="button"
                        onClick={() =>
                          onSelectSubcategory(
                            catFilterVal,
                            isSelectedSub ? 'all' : subFilterVal
                          )
                        }
                        className={classNames(
                          'inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-medium border transition',
                          isSelectedSub
                            ? 'font-bold ring-1 ring-indigo-500'
                            : 'hover:opacity-85'
                        )}
                        style={{
                          borderColor: hexToRgba(sub.color || cat.color, 0.35),
                          backgroundColor: hexToRgba(
                            sub.color || cat.color,
                            isSelectedSub ? 0.22 : 0.09
                          ),
                          color: colors.$3,
                        }}
                        title={`${sub.name}: ${sub.count} lançamento(s)`}
                      >
                        <ChevronRight size={9} className="opacity-60" />
                        <span className="truncate max-w-[115px]">{sub.name}</span>
                        <span className="opacity-70 font-mono">
                          ({sub.count})
                        </span>
                      </button>
                    );
                  })}
                </div>
              )}
            </div>
          );
        })}
      </div>
    </Card>
  );
}
