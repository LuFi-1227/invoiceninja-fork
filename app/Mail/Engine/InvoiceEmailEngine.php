<?php

/**
 * Invoice Ninja (https://invoiceninja.com).
 *
 * @link https://github.com/invoiceninja/invoiceninja source repository
 *
 * @copyright Copyright (c) 2026. Invoice Ninja LLC (https://invoiceninja.com)
 *
 * @license https://www.elastic.co/licensing/elastic-license
 */

namespace App\Mail\Engine;

use App\Models\Task;
use App\Utils\Ninja;
use App\Utils\Number;
use App\Models\Account;
use App\Models\Expense;
use App\Utils\HtmlEngine;
use Illuminate\Support\Str;
use App\Utils\Traits\MakesHash;
use App\Jobs\Entity\CreateRawPdf;
use App\Services\Asaas\AsaasBoletoService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Cache;
use App\DataMapper\EmailTemplateDefaults;

class InvoiceEmailEngine extends BaseEmailEngine
{
    use MakesHash;

    public $invitation;

    public $client;

    public $invoice;

    public $contact;

    public $reminder_template;

    public $template_data;

    public function __construct($invitation, $reminder_template, $template_data)
    {
        $this->invitation = $invitation;
        $this->reminder_template = $reminder_template;
        $this->client = $invitation->contact->client;
        $this->invoice = $invitation->invoice;
        $this->contact = $invitation->contact;
        $this->template_data = $template_data;
    }

    public function build()
    {
        App::forgetInstance('translator');
        $t = app('translator');
        $t->replace(Ninja::transformTranslations($this->client->getMergedSettings()));

        if ($this->reminder_template == 'endless_reminder') {
            $this->reminder_template = 'reminder_endless';
        }

        if (is_array($this->template_data) && array_key_exists('body', $this->template_data) && strlen($this->template_data['body']) > 0) {
            $body_template = $this->template_data['body'];
        } elseif (strlen($this->client->getSetting('email_template_' . $this->reminder_template)) > 0) {
            $body_template = $this->client->getSetting('email_template_' . $this->reminder_template);
        } else {
            $body_template = EmailTemplateDefaults::getDefaultTemplate('email_template_' . $this->reminder_template, $this->client->locale());
        }

        /* Use default translations if a custom message has not been set*/
        if (iconv_strlen($body_template) == 0) {
            $body_template = trans(
                'texts.invoice_message',
                [
                    'invoice' => $this->invoice->number,
                    'company' => $this->invoice->company->present()->name(),
                    'amount' => Number::formatMoney($this->invoice->balance, $this->client),
                ],
                $this->client->locale()
            );

            $body_template .= '<div class="center">$view_button</div>';
        }

        $text_body = trans(
            'texts.invoice_message',
            [
                'invoice' => $this->invoice->number,
                'company' => $this->invoice->company->present()->name(),
                'amount' => Number::formatMoney($this->invoice->balance, $this->client),
            ],
            $this->client->locale()
        ) . "\n\n" . $this->invitation->getLink();

        if (is_array($this->template_data) && array_key_exists('subject', $this->template_data) && strlen($this->template_data['subject']) > 0) {
            $subject_template = $this->template_data['subject'];
        } elseif (strlen($this->client->getSetting('email_subject_' . $this->reminder_template)) > 0) {
            $subject_template = $this->client->getSetting('email_subject_' . $this->reminder_template);
        } else {
            $subject_template = EmailTemplateDefaults::getDefaultTemplate('email_subject_' . $this->reminder_template, $this->client->locale());
        }

        if (iconv_strlen($subject_template) == 0) {
            $subject_template = trans(
                'texts.invoice_subject',
                [
                    'number' => $this->invoice->number,
                    'account' => $this->invoice->company->present()->name(),
                ],
                $this->client->locale()
            );
        }

        $contact = $this->contact->withoutRelations();
        $variables = (new HtmlEngine($this->invitation))->makeValues();
        $invitation = $this->invitation->withoutRelations();

        // Enrich variables for branded email templates
        $company = $this->invoice->company;
        $settings = $this->client->getMergedSettings();

        $logoUrl = $company->present()->logo($settings) ?: ($settings->company_logo ?? '');
        $variables['$company_logo'] = $logoUrl ?: '';
        $variables['$company.logo_url'] = $logoUrl ?: '';
        $logoHtml = !empty($logoUrl)
            ? '<img src="' . $logoUrl . '" alt="' . htmlspecialchars($company->present()->name() ?: 'Logo', ENT_QUOTES) . '" width="170" style="display:block; width:170px; max-width:100%; height:auto; border:0;">'
            : '<div style="font-size:20px; font-weight:bold; color:#ffffff;">' . htmlspecialchars($company->present()->name() ?: 'Vittne', ENT_QUOTES) . '</div>';
        $variables['$company_logo_tag'] = $logoHtml;
        $variables['$company_logo_img'] = $logoHtml;

        // Configurable theme colors per company (with fallback to default palette)
        $primaryColor = !empty($settings->email_header_bg) ? $settings->email_header_bg : (!empty($settings->primary_color) ? $settings->primary_color : '#092e7d');
        $secondaryColor = !empty($settings->email_button_bg) ? $settings->email_button_bg : (!empty($settings->secondary_color) ? $settings->secondary_color : '#ff3d0b');
        $bgColor = !empty($settings->email_bg_color) ? $settings->email_bg_color : '#f3f3f3';
        $cardColor = !empty($settings->email_card_color) ? $settings->email_card_color : '#ffffff';
        $paymentBgColor = !empty($settings->email_payment_bg_color) ? $settings->email_payment_bg_color : '#e7f8f8';
        $accentColor = !empty($settings->email_accent_color) ? $settings->email_accent_color : '#005b60';
        $footerBgColor = !empty($settings->email_footer_bg_color) ? $settings->email_footer_bg_color : '#3d3d3d';

        $variables['$theme_bg_color'] = $bgColor;
        $variables['$theme_card_color'] = $cardColor;
        $variables['$theme_header_bg'] = $primaryColor;
        $variables['$theme_button_bg'] = $secondaryColor;
        $variables['$theme_payment_bg'] = $paymentBgColor;
        $variables['$theme_accent_color'] = $accentColor;
        $variables['$theme_footer_bg'] = $footerBgColor;

        // Fallbacks for direct names
        $variables['$email_bg_color'] = $bgColor;
        $variables['$email_card_color'] = $cardColor;
        $variables['$email_header_bg'] = $primaryColor;
        $variables['$email_button_bg'] = $secondaryColor;
        $variables['$email_payment_bg'] = $paymentBgColor;
        $variables['$email_accent_color'] = $accentColor;
        $variables['$email_footer_bg'] = $footerBgColor;

        // Company contact details
        $variables['$company.email'] = $settings->email ?: ($company->email ?: 'contato@vittne.com.br');
        $variables['$company.phone'] = $settings->phone ?: ($company->phone ?: '(41) 2510-0665');
        $rawWebsite = $settings->website ?: ($company->website ?: 'vittne.com.br');
        $variables['$company.website'] = preg_replace('#^https?://#i', '', $rawWebsite);
        $variables['$company.city'] = $settings->city ?: ($company->city ?: 'Curitiba/PR');

        // Asaas Boleto and Pix details
        $variables['$asaas_linha_digitavel'] = 'Disponível no link de pagamento';
        $variables['$asaas_pix_payload'] = 'Disponível no link de pagamento';
        try {
            if ($company && (float) $this->invoice->balance > 0) {
                $service = \App\Services\Asaas\AsaasBoletoService::forInvoice($this->invoice);
                if ($service->isAvailable()) {
                    $boletoData = $service->resolve();
                    $pixData = $service->resolvePix();
                    if (!empty($boletoData['linha_digitavel'])) {
                        $variables['$asaas_linha_digitavel'] = $boletoData['linha_digitavel'];
                    }
                    if (!empty($pixData['payload'])) {
                        $variables['$asaas_pix_payload'] = $pixData['payload'];
                    }
                }
            }
        } catch (\Throwable $e) {
            nlog('Asaas variables resolution skipped: ' . $e->getMessage());
        }

        // Conditional discount-until-due-date block
        $discountNotice = \App\PaymentDrivers\Asaas\AsaasApi::buildDiscountNotice($this->invoice);
        $variables['$discount_due_date_block'] = $discountNotice['email_row'] ?? '';

        if ($discountNotice !== null) {
            $text_body .= "\n\n" . $discountNotice['plain'];

            if (!str_contains($body_template, '$discount_due_date_block')) {
                if (str_contains($body_template, '<!-- Pagamento -->')) {
                    $body_template = str_replace(
                        '<!-- Pagamento -->',
                        $discountNotice['email_row'] . "\n          <!-- Pagamento -->",
                        $body_template
                    );
                } else {
                    $body_template .= $discountNotice['email_div'];
                }
            }
        }

        $this->setTemplate($this->client->getSetting('email_style'))
            ->setContact($contact)
            ->setVariables($variables)//move make values into the htmlengine
            ->setSubject($subject_template)
            ->setBody($body_template)
            ->setFooter("<a href='{$invitation->getLink()}'>" . ctrans('texts.view_invoice') . '</a>')
            ->setViewLink($invitation->getLink())
            ->setViewText(ctrans('texts.view_invoice'))
            ->setInvitation($invitation)
            ->setTextBody($text_body);

        if ($this->client->getSetting('pdf_email_attachment') !== false && $this->invoice->company->account->hasFeature(Account::FEATURE_PDF_ATTACHMENT)) {
            $pdf = ((new CreateRawPdf($this->invitation))->handle());

            // if ($this->client->getSetting('embed_documents') && ($this->invoice->documents()->where('is_public', true)->count() > 0 || $this->invoice->company->documents()->where('is_public', true)->count() > 0)) {
            //     $pdf = $this->invoice->documentMerge($pdf);
            // }

            $this->setAttachments([['file' => base64_encode($pdf), 'name' => $this->invoice->numberFormatter() . '.pdf']]);
        }

        // Attach the Asaas Boleto alongside the invoice PDF when enabled
        if (
            $this->client->getSetting('asaas_boleto_email_attachment') !== false
            && $this->invoice->company->account->hasFeature(Account::FEATURE_PDF_ATTACHMENT)
            && (float) $this->invoice->balance > 0
        ) {
            try {
                $boleto = AsaasBoletoService::forInvoice($this->invoice)->resolvePdf();

                if ($boleto && !empty($boleto['pdf'])) {
                    $this->setAttachments([[
                        'file' => base64_encode($boleto['pdf']),
                        'name' => $boleto['filename'] ?? ('Boleto_' . ($this->invoice->number ?: $this->invoice->id) . '.pdf'),
                    ]]);
                }
            } catch (\Throwable $e) {
                nlog('Could not attach Asaas Boleto to invoice email: ' . $e->getMessage());
            }
        }

        //attach third party documents
        if ($this->client->getSetting('document_email_attachment') !== false && $this->invoice->company->account->hasFeature(Account::FEATURE_DOCUMENTS)) {
            if ($this->invoice->recurring_invoice()->exists()) {
                $this->invoice->recurring_invoice->documents()->where('is_public', true)->cursor()->each(function ($document) {
                    if ($document->size > $this->max_attachment_size) {
                        $hash = Str::random(64);
                        Cache::put($hash, ['db' => $this->invoice->company->db, 'doc_hash' => $document->hash], now()->addDays(7));
                        $this->setAttachmentLinks(["<a class='doc_links' href='" . URL::signedRoute('documents.hashed_download', ['hash' => $hash]) . "'>" . $document->name . "</a>"]);
                    } else {
                        $this->setAttachments([['file' => base64_encode($document->getFile()), 'path' => $document->filePath(), 'name' => $document->name, 'mime' => null, ]]);
                    }
                });
            }

            // Storage::url
            $this->invoice->documents()->where('is_public', true)->cursor()->each(function ($document) {
                if ($document->size > $this->max_attachment_size) {

                    $hash = Str::random(64);
                    Cache::put($hash, ['db' => $this->invoice->company->db, 'doc_hash' => $document->hash], now()->addDays(7));

                    $this->setAttachmentLinks(["<a class='doc_links' href='" . URL::signedRoute('documents.hashed_download', ['hash' => $hash]) . "'>" . $document->name . "</a>"]);
                } else {
                    $this->setAttachments([['file' => base64_encode($document->getFile()), 'path' => $document->filePath(), 'name' => $document->name, 'mime' => null, ]]);
                }
            });

            $this->invoice->company->documents()->where('is_public', true)->cursor()->each(function ($document) {
                if ($document->size > $this->max_attachment_size) {

                    $hash = Str::random(64);
                    Cache::put($hash, ['db' => $this->invoice->company->db, 'doc_hash' => $document->hash], now()->addDays(7));

                    $this->setAttachmentLinks(["<a class='doc_links' href='" . URL::signedRoute('documents.hashed_download', ['hash' => $hash]) . "'>" . $document->name . "</a>"]);
                } else {
                    $this->setAttachments([['file' => base64_encode($document->getFile()), 'path' => $document->filePath(), 'name' => $document->name, 'mime' => null, ]]);
                }
            });

            $line_items = $this->invoice->line_items;

            foreach ($line_items as $item) {
                $expense_ids = [];

                if (property_exists($item, 'expense_id')) {
                    $expense_ids[] = $item->expense_id;
                }

                if (count($expense_ids) > 0) {
                    $expenses = Expense::query()->whereIn('id', $this->transformKeys($expense_ids))
                                       ->where('invoice_documents', 1)
                                       ->cursor()
                                       ->each(function ($expense) {
                                           $expense->documents()->where('is_public', true)->cursor()->each(function ($document) {
                                               if ($document->size > $this->max_attachment_size) {

                                                   $hash = Str::random(64);
                                                   Cache::put($hash, ['db' => $this->invoice->company->db, 'doc_hash' => $document->hash], now()->addDays(7));

                                                   $this->setAttachmentLinks(["<a class='doc_links' href='" . URL::signedRoute('documents.hashed_download', ['hash' => $hash]) . "'>" . $document->name . "</a>"]);
                                               } else {
                                                   $this->setAttachments([['path' => $document->filePath(), 'name' => $document->name, 'mime' => null, ]]);
                                               }
                                           });
                                       });
                }

                $task_ids = [];

                if (property_exists($item, 'task_id')) {
                    $task_ids[] = $item->task_id;
                }

                if (count($task_ids) > 0 && $this->invoice->company->invoice_task_documents) {
                    $tasks = Task::query()->whereIn('id', $this->transformKeys($task_ids))
                                       ->cursor()
                                       ->each(function ($task) {
                                           $task->documents()->where('is_public', true)->cursor()->each(function ($document) {
                                               if ($document->size > $this->max_attachment_size) {

                                                   $hash = Str::random(64); //allows document has to persist
                                                   Cache::put($hash, ['db' => $this->invoice->company->db, 'doc_hash' => $document->hash], now()->addDays(7));

                                                   $this->setAttachmentLinks(["<a class='doc_links' href='" . URL::signedRoute('documents.hashed_download', ['hash' => $hash]) . "'>" . $document->name . "</a>"]);
                                               } else {
                                                   $this->setAttachments([['path' => $document->filePath(), 'name' => $document->name, 'mime' => null, ]]);
                                               }
                                           });
                                       });
                }
            }
        }

        $this->invitation = null;
        $contact = null;
        $variables = null;
        $this->invoice = null;
        $this->client = null;
        $pdf = null;
        $expenses = null;
        $tasks = null;

        return $this;
    }
}
