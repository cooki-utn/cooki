# Incremento 3 · Arreglos del 26/11: qué cambió

> **Base:** `main` con la entrega D (PR #53).
> **Pruebas:** **228 en verde** (eran 221; 2 se saltean si PHP no tiene GD). El lint queda limpio.
> **Fecha:** 26/11/2026. Probado en el navegador a 1280, 960 y 390 px, con y sin JavaScript.

## 1. Qué trae

| Qué | Qué se hizo | Dónde |
|---|---|---|
| Notas de Mi cocina que crecen hacia abajo | En la vista normal, "Hoy" y la lista de compras flotan a la derecha. Si se despliega "Ver N más", la nota se estira hacia abajo y **no empuja** "¿Qué querés usar?": queda pegado a "Usalo pronto" y los stickers de ingredientes se corren para dejarle lugar. En el celular la lista desplegada ya no tapa el título de abajo | `app/index.php`, `estilos.css` |
| La IA en Recetas | La nota "¿Y si inventamos algo?" también está en Recetas: arriba de los resultados si se buscó o filtró algo, abajo si no. Si lo buscado es un ingrediente del catálogo ("pollo", "zapallitos"), la receta lo tiene que usar; si se filtró un tipo, sale de ese tipo (vegetariana, sin TACC, sin lactosa o sin huevo se revisan; dulce y rápida eligen el tipo). A la IA nunca le llega el texto escrito (DEC-027) | `app/recetas.php`, `Vistas/nota-ia.php`, `Ia/Ia.php`, `ia.js` |
| Paso a paso en las recetas de la IA | **Cocinar paso a paso** abre el modo cocina igual que en el recetario: letra grande, temporizadores (con los minutos de cada paso), el avance guardado en la cuenta y, al terminar, el descuento de la despensa de lo que está en el catálogo. Los pasos de la receta también se pueden tildar. En la nota "Hoy", las comidas de IA tienen "Cocinar" | `app/receta-ia.php`, `app/cocinar.php`, `CocinaRepositorio`, `nota-hoy.php` |
| Mis recetas de IA desde Recetas | Botón **Ver mis recetas de IA (N)** arriba de los resultados | `app/recetas.php` |
| Recetas ordenadas por lo que tenés | El orden por defecto es **Por lo que tengo**: primero **Tenés todo**, después **Te falta 1**, **Te faltan pocas cosas** (2 o 3) y **Te faltan muchas cosas**, con un título por grupo como en Mi cocina; adentro de cada grupo, por puntaje (lo que vence, tus gustos). Cada tarjeta lleva el cartel con un puntito de semáforo. "A a la Z" y "Más rápidas primero" siguen | `app/recetas.php`, `Dominio/Puntaje.php`, `tarjeta-receta.php` |
| No saltear pasos | Si se marca un paso y falta uno anterior, aparece una nota: "Te faltan los pasos 1 y 2. ¿Marcás el paso 3 igual?" con **Marcar también los anteriores**, **Marcar solo el paso 3** y **Cancelar**. En el modo cocina y en los pasos de cualquier receta. Sin JavaScript, la pregunta aparece dentro del paso | `cocinar.php`, `cocina-modo.js`, `receta.js`, `sitio.js`, `Dominio/Pasos.php` |
| Validación W3C | Este PR suma el arreglo de la rama `fix/w3c`: el volumen del menú (un `label` envolvía dos controles) y las porciones de la receta (`aria-label` en un `<p>` sin rol). Con eso, el validador Nu da 0 errores (ver [requisitos-y-accesibilidad.md](requisitos-y-accesibilidad.md)) | `encabezado.php`, `app/receta.php` |
| Enlace al guardar | Al guardar (o sacar) una receta de IA, el aviso trae **Ver mis recetas de IA →**. `Sesion::avisar()` acepta un enlace opcional | `Sesion.php`, `encabezado.php`, `app/receta-ia.php` |

## 2. Base de datos

Migración `database/migraciones/011-cocinar-ia.sql` (una sola vez; si se repite, el `ALTER` avisa que la columna ya
existe y no pasa nada):
- `sesion_cocina.receta_id` pasa a aceptar NULL y se suma `receta_ia_id` (→ `receta_ia`, `CASCADE`): una sesión es de
  una receta del recetario **o** de una de la IA.
- Tabla nueva `paso_ia_completado` (sesión y número de paso): los pasos de la IA están en el JSON de la receta, no en
  la tabla `paso`. Son **27 tablas**.
- Las recetas de IA sin guardar que se están cocinando no se borran a los 7 días.

## 3. API

`POST /api/ia/receta` acepta dos campos opcionales: `con` (id de un ingrediente del catálogo) y `estilo`
(`vegetariana`, `sin_tacc`, `sin_lactosa` o `sin_huevo`). Ver [api.md](api.md).

## 4. Pruebas nuevas (7)

- `PuntajeTest`: el cartel de cuánto falta y el orden "por lo que tengo" (2).
- `PasosTest`: los pasos anteriores que faltan (1).
- `RecomendacionTest`: Recetas arranca por lo que tengo, con un título por grupo y el botón de Mis recetas de IA (1).
- `CocinaTest`: saltear un paso pregunta antes (solo este / también los anteriores) y cocinar una receta de la IA, con
  el descuento (2).
- `IaTest`: la receta con el ingrediente buscado y el estilo, y el rechazo si no lo usa (1).

## 5. Para subir al hosting

Archivos (dentro de `htdocs/`; ya subidos el 26/11, con el arreglo W3C):

```
public/app/index.php
public/app/recetas.php
public/app/receta.php
public/app/receta-ia.php
public/app/cocinar.php
public/css/estilos.css
public/js/ia.js
public/js/cocina-modo.js
public/js/receta.js
public/js/sitio.js
src/Sesion.php
src/Dominio/Pasos.php
src/Dominio/Puntaje.php
src/Dominio/RecetaIa.php
src/Ia/Ia.php
src/Ia/Instrucciones.php
src/Repositorios/CocinaRepositorio.php
src/Repositorios/IaRepositorio.php
src/Repositorios/RecetaRepositorio.php
src/Vistas/encabezado.php
src/Vistas/nota-hoy.php
src/Vistas/nota-ia.php
src/Vistas/tarjeta-receta.php
```

En phpMyAdmin: importar `database/migraciones/011-cocinar-ia.sql`. No hay variables nuevas en el `.env`.
