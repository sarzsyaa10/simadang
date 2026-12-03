<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Permohonan bantuan hanya mencatat KEBUTUHAN barang, bukan menambah
 * master barang / stok. Karena itu detail permohonan menyimpan nama
 * barang sendiri (teks), dan barang_id menjadi opsional (hanya terisi
 * bila nama cocok dengan barang yang sudah ada di master).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permohonan_bantuan_detail', function (Blueprint $table) {
            $table->string('nama_barang', 150)->nullable()->after('barang_id');
        });

        Schema::table('permohonan_bantuan_detail', function (Blueprint $table) {
            $table->unsignedBigInteger('barang_id')->nullable()->change();
        });

        // Isi nama_barang untuk data lama agar tetap tampil.
        DB::statement(
            'UPDATE permohonan_bantuan_detail d
             JOIN barang b ON b.id = d.barang_id
             SET d.nama_barang = b.nama_barang'
        );
    }

    public function down(): void
    {
        Schema::table('permohonan_bantuan_detail', function (Blueprint $table) {
            $table->dropColumn('nama_barang');
        });

        // barang_id sengaja tidak dikembalikan ke NOT NULL karena
        // baris tanpa barang_id mungkin sudah ada.
    }
};
