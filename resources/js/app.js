import './modal-permisos'
import './confirmar'

// Toasts: los componentes Livewire hacen $this->dispatch('toast', type: ..., message: ...)
// (ver App\Traits\NotificaUi). Reemplaza a Flux::toast y livewire-alert.
const ICONOS_TOAST = {
    success: 'M5 13l4 4L19 7',
    error: 'M6 18L18 6M6 6l12 12',
    warning: 'M12 8v5m0 3.5h.01',
    info: 'M12 11v6m0-9.5h.01',
    aviso: 'M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.73 21a2 2 0 0 1-3.46 0',
}

// Toast propio: entra deslizando, ícono animado según el tipo y barra de tiempo; se pausa con el mouse.
// Opcionales: titulo (en negrita arriba) y url + accion (botón que lleva a esa pantalla).
function mostrarToast({ type = 'success', message = '', timer = 2500, titulo = '', url = '', accion = '' }) {
    let pila = document.getElementById('sirex-toasts')
    if (!pila) {
        pila = document.createElement('div')
        pila.id = 'sirex-toasts'
        pila.className = 'sirex-toasts'
        pila.setAttribute('role', 'status')
        pila.setAttribute('aria-live', 'polite')
        document.body.appendChild(pila)
    }

    const tipo = ICONOS_TOAST[type] ? type : 'info'
    const toast = document.createElement('div')
    toast.className = 'sirex-toast'
    toast.dataset.tipo = tipo
    toast.style.setProperty('--dur', `${timer}ms`)
    toast.innerHTML = `
        <span class="sirex-toast-icono"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path class="sirex-trazo" d="${ICONOS_TOAST[tipo]}"/></svg></span>
        <span class="sirex-toast-texto"></span>
        <span class="sirex-toast-barra"></span>`
    const texto = toast.querySelector('.sirex-toast-texto')
    texto.textContent = message
    if (titulo) {
        const t = document.createElement('strong')
        t.className = 'sirex-toast-titulo'
        t.textContent = titulo
        texto.prepend(t)
    }
    if (url) {
        const ir = document.createElement('a')
        ir.className = 'sirex-toast-ir'
        ir.href = url
        ir.setAttribute('wire:navigate', '')
        ir.textContent = accion || 'Ver'
        texto.append(document.createElement('br'), ir)
    }
    pila.appendChild(toast)

    let cierre = null
    const cerrar = () => {
        toast.dataset.saliendo = ''
        toast.addEventListener('animationend', () => toast.remove(), { once: true })
        setTimeout(() => toast.remove(), 400)
    }
    const programar = () => { cierre = setTimeout(cerrar, timer) }
    programar()
    toast.addEventListener('mouseenter', () => { clearTimeout(cierre); toast.querySelector('.sirex-toast-barra').style.animationPlayState = 'paused' })
    toast.addEventListener('mouseleave', () => { toast.querySelector('.sirex-toast-barra').style.animationPlayState = 'running'; programar() })
    toast.addEventListener('click', cerrar)
}

window.mostrarToast = mostrarToast

document.addEventListener('livewire:init', () => {
    Livewire.on('toast', (datos) => mostrarToast(datos))

    // Sesión vencida (419) en una acción de Livewire: en vez del confirm() en inglés de Livewire, el cartel propio.
    let avisado = false
    Livewire.interceptRequest(({ onError }) => {
        onError(({ response, preventDefault }) => {
            if (response.status !== 419) return
            preventDefault()
            if (avisado) return
            avisado = true
            window.confirmar({
                titulo: 'Tu sesión venció',
                texto: 'Pasó mucho tiempo sin actividad. Volvé a cargar la página; lo que no llegaste a guardar hay que cargarlo otra vez.',
                boton: 'Volver a cargar',
                cancelar: 'Ahora no',
            }).then((ok) => { avisado = false; if (ok) window.location.reload() })
        })
    })
})

// Luz que sigue al mouse sobre las tarjetas (.sirex-glass-card). Un solo listener
// delegado y como mucho una actualización por frame; se desactiva en pantallas táctiles
// y si el usuario pidió reducir el movimiento.
if (window.matchMedia('(pointer: fine)').matches && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    let frame = null
    let evento = null

    document.addEventListener('pointermove', (e) => {
        evento = e
        if (frame) return

        frame = requestAnimationFrame(() => {
            frame = null
            const tarjeta = evento.target instanceof Element ? evento.target.closest('.sirex-glass-card') : null
            if (!tarjeta) return

            const caja = tarjeta.getBoundingClientRect()
            tarjeta.style.setProperty('--mx', `${evento.clientX - caja.left}px`)
            tarjeta.style.setProperty('--my', `${evento.clientY - caja.top}px`)
        })
    }, { passive: true })
}

// Tema: 'light' | 'dark' guardado en localStorage; sin valor = sigue al sistema.
// El script inline de partials/head aplica la clase antes de pintar (sin parpadeo).
window.aplicarTema = function (tema) {
    try {
        if (tema === 'light' || tema === 'dark') {
            localStorage.setItem('theme', tema)
        } else {
            localStorage.removeItem('theme')
        }
    } catch (e) {
        // localStorage bloqueado: el tema se aplica igual en esta página.
    }

    const oscuro = tema === 'dark'
        || ((tema !== 'light') && window.matchMedia('(prefers-color-scheme: dark)').matches)

    document.documentElement.classList.toggle('dark', oscuro)
    window.dispatchEvent(new CustomEvent('theme-changed', { detail: { dark: oscuro, tema } }))
}

function reaplicarTema() {
    let tema = null
    let legible = false
    try {
        tema = localStorage.getItem('theme')
        legible = localStorage.getItem('legibilidad') === '1'
    } catch (e) {
        // localStorage bloqueado: se sigue al sistema.
    }
    const oscuro = tema === 'dark' || (!tema && window.matchMedia('(prefers-color-scheme: dark)').matches)
    document.documentElement.classList.toggle('dark', oscuro)
    document.documentElement.classList.toggle('sirex-legible', legible)
}

// wire:navigate copia los atributos del <html> que manda el servidor (sin la clase 'dark') y
// no vuelve a correr el script inline del <head>: hay que reaplicar el tema en cada navegación.
// onSwap lo hace antes de pintar (sin parpadeo); 'navigated' queda de respaldo.
document.addEventListener('livewire:navigating', (e) => {
    e.detail?.onSwap?.(reaplicarTema)
})
document.addEventListener('livewire:navigated', reaplicarTema)

window.temaActual = function () {
    try {
        return localStorage.getItem('theme') || 'system'
    } catch (e) {
        return 'system'
    }
}

window.aplicarLegibilidad = function (activo) {
    const habilitado = Boolean(activo)
    try {
        if (habilitado) {
            localStorage.setItem('legibilidad', '1')
        } else {
            localStorage.removeItem('legibilidad')
        }
    } catch (e) {
        // localStorage bloqueado: se aplica igual en esta página.
    }

    document.documentElement.classList.toggle('sirex-legible', habilitado)
    window.dispatchEvent(new CustomEvent('legibilidad-changed', { detail: { activo: habilitado } }))
}

window.legibilidadActiva = function () {
    try {
        return localStorage.getItem('legibilidad') === '1'
    } catch (e) {
        return false
    }
}
