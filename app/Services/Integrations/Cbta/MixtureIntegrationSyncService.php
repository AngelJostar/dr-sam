<?php

namespace App\Services\Integrations\Cbta;

use App\Models\MixtureIntegration;
use App\Models\ProviderRequest;
use App\Models\ProviderRequestStatusEvent;
use App\Support\MixtureAuthorizationPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MixtureIntegrationSyncService
{
    public function __construct(private CbtaCatalogClient $client)
    {
    }

    public function sync(MixtureIntegration $integration): bool
    {
        $integration->loadMissing('providerRequest.patient', 'providerRequest.medicalUnit');

        $request = $integration->providerRequest;
        $pediatric = data_get($request?->payload, 'source') === 'pediatric_icu';
        $nptLink = data_get($integration->metadata, 'npt_link_id');
        $direct = $request && MixtureAuthorizationPolicy::usesDirectPediatricDispatch($request->payload ?? [], $request->request_type);
        if (! $integration->cbta_request_id && $pediatric
            && ($integration->sync_status === 'cancelled'
                || in_array($request->status, ['cancelled', 'rejected', 'delivered', 'completed'], true)
                || data_get($request->payload, 'adjustment_hold'))) {
            return true;
        }

        if (! $integration->cbta_request_id && ! $direct && ! $this->hasRequiredAuthorizations($integration)) {
            $integration->update([
                'sync_status' => 'awaiting_authorizations',
                'last_error' => null,
                'sync_attempts' => 0,
                'next_retry_at' => null,
            ]);

            return true;
        }

        try {
            if (! $integration->cbta_request_id) {
                if ($direct) {
                    $review = data_get($integration->metadata, 'assisted_review', []);
                    $status = $review['status'] ?? null;
                    $cleared = $status === 'no_blockers' || ($status === 'advisory'
                        && data_get($integration->metadata, 'assisted_review_acknowledged') === true);
                    if (data_get($request->payload, 'clinical_format.pediatric_rules_required') !== true
                        || data_get($integration->metadata, 'prevalidation_valid') !== true
                        || ($review['agent_completed'] ?? null) !== true
                        || ! $cleared) {
                        throw new \RuntimeException('Falta una revisión vigente de MezclasPro para el envío directo.');
                    }
                }
                if ($pediatric && (! $request->medicalUnit?->nptExternalCode()
                    || $request->medicalUnit->nptExternalCode() !== data_get($integration->metadata, 'medical_unit_code')
                    || $request->medicalUnit->nptLinkId() !== $nptLink)) {
                    throw new \RuntimeException('La vinculación del hospital cambió desde la captura de la solicitud.');
                }
                $this->prevalidateBeforeCreation($integration);
                $integration->refresh();
            }

            $remote = $integration->cbta_request_id
                ? $this->client->mixtureRequest($integration->cbta_request_id, $nptLink)
                : $this->client->createMixtureRequest($this->payload($integration), $nptLink);
            $remote = $this->syncAttachment($integration, $remote);
            $remoteHasError = ($remote['has_error'] ?? false)
                || in_array($remote['status'] ?? null, ['materialization_failed', 'rejected', 'cancelled'], true);
            $remoteMessage = filled($remote['status_message'] ?? null)
                ? mb_substr((string) $remote['status_message'], 0, 4000)
                : (filled($remote['last_error'] ?? null) ? mb_substr((string) $remote['last_error'], 0, 4000) : null);

            DB::transaction(function () use ($integration, $remote, $remoteHasError, $remoteMessage): void {
                $integration->update([
                    'cbta_request_id' => $remote['request_id'],
                    'remote_status' => $remote['status'],
                    'sync_status' => 'synced',
                    'catalog_version' => $remote['catalog_version'] ?? $integration->catalog_version,
                    'last_error' => $remoteHasError ? ($remoteMessage ?: 'CBTA reportó un error durante el procesamiento de la solicitud.') : null,
                    'last_synced_at' => now(),
                    'sync_attempts' => 0,
                    'next_retry_at' => null,
                    'metadata' => array_merge($integration->metadata ?? [], [
                        'remote_status_details' => $remote['status_details'] ?? null,
                        'remote_status_checked_at' => $remote['status_checked_at'] ?? null,
                        'remote_integration_stage' => $remote['integration_stage'] ?? null,
                        'remote_status_message' => $remoteMessage,
                        'remote_has_error' => $remoteHasError,
                        'remote_remission' => $remote['remission'] ?? null,
                        'remote_documents' => $remote['documents'] ?? [],
                    ]),
                ]);

                $this->applyRemoteDocuments($integration, $remote);
                $this->applyProviderStatus($integration, $remote['status'], $remoteMessage);
                $this->applyCentralAdjustment($integration, data_get($remote, 'status_details.adjustment_pending'));
            });

            return true;
        } catch (Throwable $exception) {
            $attempts = (int) $integration->sync_attempts + 1;
            $maxDelay = max(1, (int) config('cbta.max_retry_delay_minutes', 60));
            $delay = min($maxDelay, (int) 2 ** max(0, $attempts - 1));
            $integration->update([
                'sync_status' => 'failed',
                'last_error' => mb_substr($exception->getMessage(), 0, 4000),
                'last_synced_at' => now(),
                'sync_attempts' => $attempts,
                'next_retry_at' => $attempts >= (int) config('cbta.max_sync_attempts', 10)
                    ? null
                    : now()->addMinutes($delay),
            ]);

            return false;
        }
    }

    public function hasRequiredAuthorizations(MixtureIntegration $integration): bool
    {
        $request = $integration->providerRequest;
        if (! $request) {
            return false;
        }

        return MixtureAuthorizationPolicy::allApproved($request->payload ?? [], $request->request_type);
    }

    private function prevalidateBeforeCreation(MixtureIntegration $integration): void
    {
        $request = $integration->providerRequest;
        $payload = $request?->payload ?? [];
        $prevalidationPayload = [
            'medical_unit_code' => $this->externalCode($integration),
            'catalog_type' => $integration->metadata['catalog_type'] ?? null,
            'catalog_version' => $integration->catalog_version,
            'items' => $payload['integration_items'] ?? [],
        ];
        $requiresRules = data_get($payload, 'clinical_format.pediatric_rules_required') === true;
        if ($requiresRules) {
            $prevalidationPayload['pediatric_format'] = \Illuminate\Support\Arr::only(
                $payload['clinical_format'], \App\Services\PediatricIcu\NutritionCatalog::RULE_FIELDS,
            );
        }

        $result = $this->client->prevalidateMixture($prevalidationPayload, data_get($integration->metadata, 'npt_link_id'));
        if (! $result['valid']) {
            $message = collect($result['errors'] ?? [])->pluck('message')->filter()->unique()->join(' ');

            throw new \RuntimeException($message ?: 'Mezclas rechazo la prevalidacion final antes de crear la solicitud.');
        }
        $nptMode = data_get($prevalidationPayload, 'pediatric_format.npt_mode');
        if ($requiresRules && (data_get($result, 'clinical_rules.evaluated') !== true
            || ($nptMode !== null && data_get($result, 'clinical_rules.npt_mode') !== $nptMode))) {
            throw new \RuntimeException('MezclasPro no confirmó la evaluación final del tipo de NPT seleccionado.');
        }
        if ($request && MixtureAuthorizationPolicy::usesDirectPediatricDispatch($payload, $request->request_type)
            && \App\Services\PediatricIcu\NutritionCatalog::ruleAdvisories($result)
                != data_get($integration->metadata, 'assisted_review.rule_advisories', [])) {
            throw new \RuntimeException('Las advertencias de MezclasPro cambiaron después de la revisión. El envío no fue confirmado.');
        }

        $integration->update([
            'sync_status' => 'prevalidated',
            'catalog_version' => $result['catalog_version'],
            'payload_hash' => hash('sha256', json_encode($prevalidationPayload, JSON_THROW_ON_ERROR)),
            'metadata' => array_merge($integration->metadata ?? [], [
                'final_prevalidation_at' => now()->toIso8601String(),
                'final_prevalidation_valid' => true,
                ...($requiresRules ? ['clinical_rule_findings' => data_get($result, 'clinical_rules.findings', [])] : []),
            ]),
        ]);
    }

    private function syncAttachment(MixtureIntegration $integration, array $remote): array
    {
        $attachment = data_get($integration->providerRequest?->payload, 'attachment');
        if (! $attachment || empty($attachment['path'])) {
            return $remote;
        }

        $disk = $attachment['disk'] ?? 'local';
        if (! Storage::disk($disk)->exists($attachment['path'])) {
            throw new \RuntimeException('El documento local de autorizacion ya no esta disponible.');
        }

        $knownHashes = collect($remote['documents'] ?? [])->pluck('sha256')->filter();
        $contents = Storage::disk($disk)->get($attachment['path']);
        $sha256 = hash('sha256', $contents);
        if ($knownHashes->contains($sha256)) {
            return $remote;
        }

        $document = $this->client->uploadMixtureDocument($remote['request_id'], [
            'type' => $attachment['type'] ?? 'authorization',
            'name' => $attachment['original_name'] ?? basename($attachment['path']),
            'contents' => $contents,
        ]);
        $remote['documents'] = collect($remote['documents'] ?? [])->push($document)->values()->all();

        return $remote;
    }

    /** "En ajuste" llega como marca aparte: no cambia el estado de la solicitud. */
    private function applyCentralAdjustment(MixtureIntegration $integration, mixed $pending): void
    {
        if ($pending === null || ! $integration->provider_request_id) {
            return;
        }
        $request = ProviderRequest::query()->lockForUpdate()->find($integration->provider_request_id);
        if (! $request || (bool) data_get($request->payload, 'central_adjustment') === (bool) $pending) {
            return;
        }

        $request->update(['payload' => array_merge($request->payload ?? [], ['central_adjustment' => (bool) $pending])]);
    }

    private function applyProviderStatus(MixtureIntegration $integration, string $remoteStatus, ?string $remoteMessage = null): void
    {
        $status = match ($remoteStatus) {
            'pending', 'received', 'materialized' => 'requested',
            'authorized' => 'accepted',
            'dispensed' => 'dispensed',
            'preparing' => 'preparing',
            'ready' => 'ready',
            'in_route' => 'in_route',
            'delivered' => 'delivered',
            'cancelled' => 'cancelled',
            'rejected' => 'rejected',
            default => null,
        };
        $requestId = $integration->provider_request_id;

        if (! $status || ! $requestId) {
            return;
        }

        // El webhook y la conciliacion programada pueden llegar al mismo tiempo.
        // El bloqueo evita guardar dos eventos para una sola transicion remota.
        $request = ProviderRequest::query()->lockForUpdate()->find($requestId);
        if (! $request || $request->status === $status) {
            return;
        }

        $request->update(['status' => $status]);
        ProviderRequestStatusEvent::query()->create([
            'provider_request_id' => $request->id,
            'status' => $status,
            'actor' => 'cbta.integration',
            'notes' => $remoteMessage ?: 'Estado conciliado automáticamente desde CBTA.',
            'occurred_at' => now(),
            'metadata' => ['remote_status' => $remoteStatus],
        ]);
    }

    private function applyRemoteDocuments(MixtureIntegration $integration, array $remote): void
    {
        $request = $integration->providerRequest;
        if (! $request) {
            return;
        }

        $payload = $request->payload ?? [];
        $payload['cbta'] = array_merge($payload['cbta'] ?? [], [
            'remission' => $remote['remission'] ?? null,
            'documents' => $remote['documents'] ?? [],
            'status_checked_at' => $remote['status_checked_at'] ?? null,
        ]);
        $request->update(['payload' => $payload]);
    }

    public function payload(MixtureIntegration $integration): array
    {
        $request = $integration->providerRequest;
        $payload = $request->payload ?? [];

        return [
            'local_external_id' => $integration->local_external_id,
            'external_id' => $request->external_id,
            'medical_unit_code' => $this->externalCode($integration),
            'catalog_type' => $integration->metadata['catalog_type'],
            'catalog_version' => $integration->catalog_version,
            'patient' => [
                'external_id' => $request->patient?->platform_number
                    ?: (data_get($payload, 'source') === 'pediatric_icu' && $request->patient
                        ? 'DRSAM-PATIENT-'.$request->patient->id
                        : null),
                'name' => $request->patient?->full_name,
            ],
            'clinical' => [
                'service' => $payload['service'] ?? null,
                'diagnosis' => $payload['diagnosis'] ?? null,
                'notes' => $payload['notes'] ?? null,
                'priority' => $payload['priority'] ?? 'routine',
                'required_at' => $request->required_at?->toIso8601String(),
                'format' => $payload['clinical_format'] ?? [],
                'doctor' => $payload['doctor'] ?? null,
            ],
            'items' => $payload['integration_items'] ?? [],
            'documents' => collect([$payload['attachment'] ?? null])
                ->filter()
                ->map(fn ($attachment) => [
                    'type' => $attachment['type'] ?? 'authorization',
                    'name' => $attachment['original_name'] ?? 'Documento de autorizacion',
                    'mime_type' => $attachment['mime'] ?? null,
                    'size' => $attachment['size'] ?? null,
                ])
                ->values()
                ->all(),
        ];
    }

    private function externalCode(MixtureIntegration $integration): ?string
    {
        $unit = $integration->providerRequest?->medicalUnit;
        return data_get($integration->metadata, 'npt_link_id') ? $unit?->nptExternalCode() : $unit?->cbta_external_code;
    }
}
