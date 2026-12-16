<?php

namespace App\Console\Commands;

use App\Models\Tramite;
use App\Services\Tramites\TramiteService;
use App\Traits\Api\Certificados\GenerarCertificadosAutomaticosTrait;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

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

        $tramites = Tramite::with('servicio', 'predios')
                                ->where('estado', 'nuevo')
                                ->get();

        try {

            foreach($tramites as $tramite){

                if(isset($data['FEC_PAGO'])){

                    (new TramiteService($tramite))->procesarPago();

                    if(in_array($tramite->servicio->clave_ingreso, ['DM32', 'DM31'])){

                        $this->generarCertificadosElectronicos($tramite);

                    }

                    info('Tramite validado mediante tarea programada: ' . $tramite->año . '-' . $tramite->folio . '-' . $tramite->usuario);

                }

            }

            Log::info("Tarea programada para checar pago de tramites finalizada con éxito.");

        } catch (\Throwable $th) {

            Log::error(
                "Error al revisar pago de tramites en tarea programada.",
                [
                    'message' => $th->getMessage(),
                    'trace' => $th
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

        $url = config('services.sap.SAP_VALIDAR_LINEA_DE_CAPTURA_URL_ANTERIOR');

        $response = Http::withBasicAuth(config('services.sap.SAP_USUARIO_API'), config('services.sap.SAP_CONTRASENA_API'))->get($url .'/' . $linea_captura);

        $data = json_decode($response, true);

        return $data;

    }

}
