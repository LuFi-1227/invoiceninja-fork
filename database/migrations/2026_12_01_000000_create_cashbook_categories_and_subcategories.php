<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('cashbook_categories')) {
            Schema::create('cashbook_categories', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('user_id')->nullable();
                $table->string('name', 120);
                $table->string('type', 20)->default('both'); // 'income', 'expense', 'both'
                $table->string('color', 20)->default('#6366f1');
                $table->string('description', 255)->nullable();
                $table->integer('sort_order')->default(0);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'type', 'sort_order'], 'cb_cat_company_type_sort_idx');
                $table->foreign('company_id')
                    ->references('id')
                    ->on('companies')
                    ->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('cashbook_subcategories')) {
            Schema::create('cashbook_subcategories', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->unsignedBigInteger('category_id')->index();
                $table->unsignedInteger('user_id')->nullable();
                $table->string('name', 120);
                $table->string('color', 20)->nullable();
                $table->string('description', 255)->nullable();
                $table->integer('sort_order')->default(0);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'category_id', 'sort_order'], 'cb_subcat_company_cat_sort_idx');
                $table->foreign('company_id')
                    ->references('id')
                    ->on('companies')
                    ->onDelete('cascade');
                $table->foreign('category_id')
                    ->references('id')
                    ->on('cashbook_categories')
                    ->onDelete('cascade');
            });
        }

        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                if (! Schema::hasColumn('payments', 'cashbook_category_id')) {
                    $table->unsignedBigInteger('cashbook_category_id')->nullable()->after('category_id')->index();
                    $table->foreign('cashbook_category_id', 'payments_cb_cat_fk')
                        ->references('id')
                        ->on('cashbook_categories')
                        ->onDelete('set null');
                }
                if (! Schema::hasColumn('payments', 'cashbook_subcategory_id')) {
                    $table->unsignedBigInteger('cashbook_subcategory_id')->nullable()->after('cashbook_category_id')->index();
                    $table->foreign('cashbook_subcategory_id', 'payments_cb_subcat_fk')
                        ->references('id')
                        ->on('cashbook_subcategories')
                        ->onDelete('set null');
                }
            });
        }

        if (Schema::hasTable('expenses')) {
            Schema::table('expenses', function (Blueprint $table) {
                if (! Schema::hasColumn('expenses', 'cashbook_category_id')) {
                    $table->unsignedBigInteger('cashbook_category_id')->nullable()->after('category_id')->index();
                    $table->foreign('cashbook_category_id', 'expenses_cb_cat_fk')
                        ->references('id')
                        ->on('cashbook_categories')
                        ->onDelete('set null');
                }
                if (! Schema::hasColumn('expenses', 'cashbook_subcategory_id')) {
                    $table->unsignedBigInteger('cashbook_subcategory_id')->nullable()->after('cashbook_category_id')->index();
                    $table->foreign('cashbook_subcategory_id', 'expenses_cb_subcat_fk')
                        ->references('id')
                        ->on('cashbook_subcategories')
                        ->onDelete('set null');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('expenses')) {
            Schema::table('expenses', function (Blueprint $table) {
                if (Schema::hasColumn('expenses', 'cashbook_subcategory_id')) {
                    $table->dropForeign('expenses_cb_subcat_fk');
                    $table->dropColumn('cashbook_subcategory_id');
                }
                if (Schema::hasColumn('expenses', 'cashbook_category_id')) {
                    $table->dropForeign('expenses_cb_cat_fk');
                    $table->dropColumn('cashbook_category_id');
                }
            });
        }

        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                if (Schema::hasColumn('payments', 'cashbook_subcategory_id')) {
                    $table->dropForeign('payments_cb_subcat_fk');
                    $table->dropColumn('cashbook_subcategory_id');
                }
                if (Schema::hasColumn('payments', 'cashbook_category_id')) {
                    $table->dropForeign('payments_cb_cat_fk');
                    $table->dropColumn('cashbook_category_id');
                }
            });
        }

        Schema::dropIfExists('cashbook_subcategories');
        Schema::dropIfExists('cashbook_categories');
    }
};
