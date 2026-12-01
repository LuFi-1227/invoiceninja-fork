/**
 * GestoreMio - Wizard Guiado de Configuração do Banco Inter (mTLS + OAuth2 + Webhook)
 */

import { useState } from 'react';
import {
  AlertCircle,
  Check,
  CheckCircle,
  Copy,
  Key,
  Lock,
  RefreshCw,
  Shield,
  Upload,
  X,
  Zap,
} from 'react-feather';
import { useColorScheme } from '$app/common/colors';
import { endpoint } from '$app/common/helpers';
import { request } from '$app/common/helpers/request';
import { toast } from '$app/common/helpers/toast/toast';
import { CompanyGateway } from '$app/common/interfaces/company-gateway';
import { Spinner } from '$app/components/Spinner';

interface InterWizardModalProps {
  visible: boolean;
  onClose: () => void;
  companyGateway: CompanyGateway;
  setCompanyGateway: React.Dispatch<
    React.SetStateAction<CompanyGateway | undefined>
  >;
  webhookUrl: string;
  isSaved: boolean;
}

export function InterWizardModal({
  visible,
  onClose,
  companyGateway,
  setCompanyGateway,
  webhookUrl,
  isSaved,
}: InterWizardModalProps) {
  const colors = useColorScheme();
  const [step, setStep] = useState<number>(1);
  const [certFile, setCertFile] = useState<File | null>(null);
  const [keyFile, setKeyFile] = useState<File | null>(null);
  const [isUploading, setIsUploading] = useState<boolean>(false);
  const [certMeta, setCertMeta] = useState<{
    subject_cn?: string;
    valid_to?: string;
  } | null>(null);

  const [isTesting, setIsTesting] = useState<boolean>(false);
  const [testResult, setTestResult] = useState<{
    ok?: boolean;
    message?: string;
    balance?: number | null;
  } | null>(null);
  const [isRegisteringWebhook, setIsRegisteringWebhook] = useState<boolean>(false);
  const [copiedUrl, setCopiedUrl] = useState<boolean>(false);

  if (!visible) return null;

  const parsedConfig = companyGateway?.config
    ? JSON.parse(companyGateway.config)
    : {};
  const clientId = parsedConfig.clientId || '';
  const clientSecret = parsedConfig.clientSecret || '';
  const contaCorrente = parsedConfig.contaCorrente || '';
  const certificatePath = parsedConfig.certificatePath || '';
  const privateKeyPath = parsedConfig.privateKeyPath || '';
  const testMode = Boolean(parsedConfig.testMode);

  const updateField = (field: string, value: string | boolean) => {
    setCompanyGateway((prev) => {
      if (!prev) return prev;
      const current = prev.config ? JSON.parse(prev.config) : {};
      return {
        ...prev,
        config: JSON.stringify({
          ...current,
          [field]: value,
        }),
      };
    });
  };

  const updateMultipleFields = (updates: Record<string, string | boolean>) => {
    setCompanyGateway((prev) => {
      if (!prev) return prev;
      const current = prev.config ? JSON.parse(prev.config) : {};
      return {
        ...prev,
        config: JSON.stringify({
          ...current,
          ...updates,
        }),
      };
    });
  };

  const handleUploadCerts = async () => {
    if (!certFile || !keyFile) {
      toast.error('Selecione os dois arquivos: certificado (.crt) e chave (.key).');
      return;
    }

    const formData = new FormData();
    formData.append('certificate', certFile);
    formData.append('private_key', keyFile);

    setIsUploading(true);
    try {
      const res = await request(
        'POST',
        endpoint('/api/v1/inter/upload_certificates'),
        formData
      );
      const data = res.data?.data;
      if (data?.certificatePath && data?.privateKeyPath) {
        updateMultipleFields({
          certificatePath: data.certificatePath,
          privateKeyPath: data.privateKeyPath,
        });
        setCertMeta({
          subject_cn: data.subject_cn,
          valid_to: data.valid_to,
        });
        toast.success(
          res.data?.message || 'Certificados validados e salvos com sucesso!'
        );
      }
    } catch (error: any) {
      toast.error(
        error?.response?.data?.message ||
          'Erro ao validar os arquivos de certificado.'
      );
    } finally {
      setIsUploading(false);
    }
  };

  const handleTestConnection = async () => {
    if (!clientId || !clientSecret || !certificatePath || !privateKeyPath) {
      toast.error(
        'Envie os certificados (.crt/.key) e preencha Client ID e Client Secret antes de testar.'
      );
      return;
    }

    setIsTesting(true);
    setTestResult(null);
    try {
      const res = await request(
        'POST',
        endpoint('/api/v1/inter/test_connection'),
        {
          clientId,
          clientSecret,
          certificatePath,
          privateKeyPath,
          contaCorrente,
          testMode,
        }
      );
      setTestResult(res.data);
      toast.success(res.data?.message || 'Conexão validada com sucesso!');
    } catch (error: any) {
      const msg =
        error?.response?.data?.message || 'Falha ao conectar com o Banco Inter.';
      setTestResult({ ok: false, message: msg });
      toast.error(msg);
    } finally {
      setIsTesting(false);
    }
  };

  const handleRegisterWebhook = async () => {
    if (!isSaved) {
      toast.error('Salve o gateway primeiro para registrar o webhook no Inter.');
      return;
    }

    setIsRegisteringWebhook(true);
    try {
      const res = await request(
        'POST',
        endpoint('/api/v1/inter/register_webhook'),
        {
          company_gateway_id: companyGateway.id,
          webhook_url: webhookUrl,
        }
      );
      toast.success(res.data?.message || 'Webhook registrado no Banco Inter!');
    } catch (error: any) {
      toast.error(
        error?.response?.data?.message ||
          'Erro ao registrar webhook no Banco Inter.'
      );
    } finally {
      setIsRegisteringWebhook(false);
    }
  };

  const steps = [
    { num: 1, title: 'Ambiente & Portal' },
    { num: 2, title: 'Certificados mTLS' },
    { num: 3, title: 'Credenciais & Teste' },
    { num: 4, title: 'Webhook Automático' },
  ];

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
          <div className="flex items-center gap-2.5">
            <div className="w-9 h-9 rounded-lg bg-orange-500/15 text-orange-600 flex items-center justify-center">
              <Zap size={18} />
            </div>
            <div>
              <h2 className="text-sm font-bold">
                Assistente de Configuração — Banco Inter
              </h2>
              <p className="text-[11px] text-gray-500 dark:text-gray-400">
                Cobranças Bolepix (Boleto + Pix), Baixa Automática, Extrato no Livro Caixa e Sandbox/Produção.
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

        {/* Stepper */}
        <div
          className="px-5 py-3 border-b grid grid-cols-4 gap-2"
          style={{ borderColor: colors.$24 }}
        >
          {steps.map((s) => (
            <button
              key={s.num}
              type="button"
              onClick={() => setStep(s.num)}
              className={`flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition ${
                step === s.num
                  ? 'bg-orange-600 text-white shadow-xs'
                  : 'text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800'
              }`}
            >
              <span
                className={`w-5 h-5 rounded-full flex items-center justify-center text-[11px] ${
                  step === s.num
                    ? 'bg-white text-orange-600'
                    : 'bg-gray-200 dark:bg-gray-700'
                }`}
              >
                {s.num}
              </span>
              <span className="truncate">{s.title}</span>
            </button>
          ))}
        </div>

        {/* Body */}
        <div className="flex-1 overflow-y-auto p-5 space-y-4 text-xs">
          {step === 1 && (
            <div className="space-y-4">
              <div className="p-3.5 rounded-lg border border-orange-500/30 bg-orange-500/5 space-y-2">
                <h3 className="font-bold text-sm text-orange-600">
                  1. Crie a aplicação no Portal do Banco Inter
                </h3>
                <ol className="list-decimal pl-5 space-y-1.5 text-gray-600 dark:text-gray-300">
                  <li>
                    Acesse o Internet Banking PJ do Banco Inter →{' '}
                    <strong>Soluções para sua empresa → APIs → Nova Aplicação</strong>.
                  </li>
                  <li>
                    Marque os escopos necessários:
                    <div className="mt-1 font-mono text-[11px] p-2 rounded bg-black/5 dark:bg-white/5">
                      boleto-cobranca.read, boleto-cobranca.write, cob.read, cob.write, pix.read, pix.write, webhook.read, webhook.write, extrato.read
                    </div>
                  </li>
                  <li>
                    Baixe o pacote de certificados contendo o arquivo{' '}
                    <strong>.crt</strong> e a chave privada <strong>.key</strong>.
                  </li>
                </ol>
              </div>

              <div
                className="p-3.5 rounded-lg border space-y-2"
                style={{ borderColor: colors.$24 }}
              >
                <div className="font-bold">Selecione o Ambiente de Operação</div>
                <div className="grid grid-cols-2 gap-2">
                  <button
                    type="button"
                    onClick={() => updateField('testMode', false)}
                    className={`p-3 rounded-lg border text-left transition ${
                      !testMode
                        ? 'border-emerald-500 bg-emerald-500/10 ring-1 ring-emerald-500'
                        : 'opacity-70 hover:opacity-100'
                    }`}
                    style={{ borderColor: !testMode ? '#10b981' : colors.$24 }}
                  >
                    <div className="font-bold text-emerald-600">Produção</div>
                    <div className="text-[11px] text-gray-500 mt-0.5">
                      Emissão real de boletos, Pix e extrato da conta PJ.
                    </div>
                  </button>
                  <button
                    type="button"
                    onClick={() => updateField('testMode', true)}
                    className={`p-3 rounded-lg border text-left transition ${
                      testMode
                        ? 'border-amber-500 bg-amber-500/10 ring-1 ring-amber-500'
                        : 'opacity-70 hover:opacity-100'
                    }`}
                    style={{ borderColor: testMode ? '#f59e0b' : colors.$24 }}
                  >
                    <div className="font-bold text-amber-600">
                      Sandbox (Testes)
                    </div>
                    <div className="text-[11px] text-gray-500 mt-0.5">
                      Ambiente de homologação sem movimentação financeira real.
                    </div>
                  </button>
                </div>
              </div>
            </div>
          )}

          {step === 2 && (
            <div className="space-y-4">
              <div className="flex items-start gap-2.5 p-3 rounded-lg bg-blue-500/10 border border-blue-500/30 text-blue-700 dark:text-blue-300">
                <Shield size={16} className="shrink-0 mt-0.5" />
                <div>
                  O Banco Inter exige autenticação mTLS. Envie abaixo os dois
                  arquivos gerados no portal: o certificado público (
                  <code>.crt</code>) e a chave privada (<code>.key</code>). O
                  sistema valida com OpenSSL se ambos combinam.
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label
                  className="p-3.5 rounded-lg border border-dashed cursor-pointer hover:border-orange-500 transition flex flex-col gap-1.5"
                  style={{ borderColor: colors.$24 }}
                >
                  <span className="font-bold flex items-center gap-1.5">
                    <Upload size={13} className="text-orange-500" />
                    <span>Certificado Público (.crt / .pem)</span>
                  </span>
                  <input
                    type="file"
                    accept=".crt,.pem,.cer"
                    onChange={(e) => setCertFile(e.target.files?.[0] ?? null)}
                    className="text-[11px]"
                  />
                  {certFile && (
                    <span className="text-[11px] text-emerald-600 font-medium">
                      Selecionado: {certFile.name}
                    </span>
                  )}
                </label>

                <label
                  className="p-3.5 rounded-lg border border-dashed cursor-pointer hover:border-orange-500 transition flex flex-col gap-1.5"
                  style={{ borderColor: colors.$24 }}
                >
                  <span className="font-bold flex items-center gap-1.5">
                    <Lock size={13} className="text-orange-500" />
                    <span>Chave Privada (.key / .pem)</span>
                  </span>
                  <input
                    type="file"
                    accept=".key,.pem"
                    onChange={(e) => setKeyFile(e.target.files?.[0] ?? null)}
                    className="text-[11px]"
                  />
                  {keyFile && (
                    <span className="text-[11px] text-emerald-600 font-medium">
                      Selecionado: {keyFile.name}
                    </span>
                  )}
                </label>
              </div>

              <button
                type="button"
                onClick={handleUploadCerts}
                disabled={isUploading || !certFile || !keyFile}
                className="w-full py-2.5 px-4 rounded-lg bg-orange-600 hover:bg-orange-700 text-white font-semibold flex items-center justify-center gap-2 disabled:opacity-50 transition"
              >
                {isUploading ? (
                  <span className="inline-flex w-4 h-4">
                    <Spinner variant="light" />
                  </span>
                ) : (
                  <Upload size={14} />
                )}
                <span>Enviar e Validar Certificados (.crt + .key)</span>
              </button>

              {certificatePath && privateKeyPath && (
                <div className="p-3 rounded-lg bg-emerald-500/10 border border-emerald-500/30 text-emerald-700 dark:text-emerald-300 flex items-center gap-2">
                  <CheckCircle size={16} className="shrink-0" />
                  <div className="text-[11px]">
                    <strong>Certificados ativos e validados no servidor!</strong>
                    {certMeta?.subject_cn && (
                      <div>Titular: {certMeta.subject_cn}</div>
                    )}
                    {certMeta?.valid_to && (
                      <div>Validade: {certMeta.valid_to}</div>
                    )}
                  </div>
                </div>
              )}
            </div>
          )}

          {step === 3 && (
            <div className="space-y-3.5">
              <div>
                <label className="block font-semibold mb-1">
                  Client ID *
                </label>
                <input
                  type="text"
                  value={clientId}
                  onChange={(e) => updateField('clientId', e.target.value)}
                  placeholder="Cole o Client ID da aplicação Inter"
                  className="w-full px-3 py-2 rounded-lg border font-mono text-xs"
                  style={{
                    borderColor: colors.$24,
                    backgroundColor: colors.$1,
                    color: colors.$3,
                  }}
                />
              </div>

              <div>
                <label className="block font-semibold mb-1">
                  Client Secret *
                </label>
                <input
                  type="password"
                  value={clientSecret}
                  onChange={(e) => updateField('clientSecret', e.target.value)}
                  placeholder="Cole o Client Secret da aplicação Inter"
                  className="w-full px-3 py-2 rounded-lg border font-mono text-xs"
                  style={{
                    borderColor: colors.$24,
                    backgroundColor: colors.$1,
                    color: colors.$3,
                  }}
                />
              </div>

              <div>
                <label className="block font-semibold mb-1">
                  Conta Corrente (opcional — útil se houver múltiplas contas)
                </label>
                <input
                  type="text"
                  value={contaCorrente}
                  onChange={(e) => updateField('contaCorrente', e.target.value)}
                  placeholder="Ex: 12345678"
                  className="w-full px-3 py-2 rounded-lg border font-mono text-xs"
                  style={{
                    borderColor: colors.$24,
                    backgroundColor: colors.$1,
                    color: colors.$3,
                  }}
                />
              </div>

              <button
                type="button"
                onClick={handleTestConnection}
                disabled={isTesting}
                className="w-full py-2.5 px-4 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-semibold flex items-center justify-center gap-2 disabled:opacity-50 transition"
              >
                {isTesting ? (
                  <span className="inline-flex w-4 h-4">
                    <Spinner variant="light" />
                  </span>
                ) : (
                  <Key size={14} />
                )}
                <span>Testar Conexão (mTLS + OAuth2)</span>
              </button>

              {testResult && (
                <div
                  className={`p-3 rounded-lg border flex items-start gap-2 ${
                    testResult.ok
                      ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700 dark:text-emerald-300'
                      : 'bg-rose-500/10 border-rose-500/30 text-rose-700 dark:text-rose-300'
                  }`}
                >
                  {testResult.ok ? (
                    <CheckCircle size={16} className="shrink-0 mt-0.5" />
                  ) : (
                    <AlertCircle size={16} className="shrink-0 mt-0.5" />
                  )}
                  <div>
                    <div className="font-semibold">{testResult.message}</div>
                    {testResult.balance !== null &&
                      testResult.balance !== undefined && (
                        <div className="mt-0.5">
                          Saldo disponível na conta:{' '}
                          <strong>
                            R${' '}
                            {Number(testResult.balance).toLocaleString('pt-BR', {
                              minimumFractionDigits: 2,
                            })}
                          </strong>
                        </div>
                      )}
                  </div>
                </div>
              )}
            </div>
          )}

          {step === 4 && (
            <div className="space-y-4">
              <p className="text-gray-600 dark:text-gray-300">
                Para receber baixas automáticas assim que um boleto ou Pix for
                pago, salve este gateway e clique em{' '}
                <strong>Registrar Webhook no Banco Inter</strong> (ou cadastre a
                URL abaixo no portal do Inter):
              </p>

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
                    toast.success('URL copiada!');
                  }}
                  className="px-3 py-2 rounded-lg border font-semibold flex items-center gap-1"
                  style={{ borderColor: colors.$24 }}
                >
                  {copiedUrl ? <Check size={13} /> : <Copy size={13} />}
                  <span>Copiar</span>
                </button>
              </div>

              <button
                type="button"
                onClick={handleRegisterWebhook}
                disabled={isRegisteringWebhook || !isSaved}
                className="w-full py-2.5 px-4 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold flex items-center justify-center gap-2 disabled:opacity-50 transition"
              >
                {isRegisteringWebhook ? (
                  <span className="inline-flex w-4 h-4">
                    <Spinner variant="light" />
                  </span>
                ) : (
                  <RefreshCw size={14} />
                )}
                <span>
                  {isSaved
                    ? 'Registrar Webhook automaticamente no Banco Inter'
                    : 'Salve o Gateway primeiro para registrar o Webhook'}
                </span>
              </button>
            </div>
          )}
        </div>

        {/* Footer */}
        <div
          className="px-5 py-3 border-t flex items-center justify-between"
          style={{ borderColor: colors.$24, backgroundColor: colors.$2 }}
        >
          <button
            type="button"
            onClick={() => setStep((s) => Math.max(1, s - 1))}
            disabled={step === 1}
            className="px-3 py-1.5 text-xs font-medium rounded-lg border disabled:opacity-40"
            style={{ borderColor: colors.$24 }}
          >
            Anterior
          </button>

          <div className="flex items-center gap-2">
            {step < 4 ? (
              <button
                type="button"
                onClick={() => setStep((s) => Math.min(4, s + 1))}
                className="px-4 py-1.5 text-xs font-semibold rounded-lg bg-orange-600 hover:bg-orange-700 text-white"
              >
                Próximo Passo
              </button>
            ) : (
              <button
                type="button"
                onClick={onClose}
                className="px-4 py-1.5 text-xs font-semibold rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white"
              >
                Concluir Assistente
              </button>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
