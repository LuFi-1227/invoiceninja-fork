@extends('portal.ninja2020.layout.payments', ['gateway_title' => 'Banco Inter', 'card_title' => 'Pagamento via Banco Inter'])

@section('gateway_content')
<div id="inter-payment-wrapper">
    <div class="rounded-lg border bg-card text-card-foreground shadow-sm overflow-hidden py-5 bg-white sm:gap-4" id="inter-payment">

        <form action="{{ route('client.payments.response') }}" method="post" id="server-response">
            @csrf
            <input type="hidden" name="gateway_response">
            <input type="hidden" name="company_gateway_id" value="{{ $gateway->getCompanyGatewayId() }}">
            <input type="hidden" name="payment_method_id" value="{{ $payment_method_id }}">
            <input type="hidden" name="payment_hash" value="{{ $payment_hash }}">
            <input type="hidden" name="token">
        </form>

        <div style="position: relative;">
            @include('portal.ninja2020.gateways.includes.payment_details')
            @if(!empty($company_logo))
                <img src="{{ $company_logo }}" alt="{{ $company_name }}" style="position: absolute; top: 1.25rem; right: 1.5rem; max-height: 38px; object-fit: contain;">
            @endif
        </div>

        @if(!empty($error))
            <div class="mx-6 my-4 p-4 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm">
                <strong>Erro ao gerar cobrança no Banco Inter:</strong> {{ $error }}
            </div>
        @else
            {{-- Payment Methods Tab Switcher --}}
            <div class="px-4 py-3 sm:px-6 border-b border-gray-200">
                <div class="flex border-b border-gray-200" id="inter-tabs">
                    <button type="button" onclick="switchInterTab('pix')" id="inter-tab-btn-pix"
                        class="py-2 px-4 text-sm font-semibold border-b-2 border-orange-600 text-orange-600 flex items-center gap-2 focus:outline-none transition-colors">
                        <span>Pix (Instantâneo)</span>
                    </button>
                    <button type="button" onclick="switchInterTab('boleto')" id="inter-tab-btn-boleto"
                        class="py-2 px-4 text-sm font-semibold border-b-2 border-transparent text-gray-500 hover:text-gray-700 flex items-center gap-2 focus:outline-none transition-colors">
                        <span>Boleto Bancário</span>
                    </button>
                </div>
            </div>

            {{-- TAB 1: PIX --}}
            <div id="inter-tab-pix" class="px-4 py-5 sm:px-6">
                <div class="flex flex-col items-center text-center">
                    <p class="text-sm text-gray-600 mb-3">
                        Escaneie o <strong>QR Code Pix</strong> abaixo no aplicativo do seu banco ou copie o código <strong>Pix Copia e Cola</strong>.
                    </p>

                    @if(!empty($pix_qr_image))
                        <div class="p-3 bg-white border rounded-xl shadow-sm inline-block my-2">
                            <img src="data:image/png;base64,{{ $pix_qr_image }}" alt="QR Code Pix Inter" style="width: 220px; height: 220px; display: block;">
                        </div>
                    @endif

                    @if(!empty($pix_payload))
                        <div class="w-full max-w-md mt-3">
                            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1 text-left">
                                Pix Copia e Cola
                            </label>
                            <div class="flex items-center gap-2">
                                <input type="text" id="inter-pix-copy-input" readonly value="{{ $pix_payload }}"
                                    class="w-full px-3 py-2 text-xs text-gray-700 bg-gray-50 border rounded-lg focus:outline-none font-mono select-all">
                                <button type="button" onclick="copyInterText('inter-pix-copy-input', this)"
                                    class="px-3 py-2 text-xs font-semibold text-white bg-orange-600 hover:bg-orange-700 rounded-lg whitespace-nowrap transition-colors">
                                    Copiar
                                </button>
                            </div>
                        </div>
                    @endif

                    <div class="w-full max-w-md mt-6">
                        <div class="flex items-center justify-center gap-2 p-3 text-xs font-medium text-amber-800 bg-amber-50 border border-amber-200 rounded-lg" id="inter-status-box">
                            <span class="inline-block w-4 h-4 border-2 border-amber-600 border-r-transparent rounded-full animate-spin" id="inter-spinner"></span>
                            <span id="inter-status-text">Aguardando pagamento... A confirmação é automática.</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- TAB 2: BOLETO BANCÁRIO --}}
            <div id="inter-tab-boleto" class="px-4 py-5 sm:px-6 hidden">
                <div class="flex flex-col items-center text-center">
                    <p class="text-sm text-gray-600 mb-3">
                        Copie a <strong>Linha Digitável</strong> do boleto Banco Inter abaixo (Vencimento: <strong>{{ $due_date }}</strong>).
                    </p>

                    @if(!empty($linha_digitavel))
                        <div class="w-full max-w-lg mt-2">
                            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1 text-left">
                                Linha Digitável
                            </label>
                            <div class="flex items-center gap-2">
                                <input type="text" id="inter-boleto-copy-input" readonly value="{{ $linha_digitavel }}"
                                    class="w-full px-3 py-2 text-xs text-gray-700 bg-gray-50 border rounded-lg focus:outline-none font-mono select-all">
                                <button type="button" onclick="copyInterText('inter-boleto-copy-input', this)"
                                    class="px-3 py-2 text-xs font-semibold text-white bg-orange-600 hover:bg-orange-700 rounded-lg whitespace-nowrap transition-colors">
                                    Copiar
                                </button>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>

<script>
function switchInterTab(tab) {
    const pixTab = document.getElementById('inter-tab-pix');
    const boletoTab = document.getElementById('inter-tab-boleto');
    const pixBtn = document.getElementById('inter-tab-btn-pix');
    const boletoBtn = document.getElementById('inter-tab-btn-boleto');

    if (tab === 'pix') {
        pixTab.classList.remove('hidden');
        boletoTab.classList.add('hidden');
        pixBtn.classList.add('border-orange-600', 'text-orange-600');
        pixBtn.classList.remove('border-transparent', 'text-gray-500');
        boletoBtn.classList.remove('border-orange-600', 'text-orange-600');
        boletoBtn.classList.add('border-transparent', 'text-gray-500');
    } else {
        boletoTab.classList.remove('hidden');
        pixTab.classList.add('hidden');
        boletoBtn.classList.add('border-orange-600', 'text-orange-600');
        boletoBtn.classList.remove('border-transparent', 'text-gray-500');
        pixBtn.classList.remove('border-orange-600', 'text-orange-600');
        pixBtn.classList.add('border-transparent', 'text-gray-500');
    }
}

function copyInterText(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    input.select();
    navigator.clipboard.writeText(input.value);
    const original = btn.innerText;
    btn.innerText = 'Copiado!';
    setTimeout(() => { btn.innerText = original; }, 2000);
}

@if(!empty($webhook_status_url) && !empty($payment_hash))
(function pollInterStatus() {
    const url = "{{ $webhook_status_url }}?check_status=1&payment_hash={{ $payment_hash }}";
    const timer = setInterval(async () => {
        try {
            const res = await fetch(url);
            if (!res.ok) return;
            const json = await res.json();
            if (['RECEBIDO', 'MARCADO_RECEBIDO', 'PAGO', 'CONFIRMED'].includes(json.status) && json.payment_record_id) {
                clearInterval(timer);
                const statusText = document.getElementById('inter-status-text');
                if (statusText) statusText.innerText = 'Pagamento confirmado! Redirecionando...';
                document.getElementById('server-response').submit();
            }
        } catch (e) {}
    }, 5000);
})();
@endif
</script>
@endsection
