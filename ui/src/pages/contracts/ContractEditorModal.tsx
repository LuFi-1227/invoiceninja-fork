/**
 * GestoreMio - Modal de Criação/Edição de Contratos (TipTap, Preview PDF, Faturamento Automático & Signatários)
 */

import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import {
  Briefcase,
  Eye,
  FileText,
  Plus,
  Save,
  Trash2,
  Upload,
  UserPlus,
  X,
} from 'react-feather';
import { useColorScheme } from '$app/common/colors';
import { endpoint } from '$app/common/helpers';
import { request } from '$app/common/helpers/request';
import { toast } from '$app/common/helpers/toast/toast';
import { CashbookCategory } from '$app/pages/cashbook/types';
import { ContractRichEditor } from './ContractRichEditor';
import {
  AssinafySettingsData,
  Contract,
  ContractSigner,
  ContractTemplate,
} from './types';

interface Props {
  visible: boolean;
  onClose: () => void;
  editingContract?: Contract | null;
  defaultClientId?: string | null;
  templates: ContractTemplate[];
  assinafySettings?: AssinafySettingsData;
  onSaved: () => void;
}

export function ContractEditorModal({
  visible,
  onClose,
  editingContract,
  defaultClientId,
  templates,
  assinafySettings,
  onSaved,
}: Props) {
  const colors = useColorScheme();

  const [title, setTitle] = useState('');
  const [clientId, setClientId] = useState<string>('');
  const [templateId, setTemplateId] = useState<string>('');
  const [sourceType, setSourceType] = useState<'editor' | 'upload'>('editor');
  const [content, setContent] = useState('');
  const [pdfFile, setPdfFile] = useState<File | null>(null);
  const [value, setValue] = useState<string>('0');
  const [startDate, setStartDate] = useState<string>('');
  const [endDate, setEndDate] = useState<string>('');
  const [autoRenew, setAutoRenew] = useState<boolean>(false);
  const [autoGenerateBilling, setAutoGenerateBilling] = useState<boolean>(false);
  const [billingType, setBillingType] = useState<'none' | 'invoice' | 'recurring_invoice'>('none');
  const [billingFrequencyId, setBillingFrequencyId] = useState<number>(5);
  const [categoryId, setCategoryId] = useState<string>('');
  const [subcategoryId, setSubcategoryId] = useState<string>('');
  const [notes, setNotes] = useState('');
  const [signers, setSigners] = useState<ContractSigner[]>([
    { full_name: '', email: '', phone: '', cpf_cnpj: '', role: 'contratante' },
  ]);
  const [isSaving, setIsSaving] = useState(false);
  const [isPreviewing, setIsPreviewing] = useState(false);

  const { data: clientsRes } = useQuery<{ data: any[] }>({
    queryKey: ['contracts-clients-list'],
    queryFn: () =>
      request('GET', endpoint('/api/v1/clients?per_page=200&status=active')).then(
        (res) => res.data
      ),
    enabled: visible,
    staleTime: 60000,
  });

  const { data: catsRes } = useQuery<{ data: CashbookCategory[] }>({
    queryKey: ['cashbook-categories'],
    queryFn: () =>
      request('GET', endpoint('/api/v1/cashbook/categories')).then(
        (res) => res.data
      ),
    enabled: visible,
    staleTime: 60000,
  });

  const clients = clientsRes?.data ?? [];
  const categories = catsRes?.data ?? [];
  const selectedCategory = categories.find((c) => String(c.id) === categoryId);

  useEffect(() => {
    if (!visible) return;
    if (editingContract) {
      setTitle(editingContract.title || '');
      setClientId(
        editingContract.client_hashed_id ||
          (editingContract.client_id ? String(editingContract.client_id) : '')
      );
      setTemplateId(
        editingContract.template_id ? String(editingContract.template_id) : ''
      );
      setSourceType(editingContract.source_type || 'editor');
      setContent(editingContract.content || '');
      setValue(String(editingContract.value ?? 0));
      setStartDate(editingContract.start_date || '');
      setEndDate(editingContract.end_date || '');
      setAutoRenew(Boolean(editingContract.auto_renew));
      setAutoGenerateBilling(Boolean(editingContract.auto_generate_billing));
      setBillingType(editingContract.billing_type || 'none');
      setBillingFrequencyId(editingContract.billing_frequency_id || 5);
      setCategoryId(
        editingContract.cashbook_category_id
          ? String(editingContract.cashbook_category_id)
          : ''
      );
      setSubcategoryId(
        editingContract.cashbook_subcategory_id
          ? String(editingContract.cashbook_subcategory_id)
          : ''
      );
      setNotes(editingContract.notes || '');
      setSigners(
        editingContract.signers?.length
          ? editingContract.signers
          : [
              {
                full_name: '',
                email: '',
                phone: '',
                cpf_cnpj: '',
                role: 'contratante',
              },
            ]
      );
    } else {
      setTitle('');
      setClientId(defaultClientId || '');
      setTemplateId('');
      setSourceType('editor');
      setContent(templates[0]?.content || '');
      setPdfFile(null);
      setValue('0');
      setStartDate('');
      setEndDate('');
      setAutoRenew(false);
      setAutoGenerateBilling(false);
      setBillingType('none');
      setBillingFrequencyId(5);
      setCategoryId('');
      setSubcategoryId('');
      setNotes('');
      setSigners([
        {
          full_name: '',
          email: '',
          phone: '',
          cpf_cnpj: '',
          role: 'contratante',
        },
      ]);
    }
  }, [visible, editingContract, defaultClientId, templates]);

  if (!visible) return null;

  const handleClientChange = (newClientId: string) => {
    setClientId(newClientId);
    const client = clients.find(
      (c) => String(c.id) === newClientId || c.hashed_id === newClientId
    );
    if (client && signers.length > 0 && !signers[0].full_name) {
      const contact = client.contacts?.[0];
      setSigners((prev) => [
        {
          ...prev[0],
          full_name: client.name || '',
          email: contact?.email || '',
          phone: contact?.phone || client.phone || '',
          cpf_cnpj: client.custom_value1 || '',
        },
        ...prev.slice(1),
      ]);
    }
  };

  const handleAddCompanySigner = () => {
    const comp = assinafySettings?.company_defaults;
    setSigners((prev) => [
      ...prev,
      {
        full_name: comp?.full_name || 'Minha Empresa',
        email: comp?.email || '',
        phone: comp?.phone || '',
        cpf_cnpj: comp?.cpf_cnpj || '',
        role: 'contratado',
      },
    ]);
  };

  const handleTemplateSelect = (tplId: string) => {
    setTemplateId(tplId);
    const tpl = templates.find((t) => String(t.id) === tplId);
    if (tpl) {
      setContent(tpl.content);
      if (!title.trim()) {
        setTitle(tpl.name);
      }
    }
  };

  const handlePreviewPdf = async () => {
    setIsPreviewing(true);
    try {
      const response = await request(
        'POST',
        endpoint('/api/v1/contracts/preview_pdf'),
        {
          title: title.trim() || 'Prévia do Contrato',
          client_id: clientId || null,
          content,
          value: Number(value) || 0,
          start_date: startDate || null,
          end_date: endDate || null,
        },
        { responseType: 'blob' }
      );
      const blob = new Blob([response.data], { type: 'application/pdf' });
      const url = window.URL.createObjectURL(blob);
      window.open(url, '_blank');
    } catch {
      toast.error('Não foi possível gerar a pré-visualização do PDF.');
    } finally {
      setIsPreviewing(false);
    }
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!title.trim()) {
      toast.error('Informe o título do contrato.');
      return;
    }

    const validSigners = signers.filter(
      (s) => s.full_name.trim() && s.email.trim()
    );

    setIsSaving(true);
    try {
      if (editingContract) {
        await request(
          'PUT',
          endpoint(`/api/v1/contracts/${editingContract.id}`),
          {
            title: title.trim(),
            client_id: clientId || null,
            cashbook_category_id: categoryId ? Number(categoryId) : null,
            cashbook_subcategory_id: subcategoryId ? Number(subcategoryId) : null,
            content: sourceType === 'editor' ? content : undefined,
            value: Number(value) || 0,
            start_date: startDate || null,
            end_date: endDate || null,
            auto_renew: autoRenew,
            auto_generate_billing: autoGenerateBilling,
            billing_type: billingType,
            billing_frequency_id:
              billingType === 'recurring_invoice' ? billingFrequencyId : null,
            notes: notes || null,
            signers: validSigners,
          }
        );
        toast.success('Contrato atualizado!');
      } else if (sourceType === 'upload' && pdfFile) {
        const fd = new FormData();
        fd.append('title', title.trim());
        if (clientId) fd.append('client_id', clientId);
        if (categoryId) fd.append('cashbook_category_id', categoryId);
        if (subcategoryId) fd.append('cashbook_subcategory_id', subcategoryId);
        fd.append('value', String(Number(value) || 0));
        if (startDate) fd.append('start_date', startDate);
        if (endDate) fd.append('end_date', endDate);
        fd.append('auto_renew', autoRenew ? '1' : '0');
        fd.append('auto_generate_billing', autoGenerateBilling ? '1' : '0');
        fd.append('billing_type', billingType);
        if (billingType === 'recurring_invoice') {
          fd.append('billing_frequency_id', String(billingFrequencyId));
        }
        if (notes) fd.append('notes', notes);
        fd.append('pdf_file', pdfFile);
        fd.append('signers_json', JSON.stringify(validSigners));

        await request('POST', endpoint('/api/v1/contracts'), fd);
        toast.success('Contrato PDF criado!');
      } else {
        await request('POST', endpoint('/api/v1/contracts'), {
          title: title.trim(),
          client_id: clientId || null,
          template_id: templateId ? Number(templateId) : null,
          cashbook_category_id: categoryId ? Number(categoryId) : null,
          cashbook_subcategory_id: subcategoryId ? Number(subcategoryId) : null,
          content,
          value: Number(value) || 0,
          start_date: startDate || null,
          end_date: endDate || null,
          auto_renew: autoRenew,
          auto_generate_billing: autoGenerateBilling,
          billing_type: billingType,
          billing_frequency_id:
            billingType === 'recurring_invoice' ? billingFrequencyId : null,
          notes: notes || null,
          signers: validSigners,
        });
        toast.success('Contrato criado com sucesso!');
      }

      onSaved();
      onClose();
    } catch (error: any) {
      toast.error(
        error?.response?.data?.message || 'Erro ao salvar contrato.'
      );
    } finally {
      setIsSaving(false);
    }
  };

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/55 backdrop-blur-[2px]"
      onClick={onClose}
    >
      <div
        className="w-full max-w-4xl max-h-[92vh] flex flex-col rounded-xl shadow-2xl border overflow-hidden"
        style={{
          backgroundColor: colors.$1,
          borderColor: colors.$24,
          color: colors.$3,
        }}
        onClick={(e) => e.stopPropagation()}
      >
        <div
          className="px-5 py-4 border-b flex items-center justify-between"
          style={{ borderColor: colors.$24, backgroundColor: colors.$2 }}
        >
          <div className="flex items-center gap-2.5">
            <div className="w-9 h-9 rounded-lg bg-indigo-500/15 text-indigo-600 flex items-center justify-center">
              <FileText size={18} />
            </div>
            <div>
              <h2 className="text-sm font-bold">
                {editingContract
                  ? `Editar ${editingContract.number}`
                  : 'Novo Contrato'}
              </h2>
              <p className="text-[11px] text-gray-500">
                Editor visual, categorias do Livro Caixa, faturamento automático e signatários Assinafy.
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="p-1.5 text-gray-400 hover:text-gray-600"
          >
            <X size={18} />
          </button>
        </div>

        <form
          onSubmit={handleSubmit}
          className="flex-1 overflow-y-auto p-5 space-y-4 text-xs"
        >
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block font-semibold mb-1">
                Título do Contrato *
              </label>
              <input
                type="text"
                value={title}
                onChange={(e) => setTitle(e.target.value)}
                required
                placeholder="Ex: Contrato de Prestação de Serviços - Cliente X"
                className="w-full px-3 py-2 rounded-lg border"
                style={{
                  borderColor: colors.$24,
                  backgroundColor: colors.$1,
                  color: colors.$3,
                }}
              />
            </div>

            <div>
              <label className="block font-semibold mb-1">Cliente</label>
              <select
                value={clientId}
                onChange={(e) => handleClientChange(e.target.value)}
                className="w-full px-3 py-2 rounded-lg border"
                style={{
                  borderColor: colors.$24,
                  backgroundColor: colors.$1,
                  color: colors.$3,
                }}
              >
                <option value="">Selecione um cliente (opcional)</option>
                {clients.map((c) => (
                  <option key={c.id} value={String(c.id)}>
                    {c.name}
                  </option>
                ))}
              </select>
            </div>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-4 gap-3">
            <div>
              <label className="block font-semibold mb-1">Valor (R$)</label>
              <input
                type="number"
                step="0.01"
                value={value}
                onChange={(e) => setValue(e.target.value)}
                className="w-full px-3 py-2 rounded-lg border"
                style={{
                  borderColor: colors.$24,
                  backgroundColor: colors.$1,
                  color: colors.$3,
                }}
              />
            </div>
            <div>
              <label className="block font-semibold mb-1">Início Vigência</label>
              <input
                type="date"
                value={startDate}
                onChange={(e) => setStartDate(e.target.value)}
                className="w-full px-3 py-2 rounded-lg border"
                style={{
                  borderColor: colors.$24,
                  backgroundColor: colors.$1,
                  color: colors.$3,
                }}
              />
            </div>
            <div>
              <label className="block font-semibold mb-1">Fim Vigência</label>
              <input
                type="date"
                value={endDate}
                onChange={(e) => setEndDate(e.target.value)}
                className="w-full px-3 py-2 rounded-lg border"
                style={{
                  borderColor: colors.$24,
                  backgroundColor: colors.$1,
                  color: colors.$3,
                }}
              />
            </div>
            <div className="flex items-end pb-2">
              <label className="inline-flex items-center gap-2 cursor-pointer font-medium">
                <input
                  type="checkbox"
                  checked={autoRenew}
                  onChange={(e) => setAutoRenew(e.target.checked)}
                  className="rounded text-indigo-600"
                />
                <span>Renovação Automática</span>
              </label>
            </div>
          </div>

          {/* Categoria & Faturamento Automático */}
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block font-semibold mb-1">
                Categoria (Livro Caixa)
              </label>
              <select
                value={categoryId}
                onChange={(e) => {
                  setCategoryId(e.target.value);
                  setSubcategoryId('');
                }}
                className="w-full px-3 py-2 rounded-lg border"
                style={{
                  borderColor: colors.$24,
                  backgroundColor: colors.$1,
                  color: colors.$3,
                }}
              >
                <option value="">Sem categoria</option>
                {categories.map((cat) => (
                  <option key={cat.id} value={String(cat.id)}>
                    {cat.name}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="block font-semibold mb-1">Subcategoria</label>
              <select
                value={subcategoryId}
                onChange={(e) => setSubcategoryId(e.target.value)}
                disabled={!categoryId}
                className="w-full px-3 py-2 rounded-lg border disabled:opacity-50"
                style={{
                  borderColor: colors.$24,
                  backgroundColor: colors.$1,
                  color: colors.$3,
                }}
              >
                <option value="">Sem subcategoria</option>
                {(selectedCategory?.subcategories ?? []).map((sub) => (
                  <option key={sub.id} value={String(sub.id)}>
                    {sub.name}
                  </option>
                ))}
              </select>
            </div>
          </div>

          <div
            className="p-3 rounded-lg border grid grid-cols-1 sm:grid-cols-3 gap-3 items-center"
            style={{ borderColor: colors.$24, backgroundColor: colors.$2 }}
          >
            <div>
              <label className="block font-semibold mb-1">
                Cobrança Vinculada
              </label>
              <select
                value={billingType}
                onChange={(e) => setBillingType(e.target.value as any)}
                className="w-full px-2.5 py-1.5 rounded border text-xs"
                style={{
                  borderColor: colors.$24,
                  backgroundColor: colors.$1,
                  color: colors.$3,
                }}
              >
                <option value="none">Não gerar automaticamente</option>
                <option value="invoice">Gerar Fatura Avulsa</option>
                <option value="recurring_invoice">
                  Gerar Fatura Recorrente
                </option>
              </select>
            </div>

            {billingType === 'recurring_invoice' && (
              <div>
                <label className="block font-semibold mb-1">Frequência</label>
                <select
                  value={billingFrequencyId}
                  onChange={(e) =>
                    setBillingFrequencyId(Number(e.target.value))
                  }
                  className="w-full px-2.5 py-1.5 rounded border text-xs"
                  style={{
                    borderColor: colors.$24,
                    backgroundColor: colors.$1,
                    color: colors.$3,
                  }}
                >
                  <option value={5}>Mensal</option>
                  <option value={3}>Quinzenal</option>
                  <option value={7}>Trimestral</option>
                  <option value={9}>Semestral</option>
                  <option value={10}>Anual</option>
                </select>
              </div>
            )}

            {billingType !== 'none' && (
              <label className="inline-flex items-center gap-2 cursor-pointer font-medium pt-4">
                <input
                  type="checkbox"
                  checked={autoGenerateBilling}
                  onChange={(e) => setAutoGenerateBilling(e.target.checked)}
                  className="rounded text-indigo-600"
                />
                <span>Gerar automaticamente ao assinar</span>
              </label>
            )}
          </div>

          {/* Origem do Documento */}
          {!editingContract && (
            <div
              className="flex items-center gap-2 border-b pb-3"
              style={{ borderColor: colors.$24 }}
            >
              <button
                type="button"
                onClick={() => setSourceType('editor')}
                className={`px-3 py-1.5 rounded-lg font-semibold ${
                  sourceType === 'editor'
                    ? 'bg-indigo-600 text-white'
                    : 'border text-gray-500'
                }`}
                style={
                  sourceType !== 'editor'
                    ? { borderColor: colors.$24 }
                    : undefined
                }
              >
                Editor Visual / Modelo
              </button>
              <button
                type="button"
                onClick={() => setSourceType('upload')}
                className={`px-3 py-1.5 rounded-lg font-semibold flex items-center gap-1.5 ${
                  sourceType === 'upload'
                    ? 'bg-indigo-600 text-white'
                    : 'border text-gray-500'
                }`}
                style={
                  sourceType !== 'upload'
                    ? { borderColor: colors.$24 }
                    : undefined
                }
              >
                <Upload size={13} />
                <span>Enviar PDF Pronto</span>
              </button>
            </div>
          )}

          {sourceType === 'upload' && !editingContract ? (
            <label
              className="p-5 rounded-xl border border-dashed flex flex-col items-center justify-center gap-2 cursor-pointer hover:border-indigo-500"
              style={{ borderColor: colors.$24 }}
            >
              <Upload size={22} className="text-indigo-500" />
              <span className="font-semibold">
                {pdfFile
                  ? `PDF selecionado: ${pdfFile.name}`
                  : 'Clique para selecionar o arquivo PDF do contrato'}
              </span>
              <input
                type="file"
                accept="application/pdf,.pdf"
                onChange={(e) => setPdfFile(e.target.files?.[0] ?? null)}
                className="hidden"
              />
            </label>
          ) : (
            <div className="space-y-2">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <label className="font-semibold">Modelo Base</label>
                <div className="flex items-center gap-2">
                  <select
                    value={templateId}
                    onChange={(e) => handleTemplateSelect(e.target.value)}
                    className="px-2.5 py-1 rounded-lg border text-xs"
                    style={{
                      borderColor: colors.$24,
                      backgroundColor: colors.$1,
                      color: colors.$3,
                    }}
                  >
                    <option value="">Escolher modelo...</option>
                    {templates.map((tpl) => (
                      <option key={tpl.id} value={String(tpl.id)}>
                        {tpl.name}
                      </option>
                    ))}
                  </select>
                  <button
                    type="button"
                    onClick={handlePreviewPdf}
                    disabled={isPreviewing}
                    className="px-2.5 py-1 rounded-lg border text-xs font-semibold flex items-center gap-1 hover:border-indigo-500"
                    style={{ borderColor: colors.$24 }}
                  >
                    <Eye size={12} />
                    <span>
                      {isPreviewing ? 'Gerando...' : 'Pré-visualizar PDF'}
                    </span>
                  </button>
                </div>
              </div>

              <ContractRichEditor value={content} onChange={setContent} />
            </div>
          )}

          {/* Signatários */}
          <div
            className="space-y-2 pt-2 border-t"
            style={{ borderColor: colors.$24 }}
          >
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span className="font-bold flex items-center gap-1.5">
                <UserPlus size={14} className="text-indigo-500" />
                <span>Signatários (Assinatura Eletrônica Assinafy)</span>
              </span>
              <div className="flex items-center gap-2">
                <button
                  type="button"
                  onClick={handleAddCompanySigner}
                  className="px-2.5 py-1 rounded-lg border text-xs font-semibold flex items-center gap-1 hover:border-indigo-500"
                  style={{ borderColor: colors.$24 }}
                >
                  <Briefcase size={12} />
                  <span>+ Minha Empresa</span>
                </button>
                <button
                  type="button"
                  onClick={() =>
                    setSigners((prev) => [
                      ...prev,
                      {
                        full_name: '',
                        email: '',
                        phone: '',
                        cpf_cnpj: '',
                        role: 'contratante',
                      },
                    ])
                  }
                  className="px-2.5 py-1 rounded-lg bg-indigo-500/10 text-indigo-600 font-semibold flex items-center gap-1"
                >
                  <Plus size={12} />
                  <span>Adicionar Signatário</span>
                </button>
              </div>
            </div>

            {signers.map((s, idx) => (
              <div
                key={idx}
                className="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center p-2.5 rounded-lg border"
                style={{ borderColor: colors.$24, backgroundColor: colors.$2 }}
              >
                <input
                  type="text"
                  placeholder="Nome completo *"
                  value={s.full_name}
                  onChange={(e) =>
                    setSigners((prev) =>
                      prev.map((item, i) =>
                        i === idx ? { ...item, full_name: e.target.value } : item
                      )
                    )
                  }
                  className="sm:col-span-3 px-2.5 py-1.5 rounded border text-xs"
                  style={{
                    borderColor: colors.$24,
                    backgroundColor: colors.$1,
                    color: colors.$3,
                  }}
                />
                <input
                  type="email"
                  placeholder="E-mail *"
                  value={s.email}
                  onChange={(e) =>
                    setSigners((prev) =>
                      prev.map((item, i) =>
                        i === idx ? { ...item, email: e.target.value } : item
                      )
                    )
                  }
                  className="sm:col-span-3 px-2.5 py-1.5 rounded border text-xs"
                  style={{
                    borderColor: colors.$24,
                    backgroundColor: colors.$1,
                    color: colors.$3,
                  }}
                />
                <input
                  type="text"
                  placeholder="WhatsApp (opcional)"
                  value={s.phone || ''}
                  onChange={(e) =>
                    setSigners((prev) =>
                      prev.map((item, i) =>
                        i === idx ? { ...item, phone: e.target.value } : item
                      )
                    )
                  }
                  className="sm:col-span-2 px-2.5 py-1.5 rounded border text-xs"
                  style={{
                    borderColor: colors.$24,
                    backgroundColor: colors.$1,
                    color: colors.$3,
                  }}
                />
                <input
                  type="text"
                  placeholder="CPF/CNPJ"
                  value={s.cpf_cnpj || ''}
                  onChange={(e) =>
                    setSigners((prev) =>
                      prev.map((item, i) =>
                        i === idx ? { ...item, cpf_cnpj: e.target.value } : item
                      )
                    )
                  }
                  className="sm:col-span-2 px-2.5 py-1.5 rounded border text-xs"
                  style={{
                    borderColor: colors.$24,
                    backgroundColor: colors.$1,
                    color: colors.$3,
                  }}
                />
                <select
                  value={s.role}
                  onChange={(e) =>
                    setSigners((prev) =>
                      prev.map((item, i) =>
                        i === idx ? { ...item, role: e.target.value } : item
                      )
                    )
                  }
                  className="sm:col-span-1 px-1.5 py-1.5 rounded border text-[11px]"
                  style={{
                    borderColor: colors.$24,
                    backgroundColor: colors.$1,
                    color: colors.$3,
                  }}
                >
                  <option value="contratante">Contratante</option>
                  <option value="contratado">Contratado</option>
                  <option value="testemunha">Testemunha</option>
                </select>
                <button
                  type="button"
                  onClick={() =>
                    setSigners((prev) =>
                      prev.length > 1 ? prev.filter((_, i) => i !== idx) : prev
                    )
                  }
                  className="sm:col-span-1 p-1.5 text-rose-500 hover:bg-rose-500/10 rounded flex justify-center"
                >
                  <Trash2 size={14} />
                </button>
              </div>
            ))}
          </div>

          <div
            className="flex justify-end gap-2 pt-3 border-t"
            style={{ borderColor: colors.$24 }}
          >
            <button
              type="button"
              onClick={onClose}
              className="px-3.5 py-2 rounded-lg border font-medium"
              style={{ borderColor: colors.$24 }}
            >
              Cancelar
            </button>
            <button
              type="submit"
              disabled={isSaving}
              className="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-semibold flex items-center gap-1.5 disabled:opacity-50"
            >
              <Save size={14} />
              <span>{isSaving ? 'Salvando...' : 'Salvar Contrato'}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
