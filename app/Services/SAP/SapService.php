<?php

namespace App\Services\SAP;

use App\Models\Tramite;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Exceptions\GeneralException;
use Illuminate\Support\Facades\Http;

class SapService{

    public $soapUserApi;
    public $soapPasswordApi;
    public $tramite;

    public function __construct(Tramite $tramite)
    {

        $this->soapUserApi = config('services.sap.SAP_USUARIO_API');

        $this->soapPasswordApi = config('services.sap.SAP_CONTRASENA_API');

        $this->tramite = $tramite;

    }

    public function generarLineaDeCaptura(){

        $url = config('services.sap.SAP_GENERAR_LINEA_DE_CAPTURA_URL');

        $observaciones = $this->tramite->año . '-' . $this->tramite->folio . '-' . $this->tramite->usuario;

        try {

            $token = Cache::get('sap_token');

            $response = Http::withToken($token)->post($url, [
                "MT_ServGralLC_PI_Sender" => [
                    "ES_GEN_DATA" => [
                        "TP_PROCESAMIENTO" => "2",
                        "TP_DATOMAESTRO" => "E",
                        "TP_DIVERSO" => "CATASTRO",
                        "RFC" => "XXXX0001XXX",
                        "NOMBRE_RAZON" => $this->tramite->nombre_solicitante,
                        "OBSERVACIONES" => $observaciones,
                    ],
                    "TB_CONCEPTOS" => [
                        "TP_INGRESO" => $this->tramite->servicio->clave_ingreso,
                        "CANTIDAD" => $this->tramite->cantidad,
                        "IMPORTE" => round($this->tramite->monto, 2)
                    ]
                ]
            ]);

        } catch (\Throwable $th) {

            Log::error(
                "Error de comunicación con SAP.",
                [
                    'message' => $th->getMessage(),
                    'trace' => $th
                ]
            );

            throw new GeneralException("Error de comunicación con SAP.");

        }

        $data = json_decode($response, true);

        if($response->status() != 200){

            $body = json_decode($response->body());

            if(isset($body->status) && $body->status === 'Token esta expirado' || $body->status === "Token de autorización no encotrado"){

                Artisan::call('generar-token-sap');

            }

            Log::error(
                "Error de comunicación con SAP.",
                [
                    'response status' => $response->status(),
                    'response' => $response
                ]
            );

            throw new GeneralException("Error de comunicación con SAP.");

        }

        if(isset($data['mensaje']) && $data['mensaje'] == 'Error al consumir servicio'){

            throw new GeneralException("Error de comunicación con SAP.");

        }

        if(isset($data['ES_MSJ']['TpMens'])){

            throw new GeneralException("Error de comunicación con SAP.");

        }

        if(isset($data['ERROR'])){

            throw new GeneralException("Error de comunicación con SAP.");

        }

        if(! isset($data['ES_OPAG'])){

            throw new GeneralException("Error de comunicación con SAP.");

        }

        return $data;

    }

    public function validarLineaDeCaptura(){

        $url = config('services.sap.SAP_VALIDAR_LINEA_DE_CAPTURA_URL');

        try {

            $token = Cache::get('sap_token');

            $response = Http::withToken($token)->post($url, [ 'lcaptura' => $this->tramite->linea_de_captura]);

        } catch (\Throwable $th) {

            Log::error(
                "Error de comunicación con SAP.",
                [
                    'message' => $th->getMessage(),
                    'trace' => $th
                ]
            );

            throw new GeneralException("Error de comunicación con SAP.");

        }

        if($response->status() != 200){

            $body = json_decode($response->body());

            if(isset($body->status) && $body->status === 'Token esta expirado' || $body->status === "Token de autorización no encotrado"){

                Artisan::call('generar-token-sap');

            }

            Log::error(
                "Error de comunicación con SAP.",
                [
                    'response status' => $response->status(),
                    'response' => $response
                ]
            );

            throw new GeneralException("Error de comunicación con SAP.");

        }

        $data = json_decode($response, true);

        if(! isset($data[0]['fechaPago'])){

            return $this->validarLineaDeCapturaAnterior();

        }

        if(! isset($data[0]['reciboSap'])){

            return $this->validarLineaDeCapturaAnterior();

        }

        return $data[0];

    }

    public function validarLineaDeCapturaAnterior(){

        $url = config('services.sap.SAP_VALIDAR_LINEA_DE_CAPTURA_URL_ANTERIOR');

        try {

            $response = Http::withBasicAuth($this->soapUserApi, $this->soapPasswordApi)->get($url .'/' . $this->tramite->linea_de_captura);

        } catch (\Throwable $th) {

            Log::error($th);

            throw new GeneralException("Error de comunicación con SAP.");

        }

        if($response->status() != 200){

            throw new GeneralException("Error de comunicación con SAP.");

        }

        $data = json_decode($response, true);

        if(isset($data['ES_MSJ'])){

            Log::error($data['ES_MSJ']['V1_MENS'] . ' EN SAP');

            throw new GeneralException($data['ES_MSJ']['V1_MENS'] ." en SAP.");

        }

        if(isset($data['ERROR'])){

            Log::error($data['ERROR'] . ' SAP');

            throw new GeneralException("Error de comunicación con SAP.");

        }

        if(! isset($data['FEC_PAGO'])){

            Log::error("Error de comunicación con SAP.");

            throw new GeneralException("Error de comunicación con SAP.");

        }

        if(! isset($data['DOC_PAGO'])){

            Log::error("Error de comunicación con SAP.");

            throw new GeneralException("Error de comunicación con SAP.");

        }

        return $data;

    }

    public function generarToken(){

        $response = Http::post(config('services.sap.SAP_GENERAR_TOKEN_URL'), [
                                "email" => config('services.sap.SAP_TOKEN_USUARIO'),
                                "password" => config('services.sap.SAP_TOKEN_CONTRASEÑA')
                            ]);

        if($response->status() === 200){

            $data = json_decode($response, true);

            Cache::forget('sap_token');

            Cache::put('sap_token', $data['token']);

        }else{

            throw new GeneralException("Error de comunicación con SAP." . $response);

        }

    }

}
