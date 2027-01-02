<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('dialogs', 'in_reply_to_dialog_id')) {
            return;
        }

        Schema::table('dialogs', function (Blueprint $table) {
            $table->unsignedBigInteger('in_reply_to_dialog_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('dialogs', 'in_reply_to_dialog_id')) {
            Schema::table('dialogs', function (Blueprint $table) {
                $table->dropColumn('in_reply_to_dialog_id');
            });
        }
    }
};
