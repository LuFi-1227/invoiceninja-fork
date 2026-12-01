<?php

use App\Models\Gateway;
use App\Models\GatewayType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public const INTER_GATEWAY_ID = 71;
    public const INTER_GATEWAY_KEY = '4d2e8f1a9c3b47e6a5d019f8e2c7b3a1';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        \Illuminate\Database\Eloquent\Model::unguard();

        if (Schema::hasTable('gateways')) {
            $gateway = Gateway::find(self::INTER_GATEWAY_ID);

            $fields = new \stdClass();
            $fields->clientId = '';
            $fields->clientSecret = '';
            $fields->contaCorrente = '';
            $fields->certificatePath = '';
            $fields->privateKeyPath = '';
            $fields->pixKey = '';
            $fields->testMode = false;

            if (! $gateway) {
                $gateway = new Gateway();
                $gateway->id = self::INTER_GATEWAY_ID;
            }

            $gateway->name = 'Banco Inter';
            $gateway->key = self::INTER_GATEWAY_KEY;
            $gateway->provider = 'Inter';
            $gateway->is_offsite = false;
            $gateway->sort_order = 33;
            $gateway->fields = json_encode($fields);
            $gateway->visible = true;
            $gateway->site_url = 'https://developers.inter.co';
            $gateway->default_gateway_type_id = GatewayType::BANK_TRANSFER;
            $gateway->save();
        }

        \Illuminate\Database\Eloquent\Model::reguard();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('gateways')) {
            Gateway::where('key', self::INTER_GATEWAY_KEY)->delete();
        }
    }
};
