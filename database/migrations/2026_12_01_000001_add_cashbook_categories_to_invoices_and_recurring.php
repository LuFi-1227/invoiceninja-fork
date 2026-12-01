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
        foreach (['invoices', 'recurring_invoices', 'recurring_expenses'] as $tableName) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    if (! Schema::hasColumn($tableName, 'cashbook_category_id')) {
                        $table->unsignedBigInteger('cashbook_category_id')->nullable()->index();
                        $table->foreign('cashbook_category_id', "{$tableName}_cb_cat_fk")
                            ->references('id')
                            ->on('cashbook_categories')
                            ->onDelete('set null');
                    }
                    if (! Schema::hasColumn($tableName, 'cashbook_subcategory_id')) {
                        $table->unsignedBigInteger('cashbook_subcategory_id')->nullable()->index();
                        $table->foreign('cashbook_subcategory_id', "{$tableName}_cb_subcat_fk")
                            ->references('id')
                            ->on('cashbook_subcategories')
                            ->onDelete('set null');
                    }
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['invoices', 'recurring_invoices', 'recurring_expenses'] as $tableName) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    if (Schema::hasColumn($tableName, 'cashbook_subcategory_id')) {
                        $table->dropForeign("{$tableName}_cb_subcat_fk");
                        $table->dropColumn('cashbook_subcategory_id');
                    }
                    if (Schema::hasColumn($tableName, 'cashbook_category_id')) {
                        $table->dropForeign("{$tableName}_cb_cat_fk");
                        $table->dropColumn('cashbook_category_id');
                    }
                });
            }
        }
    }
};
