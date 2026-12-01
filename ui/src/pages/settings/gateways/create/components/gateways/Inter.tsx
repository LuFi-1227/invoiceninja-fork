/**
 * GestoreMio - Tela de Credenciais & Certificados mTLS do Banco Inter
 */

import { useState } from 'react';
import {
  AlertCircle,
  Check,
  CheckCircle,
  Copy,
  Eye,
  EyeOff,
  Key,
  Lock,
  RefreshCw,
  Shield,
  Upload,
  Zap,
} from 'react-feather';
import { useColorScheme } from '$app/common/colors';
import { apiEndpoint, endpoint } from '$app/common/helpers';
import { request } from '$app/common/helpers/request';
import { toast } from '$app/common/helpers/toast/toast';
import { useCurrentCompany } from '$app/common/hooks/useCurrentCompany';
import { CompanyGateway } from '$app/common/interfaces/company-gateway';
import { Gateway } from '$app/common/interfaces/statics';
import { ValidationBag } from '$app/common/interfaces/validation-bag';
import { Element } from '$app/components/cards';
import { Button, InputField } from '$app/components/forms';
import Toggle from '$app/components/forms/Toggle';
import { InterWizardModal } from './InterWizardModal';

interface Props {
  gateway: Gateway;
  companyGateway: CompanyGateway;
  setCompanyGateway: React.Dispatch<
    React.SetStateAction<CompanyGateway | undefined>
  >;
  errors: ValidationBag | undefined;
  isGatewaySaved?: boolean;
}

export function Inter(props: Props) {
  const colors = useColorScheme();
  const company = useCurrentCompany();

  const [isWizardOpen, setIsWizardOpen] = useState<boolean>(false);
  const [showSecret, setShowSecret] = useState<boolean>(false);
  const [isCopiedUrl, setIsCopiedUrl] = useState<boolean>(false);

  const [certFile, setCertFile] = useState<File | null>(null);
  const [keyFile, setKeyFile] = useState<File | null>(null);
  const [isUploading, setIsUploading] = useState<boolean>(false);

  const [isTesting, setIsTesting] = useState<boolean>(false);
  const [testResult, setTestResult] = useState<{
    status: 'idle' | 'success' | 'error';
    message: string;
  }>({ status: 'idle', message: '' });

  const [isRegisteringWebhook, setIsRegisteringWebhook] =
    useState<boolean>(false);

  const parsedConfig = props.companyGateway?.config
    ? JSON.parse(props.companyGateway.config)
    : {};
  const clientId = parsedConfig.clientId || '';
  const clientSecret = parsedConfig.clientSecret || '';
  const contaCorrente = parsedConfig.contaCorrente || '';
  const certificatePath = parsedConfig.certificatePath || '';
  const privateKeyPath = parsedConfig.privateKeyPath || '';
  const testMode = Boolean(parsedConfig.testMode);

  const companyKey = company?.company_key || '';
  const companyGatewayId = props.companyGateway?.id || '';
  const isSaved = Boolean(companyGatewayId && companyGatewayId.length > 0);
  const webhookUrl = isSaved
    ? `${apiEndpoint()}/payment_webhook/${companyKey}/${companyGatewayId}`
    : `${apiEndpoint()}/payment_webhook/${companyKey}/[SALVE_O_GATEWAY_PRIMEIRO]`;

  const updateConfigField = (field: string, value: string | boolean) => {
    props.setCompanyGateway((prev) => {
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

  const updateMultipleConfigFields = (
    updates: Record<string, string | boolean>
  ) => {
    props.setCompanyGateway((prev) => {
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

  const handleUploadCertificates = async () => {
    if (!certFile || !keyFile) {
      toast.error(
        'Selecione o Certificado (.crt) e a Chave Privada (.key) antes de enviar.'
      );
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
        updateMultipleConfigFields({
          certificatePath: data.certificatePath,
          privateKeyPath: data.privateKeyPath,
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
        'Envie os certificados (.crt/.key) e preencha Client ID e Client Secret.'
      );
      return;
    }

    setIsTesting(true);
    setTestResult({ status: 'idle', message: '' });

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
      const balanceInfo =
        res.data?.balance !== null && res.data?.balance !== undefined
          ? ` | Saldo: R$ ${Number(res.data.balance).toLocaleString('pt-BR', { minimumFractionDigits: 2 })}`
          : '';
      setTestResult({
        status: 'success',
        message: `${res.data?.message || 'Conectado!'}${balanceInfo}`,
      });
    } catch (error: any) {
      setTestResult({
        status: 'error',
        message:
          error?.response?.data?.message ||
          'Falha na conexão mTLS/OAuth2 com o Banco Inter.',
      });
    } finally {
      setIsTesting(false);
    }
  };

  const handleRegisterWebhook = async () => {
    if (!isSaved) {
      toast.error('Salve o gateway antes de registrar o webhook no Inter.');
      return;
    }
    setIsRegisteringWebhook(true);
    try {
      const res = await request(
        'POST',
        endpoint('/api/v1/inter/register_webhook'),
        {
          company_gateway_id: companyGatewayId,
          webhook_url: webhookUrl,
        }
      );
      toast.success(res.data?.message || 'Webhook registrado no Banco Inter!');
    } catch (error: any) {
      toast.error(
        error?.response?.data?.message ||
          'Não foi possível registrar o webhook.'
      );
    } finally {
      setIsRegisteringWebhook(false);
    }
  };

  return (
    <>
      <Element leftSide="Assistente Inter">
        <div className="flex flex-wrap items-center gap-2">
          <Button
            behavior="button"
            type="primary"
            onClick={() => setIsWizardOpen(true)}
          >
            <span className="inline-flex items-center gap-1.5">
              <Zap size={14} />
              <span>Abrir Assistente Guiado (Passo a Passo)</span>
            </span>
          </Button>
        </div>
      </Element>

      <Element leftSide="Modo Sandbox (Testes)">
        <div className="flex items-center gap-3">
          <Toggle
            checked={testMode}
            onChange={(val) => updateConfigField('testMode', val)}
          />
          <span className="text-xs text-gray-500">
            {testMode
              ? 'Ativado: Usando ambiente Sandbox (homologação).'
              : 'Desativado: Usando ambiente de Produção.'}
          </span>
        </div>
      </Element>

      <Element leftSide="Certificados mTLS (.crt e .key)">
        <div className="space-y-3">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            <label
              className="p-2.5 rounded-lg border border-dashed cursor-pointer hover:border-orange-500 transition flex flex-col gap-1 text-xs"
              style={{ borderColor: colors.$24 }}
            >
              <span className="font-semibold flex items-center gap-1.5">
                <Upload size={13} className="text-orange-500" />
                <span>Certificado (.crt / .pem)</span>
              </span>
              <input
                type="file"
                accept=".crt,.pem,.cer"
                onChange={(e) => setCertFile(e.target.files?.[0] ?? null)}
                className="text-[11px]"
              />
            </label>

            <label
              className="p-2.5 rounded-lg border border-dashed cursor-pointer hover:border-orange-500 transition flex flex-col gap-1 text-xs"
              style={{ borderColor: colors.$24 }}
            >
              <span className="font-semibold flex items-center gap-1.5">
                <Lock size={13} className="text-orange-500" />
                <span>Chave Privada (.key / .pem)</span>
              </span>
              <input
                type="file"
                accept=".key,.pem"
                onChange={(e) => setKeyFile(e.target.files?.[0] ?? null)}
                className="text-[11px]"
              />
            </label>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              onClick={handleUploadCertificates}
              disabled={isUploading || !certFile || !keyFile}
              className="px-3 py-1.5 text-xs font-semibold rounded-md bg-orange-600 hover:bg-orange-700 text-white disabled:opacity-50 transition inline-flex items-center gap-1.5"
            >
              <Upload size={13} />
              <span>
                {isUploading
                  ? 'Validando...'
                  : 'Enviar e Validar Certificados'}
              </span>
            </button>

            {certificatePath && privateKeyPath ? (
              <span className="inline-flex items-center gap-1 text-xs text-emerald-600 font-medium">
                <Shield size={13} />
                <span>Certificados configurados e salvos</span>
              </span>
            ) : (
              <span className="text-xs text-amber-600">
                Nenhum certificado enviado ainda
              </span>
            )}
          </div>
        </div>
      </Element>

      <Element leftSide="Client ID">
        <InputField
          value={clientId}
          onValueChange={(value) => updateConfigField('clientId', value)}
          placeholder="Client ID da aplicação Banco Inter"
        />
      </Element>

      <Element leftSide="Client Secret">
        <div className="relative flex items-center">
          <InputField
            type={showSecret ? 'text' : 'password'}
            value={clientSecret}
            onValueChange={(value) => updateConfigField('clientSecret', value)}
            placeholder="Client Secret da aplicação Banco Inter"
          />
          <button
            type="button"
            onClick={() => setShowSecret((s) => !s)}
            className="absolute right-2.5 text-gray-400 hover:text-gray-600"
          >
            {showSecret ? <EyeOff size={15} /> : <Eye size={15} />}
          </button>
        </div>
      </Element>

      <Element leftSide="Conta Corrente (opcional)">
        <InputField
          value={contaCorrente}
          onValueChange={(value) => updateConfigField('contaCorrente', value)}
          placeholder="Ex: 12345678 (necessário apenas se houver múltiplas contas)"
        />
      </Element>

      <Element leftSide="Testar Conexão">
        <div className="space-y-2">
          <button
            type="button"
            onClick={handleTestConnection}
            disabled={isTesting}
            className="px-3 py-1.5 text-xs font-semibold rounded-md bg-indigo-600 hover:bg-indigo-700 text-white disabled:opacity-50 transition inline-flex items-center gap-1.5"
          >
            <Key size={13} />
            <span>
              {isTesting
                ? 'Testando mTLS + OAuth2...'
                : 'Testar Conexão (mTLS + OAuth2)'}
            </span>
          </button>

          {testResult.status !== 'idle' && (
            <div
              className={`p-2.5 rounded-md text-xs flex items-center gap-2 ${
                testResult.status === 'success'
                  ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30'
                  : 'bg-rose-500/10 text-rose-700 dark:text-rose-300 border border-rose-500/30'
              }`}
            >
              {testResult.status === 'success' ? (
                <CheckCircle size={14} className="shrink-0" />
              ) : (
                <AlertCircle size={14} className="shrink-0" />
              )}
              <span>{testResult.message}</span>
            </div>
          )}
        </div>
      </Element>

      <Element leftSide="Webhook Dinâmico">
        <div className="space-y-2">
          <div className="flex items-center gap-2">
            <input
              type="text"
              readOnly
              value={webhookUrl}
              className="flex-1 px-2.5 py-1.5 text-xs font-mono rounded-md border"
              style={{
                borderColor: colors.$24,
                backgroundColor: colors.$2,
                color: colors.$3,
              }}
            />
            <button
              type="button"
              onClick={() => {
                if (webhookUrl.includes('[SALVE_O_GATEWAY')) {
                  toast.error('Salve o gateway antes de copiar a URL.');
                  return;
                }
                navigator.clipboard.writeText(webhookUrl);
                setIsCopiedUrl(true);
                setTimeout(() => setIsCopiedUrl(false), 2000);
                toast.success('URL do webhook copiada!');
              }}
              className="px-2.5 py-1.5 text-xs font-semibold rounded-md border flex items-center gap-1"
              style={{ borderColor: colors.$24 }}
            >
              {isCopiedUrl ? <Check size={13} /> : <Copy size={13} />}
              <span>Copiar</span>
            </button>
          </div>

          <button
            type="button"
            onClick={handleRegisterWebhook}
            disabled={isRegisteringWebhook || !isSaved}
            className="px-3 py-1.5 text-xs font-semibold rounded-md bg-emerald-600 hover:bg-emerald-700 text-white disabled:opacity-50 transition inline-flex items-center gap-1.5"
          >
            <RefreshCw
              size={13}
              className={isRegisteringWebhook ? 'animate-spin' : ''}
            />
            <span>
              {isSaved
                ? 'Registrar Webhook no Banco Inter (API)'
                : 'Salve o gateway primeiro para registrar o Webhook'}
            </span>
          </button>
        </div>
      </Element>

      <InterWizardModal
        visible={isWizardOpen}
        onClose={() => setIsWizardOpen(false)}
        companyGateway={props.companyGateway}
        setCompanyGateway={props.setCompanyGateway}
        webhookUrl={webhookUrl}
        isSaved={isSaved}
      />
    </>
  );
}
