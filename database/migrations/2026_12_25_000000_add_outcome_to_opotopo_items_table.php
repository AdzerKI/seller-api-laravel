<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opotopo_items', function (Blueprint $table) {
            $table->text('error_text')->nullable();
            $table->json('remarks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('opotopo_items', function (Blueprint $table) {
            $table->dropColumn(['error_text', 'remarks']);
        });
    }
};
