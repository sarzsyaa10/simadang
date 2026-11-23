<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mutasi_barang', function (Blueprint $table) {
            $table->string('tujuan', 150)->nullable();
            $table->string('kecamatan', 100)->nullable();
            $table->string('perihal', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mutasi_barang', function (Blueprint $table) {
            $table->dropColumn([
                'tujuan',
                'kecamatan',
                'perihal',
            ]);
        });
    }
};