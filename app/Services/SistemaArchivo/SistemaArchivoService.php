<?php

namespace App\Services\SistemaArchivo;

use App\Services\RemoteApiService;

class SistemaArchivoService extends RemoteApiService{

    protected function serviceConfigKey(): string
    {
        return 'sistema_archivo';
    }

    public function crearSolicitud($localidad, $oficina, $tipo_predio, $numero_registro, $solicitante): array
    {
        return $this->post('crear_solicitud', [
            'localidad'       => $localidad,
            'oficina'         => $oficina,
            'tipo_predio'     => $tipo_predio,
            'numero_registro' => $numero_registro,
            'solicitante'     => $solicitante,
        ], 'crear la solicitud de archivo');
    }

}
