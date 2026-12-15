<?php

namespace App\Services\Asignacion;

use App\Models\User;
use App\Exceptions\GeneralException;

class AsignacionExpedientes{

    public function obtenerUsuariosValuadores():int
    {

        $usuarios =  User::withCount('expedientes')
                            ->where('estado', 'activo')
                            ->where('oficina_id', 53)
                            ->where('area', 'Departamento de Valuación')
                            ->first();

        if(! $usuarios->count()){

            throw new GeneralException('No se encontraron usuarios de para asignar el expediente.');

        }else{

            $usuario_menos_expedientes = $usuarios->sortby(('expedientes_count'))->first();

            return $usuario_menos_expedientes->id;

        }

    }

}
