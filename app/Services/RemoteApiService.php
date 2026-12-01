<?php

namespace App\Services;

use App\Exceptions\GeneralException;
use GuzzleHttp\Exception\ConnectException as GuzzleConnectException;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

abstract class RemoteApiService
{

    abstract protected function serviceConfigKey(): string;

    protected function post(string $endpointKey, array $params, string $accion): array
    {

        $configKey = $this->serviceConfigKey();

        $token    = config("services.{$configKey}.token");
        $endpoint = config("services.{$configKey}.{$endpointKey}");

        if (empty($token) || empty($endpoint)) {

            throw new GeneralException("El servicio remoto ({$configKey}) no está configurado: falta token o endpoint.");

        }

        try {

            $response = Http::withToken($token)
                ->accept('application/json')
                ->asForm()
                ->timeout(30)
                ->connectTimeout(10)
                ->retry(
                    2,
                    200,
                    static fn ($exception) => $exception instanceof GuzzleConnectException,
                    throw: false
                )
                ->post($endpoint, $params);

        } catch (ConnectionException | TransferException $e) {

            Log::error(
                "No se pudo contactar al servicio remoto al {$accion}.",
                [
                    'endpoint' => $endpoint,
                    'error'    => $e->getMessage(),
                ]
            );

            throw new GeneralException('No fue posible contactar al servicio remoto.', previous: $e);
        }

        $body = $response->json();

        if ($response->failed()) {

            Log::error(
                "Error al {$accion} en el servicio remoto.",
                [
                    'endpoint' => $endpoint,
                    'status'   => $response->status(),
                    'body'     => $response->body(),
                ]
            );

            throw new GeneralException(
                is_array($body) && isset($body['error'])
                    ? $body['error']
                    : "Error al {$accion}. (HTTP {$response->status()})"
            );
        }

        if (! is_array($body)) {

            Log::error(
                "Respuesta no JSON al {$accion} en el servicio remoto.",
                [
                    'endpoint' => $endpoint,
                    'status'   => $response->status(),
                    'body'     => $response->body(),
                ]
            );

            throw new GeneralException('El servicio remoto devolvió una respuesta inválida.');
        }

        return $body;

    }

    protected function data(array $body): mixed
    {

        if (! array_key_exists('data', $body)) {

            throw new GeneralException('El servicio remoto no devolvió la clave "data".');

        }

        return $body['data'];

    }

}
