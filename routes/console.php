<?php

use App\Jobs\Certificaciones\GenerarCertificadoRegistroJob;
use Illuminate\Support\Facades\Log;
use App\Jobs\MigrarPredioJob;
use App\Models\Cartografia;
use App\Models\Construccion;
use App\Models\ConstruccionesComun;
use App\Models\OldAvaluo;
use App\Models\OldCertificado;
use App\Models\OldTraslado;
use App\Models\Predio;
use App\Models\SQLSVR\ctref007;
use App\Models\Terreno;
use App\Models\TerrenosComun;
use App\Models\Tramite;
use App\Models\Traslado;
use App\Models\User;
use App\Services\SistemaTramitesLinea\SistemaTramitesLineaService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

if(app()->isProduction()){

    Schedule::command('backup:clean')->daily()->at('01:00');
    Schedule::command('backup:run')->daily()->at('01:30');
    Schedule::command('revisar-pago')->hourly()->withoutOverlapping();
    //Schedule::command('expirar-tramites')->daily()->at('00:10');

}

Schedule::command('generar-token-sap')->hourly();
Schedule::command('cache:recaudacion')->dailyAt('23:10');

Artisan::command('migrar', function(){
/*
    Schema::disableForeignKeyConstraints();
    DB::table('colindancias')->truncate();
    DB::table('propietarios')->truncate();
    DB::table('personas')->truncate();
    DB::table('terrenos')->truncate();
    DB::table('construccions')->truncate();
    DB::table('terrenos_comuns')->truncate();
    DB::table('construcciones_comuns')->truncate();
    DB::table('movimientos')->truncate();
    DB::table('predios')->truncate();
    DB::table('predio_repetidos')->truncate();
    DB::table('jobs')->truncate();
    DB::table('failed_jobs')->truncate();
    Schema::enableForeignKeyConstraints(); */

    /* $referencias = ctref007::whereIn('tipo_007', ["TV", "AH", "UP", "UB", "TE", "ED", "TP", "OM"])->get(); */

    $predios = DB::connection('sqlsrv')->table('tcpro008')
                            ->join('ctpro003', function($q){
                                $q->on('tcpro008.mpio_008', 'ctpro003.mpio_003')
                                    ->on('tcpro008.zcat_008', 'ctpro003.zcat_003')
                                    ->on('tcpro008.locl_008', 'ctpro003.locl_003')
                                    ->on('tcpro008.sect_008', 'ctpro003.sect_003')
                                    ->on('tcpro008.mzna_008', 'ctpro003.mzna_003')
                                    ->on('tcpro008.pred_008', 'ctpro003.pred_003')
                                    ->on('tcpro008.edif_008', 'ctpro003.edif_003')
                                    ->on('tcpro008.dpto_008', 'ctpro003.dpto_003')
                                    ->whereIn('tcpro008.ofna_008', [1801, 1802, 1803, 1804, 1805, 1806])
                                    ->where('tcpro008.nreg_008', '>', 0);
                            })
                            ->get();

    $this->info('Incian ' . $predios->count() . ' predios en: ' . now());

    $progressbar = $this->output->createProgressBar(count($predios));

    $progressbar->start();

    foreach ($predios as $predio) {

        $predio = (array) $predio;

        MigrarPredioJob::dispatch($predio);

        $progressbar->advance();

    }

    $progressbar->finish();

    $this->info('Finaliza: ' . now());

});

Artisan::command('migrar-audit', function(){

    Schema::disableForeignKeyConstraints();

    DB::table('old_audits')->truncate();

    $this->info('Incia migración de auditoria el: ' . now());

    $now = now()->format('Y-m-d H:i:s');

    $handle = fopen(storage_path('app/public/emi.csv'), 'r');

    fgets($handle);

    $chunkSize = 500;

    $chunks = [];

    try {

        $rowPlaceholders = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

        $placeholders = implode(',', array_fill(0, $chunkSize, $rowPlaceholders));

        $stmt =  DB::connection()->getPdo()->prepare("
                                                        INSERT INTO old_audits (tipo, locl, ofna, tpre, nreg, fecha, emple, expe, ania, foli, usua, created_at, updated_at)
                                                        VALUES {$placeholders}
                                                    ");

        while(($line = fgetcsv($handle)) !== false){

            $chunks = array_merge($chunks, [
                trim($line[0]), //Tipo
                $line[6], //Localidad
                $line[1], //Oficina
                $line[2], //T Predio
                $line[3], //Registro
                $line[12], //Fecha
                trim($line[13]), //Empleado
                trim($line[14]), //Expe
                $line[15], //T Año
                $line[16], //T Folio
                $line[17], //T Usuario
                $now,
                $now
            ]);

            if(count($chunks) === $chunkSize * 13){

                $stmt->execute($chunks);

                $chunks = [];

            }

        }

        if(!empty($chunks)){

            $remainingRows = count($chunks) / 13;

            $rowPlaceholders = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

            $placeholders = implode(',', array_fill(0, $remainingRows, $rowPlaceholders));

            $stmt = DB::connection()->getPdo()->prepare("
                                                        INSERT INTO old_audits (tipo, locl, ofna, tpre, nreg, fecha, emple, expe, ania, foli, usua, created_at, updated_at)
                                                        VALUES {$placeholders}
                                                    ");

            $stmt->execute($chunks);

        }

        $this->info('Finaliza migración de auditoria el: ' . now());

    }  finally {

        fclose($handle);

    }

});

Artisan::command('migrar-certificados', function(){

    Schema::disableForeignKeyConstraints();

    DB::table('old_certificados')->truncate();

    $certificados = DB::connection('sqlsrv')->table('certificaciones')
                            ->whereIn('ofna', [1801, 1802, 1803, 1804, 1805, 1806])
                            ->get();

    $this->info('Incia migración de certificados el: ' . now());

    $progressbar = $this->output->createProgressBar(count($certificados));

    $progressbar->start();

    foreach ($certificados as $certificado) {

        OldCertificado::create([
            'locl' => $certificado->locl,
            'ofna' => $certificado->ofna,
            'tpre' => $certificado->tpre,
            'nreg' => $certificado->nreg,
            'tipo' => trim($certificado->tipo),
            'stat' => trim($certificado->stat),
            'tipo_cer' => $certificado->tipo_cer,
            'ciudad' => trim($certificado->ciudad),
            'imprimio' => trim($certificado->imprimio),
            'actualizo' => trim($certificado->actualizo),
            'fecha' => $certificado->fecha,
            'acer' => $certificado->acer,
            'atra' => $certificado->atra,
            'foli' => $certificado->foli,
            'usua' => $certificado->usua,
        ]);

        $progressbar->advance();

    }

    $progressbar->finish();

    $this->info('Finaliza: ' . now());

});

Artisan::command('migrar-traslados', function(){

    Schema::disableForeignKeyConstraints();

    DB::table('old_traslados')->truncate();

    $traslados = DB::connection('sqlsrv')->table('cttra108')
                            ->whereIn('stat_108', ['OPERADO', 'AUTORIZADO', 'RECHAZADO'])
                            ->whereIn('ofna_108', [1801, 1802, 1803, 1804, 1805, 1806])
                            ->get();

    $this->info('Incia migración de traslados el: ' . now());

    $progressbar = $this->output->createProgressBar(count($traslados));

    $progressbar->start();

    foreach ($traslados as $traslado) {

        $adquirientes = DB::connection('sqlsrv')->table('ctcop105')
                            ->where('anit_105', $traslado->anit_108)
                            ->where('cont_105', $traslado->cont_108)
                            ->where('cnot_105', $traslado->cnot_108)
                            ->get();

        $adquirientes_text = '';

        foreach ($adquirientes as $adquiriente) {

            $adquirientes_text = $adquirientes_text . ' Tipo: ' . trim($adquiriente->tper_105) . ', ' . trim($adquiriente->apat_105) . ' ' . trim($adquiriente->amat_105) . ' ' . trim($adquiriente->nomb_105) . ' ' . trim($adquiriente->ppro_105);

        }

        OldTraslado::create([
            'locl' => trim($traslado->locl_108),
            'ofna' => trim($traslado->ofna_108),
            'tpre' => trim($traslado->tpre_108),
            'nreg' => trim($traslado->nreg_108),
            'anit' => trim($traslado->anit_108),
            'cont' => trim($traslado->cont_108),
            'cnot' => trim($traslado->cnot_108),
            'stat' => trim($traslado->stat_108),
            'act1' => trim($traslado->act1_108),
            'nven' => trim($traslado->nven_108),
            'adquiriente' => $adquirientes_text,
            'ffir' => trim($traslado->ffir_108),
            'nombre_predio' => trim($traslado->nomp_108),
            'superficie_notarial' => trim($traslado->ster_108),
            'superficie_construccion' => trim($traslado->scon_108),
            'antecedente_tomo' => trim($traslado->tomo_108),
            'antecedente_registro' => trim($traslado->regi_108),
            'antecedente_acto' => trim($traslado->nact_108),
            'documento_entrada' => trim($traslado->nesc_108),
            'documento_numero' => trim($traslado->volu_108),
            'distrito' => trim($traslado->dtop_108),
            'seccion' => trim($traslado->libr_108),
            'observacion' => trim($traslado->obse_108),
            'lugar_firma' => trim($traslado->lfir_108),
            'fecha_firma' => trim($traslado->ffir_108),
            'anexos' => trim($traslado->anex_108),
            'valor_base' => trim($traslado->vbas_108),
            'reduccion' => trim($traslado->redu_108),
            'tasa' => trim($traslado->tasa_108),
            'valor_avaluo' => trim($traslado->vava_108),
            'valor_vivienda_mixto' => trim($traslado->cviv_108),
            'valor_otro_uso_mixto' => trim($traslado->cotr_108),
            'isai' => trim($traslado->isai_108),
            'fecha_reduccion' => trim($traslado->fsai_108),
            'valor_catastral'=> trim($traslado->vcas_108),
            'latitud' => trim($traslado->lati_108),
            'longitud' => trim($traslado->long_108),
            'tramtie_año' => trim($traslado->atra_108),
            'tramtie_folio' => trim($traslado->foli_108),
            'tramtie_usuario' => trim($traslado->usua_108),
            'avaluo_año' => trim($traslado->ania_108),
            'avaluo_folio' => trim($traslado->cona_108),
            'avaluo_usuario' => trim($traslado->cvev_108),
            'nombre_notario' => trim($traslado->notn_108),
            'certificado_año' => trim($traslado->acer_108),
            'certificado_folio' => trim($traslado->ncer_108),
        ]);

        $progressbar->advance();

    }

    $progressbar->finish();

    $this->info('Finaliza: ' . now());

});

Artisan::command('migrar-tramites', function(){

    $tramites = DB::connection('sqlsrv')->table('ctatr013')
                                        ->where('atra_013', 2026)
                                        ->whereIn('ofna_013', [2001, 1201, 501, 1301, 1401, 1601, 201, 1701, 2101, 401, 2301, 1101, 701, 801, 601, 1901, 1001, 2201, 1501, 901])
                                        ->get();

    $inicio = now();

    $this->info('Incia migración de trámites el: ' . $inicio);

    $progressbar = $this->output->createProgressBar(count($tramites));

    $progressbar->start();

    foreach ($tramites as $tramite) {

        $predios_300 = DB::connection('sqlsrv')->table('ctcta300')
                                                ->where('atra_300', $tramite->atra_013)
                                                ->where('foli_300', $tramite->foli_013)
                                                ->where('usua_300', $tramite->usua_013)
                                                ->get();

        if($predios_300->count()){

            $array_predios_id = [];

            foreach ($predios_300 as $predio) {

                $predio_prod = Predio::where('localidad', (int)$predio->locl_300)
                                        ->where('oficina', (int)$predio->ofna_300)
                                        ->where('tipo_predio', (int)$predio->tpre_300)
                                        ->where('numero_registro', (int)$predio->nreg_300)
                                        ->first();

                if($predio_prod){

                    array_push($array_predios_id, $predio_prod->id);

                }

            }

        }else{

            $predio_prod = Predio::where('localidad', (int)$tramite->locl_013)
                                ->where('oficina', (int)$tramite->ofna_013)
                                ->where('tipo_predio', (int)$tramite->tpre_013)
                                ->where('numero_registro', (int)$tramite->nreg_013)
                                ->first();

            if($predio_prod){

                array_push($array_predios_id, $predio_prod->id);

            }

        }

        $servicios_server = [
            '34-5-1' => 3,      //'CERTIFICADO DE REGISTRO ordinario'
            '34-5-2' => 293,    //'CERTIFICADO DE REGISTRO urgente',
            '34-5-3' => 293,    //'CERTIFICADO DE REGISTRO urgente',
            '34-2-1' => 5,      //'CERTIFICADO negativo',
            '34-4-1' => 297,    //'CERTIFICADO ordinario colindancias',
            '34-4-2' => 296,    //'CERTIFICADO ordinario colindancias',
            '34-3-1' => 7,      //'Historia anticipo',
            '34-3-2' => 8,      //'Historia 5 movimientos',
            '34-3-3' => 9,      //'Historia 6 a 10 movimientos',
            '34-3-4' => 10,     //'Historia 11 a 15 modvimientos',
            '34-3-5' => 11,     //'Historia > 15 movimientos',
            '40-1-0' => 66,     //'Revision aviso rustico',
            '40-2-0' => 67,     //'Revision aviso urbano',
            '40-4-0' => 298,    //'Revision aviso urbano sentencia',
            '40-3-0' => 299,    //'Revision aviso rustico sentencia',
            '41-1-0' => 68,     //'Aviso aclaratorio rustico',
            '41-2-0' => 295,    //'Aviso aclaratorio urbano',
            '39-1-0' => 64,     //'Cedula rustico',
            '39-2-0' => 65,     //'Cedula urbano',
            '39-3-0' => 65,     //'Cedula ran, insus coret',
            '31-1-2' => 44,     //'Desglose otro tipo',
            '31-1-3' => 44,     //'Desglose otro tipo',
            '31-1-1' => 43,     //'Desglose fraccionamientos',
            '26-2-3' => 36,     //'Determinación ubicación superior 50 km',
            '26-2-2' => 35,     //'Determinación ubicación 20 a 50 km',
            '26-2-1' => 34,     //'Determinación ubicación 20 km',
            '26-2-0' => 33,     //'Determinación ubicación cualquier lado',
            '26-1-0' => 33,     //'Determinación ubicación cualquier lado',
            '35-1-0' => 55,     //'Copia simple',
            '35-2-0' => 56,     //'Copia certificada',
            '35-3-0' => 57,     //'Consulta de acervo',
            '23-8-0' => 28,     //'Copias en archivo digital en formato dwf: Planos catastrales no digitalizados',
            '23-6-5' => 27,     //'Copias en archivo digital en formato dwf: De los planos de valores unitarios de terreno urbano de los demás municipios con los que se cuenta planos de valores autorizados por el Congreso.',
            '23-6-4' => 26,     //'Copias en archivo digital en formato dwf: De los planos de valores unitarios de terreno urbano por sector de los municipios de Apatzingán, La Piedad, Lázaro Cárdenas, Morelia, Uruapan y Zamora.',
            '23-6-1' => 23,     //'Copias en archivo digital en formato dwf: De los municipios de La Piedad, Morelia, Uruapan y Zamora.',
            '23-6-2' => 24,     //'Copias en archivo digital en formato dwf: De los municipios de Apatzingán, Jacona, Jiquilpan, Los Reyes, Lázaro Cárdenas, Maravatío, Pátzcuaro, Puruándiro, Sahuayo y Zitácuaro.',
            '23-6-3' => 25,     //'Copias en archivo digital en formato dwf: De los municipios de Ciudad Hidalgo, Coeneo, Cotija, Cuitzeo, Huandacareo, Paracho, Purépero, Quiroga, Salvador Escalante, Tacámbaro, Tangancícuaro, Venustiano Carranza, Yurécuaro, Zacapu y Zinapécuaro.',
            '23-5-0' => 22,     //'Copias impresas de planos catastrales digitalizados: Por fotografía aérea escaneada en archivo digital en formato dwf.',
            '23-4-0' => 21,     //'Copias impresas de planos catastrales digitalizados: De sector, en formato dwf, por cada manzana existente en el mismo.',
            '23-3-0' => 20,     //'Copias impresas de planos catastrales digitalizados: Manzanero, en formato dwf.',
            '23-2-4' => 19,     //'Copias impresas de planos catastrales digitalizados: Con curvas de nivel. De los Municipios de Coeneo, Cotija, Cuitzeo, Huandacareo, Jiquilpan, Maravatío, Paracho, Purépero, Quiroga, Salvador Escalante, Tangancícuaro, Tarímbaro, Venustiano Carranza, Yurécuaro, Zacapu y Zinapécuaro, escala 1:7,500.',
            '23-2-3' => 18,     //'Copias impresas de planos catastrales digitalizados: Con curvas de nivel. De los Municipios de Apatzingán, Cd. Hidalgo, Jacona, La Piedad, Lázaro Cárdenas, Los Reyes, Pátzcuaro, Puruándiro, Tacámbaro, Sahuayo y Zitácuaro, escala 1:7,500.',
            '23-2-2' => 17,     //'Copias impresas de planos catastrales digitalizados: Con curvas de nivel. De los Municipios de Morelia, Uruapan y Zamora, escala 1:10,000',
            '23-2-1' => 16,     //'Copias impresas de planos catastrales digitalizados: Manzaneros. Concurvas de nivel',
            '23-1-4' => 15,     //'Copias impresas de planos catastrales digitalizados: De los Municipios de Coeneo, Cotija, Cuitzeo, Huandacareo, Jiquilpan, Maravatío, Paracho, Purépero, Quiroga, Salvador Escalante, Tangancícuaro, Tarímbaro, Venustiano Carranza, Yurécuaro, Zacapu y Zinapécuaro, escala 1:7,500.',
            '23-1-3' => 14,     //'Copias impresas de planos catastrales digitalizados: De los Municipios de Apatzingán, Cd. Hidalgo, Jacona, La Piedad, Lázaro Cárdenas, Los Reyes, Pátzcuaro, Puruándiro, Tacámbaro, Sahuayo y Zitácuaro, escala 1:7,500.',
            '23-1-2' => 13,     //'Copias impresas de planos catastrales digitalizados: De los Municipios de Morelia, Uruapan y Zamora, escala 1:10,000.',
            '23-1-1' => 12,     //'Copias impresas de planos catastrales digitalizados: Manzaneros',
            '46-0-0' => 107,    //'Georreferenciación de croquis administrativos del catastro',
            '37-0-0' => 52,     //'Por información respecto de los nombres de colindantes, a propietarios o poseedores de predios registrados.',
            '42-1-0' => 69,     //'Por resolución administrativa emitida por el Registro Agrario Nacional o Instituto Nacional del Suelo Sustentable.',
            '42-2-0' => 69,     //'Por resolución administrativa emitida por el Registro Agrario Nacional o Instituto Nacional del Suelo Sustentable.',
            '42-3-0' => 300,    //'Por resolución judicial  cuando la regulación provenga de prescripción positiva',
            '29-4-0' => 40,     //'Sobre predios ubicados fuera de la localidad donde se encuentre la oficina recaudadora dentro de un radio superior a 50 kilómetros.',
            '29-3-0' => 39,     //'Sobre predios ubicados fuera de la localidad donde se encuentre la oficina recaudadora dentro de un radio hasta de 50 kilómetros.',
            '29-2-0' => 38,     //'Sobre predios ubicados fuera de la localidad donde se encuentre la oficina recaudadora dentro de un radio hasta de 20 kilómetros.',
            '29-1-0' => 37,     //'Sobre predios ubicados dentro del área de la población donde se encuentra la oficina recaudadora.',
            '24' => 29,         //'Levantamientos topograficos',
            '38-0-0' => 63,     //'Modificación de datos administrativos catastrales',
            '38-1-0' => 63,     //'Modificación de datos administrativos catastrales',
            '32-2-0' => 292,    //'Inscripción o registro de predios ignorados',
            '32-2-1' => 292,    //'Inscripción o registro de predios ignorados',
            '32-2-2' => 292,    //'Inscripción o registro de predios ignorados',
            '32-2-3' => 292,    //'Inscripción o registro de predios ignorados',
            '32-5-0' => 47,     //'Solicitud de Predio Ignorado',
            '30-2-0' => 42,     //'Otras cuentas catastrales analizadas y reestructuradas distintas de fraccionamientos y condominios.',
            '30-1-0' => 41,     //'Por cuenta catastral analizada y reestructurada, tratándose de fraccionamientos y condominios.',
            '72-3-0' => 46,     //'Variación Catastral Otro tipo de inmueble',
            '72-4-0' => 45,     //'Variación Catastral Vivienda',
            '44-0-0' => 105,    //'Ubicación cartográfica para la asignación correcta de clave catastral',
            '45-0-0' => 106,    //'Ubicación cartográfica por cambio de localidad',
            '27-2-0' => 54,     //'Si se requieren investigaciones adicionales a la información proporcionada por los interesados.',
            '27-1-0' => 53,     //'Si la información que proporcionen los interesados es suficiente.',
            '33-4-0' => 53,     //'Por revisión de examen que solicite el sustentante',
            '33-3-0' => 53,     //'Derecho a examen de conocimientos que al efecto practique el Instituto a través de la Dirección de Catastro',
            '33-2-0' => 53,     //'Por refrendo anual de la autorización de perito valuador.',
            '33-1-0' => 53,     //'Por autorización e inscripción de peritos valuadores de bienes inmuebles..',
        ];

        $key = trim($tramite->conc_013) . '-' . trim($tramite->clas_013) . '-' . trim($tramite->subc_013);

        if(trim($tramite->conc_013) == '24'){

            $servicio_id = $servicios_server['24'];

        }else{

            if(isset($servicios_server[$key])){

                $servicio_id = $servicios_server[$key];

            }else{

                $this->info('No se encontro: ' . $key);

                continue;

            }

        }

        $oficinas_ids = [
            2001 => 86,
            1201 => 102,
            501 => 112,
            1301 => 75,
            1401 => 6,
            1601 => 45,
            201 => 110,
            1701 => 108,
            2101 => 76,
            401 => 50,
            2301 => 52,
            1101 => 107,
            701 => 82,
            801 => 9,
            601 => 38,
            1901 => 71,
            1001 => 66,
            2201 => 14,
            1501 => 15,
            901 => 10,
        ];

        $tramite = Tramite::create([
            'estado' => 'nuevo',
            'tipo_tramite' => trim($tramite->iden_013) == 'E' ? 'exento' : 'normal',
            'tipo_servicio' => 'ordinario',
            'año' => trim($tramite->atra_013),
            'folio' => trim($tramite->foli_013),
            'usuario' => trim($tramite->usua_013),
            'solicitante' => 'usuario',
            'nombre_solicitante' => trim($tramite->nomb_013),
            'orden_de_pago' => trim($tramite->orde_013),
            'linea_de_captura' => trim($tramite->line_013),
            'monto' => trim($tramite->tot1_013),
            'cantidad' => trim($tramite->can2_013),
            'observaciones' => trim($tramite->obse_013) . ' Creado mediante migración de base de datos 2026.',
            'oficina_id' => $oficinas_ids[$tramite->ofna_013],
            'servicio_id' => $servicio_id,
            'created_at' => $tramite->fini_013
        ]);

        $tramite->predios()->sync($array_predios_id);

        $progressbar->advance();

    }

    $progressbar->finish();

    $this->info('Inició: ' . $inicio . '. Finaliza: ' . now());

});

Artisan::command('certificados', function(){

    $tramites = Tramite::with('predios')
                        ->whereHas('servicio', function ($q){
                            $q->whereIn('clave_ingreso', ['DM34', 'DM32', 'DM35', 'DM31']);
                        })
                        ->where('estado', '!=', 'concluido')
                        ->whereIn('oficina_id', [20,
                                                12,
                                                5,
                                                13,
                                                14,
                                                16,
                                                2,
                                                17,
                                                21,
                                                4,
                                                23,
                                                11,
                                                7,
                                                8,
                                                6,
                                                19,
                                                10,
                                                22,
                                                15,
                                                9,
                                                34])
                        ->get();

    $user = User::find(1);

    $progressbar = $this->output->createProgressBar(count($tramites));

    $progressbar->start();

    foreach ($tramites as $tramite) {

        foreach($tramite->predios as $predio){

            if($predio->pivot->estado == 'A'){

                GenerarCertificadoRegistroJob::dispatch($tramite, $predio, $user);

            }

        }

        $progressbar->advance();

    }

    $progressbar->finish();

    $this->info('Finaliza: ' . now());

});

Artisan::command('migrar-historico', function(){

    Schema::disableForeignKeyConstraints();
    DB::table('historicos')->truncate();

    $this->info('Incia migración del historico el: ' . now());

    $now = now()->format('Y-m-d H:i:s');

    $handle = fopen(storage_path('app/public/historico100.csv'), 'r');

    $chunkSize = 1;

    $chunks = [];

    try {

        $counter = 0;

        while (($line = fgetcsv($handle, 0, '|', '"')) !== false) {

            /* if(!isset($line[0]) || !isset($line[1]) || !isset($line[2]) || !isset($line[3])) continue; */

            $data[] = [
                'localidad' => $line[0],
                'oficina' => $line[1],
                'tipo_predio' => $line[2],
                'numero_registro' => $line[3],
                'fecha_actualizacion' => $line[4],
                'fecha_escritura' => $line[12],
                'fecha_movimiento' => $line[24],
                'empleado' => $line[27],
                'movimiento' => $line[28],
                'adquiriente' => $line[6],
                'transmitente' => $line[7],
                'numero_registro_inicial' => $line[8],
                'numero_registro_final' => $line[9],
                'valor_catastral' => $line[10],
                'numero_documento' => $line[11],
                'numero_fojas' => $line[13],
                'numero_tomo' => $line[14],
                'capital_mayor_fojas' => $line[15],
                'capital_mayor_tomo' => $line[16],
                'numero_comprobante' => $line[18],
                'superficie_notaria' => $line[20],
                'superficie_terreno' => $line[21],
                'superficie_construccion' => $line[22],
                'ubicacion' => $line[23] ?? null,
                'observaciones' => $line[27] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            $counter++;

            if (count($data) === $chunkSize) {

                DB::table('historicos')->insert($data);

                $this->info("Insertados: $counter");

                $data = [];

                // liberar memoria manual
                gc_collect_cycles();

            }
        }



    }  finally {

        fclose($handle);

    }

    $this->info('Finaliza: ' . now());

    $rowPlaceholders = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ? ,?, ?, ?, ? , ?, ? , ?, ? , ?)';

        $placeholders = implode(',', array_fill(0, $chunkSize, $rowPlaceholders));

        $stmt =  DB::connection()->getPdo()->prepare("
                                                        INSERT INTO historicos (
                                                            localidad,
                                                            oficina,
                                                            tipo_predio,
                                                            numero_registro,
                                                            fecha_actualizacion,
                                                            fecha_escritura,
                                                            fecha_movimiento,
                                                            empleado,
                                                            movimiento,
                                                            adquiriente,
                                                            transmitente,
                                                            numero_registro_inicial,
                                                            numero_registro_final,
                                                            valor_catastral,
                                                            numero_documento,
                                                            numero_fojas,
                                                            numero_tomo,
                                                            capital_mayor_fojas,
                                                            capital_mayor_tomo,
                                                            numero_comprobante,
                                                            superficie_notaria,
                                                            superficie_terreno,
                                                            superficie_construccion,
                                                            ubicacion,
                                                            observaciones,
                                                            created_at,
                                                            updated_at
                                                        )
                                                        VALUES {$placeholders}
                                                    ");

        while(($line = fgetcsv($handle, 0, '|')) !== false){

            if(!isset($line[0]) || !isset($line[1]) || !isset($line[2]) || !isset($line[3])) continue;

            /* dd($line[28]); */
            $chunks = array_merge($chunks, [
                $line[0], //localidad
                $line[1], //oficina
                $line[2], //tipo_predio
                $line[3], //numero_registro
                $line[4] ?? null, //fecha_actualizacion
                $line[12] ?? null, //fecha_escritura
                $line[24] ?? null, //fecha_movimiento
                $line[27] ?? null, //empleado
                $line[28] ?? null, //movimiento
                $line[6] ?? null, //adquiriente
                $line[7] ?? null, //transmitente
                $line[8] ?? null, //numero_registro_inicial
                $line[9] ?? null, //numero_registro_final
                $line[10] ?? null, //valor_catastral
                $line[11] ?? null, // numero_documento
                $line[13] ?? null, // numero_fojas
                $line[14] ?? null, // numero_tomo
                $line[15] ?? null, // capital_mayor_fojas
                $line[16] ?? null, // capital_mayor_tomo
                $line[18] ?? null, // numero_comprobante
                $line[20] ?? null, // superficie_notaria
                $line[21] ?? null, // superficie_terreno
                $line[22] ?? null, // superficie_construccion
                $line[23] ?? null, // ubicacion
                $line[27] ?? null, // observaciones
                $now,
                $now
            ]);

            if(count($chunks) === $chunkSize * 27){

                dd($chunks);

                $stmt->execute($chunks);

                $chunks = [];

            }

        }

        if(!empty($chunks)){


            $remainingRows = count($chunks) / 27;

            $rowPlaceholders = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ? ,?, ?, ?, ? , ?, ? , ?, ? , ?)';

            $placeholders = implode(',', array_fill(0, $remainingRows, $rowPlaceholders));

            $stmt = DB::connection()->getPdo()->prepare("
                                                        INSERT INTO historicos (
                                                                localidad,
                                                                oficina,
                                                                tipo_predio,
                                                                numero_registro,
                                                                fecha_actualizacion,
                                                                fecha_escritura,
                                                                fecha_movimiento,
                                                                empleado,
                                                                movimiento,
                                                                adquiriente,
                                                                transmitente,
                                                                numero_registro_inicial,
                                                                numero_registro_final,
                                                                valor_catastral,
                                                                numero_documento,
                                                                numero_fojas,
                                                                numero_tomo,
                                                                capital_mayor_fojas,
                                                                capital_mayor_tomo,
                                                                numero_comprobante,
                                                                superficie_notaria,
                                                                superficie_terreno,
                                                                superficie_construccion,
                                                                ubicacion,
                                                                observaciones,
                                                                created_at,
                                                                updated_at
                                                            )
                                                        VALUES {$placeholders}
                                                    ");

            $stmt->execute($chunks);

        }

        $this->info('Finaliza migración de certificados el: ' . now());

});

Artisan::command('migrar-avaluos', function(){

    $avaluos = DB::connection('sqlsrv')->table('ctava019')
                            ->whereIn('ofna_019', [301])
                            ->get();

    $this->info('Incian ' . $avaluos->count() . ' avalúos en: ' . now());

    $progressbar = $this->output->createProgressBar(count($avaluos));

    $progressbar->start();

    $referencias = collect(ctref007::whereIn('tipo_007', ["UP", "UB", "TV", "AH"])->get()->toArray());

    foreach ($avaluos as $avaluo) {

        $avaluo = (array) $avaluo;

        $regiones = [
                    2001 => 20,
                    1201 => 12,
                    501 => 5,
                    1301 => 13,
                    1401 => 14,
                    1601 => 16,
                    201 => 2,
                    1701 => 17,
                    2101 => 21,
                    401 => 4,
                    2301 => 23,
                    1101 => 11,
                    701 => 7,
                    801 => 8,
                    601 => 6,
                    1901 => 19,
                    1001 => 10,
                    2201 => 22,
                    1501 => 15,
                    901 => 9,
                ];

        $old_avaluo = OldAvaluo::create([
            'año' => $avaluo['ania_019'],
            'folio' => $avaluo['cona_019'],
            'usuario' => $avaluo['cvev_019'],
            'estado' => $avaluo['esta_019'],
            'region_catastral' => $regiones[$avaluo['ofna_019']],
            'municipio' => $avaluo['mpio_019'],
            'zona_catastral' => $avaluo['zcat_019'],
            'localidad' => $avaluo['locl_019'],
            'sector' => $avaluo['sect_019'],
            'manzana' => $avaluo['mzna_019'],
            'predio' => $avaluo['pred_019'],
            'edificio' => $avaluo['edif_019'],
            'departamento' => $avaluo['dpto_019'],
            'oficina' => $avaluo['ofna_019'],
            'tipo_predio' => $avaluo['tpre_019'],
            'numero_registro' => $avaluo['nreg_019'],
            'uso_1' => $referencias->where('tipo_007', "UP")->where('cvea_007', $avaluo['usop_019'],)->first() ? $referencias->where('tipo_007', "UP")->where('cvea_007', $avaluo['usop_019'],)->first()['desc_007'] : null,
            'uso_2' => $referencias->where('tipo_007', "UP")->where('cvea_007', $avaluo['usp2_019'],)->first() ? $referencias->where('tipo_007', "UP")->where('cvea_007', $avaluo['usp2_019'],)->first()['desc_007'] : null,
            'uso_3' => $referencias->where('tipo_007', "UP")->where('cvea_007', $avaluo['usp3_019'],)->first() ? $referencias->where('tipo_007', "UP")->where('cvea_007', $avaluo['usp3_019'],)->first()['desc_007'] : null,
            'ubicacion_en_manzana' => $referencias->where('tipo_007', "UB")->where('cven_007', $avaluo['ubic_019'],)->first() ? $referencias->where('tipo_007', "UB")->where('cven_007', $avaluo['ubic_019'],)->first()['desc_007'] : null,
            'observaciones' => trim($avaluo['obs1_019']) . trim($avaluo['obs2_019']) . trim($avaluo['obs3_019']),
            'tipo_vialidad' => $referencias->where('tipo_007', "TV")->where('cven_007', $avaluo['tvia_019'],)->first() ? $referencias->where('tipo_007', "TV")->where('cven_007', $avaluo['tvia_019'],)->first()['desc_007'] : null,
            'tipo_asentamiento' => $referencias->where('tipo_007', "AH")->where('cven_007', $avaluo['tase_019'],)->first() ? $referencias->where('tipo_007', "AH")->where('cven_007', $avaluo['tase_019'],)->first()['desc_007'] : null,
            'nombre_vialidad' => trim($avaluo['call_019']),
            'numero_exterior' => trim($avaluo['next_019']),
            'numero_exterior_2' => trim($avaluo['nex2_019']),
            'numero_adicional' => trim($avaluo['nadi_019']),
            'numero_adicional_2' => trim($avaluo['nad2_019']),
            'numero_interior' => trim($avaluo['nint_019']),
            'nombre_asentamiento' => trim($avaluo['colo_019']),
            'codigo_postal' => trim($avaluo['codp_019']),
            'lote_fraccionador' => trim($avaluo['lote_019']),
            'manzana_fraccionador' => trim($avaluo['manz_019']),
            'etapa_fraccionador' => trim($avaluo['zona_019']),
            'nombre_edificio' => trim($avaluo['nedi_019']),
            'clave_edificio' => trim($avaluo['cled_019']),
            'departamento_edificio' => trim($avaluo['ndpt_019']),
            'domicilio_notificacion' => trim($avaluo['nopo_019']) . ' ' . trim($avaluo['nomu_019']) . ' ' . trim($avaluo['cest_019']). ' ' .  trim($avaluo['codp_019']),
        ]);

        Terreno::create([
            'terrenoable_id' => $old_avaluo->id,
            'terrenoable_type' => 'App\Models\OldAvaluo',
            'superficie' => $avaluo['ster_019'],
            'valor_unitario' => $avaluo['valt_019'],
            'valor_terreno' => $avaluo['vter_019']
        ]);

        if($avaluo['vte2_019'] > 0){

            Terreno::create([
                'terrenoable_id' => $old_avaluo->id,
                'terrenoable_type' => 'App\Models\OldAvaluo',
                'superficie' => $avaluo['ste2_019'],
                'valor_unitario' => $avaluo['val2_019'],
                'valor_terreno' => $avaluo['vte2_019']
            ]);

        }

        if($avaluo['dpto_019'] > 0){

            $avaluo_padre = DB::connection('sqlsrv')->table('ctava019')
                            ->where('mpio_019', $avaluo['mpio_019'])
                            ->where('zcat_019', $avaluo['zcat_019'])
                            ->where('locl_019', $avaluo['locl_019'])
                            ->where('sect_019', $avaluo['sect_019'])
                            ->where('mzna_019', $avaluo['mzna_019'])
                            ->where('pred_019', $avaluo['pred_019'])
                            ->where('edif_019', 0)
                            ->where('dpto_019', 0)
                            ->first();

            if($avaluo_padre){

                TerrenosComun::create([
                    'terrenos_comunsable_id' => $old_avaluo->id,
                    'terrenos_comunsable_type' => 'App\Models\OldAvaluo',
                    'area_terreno_comun' => $avaluo_padre->stot_019,
                    'indiviso_terreno' => $avaluo_padre->ipre_019,
                    'valor_unitario' => $avaluo_padre->valt_019,
                    'superficie_proporcional' => $avaluo_padre->prot_019,
                    'valor_terreno_comun' => $avaluo_padre->prot_019 * $avaluo_padre->valt_019
                ]);

            }

        }

        $construcciones = DB::connection('sqlsrv')->table('ctcnt020')
                            ->where('mpio_020', $avaluo['mpio_019'])
                            ->where('zcat_020', $avaluo['zcat_019'])
                            ->where('locl_020', $avaluo['locl_019'])
                            ->where('sect_020', $avaluo['sect_019'])
                            ->where('mzna_020', $avaluo['mzna_019'])
                            ->where('pred_020', $avaluo['pred_019'])
                            ->where('edif_020', $avaluo['edif_019'])
                            ->where('dpto_020', $avaluo['dpto_019'])
                            ->get();

        if($construcciones->count()){

            foreach ($construcciones as $construccion) {

                Construccion::create([
                    'construccionable_id' => $old_avaluo->id,
                    'construccionable_type' => 'App\Models\OldAvaluo',
                    'referencia' => $construccion->rcon_020,
                    'tipo' => $construccion->tipo_020,
                    'uso' => $construccion->usoc_020,
                    'estado' => $construccion->grac_020,
                    'calidad' => $construccion->cali_020,
                    'niveles' => $construccion->nive_020,
                    'superficie' => $construccion->scon_020,
                    'valor_unitario' => $construccion->valc_020,
                    'valor_construccion' => $construccion->valc_020 * $construccion->scon_020,
                ]);

            }

        }


        if($avaluo['dpto_019'] > 0){

            $construcciones_padre = DB::connection('sqlsrv')->table('ctcnt020')
                            ->where('mpio_020', $avaluo['mpio_019'])
                            ->where('zcat_020', $avaluo['zcat_019'])
                            ->where('locl_020', $avaluo['locl_019'])
                            ->where('sect_020', $avaluo['sect_019'])
                            ->where('mzna_020', $avaluo['mzna_019'])
                            ->where('pred_020', $avaluo['pred_019'])
                            ->where('edif_020', 0)
                            ->where('dpto_020', 0)
                            ->get();

            foreach ($construcciones_padre as $construccion_padre) {

                ConstruccionesComun::create([
                    'construcciones_comunsable_id' => $old_avaluo->id,
                    'construcciones_comunsable_type' => 'App\Models\OldAvaluo',
                    'area_comun_construccion' => $construccion_padre->scon_020,
                    'superficie_proporcional' => $avaluo['proc_019'],
                    'indiviso_construccion' => $avaluo['icon_019'],
                    'valor_clasificacion_construccion' => $construccion_padre->valc_020,
                    'valor_construccion_comun' => $avaluo['proc_019'] * $construccion_padre->valc_020,
                    'calidad' => $construccion_padre->cali_020,
                    'estado' => $construccion_padre->grac_020,
                    'uso' => $construccion_padre->usoc_020,
                    'tipo' => $construccion_padre->tipo_020
                ]);

            }

        }

        $progressbar->advance();

    }

    $progressbar->finish();

    $this->info('Finaliza: ' . now());

});

Artisan::command('traslados', function(){

    $count = 0;

    $traslados = Traslado::with('predio')->get();

    $progressbar = $this->output->createProgressBar($traslados->count());

    $progressbar->start();

    foreach($traslados as $traslado){

        try {

            $aviso = (new SistemaTramitesLineaService())->consultarAviso2($traslado->aviso_stl);

            if(! isset($aviso)){

                $this->info("Aviso: " . $traslado->aviso_stl . ' no existe. Traslado: ' . $traslado->id);

            }

            if($traslado->acto != $aviso['acto'] || $traslado->estado != $aviso['estado']){

                $traslado->update([
                    'acto' => $aviso['acto'],
                    'estado' => $aviso['estado']
                ]);

            }

            $progressbar->advance();

            $count ++;

        } catch (\Throwable $th) {
            Log::error($th);
            $this->info($th->getMessage());

        }

    }

    $progressbar->finish();

    $this->info($count);

});

Artisan::command('cartografia', function(){

    $disk = Storage::disk('s3');

    $client = $disk->getClient();

    $bucket = config('filesystems.disks.s3.bucket');

    $progressbar = $this->output->createProgressBar(99);

    $progressbar->start();

    for ($i=1; $i <= 99; $i++) {

        $sector = str_pad($i, 2, '0', STR_PAD_LEFT);

        $ruta = 'sgc/cartografia/1801/Sec' . $sector;

        $prefix = $sector . '-';

        $fullPrefix = ltrim("{$ruta}/{$prefix}", '/');

        $urls = [];

        $params = [
            'Bucket' => $bucket,
            'Prefix' => $fullPrefix,
        ];

        $paginator = $client->getPaginator('ListObjectsV2', $params);

        foreach ($paginator as $page) {

            foreach ($page['Contents'] ?? [] as $object) {

                $urls[] = $object['Key'];

            }

        }

        foreach($urls as $url){

            Cartografia::create([
                'oficina_id' => 69,
                'sector' => $sector,
                'url' => $url,
            ]);

        }

        $progressbar->advance();

    }

    $progressbar->finish();

});

Artisan::command('inactivar_usuarios', function(){

    $usuarios = User::all();

    foreach ($usuarios as $usuario) {

        if($usuario->hasRole('Administrador')) continue;

        $usuario->update(['estado' => 'inactivo']);

    }

});

Artisan::command('predios', function(){

    $count = 0;

    $predios = Predio::select('id', 'superficie_total_terreno', 'localidad', 'oficina', 'tipo_predio', 'numero_registro')
                        ->where('superficie_total_terreno', '>', 4000)
                        ->where('oficina', 101)
                        ->whereHas('propietarios', function($q){
                            $q->whereHas('persona', function($q){
                                $q->where('razon_social', 'GOBIERNO DEL ESTADO DE MICHOACÁN DE OCAMPO');
                            });
                        })
                        ->get();

    $progressbar = $this->output->createProgressBar($predios->count());

    $progressbar->start();

    foreach($predios as $predio){

        $this->info($predio->cuentaPredial() . ' Superficie: ' . $predio->superficie_total_terreno);

        $progressbar->advance();

        $count ++;

    }

    $this->info($count);

    $progressbar->finish();

});

