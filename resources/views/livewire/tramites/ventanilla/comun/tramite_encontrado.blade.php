<div class="bg-white dark:bg-gray-800 p-3 rounded-lg  shadow-md">

    <h1 class="text-lg tracking-widest rounded-xl border-gray-500 dark:border-gray-600 text-center mb-5">Trámite</h1>

    @include('livewire.tramites.ventanilla.comun.tramite')

    @if ($tramite->observaciones)

        <div class="rounded-lg bg-gray-100 dark:bg-gray-900 py-1 px-2 my-3">

            <strong>Observaciones:</strong>

            <p>{{ $tramite->observaciones }}</p>

        </div>

    @endif

    @if ($tramite->predios->count())

        <div class="rounded-lg bg-gray-100 dark:bg-gray-900 py-1 px-2 my-3">

            <strong>Predios:</strong>

            @foreach ($tramite->predios as $predio)

                {{ $predio->cuentaPredial() }},

            @endforeach


        </div>

    @endif

    <div class="mt-4 text-right">

        {{-- @if (in_array($tramite->estado, ['nuevo', 'rechazado', 'expirado']))

            <button
                wire:click="editarTramite"
                wire:loading.attr="disabled"
                wire:target="editarTramite"
                type="button"
                class="bg-green-400 hover:shadow-lg text-white font-bold px-4 py-2 rounded text-sm hover:bg-green-700 focus:outline-none ">
                <img wire:loading wire:target="editarTramite" class="mx-auto h-4 mr-1" src="{{ asset('storage/img/loading3.svg') }}" alt="Loading">
                Editar
            </button>

        @endif --}}

        @if (!$tramite->fecha_pago)

            <button
                wire:click="reimprimir"
                wire:loading.attr="disabled"
                wire:target="reimprimir"
                type="button"
                class="bg-blue-400 hover:shadow-lg text-white font-bold px-4 py-2 rounded text-sm hover:bg-blue-700 focus:outline-none ">
                <img wire:loading wire:target="reimprimir" class="mx-auto h-4 mr-1" src="{{ asset('storage/img/loading3.svg') }}" alt="Loading">
                Reimprimir
            </button>

            <button
                wire:click="validarPago"
                wire:loading.attr="disabled"
                wire:target="validarPago"
                type="button"
                class="bg-red-400 hover:shadow-lg text-white font-bold px-4 py-2 rounded text-sm hover:bg-red-700 focus:outline-none ">
                <img wire:loading wire:target="validarPago" class="mx-auto h-4 mr-1" src="{{ asset('storage/img/loading3.svg') }}" alt="Loading">
                Validar
            </button>

        @endif

        @if(! $tramite->usuario_tramites_linea_id)

            <button
                wire:click="abrirModalNotarias({{ $tramite->id }})"
                wire:loading.attr="disabled"
                wire:target="abrirModalNotarias({{ $tramite->id }})"
                type="button"
                class="bg-blue-400 hover:shadow-lg text-white font-bold px-4 py-2 rounded text-sm hover:bg-blue-700 focus:outline-none ">
                <img wire:loading wire:target="abrirModalNotarias({{ $tramite->id }})" class="mx-auto h-4 mr-1" src="{{ asset('storage/img/loading3.svg') }}" alt="Loading">
                Asociar notaria
            </button>

        @endif

    </div>

</div>
