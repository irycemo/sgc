<x-dialog-modal wire:model="modal_notarias" maxWidth="sm">

    <x-slot name="title">

        Asociar notaria al trámite

    </x-slot>

    <x-slot name="content">

        <div class="flex flex-col md:flex-row justify-between md:space-x-3 mb-5">

            <x-input-group for="usuario_tramites_liena_id" label="Notaria" :error="$errors->first('usuario_tramites_liena_id')" class="w-full">

                <x-input-select id="usuario_tramites_liena_id" wire:model="usuario_tramites_liena_id" class="w-full">

                    <option value="">Seleccione una opción</option>

                    @foreach ($notarias as $notaria_item)

                        <option value="{{ $notaria_item->entidad_id }}">{{ $notaria_item->numero }} - {{ $notaria_item->notario }}</option>

                    @endforeach

                </x-input-select>

            </x-input-group>

        </div>

    </x-slot>

    <x-slot name="footer">

        <div class="flex gap-3">

            <x-button-blue
                wire:click="asociarNotaria"
                wire:loading.attr="disabled"
                wire:target="asociarNotaria">

                <img wire:loading wire:target="asociarNotaria" class="mx-auto h-4 mr-1" src="{{ asset('storage/img/loading3.svg') }}" alt="Loading">

                Asociar
            </x-button-blue>

            <x-button-red
                wire:click="$toggle('modal_notarias')"
                wire:loading.attr="disabled"
                wire:target="$toggle('modal_notarias')"
                type="button">
                Cerrar
            </x-button-red>

        </div>

    </x-slot>

</x-dialog-modal>
