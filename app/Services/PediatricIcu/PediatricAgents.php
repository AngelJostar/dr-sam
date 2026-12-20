<?php

namespace App\Services\PediatricIcu;

use App\Models\MedicalUnit;
use App\Models\ProviderRequest;
use App\Support\MixtureAuthorizationPolicy;
use App\Support\OncologyMixtureBoard;
use App\Support\UnitAgentCenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class PediatricAgents
{
    public const CHECKS = [
        'validations' => [
            'nursing' => 'Autorización de enfermería pendiente',
            'pharmacy' => 'Autorización de farmacia pendiente',
        ],
        'quality' => [
            'adjustment' => 'Ajuste abierto',
            'reference' => 'Folio sin registrar',
            'components' => 'Registro de componentes incompleto',
        ],
        'purchases' => [
            'no_date' => 'Sin fecha de entrega',
            'late' => 'Plazo vencido sin entrega registrada',
        ],
    ];

    public function __construct(private PediatricWorkspace $workspace) {}

    public function catalog(MedicalUnit $unit): Collection
    {
        // Only offer local checks for the three relevant agents of this unit.
        $agents = UnitAgentCenter::agents($unit)->keyBy('id');

        return collect(self::CHECKS)->map(function (array $options, string $key) use ($unit, $agents) {
            $settings = data_get($unit->metadata, 'pediatric_icu_agents.'.$key, []);

            return [
                'name' => $agents->get($key)['name'] ?? config('unit_agents.agents.'.$key.'.name'),
                'enabled' => $settings['checks'] ?? array_keys($options),
                'version' => $settings['version'] ?? 1,
            ];
        });
    }

    public function analyze(MedicalUnit $unit, string $key, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $checks = $this->catalog($unit)[$key]['enabled'];
        $query = $this->workspace->orders($unit)
            ->whereBetween('requested_at', [$from->startOfDay(), $to->endOfDay()])
            ->select(['id', 'external_id', 'status', 'required_at', 'payload'])
            ->when(in_array('adjustment', $checks, true), fn ($query) => $query->withExists([
                'interactions as has_adjustment' => fn ($q) => $q->where('type', 'adjustment')->where('status', 'open'),
            ]));

        $count = 0;
        $findings = [];
        $asOf = CarbonImmutable::now();
        foreach ($query->lazyById(200) as $order) {
            $count++;
            $issues = array_filter($checks, fn (string $check) => $this->flagged($order, $check, $asOf));
            if ($issues) {
                // Keep only references and rule identifiers, never a copy of clinical data.
                $findings[] = ['order_id' => $order->id, 'issues' => array_values($issues)];
            }
        }

        return [
            'medical_unit_id' => $unit->id,
            'agent_key' => $key,
            'period_start' => $from,
            'period_end' => $to,
            'orders_count' => $count,
            'findings_count' => count($findings),
            'checks' => $checks,
            'findings' => $findings,
        ];
    }

    private function flagged(ProviderRequest $order, string $check, CarbonImmutable $asOf): bool
    {
        $open = ! in_array($order->status, OncologyMixtureBoard::CLOSED, true);

        return match ($check) {
            'nursing', 'pharmacy' => $open
                && ! MixtureAuthorizationPolicy::usesDirectPediatricDispatch($order->payload, 'npt')
                && MixtureAuthorizationPolicy::status($order->payload['authorizations'] ?? [], $check, 'npt') === 'pending',
            'adjustment' => (bool) $order->has_adjustment,
            'reference' => blank($order->external_id),
            'components' => $this->incompleteRecord(data_get($order->payload, 'clinical_format.products', [])),
            'no_date' => $open && ! $order->required_at,
            'late' => $open && $order->required_at?->isBefore($asOf),
            default => false,
        };
    }

    private function incompleteRecord(mixed $products): bool
    {
        return ! is_array($products) || ! $products || collect($products)->contains(
            fn ($item) => blank(data_get($item, 'name')) || blank(data_get($item, 'unit')) || blank(data_get($item, 'quantity'))
        );
    }
}
