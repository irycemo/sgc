<?php

namespace App\Livewire\Admin;

use App\Models\Role;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Gate;
use App\Models\User;
use App\Models\Oficina;
use Livewire\Component;
use App\Models\Permission;
use Livewire\WithPagination;
use App\Constantes\Constantes;
use App\Traits\ComponentesTrait;
use App\Mail\RegistroUsuarioMail;
use Livewire\Attributes\Computed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class Usuarios extends Component
{

    use WithPagination;
    use ComponentesTrait;

    public $roles;
    public $role;
    public $areas_adscripcion;
    public $oficinas;
    public $modalPermisos = false;
    public $listaDePermisos = [];
    public $permisos;

    public User $modelo_editar;

    public $name = '';
    public $email = '';
    public $estado = '';
    public $oficina_id = '';
    public $area = '';
    public $valuador = false;

    public $filters = [
        'rol' => '',
        'oficina' => '',
        'area' => ''
    ];

    protected array $columnasOrdenables = [
        'id', 'name', 'clave', 'email', 'oficina_id', 'area', 'estado', 'valuador', 'created_at', 'updated_at'
    ];

    protected function rules(){

        $rolValuadorId = (int) Role::where('name', Constantes::ROL_VALUADOR)->value('id');

        $esValuador = (int) $this->role === $rolValuadorId;

        return [
            'name' => 'required|string|max:255',
            'email' => 'required|email:rfc5322|' .
                ($this->modelo_editar->exists()
                ? "unique:users,email,{$this->modelo_editar->id}"
                : 'unique:users,email'),
            'estado' => 'required|in:activo,inactivo',
            'role' => 'required|exists:roles,id',
            'oficina_id' => 'required|numeric|exists:oficinas,id',
            'area' => [
                'required',
                function (string $attribute, mixed $value, \Closure $fail) {

                    if (! in_array($value, Constantes::AREAS_ADSCRIPCION, true)) {

                        $fail('El área de adscripción no es válida.');

                    }

                }
            ],
            'valuador' => [
                'boolean',
                // Bidireccional: obligatorio solo para el rol Valuador,
                // y prohibido para el resto (un checkbox "false" no pasa
                // por las reglas accepted/prohibited).
                function (string $attribute, mixed $value, \Closure $fail) use ($esValuador) {

                    $activado = in_array($value, [true, 1, '1', 'yes', 'on'], true);

                    if ($esValuador && ! $activado) {

                        $fail('Debe marcar la opción de valuador.');

                    }

                    /* if (! $esValuador && $activado) {

                        $fail('El valor de valuador solo está permitido para el rol ' . Constantes::ROL_VALUADOR . '.');

                    } */

                }
            ],
        ];
    }

    protected $validationAttributes  = [
        'name' => 'nombre',
        'email' => 'correo electrónico',
        'estado' => 'estado',
        'role' => 'rol',
        'oficina_id' => 'oficina',
        'area' => 'área de adscripción',
        'valuador' => 'valuador'
    ];

    protected function autorizar(string $permiso): void
    {
        abort_unless(Gate::check($permiso), 403, 'No está autorizado para realizar esta acción.');
    }

    public function updatedPagination():void
    {
        $this->pagination = min(max((int) $this->pagination, 10), 100);
        $this->resetPage();
    }

    public function updatedFilters():void
    {
        $this->resetPage();
    }

    public function crearModeloVacio(){
        $this->modelo_editar =  User::make([
            'valuador' => false
        ]);
    }

    public function abrirModalEditar(User $modelo){

        $this->autorizar('Editar usuario');

        $this->resetearTodo();
        $this->modal = true;
        $this->editar = true;
        $this->modelo_editar = $modelo;

        $this->name = (string) $modelo->name;
        $this->email = (string) $modelo->email;
        $this->estado = (string) $modelo->estado;
        $this->oficina_id = $modelo->oficina_id;
        $this->area = (string) $modelo->area;
        $this->valuador = (bool) $modelo->valuador;

        $this->role = $modelo->roles->first()?->id ?? '';

    }

    public function abrirModalPermisos(User $modelo){

        $this->autorizar('Editar permisos');

        $this->resetearTodo();
        $this->modalPermisos = true;
        $this->modelo_editar = $modelo;

        $this->listaDePermisos = $modelo->getAllPermissions()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

    }

    public function asignar(){

        $this->autorizar('Editar permisos');

        try {

            // Una sola consulta para resolver los permisos y un sync
            // en lugar de N revokes + N asignaciones.
            $permisos = Permission::whereIn('id', $this->listaDePermisos)
                ->pluck('name')
                ->all();

            DB::transaction(function () use ($permisos) {

                $this->modelo_editar->syncPermissions($permisos);

            });

            $this->resetearTodo();

            $this->dispatch('mostrarMensaje', ['success', "Se actualizaron los permisos con éxito."]);

        } catch (\Throwable $th) {

            Log::error(
                "Error al actualizar permisos del usuario.",
                [
                    'message' => $th->getMessage(),
                    'usuario_id' => $this->modelo_editar->id,
                    'usuario' => auth()->user()->name,
                    'exception' => $th->getTraceAsString()
                ]
            );

            $this->dispatch('mostrarMensaje', ['error', "Ha ocurrido un error."]);
            $this->resetearTodo();
        }

    }

    public function guardar(){

        $this->autorizar('Crear usuario');

        $this->validate();

        if($this->revisarUsuariosUnicos()) return;

        if(User::where('name', $this->name)->exists()){

            $this->dispatch('mostrarMensaje', ['error', "El usuario " . $this->name . " ya está registrado."]);

            $this->resetearTodo();

            return;

        }

        try {

            $password = Str::password(12);

            DB::transaction(function () use ($password) {

                if(!app()->isProduction()){

                    $this->modelo_editar->email_verified_at = now();

                }

                $this->modelo_editar->fill([
                    'name' => $this->name,
                    'email' => $this->email,
                    'estado' => $this->estado,
                    'oficina_id' => $this->oficina_id,
                    'area' => $this->area,
                    'valuador' => $this->valuador,
                    'password' => $password,
                    'creado_por' => auth()->id(),
                ]);

                $this->modelo_editar->clave = (int) DB::table('users')->lockForUpdate()->max('clave') + 1;

                $this->modelo_editar->save();

                $this->modelo_editar->auditAttach('roles', $this->role);

            });

            Mail::to($this->modelo_editar->email)->queue(new RegistroUsuarioMail($this->modelo_editar, $password));

            $this->resetearTodo();

            $this->dispatch('mostrarMensaje', ['success', "El usuario se creó con éxito."]);

        } catch (\Throwable $th) {

            Log::error(
                "Error al crear usuario.",
                [
                    'message' => $th->getMessage(),
                    'usuario' => auth()->user()->name,
                    'exception' => $th->getTraceAsString()
                ]
            );

            $this->dispatch('mostrarMensaje', ['error', "Ha ocurrido un error."]);
            $this->resetearTodo();
        }

    }

    public function actualizar(){

        $this->autorizar('Editar usuario');

        $this->validate();

        if($this->revisarUsuariosUnicos()) return;

        $emailAnterior = (string) $this->modelo_editar->email;

        try{

            DB::transaction(function () {

                $this->modelo_editar->fill([
                    'name' => $this->name,
                    'email' => $this->email,
                    'estado' => $this->estado,
                    'oficina_id' => $this->oficina_id,
                    'area' => $this->area,
                    'valuador' => $this->valuador,
                ]);

                $this->modelo_editar->actualizado_por = auth()->id();

                $this->modelo_editar->save();

                $this->modelo_editar->auditSync('roles', $this->role);

            });

            if($this->modelo_editar->email !== $emailAnterior){

                $password = Str::password(12);

                $this->modelo_editar->forceFill(['password' => $password])->save();

                Mail::to($this->modelo_editar->email)->queue(new RegistroUsuarioMail($this->modelo_editar, $password));

            }

            $this->resetearTodo(true);

            $this->dispatch('mostrarMensaje', ['success', "El usuario se actualizó con éxito."]);

        } catch (\Throwable $th) {

            Log::error(
                "Error al actualizar usuario.",
                [
                    'message' => $th->getMessage(),
                    'usuario' => auth()->user()->name,
                    'exception' => $th->getTraceAsString()
                ]
            );

            $this->dispatch('mostrarMensaje', ['error', "Ha ocurrido un error."]);
            $this->resetearTodo();
        }

    }

    public function borrar(){

        $this->autorizar('Borrar usuario');

        $usuario = User::find($this->selected_id);

        if(! $usuario){

            $this->dispatch('mostrarMensaje', ['error', "El usuario no existe."]);

            $this->resetearTodo(true);

            return;

        }

        try{

            $usuario->delete();

            $this->resetearTodo(true);

            $this->dispatch('mostrarMensaje', ['success', "El usuario se eliminó con éxito."]);

        } catch (\Throwable $th) {

            Log::error(
                "Error al borrar usuario.",
                [
                    'message' => $th->getMessage(),
                    'usuario' => auth()->user()->name,
                    'exception' => $th->getTraceAsString()
                ]
            );

            $this->dispatch('mostrarMensaje', ['error', "Ha ocurrido un error."]);
            $this->resetearTodo();
        }

    }

    public function resetearPassword($id){

        $this->autorizar('Reestablecer contraseña');

        try{

            $usuario = User::find($id);

            $usuario->password = bcrypt('sistema');

            Mail::to($usuario->email)->send(new RegistroUsuarioMail($usuario));

            $usuario->save();

            $this->resetearTodo($borrado = true);

            $this->dispatch('mostrarMensaje', ['success', "La contraseña se reestableció con éxito."]);

        } catch (\Throwable $th) {

            Log::error(
                "Error al resetear contraseña",
                 [
                    'message' => $th->getMessage(),
                    'usuario' => auth()->user()->name,
                    'exception' => $th->getTraceAsString()
                ]
            );

            $this->dispatch('mostrarMensaje', ['error', "Ha ocurrido un error."]);

            $this->resetearTodo();

        }

    }

    public function revisarUsuariosUnicos(){

        $role = Role::find($this->role)->first();

        if(
            $role->name == 'Jefe de departamento' &&
            $this->area == 'Departamento de Valuación' &&
            User::where('status', 'activo')
                    ->whereHas('roles', function($q){ $q->where('name', 'Jefe de departamento'); })
                    ->where('area', 'Departamento de Valuación')
                    ->exist()
        ){

            $this->dispatch('mostrarMensaje', ['error', "Solo puede haber un Jefe de departamento de valuación activo a la vez."]);

            return true;

        }

        if(
            $role->name == 'Jefe de departamento' &&
            $this->area == 'Departamento de Gestión Catastral' &&
            User::where('status', 'activo')
                    ->whereHas('roles', function($q){ $q->where('name', 'Jefe de departamento'); })
                    ->where('area', 'Departamento de Gestión Catastral')
                    ->exist()
        ){

            $this->dispatch('mostrarMensaje', ['error', "Solo puede haber un Jefe de departamento de gestión catastral activo a la vez."]);

            return true;

        }

        if(
            $role->name == 'Jefe de departamento' &&
            $this->area == 'Departamento de Registro de Cartografía' &&
            User::where('status', 'activo')
                    ->whereHas('roles', function($q){ $q->where('name', 'Jefe de departamento'); })
                    ->where('area', 'Departamento de Registro de Cartografía')
                    ->exist()
        ){

            $this->dispatch('mostrarMensaje', ['error', "Solo puede haber un Jefe de departamento de registro de cartografía activo a la vez."]);

            return true;

        }

        if(
            $role->name == 'Jefe de departamento' &&
            $this->area == 'Departamento de Anotaciones y Trámites Administrativos' &&
            User::where('status', 'activo')
                    ->whereHas('roles', function($q){ $q->where('name', 'Jefe de departamento'); })
                    ->where('area', 'Departamento de Anotaciones y Trámites Administrativos')
                    ->exist()
        ){

            $this->dispatch('mostrarMensaje', ['error', "Solo puede haber un Jefe de departamento de anotaciones y trámites administrativos activo a la vez."]);

            return true;

        }

        if(
            $role->name == 'Jefe de departamento' &&
            $this->area == 'Departamento de Operación y Desarrollo de Sistemas' &&
            User::where('status', 'activo')
                    ->whereHas('roles', function($q){ $q->where('name', 'Jefe de departamento'); })
                    ->where('area', 'Departamento de Operación y Desarrollo de Sistemas')
                    ->exist()
        ){

            $this->dispatch('mostrarMensaje', ['error', "Solo puede haber un Jefe de departamento de operación y desarrollo de sistemas activo a la vez."]);

            return true;

        }

        if(
            $role->name == 'Director' &&
            User::where('status', 'activo')
                    ->whereHas('roles', function($q){ $q->where('name', 'Director'); })
                    ->exist()
        ){

            $this->dispatch('mostrarMensaje', ['error', "Solo puede haber un director activo a la vez."]);

            return true;

        }

        if(
            $role->name == 'Director general' &&
            User::where('status', 'activo')
                    ->whereHas('roles', function($q){ $q->where('name', 'Director general'); })
                    ->exist()
        ){

            $this->dispatch('mostrarMensaje', ['error', "Solo puede haber un director general activo a la vez."]);

            return true;

        }

    }

    public function mount(){

        $this->crearModeloVacio();

        array_push(
            $this->fields,
            'role', 'listaDePermisos', 'modalPermisos',
            'name', 'email', 'estado', 'oficina_id', 'area', 'valuador',
            'selected_id'
        );

        $this->roles = Role::where('name', '!=', Constantes::ROL_ADMINISTRADOR)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $this->areas_adscripcion = Constantes::AREAS_ADSCRIPCION;

        sort($this->areas_adscripcion);

        $this->permisos = Permission::all()
            ->groupBy(fn ($permiso) => $permiso->area)
            ->all();

        $this->oficinas = Oficina::select('oficina', 'id', 'nombre')->whereNUll('cabecera')->orderBy('nombre')->get();

    }

    #[Computed]
    public function usuarios(){

        $sort = in_array($this->sort, $this->columnasOrdenables, true)
            ? $this->sort
            : 'id';

        $direction = in_array(strtolower((string) $this->direction), ['asc', 'desc'], true)
            ? strtolower((string) $this->direction)
            : 'desc';

        return User::select('id', 'name', 'email', 'clave', 'profile_photo_path', 'oficina_id', 'area', 'estado', 'valuador', 'created_at', 'updated_at', 'creado_por', 'actualizado_por')
                        ->with('creadoPor:id,name', 'actualizadoPor:id,name', 'oficina:id,oficina,nombre')
                        ->where(function($q){
                            $q->where('name', 'LIKE', '%' . $this->search . '%')
                                ->orWhere('clave', 'LIKE', '%' . $this->search . '%')
                                ->orWhere('email', 'LIKE', '%' . $this->search . '%');
                        })
                        ->when($this->filters['rol'], fn($q, $rol) => $q->whereHas('roles', function($q) use($rol){ $q->where('name', $rol); }))
                        ->when($this->filters['oficina'], fn($q, $oficina) => $q->whereHas('oficina', function($q) use($oficina){ $q->where('nombre', $oficina); }))
                        ->when($this->filters['area'], fn($q, $area) => $q->where('area', $area))
                        ->orderBy($sort, $direction)
                        ->paginate($this->pagination);

    }

    public function render()
    {
        return view('livewire.admin.usuarios')->extends('layouts.admin');

    }

}
