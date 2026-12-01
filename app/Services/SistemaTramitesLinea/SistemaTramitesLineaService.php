<?php

namespace App\Services\SistemaTramitesLinea;

use App\Services\RemoteApiService;

class SistemaTramitesLineaService extends RemoteApiService
{
    protected function serviceConfigKey(): string
    {
        return 'sistema_tramites_en_linea';
    }

    public function consultarAviso(int $aviso_stl): array
    {
        return $this->data($this->post('consultar_aviso', [
            'id' => $aviso_stl,
        ], 'consultar el aviso'));
    }

    public function consultarAviso2(int $aviso_stl): array
    {
        return $this->data($this->post('consultar_aviso_2', [
            'id' => $aviso_stl,
        ], 'consultar el aviso (endpoint 2)'));
    }

    public function consultarAvisoConFolio(int $año, int $folio, int $usuario): array
    {
        return $this->data($this->post('consultar_aviso_con_folio', [
            'año'     => $año,
            'folio'   => $folio,
            'usuario' => $usuario,
        ], 'consultar el aviso por folio'));
    }

    public function autorizarAviso(int $aviso_stl, string | null $obseraciones = null): array
    {
        return $this->post('autorizar_aviso', [
            'id'            => $aviso_stl,
            'observaciones' => $obseraciones,
        ], 'autorizar el aviso');
    }

    public function operarAviso(int $aviso_stl): array
    {
        return $this->post('operar_aviso', [
            'id' => $aviso_stl,
        ], 'operar el aviso');
    }

    public function rechazarAviso(int $aviso_stl, string $observaciones): array
    {
        return $this->post('rechazar_aviso', [
            'id'            => $aviso_stl,
            'observaciones' => $observaciones,
        ], 'rechazar el aviso');
    }

    public function revertirAviso(int $aviso_stl, string | null $observaciones): array
    {
        return $this->post('revertir_aviso', [
            'id'            => $aviso_stl,
            'observaciones' => $observaciones,
        ], 'revertir el aviso');
    }

    public function revertirRechazo(int $aviso_stl, string | null $observaciones): array
    {
        return $this->post('revertir_rechazo', [
            'id'            => $aviso_stl,
            'observaciones' => $observaciones,
        ], 'revertir el rechazo del aviso');
    }

    public function revertirAutorizado(int $aviso_stl, string | null $observaciones): array
    {
        return $this->post('revertir_autorizado', [
            'id'            => $aviso_stl,
            'observaciones' => $observaciones,
        ], 'revertir el aviso autorizado');
    }

    public function reactivarAviso(int $avaluo_id): array
    {
        return $this->post('reactivar_aviso', [
            'id' => $avaluo_id,
        ], 'reactivar el aviso');
    }

    public function corregirOperacion(int $aviso_id): array
    {
        return $this->post('corregir_operacion', [
            'id' => $aviso_id,
        ], 'corregir la operación del aviso');
    }

    public function corregirAutorizacion(int $aviso_id): array
    {
        return $this->post('corregir_autorizacion', [
            'id' => $aviso_id,
        ], 'corregir la autorización del aviso');
    }

    public function generarAvisoPdf(int $aviso_id): array
    {
        return $this->post('generar_aviso_pdf', [
            'id' => $aviso_id,
        ], 'generar el pdf del aviso');
    }

}
