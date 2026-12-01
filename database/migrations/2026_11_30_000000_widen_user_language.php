<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('lang', 16)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereRaw('length(lang) > 2')->exists()) {
            throw new RuntimeException('仍有账号使用区域语言代码，无法将语言字段缩短为两个字符。');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('lang', 2)->change();
        });
    }
};
