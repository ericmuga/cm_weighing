<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddKitchenReceiverToTransfersTable extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('transfers', 'kitchen_receiver_id')) {
            return; // already added by hand
        }

        Schema::table('transfers', function (Blueprint $table) {
            $table->foreignId('kitchen_receiver_id')
                ->nullable()
                ->after('received_by')
                ->constrained('kitchen_receivers');
        });
    }

    public function down()
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->dropForeign(['kitchen_receiver_id']);
            $table->dropColumn('kitchen_receiver_id');
        });
    }
}
