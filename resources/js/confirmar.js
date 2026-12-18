// Cartel de confirmación propio (reemplaza a confirm() y wire:confirm, que muestran el cuadro gris del navegador).
// Usa el mismo diseño que los modales de la app (.sirex-modal).
//
// En JS:     if (await confirmar({ titulo, texto, boton, tono })) { ... }
// En Blade:  <button wire:click="borrar(1)" data-confirmar="¿Borrar?" data-confirmar-texto="..."
//                    data-confirmar-boton="Borrar" data-confirmar-tono="peligro">
//            El clic se frena hasta que la persona acepta; después se repite y sigue a wire:click / x-on:click.

const ICONOS = {
    peligro: 'M12 9v4m0 3.5h.01M10.3 3.9 2.4 17.6A2 2 0 0 0 4.1 20.6h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z',
    primario: 'M9 12.5l2 2 4-4.5M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z',
    oro: 'M12 8v4.5m0 3.5h.01M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z',
}

function confirmar(opciones = {}) {
    if (typeof opciones === 'string') opciones = { titulo: opciones }
    const { titulo = '¿Confirmás?', texto = '', boton = 'Aceptar', cancelar = 'Volver' } = opciones
    const tono = ICONOS[opciones.tono] ? opciones.tono : 'primario'

    return new Promise((resolver) => {
        const enfocadoAntes = document.activeElement
        const fondo = document.createElement('div')
        fondo.className = 'sirex-modal-fondo'
        fondo.innerHTML = `
            <div class="sirex-modal sirex-modal-sm ${tono === 'peligro' ? 'sirex-modal-peligro' : ''}" role="alertdialog" aria-modal="true" aria-labelledby="sirex-confirmar-titulo" aria-describedby="sirex-confirmar-texto">
                <div class="sirex-modal-cabeza">
                    <div class="sirex-modal-icono ${tono !== 'primario' ? `sirex-modal-icono-${tono}` : ''}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="${ICONOS[tono]}" /></svg>
                    </div>
                    <div>
                        <h3 id="sirex-confirmar-titulo" class="sirex-modal-titulo"></h3>
                        <p id="sirex-confirmar-texto" class="sirex-modal-subtitulo"></p>
                    </div>
                </div>
                <div class="sirex-modal-pie">
                    <button type="button" data-respuesta="no" class="sirex-boton sirex-boton-secundario"></button>
                    <button type="button" data-respuesta="si" class="sirex-boton ${tono === 'peligro' ? 'sirex-boton-peligro' : 'sirex-boton-primario'}"></button>
                </div>
            </div>`
        fondo.querySelector('.sirex-modal-titulo').textContent = titulo
        const parrafo = fondo.querySelector('.sirex-modal-subtitulo')
        if (texto) parrafo.textContent = texto
        else parrafo.remove()
        fondo.querySelector('[data-respuesta="no"]').textContent = cancelar
        fondo.querySelector('[data-respuesta="si"]').textContent = boton

        const cerrar = (respuesta) => {
            document.removeEventListener('keydown', teclas, true)
            fondo.remove()
            enfocadoAntes?.focus?.({ preventScroll: true })
            resolver(respuesta)
        }
        const teclas = (e) => {
            if (e.key === 'Escape') { e.preventDefault(); cerrar(false) }
            // El foco queda dentro del cartel.
            if (e.key === 'Tab') {
                const [no, si] = fondo.querySelectorAll('button')
                if (e.shiftKey && document.activeElement === no) { e.preventDefault(); si.focus() }
                else if (!e.shiftKey && document.activeElement === si) { e.preventDefault(); no.focus() }
            }
        }
        fondo.addEventListener('click', (e) => {
            if (e.target === fondo) return cerrar(false)
            const b = e.target.closest('[data-respuesta]')
            if (b) cerrar(b.dataset.respuesta === 'si')
        })
        document.addEventListener('keydown', teclas, true)
        document.body.appendChild(fondo)
        // En acciones que borran, el foco arranca en "Volver" para que un Enter de más no confirme.
        fondo.querySelector(tono === 'peligro' ? '[data-respuesta="no"]' : '[data-respuesta="si"]').focus()
    })
}

window.confirmar = confirmar

// data-confirmar: se frena el clic en la fase de captura (antes que wire:click / x-on:click) y, si acepta,
// se vuelve a disparar con una marca para dejarlo pasar.
document.addEventListener('click', async (e) => {
    const el = e.target instanceof Element ? e.target.closest('[data-confirmar]') : null
    if (!el) return
    if (el.dataset.confirmado) { delete el.dataset.confirmado; return }

    e.preventDefault()
    e.stopImmediatePropagation()

    const ok = await confirmar({
        titulo: el.dataset.confirmar,
        texto: el.dataset.confirmarTexto || '',
        boton: el.dataset.confirmarBoton || 'Aceptar',
        tono: el.dataset.confirmarTono || 'primario',
    })
    if (!ok || !el.isConnected) return
    el.dataset.confirmado = '1'
    el.click()
}, true)
