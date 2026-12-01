<?php

namespace App\Services\Inter;

use App\Models\Invoice;
use App\Services\Asaas\AsaasPaymentBlock;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Renders the Banco Inter Boleto barcode + Pix QR Code HTML block for Invoice PDFs.
 */
class InterPaymentBlock
{
    public static function forInvoice(Invoice $invoice): string
    {
        try {
            $service = InterBoletoService::forInvoice($invoice);
            if (! $service->isAvailable()) {
                return '';
            }

            $charge = $service->resolveCharge();
            if (! $charge) {
                return '';
            }

            $linhaDigitavel = $charge['linha_digitavel'];
            $codigoBarras = $charge['codigo_barras'];
            $pixPayload = $charge['pix_payload'];
            $dueFormatted = $charge['due_date'] ? Carbon::parse($charge['due_date'])->format('d/m/Y') : '';

            $barcodeBase64 = $codigoBarras !== '' ? AsaasPaymentBlock::barcodePngDataUri($codigoBarras) : '';
            $qrBase64 = '';
            if ($pixPayload !== '') {
                $qr = QrCode::create($pixPayload)->setSize(120)->setMargin(4);
                $qrBase64 = base64_encode((new PngWriter())->write($qr)->getString());
            }

            if ($barcodeBase64 === '' && $qrBase64 === '' && $linhaDigitavel === '') {
                return '';
            }

            $html = '<div class="inter-payment-block" style="margin-top:16px;padding:12px;border:1px solid #fed7aa;border-radius:6px;background:#fff7ed;font-family:sans-serif;page-break-inside:avoid;">';
            $html .= '<div style="font-size:11px;font-weight:bold;color:#ea580c;margin-bottom:8px;text-transform:uppercase;">Pagamento via Banco Inter (Boleto / Pix)</div>';

            if ($barcodeBase64 !== '' || $linhaDigitavel !== '') {
                $html .= '<div style="background:#ffffff;border:1px solid #e5e7eb;border-radius:4px;padding:8px;margin-bottom:8px;">';
                if ($linhaDigitavel !== '') {
                    $html .= '<div style="font-size:10px;font-family:courier,monospace;font-weight:bold;color:#111827;margin-bottom:4px;">' . e($linhaDigitavel) . '</div>';
                }
                if ($barcodeBase64 !== '') {
                    $html .= '<img src="data:image/png;base64,' . $barcodeBase64 . '" style="max-width:100%;height:48px;display:block;" alt="Código de Barras Inter" />';
                }
                $html .= '</div>';
            }

            if ($qrBase64 !== '' || $pixPayload !== '') {
                $html .= '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#ffffff;border:1px solid #e5e7eb;border-radius:4px;padding:6px;"><tr>';
                if ($qrBase64 !== '') {
                    $html .= '<td width="95" valign="middle" style="padding-right:10px;"><img src="data:image/png;base64,' . $qrBase64 . '" width="88" height="88" alt="Pix Inter" /></td>';
                }
                $html .= '<td valign="top">';
                $html .= '<div style="font-size:10px;font-weight:bold;color:#111827;margin-bottom:3px;">Pix Copia e Cola' . ($dueFormatted !== '' ? ' &bull; Vencimento: ' . e($dueFormatted) : '') . '</div>';
                if ($pixPayload !== '') {
                    $html .= '<div style="font-family:courier,monospace;font-size:7.5px;word-break:break-all;color:#374151;background:#f9fafb;padding:4px 6px;border-radius:3px;border:1px solid #e5e7eb;">' . e($pixPayload) . '</div>';
                }
                $html .= '</td></tr></table>';
            }

            $html .= '</div>';

            return $html;
        } catch (\Throwable $e) {
            Log::warning('InterPaymentBlock failed: ' . $e->getMessage());
            return '';
        }
    }
}
