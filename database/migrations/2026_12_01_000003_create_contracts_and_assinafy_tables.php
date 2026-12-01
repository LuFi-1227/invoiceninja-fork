<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('assinafy_settings')) {
            Schema::create('assinafy_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->unique();
                $table->text('api_key')->nullable();
                $table->string('account_id', 120)->nullable();
                $table->text('webhook_secret')->nullable();
                $table->boolean('test_mode')->default(false);
                $table->string('default_method', 30)->default('virtual'); // virtual | whatsapp | email
                $table->timestamps();

                $table->foreign('company_id')
                    ->references('id')
                    ->on('companies')
                    ->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('contract_templates')) {
            Schema::create('contract_templates', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('user_id')->nullable();
                $table->string('name', 160);
                $table->string('category', 80)->nullable();
                $table->longText('content');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('company_id')
                    ->references('id')
                    ->on('companies')
                    ->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('contracts')) {
            Schema::create('contracts', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('client_id')->nullable()->index();
                $table->unsignedInteger('user_id')->nullable();
                $table->unsignedBigInteger('template_id')->nullable();
                $table->unsignedBigInteger('cashbook_category_id')->nullable();
                $table->unsignedBigInteger('cashbook_subcategory_id')->nullable();
                $table->unsignedInteger('invoice_id')->nullable();
                $table->unsignedInteger('recurring_invoice_id')->nullable();

                $table->string('number', 50)->nullable()->index();
                $table->string('title', 200);
                $table->longText('content')->nullable();
                $table->string('status', 40)->default('draft')->index(); // draft, pending_signature, partially_signed, signed, cancelled, expired
                $table->decimal('value', 15, 2)->default(0);
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->boolean('auto_renew')->default(false);

                $table->string('source_type', 20)->default('editor'); // editor | upload
                $table->string('original_pdf_path', 500)->nullable();
                $table->string('signed_pdf_path', 500)->nullable();

                // Assinafy integration fields
                $table->string('assinafy_document_id', 120)->nullable()->index();
                $table->string('assinafy_status', 60)->nullable();
                $table->string('signing_url', 500)->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('signed_at')->nullable();
                $table->text('notes')->nullable();

                $table->timestamps();
                $table->softDeletes();

                $table->foreign('company_id')
                    ->references('id')
                    ->on('companies')
                    ->onDelete('cascade');
                $table->foreign('client_id')
                    ->references('id')
                    ->on('clients')
                    ->onDelete('set null');
                $table->foreign('template_id')
                    ->references('id')
                    ->on('contract_templates')
                    ->onDelete('set null');
            });
        }

        if (! Schema::hasTable('contract_signers')) {
            Schema::create('contract_signers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('contract_id')->index();
                $table->string('full_name', 160);
                $table->string('email', 160);
                $table->string('phone', 40)->nullable();
                $table->string('cpf_cnpj', 30)->nullable();
                $table->string('role', 40)->default('contratante'); // contratante, contratado, testemunha
                $table->string('assinafy_signer_id', 120)->nullable()->index();
                $table->string('signing_url', 500)->nullable();
                $table->string('status', 40)->default('pending'); // pending, signed, declined
                $table->timestamp('signed_at')->nullable();
                $table->timestamps();

                $table->foreign('contract_id')
                    ->references('id')
                    ->on('contracts')
                    ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_signers');
        Schema::dropIfExists('contracts');
        Schema::dropIfExists('contract_templates');
        Schema::dropIfExists('assinafy_settings');
    }
};
