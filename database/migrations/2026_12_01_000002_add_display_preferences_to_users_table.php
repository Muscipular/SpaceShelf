<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('fleet_event_display')->default(2);
            $table->unsignedTinyInteger('messages_per_page')->default(10);
            $table->boolean('hide_chat_bar')->default(false);
            $table->boolean('hide_outlaw_warning')->default(false);
            $table->boolean('show_galaxy_activity_minutes')->default(true);
            $table->boolean('preserve_galaxy_system')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'fleet_event_display',
                'messages_per_page',
                'hide_chat_bar',
                'hide_outlaw_warning',
                'show_galaxy_activity_minutes',
                'preserve_galaxy_system',
            ]);
        });
    }
};
