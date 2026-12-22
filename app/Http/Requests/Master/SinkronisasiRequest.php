<?php

namespace App\Http\Requests\Master;

use App\Services\MasterData\Sinkronisasi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Body opsional: {"bagian": ["pengguna", "gedung"]}. */
class SinkronisasiRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'bagian' => ['array'],
            'bagian.*' => ['string', Rule::in(Sinkronisasi::BAGIAN)],
        ];
    }

    /** @return list<string> */
    public function bagian(): array
    {
        /** @var list<string> $bagian */
        $bagian = array_values($this->validated('bagian', Sinkronisasi::BAGIAN));

        return $bagian;
    }
}
