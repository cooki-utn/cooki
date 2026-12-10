# Modelo de datos

Estructura completa en `database/schema.sql`; datos de ejemplo en `database/seed.sql`; recetario en `database/recetas/*.json` → `database/recetas.sql`.
Responsable: P3.

## Tablas que usa el incremento 1

```mermaid
erDiagram
    USUARIO ||--o{ CONTACTO : "envía (opcional)"
    USUARIO ||--o{ DESPENSA_ITEM : posee
    USUARIO ||--o{ RECETA : "carga (admin)"
    CATEGORIA ||--o{ INGREDIENTE : agrupa
    INGREDIENTE ||--o{ SINONIMO : "se llama también"
    INGREDIENTE ||--o{ DESPENSA_ITEM : "está en"
    RECETA ||--o{ RECETA_INGREDIENTE : requiere
    INGREDIENTE ||--o{ RECETA_INGREDIENTE : "se usa en"
    RECETA ||--o{ PASO : tiene
    RECETA ||--o{ RECETA_ETIQUETA : ""
    ETIQUETA ||--o{ RECETA_ETIQUETA : ""
```

| Tabla | Para qué | Relaciones |
|---|---|---|
| `usuario` | Cuentas. `rol` = `general` o `admin`. `hash_contrasena` con `password_hash()`. `color` = color de la heladera elegido (`verde`, `crema`, `celeste`, `rosa`, `noche`). `disposicion` = `normal` o `panoramica`. `volumen` = 0 a 100 (sonidos) | — |
| `contacto` | Consultas del formulario de contacto. `respuesta`, `respondida_en` y `respuesta_enviada`: la respuesta de la administración (DEC-007) | `usuario_id` → usuario (NULL si no estaba logueado; `ON DELETE SET NULL`) · `respondida_por` → usuario (`ON DELETE SET NULL`) |
| `receta` | Contenido principal del sitio | `autor_id` → usuario (`ON DELETE SET NULL`) |
| `receta_ingrediente` | Ingredientes de cada receta, con cantidad y unidad. `peso` = 3 principal, 2 secundario, 1 accesorio (para el puntaje, DEC-008). `es_opcional` no cuenta para el puntaje. `nota` = "picado", "para servir"… | → receta (`CASCADE`), → ingrediente |
| `paso` | Pasos numerados de cada receta. `instruccion` puede tener marcadores `{ing:papa}` que se reemplazan por la cantidad escalada; `segundos_timer` = temporizador del paso (modo cocina) | → receta (`CASCADE`) |
| `etiqueta` · `receta_etiqueta` | Los tipos de receta: vegetariana, sin TACC, económica, dulce (y desde el PR D del incremento 3: vegana, sin lactosa, sin huevo, rápida y merienda salada) | → receta, → etiqueta |
| `sustitucion` | "Si falta X, podés usar Y" (manteca → aceite). Cuenta como medio ingrediente en el puntaje (DEC-008) | `ingrediente_id` y `reemplazo_id` → ingrediente |
| `categoria` · `ingrediente` · `sinonimo` | Catálogo de ingredientes y nombres alternativos (palta = aguacate). `ingrediente.usuario_id` NULL = lista general; con un usuario = ingrediente propio que agregó desde su despensa (DEC-006) | ingrediente → categoria · ingrediente → usuario (`CASCADE`) |
| `despensa_item` | Lo que tiene cada usuario: nivel, vencimiento y ubicación | → usuario (`CASCADE`), → ingrediente |

## Incremento 2

- **Entrega A (hecha):**
  - Se usan `receta_ingrediente.peso`, `nota`, `paso.segundos_timer` y la tabla `sustitucion`.
- **Entrega B (hecha):**

| Tabla | Para qué | Se usa en |
|---|---|---|
| `usuario_basico` | "Siempre tengo": cuenta como disponible y no se descuenta al cocinar (DEC-012) | Mis preferencias, recomendación, catálogo, modo cocina |
| `restriccion_usuario` | "No puedo comer": esas recetas no se recomiendan (DEC-012) | Mis preferencias, recomendación, catálogo |
| `favorito` | Recetas marcadas con ♥ (DEC-012) | Detalle, catálogo, Mis preferencias, API |
| `sesion_cocina` · `paso_completado` | La receta que se está cocinando y los pasos hechos; `stock_descontado` evita descontar dos veces (DEC-011) | Modo cocina, Mi cocina, puntaje (−8 si se cocinó hace poco) |
| `recuperacion` (nueva) | Enlaces de "Olvidé mi contraseña": hash del token, vence en 1 hora, un solo uso (DEC-013) | `olvide.php`, `restablecer.php` |
| `intento_ingreso` (nueva) | Ingresos fallidos por email, para el bloqueo de 15 minutos (DEC-014) | Ingreso (página y API) |
| `receta.imagen` | Ruta de la foto de la receta, dentro de `public/img/recetas/` (DEC-015) | Editor y detalle de la receta, API |

Migración para bases existentes: `database/migraciones/006-incremento-2-b.sql`.

## Incremento 3

Las seis tablas se crean juntas en la entrega A (migración `database/migraciones/007-incremento-3.sql`), aunque
la IA y el plan semanal se programan en las entregas B y C. Los datos con estructura van en `TEXT` con JSON adentro y
las reglas entre columnas se validan en PHP, para que el esquema ande igual en MariaDB y en el MySQL del hosting (DEC-018).

```mermaid
erDiagram
    USUARIO ||--o{ LISTA_COMPRA_ITEM : anota
    INGREDIENTE ||--o{ LISTA_COMPRA_ITEM : "se compra"
    RECETA |o--o{ LISTA_COMPRA_ITEM : "para"
    USUARIO ||--o{ RECETA_IA : guarda
    RECETA_IA |o--o{ LISTA_COMPRA_ITEM : "para"
    USUARIO ||--o{ PLAN_COMIDA : planifica
    RECETA |o--o{ PLAN_COMIDA : ""
    RECETA_IA |o--o{ PLAN_COMIDA : ""
    USUARIO |o--o{ USO_IA : pide
    INGREDIENTE ||--o{ SUGERENCIA_REEMPLAZO : ""
```

| Tabla | Para qué | Relaciones | Se usa en |
|---|---|---|---|
| `lista_compra_item` | La lista de compras. Cada renglón tiene `ingrediente_id` (del catálogo) **o** `texto` (texto libre). `cantidad` NULL = sin cantidad. `comprado_en` NULL = falta comprar. `deshacer` = cómo estaba la despensa antes de comprar (JSON) | → usuario (`CASCADE`), → ingrediente (`CASCADE`), → receta y → receta_ia (`SET NULL`) | Entrega A: `app/lista.php`, receta, despensa, API |
| `receta_ia` | Recetas que propuso la IA. `contenido` = la receta validada (JSON). `guardada` = la guardó la persona. `pasada_a` = la receta del recetario en la que la convirtió la administración ("Pasar al recetario"; no se pasa dos veces). Las no guardadas se borran a los 7 días, cuando alguien le pide algo a la IA (no hay tareas programadas) | → usuario (`CASCADE`), `receta_base` y `pasada_a` → receta (`SET NULL`) | Entrega B: `app/receta-ia.php`, `app/mis-recetas-ia.php`, `admin/ia.php` |
| `respuesta_ia` | Caché de la IA: la misma consulta no se paga dos veces durante 7 días. `clave` = sha256 del tipo y los datos | — | Entrega B |
| `uso_ia` | Cada pedido a la IA: límites por día y panel de administración. `desde_cache` = no llamó a Google; `ok` = 0 con el mensaje en `error` (nunca la clave). Al límite de la persona solo cuentan los `ok` sin caché, los reemplazos 1 cada 5; al del sitio, todas las llamadas reales | → usuario (`SET NULL`) | Entrega B: `admin/ia.php` |
| `sugerencia_reemplazo` | Reemplazos que sugirió la IA (HU-32), para pasarlos a `sustitucion`. Único por ingrediente y `reemplazo_texto`; `veces` suma cada vez que la IA lo vuelve a sugerir. `reemplazo_id` NULL = no está en el catálogo. `pasada` = ya lo revisó la administración: lo pasó a `sustitucion` (calidad 3) o lo descartó; no vuelve a la lista aunque la IA lo sugiera otra vez | → ingrediente (`CASCADE`; el reemplazo, `SET NULL`) | Entrega B: `admin/ia.php` |
| `usuario.nota_lista` (columna nueva, migración `008-nota-lista.sql`) | Cómo se ve la nota de la lista de compras en Mi cocina y Mi despensa: `abierta`, `cerrada` o `nunca` (DEC-019) | — | Entrega A: Mi cocina, Mi despensa, Mis preferencias |
| `plan_comida` | Plan semanal: una receta (del recetario o de la IA) por día y comida. Único por usuario, fecha y momento. `receta_id` **o** `receta_ia_id`, nunca los dos (lo controlan la página, con `PlanSemanal::opcion()`, y `PlanControlador`). `momento` = `almuerzo` o `cena`; `porciones` de 1 a 12. Lo de días que ya pasaron se borra cuando la persona guarda algo (no hay tareas programadas). Lo que falta no se guarda: se calcula cada vez (DEC-022) | → usuario, → receta, → receta_ia (`CASCADE`) | Entrega C: `app/plan.php`, nota "Hoy" de Mi cocina, API `/plan` |
| `usuario.nota_hoy` (columna nueva, migración `009-nota-hoy.sql`) | Cómo se ve la nota "Hoy" del plan en Mi cocina: `abierta`, `cerrada` o `nunca`, como `nota_lista` | — | Entrega C: Mi cocina, Mis preferencias |
| `usuario_tipo` (tabla nueva, migración `010-personalizar.sql`) | Lo que se cuenta en la bienvenida: la **dieta** (`clase` = `dieta`: solo se recomiendan recetas con todos esos tipos) y los **gustos** (`clase` = `gusto`: esas recetas suben). Clave: usuario, clase y tipo (DEC-026) | → usuario y → etiqueta (`CASCADE`) | Entrega D: `app/bienvenida.php`, Mi cocina, Recetas, plan |
| `usuario.nivel_cocina` · `usuario.comensales` (columnas nuevas, migración 010) | Nivel: 1 recién empieza, 2 se defiende, 3 se anima a todo (las recetas más difíciles bajan un poco). Comensales: de 1 a 5 ("5 o más"), las porciones con que se anota cada comida del plan. NULL = no lo contó | — | Entrega D |
| `etiqueta` 5 a 9 (filas nuevas, migración 010) | `vegana`, `sin_lactosa`, `sin_huevo`, `rapida` (se calcula: 30 minutos o menos) y `merienda_salada`, con id fijo. Las reglas de cada tipo están en `Dominio\Tipos` (DEC-025) | — | Entrega D |

### Arreglos del 26/11 (migración `011-cocinar-ia.sql`, DEC-027)

| Tabla | Para qué | Relaciones | Se usa en |
|---|---|---|---|
| `sesion_cocina.receta_id` · `receta_ia_id` (columna nueva) | Una sesión del modo cocina es de una receta del recetario (`receta_id`) **o** de una de la IA (`receta_ia_id`), nunca las dos (lo controla `CocinaRepositorio`). `receta_id` ahora acepta NULL | → receta_ia (`CASCADE`) | `app/cocinar.php`, `app/receta-ia.php`, nota "Hoy" |
| `paso_ia_completado` (tabla nueva) | Los pasos hechos de una receta de la IA, por número (1 = el primero), porque sus pasos están en el JSON de `receta_ia.contenido`. Clave: sesión y número | → sesion_cocina (`CASCADE`) | Modo cocina |

Son **27 tablas**. Una receta de IA sin guardar que se está cocinando no se borra a los 7 días.

## Reglas importantes

- No se puede borrar un ingrediente que usa alguna receta o despensa (la clave foránea lo impide y la página lo avisa).
- Al borrar una receta se borran solos sus ingredientes, pasos y etiquetas (`ON DELETE CASCADE`).
- Un renglón de la lista tiene ingrediente o texto, nunca los dos ni ninguno: lo controla `ListaRepositorio::agregar()`.
  Si el ingrediente ya está sin comprar con una unidad que se puede sumar, se suma en el mismo renglón.
- Comprar (pasar a la despensa) y deshacer se hacen en una transacción: no queda nada a medias.
- Un ingrediente que está en alguna lista de compras se puede borrar: se borra también de la lista (`CASCADE`).
- Un usuario no puede tener dos veces el mismo ingrediente en la misma ubicación (`UNIQUE (usuario_id, ingrediente_id, ubicacion)`).
- El nombre de un ingrediente no se repite en la lista general ni entre los propios de un mismo usuario (`UNIQUE (nombre, ambito)`, donde `ambito` = `usuario_id` o 0).
- Al borrar una cuenta, `UsuarioRepositorio::borrar()` borra primero sus listas ("No puedo comer", "Siempre tengo"),
  la despensa y la lista de compras, y después la cuenta: si no, un ingrediente propio usado en esas listas lo impedía.
- Un tipo de dieta (`vegetariana`, `vegana`, `sin_tacc`, `sin_lactosa`, `sin_huevo`) solo se le pone a una receta si
  ningún ingrediente lo rompe, ni siquiera uno opcional: lo revisa el importador con `Tipos::rompe()`.
- Las búsquedas ignoran tildes y mayúsculas gracias al cotejamiento `utf8mb4_unicode_ci` ("morron" encuentra "Morrón").
