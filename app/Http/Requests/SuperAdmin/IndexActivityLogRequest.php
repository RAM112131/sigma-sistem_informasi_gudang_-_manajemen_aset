<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Validation\Validator;

final class IndexActivityLogRequest extends SuperAdminRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'action' => ['nullable', 'string', 'max:50'],
            'search' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $from = $this->input('date_from');
                $to = $this->input('date_to');

                if (is_string($from) && is_string($to) && $from > $to) {
                    $validator->errors()->add('date_to', 'Tanggal akhir harus sama atau setelah tanggal awal.');
                }
            },
        ];
    }
}
