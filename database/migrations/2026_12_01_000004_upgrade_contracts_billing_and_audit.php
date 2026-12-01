<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contracts')) {
            Schema::table('contracts', function (Blueprint $table) {
                if (! Schema::hasColumn('contracts', 'auto_generate_billing')) {
                    $table->boolean('auto_generate_billing')->default(false)->after('auto_renew');
                }
                if (! Schema::hasColumn('contracts', 'billing_type')) {
                    $table->string('billing_type', 30)->default('none')->after('auto_generate_billing');
                }
                if (! Schema::hasColumn('contracts', 'billing_frequency_id')) {
                    $table->unsignedInteger('billing_frequency_id')->nullable()->after('billing_type');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('contracts')) {
            Schema::table('contracts', function (Blueprint $table) {
                foreach (['billing_frequency_id', 'billing_type', 'auto_generate_billing'] as $col) {
                    if (Schema::hasColumn('contracts', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
