<?php

namespace App\Jobs\Valuacion;

use App\Traits\Valuacion\CrearMacroMicroTrait;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CrearMacroMicroJob implements ShouldQueue
{

    use Queueable;
    use CrearMacroMicroTrait;


    /**
     * Create a new job instance.
     */
    public function __construct(public int $avaluo_id, public string $lat, public string $lon)
    {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {

        $this->generarImagenesLocalizacion($this->avaluo_id, $this->lat, $this->lon);

    }

}
