/**
 * GestoreMio - Gerenciador de Categorias e Subcategorias do Livro Caixa
 */

import classNames from 'classnames';
import { useEffect, useMemo, useState } from 'react';
import {
  Check,
  ChevronDown,
  ChevronRight,
  Edit2,
  Folder,
  Layers,
  Plus,
  RefreshCw,
  Search,
  Tag,
  Trash2,
  X,
} from 'react-feather';
import { useColorScheme } from '$app/common/colors';
import { endpoint } from '$app/common/helpers';
import { request } from '$app/common/helpers/request';
import { toast } from '$app/common/helpers/toast/toast';
import { Spinner } from '$app/components/Spinner';
import {
  CATEGORY_COLOR_PALETTE,
  CATEGORY_TYPE_LABELS,
  CashbookCategory,
  CashbookCategoryType,
  CashbookSubcategory,
  hexToRgba,
} from './types';

interface CategoryManagerModalProps {
  visible: boolean;
  onClose: () => void;
  categories: CashbookCategory[];
  onChanged: () => void;
}

export function CategoryManagerModal({
  visible,
  onClose,
  categories,
  onChanged,
}: CategoryManagerModalProps) {
  const colors = useColorScheme();

  const [typeFilter, setTypeFilter] = useState<'all' | CashbookCategoryType>('all');
  const [searchTerm, setSearchTerm] = useState('');
  const [expandedIds, setExpandedIds] = useState<Record<number, boolean>>({});
  const [busyKey, setBusyKey] = useState<string | null>(null);

  // Create / Edit Category form state
  const [showCategoryForm, setShowCategoryForm] = useState(false);
  const [editingCategory, setEditingCategory] = useState<CashbookCategory | null>(null);
  const [catName, setCatName] = useState('');
  const [catType, setCatType] = useState<CashbookCategoryType>('expense');
  const [catColor, setCatColor] = useState('#6366f1');
  const [catDescription, setCatDescription] = useState('');
  const [initialSubsText, setInitialSubsText] = useState('');

  // Quick-add subcategory per category
  const [newSubDrafts, setNewSubDrafts] = useState<Record<number, string>>({});

  // Inline edit subcategory
  const [editingSub, setEditingSub] = useState<CashbookSubcategory | null>(null);
  const [editSubName, setEditSubName] = useState('');
  const [editSubColor, setEditSubColor] = useState('');

  // Inline delete confirmations (no ugly window.confirm)
  const [confirmDeleteCatId, setConfirmDeleteCatId] = useState<number | null>(null);
  const [confirmDeleteSubId, setConfirmDeleteSubId] = useState<number | null>(null);

  useEffect(() => {
    if (!visible) return;
    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        onClose();
      }
    };
    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [visible, onClose]);

  const filteredCategories = useMemo(() => {
    const q = searchTerm.trim().toLowerCase();
    return categories.filter((cat) => {
      if (typeFilter !== 'all' && cat.type !== typeFilter) {
        return false;
      }
      if (!q) return true;
      if (cat.name.toLowerCase().includes(q)) return true;
      if ((cat.description || '').toLowerCase().includes(q)) return true;
      return cat.subcategories.some((sub) => sub.name.toLowerCase().includes(q));
    });
  }, [categories, typeFilter, searchTerm]);

  const openCreateCategory = () => {
    setEditingCategory(null);
    setCatName('');
    setCatType(typeFilter === 'all' ? 'expense' : typeFilter);
    setCatColor('#6366f1');
    setCatDescription('');
    setInitialSubsText('');
    setShowCategoryForm(true);
  };

  const openEditCategory = (cat: CashbookCategory) => {
    setEditingCategory(cat);
    setCatName(cat.name);
    setCatType(cat.type);
    setCatColor(cat.color || '#6366f1');
    setCatDescription(cat.description || '');
    setInitialSubsText('');
    setShowCategoryForm(true);
  };

  const closeCategoryForm = () => {
    setShowCategoryForm(false);
    setEditingCategory(null);
  };

  const handleSaveCategory = async (e: React.FormEvent) => {
    e.preventDefault();
    const trimmed = catName.trim();
    if (!trimmed) {
      toast.error('Informe o nome da categoria.');
      return;
    }

    setBusyKey('save-category');
    try {
      if (editingCategory) {
        await request(
          'PUT',
          endpoint(`/api/v1/cashbook/categories/${editingCategory.id}`),
          {
            name: trimmed,
            type: catType,
            color: catColor,
            description: catDescription.trim() || null,
          }
        );
        toast.success('Categoria atualizada com sucesso!');
      } else {
        const parsedSubs = initialSubsText
          .split(',')
          .map((s) => s.trim())
          .filter(Boolean)
          .map((name) => ({ name, color: catColor }));

        const res = await request('POST', endpoint('/api/v1/cashbook/categories'), {
          name: trimmed,
          type: catType,
          color: catColor,
          description: catDescription.trim() || null,
          subcategories: parsedSubs.length > 0 ? parsedSubs : undefined,
        });
        const newId = res?.data?.data?.id;
        if (newId) {
          setExpandedIds((prev) => ({ ...prev, [newId]: true }));
        }
        toast.success('Categoria criada com sucesso!');
      }

      closeCategoryForm();
      onChanged();
    } catch (error: any) {
      const msg =
        error?.response?.data?.message || 'Não foi possível salvar a categoria.';
      toast.error(msg);
    } finally {
      setBusyKey(null);
    }
  };

  const handleDeleteCategory = async (catId: number) => {
    setBusyKey(`del-cat-${catId}`);
    try {
      await request('DELETE', endpoint(`/api/v1/cashbook/categories/${catId}`));
      toast.success('Categoria removida com sucesso.');
      setConfirmDeleteCatId(null);
      onChanged();
    } catch (error: any) {
      toast.error(
        error?.response?.data?.message || 'Erro ao remover a categoria.'
      );
    } finally {
      setBusyKey(null);
    }
  };

  const handleCreateSubcategory = async (cat: CashbookCategory) => {
    const raw = (newSubDrafts[cat.id] || '').trim();
    if (!raw) return;

    setBusyKey(`add-sub-${cat.id}`);
    try {
      await request(
        'POST',
        endpoint(`/api/v1/cashbook/categories/${cat.id}/subcategories`),
        {
          name: raw,
          color: cat.color || '#6366f1',
        }
      );
      setNewSubDrafts((prev) => ({ ...prev, [cat.id]: '' }));
      setExpandedIds((prev) => ({ ...prev, [cat.id]: true }));
      toast.success(`Subcategoria "${raw}" adicionada!`);
      onChanged();
    } catch (error: any) {
      toast.error(
        error?.response?.data?.message || 'Erro ao criar subcategoria.'
      );
    } finally {
      setBusyKey(null);
    }
  };

  const handleUpdateSubcategory = async (sub: CashbookSubcategory) => {
    const trimmed = editSubName.trim();
    if (!trimmed) return;

    setBusyKey(`edit-sub-${sub.id}`);
    try {
      await request('PUT', endpoint(`/api/v1/cashbook/subcategories/${sub.id}`), {
        name: trimmed,
        color: editSubColor || sub.color,
      });
      setEditingSub(null);
      toast.success('Subcategoria atualizada!');
      onChanged();
    } catch (error: any) {
      toast.error(
        error?.response?.data?.message || 'Erro ao atualizar subcategoria.'
      );
    } finally {
      setBusyKey(null);
    }
  };

  const handleDeleteSubcategory = async (subId: number) => {
    setBusyKey(`del-sub-${subId}`);
    try {
      await request('DELETE', endpoint(`/api/v1/cashbook/subcategories/${subId}`));
      setConfirmDeleteSubId(null);
      toast.success('Subcategoria removida.');
      onChanged();
    } catch (error: any) {
      toast.error(
        error?.response?.data?.message || 'Erro ao remover subcategoria.'
      );
    } finally {
      setBusyKey(null);
    }
  };

  const handleSyncAsaasCategories = async () => {
    setBusyKey('sync-asaas-cats');
    try {
      const res = await request(
        'POST',
        endpoint('/api/v1/cashbook/sync_asaas_categories')
      );
      toast.success(
        res?.data?.message || 'Categorias populadas via API Asaas!'
      );
      onChanged();
    } catch (error: any) {
      toast.error(
        error?.response?.data?.message ||
          'Não foi possível popular categorias via Asaas.'
      );
    } finally {
      setBusyKey(null);
    }
  };

  if (!visible) return null;

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/55 backdrop-blur-[2px]"
      onClick={onClose}
    >
      <div
        className="w-full max-w-3xl max-h-[88vh] flex flex-col rounded-xl shadow-2xl border overflow-hidden"
        style={{
          backgroundColor: colors.$1,
          borderColor: colors.$24,
          color: colors.$3,
        }}
        onClick={(e) => e.stopPropagation()}
      >
        {/* Header */}
        <div
          className="px-5 py-4 border-b flex items-center justify-between gap-3"
          style={{ borderColor: colors.$24, backgroundColor: colors.$2 }}
        >
          <div className="flex items-center gap-2.5">
            <div className="w-9 h-9 rounded-lg flex items-center justify-center bg-indigo-500/15 text-indigo-500">
              <Layers size={18} />
            </div>
            <div>
              <h2 className="text-sm font-bold leading-tight">
                Categorias & Subcategorias do Livro Caixa
              </h2>
              <p className="text-[11px] text-gray-500 dark:text-gray-400">
                Organize receitas e despesas em categorias hierárquicas para filtros e relatórios precisos.
              </p>
            </div>
          </div>

          <button
            type="button"
            onClick={onClose}
            className="p-1.5 rounded-lg hover:bg-gray-200/60 dark:hover:bg-gray-700/60 text-gray-500 transition"
            title="Fechar"
          >
            <X size={18} />
          </button>
        </div>

        {/* Toolbar */}
        <div
          className="px-5 py-3 border-b flex flex-wrap items-center justify-between gap-2.5"
          style={{ borderColor: colors.$24 }}
        >
          {/* Type filter pills */}
          <div
            className="flex items-center rounded-lg border p-0.5 text-xs"
            style={{ borderColor: colors.$24 }}
          >
            {(
              [
                { id: 'all', label: 'Todas' },
                { id: 'income', label: 'Receitas' },
                { id: 'expense', label: 'Despesas' },
                { id: 'both', label: 'Ambos' },
              ] as const
            ).map((tab) => (
              <button
                key={tab.id}
                type="button"
                onClick={() => setTypeFilter(tab.id)}
                className={classNames('px-2.5 py-1 rounded-md font-medium transition', {
                  'bg-indigo-600 text-white shadow-xs': typeFilter === tab.id,
                  'text-gray-500 hover:text-gray-700 dark:hover:text-gray-200':
                    typeFilter !== tab.id,
                })}
              >
                {tab.label}
              </button>
            ))}
          </div>

          {/* Search + New button */}
          <div className="flex items-center gap-2 flex-1 sm:flex-initial justify-end">
            <div className="relative flex-1 sm:w-52">
              <Search
                size={13}
                className="absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400"
              />
              <input
                type="text"
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
                placeholder="Buscar categoria..."
                className="w-full pl-8 pr-7 py-1.5 text-xs rounded-lg border focus:outline-none focus:ring-1 focus:ring-indigo-500"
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
                  <X size={12} />
                </button>
              )}
            </div>

            <button
              type="button"
              onClick={handleSyncAsaasCategories}
              disabled={busyKey === 'sync-asaas-cats'}
              className="flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg bg-sky-600 hover:bg-sky-700 text-white shadow-sm transition whitespace-nowrap disabled:opacity-50"
              title="Analisar transações da API Asaas e popular categorias e subcategorias automaticamente"
            >
              <RefreshCw
                size={13}
                className={classNames({
                  'animate-spin': busyKey === 'sync-asaas-cats',
                })}
              />
              <span>Popular via Asaas</span>
            </button>

            <button
              type="button"
              onClick={openCreateCategory}
              className="flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white shadow-sm transition whitespace-nowrap"
            >
              <Plus size={14} />
              <span>Nova Categoria</span>
            </button>
          </div>
        </div>

        {/* Body */}
        <div className="flex-1 overflow-y-auto px-5 py-4 space-y-4">
          {/* Create/Edit Category Form Panel */}
          {showCategoryForm && (
            <form
              onSubmit={handleSaveCategory}
              className="p-4 rounded-xl border space-y-3.5 shadow-sm"
              style={{
                borderColor: hexToRgba(catColor, 0.45),
                backgroundColor: hexToRgba(catColor, 0.05),
              }}
            >
              <div className="flex items-center justify-between">
                <div className="flex items-center gap-2 text-xs font-bold">
                  <span
                    className="w-3 h-3 rounded-full"
                    style={{ backgroundColor: catColor }}
                  />
                  <span>
                    {editingCategory
                      ? `Editando categoria: ${editingCategory.name}`
                      : 'Criar Nova Categoria'}
                  </span>
                </div>
                <button
                  type="button"
                  onClick={closeCategoryForm}
                  className="text-gray-400 hover:text-gray-600"
                >
                  <X size={15} />
                </button>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-[11px] font-semibold mb-1 text-gray-500 dark:text-gray-400">
                    Nome da Categoria *
                  </label>
                  <input
                    type="text"
                    value={catName}
                    onChange={(e) => setCatName(e.target.value)}
                    placeholder="Ex: Marketing, Receitas Recorrentes..."
                    maxLength={120}
                    required
                    className="w-full px-3 py-1.5 text-xs rounded-lg border focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    style={{
                      borderColor: colors.$24,
                      backgroundColor: colors.$1,
                      color: colors.$3,
                    }}
                  />
                </div>

                <div>
                  <label className="block text-[11px] font-semibold mb-1 text-gray-500 dark:text-gray-400">
                    Modalidade / Tipo *
                  </label>
                  <div
                    className="grid grid-cols-3 gap-1 p-0.5 rounded-lg border"
                    style={{
                      borderColor: colors.$24,
                      backgroundColor: colors.$1,
                    }}
                  >
                    {(
                      [
                        { id: 'income', label: 'Receita', active: 'bg-emerald-600 text-white' },
                        { id: 'expense', label: 'Despesa', active: 'bg-rose-600 text-white' },
                        { id: 'both', label: 'Ambos', active: 'bg-indigo-600 text-white' },
                      ] as const
                    ).map((opt) => (
                      <button
                        key={opt.id}
                        type="button"
                        onClick={() => setCatType(opt.id)}
                        className={classNames(
                          'py-1 text-xs font-semibold rounded-md transition',
                          catType === opt.id
                            ? opt.active
                            : 'text-gray-500 hover:text-gray-700 dark:hover:text-gray-200'
                        )}
                      >
                        {opt.label}
                      </button>
                    ))}
                  </div>
                </div>
              </div>

              {/* Color Swatches */}
              <div>
                <label className="block text-[11px] font-semibold mb-1.5 text-gray-500 dark:text-gray-400">
                  Cor de identificação
                </label>
                <div className="flex flex-wrap items-center gap-1.5">
                  {CATEGORY_COLOR_PALETTE.map((hex) => (
                    <button
                      key={hex}
                      type="button"
                      onClick={() => setCatColor(hex)}
                      className={classNames(
                        'w-6 h-6 rounded-full flex items-center justify-center transition transform hover:scale-110',
                        catColor.toLowerCase() === hex.toLowerCase()
                          ? 'ring-2 ring-offset-2 ring-indigo-500 scale-110'
                          : ''
                      )}
                      style={{ backgroundColor: hex }}
                      title={hex}
                    >
                      {catColor.toLowerCase() === hex.toLowerCase() && (
                        <Check size={12} className="text-white" />
                      )}
                    </button>
                  ))}
                  <label
                    className="ml-1 flex items-center gap-1 px-2 py-0.5 rounded-full border text-[11px] cursor-pointer"
                    style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}
                  >
                    <input
                      type="color"
                      value={catColor}
                      onChange={(e) => setCatColor(e.target.value)}
                      className="w-4 h-4 border-0 p-0 bg-transparent cursor-pointer"
                    />
                    <span className="font-mono text-[10px]">{catColor}</span>
                  </label>
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-[11px] font-semibold mb-1 text-gray-500 dark:text-gray-400">
                    Descrição (opcional)
                  </label>
                  <input
                    type="text"
                    value={catDescription}
                    onChange={(e) => setCatDescription(e.target.value)}
                    placeholder="Breve descrição de uso..."
                    maxLength={255}
                    className="w-full px-3 py-1.5 text-xs rounded-lg border focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    style={{
                      borderColor: colors.$24,
                      backgroundColor: colors.$1,
                      color: colors.$3,
                    }}
                  />
                </div>

                {!editingCategory && (
                  <div>
                    <label className="block text-[11px] font-semibold mb-1 text-gray-500 dark:text-gray-400">
                      Subcategorias iniciais (separadas por vírgula)
                    </label>
                    <input
                      type="text"
                      value={initialSubsText}
                      onChange={(e) => setInitialSubsText(e.target.value)}
                      placeholder="Ex: Google Ads, Meta Ads, Eventos"
                      className="w-full px-3 py-1.5 text-xs rounded-lg border focus:outline-none focus:ring-1 focus:ring-indigo-500"
                      style={{
                        borderColor: colors.$24,
                        backgroundColor: colors.$1,
                        color: colors.$3,
                      }}
                    />
                  </div>
                )}
              </div>

              <div className="flex items-center justify-end gap-2 pt-1">
                <button
                  type="button"
                  onClick={closeCategoryForm}
                  className="px-3 py-1.5 text-xs font-medium rounded-lg border transition hover:opacity-80"
                  style={{ borderColor: colors.$24 }}
                >
                  Cancelar
                </button>
                <button
                  type="submit"
                  disabled={busyKey === 'save-category'}
                  className="flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white transition disabled:opacity-50"
                >
                  {busyKey === 'save-category' ? (
                    <span className="inline-flex w-3.5 h-3.5">
                      <Spinner variant="light" />
                    </span>
                  ) : (
                    <Check size={14} />
                  )}
                  <span>{editingCategory ? 'Salvar Alterações' : 'Criar Categoria'}</span>
                </button>
              </div>
            </form>
          )}

          {/* Category List */}
          {filteredCategories.length === 0 ? (
            <div className="py-12 text-center space-y-2">
              <div className="w-11 h-11 mx-auto rounded-full bg-gray-100 dark:bg-gray-800 flex items-center justify-center text-gray-400">
                <Folder size={18} />
              </div>
              <p className="text-xs font-semibold">Nenhuma categoria encontrada</p>
              <p className="text-[11px] text-gray-500">
                Crie uma nova categoria para organizar seus lançamentos.
              </p>
            </div>
          ) : (
            <div className="space-y-2.5">
              {filteredCategories.map((cat) => {
                const isExpanded =
                  expandedIds[cat.id] !== undefined
                    ? expandedIds[cat.id]
                    : searchTerm.trim().length > 0;
                const typeBadgeClass =
                  cat.type === 'income'
                    ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                    : cat.type === 'expense'
                      ? 'bg-rose-500/15 text-rose-600 dark:text-rose-400'
                      : 'bg-indigo-500/15 text-indigo-600 dark:text-indigo-400';

                return (
                  <div
                    key={cat.id}
                    className="rounded-xl border overflow-hidden transition"
                    style={{
                      borderColor: colors.$24,
                      backgroundColor: colors.$1,
                    }}
                  >
                    {/* Category Row */}
                    <div
                      className="px-3.5 py-2.5 flex items-center justify-between gap-2 cursor-pointer hover:bg-gray-50/70 dark:hover:bg-gray-800/40 transition"
                      onClick={() =>
                        setExpandedIds((prev) => ({
                          ...prev,
                          [cat.id]: !isExpanded,
                        }))
                      }
                    >
                      <div className="flex items-center gap-2.5 min-w-0">
                        <span className="text-gray-400 shrink-0">
                          {isExpanded ? (
                            <ChevronDown size={15} />
                          ) : (
                            <ChevronRight size={15} />
                          )}
                        </span>
                        <span
                          className="w-3 h-3 rounded-full shrink-0 shadow-xs"
                          style={{ backgroundColor: cat.color || '#6366f1' }}
                        />
                        <div className="min-w-0">
                          <div className="flex items-center gap-2 flex-wrap">
                            <span className="text-xs font-bold truncate">
                              {cat.name}
                            </span>
                            <span
                              className={classNames(
                                'px-1.5 py-0.5 text-[10px] font-semibold rounded-full',
                                typeBadgeClass
                              )}
                            >
                              {CATEGORY_TYPE_LABELS[cat.type]}
                            </span>
                            <span className="text-[10px] text-gray-500 dark:text-gray-400">
                              {cat.subcategories.length} sub • {cat.total_count}{' '}
                              {cat.total_count === 1 ? 'lançamento' : 'lançamentos'}
                            </span>
                          </div>
                          {cat.description && (
                            <p className="text-[11px] text-gray-500 dark:text-gray-400 truncate mt-0.5">
                              {cat.description}
                            </p>
                          )}
                        </div>
                      </div>

                      {/* Actions */}
                      <div
                        className="flex items-center gap-1 shrink-0"
                        onClick={(e) => e.stopPropagation()}
                      >
                        {confirmDeleteCatId === cat.id ? (
                          <div className="flex items-center gap-1 bg-rose-500/10 border border-rose-500/30 rounded-lg px-2 py-1">
                            <span className="text-[10px] font-semibold text-rose-600 dark:text-rose-400">
                              Excluir?
                            </span>
                            <button
                              type="button"
                              disabled={busyKey === `del-cat-${cat.id}`}
                              onClick={() => handleDeleteCategory(cat.id)}
                              className="px-1.5 py-0.5 text-[10px] font-bold rounded bg-rose-600 text-white hover:bg-rose-700"
                            >
                              Sim
                            </button>
                            <button
                              type="button"
                              onClick={() => setConfirmDeleteCatId(null)}
                              className="px-1.5 py-0.5 text-[10px] rounded border"
                              style={{ borderColor: colors.$24 }}
                            >
                              Não
                            </button>
                          </div>
                        ) : (
                          <>
                            <button
                              type="button"
                              onClick={() => openEditCategory(cat)}
                              className="p-1.5 rounded-md text-gray-400 hover:text-indigo-500 hover:bg-indigo-500/10 transition"
                              title="Editar categoria"
                            >
                              <Edit2 size={13} />
                            </button>
                            <button
                              type="button"
                              onClick={() => setConfirmDeleteCatId(cat.id)}
                              className="p-1.5 rounded-md text-gray-400 hover:text-rose-500 hover:bg-rose-500/10 transition"
                              title="Excluir categoria"
                            >
                              <Trash2 size={13} />
                            </button>
                          </>
                        )}
                      </div>
                    </div>

                    {/* Subcategories Panel */}
                    {isExpanded && (
                      <div
                        className="px-4 py-3 border-t space-y-2.5"
                        style={{
                          borderColor: colors.$24,
                          backgroundColor: colors.$2,
                        }}
                      >
                        <div className="flex items-center justify-between">
                          <span className="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 flex items-center gap-1">
                            <Tag size={11} />
                            <span>Subcategorias</span>
                          </span>
                        </div>

                        {cat.subcategories.length === 0 ? (
                          <p className="text-[11px] text-gray-500 italic">
                            Nenhuma subcategoria cadastrada ainda.
                          </p>
                        ) : (
                          <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            {cat.subcategories.map((sub) => {
                              const isEditingThisSub = editingSub?.id === sub.id;
                              return (
                                <div
                                  key={sub.id}
                                  className="px-2.5 py-1.5 rounded-lg border flex items-center justify-between gap-2 text-xs"
                                  style={{
                                    borderColor: colors.$24,
                                    backgroundColor: colors.$1,
                                  }}
                                >
                                  {isEditingThisSub ? (
                                    <div className="flex items-center gap-1.5 flex-1">
                                      <input
                                        type="color"
                                        value={editSubColor || sub.color || cat.color}
                                        onChange={(e) => setEditSubColor(e.target.value)}
                                        className="w-5 h-5 rounded border-0 p-0 bg-transparent cursor-pointer shrink-0"
                                      />
                                      <input
                                        type="text"
                                        value={editSubName}
                                        onChange={(e) => setEditSubName(e.target.value)}
                                        onKeyDown={(e) => {
                                          if (e.key === 'Enter') {
                                            e.preventDefault();
                                            handleUpdateSubcategory(sub);
                                          } else if (e.key === 'Escape') {
                                            setEditingSub(null);
                                          }
                                        }}
                                        autoFocus
                                        className="flex-1 min-w-0 px-2 py-0.5 text-xs rounded border focus:outline-none focus:ring-1 focus:ring-indigo-500"
                                        style={{
                                          borderColor: colors.$24,
                                          backgroundColor: colors.$1,
                                          color: colors.$3,
                                        }}
                                      />
                                      <button
                                        type="button"
                                        onClick={() => handleUpdateSubcategory(sub)}
                                        disabled={busyKey === `edit-sub-${sub.id}`}
                                        className="p-1 rounded bg-emerald-600 text-white hover:bg-emerald-700"
                                        title="Salvar"
                                      >
                                        <Check size={12} />
                                      </button>
                                      <button
                                        type="button"
                                        onClick={() => setEditingSub(null)}
                                        className="p-1 rounded text-gray-400 hover:text-gray-600"
                                        title="Cancelar"
                                      >
                                        <X size={12} />
                                      </button>
                                    </div>
                                  ) : (
                                    <>
                                      <div className="flex items-center gap-2 min-w-0">
                                        <span
                                          className="w-2.5 h-2.5 rounded-full shrink-0"
                                          style={{
                                            backgroundColor: sub.color || cat.color,
                                          }}
                                        />
                                        <span className="truncate font-medium">
                                          {sub.name}
                                        </span>
                                        <span className="text-[10px] text-gray-400 shrink-0">
                                          ({sub.total_count})
                                        </span>
                                      </div>

                                      <div className="flex items-center gap-0.5 shrink-0">
                                        {confirmDeleteSubId === sub.id ? (
                                          <div className="flex items-center gap-1">
                                            <button
                                              type="button"
                                              onClick={() =>
                                                handleDeleteSubcategory(sub.id)
                                              }
                                              disabled={
                                                busyKey === `del-sub-${sub.id}`
                                              }
                                              className="px-1.5 py-0.5 text-[10px] font-bold rounded bg-rose-600 text-white"
                                            >
                                              Sim
                                            </button>
                                            <button
                                              type="button"
                                              onClick={() =>
                                                setConfirmDeleteSubId(null)
                                              }
                                              className="px-1.5 py-0.5 text-[10px] rounded border"
                                              style={{ borderColor: colors.$24 }}
                                            >
                                              Não
                                            </button>
                                          </div>
                                        ) : (
                                          <>
                                            <button
                                              type="button"
                                              onClick={() => {
                                                setEditingSub(sub);
                                                setEditSubName(sub.name);
                                                setEditSubColor(
                                                  sub.color || cat.color
                                                );
                                              }}
                                              className="p-1 rounded text-gray-400 hover:text-indigo-500 transition"
                                              title="Editar subcategoria"
                                            >
                                              <Edit2 size={12} />
                                            </button>
                                            <button
                                              type="button"
                                              onClick={() =>
                                                setConfirmDeleteSubId(sub.id)
                                              }
                                              className="p-1 rounded text-gray-400 hover:text-rose-500 transition"
                                              title="Remover subcategoria"
                                            >
                                              <Trash2 size={12} />
                                            </button>
                                          </>
                                        )}
                                      </div>
                                    </>
                                  )}
                                </div>
                              );
                            })}
                          </div>
                        )}

                        {/* Quick-add subcategory inline form */}
                        <div className="flex items-center gap-2 pt-1">
                          <input
                            type="text"
                            value={newSubDrafts[cat.id] || ''}
                            onChange={(e) =>
                              setNewSubDrafts((prev) => ({
                                ...prev,
                                [cat.id]: e.target.value,
                              }))
                            }
                            onKeyDown={(e) => {
                              if (e.key === 'Enter') {
                                e.preventDefault();
                                handleCreateSubcategory(cat);
                              }
                            }}
                            placeholder={`Nova subcategoria em "${cat.name}"...`}
                            maxLength={120}
                            className="flex-1 px-2.5 py-1.5 text-xs rounded-lg border focus:outline-none focus:ring-1 focus:ring-indigo-500"
                            style={{
                              borderColor: colors.$24,
                              backgroundColor: colors.$1,
                              color: colors.$3,
                            }}
                          />
                          <button
                            type="button"
                            disabled={
                              !(newSubDrafts[cat.id] || '').trim() ||
                              busyKey === `add-sub-${cat.id}`
                            }
                            onClick={() => handleCreateSubcategory(cat)}
                            className="flex items-center gap-1 px-3 py-1.5 text-xs font-semibold rounded-lg text-white transition disabled:opacity-40"
                            style={{ backgroundColor: cat.color || '#6366f1' }}
                          >
                            {busyKey === `add-sub-${cat.id}` ? (
                              <span className="inline-flex w-3 h-3">
                                <Spinner variant="light" />
                              </span>
                            ) : (
                              <Plus size={13} />
                            )}
                            <span>Adicionar</span>
                          </button>
                        </div>
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          )}
        </div>

        {/* Footer */}
        <div
          className="px-5 py-3 border-t flex items-center justify-between text-[11px] text-gray-500"
          style={{ borderColor: colors.$24, backgroundColor: colors.$2 }}
        >
          <span>
            Total: <strong>{categories.length}</strong> categorias e{' '}
            <strong>
              {categories.reduce((acc, c) => acc + c.subcategories.length, 0)}
            </strong>{' '}
            subcategorias
          </span>
          <button
            type="button"
            onClick={onClose}
            className="px-3.5 py-1.5 text-xs font-semibold rounded-lg border transition hover:opacity-80"
            style={{
              borderColor: colors.$24,
              backgroundColor: colors.$1,
              color: colors.$3,
            }}
          >
            Concluir
          </button>
        </div>
      </div>
    </div>
  );
}
