<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateKitchenReceiversTable extends Migration
{
    public function up()
    {
        Schema::create('kitchen_receivers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('employee_number', 50)->nullable()->unique();
            $table->string('identity_hash');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('kitchen_receivers');
    }
}
