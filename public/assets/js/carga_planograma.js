// public/assets/js/carga_planograma.js
// Pantalla "Carga para lentos". Tres pasos: subir el planograma, completar en
// rojo lo que la maquina exige, y confirmar viendo como va a quedar.
//
// Nota de diseno: este archivo NO decide nada sobre la carga. La validacion
// que cuenta vive en el servidor (planograma_cargar.php vuelve a leer el
// planograma original y a comprobarlo todo). Lo de aqui es para que la
// persona vea lo que falta antes de mandar, no para autorizar nada.
(function () {
    'use strict';

    // Paleta de la leyenda. Son colores de relleno para distinguir productos
    // entre si, no estados: el rojo de "falta algo" nunca sale de aqui.
    const COLORES = [
        '#2CB7A5', '#E8A94B', '#7E9CD8', '#B88CC8', '#79B36B', '#D98F7A',
        '#5FB8C9', '#C9A227', '#9B8FD0', '#6FA8A0', '#D4807F', '#8AA85F',
        '#C98FB0', '#6A9FB5', '#BFA06A', '#8FB89C', '#AE8FA8', '#7FA6C4',
        '#C7A86B', '#90A8B8'
    ];

    const CARRILES_POR_CHAROLA = 9;

    // La caducidad de un medicamento viene impresa como MES/ANIO, sin dia
    // (lo dice la caja: "CAD 06/2027"), y la base guarda fecha completa:
    // el dia 1 lo ponemos nosotros. Criterio del usuario (2026-12-21).
    //
    // Son DOS <select> y no un <input type="month"> porque Firefox no
    // soporta ese tipo: lo degrada a una caja de texto vacia, sin
    // marcador ni calendario, y la pantalla queda inservible justo en el
    // navegador desde el que se carga. Dos listas funcionan en todos y,
    // ademas, no se puede teclear una fecha imposible.
    const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
                   'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    const OPCIONES_MES = MESES.map((nombre, i) => {
        const mm = String(i + 1).padStart(2, '0');
        return `<option value="${mm}">${mm} · ${nombre}</option>`;
    }).join('');

    // Desde el año pasado (puede entrar algo ya caducado, y conviene verlo)
    // hasta doce por delante.
    const OPCIONES_ANIO = (() => {
        const hoy = new Date().getFullYear();
        let salida = '';
        for (let a = hoy - 1; a <= hoy + 12; a++) salida += `<option value="${a}">${a}</option>`;
        return salida;
    })();

    // ------------------------------------------------------------------
    // La ruta del stock, dibujada: de que sucursal sale y a cual entra.
    // La "virtual" no es una sucursal de negocio -- es como el ERP
    // representa a esta maquina -- asi que se dibujan las dos como
    // maquinas y no como dos textos, para que se lea de un vistazo.
    // ------------------------------------------------------------------
    function fichaSucursal(ficha, papel) {
        const f = ficha || {};
        const nombre = f.nombre || '(sin nombre)';
        const cliente = f.cliente || (f.id_cliente ? 'Cliente ' + f.id_cliente : 'sin cliente');
        return `
            <figure class="vend vend-${papel}">
                <span class="vend-papel">${papel === 'origen' ? 'Sale de' : 'Entra en'}</span>
                <div class="vend-cuerpo">
                    <div class="vend-cristal"><i></i><i></i><i></i></div>
                    <div class="vend-base"></div>
                </div>
                <figcaption>
                    <b class="vend-id">Sucursal ${escapeHtml(String(f.id ?? '—'))}</b>
                    <span class="vend-nombre" title="${escapeHtml(nombre)}">${escapeHtml(nombre)}</span>
                    <span class="vend-cliente" title="${escapeHtml(cliente)}">${escapeHtml(cliente)}</span>
                </figcaption>
            </figure>`;
    }

    function pintarRuta(d) {
        const origen = d.origen || { id: d.id_sucursal_real, nombre: d.sucursal_real_nombre };
        const destino = d.destino || { id: d.id_sucursal_virtual, nombre: d.sucursal_virtual_nombre };
        return `
            <div class="ruta-mapa">
                ${fichaSucursal(origen, 'origen')}
                <div class="ruta-flecha" aria-label="el stock va de la primera a la segunda">
                    <svg viewBox="0 0 48 16" width="48" height="16" aria-hidden="true">
                        <path d="M0 8 H38 M32 2 L40 8 L32 14" fill="none"
                              stroke="currentColor" stroke-width="2"
                              stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
                ${fichaSucursal(destino, 'destino')}
            </div>`;
    }

    /** Las dos listas de una fila -> "AAAA-MM-01", o '' si falta alguna. */
    function componerCaducidad(codigo) {
        const mes = el('tabla-productos').querySelector(`[data-cad-mes="${CSS.escape(codigo)}"]`);
        const anio = el('tabla-productos').querySelector(`[data-cad-anio="${CSS.escape(codigo)}"]`);
        if (!mes || !anio || !mes.value || !anio.value) return '';
        return `${anio.value}-${mes.value}-01`;
    }

    const el = (id) => document.getElementById(id);

    const estado = {
        analisis: null,
        token: null,
        colorPorCodigo: {},
        cantidades: {},       // "cabina:ubicacion" -> entero
        lotes: {}             // codigo_barras -> {numero_lote, fecha_caducidad}
    };

    // ------------------------------------------------------------------
    // Navegacion entre pasos
    // ------------------------------------------------------------------
    function irAPaso(n) {
        [1, 2, 3, 4].forEach((i) => el('paso-' + i).classList.toggle('oculto', i !== n));
        document.querySelectorAll('[data-chip]').forEach((chip) => {
            const i = Number(chip.dataset.chip);
            chip.classList.toggle('activo', i === n);
            chip.classList.toggle('hecho', i < n);
        });
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function mensaje(id, texto, clase) {
        const nodo = el(id);
        nodo.className = 'mensaje' + (clase ? ' ' + clase : '');
        nodo.textContent = texto || '';
    }

    // ------------------------------------------------------------------
    // Paso 1: maquina + archivo
    // ------------------------------------------------------------------
    const selMaquina = el('sel-maquina');
    const inputArchivo = el('archivo');
    const zona = el('zona');

    async function poblarMaquinas() {
        selMaquina.innerHTML = '<option value="">Cargando máquinas…</option>';
        try {
            const json = await obtenerJSON('api/maquinas.php?agrupado=1&page_size=1000');
            const maestras = json.data || [];
            selMaquina.innerHTML = maestras.length
                ? '<option value="">Selecciona una máquina…</option>' + maestras.map((m) =>
                    `<option value="${escapeHtml(m.numero_serie)}">${escapeHtml(m.numero_serie)}`
                    + `${m.nombre_ubicacion ? ' — ' + escapeHtml(m.nombre_ubicacion) : ''}</option>`).join('')
                : '<option value="">No hay máquinas registradas</option>';
        } catch (e) {
            selMaquina.innerHTML = '<option value="">No se pudo cargar el listado</option>';
        }
    }

    async function validarRuta() {
        const serie = selMaquina.value;
        const nodo = el('ruta-estado');
        nodo.className = 'ruta-estado';
        if (!serie) {
            nodo.textContent = 'Selecciona una máquina para validar su ruta de inventario.';
            return false;
        }
        nodo.textContent = 'Validando sucursal real y virtual…';
        try {
            const json = await obtenerJSON(
                `api/maquina_sucursal_virtual.php?numero_serie=${encodeURIComponent(serie)}`);
            const d = json.data || {};
            if (d.estado === 'lista') {
                nodo.className = 'ruta-estado ok';
                nodo.innerHTML = pintarRuta(d);
                return true;
            }
            nodo.className = 'ruta-estado mal';
            nodo.textContent = d.mensaje || 'La máquina no tiene una ruta de inventario lista.';
            return false;
        } catch (e) {
            nodo.className = 'ruta-estado mal';
            nodo.textContent = e.message;
            return false;
        }
    }

    function revisarPaso1() {
        el('btn-analizar').disabled = !(selMaquina.value && inputArchivo.files.length);
    }

    zona.addEventListener('click', () => inputArchivo.click());
    ['dragenter', 'dragover'].forEach((ev) => zona.addEventListener(ev, (e) => {
        e.preventDefault(); zona.classList.add('encima');
    }));
    ['dragleave', 'drop'].forEach((ev) => zona.addEventListener(ev, (e) => {
        e.preventDefault(); zona.classList.remove('encima');
    }));
    zona.addEventListener('drop', (e) => {
        if (e.dataTransfer.files.length) {
            inputArchivo.files = e.dataTransfer.files;
            inputArchivo.dispatchEvent(new Event('change'));
        }
    });
    inputArchivo.addEventListener('change', () => {
        el('zona-nombre').textContent = inputArchivo.files.length ? inputArchivo.files[0].name : '';
        revisarPaso1();
    });
    selMaquina.addEventListener('change', async () => { revisarPaso1(); await validarRuta(); });

    el('btn-analizar').addEventListener('click', async () => {
        const boton = el('btn-analizar');
        boton.disabled = true;
        mensaje('msg-1', 'Leyendo el planograma…');
        try {
            const fd = new FormData();
            fd.append('numero_serie', selMaquina.value);
            fd.append('archivo', inputArchivo.files[0]);
            const res = await fetch('api/planograma_analizar.php', { method: 'POST', body: fd });
            const json = await res.json();
            if (!json.ok) throw new Error(json.error || 'No se pudo analizar el planograma.');

            estado.analisis = json.data;
            estado.token = json.data.token;
            prepararPaso2();
            mensaje('msg-1', '');
            irAPaso(2);
        } catch (e) {
            mensaje('msg-1', e.message, 'error');
        } finally {
            boton.disabled = false;
            revisarPaso1();
        }
    });

    // ------------------------------------------------------------------
    // Paso 2: completar
    // ------------------------------------------------------------------
    function prepararPaso2() {
        const d = estado.analisis;

        estado.colorPorCodigo = {};
        d.productos.forEach((p, i) => { estado.colorPorCodigo[p.codigo_barras] = COLORES[i % COLORES.length]; });

        estado.cantidades = {};
        d.carriles.forEach((c) => { estado.cantidades[c.cabina + ':' + c.ubicacion_carril] = c.capacidad_slot; });

        estado.lotes = {};
        d.productos.forEach((p) => { estado.lotes[p.codigo_barras] = { numero_lote: '', fecha_caducidad: '' }; });

        pintarAlarmas();
        pintarTablaProductos();
        pintarTablaCarriles();
        recalcular();
    }

    // Los dos bloqueos duros: no son "campos que faltan", son cosas que la
    // persona no puede resolver desde esta pantalla. Se explican con su
    // arreglo concreto.
    function pintarAlarmas() {
        const d = estado.analisis;
        const partes = [];

        const sinCatalogo = d.productos.filter((p) => p.estado !== 'ok');
        if (sinCatalogo.length) {
            partes.push(`
                <div class="alarma">
                    <h3>⛔ ${sinCatalogo.length} producto(s) no están en el catálogo</h3>
                    <p>Se busca por <strong>código de barras</strong>, que es la identidad del producto. Si existe la
                       sustancia pero con otro código, es otra presentación: hay que darla de alta en
                       <strong>Productos</strong>, no suponer que es la misma. Hasta entonces no se puede cargar.</p>
                    <ul>${sinCatalogo.map((p) => `
                        <li><span class="mono">${escapeHtml(p.codigo_barras)}</span> — ${escapeHtml(p.sustancia_activa)}
                            (${p.carriles} carril${p.carriles === 1 ? '' : 'es'})
                            ${p.candidatos && p.candidatos.length ? `<span class="pista">En el catálogo con otro código: ${
                                p.candidatos.map((c) => `${escapeHtml(c.nombre)} · ${escapeHtml(c.codigo_barras)}`).join(' · ')
                            }</span>` : '<span class="pista">No hay nada parecido en el catálogo.</span>'}
                        </li>`).join('')}</ul>
                </div>`);
        }

        const malos = (d.pendientes && d.pendientes.carriles_bloquean) || [];
        if (malos.length) {
            const porMotivo = {};
            malos.forEach((c) => { (porMotivo[c.motivo] = porMotivo[c.motivo] || []).push(c.ubicacion); });
            partes.push(`
                <div class="alarma">
                    <h3>⛔ ${malos.length} carril(es) que esta unidad no puede recibir</h3>
                    <p>El planograma pide carriles que la máquina no tiene. Esto no se arregla aquí.</p>
                    <ul>${Object.entries(porMotivo).map(([motivo, ubic]) => `
                        <li>${escapeHtml(motivo)}<span class="pista">Carriles: ${ubic.map(escapeHtml).join(', ')}</span></li>`).join('')}</ul>
                </div>`);
        }

        const avisos = d.avisos_lectura || [];
        if (avisos.length) {
            partes.push(`
                <div class="alarma" style="border-color:var(--amber,#e8a94b);background:rgba(232,169,75,.12);">
                    <h3 style="color:var(--amber,#e8a94b);">⚠ ${avisos.length} carril(es) no se pudieron leer del planograma</h3>
                    <p>Se omitieron. Revisa esas celdas en el archivo si deberían cargarse.</p>
                    <ul>${avisos.map((a) => `<li>${escapeHtml(a)}</li>`).join('')}</ul>
                </div>`);
        }

        el('alarmas').innerHTML = partes.join('');
    }

    function pintarTablaProductos() {
        const d = estado.analisis;
        const filas = d.productos.map((p) => {
            const color = estado.colorPorCodigo[p.codigo_barras];
            const bloqueada = p.estado !== 'ok';
            return `
                <tr class="${bloqueada ? 'bloqueada' : ''}">
                    <td><span class="leyenda"><i style="background:${color}"></i></span></td>
                    <td class="mono">${escapeHtml(p.codigo_barras)}</td>
                    <td>${escapeHtml(p.sustancia_activa)}
                        ${bloqueada ? '<br><span class="tenue">sin catálogo</span>'
                                    : `<br><span class="tenue">${escapeHtml((p.nombre || '').slice(0, 54))}</span>`}
                        ${p.activo === false ? '<br><span style="color:var(--critico)">producto dado de baja</span>' : ''}</td>
                    <td style="text-align:right">${p.carriles}</td>
                    <td style="text-align:right">${p.capacidad_total}</td>
                    <td><input type="text" data-lote="${escapeHtml(p.codigo_barras)}" maxlength="50"
                               placeholder="obligatorio" ${bloqueada ? 'disabled' : ''}></td>
                    <td class="cad-celda">
                        <select data-cad-mes="${escapeHtml(p.codigo_barras)}" ${bloqueada ? 'disabled' : ''}>
                            <option value="">Mes</option>${OPCIONES_MES}
                        </select>
                        <select data-cad-anio="${escapeHtml(p.codigo_barras)}" ${bloqueada ? 'disabled' : ''}>
                            <option value="">Año</option>${OPCIONES_ANIO}
                        </select>
                    </td>
                </tr>`;
        }).join('');

        el('tabla-productos').innerHTML = `
            <thead><tr>
                <th></th><th>Código de barras</th><th>Producto</th>
                <th style="text-align:right">Carriles</th><th style="text-align:right">Capacidad</th>
                <th>Lote</th><th>Caducidad</th>
            </tr></thead><tbody>${filas}</tbody>`;

        el('tabla-productos').querySelectorAll('[data-lote]').forEach((inp) => {
            inp.addEventListener('input', () => {
                estado.lotes[inp.dataset.lote].numero_lote = inp.value.trim();
                recalcular();
            });
        });
        el('tabla-productos').querySelectorAll('[data-cad-mes], [data-cad-anio]').forEach((sel) => {
            sel.addEventListener('change', () => {
                const codigo = sel.dataset.cadMes || sel.dataset.cadAnio;
                estado.lotes[codigo].fecha_caducidad = componerCaducidad(codigo);
                recalcular();
            });
        });
    }

    function pintarTablaCarriles() {
        const d = estado.analisis;
        const filas = d.carriles.map((c) => {
            const llave = c.cabina + ':' + c.ubicacion_carril;
            const malo = c.estado_carril !== 'ok';
            return `
                <tr class="${malo ? 'bloqueada' : ''}">
                    <td>${c.cabina}</td>
                    <td class="mono">${escapeHtml(c.ubicacion_carril)}</td>
                    <td>${escapeHtml(c.sustancia_activa)}</td>
                    <td class="mono tenue">${escapeHtml(c.codigo_barras)}</td>
                    <td style="text-align:right">${c.capacidad_slot}</td>
                    <td><input type="number" class="cantidad" min="0" max="${c.capacidad_slot}"
                               value="${c.capacidad_slot}" data-cant="${escapeHtml(llave)}"
                               ${malo ? 'disabled' : ''}></td>
                    <td>${malo ? `<span style="color:var(--critico)">${escapeHtml(c.motivo_carril)}</span>` : ''}</td>
                </tr>`;
        }).join('');

        el('tabla-carriles').innerHTML = `
            <thead><tr>
                <th>Cab.</th><th>Carril</th><th>Sustancia</th><th>Código</th>
                <th style="text-align:right">Capacidad</th><th>Cantidad</th><th></th>
            </tr></thead><tbody>${filas}</tbody>`;

        el('tabla-carriles').querySelectorAll('[data-cant]').forEach((inp) => {
            inp.addEventListener('input', () => {
                const tope = Number(inp.max);
                let v = parseInt(inp.value, 10);
                if (isNaN(v) || v < 0) v = 0;
                if (v > tope) { v = tope; inp.value = String(v); }
                estado.cantidades[inp.dataset.cant] = v;
                recalcular();
            });
        });
    }

    /** Cuenta lo que falta y habilita o no el paso 3. */
    function recalcular() {
        const d = estado.analisis;
        let faltan = 0;

        d.productos.forEach((p) => {
            if (p.estado !== 'ok') return;            // ese ya esta contado como bloqueo
            const dato = estado.lotes[p.codigo_barras];
            const inpLote = el('tabla-productos').querySelector(`[data-lote="${CSS.escape(p.codigo_barras)}"]`);
            const inpsCad = el('tabla-productos').querySelectorAll(
                `[data-cad-mes="${CSS.escape(p.codigo_barras)}"], [data-cad-anio="${CSS.escape(p.codigo_barras)}"]`);

            const faltaLote = !dato.numero_lote;
            const faltaCad = !dato.fecha_caducidad;
            if (inpLote) inpLote.classList.toggle('falta', faltaLote);
            inpsCad.forEach((s) => s.classList.toggle('falta', faltaCad));
            faltan += (faltaLote ? 1 : 0) + (faltaCad ? 1 : 0);
        });

        const bloqueos = d.productos.filter((p) => p.estado !== 'ok').length
            + ((d.pendientes && d.pendientes.carriles_bloquean) || []).length;

        const cifra = el('contador-cifra');
        const texto = el('contador-texto');
        const caja = el('contador');

        if (bloqueos > 0) {
            caja.classList.remove('listo');
            cifra.textContent = String(bloqueos);
            texto.textContent = 'bloqueo(s) que no se arreglan desde aquí — revisa los recuadros rojos de arriba';
        } else if (faltan > 0) {
            caja.classList.remove('listo');
            cifra.textContent = String(faltan);
            texto.textContent = 'campo(s) obligatorio(s) por completar';
        } else {
            caja.classList.add('listo');
            cifra.textContent = '0';
            texto.textContent = 'todo completo — ya puedes revisar cómo va a quedar';
        }

        el('btn-ver').disabled = (faltan > 0 || bloqueos > 0);
    }

    el('btn-volver-1').addEventListener('click', () => irAPaso(1));
    el('btn-ver').addEventListener('click', () => { pintarPaso3(); irAPaso(3); });
    el('btn-volver-2').addEventListener('click', () => irAPaso(2));

    // ------------------------------------------------------------------
    // Paso 3: dibujo y confirmacion
    // ------------------------------------------------------------------
    function pintarPaso3() {
        const d = estado.analisis;

        const totalUnidades = d.carriles.reduce((s, c) =>
            s + (c.estado_carril === 'ok' ? (estado.cantidades[c.cabina + ':' + c.ubicacion_carril] || 0) : 0), 0);
        const carrilesConCarga = d.carriles.filter((c) =>
            c.estado_carril === 'ok' && (estado.cantidades[c.cabina + ':' + c.ubicacion_carril] || 0) > 0).length;

        el('totales').innerHTML = `
            <div>Unidad<strong>${escapeHtml(d.unidad.numero_serie)}</strong></div>
            <div>Medicamentos<strong>${d.resumen.total_productos}</strong></div>
            <div>Carriles a cargar<strong>${carrilesConCarga}</strong></div>
            <div>Unidades totales<strong>${totalUnidades}</strong></div>`;

        // Agrupa por cabina y charola. La charola sale del numero de carril:
        // 001-009 es la 1, 011-019 la 2, etc. (decena + 1).
        const porCabina = {};
        d.carriles.forEach((c) => {
            const local = c.numero_local !== null && c.numero_local !== undefined
                ? c.numero_local
                : (Number(c.numero_carril) % 100);
            const charola = Math.floor(local / 10) + 1;
            porCabina[c.cabina] = porCabina[c.cabina] || {};
            (porCabina[c.cabina][charola] = porCabina[c.cabina][charola] || []).push(c);
        });

        el('maquina').innerHTML = Object.keys(porCabina).sort((a, b) => a - b).map((cab) => {
            const info = (d.unidad.cabinas && d.unidad.cabinas[cab]) || null;
            const charolas = porCabina[cab];
            const filas = Object.keys(charolas).sort((a, b) => a - b).map((ch) => {
                const celdas = charolas[ch].sort((a, b) => a.numero_carril - b.numero_carril).map((c) => {
                    const llave = c.cabina + ':' + c.ubicacion_carril;
                    const cant = c.estado_carril === 'ok' ? (estado.cantidades[llave] || 0) : 0;
                    const color = estado.colorPorCodigo[c.codigo_barras] || 'var(--linea)';
                    const clases = 'carril'
                        + (c.estado_carril !== 'ok' ? ' malo' : '')
                        + (cant === 0 ? ' vacio' : '');
                    return `<div class="${clases}" style="border-left-color:${color}"
                                 title="${escapeHtml(c.sustancia_activa)} · carril ${escapeHtml(c.ubicacion_carril)}">
                        <div><div class="ubic">${escapeHtml(c.ubicacion_carril)}</div>
                             <div class="sus">${escapeHtml(c.sustancia_activa)}</div></div>
                        <div class="cant">${c.estado_carril === 'ok' ? cant + ' / ' + c.capacidad_slot : 'no disponible'}</div>
                    </div>`;
                }).join('');
                const huecos = Math.max(0, CARRILES_POR_CHAROLA - charolas[ch].length);
                return `<div class="charola"><div class="charola-etq">Charola ${ch}</div>
                            <div class="carriles-fila">${celdas}${'<div></div>'.repeat(huecos)}</div></div>`;
            }).join('');
            return `<div class="cabina-caja"><h3>Cabina ${cab}</h3>
                        <p class="serie">${info ? escapeHtml(info.numero_serie) : 'sin máquina registrada'}</p>
                        ${filas}</div>`;
        }).join('');

        el('leyenda').innerHTML = d.productos.map((p) => `
            <span><i style="background:${estado.colorPorCodigo[p.codigo_barras]}"></i>
                  ${escapeHtml(p.sustancia_activa)}</span>`).join('');

        el('texto-confirma').innerHTML =
            '<strong>Confirma, por favor;</strong> la máquina va a ser cargada con estos medicamentos y se '
            + 'descontará de inventario, verifica dos veces. Hay un proceso más ágil pero dadas tus capacidades, '
            + 'mejor verifica.';
    }

    el('btn-cargar').addEventListener('click', async () => {
        const boton = el('btn-cargar');
        const ok = await mlConfirm(
            'Se va a cargar la máquina y a descontar del inventario. ¿Confirmas?',
            'Última confirmación', 'Sí, cargar');
        if (!ok) return;

        boton.disabled = true;
        mensaje('msg-3', 'Cargando la máquina… esto puede tardar varios minutos. No cierres la página.');
        try {
            const res = await fetch('api/planograma_cargar.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    token: estado.token,
                    productos: estado.lotes,
                    cantidades: estado.cantidades
                })
            });
            const json = await res.json();
            if (!json.ok) {
                const detalle = (json.faltantes || json.carriles || json.productos || [])
                    .map((x) => JSON.stringify(x)).slice(0, 6).join(' · ');
                throw new Error(json.error + (detalle ? ' — ' + detalle : ''));
            }
            pintarResultado(json.data);
            mensaje('msg-3', '');
            irAPaso(4);
        } catch (e) {
            mensaje('msg-3', e.message, 'error');
            boton.disabled = false;
        }
    });

    function pintarResultado(data) {
        const filas = Object.entries(data)
            .filter(([, v]) => typeof v !== 'object' || v === null)
            .map(([k, v]) => `<tr><td class="tenue">${escapeHtml(k)}</td><td>${escapeHtml(String(v))}</td></tr>`)
            .join('');
        el('resultado').innerHTML = `
            <p style="color:var(--petroleo);font-weight:600;margin:0 0 12px;">
                La unidad quedó cargada y el movimiento se registró en inventario.</p>
            <table class="datos">${filas}</table>
            ${data.cantidades_ajustadas ? `<p style="color:var(--amber,#e8a94b);font-size:12.5px;margin-top:12px;">
                Se ajustaron ${data.cantidades_ajustadas.length} cantidad(es) al tope de capacidad del carril.</p>` : ''}`;
    }

    el('btn-otra').addEventListener('click', () => {
        estado.analisis = null; estado.token = null;
        inputArchivo.value = ''; el('zona-nombre').textContent = '';
        el('btn-cargar').disabled = false;
        revisarPaso1();
        irAPaso(1);
    });

    poblarMaquinas();
})();
