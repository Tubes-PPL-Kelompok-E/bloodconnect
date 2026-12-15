<?php

namespace App\Http\Requests;

use App\Models\PermintaanDarah;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePermintaanDarahRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('petugas_rs') ?? false;
    }

    public function rules(): array
    {
        $punyaRs = $this->user()?->instansiRs() !== null;

        return [
            'nama_rs'        => [$punyaRs ? 'nullable' : 'required', 'string', 'max:150'],
            'golongan'       => ['required', Rule::in(PermintaanDarah::GOLONGAN)],
            'rhesus'         => ['required', Rule::in(array_keys(PermintaanDarah::RHESUS))],
            'komponen'       => ['required', Rule::in(array_keys(PermintaanDarah::KOMPONEN))],
            'jumlah_diminta' => ['required', 'integer', 'min:1', 'max:100'],
            'urgensi'        => ['required', Rule::in(array_keys(PermintaanDarah::URGENSI))],
            'nama_pasien'    => ['nullable', 'string', 'max:120'],
            'diagnosa'       => ['nullable', 'string', 'max:255'],
            'catatan_rs'     => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama_rs.required'        => 'Nama rumah sakit wajib diisi.',
            'golongan.required'       => 'Golongan darah wajib dipilih.',
            'golongan.in'             => 'Golongan darah tidak valid.',
            'rhesus.required'         => 'Rhesus wajib dipilih.',
            'rhesus.in'               => 'Rhesus tidak valid.',
            'komponen.required'       => 'Komponen darah wajib dipilih.',
            'komponen.in'             => 'Komponen darah tidak valid.',
            'jumlah_diminta.required' => 'Jumlah kantong wajib diisi.',
            'jumlah_diminta.integer'  => 'Jumlah kantong harus berupa angka bulat.',
            'jumlah_diminta.min'      => 'Jumlah permintaan minimal 1 kantong.',
            'jumlah_diminta.max'      => 'Jumlah permintaan maksimal 100 kantong per pengajuan.',
            'urgensi.required'        => 'Tingkat urgensi wajib dipilih.',
            'urgensi.in'              => 'Tingkat urgensi tidak valid.',
        ];
    }
}
