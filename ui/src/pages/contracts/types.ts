export type ContractStatus =
  | 'draft'
  | 'pending_signature'
  | 'partially_signed'
  | 'signed'
  | 'cancelled'
  | 'expired';

export interface ContractSigner {
  id?: number;
  contract_id?: number;
  full_name: string;
  email: string;
  phone?: string | null;
  cpf_cnpj?: string | null;
  role: string;
  assinafy_signer_id?: string | null;
  signing_url?: string | null;
  status?: string;
  signed_at?: string | null;
}

export interface ContractTemplate {
  id: number;
  name: string;
  category?: string | null;
  content: string;
  is_active: boolean;
  created_at?: string;
}

export interface Contract {
  id: number;
  client_id?: number | null;
  client_hashed_id?: string | null;
  invoice_id?: number | null;
  invoice_hashed_id?: string | null;
  recurring_invoice_id?: number | null;
  recurring_invoice_hashed_id?: string | null;
  template_id?: number | null;
  cashbook_category_id?: number | null;
  cashbook_subcategory_id?: number | null;
  number: string;
  title: string;
  content?: string | null;
  status: ContractStatus;
  value: number;
  start_date?: string | null;
  end_date?: string | null;
  auto_renew: boolean;
  auto_generate_billing?: boolean;
  billing_type?: 'none' | 'invoice' | 'recurring_invoice';
  billing_frequency_id?: number | null;
  source_type: 'editor' | 'upload';
  original_pdf_path?: string | null;
  signed_pdf_path?: string | null;
  assinafy_document_id?: string | null;
  assinafy_status?: string | null;
  signing_url?: string | null;
  sent_at?: string | null;
  signed_at?: string | null;
  notes?: string | null;
  created_at?: string;
  client?: { id: number; name: string } | null;
  invoice?: { id: number; number: string; status_id: number } | null;
  recurring_invoice?: { id: number; number: string; status_id: number } | null;
  signers: ContractSigner[];
  cashbook_category?: { id: number; name: string; color: string } | null;
  cashbook_subcategory?: { id: number; name: string; color: string } | null;
}

export interface AssinafySettingsData {
  configured: boolean;
  has_api_key: boolean;
  api_key_masked: string;
  account_id: string;
  has_webhook_secret: boolean;
  test_mode: boolean;
  default_method: 'virtual' | 'whatsapp' | 'email';
  company_key: string;
  company_defaults?: {
    full_name: string;
    email: string;
    phone?: string;
    cpf_cnpj?: string;
  };
}

export const CONTRACT_STATUS_META: Record<
  ContractStatus,
  { label: string; bg: string; text: string }
> = {
  draft: {
    label: 'Rascunho',
    bg: 'bg-gray-100 dark:bg-gray-800',
    text: 'text-gray-700 dark:text-gray-300',
  },
  pending_signature: {
    label: 'Aguardando Assinatura',
    bg: 'bg-amber-100 dark:bg-amber-950',
    text: 'text-amber-700 dark:text-amber-300',
  },
  partially_signed: {
    label: 'Parcialmente Assinado',
    bg: 'bg-sky-100 dark:bg-sky-950',
    text: 'text-sky-700 dark:text-sky-300',
  },
  signed: {
    label: 'Assinado',
    bg: 'bg-emerald-100 dark:bg-emerald-950',
    text: 'text-emerald-700 dark:text-emerald-300',
  },
  cancelled: {
    label: 'Cancelado / Recusado',
    bg: 'bg-rose-100 dark:bg-rose-950',
    text: 'text-rose-700 dark:text-rose-300',
  },
  expired: {
    label: 'Expirado',
    bg: 'bg-gray-200 dark:bg-gray-800',
    text: 'text-gray-500',
  },
};

export const CONTRACT_VARIABLES = [
  { key: '{{client.name}}', label: 'Nome do Cliente' },
  { key: '{{client.cpf_cnpj}}', label: 'CPF / CNPJ do Cliente' },
  { key: '{{client.email}}', label: 'E-mail do Cliente' },
  { key: '{{client.address}}', label: 'Endereço do Cliente' },
  { key: '{{company.name}}', label: 'Nome da Sua Empresa' },
  { key: '{{contract.number}}', label: 'Nº do Contrato' },
  { key: '{{contract.value}}', label: 'Valor do Contrato' },
  { key: '{{contract.start_date}}', label: 'Data de Início' },
  { key: '{{contract.end_date}}', label: 'Data de Término' },
  { key: '{{today}}', label: 'Data Atual' },
];
