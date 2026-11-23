<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stok_barang', function (Blueprint $table) {
            // Kolom sumber sudah terlanjur dibuat pada percobaan sebelumnya.
            if (!Schema::hasColumn('stok_barang', 'sumber')) {
                $table->string('sumber', 10)->nullable()->after('gudang_id');
            }

            // Buat index pendukung foreign key terlebih dahulu.
            $table->index('barang_id', 'stok_barang_barang_id_index');

            // Ganti unique index lama.
            $table->dropUnique('uniq_barang_gudang');

            $table->unique(
                ['barang_id', 'gudang_id', 'sumber'],
                'uniq_barang_gudang_sumber'
            );
        });

        Schema::table('mutasi_barang', function (Blueprint $table) {
            if (!Schema::hasColumn('mutasi_barang', 'sumber')) {
                $table->string('sumber', 10)->nullable()->after('barang_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mutasi_barang', function (Blueprint $table) {
            $table->dropColumn('sumber');
        });

        Schema::table('stok_barang', function (Blueprint $table) {
            $table->dropUnique('uniq_barang_gudang_sumber');

            $table->unique(
                ['barang_id', 'gudang_id'],
                'uniq_barang_gudang'
            );

            $table->dropIndex('stok_barang_barang_id_index');
            $table->dropColumn('sumber');
        });
    }
};
