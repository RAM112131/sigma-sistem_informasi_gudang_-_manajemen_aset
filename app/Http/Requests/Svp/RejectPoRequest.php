<?php

declare(strict_types=1);

namespace App\Http\Requests\Svp;

use App\Models\Pembelian;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class RejectPoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $pembelian = $this->route('pembelian');

        return $this->user() !== null
            && $pembelian instanceof Pembelian
            && Gate::forUser($this->user())->allows('reject', $pembelian);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'alasan_penolakan' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
