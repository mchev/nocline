<?php

namespace App\Modules\Checks\Http\Requests;

use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Support\CheckRules;
use Illuminate\Foundation\Http\FormRequest;

class CheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $check = $this->route('check');

        return CheckRules::make($this->input('type'), $check instanceof Check ? $check->type : null);
    }

    /**
     * @return array<string, mixed>
     */
    public function checkData(): array
    {
        $data = $this->validated();
        $data['target'] ??= '';

        if (isset($data['credentials']) && ! array_key_exists('clear', $data['credentials'])) {
            $data['credentials'] = array_filter($data['credentials'], fn ($v) => is_string($v) && $v !== '') ?: null;
        }

        return $data;
    }
}
