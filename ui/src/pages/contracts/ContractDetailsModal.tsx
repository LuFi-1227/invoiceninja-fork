/**
 * GestoreMio - Modal de Detalhes, Signatários & Ações do Contrato
 */

import classNames from 'classnames';
import dayjs from 'dayjs';
import {
  CheckCircle,
  Clock,
  Copy,
  Download,
  ExternalLink,
  FileText,
  MessageSquare,
  RefreshCw,
  Send,
  X,
} from 'react-feather';
import { Link } from 'react-router-dom';
import { useColorScheme } from '$app/common/colors';
import { toast } from '$app/common/helpers/toast/toast';
import { CONTRACT_STATUS_META, Contract, ContractStatus } from './types';

interface Props {
  contract: Contract | null;
  onClose: () => void;
  onSendAssinafy: (c: Contract) => void;
  onSyncAssinafy: (c: Contract) => void;
  onSendWhatsApp: (c: Contract) => void;
  onDownloadPdf: (c: Contract, type: 'signed' | 'original') => void;
  onGenerateBilling: (c: Contract, type: 'invoice' | 'recurring_invoice') => void;
  formatVal: (val: number) => string;
}

export function ContractDetailsModal({
  contract,
  onClose,
  onSendAssinafy,
  onSyncAssinafy,
  onSendWhatsApp,
  onDownloadPdf,
  onGenerateBilling,
  formatVal,
}: Props) {
  const colors = useColorScheme();

  if (!contract) return null;

  const stMeta =
    CONTRACT_STATUS_META[contract.status as ContractStatus] ??
    CONTRACT_STATUS_META.draft;

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/55 backdrop-blur-[2px]"
      onClick={onClose}
    >
      <div
        className="w-full max-w-2xl max-h-[90vh] flex flex-col rounded-xl shadow-2xl border overflow-hidden"
        style={{
          backgroundColor: colors.$1,
          borderColor: colors.$24,
          color: colors.$3,
        }}
        onClick={(e) => e.stopPropagation()}
      >
        {/* Header */}
        <div
          className="px-5 py-4 border-b flex items-center justify-between"
          style={{ borderColor: colors.$24, backgroundColor: colors.$2 }}
        >
          <div className="flex items-center gap-2.5 min-w-0">
            <div className="w-9 h-9 rounded-lg bg-indigo-500/15 text-indigo-600 flex items-center justify-center shrink-0">
              <FileText size={18} />
            </div>
            <div className="min-w-0">
              <div className="flex items-center gap-2 flex-wrap">
                <span className="font-mono text-xs font-bold text-indigo-500">
                  {contract.number}
                </span>
                <span
                  className={classNames(
                    'px-2 py-0.5 rounded-full text-[10px] font-semibold',
                    stMeta.bg,
                    stMeta.text
                  )}
                >
                  {stMeta.label}
                </span>
              </div>
              <h2 className="text-sm font-bold truncate">{contract.title}</h2>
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

        {/* Body */}
        <div className="flex-1 overflow-y-auto p-5 space-y-4 text-xs">
          <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div className="p-2.5 rounded-lg border" style={{ borderColor: colors.$24 }}>
              <div className="text-[10px] text-gray-500 uppercase">Cliente</div>
              <div className="font-semibold mt-0.5 truncate">
                {contract.client?.name || '—'}
              </div>
            </div>
            <div className="p-2.5 rounded-lg border" style={{ borderColor: colors.$24 }}>
              <div className="text-[10px] text-gray-500 uppercase">Valor</div>
              <div className="font-bold mt-0.5">
                {contract.value > 0 ? formatVal(contract.value) : '—'}
              </div>
            </div>
            <div className="p-2.5 rounded-lg border" style={{ borderColor: colors.$24 }}>
              <div className="text-[10px] text-gray-500 uppercase">Vigência</div>
              <div className="font-medium mt-0.5">
                {contract.start_date
                  ? dayjs(contract.start_date).format('DD/MM/YYYY')
                  : '—'}{' '}
                até{' '}
                {contract.end_date
                  ? dayjs(contract.end_date).format('DD/MM/YYYY')
                  : 'Indet.'}
              </div>
            </div>
            <div className="p-2.5 rounded-lg border" style={{ borderColor: colors.$24 }}>
              <div className="text-[10px] text-gray-500 uppercase">Categoria</div>
              <div className="font-medium mt-0.5 truncate">
                {contract.cashbook_category?.name || '—'}
                {contract.cashbook_subcategory?.name
                  ? ` › ${contract.cashbook_subcategory.name}`
                  : ''}
              </div>
            </div>
          </div>

          {/* Linha do Tempo */}
          <div className="p-3 rounded-lg border space-y-2" style={{ borderColor: colors.$24, backgroundColor: colors.$2 }}>
            <div className="font-bold text-[11px] uppercase text-gray-500">
              Linha do Tempo & Assinafy
            </div>
            <div className="flex flex-wrap gap-4 text-[11px]">
              <span>
                <strong>Criado em:</strong>{' '}
                {contract.created_at
                  ? dayjs(contract.created_at).format('DD/MM/YYYY HH:mm')
                  : '—'}
              </span>
              <span>
                <strong>Enviado em:</strong>{' '}
                {contract.sent_at
                  ? dayjs(contract.sent_at).format('DD/MM/YYYY HH:mm')
                  : 'Ainda não enviado'}
              </span>
              <span>
                <strong>Assinado em:</strong>{' '}
                {contract.signed_at
                  ? dayjs(contract.signed_at).format('DD/MM/YYYY HH:mm')
                  : 'Pendente'}
              </span>
            </div>
            {contract.assinafy_document_id && (
              <div className="text-[11px] font-mono text-gray-500">
                Assinafy ID: {contract.assinafy_document_id} ({contract.assinafy_status || '—'})
              </div>
            )}
          </div>

          {/* Signatários */}
          <div className="space-y-2">
            <div className="font-bold text-[11px] uppercase text-gray-500">
              Signatários ({contract.signers?.length || 0})
            </div>
            {(contract.signers ?? []).map((s, idx) => (
              <div
                key={idx}
                className="p-3 rounded-lg border flex flex-wrap items-center justify-between gap-2"
                style={{ borderColor: colors.$24 }}
              >
                <div className="flex items-center gap-2.5">
                  {s.status === 'signed' ? (
                    <CheckCircle size={16} className="text-emerald-500 shrink-0" />
                  ) : (
                    <Clock size={16} className="text-amber-500 shrink-0" />
                  )}
                  <div>
                    <div className="font-semibold">
                      {s.full_name}{' '}
                      <span className="text-[10px] px-1.5 py-0.5 rounded bg-gray-100 dark:bg-gray-800 text-gray-500 uppercase ml-1">
                        {s.role}
                      </span>
                    </div>
                    <div className="text-[11px] text-gray-500">
                      {s.email}
                      {s.phone ? ` • ${s.phone}` : ''}
                      {s.cpf_cnpj ? ` • ${s.cpf_cnpj}` : ''}
                    </div>
                  </div>
                </div>

                {(s.signing_url || contract.signing_url) && (
                  <button
                    type="button"
                    onClick={() => {
                      navigator.clipboard.writeText(
                        (s.signing_url || contract.signing_url)!
                      );
                      toast.success(`Link de ${s.full_name} copiado!`);
                    }}
                    className="px-2.5 py-1 rounded border text-[11px] font-semibold flex items-center gap-1 text-indigo-600"
                    style={{ borderColor: colors.$24 }}
                  >
                    <Copy size={11} />
                    <span>Copiar Link</span>
                  </button>
                )}
              </div>
            ))}
          </div>

          {/* Vínculo Financeiro */}
          <div className="p-3 rounded-lg border space-y-2" style={{ borderColor: colors.$24 }}>
            <div className="font-bold text-[11px] uppercase text-gray-500">
              Faturamento Vinculado
            </div>
            <div className="flex flex-wrap items-center gap-2">
              {contract.invoice_hashed_id ? (
                <Link
                  to={`/invoices/${contract.invoice_hashed_id}/edit`}
                  className="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-emerald-500/10 text-emerald-600 font-semibold"
                >
                  <ExternalLink size={12} />
                  <span>Ver Fatura #{contract.invoice?.number || ''}</span>
                </Link>
              ) : (
                <button
                  type="button"
                  onClick={() => onGenerateBilling(contract, 'invoice')}
                  className="px-2.5 py-1 rounded border text-xs font-semibold hover:border-indigo-500"
                  style={{ borderColor: colors.$24 }}
                >
                  + Gerar Fatura Avulsa
                </button>
              )}

              {contract.recurring_invoice_hashed_id ? (
                <Link
                  to={`/recurring_invoices/${contract.recurring_invoice_hashed_id}/edit`}
                  className="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-indigo-500/10 text-indigo-600 font-semibold"
                >
                  <ExternalLink size={12} />
                  <span>
                    Ver Fatura Recorrente #{contract.recurring_invoice?.number || ''}
                  </span>
                </Link>
              ) : (
                <button
                  type="button"
                  onClick={() => onGenerateBilling(contract, 'recurring_invoice')}
                  className="px-2.5 py-1 rounded border text-xs font-semibold hover:border-indigo-500"
                  style={{ borderColor: colors.$24 }}
                >
                  + Gerar Fatura Recorrente
                </button>
              )}
            </div>
          </div>
        </div>

        {/* Footer Actions */}
        <div
          className="px-5 py-3 border-t flex flex-wrap items-center justify-between gap-2"
          style={{ borderColor: colors.$24, backgroundColor: colors.$2 }}
        >
          <div className="flex flex-wrap items-center gap-2">
            {contract.status === 'draft' && (
              <button
                type="button"
                onClick={() => onSendAssinafy(contract)}
                className="px-3 py-1.5 rounded bg-indigo-600 text-white text-xs font-semibold flex items-center gap-1"
              >
                <Send size={12} />
                <span>Enviar para Assinafy</span>
              </button>
            )}
            {contract.assinafy_document_id && (
              <button
                type="button"
                onClick={() => onSyncAssinafy(contract)}
                className="px-3 py-1.5 rounded border text-xs font-semibold flex items-center gap-1"
                style={{ borderColor: colors.$24 }}
              >
                <RefreshCw size={12} />
                <span>Sincronizar Status</span>
              </button>
            )}
            {contract.signing_url && (
              <button
                type="button"
                onClick={() => onSendWhatsApp(contract)}
                className="px-3 py-1.5 rounded bg-emerald-600 text-white text-xs font-semibold flex items-center gap-1"
              >
                <MessageSquare size={12} />
                <span>Enviar WhatsApp</span>
              </button>
            )}
          </div>

          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={() =>
                onDownloadPdf(
                  contract,
                  contract.signed_pdf_path ? 'signed' : 'original'
                )
              }
              className="px-3 py-1.5 rounded border text-xs font-semibold flex items-center gap-1 text-emerald-600"
              style={{ borderColor: colors.$24 }}
            >
              <Download size={12} />
              <span>
                {contract.signed_pdf_path ? 'PDF Certificado' : 'PDF Original'}
              </span>
            </button>
          </div>
        </div>
      </div>
    </div>
  );
}
