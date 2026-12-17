<?php

namespace App\Modules\Metrics\Http\Requests;

use App\Modules\Hosts\Support\HostMetadataRules;
use Illuminate\Foundation\Http\FormRequest;

class IngestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'window_sec' => ['nullable', 'integer', 'min:1', 'max:600'],
            'agent_version' => ['nullable', 'string', 'max:32'],
            'metrics' => ['required', 'array', 'min:1', 'max:64'],
            'metrics.*.key' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_.]+$/'],
            'metrics.*.avg' => ['required', 'numeric'],
            'metrics.*.min' => ['nullable', 'numeric'],
            'metrics.*.max' => ['nullable', 'numeric'],
            'metrics.*.p95' => ['nullable', 'numeric'],
            ...HostMetadataRules::rules(),
            'health' => ['nullable', 'array'],
            'health.cpu_cores' => ['nullable', 'integer', 'min:1', 'max:4096'],
            'health.uptime_sec' => ['nullable', 'integer', 'min:0'],
            'health.services' => ['nullable', 'array', 'max:200'],
            'health.services.*.name' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9@._:\\-]+$/'],
            'health.services.*.state' => ['required', 'string', 'max:32'],
            'health.services.*.sub' => ['nullable', 'string', 'max:32'],
            'health.containers' => ['nullable', 'array', 'max:300'],
            'health.containers.*.name' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9._-]+$/'],
            'health.containers.*.state' => ['required', 'string', 'max:32'],
            'health.containers.*.health' => ['nullable', 'string', 'max:32'],
            'health.containers.*.image' => ['nullable', 'string', 'max:255'],
            'health.disks' => ['nullable', 'array', 'max:64'],
            'health.disks.*.mount' => ['required', 'string', 'max:255'],
            'health.disks.*.fs' => ['nullable', 'string', 'max:32'],
            'health.disks.*.used_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'health.disks.*.used_bytes' => ['nullable', 'integer', 'min:0'],
            'health.disks.*.total_bytes' => ['nullable', 'integer', 'min:0'],
            'health.disks.*.inodes_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'health.top_processes' => ['nullable', 'array'],
            'health.top_processes.at' => ['nullable', 'date'],
            'health.top_processes.reason' => ['nullable', 'string', 'in:cpu,mem'],
            'health.top_processes.cpu' => ['nullable', 'array', 'max:10'],
            'health.top_processes.mem' => ['nullable', 'array', 'max:10'],
            'health.top_processes.*.*.pid' => ['nullable', 'integer', 'min:0'],
            'health.top_processes.*.*.name' => ['nullable', 'string', 'max:64'],
            'health.top_processes.*.*.cpu_pct' => ['nullable', 'numeric', 'min:0'],
            'health.top_processes.*.*.mem_bytes' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
