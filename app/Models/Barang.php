<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Barang extends Model
{
    use SoftDeletes;

    protected $table = 'barang';

    protected $fillable = [
        'nama_barang',
        'kategori',
        'satuan',
        'foto',
        'deskripsi',
    ];

    public function stokBarang()
    {
        return $this->hasMany(StokBarang::class, 'barang_id');
    }

    public function mutasiBarang()
    {
        return $this->hasMany(MutasiBarang::class, 'barang_id');
    }

    public function getTotalStokAttribute()
    {
        return $this->stokBarang()->sum('jumlah');
    }

    public function getFotoUrlAttribute()
    {
        return $this->foto ? route('media.show', $this->foto) : null;
    }

    public function scopeLogistik($query)
    {
        return $query->where('kategori', 'logistik_non_permakanan');
    }

    public function scopePeralatan($query)
    {
        return $query->where('kategori', 'peralatan');
    }
}