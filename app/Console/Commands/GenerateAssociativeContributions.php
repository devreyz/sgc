<?php

namespace App\Console\Commands;

use App\Models\ContributionEnrollment;
use App\Models\ContributionSetting;
use App\Services\AssociativeContributions;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class GenerateAssociativeContributions extends Command
{
    protected $signature = 'contributions:generate';
    protected $description = 'Gera contribuições até o fim do mês nas organizações que ativaram o recurso';

    public function handle(AssociativeContributions $service): int
    {
        if (! Schema::hasTable('contribution_settings')) return self::SUCCESS;
        $through = CarbonImmutable::today('America/Sao_Paulo')->endOfMonth();
        $count = 0;
        foreach (ContributionSetting::withoutGlobalScope('tenant')->where('enabled', true)->cursor() as $setting) {
            if (! $setting->tenant?->active) continue;
            session(['tenant_id' => $setting->tenant_id]);
            try {
                foreach (ContributionEnrollment::forTenant($setting->tenant_id)->whereNull('stopped_at')->cursor() as $enrollment) {
                    $count += $service->generate($enrollment, $through);
                }
            } finally {
                session()->forget('tenant_id');
            }
        }
        $this->info($count.' cobranças geradas.');
        return self::SUCCESS;
    }
}
