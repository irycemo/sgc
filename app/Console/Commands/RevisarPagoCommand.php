<?php

namespace App\Console\Commands;

use App\Models\Tramite;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use App\Traits\Api\Certificados\GenerarCertificadosAutomaticosTrait;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RevisarPagoCommand extends Command
{

    use GenerarCertificadosAutomaticosTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'revisar-pago';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Tarea programada para checar pago en sap para tramties del Sistema de Tramites en Linea';

    /**
     * Execute the console command.
     */
    public function handle()
    {

        $tramites = Tramite::with('servicio', 'predios', 'ligadoA.servicio.categoria')
                                ->where('folio', 25317)
                                ->where('usuario', 11)
                                ->get();


        try {

            foreach($tramites as $tramite){

                $data = $this->validarLineaDeCaptura($tramite->linea_de_captura);

                if(isset($data['FEC_PAGO'])){

                    $this->procesarPago($data, $tramite, 'anterior');

                    if(in_array($tramite->servicio->clave_ingreso, ['DM32', 'DM31'])){

                        $this->generarCertificadosElectronicos($tramite);

                    }

                }else{

                    $data = $this->validarLineaDeCaptura2($tramite->linea_de_captura);

                    if(isset($data['reciboSap'])){

                        $this->procesarPago($data, $tramite, 'nuevo');

                        if(in_array($tramite->servicio->clave_ingreso, ['DM32', 'DM31'])){

                            $this->generarCertificadosElectronicos($tramite);

                        }

                    }else{

                        $hace15Dias = now()->subDays(15);

                        if($tramite->created_at <= $hace15Dias){

                            $tramite->update(['estado' => 'expirado']);

                        }

                    }

                }

            }

            Log::info("Tarea programada para checar pago de tramites finalizada con éxito.");

        } catch (\Throwable $th) {

            Log::error(
                "Error al revisar pago de tramites en tarea programada.",
                [
                    'message' => $th->getMessage(),
                    'trace' => $th->getTraceAsString()
                ]
            );

        }

    }

    private function validarLineaDeCaptura($linea_captura){

        $url = config('services.sap.SAP_VALIDAR_LINEA_DE_CAPTURA_URL_ANTERIOR');

        $response = Http::withBasicAuth(config('services.sap.SAP_USUARIO_API'), config('services.sap.SAP_CONTRASENA_API'))->get($url .'/' . $linea_captura);

        $data = json_decode($response, true);

        return $data;

    }

    private function validarLineaDeCaptura2($linea_captura){

        $url = config('services.sap.SAP_VALIDAR_LINEA_DE_CAPTURA_URL');

        $token = Cache::get('sap_token');

        $response = Http::withToken($token)->post($url, [ 'lcaptura' => $linea_captura]);

        $data = json_decode($response, true);

        return $data;

    }

    private function procesarPago(array $array, Tramite $tramite, string $version){

        if($version === 'nuevo'){

            $tramite->update([
                'estado' => 'pagado',
                'fecha_pago' => $array['fechaPago'],
                'documento_de_pago' => $array['reciboSap'],
            ]);

        }else{

            $tramite->update([
                'estado' => 'pagado',
                'fecha_pago' => Carbon::parse($this->convertirFecha($array['FEC_PAGO'])),
                'documento_de_pago' => $array['DOC_PAGO'],
            ]);

        }

        if($tramite->usuario == 11){

            Cache::forget('estadisticas_tramites_en_linea_' . $tramite->usuario_tramites_linea_id);

        }

        $tramite->fecha_entrega = $this->calcularFechaEntrega($tramite);

        $tramite->save();

        if($tramite->servicio->nombre === 'Complemento'){

            if(in_array($tramite->ligadoA->servicio->clave_ingreso, ['DM32', 'DM31'])){

                $tramite->ligadoA->update(['fecha_entrega' => now()->subDay()]);

            }elseif(in_array($tramite->ligadoA->servicio->categoria->nombre, ['Inspecciones Oculares', 'Desglose de predios y valuación'])){

                $tramite->ligadoA->update(['cantidad' => $tramite->cantidad + $tramite->ligadoA->cantidad]);

            }elseif(in_array($tramite->ligadoA->servicio->clave_ingreso, ['D924', 'D925', 'D926'])){

                if($version === 'nuevo'){

                    $tramite->ligadoA->update([
                        'estado' => 'pagado',
                        'fecha_pago' => $array['fechaPago'],
                        'documento_de_pago' => $array['reciboSap'],
                        'linea_de_captura' => $tramite->linea_de_captura,
                        'orden_de_pago' => $tramite->orden_de_pago,
                    ]);

                }else{

                    $tramite->ligadoA->update([
                        'estado' => 'pagado',
                        'fecha_pago' => $this->convertirFecha($array['FEC_PAGO']),
                        'documento_de_pago' => $array['DOC_PAGO'],
                        'linea_de_captura' => $tramite->linea_de_captura,
                        'orden_de_pago' => $tramite->orden_de_pago,
                    ]);
                }

            }

        }

        info('Tramite validado mediante tarea programada: ' . $tramite->año . '-' . $tramite->folio . '-' . $tramite->usuario);

    }

    private function calcularFechaEntrega(Tramite $tramite)
    {

        if(in_array($tramite->servicio->clave_ingreso, ['D774', 'DM32'])){

            $actual = now();

            return $actual->toDateString();

        }elseif($tramite->servicio->nombre == 'Certificado de historia catastral'){

            $actual = $tramite->fecha_pago;

            for ($i=0; $i < 9; $i++) {

                $actual->addDays(1);

                while($actual->isWeekend()){

                    $actual->addDay();

                }

            }

            return $actual->toDateString();

        }elseif($tramite->tipo_servicio == 'ordinario'){

            $actual = $tramite->fecha_pago;

            for ($i=0; $i < 2; $i++) {

                $actual->addDays(1);

                while($actual->isWeekend()){

                    $actual->addDay();

                }

            }

            return $actual->toDateString();

        }

    }

    public function convertirFecha($fecha):string
    {

        if(Str::length($fecha) == 10) return $fecha;

        return Str::substr($fecha, 0, 4) . '-' . Str::substr($fecha, 4, 2) . '-' . Str::substr($fecha, 6, 2);

    }

}
