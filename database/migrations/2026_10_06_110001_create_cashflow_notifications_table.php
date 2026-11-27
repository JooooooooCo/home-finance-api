<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCashflowNotificationsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('cashflow_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('cost_center_id')->nullable();
            $table->foreign('cost_center_id')->references('id')->on('cost_centers')->onDelete('set null');
            $table->string('package_name');
            $table->string('app_name');
            $table->string('title')->nullable();
            $table->text('text')->nullable();
            $table->text('big_text')->nullable();
            $table->string('sub_text')->nullable();
            $table->bigInteger('notification_timestamp');
            $table->string('post_time_iso')->nullable();
            $table->string('notification_key')->nullable()->index();
            $table->json('raw_payload')->nullable();
            $table->string('status')->default('pending')->index(); // pending, processed, ignored
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('cashflow_notifications');
    }
}
