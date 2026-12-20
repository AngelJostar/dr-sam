<?php

namespace App\Services\Integrations\Cbta;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CbtaCatalogClient
{
    public function nptCatalog(string $medicalUnitCode, ?string $link = null): array
    {
        return $this->catalog($medicalUnitCode, 'npt', $link);
    }

    public function oncologyCatalog(string $medicalUnitCode): array
    {
        return $this->catalog($medicalUnitCode, 'oncology');
    }

    public function prevalidateMixture(array $payload, ?string $link = null): array
    {
        $client = $this->request($link);
        if (isset($payload['review_context'])) {
            // A review may already have executed when the connection times out.
            $client->retry(1, 0)->timeout(max(75, (int) config('cbta.timeout', 10)));
        }
        $response = $client->post('/api/internal/v1/mixture-requests/prevalidate', $payload);

        $response->throw();

        $data = $response->json('data');

        if (! is_array($data)
            || ! array_key_exists('valid', $data)
            || ! isset($data['catalog_version'], $data['items'], $data['errors'])) {
            throw new RuntimeException('CBTA devolvio un contrato de prevalidacion invalido.');
        }

        return $data;
    }

    public function createMixtureRequest(array $payload, ?string $link = null): array
    {
        $response = $this->request($link)->post('/api/internal/v1/mixture-requests', $payload);
        $response->throw();
        $data = $response->json('data');

        if (! is_array($data) || ! isset($data['request_id'], $data['status'])) {
            throw new RuntimeException('CBTA devolvio un contrato de solicitud invalido.');
        }

        return $data;
    }

    public function mixtureRequest(string $remoteRequestId, ?string $link = null): array
    {
        $response = $this->request($link)->get('/api/internal/v1/mixture-requests/'.rawurlencode($remoteRequestId));
        $response->throw();
        $data = $response->json('data');

        if (! is_array($data) || ! isset($data['request_id'], $data['status'])) {
            throw new RuntimeException('CBTA devolvio un estado de solicitud invalido.');
        }

        return $data;
    }

    public function uploadMixtureDocument(string $remoteRequestId, array $document): array
    {
        $response = $this->request()
            ->attach('document', $document['contents'], $document['name'])
            ->post('/api/internal/v1/mixture-requests/'.rawurlencode($remoteRequestId).'/documents', [
                'type' => $document['type'],
            ]);
        $response->throw();
        $data = $response->json('data');

        if (! is_array($data) || ! isset($data['id'], $data['type'], $data['sha256'])) {
            throw new RuntimeException('CBTA devolvio un contrato de documento invalido.');
        }

        return $data;
    }

    public function downloadMixtureDocument(string $remoteRequestId, int $documentId): array
    {
        $response = $this->request()->get(
            '/api/internal/v1/mixture-requests/'.rawurlencode($remoteRequestId).'/documents/'.$documentId
        );
        $response->throw();

        return [
            'contents' => $response->body(),
            'mime_type' => $response->header('Content-Type') ?: 'application/octet-stream',
        ];
    }

    public function downloadMixtureRemission(string $remoteRequestId): array
    {
        $response = $this->request()->get(
            '/api/internal/v1/mixture-requests/'.rawurlencode($remoteRequestId).'/remission'
        );
        $response->throw();

        return [
            'contents' => $response->body(),
            'mime_type' => $response->header('Content-Type') ?: 'application/pdf',
        ];
    }

    public function nptLink(string $method, string $suffix, array $data = [], bool $admin = false): array
    {
        $client = $this->request(linkCredential: true, linkAdmin: $admin);
        $url = '/api/internal/v1/klini-npt-links'.$suffix;
        $response = $method === 'POST' ? $client->post($url, $data) : $client->get($url, $data);
        $result = $response->throw()->json('data');
        if (! is_array($result)) {
            throw new RuntimeException('MezclasPro no confirmó el vínculo NPT.');
        }

        return $result;
    }

    public function nptQuote(string $id, string $link, ?array $payload = null): array
    {
        $client = $this->request($link);
        $url = '/api/internal/v1/npt-quotes';
        $response = $payload === null ? $client->get($url.'/'.rawurlencode($id)) : $client->post($url, $payload + ['id' => $id]);
        $data = $response->throw()->json('data');
        if (! is_array($data)) {
            throw new RuntimeException('MezclasPro no confirmó la cotización.');
        }

        return $data;
    }

    public function nptQuoteCommercial(string $link, string $action, array $payload = []): array
    {
        $client = $this->request($link);
        $url = '/api/internal/v1/npt-quotes/commercial';
        $response = match ($action) {
            'catalog' => $client->get($url.'/catalog'),
            'preview' => $client->post($url.'/preview', $payload),
            'store' => $client->post($url, $payload),
        };
        $data = $response->throw()->json('data');
        if (! is_array($data)) {
            throw new RuntimeException('MezclasPro no confirmó la cotización.');
        }

        return $data;
    }

    private function catalog(string $medicalUnitCode, string $type, ?string $link = null): array
    {
        $response = $this->request($link)->get(
            '/api/internal/v1/medical-units/'.rawurlencode($medicalUnitCode).'/catalogs/'.$type
        );

        $response->throw();

        $data = $response->json('data');

        if (! is_array($data) || ! isset($data['catalog_version'], $data['items'])) {
            throw new RuntimeException('CBTA devolvio un contrato de catalogo invalido.');
        }

        return $data;
    }

    private function request(?string $link = null, bool $linkCredential = false, bool $linkAdmin = false): PendingRequest
    {
        $baseUrl = rtrim((string) config('cbta.base_url'), '/');
        $scoped = $linkCredential || $link !== null;
        $token = (string) config($linkAdmin ? 'cbta.npt_link_admin_token' : ($scoped ? 'cbta.npt_link_token' : 'cbta.token'));

        if ($baseUrl === '' || $token === '') {
            throw new RuntimeException('La integracion CBTA no esta configurada.');
        }
        if ($scoped && parse_url($baseUrl, PHP_URL_SCHEME) !== 'https'
            && ! (app()->environment('local', 'testing') && parse_url($baseUrl, PHP_URL_SCHEME) === 'http'
                && (app()->environment('testing') || in_array(parse_url($baseUrl, PHP_URL_HOST), ['localhost', '127.0.0.1', '[::1]'], true)))) {
            throw new RuntimeException('La integración NPT requiere HTTPS fuera de desarrollo local.');
        }

        $client = Http::baseUrl($baseUrl)
            ->acceptJson()
            ->withToken($token)
            ->connectTimeout((int) config('cbta.connect_timeout', 3))
            ->timeout((int) config('cbta.timeout', 10))
            ->retry(2, 200, throw: false);
        if ($scoped) {
            $client->withoutRedirecting();
        }

        return $link === null ? $client : $client->withHeaders(['X-Klini-Npt-Link' => $link]);
    }
}
