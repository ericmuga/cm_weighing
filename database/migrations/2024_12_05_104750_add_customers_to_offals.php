<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCustomersToOffals extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('offals', function (Blueprint $table) {
            if (! Schema::hasColumn('offals', 'customer_id')) {
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->foreign('customer_id')->references('id')->on('customers')->onDelete('set null');
            }
            if (! Schema::hasColumn('offals', 'archived')) {
                $table->boolean('archived')->default(false);
            }
            if (! Schema::hasColumn('offals', 'updated_by')) {
                $table->unsignedBigInteger('updated_by')->nullable();
            }
            if (! Schema::hasColumn('offals', 'published')) {
                $table->boolean('published')->default(false);
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('offals', function (Blueprint $table) {
            $table->dropForeign(['customer_id']);
            $table->dropColumn('customer_id');
            $table->dropColumn('archived');
            $table->dropColumn('updated_by');
            $table->dropColumn('published');
        });
    }
}
