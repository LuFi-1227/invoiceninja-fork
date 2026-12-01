/**
 * GestoreMio - Modal de Configuração da Assinafy (API Key, Account ID, Sandbox/Produção & Webhook)
 */

import { useEffect, useState } from 'react';
import {
  AlertCircle,
  Check,
  CheckCircle,
  Copy,
  Eye,
  EyeOff,
  Key,
  Save,
  Shield,
  X,
} from 'react-feather';
import { useColorScheme } from '$app/common/colors';
import { apiEndpoint, endpoint } from '$app/common/helpers';
import { request } from '$app/common/helpers/request';
import { toast } from '$app/common/helpers/toast/toast';
import { Spinner } from '$app/components/Spinner';
import { AssinafySettingsData } from './types';

interface Props {
  visible: boolean;
  onClose: () => void;
  settings?: AssinafySettingsData;
  onSaved: () => void;
}

export function AssinafySettingsModal({
  visible,
  onClose,
  settings,
  onSaved,
}: Props) {
  const colors = useColorScheme();

  const [apiKey, setApiKey] = useState('');
  const [accountId, setAccountId] = useState('');
  const [webhookSecret, setWebhookSecret] = useState('');
  const [testMode, setTestMode] = useState(false);
  const [defaultMethod, setDefaultMethod] = useState<'virtual' | 'whatsapp' | 'email'>('virtual');
  const [showApiKey, setShowApiKey] = useState(false);

  const [isSaving, setIsSaving] = useState(false);
  const [isTesting, setIsTesting] = useState(false);
  const [testResult, setTestResult] = useState<{
    ok?: boolean;
    message?: string;
  } | null>(null);
  const [copiedUrl, setCopiedUrl] = useState(false);

  useEffect(() => {
    if (visible && settings) {
      setApiKey(settings.api_key_masked || '');
      setAccountId(settings.account_id || '');
      setWebhookSecret(settings.has_webhook_secret ? '••••••••••••' : '');
      setTestMode(Boolean(settings.test_mode));
      setDefaultMethod(settings.default_method || 'virtual');
      setTestResult(null);
    }
  }, [visible, settings]);

  if (!visible) return null;

  const webhookUrl = `${apiEndpoint()}/webhooks/assinafy/${settings?.company_key || ''}`;

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!accountId.trim()) {
      toast.error('Informe o Account ID (Workspace ID) da Assinafy.');
      return;
    }

    setIsSaving(true);
    try {
      await request('POST', endpoint('/api/v1/assinafy/settings'), {
        api_key: apiKey.trim() || undefined,
        account_id: accountId.trim(),
        webhook_secret: webhookSecret.trim() || undefined,
        test_mode: testMode,
        default_method: defaultMethod,
      });
      toast.success('Configurações da Assinafy salvas!');
      onSaved();
      onClose();
    } catch (error: any) {
      toast.error(
        error?.response?.data?.message ||
          'Erro ao salvar configurações da Assinafy.'
      );
    } finally {
      setIsSaving(false);
    }
  };

  const handleTest = async () => {
    setIsTesting(true);
    setTestResult(null);
    try {
      const res = await request(
        'POST',
        endpoint('/api/v1/assinafy/test_connection'),
        {
          api_key: apiKey.trim(),
          account_id: accountId.trim(),
          test_mode: testMode,
        }
      );
      setTestResult(res.data);
      toast.success(res.data?.message || 'Conexão validada!');
    } catch (error: any) {
      const msg =
        error?.response?.data?.message || 'Falha ao testar conexão com Assinafy.';
      setTestResult({ ok: false, message: msg });
      toast.error(msg);
    } finally {
      setIsTesting(false);
    }
  };

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/55 backdrop-blur-[2px]"
      onClick={onClose}
    >
      <div
        className="w-full max-w-xl max-h-[90vh] flex flex-col rounded-xl shadow-2xl border overflow-hidden"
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
              <Shield size={18} />
            </div>
            <div>
              <h2 className="text-sm font-bold">Integração Assinafy</h2>
              <p className="text-[11px] text-gray-500 dark:text-gray-400">
                Configure API Key, Account ID, Sandbox/Produção e Webhook em tempo real.
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="p-1.5 rounded-lg text-gray-400 hover:text-gray-600"
          >
            <X size={18} />
          </button>
        </div>

        <form onSubmit={handleSave} className="flex-1 overflow-y-auto p-5 space-y-4 text-xs">
          {/* Ambiente */}
          <div className="grid grid-cols-2 gap-2">
            <button
              type="button"
              onClick={() => setTestMode(false)}
              className={`p-3 rounded-lg border text-left transition ${
                !testMode
                  ? 'border-emerald-500 bg-emerald-500/10 ring-1 ring-emerald-500'
                  : 'opacity-70 hover:opacity-100'
              }`}
              style={{ borderColor: !testMode ? '#10b981' : colors.$24 }}
            >
              <div className="font-bold text-emerald-600">Produção</div>
              <div className="text-[11px] text-gray-500">api.assinafy.com.br</div>
            </button>
            <button
              type="button"
              onClick={() => setTestMode(true)}
              className={`p-3 rounded-lg border text-left transition ${
                testMode
                  ? 'border-amber-500 bg-amber-500/10 ring-1 ring-amber-500'
                  : 'opacity-70 hover:opacity-100'
              }`}
              style={{ borderColor: testMode ? '#f59e0b' : colors.$24 }}
            >
              <div className="font-bold text-amber-600">Sandbox (Testes)</div>
              <div className="text-[11px] text-gray-500">
                sandbox.assinafy.com.br
              </div>
            </button>
          </div>

          <div>
            <label className="block font-semibold mb-1">Account ID (Workspace ID) *</label>
            <input
              type="text"
              value={accountId}
              onChange={(e) => setAccountId(e.target.value)}
              placeholder="Ex: 8f9c2b1a-..."
              required
              className="w-full px-3 py-2 rounded-lg border font-mono text-xs"
              style={{
                borderColor: colors.$24,
                backgroundColor: colors.$1,
                color: colors.$3,
              }}
            />
          </div>

          <div>
            <label className="block font-semibold mb-1">API Key (X-Api-Key) *</label>
            <div className="relative">
              <input
                type={showApiKey ? 'text' : 'password'}
                value={apiKey}
                onChange={(e) => setApiKey(e.target.value)}
                placeholder="Cole sua API Key da Assinafy"
                className="w-full pl-3 pr-9 py-2 rounded-lg border font-mono text-xs"
                style={{
                  borderColor: colors.$24,
                  backgroundColor: colors.$1,
                  color: colors.$3,
                }}
              />
              <button
                type="button"
                onClick={() => setShowApiKey((s) => !s)}
                className="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400"
              >
                {showApiKey ? <EyeOff size={14} /> : <Eye size={14} />}
              </button>
            </div>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block font-semibold mb-1">Método Padrão de Assinatura</label>
              <select
                value={defaultMethod}
                onChange={(e) => setDefaultMethod(e.target.value as any)}
                className="w-full px-3 py-2 rounded-lg border text-xs"
                style={{
                  borderColor: colors.$24,
                  backgroundColor: colors.$1,
                  color: colors.$3,
                }}
              >
                <option value="virtual">Virtual (Link / E-mail)</option>
                <option value="whatsapp">WhatsApp</option>
                <option value="email">E-mail</option>
              </select>
            </div>

            <div>
              <label className="block font-semibold mb-1">Webhook Secret (whsec_...)</label>
              <input
                type="password"
                value={webhookSecret}
                onChange={(e) => setWebhookSecret(e.target.value)}
                placeholder="Opcional (validação HMAC)"
                className="w-full px-3 py-2 rounded-lg border font-mono text-xs"
                style={{
                  borderColor: colors.$24,
                  backgroundColor: colors.$1,
                  color: colors.$3,
                }}
              />
            </div>
          </div>

          <div>
            <label className="block font-semibold mb-1">
              URL do Webhook (cadastre na Assinafy para baixa automática)
            </label>
            <div className="flex items-center gap-2">
              <input
                type="text"
                readOnly
                value={webhookUrl}
                className="flex-1 px-3 py-2 rounded-lg border font-mono text-[11px]"
                style={{
                  borderColor: colors.$24,
                  backgroundColor: colors.$2,
                  color: colors.$3,
                }}
              />
              <button
                type="button"
                onClick={() => {
                  navigator.clipboard.writeText(webhookUrl);
                  setCopiedUrl(true);
                  setTimeout(() => setCopiedUrl(false), 2000);
                  toast.success('URL do webhook copiada!');
                }}
                className="px-3 py-2 rounded-lg border font-semibold flex items-center gap-1"
                style={{ borderColor: colors.$24 }}
              >
                {copiedUrl ? <Check size={13} /> : <Copy size={13} />}
                <span>Copiar</span>
              </button>
            </div>
          </div>

          <button
            type="button"
            onClick={handleTest}
            disabled={isTesting}
            className="w-full py-2 px-4 rounded-lg bg-sky-600 hover:bg-sky-700 text-white font-semibold flex items-center justify-center gap-2 disabled:opacity-50"
          >
            {isTesting ? (
              <span className="inline-flex w-3.5 h-3.5">
                <Spinner variant="light" />
              </span>
            ) : (
              <Key size={13} />
            )}
            <span>Testar Conexão com Assinafy</span>
          </button>

          {testResult && (
            <div
              className={`p-3 rounded-lg border flex items-center gap-2 ${
                testResult.ok
                  ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-600'
                  : 'bg-rose-500/10 border-rose-500/30 text-rose-600'
              }`}
            >
              {testResult.ok ? <CheckCircle size={15} /> : <AlertCircle size={15} />}
              <span>{testResult.message}</span>
            </div>
          )}

          <div className="flex justify-end gap-2 pt-2 border-t" style={{ borderColor: colors.$24 }}>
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
              <span>{isSaving ? 'Salvando...' : 'Salvar Configurações'}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
