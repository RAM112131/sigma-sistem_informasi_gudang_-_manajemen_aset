<?php

declare(strict_types=1);

namespace App\Http\Requests\Svp;

use App\Models\Pembelian;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ApprovePoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $pembelian = $this->route('pembelian');

        return $this->user() !== null
            && $pembelian instanceof Pembelian
            && Gate::forUser($this->user())->allows('approve', $pembelian);
    }

    
    public function rules(): array
    {
        return [
            'catatan_approval' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }

    
    public function messages(): array
    {
        return [
            'catatan_approval.required' => 'Catatan keputusan persetujuan wajib diisi sesuai kebijakan PRD.',
            'catatan_approval.min' => 'Catatan keputusan minimal 3 karakter.',
        ];
    }
}
