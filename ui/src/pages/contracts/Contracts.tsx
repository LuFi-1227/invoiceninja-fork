/**
 * GestoreMio - Módulo de Contratos e Assinaturas Eletrônicas (Integração Assinafy)
 */

import { useQuery, useQueryClient } from '@tanstack/react-query';
import classNames from 'classnames';
import dayjs from 'dayjs';
import { useState } from 'react';
import {
  CheckCircle,
  Clock,
  Copy,
  Download,
  Edit2,
  Eye,
  FilePlus,
  FileText,
  Layers,
  MessageSquare,
  Plus,
  RefreshCw,
  Search,
  Send,
  Settings,
  Slash,
  Trash2,
  X,
} from 'react-feather';
import { useTranslation } from 'react-i18next';
import { useColorScheme } from '$app/common/colors';
import { endpoint } from '$app/common/helpers';
import { request } from '$app/common/helpers/request';
import { toast } from '$app/common/helpers/toast/toast';
import { useFormatMoney } from '$app/common/hooks/money/useFormatMoney';
import { useCurrentCompany } from '$app/common/hooks/useCurrentCompany';
import { useTitle } from '$app/common/hooks/useTitle';
import { Card } from '$app/components/cards';
import { useCashbookCategoryFilter } from '$app/components/cashbook/useCashbookCategoryFilter';
import { Default } from '$app/components/layouts/Default';
import { Spinner } from '$app/components/Spinner';
import { AssinafySettingsModal } from './AssinafySettingsModal';
import { ContractDetailsModal } from './ContractDetailsModal';
import { ContractEditorModal } from './ContractEditorModal';
import { ContractRichEditor } from './ContractRichEditor';
import {
  AssinafySettingsData,
  CONTRACT_STATUS_META,
  Contract,
  ContractStatus,
  ContractTemplate,
} from './types';

export default function Contracts() {
  const [t] = useTranslation();
  useTitle('Contratos & Assinaturas');

  const colors = useColorScheme();
  const formatMoney = useFormatMoney();
  const company = useCurrentCompany();
  const queryClient = useQueryClient();

  const [activeTab, setActiveTab] = useState<'contracts' | 'templates'>('contracts');
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [search, setSearch] = useState<string>('');

  const {
    categoryId,
    subcategoryId,
    FilterControls: CategoryFilterControls,
  } = useCashbookCategoryFilter('both');

  const [showEditor, setShowEditor] = useState(false);
  const [editingContract, setEditingContract] = useState<Contract | null>(null);
  const [detailsContract, setDetailsContract] = useState<Contract | null>(null);
  const [showSettingsModal, setShowSettingsModal] = useState(false);
  const [busyId, setBusyId] = useState<string | null>(null);

  // Template inline creator/editor
  const [showTplForm, setShowTplForm] = useState(false);
  const [editingTpl, setEditingTpl] = useState<ContractTemplate | null>(null);
  const [tplName, setTplName] = useState('');
  const [tplCategory, setTplCategory] = useState('');
  const [tplContent, setTplContent] = useState('');

  const { data: contractsRes, isLoading, isFetching } = useQuery<{
    data: Contract[];
    meta: { counts: Record<string, number> };
  }>({
    queryKey: ['contracts', statusFilter, search, categoryId, subcategoryId],
    queryFn: () => {
      const p = new URLSearchParams();
      if (statusFilter !== 'all') p.set('status', statusFilter);
      if (search.trim()) p.set('search', search.trim());
      if (categoryId !== 'all') p.set('cashbook_category_id', categoryId);
      if (subcategoryId !== 'all') p.set('cashbook_subcategory_id', subcategoryId);
      return request('GET', endpoint(`/api/v1/contracts?${p.toString()}`)).then(
        (res) => res.data
      );
    },
    staleTime: 20000,
  });

  const { data: templatesRes } = useQuery<{ data: ContractTemplate[] }>({
    queryKey: ['contract-templates'],
    queryFn: () =>
      request('GET', endpoint('/api/v1/contract_templates')).then(
        (res) => res.data
      ),
    staleTime: 60000,
  });

  const { data: settingsRes } = useQuery<{ data: AssinafySettingsData }>({
    queryKey: ['assinafy-settings'],
    queryFn: () =>
      request('GET', endpoint('/api/v1/assinafy/settings')).then(
        (res) => res.data
      ),
    staleTime: 60000,
  });

  const contracts = contractsRes?.data ?? [];
  const counts = contractsRes?.meta?.counts ?? {};
  const templates = templatesRes?.data ?? [];
  const assinafySettings = settingsRes?.data;

  const refreshAll = () => {
    queryClient.invalidateQueries({ queryKey: ['contracts'] });
    queryClient.invalidateQueries({ queryKey: ['contract-templates'] });
    queryClient.invalidateQueries({ queryKey: ['assinafy-settings'] });
  };

  const handleSendToAssinafy = async (contract: Contract) => {
    if (!assinafySettings?.configured) {
      toast.error('Configure sua API Key e Account ID da Assinafy primeiro.');
      setShowSettingsModal(true);
      return;
    }

    setBusyId(`send-${contract.id}`);
    try {
      const res = await request(
        'POST',
        endpoint(`/api/v1/contracts/${contract.id}/send_to_assinafy`)
      );
      toast.success(res.data?.message || 'Enviado para assinatura na Assinafy!');
      refreshAll();
    } catch (error: any) {
      toast.error(
        error?.response?.data?.message || 'Erro ao enviar contrato para Assinafy.'
      );
    } finally {
      setBusyId(null);
    }
  };

  const handleSyncAssinafy = async (contract: Contract) => {
    setBusyId(`sync-${contract.id}`);
    try {
      const res = await request(
        'POST',
        endpoint(`/api/v1/contracts/${contract.id}/sync_assinafy`)
      );
      toast.success(res.data?.message || 'Status sincronizado!');
      refreshAll();
    } catch (error: any) {
      toast.error(error?.response?.data?.message || 'Erro ao sincronizar status.');
    } finally {
      setBusyId(null);
    }
  };

  const handleSendWhatsApp = async (contract: Contract) => {
    setBusyId(`wa-${contract.id}`);
    try {
      const res = await request(
        'POST',
        endpoint(`/api/v1/contracts/${contract.id}/send_whatsapp`)
      );
      toast.success(res.data?.message || 'Link enviado via WhatsApp!');
    } catch (error: any) {
      toast.error(
        error?.response?.data?.message || 'Erro ao enviar pelo WhatsApp.'
      );
    } finally {
      setBusyId(null);
    }
  };

  const handleDuplicate = async (contract: Contract) => {
    setBusyId(`dup-${contract.id}`);
    try {
      const res = await request(
        'POST',
        endpoint(`/api/v1/contracts/${contract.id}/duplicate`)
      );
      toast.success(res.data?.message || 'Contrato duplicado!');
      refreshAll();
    } catch (error: any) {
      toast.error(error?.response?.data?.message || 'Erro ao duplicar.');
    } finally {
      setBusyId(null);
    }
  };

  const handleCancelContract = async (contract: Contract) => {
    setBusyId(`cancel-${contract.id}`);
    try {
      const res = await request(
        'POST',
        endpoint(`/api/v1/contracts/${contract.id}/cancel`)
      );
      toast.success(res.data?.message || 'Contrato cancelado.');
      refreshAll();
    } catch (error: any) {
      toast.error(error?.response?.data?.message || 'Erro ao cancelar.');
    } finally {
      setBusyId(null);
    }
  };

  const handleGenerateBilling = async (
    contract: Contract,
    type: 'invoice' | 'recurring_invoice'
  ) => {
    setBusyId(`bill-${contract.id}`);
    try {
      const res = await request(
        'POST',
        endpoint(`/api/v1/contracts/${contract.id}/generate_billing`),
        { type }
      );
      toast.success(res.data?.message || 'Cobrança gerada!');
      refreshAll();
    } catch (error: any) {
      toast.error(error?.response?.data?.message || 'Erro ao gerar cobrança.');
    } finally {
      setBusyId(null);
    }
  };

  const handleDeleteContract = async (contract: Contract) => {
    setBusyId(`del-${contract.id}`);
    try {
      await request('DELETE', endpoint(`/api/v1/contracts/${contract.id}`));
      toast.success('Contrato removido.');
      refreshAll();
    } catch (error: any) {
      toast.error(error?.response?.data?.message || 'Erro ao excluir contrato.');
    } finally {
      setBusyId(null);
    }
  };

  const handleDownloadPdf = (contract: Contract, type: 'signed' | 'original') => {
    setBusyId(`dl-${contract.id}`);
    request(
      'GET',
      endpoint(`/api/v1/contracts/${contract.id}/download?type=${type}`),
      {},
      { responseType: 'blob' }
    )
      .then((response) => {
        const blob = new Blob([response.data], { type: 'application/pdf' });
        const url = window.URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.setAttribute(
          'download',
          `${contract.number || 'contrato'}_${type === 'signed' ? 'assinado' : 'original'}.pdf`
        );
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.URL.revokeObjectURL(url);
      })
      .catch(() => toast.error('Erro ao baixar PDF.'))
      .finally(() => setBusyId(null));
  };

  const handleSaveTemplate = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!tplName.trim() || !tplContent.trim()) {
      toast.error('Nome e conteúdo são obrigatórios.');
      return;
    }

    setBusyId('save-tpl');
    try {
      if (editingTpl) {
        await request(
          'PUT',
          endpoint(`/api/v1/contract_templates/${editingTpl.id}`),
          { name: tplName.trim(), category: tplCategory.trim() || null, content: tplContent }
        );
        toast.success('Modelo atualizado!');
      } else {
        await request('POST', endpoint('/api/v1/contract_templates'), {
          name: tplName.trim(),
          category: tplCategory.trim() || null,
          content: tplContent,
        });
        toast.success('Modelo criado!');
      }
      setShowTplForm(false);
      setEditingTpl(null);
      refreshAll();
    } catch (error: any) {
      toast.error(error?.response?.data?.message || 'Erro ao salvar modelo.');
    } finally {
      setBusyId(null);
    }
  };

  const handleDeleteTemplate = async (id: number) => {
    try {
      await request('DELETE', endpoint(`/api/v1/contract_templates/${id}`));
      toast.success('Modelo removido.');
      refreshAll();
    } catch {
      toast.error('Erro ao remover modelo.');
    }
  };

  const formatVal = (val: number) =>
    String(
      formatMoney(val, company?.settings.country_id, company?.settings.currency_id)
    );

  return (
    <Default
      title="Contratos & Assinaturas"
      breadcrumbs={[
        { name: t('dashboard', { defaultValue: 'Início' }), href: '/dashboard' },
        { name: 'Contratos & Assinaturas', href: '/contracts' },
      ]}
      topRight={
        <div className="flex items-center flex-wrap gap-2">
          <button
            type="button"
            onClick={() => setShowSettingsModal(true)}
            className="flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded border shadow-sm transition hover:opacity-90"
            style={{
              borderColor: assinafySettings?.configured ? '#10b981' : colors.$24,
              backgroundColor: colors.$1,
              color: colors.$3,
            }}
          >
            <Settings size={14} className={assinafySettings?.configured ? 'text-emerald-500' : 'text-amber-500'} />
            <span>
              Assinafy{' '}
              {assinafySettings?.configured
                ? assinafySettings.test_mode
                  ? '(Sandbox)'
                  : '(Ativo)'
                : '(Configurar)'}
            </span>
          </button>

          <button
            type="button"
            onClick={() => {
              setEditingContract(null);
              setShowEditor(true);
            }}
            className="flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold rounded bg-indigo-600 hover:bg-indigo-700 text-white shadow-sm transition"
          >
            <Plus size={14} />
            <span>Novo Contrato</span>
          </button>
        </div>
      }
    >
      <div className="space-y-5">
        {/* KPIs */}
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <Card className="p-4 rounded-lg border shadow-sm" style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}>
            <div className="flex items-center justify-between">
              <div>
                <div className="text-[11px] font-semibold uppercase text-gray-500">Total de Contratos</div>
                <div className="text-2xl font-bold mt-1">{counts.all ?? 0}</div>
              </div>
              <div className="w-10 h-10 rounded-full bg-indigo-100 dark:bg-indigo-950 text-indigo-600 flex items-center justify-center">
                <FileText size={20} />
              </div>
            </div>
          </Card>

          <Card className="p-4 rounded-lg border shadow-sm" style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}>
            <div className="flex items-center justify-between">
              <div>
                <div className="text-[11px] font-semibold uppercase text-gray-500">Aguardando Assinatura</div>
                <div className="text-2xl font-bold mt-1 text-amber-600">
                  {(counts.pending_signature ?? 0) + (counts.partially_signed ?? 0)}
                </div>
              </div>
              <div className="w-10 h-10 rounded-full bg-amber-100 dark:bg-amber-950 text-amber-600 flex items-center justify-center">
                <Clock size={20} />
              </div>
            </div>
          </Card>

          <Card className="p-4 rounded-lg border shadow-sm" style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}>
            <div className="flex items-center justify-between">
              <div>
                <div className="text-[11px] font-semibold uppercase text-gray-500">Assinados / Certificados</div>
                <div className="text-2xl font-bold mt-1 text-emerald-600">{counts.signed ?? 0}</div>
              </div>
              <div className="w-10 h-10 rounded-full bg-emerald-100 dark:bg-emerald-950 text-emerald-600 flex items-center justify-center">
                <CheckCircle size={20} />
              </div>
            </div>
          </Card>

          <Card className="p-4 rounded-lg border shadow-sm" style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}>
            <div className="flex items-center justify-between">
              <div>
                <div className="text-[11px] font-semibold uppercase text-gray-500">Modelos Disponíveis</div>
                <div className="text-2xl font-bold mt-1 text-sky-600">{templates.length}</div>
              </div>
              <div className="w-10 h-10 rounded-full bg-sky-100 dark:bg-sky-950 text-sky-600 flex items-center justify-center">
                <Layers size={20} />
              </div>
            </div>
          </Card>
        </div>

        {/* Abas Contratos / Modelos */}
        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={() => setActiveTab('contracts')}
            className={classNames('px-3.5 py-1.5 text-xs font-semibold rounded-lg transition', {
              'bg-indigo-600 text-white shadow-xs': activeTab === 'contracts',
              'border text-gray-500': activeTab !== 'contracts',
            })}
            style={activeTab !== 'contracts' ? { borderColor: colors.$24 } : undefined}
          >
            Contratos ({counts.all ?? 0})
          </button>
          <button
            type="button"
            onClick={() => setActiveTab('templates')}
            className={classNames('px-3.5 py-1.5 text-xs font-semibold rounded-lg transition', {
              'bg-indigo-600 text-white shadow-xs': activeTab === 'templates',
              'border text-gray-500': activeTab !== 'templates',
            })}
            style={activeTab !== 'templates' ? { borderColor: colors.$24 } : undefined}
          >
            Modelos de Contrato ({templates.length})
          </button>
        </div>

        {activeTab === 'contracts' ? (
          <>
            {/* Barra de Filtros com Categoria e Subcategoria */}
            <Card className="p-3.5 rounded-lg border space-y-3" style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}>
              <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-1.5">
                  {[
                    { id: 'all', label: 'Todos' },
                    { id: 'draft', label: 'Rascunho' },
                    { id: 'pending_signature', label: 'Aguardando' },
                    { id: 'signed', label: 'Assinados' },
                    { id: 'cancelled', label: 'Cancelados' },
                    { id: 'expired', label: 'Expirados' },
                  ].map((st) => (
                    <button
                      key={st.id}
                      type="button"
                      onClick={() => setStatusFilter(st.id)}
                      className={classNames('px-2.5 py-1 text-xs rounded-md font-medium transition', {
                        'bg-indigo-600 text-white font-semibold': statusFilter === st.id,
                        'text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800': statusFilter !== st.id,
                      })}
                    >
                      {st.label}
                    </button>
                  ))}
                </div>

                {CategoryFilterControls}
              </div>

              <div className="relative w-full">
                <Search size={14} className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" />
                <input
                  type="text"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder="Buscar por título, nº ou cliente..."
                  className="w-full pl-8 pr-7 py-1.5 text-xs rounded-lg border"
                  style={{ borderColor: colors.$24, backgroundColor: colors.$1, color: colors.$3 }}
                />
                {search && (
                  <button type="button" onClick={() => setSearch('')} className="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400">
                    <X size={13} />
                  </button>
                )}
              </div>
            </Card>

            {/* Tabela de Contratos */}
            <Card className="rounded-lg border overflow-hidden shadow-sm" style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}>
              {isLoading ? (
                <div className="py-16 flex flex-col items-center gap-2">
                  <Spinner />
                  <span className="text-xs text-gray-500">Carregando contratos...</span>
                </div>
              ) : contracts.length === 0 ? (
                <div className="py-16 text-center space-y-2">
                  <FileText size={28} className="mx-auto text-gray-400" />
                  <div className="text-sm font-semibold">Nenhum contrato encontrado</div>
                  <p className="text-xs text-gray-500">
                    Crie um novo contrato a partir de um modelo ou envie um PDF para assinatura via Assinafy.
                  </p>
                </div>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-xs">
                    <thead>
                      <tr className="border-b uppercase text-[11px] font-semibold" style={{ borderColor: colors.$24, backgroundColor: colors.$2, color: colors.$4 }}>
                        <th className="py-3 px-4">Nº / Data</th>
                        <th className="py-3 px-4">Contrato / Cliente</th>
                        <th className="py-3 px-4">Categoria</th>
                        <th className="py-3 px-4">Signatários</th>
                        <th className="py-3 px-4">Status</th>
                        <th className="py-3 px-4 text-right">Valor</th>
                        <th className="py-3 px-4 text-right">Ações</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y" style={{ borderColor: colors.$24 }}>
                      {contracts.map((c) => {
                        const stMeta = CONTRACT_STATUS_META[c.status as ContractStatus] ?? CONTRACT_STATUS_META.draft;
                        return (
                          <tr key={c.id} className="hover:bg-gray-50 dark:hover:bg-gray-800/40">
                            <td className="py-3 px-4 whitespace-nowrap">
                              <div className="font-mono font-bold">{c.number}</div>
                              <div className="text-[11px] text-gray-500">
                                {c.created_at ? dayjs(c.created_at).format('DD/MM/YYYY') : ''}
                              </div>
                            </td>
                            <td className="py-3 px-4">
                              <button
                                type="button"
                                onClick={() => setDetailsContract(c)}
                                className="font-semibold text-sm text-left hover:text-indigo-500 transition"
                              >
                                {c.title}
                              </button>
                              <div className="text-[11px] text-gray-500">
                                {c.client?.name || 'Sem cliente vinculado'}
                              </div>
                            </td>
                            <td className="py-3 px-4 whitespace-nowrap text-[11px]">
                              {c.cashbook_category ? (
                                <span>
                                  <span className="font-semibold">{c.cashbook_category.name}</span>
                                  {c.cashbook_subcategory ? ` › ${c.cashbook_subcategory.name}` : ''}
                                </span>
                              ) : (
                                <span className="text-gray-400">—</span>
                              )}
                            </td>
                            <td className="py-3 px-4">
                              <div className="space-y-1">
                                {(c.signers ?? []).map((s, idx) => (
                                  <div key={idx} className="flex items-center gap-1.5 text-[11px]">
                                    <span className={classNames('w-2 h-2 rounded-full', s.status === 'signed' ? 'bg-emerald-500' : 'bg-amber-400')} />
                                    <span className="font-medium">{s.full_name}</span>
                                  </div>
                                ))}
                              </div>
                            </td>
                            <td className="py-3 px-4 whitespace-nowrap">
                              <span className={classNames('px-2.5 py-1 rounded-full text-[11px] font-semibold', stMeta.bg, stMeta.text)}>
                                {stMeta.label}
                              </span>
                            </td>
                            <td className="py-3 px-4 whitespace-nowrap text-right font-bold">
                              {c.value > 0 ? formatVal(c.value) : '—'}
                            </td>
                            <td className="py-3 px-4 whitespace-nowrap text-right">
                              <div className="inline-flex items-center gap-1">
                                {c.status === 'draft' && (
                                  <button
                                    type="button"
                                    onClick={() => handleSendToAssinafy(c)}
                                    disabled={busyId === `send-${c.id}`}
                                    className="px-2 py-1 rounded bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] font-semibold inline-flex items-center gap-1 disabled:opacity-50"
                                    title="Enviar PDF e signatários para Assinafy"
                                  >
                                    <Send size={11} />
                                    <span>Enviar</span>
                                  </button>
                                )}

                                <button
                                  type="button"
                                  onClick={() => setDetailsContract(c)}
                                  className="p-1.5 rounded border text-gray-500 hover:text-indigo-500"
                                  style={{ borderColor: colors.$24 }}
                                  title="Ver detalhes e faturamento"
                                >
                                  <Eye size={13} />
                                </button>

                                {c.signing_url && (
                                  <button
                                    type="button"
                                    onClick={() => handleSendWhatsApp(c)}
                                    disabled={busyId === `wa-${c.id}`}
                                    className="p-1.5 rounded border text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-950"
                                    style={{ borderColor: colors.$24 }}
                                    title="Enviar link de assinatura no WhatsApp"
                                  >
                                    <MessageSquare size={13} />
                                  </button>
                                )}

                                {c.assinafy_document_id && (
                                  <button
                                    type="button"
                                    onClick={() => handleSyncAssinafy(c)}
                                    disabled={busyId === `sync-${c.id}` || isFetching}
                                    className="p-1.5 rounded border hover:bg-gray-100 dark:hover:bg-gray-800"
                                    style={{ borderColor: colors.$24 }}
                                    title="Sincronizar status com Assinafy"
                                  >
                                    <RefreshCw size={13} className={busyId === `sync-${c.id}` ? 'animate-spin' : ''} />
                                  </button>
                                )}

                                <button
                                  type="button"
                                  onClick={() => handleDownloadPdf(c, c.signed_pdf_path ? 'signed' : 'original')}
                                  className="p-1.5 rounded border text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-950"
                                  style={{ borderColor: colors.$24 }}
                                  title={c.signed_pdf_path ? 'Baixar PDF Certificado/Assinado' : 'Baixar PDF Original'}
                                >
                                  <Download size={13} />
                                </button>

                                <button
                                  type="button"
                                  onClick={() => handleDuplicate(c)}
                                  disabled={busyId === `dup-${c.id}`}
                                  className="p-1.5 rounded border text-gray-500 hover:text-indigo-500"
                                  style={{ borderColor: colors.$24 }}
                                  title="Duplicar / Renovar Contrato"
                                >
                                  <FilePlus size={13} />
                                </button>

                                {c.status !== 'cancelled' && c.status !== 'signed' && (
                                  <button
                                    type="button"
                                    onClick={() => handleCancelContract(c)}
                                    disabled={busyId === `cancel-${c.id}`}
                                    className="p-1.5 rounded border text-amber-600 hover:bg-amber-50 dark:hover:bg-amber-950"
                                    style={{ borderColor: colors.$24 }}
                                    title="Cancelar contrato"
                                  >
                                    <Slash size={13} />
                                  </button>
                                )}

                                <button
                                  type="button"
                                  onClick={() => {
                                    setEditingContract(c);
                                    setShowEditor(true);
                                  }}
                                  className="p-1.5 rounded border text-gray-500 hover:text-indigo-500"
                                  style={{ borderColor: colors.$24 }}
                                  title="Editar"
                                >
                                  <Edit2 size={13} />
                                </button>

                                <button
                                  type="button"
                                  onClick={() => handleDeleteContract(c)}
                                  disabled={busyId === `del-${c.id}`}
                                  className="p-1.5 rounded border text-gray-500 hover:text-rose-500"
                                  style={{ borderColor: colors.$24 }}
                                  title="Excluir"
                                >
                                  <Trash2 size={13} />
                                </button>
                              </div>
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              )}
            </Card>
          </>
        ) : (
          /* ABA MODELOS DE CONTRATO COM TIPTAP */
          <Card className="p-4 rounded-lg border space-y-4" style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}>
            <div className="flex items-center justify-between">
              <h3 className="text-sm font-bold">Modelos Reutilizáveis de Contrato</h3>
              <button
                type="button"
                onClick={() => {
                  setEditingTpl(null);
                  setTplName('');
                  setTplCategory('');
                  setTplContent('<p></p>');
                  setShowTplForm(true);
                }}
                className="px-3 py-1.5 text-xs font-semibold rounded-lg bg-indigo-600 text-white flex items-center gap-1"
              >
                <Plus size={13} />
                <span>Novo Modelo</span>
              </button>
            </div>

            {showTplForm && (
              <form onSubmit={handleSaveTemplate} className="p-4 rounded-lg border space-y-3 text-xs" style={{ borderColor: colors.$24, backgroundColor: colors.$2 }}>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <input
                    type="text"
                    value={tplName}
                    onChange={(e) => setTplName(e.target.value)}
                    placeholder="Nome do Modelo *"
                    required
                    className="px-3 py-2 rounded border"
                    style={{ borderColor: colors.$24, backgroundColor: colors.$1, color: colors.$3 }}
                  />
                  <input
                    type="text"
                    value={tplCategory}
                    onChange={(e) => setTplCategory(e.target.value)}
                    placeholder="Categoria (ex: Serviços, NDA)"
                    className="px-3 py-2 rounded border"
                    style={{ borderColor: colors.$24, backgroundColor: colors.$1, color: colors.$3 }}
                  />
                </div>
                <ContractRichEditor value={tplContent} onChange={setTplContent} minHeight="180px" />
                <div className="flex justify-end gap-2">
                  <button type="button" onClick={() => setShowTplForm(false)} className="px-3 py-1.5 rounded border" style={{ borderColor: colors.$24 }}>
                    Cancelar
                  </button>
                  <button type="submit" disabled={busyId === 'save-tpl'} className="px-3.5 py-1.5 rounded bg-indigo-600 text-white font-semibold">
                    Salvar Modelo
                  </button>
                </div>
              </form>
            )}

            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
              {templates.map((tpl) => (
                <div key={tpl.id} className="p-3.5 rounded-lg border flex items-start justify-between gap-3" style={{ borderColor: colors.$24 }}>
                  <div>
                    <div className="text-xs font-bold">{tpl.name}</div>
                    {tpl.category && (
                      <span className="inline-block mt-1 px-2 py-0.5 text-[10px] rounded-full bg-indigo-500/10 text-indigo-500 font-semibold">
                        {tpl.category}
                      </span>
                    )}
                  </div>
                  <div className="flex items-center gap-1">
                    <button
                      type="button"
                      onClick={() => {
                        setEditingTpl(tpl);
                        setTplName(tpl.name);
                        setTplCategory(tpl.category || '');
                        setTplContent(tpl.content);
                        setShowTplForm(true);
                      }}
                      className="p-1.5 text-gray-400 hover:text-indigo-500"
                    >
                      <Edit2 size={13} />
                    </button>
                    <button
                      type="button"
                      onClick={() => handleDeleteTemplate(tpl.id)}
                      className="p-1.5 text-gray-400 hover:text-rose-500"
                    >
                      <Trash2 size={13} />
                    </button>
                  </div>
                </div>
              ))}
            </div>
          </Card>
        )}
      </div>

      <ContractEditorModal
        visible={showEditor}
        onClose={() => setShowEditor(false)}
        editingContract={editingContract}
        templates={templates}
        assinafySettings={assinafySettings}
        onSaved={refreshAll}
      />

      <ContractDetailsModal
        contract={detailsContract}
        onClose={() => setDetailsContract(null)}
        onSendAssinafy={handleSendToAssinafy}
        onSyncAssinafy={handleSyncAssinafy}
        onSendWhatsApp={handleSendWhatsApp}
        onDownloadPdf={handleDownloadPdf}
        onGenerateBilling={handleGenerateBilling}
        formatVal={formatVal}
      />

      <AssinafySettingsModal
        visible={showSettingsModal}
        onClose={() => setShowSettingsModal(false)}
        settings={assinafySettings}
        onSaved={refreshAll}
      />
    </Default>
  );
}
