// JavaScript común a todas las páginas (se carga desde el encabezado).

// 1. Menú desplegable en el celular
const botonMenu = document.querySelector('.barra__boton');
const menu = document.querySelector('#menu-principal');
if (botonMenu && menu) {
  botonMenu.addEventListener('click', () => {
    const abierto = menu.classList.toggle('abierto');
    botonMenu.setAttribute('aria-expanded', String(abierto));
  });
}

// 2. Confirmar antes de borrar: <form data-confirmar="¿Borrar la receta?" data-confirmar-si="Borrar"
//    data-confirmar-dibujo="img/…svg">. En lugar del cartel del navegador aparece una nota despegada
//    (con la niebla de fondo, como el editor de la despensa) con "Cancelar" y el botón para borrar.
//    Sin JavaScript, el formulario se envía directo.
let notaConfirmar = null;
function pedirConfirmacion(form) {
  if (!notaConfirmar) {
    notaConfirmar = document.createElement('dialog');
    notaConfirmar.className = 'nota-despegada nota-confirmar';
    notaConfirmar.setAttribute('aria-labelledby', 'nota-confirmar-texto');
    notaConfirmar.innerHTML = `
      <div class="postit nota-confirmar__papel">
        <span class="postit__chinche" aria-hidden="true"></span>
        <img class="nota-confirmar__dibujo" alt="" width="64" height="64" hidden>
        <p class="nota-confirmar__texto" id="nota-confirmar-texto"></p>
        <div class="nota-confirmar__botones">
          <button class="boton boton--secundario" type="button" value="no">Cancelar</button>
          <button class="boton boton--peligro" type="button" value="si"></button>
        </div>
      </div>`;
    document.body.append(notaConfirmar);
    // Tocar la niebla (afuera de la nota) también cancela
    notaConfirmar.addEventListener('click', (evento) => {
      if (evento.target === notaConfirmar) notaConfirmar.close('no');
    });
  }
  const texto = notaConfirmar.querySelector('.nota-confirmar__texto');
  const dibujo = notaConfirmar.querySelector('.nota-confirmar__dibujo');
  const [cancelar, aceptar] = notaConfirmar.querySelectorAll('button');
  texto.textContent = form.dataset.confirmar;
  aceptar.textContent = form.dataset.confirmarSi || 'Sí, borrar';
  dibujo.hidden = !form.dataset.confirmarDibujo;
  if (form.dataset.confirmarDibujo) dibujo.src = form.dataset.confirmarDibujo;
  cancelar.onclick = () => notaConfirmar.close('no');
  aceptar.onclick = () => notaConfirmar.close('si');
  notaConfirmar.onclose = () => {
    if (notaConfirmar.returnValue === 'si') {
      form.dataset.confirmado = '1';
      form.requestSubmit();
    } else {
      window.sonar?.('nota-pega');
    }
  };
  notaConfirmar.returnValue = '';
  notaConfirmar.showModal();
  window.sonar?.('nota-despega');
  cancelar.focus();
}
// 2 b. "Te salteaste un paso" (modo cocina y pasos de una receta): la misma nota despegada, con tres botones.
//    window.preguntarPasosAnteriores([2, 3], 4) devuelve una promesa con 'todos' (marcar también los
//    anteriores), 'solo' (marcar solo este) o 'no' (cancelar).
let notaPasos = null;
window.preguntarPasosAnteriores = (faltan, paso) => new Promise((resolver) => {
  if (typeof HTMLDialogElement !== 'function') {   // navegadores muy viejos, sin <dialog>
    resolver(window.confirm(`Te falta un paso anterior. ¿Marcás el paso ${paso} igual?`) ? 'solo' : 'no');
    return;
  }
  if (!notaPasos) {
    notaPasos = document.createElement('dialog');
    notaPasos.className = 'nota-despegada nota-confirmar nota-pasos';
    notaPasos.setAttribute('aria-labelledby', 'nota-pasos-texto');
    notaPasos.innerHTML = `
      <div class="postit nota-confirmar__papel">
        <span class="postit__chinche" aria-hidden="true"></span>
        <p class="nota-confirmar__texto" id="nota-pasos-texto"><strong></strong> <span></span></p>
        <div class="nota-confirmar__botones">
          <button class="boton boton--secundario" type="button" value="no">Cancelar</button>
          <button class="boton boton--secundario" type="button" value="solo"></button>
          <button class="boton" type="button" value="todos">Marcar también los anteriores</button>
        </div>
      </div>`;
    document.body.append(notaPasos);
    notaPasos.addEventListener('click', (evento) => {
      if (evento.target === notaPasos) notaPasos.close('no');
      else if (evento.target.matches('button[value]')) notaPasos.close(evento.target.value);
    });
  }
  const numeros = faltan.length === 1 ? String(faltan[0])
    : `${faltan.slice(0, -1).join(', ')} y ${faltan[faltan.length - 1]}`;
  notaPasos.querySelector('strong').textContent = faltan.length === 1
    ? `Te falta el paso ${numeros}.` : `Te faltan los pasos ${numeros}.`;
  notaPasos.querySelector('#nota-pasos-texto span').textContent = `¿Marcás el paso ${paso} igual?`;
  notaPasos.querySelector('button[value="solo"]').textContent = `Marcar solo el paso ${paso}`;
  notaPasos.onclose = () => {
    if (notaPasos.returnValue === 'no' || !notaPasos.returnValue) window.sonar?.('nota-pega');
    resolver(notaPasos.returnValue || 'no');
  };
  notaPasos.returnValue = '';
  notaPasos.showModal();
  window.sonar?.('nota-despega');
  notaPasos.querySelector('button[value="todos"]').focus();
});

document.addEventListener('submit', (evento) => {
  const form = evento.target;
  if (!form.dataset.confirmar || form.dataset.confirmado) return;
  evento.preventDefault();
  if (typeof HTMLDialogElement === 'function') {
    pedirConfirmacion(form);
  } else if (window.confirm(form.dataset.confirmar)) {   // navegadores muy viejos, sin <dialog>
    form.dataset.confirmado = '1';
    form.submit();
  }
});

// 3. Menú de la cuenta (<details>): se cierra al tocar afuera o con Escape
const cuenta = document.querySelector('.cuenta');
if (cuenta) {
  document.addEventListener('click', (evento) => {
    if (cuenta.open && !cuenta.contains(evento.target)) cuenta.open = false;
  });
  // Al cerrarse, si había quedado preguntando "¿Seguro?", vuelve a mostrar solo "Salir"
  cuenta.addEventListener('toggle', () => {
    if (!cuenta.open) reiniciarSalir();
  });
  document.addEventListener('keydown', (evento) => {
    if (evento.key === 'Escape' && cuenta.open) {
      cuenta.open = false;
      cuenta.querySelector('summary').focus();
    }
  });
}

// 4. Preferencias (color de la heladera y disposición): cambian al instante y se guardan
//    en la cuenta en segundo plano. Sin JavaScript, el formulario va a app/preferencias.php.
const formPreferencias = document.querySelector('.preferencias');
if (formPreferencias) {
  formPreferencias.addEventListener('click', (evento) => {
    const boton = evento.target.closest('button[name]');
    if (!boton) return;
    evento.preventDefault();
    const clave = boton.name;   // "color" o "disposicion"
    window.sonar?.('iman-grave');
    document.documentElement.dataset[clave] = boton.value;
    for (const otro of formPreferencias.querySelectorAll(`button[name="${clave}"]`)) {
      otro.setAttribute('aria-pressed', String(otro === boton));
    }
    const datos = new FormData(formPreferencias);
    datos.set(clave, boton.value);
    fetch(formPreferencias.action, { method: 'POST', body: datos, headers: { 'X-Requested-With': 'fetch' } });
  });
}

// 5. Salir: el primer toque pregunta "¿Seguro?" en el mismo lugar; "Sí, salir" cierra la sesión
const formSalir = document.querySelector('.salir');
function reiniciarSalir() {
  if (!formSalir) return;
  formSalir.classList.remove('salir--preguntando');
  formSalir.querySelector('.salir__pregunta').hidden = true;
  formSalir.querySelector('.salir__no').hidden = true;
  formSalir.querySelector('.cuenta__salir').textContent = 'Salir';
}
if (formSalir) {
  formSalir.addEventListener('submit', (evento) => {
    if (formSalir.classList.contains('salir--preguntando')) return;
    evento.preventDefault();
    formSalir.classList.add('salir--preguntando');
    formSalir.querySelector('.salir__pregunta').hidden = false;
    const quedarse = formSalir.querySelector('.salir__no');
    quedarse.hidden = false;
    formSalir.querySelector('.cuenta__salir').textContent = 'Sí, salir';
    quedarse.focus();
  });
  formSalir.querySelector('.salir__no').addEventListener('click', reiniciarSalir);
}

// 6. Ver la contraseña: cada campo de contraseña lleva un ojo adentro que la muestra u oculta
for (const campo of document.querySelectorAll('input[type="password"]')) {
  const envoltorio = document.createElement('span');
  envoltorio.className = 'con-ojo';
  campo.replaceWith(envoltorio);
  envoltorio.append(campo);
  const ojo = document.createElement('button');
  ojo.type = 'button';
  ojo.className = 'ojo';
  ojo.setAttribute('aria-label', 'Mostrar la contraseña');
  ojo.setAttribute('aria-pressed', 'false');
  ojo.setAttribute('aria-controls', campo.id);
  envoltorio.append(ojo);
  ojo.addEventListener('click', () => {
    const mostrar = campo.type === 'password';
    campo.type = mostrar ? 'text' : 'password';
    ojo.setAttribute('aria-pressed', String(mostrar));
    ojo.setAttribute('aria-label', mostrar ? 'Ocultar la contraseña' : 'Mostrar la contraseña');
    campo.focus();
  });
}

// 7. El nombre "COOKI": cada tanto las letras saltan solas (la misma ola que al pasar el mouse, sin sonido).
//    No pasa si la pestaña no está a la vista, si el mouse ya está encima o si el sistema pide menos movimiento.
const marca = document.querySelector('.marca');
if (marca && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
  setInterval(() => {
    if (document.hidden || marca.matches(':hover')) return;
    marca.classList.remove('marca--ola');
    void marca.offsetWidth;   // reinicia la animación
    marca.classList.add('marca--ola');
  }, 9000);
  marca.addEventListener('animationend', (evento) => {
    if (evento.target.classList.contains('marca__letra') && evento.target === marca.querySelector('.marca__letra:last-child')) {
      marca.classList.remove('marca--ola');
    }
  });
}

// Notas que se pliegan: la de la lista de compras (Mi cocina y Mi despensa) y la de "Hoy" del plan (Mi cocina).
// "Cerrar" la deja como un recuadro chico y el recuadro la vuelve a desplegar. Cambia en el momento y se guarda en
// la cuenta en segundo plano. Sin JavaScript, cada botón envía su formulario a app/preferencias.php y se recarga.
function notaPlegable(nota, campo, abierta, cerrada) {
  if (!nota || !abierta || !cerrada) return;
  nota.addEventListener('submit', (evento) => {
    const boton = evento.submitter;
    if (!boton || boton.name !== campo) return;
    evento.preventDefault();
    const abrir = boton.value === 'abierta';
    abierta.hidden = !abrir;
    cerrada.hidden = abrir;
    nota.dataset.estado = boton.value;
    window.sonar?.(abrir ? 'nota-despega' : 'nota-pega');
    (abrir ? abierta.querySelector('.nota-lista__cerrar') : cerrada.querySelector('button'))?.focus();
    const datos = new FormData(evento.target);
    datos.append(campo, boton.value);
    fetch(evento.target.action, { method: 'POST', body: datos, headers: { 'X-Requested-With': 'fetch' } });
  });
}
const notaLista = document.querySelector('.nota-lista');
notaLista && notaPlegable(notaLista, 'nota_lista', notaLista.querySelector('.nota-lista__abierta'),
  notaLista.querySelector('.nota-lista__cerrada'));
const notaHoy = document.querySelector('.nota-hoy-plegable');
notaHoy && notaPlegable(notaHoy, 'nota_hoy', notaHoy.querySelector('.nota-plegable__abierta'),
  notaHoy.querySelector('.nota-plegable__cerrada'));

// "Ver N más" de la nota de la lista: se cierra al tocar afuera o con Escape (sin JavaScript se cierra con el mismo botón)
const masLista = document.querySelector('.nota-lista__mas');
if (masLista) {
  document.addEventListener('click', (evento) => {
    if (masLista.open && !masLista.contains(evento.target)) masLista.open = false;
  });
  document.addEventListener('keydown', (evento) => {
    if (evento.key === 'Escape' && masLista.open) {
      masLista.open = false;
      masLista.querySelector('summary').focus();
    }
  });
}

// 8. Las notas con algo para tocar (enlace, botón, campo) se ponen derechas mientras el mouse está encima (estilos.css)
//    y se hamacan recién cuando el mouse sale. Sin JavaScript o con "reducir movimiento", solo vuelven a su giro.
const NOTA_CON_ENLACE = ':is(.aviso, .postit):has(a, button, input, select, textarea, summary)';
if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
  document.addEventListener('mouseout', (evento) => {
    const nota = evento.target.closest('.aviso, .postit');
    if (!nota || nota.contains(evento.relatedTarget) || !nota.matches(NOTA_CON_ENLACE)) {
      return;
    }
    nota.classList.remove('nota--soltada');
    void nota.offsetWidth;   // vuelve a empezar la animación si se suelta otra vez antes de que termine
    nota.classList.add('nota--soltada');
  });
  document.addEventListener('animationend', (evento) => {
    if (evento.animationName === 'hamacar-soltar') {
      evento.target.classList.remove('nota--soltada');
    }
  });
}

// 9. "Volver" deja la pantalla a la misma altura: antes de salir de cada página se anota hasta dónde se había
//    bajado (por dirección: ruta + parámetros, sin "atras"). Al tocar una flecha de volver se anota adónde se va;
//    si la página que se abre es esa, baja hasta la altura guardada, sin desplazamiento suave.
//    No usa history.back(): si la receta se recargó (porciones, "+ lista"), volvería a la receta y no a Mi cocina.
//    Sin JavaScript (o si el navegador no deja usar sessionStorage) la flecha lleva al principio, como siempre.
const POSICIONES = 'cooki-posiciones';
const VOLVIENDO = 'cooki-volviendo';

function claveDePagina(direccion) {
  const url = new URL(direccion, window.location.href);
  url.searchParams.delete('atras');
  url.searchParams.sort();
  return url.pathname + (url.searchParams.toString() ? '?' + url.searchParams.toString() : '');
}

function leerAlmacen(nombre) {
  try {
    return window.sessionStorage.getItem(nombre);
  } catch (error) {
    return null;
  }
}

function guardarAlmacen(nombre, valor) {
  try {
    if (valor === null) {
      window.sessionStorage.removeItem(nombre);
    } else {
      window.sessionStorage.setItem(nombre, valor);
    }
  } catch (error) {
    // Sin sessionStorage (ventana privada, sitio bloqueado): la flecha anda como sin JavaScript
  }
}

function leerPosiciones() {
  try {
    const posiciones = JSON.parse(leerAlmacen(POSICIONES) || '{}');
    return posiciones && typeof posiciones === 'object' ? posiciones : {};
  } catch (error) {
    return {};
  }
}

const paginaActual = claveDePagina(window.location.href);

window.addEventListener('pagehide', () => {
  const posiciones = leerPosiciones();
  delete posiciones[paginaActual];
  posiciones[paginaActual] = Math.round(window.scrollY);
  // Solo las últimas 30 páginas, para no llenar el almacenamiento de la pestaña
  const claves = Object.keys(posiciones);
  claves.slice(0, Math.max(0, claves.length - 30)).forEach((clave) => delete posiciones[clave]);
  guardarAlmacen(POSICIONES, JSON.stringify(posiciones));
});

document.addEventListener('click', (evento) => {
  const flecha = evento.target.closest('a.volver');
  if (flecha) {
    guardarAlmacen(VOLVIENDO, claveDePagina(flecha.href));
  }
});

// La marca se usa una sola vez: si la página que se abrió es otra (una redirección, por ejemplo), se olvida igual
const volviendoA = leerAlmacen(VOLVIENDO);
guardarAlmacen(VOLVIENDO, null);
if (volviendoA === paginaActual) {
  const altura = Number(leerPosiciones()[paginaActual]);
  if (altura > 0 && !window.location.hash) {
    const bajar = () => window.scrollTo({ top: altura, left: 0, behavior: 'instant' });
    bajar();
    // Las fotos que terminan de cargar pueden cambiar el alto: se vuelve a bajar si la persona no se movió
    let tocada = false;
    const marcar = () => { tocada = true; };
    ['wheel', 'touchstart', 'keydown', 'mousedown'].forEach((tipo) => {
      window.addEventListener(tipo, marcar, { once: true, passive: true });
    });
    window.addEventListener('load', () => {
      if (!tocada) {
        bajar();
      }
    }, { once: true });
  }
}
