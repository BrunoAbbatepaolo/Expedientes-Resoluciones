<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public $profilePhoto = null;

    public $currentPhoto = null;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->currentPhoto = Auth::user()->profile_photo_path;
    }

    /** Reglas de la foto: solo formatos que el navegador muestra y Livewire puede previsualizar. */
    private const REGLAS_FOTO = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024']; // Máximo 1MB

    /**
     * Valida la foto apenas se sube (antes de previsualizarla); si no sirve, la descarta
     * y muestra el error en pantalla en vez de romper la vista previa.
     */
    public function updatedProfilePhoto(): void
    {
        try {
            $this->validateOnly('profilePhoto', ['profilePhoto' => self::REGLAS_FOTO]);
        } catch (ValidationException $e) {
            $this->reset('profilePhoto');

            throw $e;
        }
    }

    /**
     * Actualiza únicamente la foto de perfil. Nombre, apellido, email, legajo y oficina
     * los administra el sistema y no son editables por el usuario.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $this->validate([
            'profilePhoto' => self::REGLAS_FOTO,
        ]);

        if ($this->profilePhoto) {
            if ($user->profile_photo_path && Storage::disk('public')->exists($user->profile_photo_path)) {
                Storage::disk('public')->delete($user->profile_photo_path);
            }

            $path = $this->profilePhoto->store('profile-photos', 'public');
            $user->profile_photo_path = $path;
            $this->currentPhoto = $path;
            $this->profilePhoto = null;
            $user->save();

            $this->dispatch('profile-updated', name: $user->nombre);
            $this->dispatch('toast', type: 'success', message: 'Foto de perfil actualizada.');
        }
    }

    /**
     * Delete the user's profile photo.
     */
    public function deleteProfilePhoto(): void
    {
        $user = Auth::user();

        if ($user->profile_photo_path && Storage::disk('public')->exists($user->profile_photo_path)) {
            Storage::disk('public')->delete($user->profile_photo_path);
        }

        $user->profile_photo_path = null;
        $user->save();

        $this->currentPhoto = null;
        $this->dispatch('profile-photo-deleted');
        $this->dispatch('toast', type: 'success', message: 'Foto eliminada.');
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-settings.layout :heading="__('Perfil')" :subheading="__('Actualizá tu foto de perfil y consultá los datos de tu cuenta')">
        @php $usuario = auth()->user(); @endphp
        <form wire:submit="updateProfileInformation" class="w-full space-y-6">
            <!-- Foto de perfil: el círculo es el botón para elegir una nueva -->
            <div class="flex flex-wrap items-center gap-5">
                <div class="group relative size-24 shrink-0">
                    <div class="size-full overflow-hidden rounded-full ring-4 ring-ipv-gold/40 transition group-hover:ring-ipv-gold">
                        @if ($profilePhoto && $profilePhoto->isPreviewable())
                            <img src="{{ $profilePhoto->temporaryUrl() }}" alt="{{ __('Vista previa de foto') }}" class="h-full w-full object-cover">
                        @elseif ($currentPhoto)
                            <img src="{{ Storage::disk('public')->url($currentPhoto) }}" alt="{{ __('Foto actual') }}" class="h-full w-full object-cover">
                        @else
                            <div class="flex h-full w-full items-center justify-center bg-ipv-gold text-2xl font-bold text-ipv-gold-ink dark:text-ipv-gold-ink-dark">
                                {{ $usuario->initials() }}
                            </div>
                        @endif
                    </div>

                    <input type="file" wire:model="profilePhoto" id="photo-upload" class="hidden" accept="image/jpeg,image/png,image/webp" />
                    <button type="button" onclick="document.getElementById('photo-upload').click();" aria-label="{{ __('Cambiar Foto') }}"
                        class="absolute inset-0 flex items-center justify-center rounded-full bg-[#001428]/55 text-white opacity-0 transition focus-visible:opacity-100 group-hover:opacity-100">
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M3 8a2 2 0 0 1 2-2h1.5l1.2-1.8A1 1 0 0 1 8.5 4h7a1 1 0 0 1 .8.2L17.5 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8Z" /><circle cx="12" cy="12.5" r="3.5" />
                        </svg>
                    </button>

                    <div wire:loading wire:target="profilePhoto" class="absolute inset-0 flex items-center justify-center rounded-full bg-white/70 dark:bg-black/60">
                        <span class="size-6 animate-spin rounded-full border-2 border-ipv-blue border-r-transparent"></span>
                    </div>
                </div>

                <div class="min-w-0 space-y-2">
                    <p class="text-sm font-semibold text-ipv-ink dark:text-ipv-ink-dark">{{ __('Foto de Perfil') }}</p>
                    <p class="sirex-ayuda">JPG, PNG o WebP, hasta 1 MB.</p>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" onclick="document.getElementById('photo-upload').click();" class="sirex-boton sirex-boton-secundario sirex-boton-chico">{{ __('Cambiar Foto') }}</button>
                        @if ($profilePhoto)
                            <button type="button" wire:click="$set('profilePhoto', null)" class="sirex-boton sirex-boton-secundario sirex-boton-chico">{{ __('Cancelar cambio') }}</button>
                        @elseif ($currentPhoto)
                            <button type="button" wire:click="deleteProfilePhoto" data-confirmar="¿Eliminar tu foto de perfil?" data-confirmar-boton="Eliminar" data-confirmar-tono="peligro" class="sirex-boton sirex-boton-chico text-ipv-magenta hover:bg-ipv-magenta/10 dark:text-ipv-magenta-light">{{ __('Eliminar Foto') }}</button>
                        @endif
                    </div>
                    @error('profilePhoto') <p class="sirex-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <!-- Datos de la cuenta (solo lectura) -->
            <div class="space-y-2">
                <dl class="grid gap-3 rounded-xl border border-ipv-blue/10 bg-ipv-blue/[0.03] p-4 text-sm dark:border-white/10 dark:bg-white/[0.03] sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-ipv-ink/50 dark:text-ipv-ink-dark/50">Nombre y apellido</dt>
                        <dd class="font-medium text-ipv-ink dark:text-ipv-ink-dark">{{ $usuario->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-ipv-ink/50 dark:text-ipv-ink-dark/50">Email</dt>
                        <dd class="break-all font-medium text-ipv-ink dark:text-ipv-ink-dark">{{ $usuario->email }}</dd>
                    </div>
                    @if ($usuario->legajo)
                        <div>
                            <dt class="text-xs text-ipv-ink/50 dark:text-ipv-ink-dark/50">Legajo</dt>
                            <dd class="font-medium text-ipv-ink dark:text-ipv-ink-dark">{{ $usuario->legajo }}</dd>
                        </div>
                    @endif
                    @if ($usuario->oficinaAsignada())
                        <div>
                            <dt class="text-xs text-ipv-ink/50 dark:text-ipv-ink-dark/50">Oficina</dt>
                            <dd class="font-medium text-ipv-ink dark:text-ipv-ink-dark">{{ $usuario->oficinaAsignada()->nombre }}</dd>
                        </div>
                    @endif
                </dl>
                <p class="sirex-ayuda">Tus datos de cuenta los administra el sistema. Si alguno está mal, pedile a un administrador que lo corrija.</p>
            </div>

            @if ($profilePhoto)
                <div class="flex items-center gap-3 border-t border-ipv-blue/10 pt-5 dark:border-white/10">
                    <button type="submit" wire:loading.attr="disabled" wire:target="updateProfileInformation" class="sirex-boton sirex-boton-primario">
                        {{ __('Guardar foto') }}
                    </button>
                    <x-action-message class="text-emerald-600 dark:text-emerald-300" on="profile-updated">
                        {{ __('Guardado.') }}
                    </x-action-message>
                </div>
            @endif
        </form>
    </x-settings.layout>
</section>
