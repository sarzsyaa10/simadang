<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MutasiBarang extends Model
{
    protected $table = 'mutasi_barang';

    protected $fillable = [
        'barang_id',
        'gudang_id',
        'sumber',
        'user_id',
        'tanggal',
        'jam',
        'area',
        'jumlah',
        'keterangan',
        'tujuan',
        'kecamatan',
        'perihal',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    public function barang()
    {
        return $this->belongsTo(Barang::class, 'barang_id')->withTrashed();
    }

    public function gudang()
    {
        return $this->belongsTo(Gudang::class, 'gudang_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public static function catatPenghapusanStok(StokBarang $stok): void
    {
        $jumlah = (int) $stok->jumlah;

        if ($jumlah <= 0) {
            return;
        }

        $sekarang = now();

        static::create([
            'barang_id'  => $stok->barang_id,
            'gudang_id'  => $stok->gudang_id,
           'sumber'     => $stok->sumber,
            'user_id'    => auth()->id(),
            'tanggal'    => $sekarang->toDateString(),
            'jam'        => $sekarang->format('H:i:s'),
            'area'       => 'keluar',
            'jumlah'     => $jumlah,
            'keterangan' => 'Penghapusan data stok',
            'tujuan'     => 'Penghapusan data stok',
            'perihal'    => 'Koreksi data stok',
        ]);
    }

    public function scopeMasuk($query)
    {
        return $query->where('area', 'masuk');
    }

    public function scopeKeluar($query)
    {
        return $query->where('area', 'keluar');
    }
}