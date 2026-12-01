/**
 * GestoreMio - Aba de Contratos dentro da Ficha do Cliente
 */

import { useQuery, useQueryClient } from '@tanstack/react-query';
import classNames from 'classnames';
import dayjs from 'dayjs';
import { useState } from 'react';
import { Download, Plus, RefreshCw, Send } from 'react-feather';
import { useParams } from 'react-router-dom';
import { useColorScheme } from '$app/common/colors';
import { endpoint } from '$app/common/helpers';
import { request } from '$app/common/helpers/request';
import { toast } from '$app/common/helpers/toast/toast';
import { Card } from '$app/components/cards';
import { Spinner } from '$app/components/Spinner';
import { ContractEditorModal } from '$app/pages/contracts/ContractEditorModal';
import {
  AssinafySettingsData,
  CONTRACT_STATUS_META,
  Contract,
  ContractStatus,
  ContractTemplate,
} from '$app/pages/contracts/types';

export default function ClientContracts() {
  const { id } = useParams();
  const colors = useColorScheme();
  const queryClient = useQueryClient();
  const [showEditor, setShowEditor] = useState(false);

  const { data: contractsRes, isLoading } = useQuery<{ data: Contract[] }>({
    queryKey: ['client-contracts', id],
    queryFn: () =>
      request('GET', endpoint(`/api/v1/contracts?client_id=${id}`)).then(
        (res) => res.data
      ),
    enabled: Boolean(id),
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

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['client-contracts', id] });
    queryClient.invalidateQueries({ queryKey: ['contracts'] });
  };

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <h3 className="text-sm font-bold">Contratos do Cliente</h3>
        <button
          type="button"
          onClick={() => setShowEditor(true)}
          className="px-3 py-1.5 text-xs font-semibold rounded-lg bg-indigo-600 text-white flex items-center gap-1"
        >
          <Plus size={13} />
          <span>Novo Contrato</span>
        </button>
      </div>

      <Card
        className="rounded-lg border overflow-hidden"
        style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}
      >
        {isLoading ? (
          <div className="py-12 flex justify-center">
            <Spinner />
          </div>
        ) : contracts.length === 0 ? (
          <div className="py-10 text-center text-xs text-gray-500">
            Nenhum contrato registrado para este cliente.
          </div>
        ) : (
          <table className="w-full text-left text-xs">
            <thead>
              <tr
                className="border-b uppercase text-[11px] font-semibold"
                style={{ borderColor: colors.$24, backgroundColor: colors.$2 }}
              >
                <th className="py-2.5 px-4">Nº</th>
                <th className="py-2.5 px-4">Título</th>
                <th className="py-2.5 px-4">Data</th>
                <th className="py-2.5 px-4">Status</th>
                <th className="py-2.5 px-4 text-right">Ações</th>
              </tr>
            </thead>
            <tbody className="divide-y" style={{ borderColor: colors.$24 }}>
              {contracts.map((c) => {
                const stMeta =
                  CONTRACT_STATUS_META[c.status as ContractStatus] ??
                  CONTRACT_STATUS_META.draft;
                return (
                  <tr key={c.id}>
                    <td className="py-2.5 px-4 font-mono font-bold">{c.number}</td>
                    <td className="py-2.5 px-4 font-semibold">{c.title}</td>
                    <td className="py-2.5 px-4 text-gray-500">
                      {c.created_at ? dayjs(c.created_at).format('DD/MM/YYYY') : '—'}
                    </td>
                    <td className="py-2.5 px-4">
                      <span
                        className={classNames(
                          'px-2 py-0.5 rounded-full text-[10px] font-semibold',
                          stMeta.bg,
                          stMeta.text
                        )}
                      >
                        {stMeta.label}
                      </span>
                    </td>
                    <td className="py-2.5 px-4 text-right space-x-1.5">
                      {c.status === 'draft' && (
                        <button
                          type="button"
                          onClick={async () => {
                            try {
                              await request(
                                'POST',
                                endpoint(`/api/v1/contracts/${c.id}/send_to_assinafy`)
                              );
                              toast.success('Enviado para Assinafy!');
                              refresh();
                            } catch (e: any) {
                              toast.error(e?.response?.data?.message || 'Erro ao enviar.');
                            }
                          }}
                          className="px-2 py-1 rounded bg-indigo-600 text-white text-[11px] inline-flex items-center gap-1"
                        >
                          <Send size={10} />
                          <span>Enviar</span>
                        </button>
                      )}
                      {c.assinafy_document_id && (
                        <button
                          type="button"
                          onClick={async () => {
                            try {
                              await request(
                                'POST',
                                endpoint(`/api/v1/contracts/${c.id}/sync_assinafy`)
                              );
                              toast.success('Sincronizado!');
                              refresh();
                            } catch {}
                          }}
                          className="p-1 rounded border"
                          style={{ borderColor: colors.$24 }}
                          title="Sincronizar"
                        >
                          <RefreshCw size={12} />
                        </button>
                      )}
                      <button
                        type="button"
                        onClick={() => {
                          const type = c.signed_pdf_path ? 'signed' : 'original';
                          request(
                            'GET',
                            endpoint(`/api/v1/contracts/${c.id}/download?type=${type}`),
                            {},
                            { responseType: 'blob' }
                          ).then((res) => {
                            const url = window.URL.createObjectURL(
                              new Blob([res.data], { type: 'application/pdf' })
                            );
                            const a = document.createElement('a');
                            a.href = url;
                            a.download = `${c.number}.pdf`;
                            a.click();
                          });
                        }}
                        className="p-1 rounded border text-emerald-600"
                        style={{ borderColor: colors.$24 }}
                        title="Baixar PDF"
                      >
                        <Download size={12} />
                      </button>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        )}
      </Card>

      <ContractEditorModal
        visible={showEditor}
        onClose={() => setShowEditor(false)}
        defaultClientId={id || null}
        templates={templatesRes?.data ?? []}
        assinafySettings={settingsRes?.data}
        onSaved={refresh}
      />
    </div>
  );
}
