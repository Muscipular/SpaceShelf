<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('merchant_states', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('body_id')->default(0);
            $table->string('kind', 12);
            $table->unsignedBigInteger('revision')->default(0);
            $table->json('payload')->nullable();
            $table->unique(['user_id', 'kind', 'body_id']);
        });
        Schema::create('merchant_actions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->uuid('request_id');
            $table->string('action', 24);
            $table->char('payload_hash', 64);
            $table->json('result');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'request_id']);
        });
    }

    public function down(): void
    {
        // 有状态或流水时禁止破坏性回滚，保留已扣款及商人归属。
        if (\Illuminate\Support\Facades\DB::table('merchant_states')->exists()
            || \Illuminate\Support\Facades\DB::table('merchant_actions')->exists()) {
            throw new RuntimeException('Merchant state must be retained.');
        }
        Schema::dropIfExists('merchant_actions');
        Schema::dropIfExists('merchant_states');
    }
};
