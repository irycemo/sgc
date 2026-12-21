<?php

namespace App\Traits\Valuacion;

use Illuminate\Support\Facades\Http;
use App\Models\Avaluo;
use App\Models\File;
use Illuminate\Support\Facades\Storage;
use App\Exceptions\GeneralException;

trait CrearMacroMicroTrait
{

    public function generarImagenesLocalizacion($avaluo_id, $lat, $lon){

        $apiKey = config('services.google.maps_key');

        $ancho = 500;
        $alto = 500;
        $centro = "{$lat},{$lon}";

        $zoomMacro = 13;
        $urlMacro = "https://maps.googleapis.com/maps/api/staticmap?" . http_build_query([
            'center' => $centro,
            'zoom' => $zoomMacro,
            'size' => "{$ancho}x{$alto}",
            'maptype' => 'roadmap',
            'markers' => "color:red|{$centro}",
            'key' => $apiKey,
            'format' => 'jpg'
        ]);

        $zoomMicro = 17;
        $urlMicro = "https://maps.googleapis.com/maps/api/staticmap?" . http_build_query([
            'center' => $centro,
            'zoom' => $zoomMicro,
            'size' => "{$ancho}x{$alto}",
            'maptype' => 'roadmap',
            'markers' => "color:red|{$centro}",
            'key' => $apiKey,
            'format' => 'jpg'
        ]);

        $responseMacro = Http::timeout(30)->get($urlMacro);

        if (!$responseMacro->successful()) {
            throw new GeneralException('Error al obtener imagen de macrolocalización');
        }


        $responseMicro = Http::timeout(30)->get($urlMicro);

        if (!$responseMicro->successful()) {
            throw new GeneralException('Error al obtener imagen de microlocalización');
        }

        $timestamp = now()->timestamp;
        $nombreMacro = "macro_{$lat}{$lon}{$timestamp}.jpg";
        $nombreMicro = "micro_{$lat}{$lon}{$timestamp}.jpg";

        if(app()->isProduction()){

            Storage::disk('s3')->put(config('services.ses.ruta_avaluos_fotos') . $nombreMacro,  $responseMacro->body());

            Storage::disk('s3')->put(config('services.ses.ruta_avaluos_fotos') . $nombreMicro, $responseMicro->body());

        }else{

            Storage::disk('avaluos')->put($nombreMacro, $responseMacro->body());
            Storage::disk('avaluos')->put($nombreMicro, $responseMicro->body());

        }

        File::create([
            'fileable_type' => 'App\Models\Avaluo',
            'fileable_id' => $avaluo_id,
            'url' => $nombreMacro,
            'descripcion' => 'macrolocalizacion'
        ]);

        File::create([
            'fileable_type' => 'App\Models\Avaluo',
            'fileable_id' => $avaluo_id,
            'url' => $nombreMicro,
            'descripcion' => 'microlocalizacion'
        ]);

    }

    public function borrarImagenesLocalizacion(Avaluo $avaluo){

        $imagenes_localizacion = $avaluo->imagenes()->whereIn('descripcion', ['macrolocalizacion', 'microlocalizacion'])->get();

        foreach($imagenes_localizacion as $imagen){

            if(app()->isProduction()){

                if (Storage::disk('s3')->exists(config('services.ses.ruta_avaluos_fotos') . $imagen->url)) {

                    Storage::disk('s3')->delete(config('services.ses.ruta_avaluos_fotos') . $imagen->url);

                }

            }else{

                if (Storage::disk('avaluos')->exists($imagen->url)) {

                    Storage::disk('avaluos')->delete($imagen->url);

                }

            }

            $imagen->delete();

        }

    }

}
