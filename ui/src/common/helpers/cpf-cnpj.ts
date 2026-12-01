import Swal from 'sweetalert2';
import { Client } from '$app/common/interfaces/client';
import { Company } from '$app/common/interfaces/company.interface';

export function formatCpfCnpj(value: string): string {
  const digits = String(value ?? '')
    .replace(/\D/g, '')
    .slice(0, 14);

  if (digits.length <= 11) {
    return digits
      .replace(/(\d{3})(\d)/, '$1.$2')
      .replace(/(\d{3})(\d)/, '$1.$2')
      .replace(/(\d{3})(\d{1,2})$/, '$1-$2');
  }

  return digits
    .replace(/(\d{2})(\d)/, '$1.$2')
    .replace(/(\d{3})(\d)/, '$1.$2')
    .replace(/(\d{3})(\d)/, '$1.$2')
    .replace(/(\d{4})(\d{1,2})$/, '$1-$2');
}

export function isCpfCnpjCustomField(label?: string | null): boolean {
  return /cpf|cnpj/i.test(String(label ?? ''));
}

function isValidCpf(cpf: string): boolean {
  if (/^(\d)\1{10}$/.test(cpf)) {
    return false;
  }

  for (let t = 9; t < 11; t++) {
    let sum = 0;
    for (let c = 0; c < t; c++) {
      sum += Number(cpf[c]) * (t + 1 - c);
    }
    const digit = ((10 * sum) % 11) % 10;
    if (Number(cpf[t]) !== digit) {
      return false;
    }
  }

  return true;
}

function isValidCnpj(cnpj: string): boolean {
  if (/^(\d)\1{13}$/.test(cnpj)) {
    return false;
  }

  const weights1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
  const weights2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

  let sum1 = 0;
  for (let i = 0; i < 12; i++) {
    sum1 += Number(cnpj[i]) * weights1[i];
  }
  const rem1 = sum1 % 11;
  const digit1 = rem1 < 2 ? 0 : 11 - rem1;

  if (Number(cnpj[12]) !== digit1) {
    return false;
  }

  let sum2 = 0;
  for (let i = 0; i < 13; i++) {
    sum2 += Number(cnpj[i]) * weights2[i];
  }
  const rem2 = sum2 % 11;
  const digit2 = rem2 < 2 ? 0 : 11 - rem2;

  return Number(cnpj[13]) === digit2;
}

export function isValidCpfCnpj(value: string): boolean {
  const digits = String(value ?? '').replace(/\D/g, '');

  if (digits.length === 11) {
    return isValidCpf(digits);
  }

  if (digits.length === 14) {
    return isValidCnpj(digits);
  }

  return false;
}

export async function showInvalidCpfCnpjAlert(
  message = 'O CPF/CNPJ informado é inválido. Por favor, corrija o número antes de salvar para evitar falhas na emissão de boletos e notas fiscais.'
): Promise<void> {
  await Swal.fire({
    icon: 'warning',
    title: 'CPF/CNPJ inválido',
    text: message,
    confirmButtonText: 'Corrigir',
  });
}

export async function validateClientCpfCnpj(
  client: Client | undefined,
  company: Company | undefined,
  requireWhenConfigured = true
): Promise<boolean> {
  const client1Label = company?.custom_fields?.client1;
  if (!isCpfCnpjCustomField(client1Label)) {
    return true;
  }

  const value = String(client?.custom_value1 ?? '').trim();

  if (!value) {
    if (!requireWhenConfigured) {
      return true;
    }

    await showInvalidCpfCnpjAlert(
      'O CPF/CNPJ é obrigatório. Por favor, informe um CPF ou CNPJ válido antes de salvar.'
    );
    return false;
  }

  if (!isValidCpfCnpj(value)) {
    await showInvalidCpfCnpjAlert();
    return false;
  }

  return true;
}
