<?php

namespace App\Services\Tramites;

use App\Exceptions\GeneralException;
use App\Models\Predio;
use App\Models\Tramite;
use App\Services\SAP\SapService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class TramiteService{

    public $tramite;
    public $orden_de_pago;
    public $linea;

    public function __construct(Tramite $tramite)
    {

        $this->tramite = $tramite;

    }

    public function crear(array | null $predios = null):Tramite
    {

        $this->tramite->estado = 'nuevo';
        $this->tramite->año = now()->format('Y');
        $this->tramite->usuario = auth()->user()->clave;
        $this->tramite->creado_por = auth()->id();
        $this->tramite->folio = (Tramite::where('año', $this->tramite->año)->where('usuario', auth()->user()->clave)->max('folio') ?? 0) + 1;
        $this->tramite->oficina_id = auth()->user()->oficina_id;

        $this->procesarLineaCaptura();

        $this->tramite->monto = round($this->tramite->monto);

        $this->tramite->save();

        if($this->tramite->solicitante == 'Oficialia de partes' || $this->tramite->nombre_solicitante === 'Secretaría de Desarrollo Urbano y Movilidad'){

            $this->tramite->update([
                'estado' => 'pagado',
                'fecha_pago' => now(),
            ]);

        }

        if($predios && count($predios) > 0){

            foreach($predios as $predio){

                if(! in_array(auth()->user()->clave, [1, 15, 16, 8])){

                    if(isset($predio['sector'])){

                        if(in_array($predio['sector'], [88, 99])) {

                            throw new GeneralException("El predio " . $predio['localidad'] . "-" . $predio['oficina'] . "-" . $predio['tipo_predio'] . "-" . $predio['numero_registro'] . " se encuentra en sector 88 0 99 es necesario conciliarlo, comuníquese al departamento de cartografía.");

                        }

                    }elseif(isset($predio['id'])){

                        $predio = Predio::find($predio['id']);

                        if(in_array($predio->sector, [88, 99])) {

                            throw new GeneralException("El predio " . $predio['localidad'] . "-" . $predio['oficina'] . "-" . $predio['tipo_predio'] . "-" . $predio['numero_registro'] . " se encuentra en sector 88 0 99 es necesario conciliarlo.");

                        }

                    }

                }

                $this->tramite->predios()->attach($predio['id']);

            }

        }

        return $this->tramite;

    }

    public function calcularFechaEntrega()
    {

        if(in_array($this->tramite->servicio->clave_ingreso, ['D774', 'DM32'])){

            $actual = now();

            return $actual->toDateString();

        }elseif($this->tramite->servicio->nombre == 'Certificado de historia catastral'){

            $actual = $this->tramite->fecha_pago;

            for ($i=0; $i < 9; $i++) {

                $actual->addDays(1);

                while($actual->isWeekend()){

                    $actual->addDay();

                }

            }

            return $actual->toDateString();

        }elseif($this->tramite->tipo_servicio == 'ordinario'){

            $actual = $this->tramite->fecha_pago;

            for ($i=0; $i < 2; $i++) {

                $actual->addDays(1);

                while($actual->isWeekend()){

                    $actual->addDay();

                }

            }

            return $actual->toDateString();

        }

    }

    public function procesarLineaCaptura():void
    {

        if($this->tramite->solicitante == 'Oficialia de partes' || $this->tramite->tipo_tramite == 'exento'){

            $this->tramite->estado = 'pagado';
            $this->tramite->fecha_vencimiento = now()->toDateString();
            $this->tramite->fecha_entrega = now()->toDateString();

            return;

        }

        $array = (new SapService($this->tramite))->generarLineaDeCaptura();

        $this->tramite->orden_de_pago = $array['ES_OPAG']['NRO_ORD_PAGO'];
        $this->tramite->linea_de_captura = $array['ES_OPAG']['LINEA_CAPTURA'];
        $this->tramite->fecha_vencimiento = $this->convertirFecha($array['ES_OPAG']['FECHA_VENCIMIENTO']);

        /* $this->oxxo_cod = $array['SOAPBody']['ns0MT_ServGralLC_PI_Receiver']['TB_CONV_BANCARIOS'];

        $this->oxxo_conv = $array['SOAPBody']['ns0MT_ServGralLC_PI_Receiver']['TB_CONV_BANCARIOS'][1]['COD_CONVENIO']; */

    }

    public function convertirFecha($fecha):string
    {

        if(Str::length($fecha) == 10) return $fecha;

        return Str::substr($fecha, 0, 4) . '-' . Str::substr($fecha, 4, 2) . '-' . Str::substr($fecha, 6, 2);

    }

    public function procesarPago():void
    {

        $array = (new SapService($this->tramite))->validarLineaDeCaptura();

        if(isset($array['fechaPago'])){

            $this->tramite->update([
                'estado' => 'pagado',
                'fecha_pago' => $array['fechaPago'],
                'documento_de_pago' => $array['reciboSap'],
            ]);

        }else{

            $this->tramite->update([
                'estado' => 'pagado',
                'fecha_pago' => $this->convertirFecha($array['FEC_PAGO']),
                'documento_de_pago' => $array['DOC_PAGO'],
            ]);

        }

        if($this->tramite->usuario == 11){

            Cache::forget('estadisticas_tramites_en_linea_' . $this->tramite->usuario_tramites_linea_id);

        }

        $this->tramite->fecha_entrega = $this->calcularFechaEntrega();

        $this->tramite->save();

        if($this->tramite->servicio->nombre === 'Complemento'){

            if(in_array($this->tramite->ligadoA->servicio->clave_ingreso, ['DM32', 'DM31'])){

                $this->tramite->ligadoA->update(['fecha_entrega' => now()->subDay()]);

            }elseif(in_array($this->tramite->ligadoA->servicio->categoria->nombre, ['Inspecciones Oculares', 'Desglose de predios y valuación'])){

                $this->tramite->ligadoA->update(['cantidad' => $this->tramite->cantidad + $this->tramite->ligadoA->cantidad]);

            }elseif(in_array($this->tramite->ligadoA->servicio->clave_ingreso, ['D924', 'D925', 'D926'])){

                if(isset($array['fechaPago'])){

                    $this->tramite->ligadoA->update([
                        'estado' => 'pagado',
                        'fecha_pago' => $array['fechaPago'],
                        'documento_de_pago' => $array['reciboSap'],
                        'linea_de_captura' => $this->tramite->linea_de_captura,
                        'orden_de_pago' => $this->tramite->orden_de_pago,
                    ]);

                }else{

                    $this->tramite->ligadoA->update([
                        'estado' => 'pagado',
                        'fecha_pago' => $this->convertirFecha($array['FEC_PAGO']),
                        'documento_de_pago' => $array['DOC_PAGO'],
                        'linea_de_captura' => $this->tramite->linea_de_captura,
                        'orden_de_pago' => $this->tramite->orden_de_pago,
                    ]);

                }

            }

        }

    }

    public function procesarPago2():void
    {

        $array = (new SapService($this->tramite))->validarLineaDeCapturaAnterior();

        $this->tramite->update([
            'estado' => 'pagado',
            'fecha_pago' => $array['FEC_PAGO'],
            'documento_de_pago' => $array['DOC_PAGO'],
        ]);

        if($this->tramite->usuario == 11){

            Cache::forget('estadisticas_tramites_en_linea_' . $this->tramite->usuario_tramites_linea_id);

        }

        $this->tramite->fecha_entrega = $this->calcularFechaEntrega();

        $this->tramite->save();

        if($this->tramite->servicio->nombre === 'Complemento'){

            if(in_array($this->tramite->ligadoA->servicio->clave_ingreso, ['DM32', 'DM31'])){

                $this->tramite->ligadoA->update(['fecha_entrega' => now()->subDay()]);

            }elseif(in_array($this->tramite->ligadoA->servicio->categoria->nombre, ['Inspecciones Oculares', 'Desglose de predios y valuación'])){

                $this->tramite->ligadoA->update(['cantidad' => $this->tramite->cantidad + $this->tramite->ligadoA->cantidad]);

            }elseif(in_array($this->tramite->ligadoA->servicio->clave_ingreso, ['D924', 'D925', 'D926'])){

                $this->tramite->ligadoA->update([
                    'estado' => 'pagado',
                    'fecha_pago' => $array['fechaPago'],
                    'documento_de_pago' => $array['reciboSap'],
                    'linea_de_captura' => $this->tramite->linea_de_captura,
                    'orden_de_pago' => $this->tramite->orden_de_pago,
                ]);

            }

        }

    }

    public function obtenerComprobantePago(){

        $data = (new SapService($this->tramite))->validarLineaDeCaptura();

        return $data;

    }

}
