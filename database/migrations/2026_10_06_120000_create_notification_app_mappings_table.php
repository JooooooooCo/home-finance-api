<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateNotificationAppMappingsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('notification_app_mappings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('cost_center_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('package_name');
            $table->string('app_name');
            $table->unsignedInteger('payment_type_id');
            $table->string('keywords')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->softDeletes();

            $table->foreign('cost_center_id')->references('id')->on('cost_centers')->cascadeOnDelete();
            $table->foreign('payment_type_id')->references('id')->on('payment_types')->cascadeOnDelete();
            $table->index(['cost_center_id', 'package_name']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('notification_app_mappings');
    }
}
