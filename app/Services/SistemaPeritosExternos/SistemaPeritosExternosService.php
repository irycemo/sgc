<?php

namespace App\Services\SistemaPeritosExternos;

use App\Services\RemoteApiService;

class SistemaPeritosExternosService extends RemoteApiService
{

    protected function serviceConfigKey(): string
    {
        return 'sistema_peritos_externos';
    }

    public function consultarAvaluo(int $avaluo_spe): array
    {
        return $this->data($this->post('consultar_avaluo', [
            'id' => $avaluo_spe,
        ], 'consultar el avalúo'));
    }

    public function operarAvaluo(int $avaluo_spe, string $entidad_nombre): array
    {
        return $this->post('operar_avaluo', [
            'id'      => $avaluo_spe,
            'entidad' => $entidad_nombre,
        ], 'operar el avalúo');
    }

    public function revertirAvaluo(int $avaluo_spe): array
    {
        return $this->post('revertir_avaluo', [
            'id' => $avaluo_spe,
        ], 'revertir el avalúo');
    }

    public function reactivarAvaluo(int $avaluo_id): array
    {
        return $this->post('reactivar_avaluo', [
            'id' => $avaluo_id,
        ], 'reactivar el avalúo');
    }

    public function generarAvaluoPdf(int $aviso_id): array
    {
        return $this->post('generar_avaluo_pdf', [
            'id' => $aviso_id,
        ], 'generar el pdf del avalúo');
    }

    public function consultarCartografia(int | null $año, int | null $folio, int | null $usuario, int $pagina_actual, int $pagination): array
    {
        return $this->post('consultar_cartografia', [
            'año'        => $año,
            'folio'      => $folio,
            'usuario'    => $usuario,
            'pagina'     => $pagina_actual,
            'pagination' => $pagination,
        ], 'consultar la cartografía');
    }

    public function validarCartografia(int $avaluo_id): array
    {
        return $this->post('validar_cartografia', [
            'id' => $avaluo_id,
        ], 'validar la cartografía');
    }

    public function consultarAvaluosConciliar(int | null $año, int | null $folio, int | null $usuario, int | null $localidad, int | null $oficina, int | null $t_predio, int | null $registro, int $pagina_actual, int $pagination): array
    {
        return $this->post('consultar_avaluos_conciliar', [
            'año'        => $año,
            'folio'      => $folio,
            'usuario'    => $usuario,
            'localidad'  => $localidad,
            'oficina'    => $oficina,
            't_predio'   => $t_predio,
            'registro'   => $registro,
            'pagina'     => $pagina_actual,
            'pagination' => $pagination,
        ], 'consultar los avaluos a conciliar');
    }

    public function conciliarPredio(array $avaluo): array
    {
        return $this->post('conciliar_predio', [
            'id'           => $avaluo['id'],
            'sector'       => $avaluo['sector'],
            'manzana'      => $avaluo['manzana'],
            'predio'       => $avaluo['predio'],
            'edificio'     => $avaluo['edificio'],
            'departamento' => $avaluo['departamento'],
        ], 'conciliar el predio');
    }

    public function hacerRequerimiento(int $avaluo_id, string $usuario_sgc, string $observaciones): array
    {
        return $this->post('hacer_requerimiento', [
            'avaluo_id'   => $avaluo_id,
            'usuario_sgc' => $usuario_sgc,
            'descripcion' => $observaciones,
        ], 'hacer requerimiento al avalúo');
    }

}
