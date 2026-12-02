@component('email.template.client', ['design' => 'light', 'settings' => $settings, 'logo' => $logo, 'company' => $company ?? ''])
    <div class="center">
        @isset($greeting)
            <p>{{ $greeting }}</p>
        @endisset

        <h1>Recibo de Pagamento</h1>

        <div style="margin-top: 15px; margin-bottom: 25px; line-height: 1.6; text-align: left; background: #f9fafb; padding: 15px; border-radius: 6px; border: 1px solid #e5e7eb;">
            <p style="margin: 5px 0;"><strong>Fatura:</strong> #{{ $invoice->number }}</p>
            @if(!empty($payment) && !empty($payment->number))
                <p style="margin: 5px 0;"><strong>Recibo Nº:</strong> {{ $payment->number }}</p>
            @endif
            <p style="margin: 5px 0;"><strong>Valor Pago:</strong> R$ {{ number_format($value, 2, ',', '.') }}</p>
            @if(!empty($payment_date))
                <p style="margin: 5px 0;"><strong>Data do Pagamento:</strong> {{ $payment_date }}</p>
            @endif
            @if(!empty($payment_method))
                <p style="margin: 5px 0;"><strong>Forma de Pagamento:</strong> {{ $payment_method }}</p>
            @endif
        </div>

        <p style="margin-bottom: 25px;">Confirmamos o recebimento do seu pagamento. O recibo detalhado em PDF segue em anexo a este e-mail.</p>

        @isset($signature)
            <div style="margin-top: 30px;">
                <p>{!! nl2br($signature) !!}</p>
            </div>
        @endisset
    </div>
@endcomponent
