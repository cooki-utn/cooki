# Registro de decisiones

Cada decisión importante se anota acá: qué se decidió, por qué y qué alternativas se descartaron.
Lo más nuevo va arriba. Sirve para el informe y para la defensa.
Formato: decisiones tipo ADR (ver la guía de metodología del equipo, sección 9.2).

---

## DEC-028 · AAAA-MM-DD · (título)
- **Contexto:** 
- **Decisión:** 
- **Alternativas descartadas:** 
- **Consecuencias:** 
- **Participaron:** 

---

## DEC-027 · 2026-11-26 · Arreglos: la IA desde Recetas, paso a paso de la IA y no saltear pasos
- **Contexto:** probando el sitio publicado aparecieron siete arreglos: las notas de Mi cocina empujaban el selector y dejaban un hueco; la IA solo se podía pedir desde Mi cocina; las recetas de la IA no tenían paso a paso; Recetas arrancaba de la A a la Z aunque hubiera recetas que se podían hacer ya; se podía tildar el paso 5 sin hacer el 4; y al guardar una receta de IA no había cómo ir a la lista.
- **Decisión:**
  - **La IA en Recetas sin texto libre.** Lo buscado solo se usa si es un ingrediente del catálogo (con sus sinónimos y en plural): va como `usar_si_o_si` y la receta que no lo use se rechaza. El tipo filtrado va como `que_sea` (vegetariana, sin TACC, sin lactosa y sin huevo se revisan con las mismas reglas que "Adaptar con IA") o elige el tipo (dulce, rápida). Si se buscó otra cosa ("tarta"), la nota lo dice y propone una receta con lo que hay.
  - **Modo cocina de la IA en las mismas tablas.** `sesion_cocina` apunta a `receta` **o** a `receta_ia`; los pasos hechos de la IA van por número en `paso_ia_completado` (sus pasos están en el JSON). El descuento usa los ingredientes que la IA cruzó con el catálogo, con sus cantidades (ya son para sus porciones).
  - **Recetas por lo que tengo, por defecto.** Primero el grupo (todo, falta 1, pocas, muchas) y adentro el puntaje (`Puntaje::compararPorLoQueTengo`). Antes, "Recomendadas" ordenaba solo por puntaje y una receta "Casi" que usa lo que vence podía quedar antes que una completa.
  - **Saltear un paso pregunta**, no lo prohíbe: hay recetas en las que el orden no importa tanto. Tres opciones: también los anteriores, solo este o cancelar. Sin JavaScript, la pregunta va en la página (`cocinar.php?saltea=…`).
  - **Las notas de Mi cocina flotan** (vista normal, desde 860 px) y el desplegable de la lista queda dentro de la nota: así crece hacia abajo y los stickers (inline-flex) se acomodan alrededor.
- **Alternativas descartadas:** pasarle a la IA el texto del buscador (rompe la regla de "sin texto libre" de DEC-020); modo cocina de la IA solo en el navegador (sin descuento y sin seguir desde otro dispositivo); `paso_completado` con un número en lugar del id (perdía la clave foránea con `paso`); no dejar tildar un paso posterior (molesto si el orden no importa); una grilla de CSS para las notas (no deja que los stickers las rodeen).
- **Consecuencias:** migración `011-cocinar-ia.sql` (27 tablas). `POST /api/ia/receta` suma `con` y `estilo`. `Sesion::avisar()` acepta un enlace. 7 pruebas nuevas (228).
- **Participaron:** P2 (Mi cocina y Recetas) y P3 (IA, modo cocina y base)

---

## DEC-026 · 2026-11-14 · Bienvenida "Contanos cómo comés": la dieta filtra, los gustos ordenan
- **Contexto:** una cuenta nueva veía recetas que no le servían (con carne para quien es vegano, con harina para quien es celíaco) hasta que encontraba "No puedo comer" en Mis preferencias. El equipo pidió una pantalla de personalización al crear la cuenta. Se compararon tres formas en una página de prueba (una hoja, paso a paso, "armá tu heladera") y se eligió **paso a paso**.
- **Decisión:**
  - Después de "Crear cuenta" se abre `app/bienvenida.php`: 4 notas (cómo comés · lo que no · tus gustos, cómo te llevás con la cocina y para cuántos cocinás · lo que siempre hay). Todo es opcional ("Lo hago después") y se vuelve a abrir desde **Mis preferencias → Cómo comés**. Con JavaScript se ve una nota por vez; sin JavaScript, las 4 juntas con un solo botón al final.
  - **La dieta es un filtro firme** (vegetariana, vegana, sin TACC, sin lactosa; ninguna = "Como de todo"): en Mi cocina, en el selector de ingredientes y en "Armá mi semana" solo entran recetas con **todos** esos tipos (vegana cuenta como vegetariana). En Recetas, la casilla "Solo de mi dieta" viene marcada y se puede sacar; las que no van dicen "No va con tu dieta". En el desplegable del plan siguen apareciendo, con "(no va con tu dieta)".
  - **Los gustos y el nivel solo ordenan** (`Perfil::ajuste`): +5 de puntaje por cada gusto que cumple la receta (lo dulce, lo salado = merienda salada, lo rápido, lo económico) y −6 por cada punto de dificultad por encima del nivel. No se esconde nada.
  - **Para cuántos cocina** son las porciones con que se anota cada comida del plan si no se escriben otras.
  - **Lo que no come y lo que siempre hay** usan las listas que ya existían (`restriccion_usuario`, `usuario_basico`). Algunas opciones son grupos ("Pescado" = merluza y atún; "Cerdo" = cerdo, panceta, chorizo y jamón). Lo que no está en el catálogo se agrega **como ingrediente propio** (DEC-006) y el panel de Administración avisa "Hay N ingredientes nuevos para revisar", sin correo.
  - Dieta y gustos se guardan en una tabla nueva, `usuario_tipo` (usuario, clase `dieta`/`gusto`, tipo de receta); nivel y comensales, en `usuario`. La lógica pura está en `src/Dominio/Perfil.php` (con `PerfilTest`).
- **Alternativas descartadas:**
  - Que la dieta solo ordene o solo avise: a quien es celíaco no le sirve que la receta con harina aparezca más abajo.
  - Pasar la dieta a "No puedo comer" ingrediente por ingrediente: "vegana" son decenas de ingredientes y cada receta nueva obligaría a revisarlos; con los tipos, el importador ya garantiza que la receta cumple (DEC-025).
  - Guardar todo en una columna JSON del usuario: no se puede consultar con SQL para filtrar las recetas.
  - Mandar un correo al administrador por cada ingrediente nuevo: con el aviso en el panel alcanza y no gasta el cupo de Gmail.
- **Consecuencias:** migración `010-personalizar.sql`. Las recetas de IA no tienen tipos revisados, así que en el plan no se filtran por dieta. Se arregló un error viejo que la bienvenida hacía más común: no se podía borrar una cuenta con un ingrediente propio en sus listas (`UsuarioRepositorio::borrar()` borra antes listas, despensa y lista de compras).
- **Participaron:** P3 (lógica y recomendación), P2 (pantallas), P1 (base de datos), P4 revisa

---

## DEC-025 · 2026-11-14 · Tipos de receta con dibujo, "Rápida" calculada y listas desplegables con dibujo
- **Contexto:** los tipos se mostraban como estaban en la base ("sin tacc", "economica"), sin mayúscula ni tildes, y había solo 4. El equipo pidió tipos con dibujo, tipos nuevos con recetas nuevas y un dibujo para la dificultad.
- **Decisión:**
  - **9 tipos** con nombre, explicación y sticker en `src/Dominio/Tipos.php` (con `TiposTest`): Vegetariana, **Vegana**, Sin TACC ("apta celíacos"), **Sin lactosa**, **Sin huevo**, **Rápida**, Económica, Dulce y **Merienda salada**. En la base sigue la clave (`sin_tacc`); el nombre lindo se arma al mostrar. Los dibujos están en `public/img/tipos/`.
  - **Las reglas de cada dieta** están en un solo lugar (`Tipos::rompe()`): vegetariana sin carnes ni atún; vegana además sin lácteos, huevo, miel, dulce de leche, mayonesa, tapas (llevan grasa), galletitas ni chocolate; sin lactosa sin lácteos ni dulce de leche; sin huevo sin huevo ni mayonesa. Los opcionales también cuentan: para una alergia, más vale no arriesgar. El importador las revisa y no carga una receta que dice "vegana" y lleva manteca.
  - **"Rápida" no se elige: se calcula** (preparación + cocción ≤ 30 minutos) al importar y al guardar desde la administración. Escribirla en un JSON es un error.
  - **Estilo:** la cinta de papel con el sticker que sobresale a la izquierda; la **dificultad con un semáforo** (verde Fácil, amarillo Media, rojo Difícil) con el texto siempre al lado. Se compararon cinta, sticker y chapita para los tipos, y gorros, llamitas, cucharas y semáforo para la dificultad.
  - **Listas desplegables con dibujo** en Recetas (dificultad, tipo y orden): un `<select>` no puede mostrar dibujos, así que `desplegable()` (`src/ayudas.php`) arma un `<details>` con botones de opción y `js/desplegable.js` lo cierra al elegir. Sin JavaScript se abre, se elige y se toca Buscar.
  - **8 recetas nuevas** con ingredientes del catálogo: 4 veganas y 4 meriendas saladas. Las que ya estaban suman Vegana, Sin lactosa y Sin huevo si cumplen la regla.
  - **"¿Falta algún tipo?"** al final de Recetas: queda como consulta de Contacto con el asunto "Sugerencia de tipo" (hasta 5 por día y por persona).
- **Alternativas descartadas:**
  - Un tipo "Celíaca" aparte: es lo mismo que Sin TACC; se aclara en el filtro y en la bienvenida.
  - Calcular todos los tipos de dieta solos: un ingrediente puede tener variantes (fideos con o sin huevo) y el equipo prefiere decidir cada receta; el importador evita los errores.
  - Una librería de listas desplegables: el proyecto no usa frameworks y `<details>` funciona sin JavaScript.
  - Chipá y fainá: necesitan ingredientes que no están (almidón de mandioca, harina de garbanzo); quedan para más adelante.
- **Consecuencias:** etiquetas 5 a 9 con id fijo en `seed.sql` y en la migración 010, que también suma las recetas y les pone los tipos a las que ya estaban. Hay que importarla **una sola vez**. Las tarjetas con muchos tipos ocupan más alto.
- **Participaron:** P2 (dibujos y pantallas), P3 (importador y recetas), P1 (base de datos), P4 revisa

---

## DEC-024 · 2026-11-13 · Menú de stickers con dibujo, notas que se enderezan y letras sin salto
- **Contexto:** al probar el incremento 3 en el hosting, el equipo pidió un menú más claro que las bolitas de colores, notas más cómodas de tocar y el pie con Contacto y Quiénes somos. También se notó que al cambiar de página "se agrandaba todo y después se acomodaba".
- **Decisión:**
  - **Menú de stickers con dibujo.** Se compararon 8 estilos en una página de prueba y se eligió el de **stickers con dibujo**: cada enlace lleva su dibujo (horno para Mi cocina, heladera para Mi despensa, libro, plan, bolsa, sobre, llave…) en `public/img/menu/`, con el texto abajo. La página actual tiene el texto resaltado con fibra. Los stickers se reparten a lo ancho de la barra con un espacio parejo (`--espacio-menu`), y la cuenta y "Preferencias" (antes "Ajustes", sin cuenta) siguen el mismo estilo. En el celular, los dibujos son de 32 px dentro del menú desplegable.
  - **Con cuenta, Contacto y Quiénes somos van al pie** como stickers chicos, arriba de "Cooki · año · Proyecto integrador…". Sin cuenta, Contacto sigue en el menú.
  - **Notas con algo para tocar** (un enlace, un botón o un campo): están un poco inclinadas, se ponen **derechas** con el mouse encima, y al salir se hamacan y vuelven a su inclinación (amplía DEC-021 y la entrega B).
  - **Letras sin salto:** el texto se muestra enseguida con una letra del sistema del mismo ancho (`@font-face` de respaldo con `size-adjust`: Segoe Print al 68,5 % para Caveat, Consolas al 111,3 % para Space Mono, y otras dos de reserva). Las tres letras principales se piden por adelantado (`<link rel="preload">`) y el navegador guarda las letras, los dibujos y el CSS/JS (`public/.htaccess` con `mod_expires` y `mod_headers`, dentro de `IfModule`).
- **Alternativas descartadas:**
  - Otros estilos de menú: letras magnéticas, rótulos de cinta, chapitas, una tira magnética o una columna al costado. La columna quedó probada en un ejemplo y no se adoptó por ahora.
  - `font-display: block` (texto invisible hasta que llega la letra): en el hosting gratuito puede tardar y la página queda en blanco.
  - Sacar las letras propias: son parte del estilo Heladera.
- **Consecuencias:** 12 dibujos nuevos en `public/img/menu/` y `public/img/plan.svg`. La imagen de Docker activa `expires` y `headers` (hay que reconstruirla con `--build`). Si el hosting no tiene esos módulos, todo anda igual, sin caché. Medido con las letras bloqueadas: el menú pasó de 627 px a 482 px (el real mide 490), y el título del inicio de 190 px (3 renglones) a 68 px.
- **Participaron:** P2 (pantallas, dibujos y CSS)

---

## DEC-023 · 2026-11-09 · MySQL usa la misma hora que PHP
- **Contexto:** PHP trabaja con la hora de Argentina (`bootstrap.php`), pero el MySQL del hosting está en UTC. Entre las 21 y las 24, `CURDATE()` ya era el día siguiente: "vence hoy", "hace poco", los límites diarios de la IA y el plan semanal se corrían un día.
- **Decisión:** al conectarse, `Db::conexion()` ejecuta `SET time_zone` con el desfase de PHP (por ejemplo `-03:00`). Se manda como número y no como nombre de zona porque los servidores compartidos no siempre tienen cargada la tabla de zonas horarias.
- **Alternativas descartadas:**
  - Calcular todas las fechas en PHP y no usar `CURDATE()`/`NOW()`: hay que tocar muchas consultas y es fácil olvidarse de una.
  - `SET time_zone = 'America/Argentina/Buenos_Aires'`: falla si el servidor no tiene las zonas cargadas.
- **Consecuencias:** una consulta más al conectarse (no se nota). Si Argentina volviera a tener horario de verano, el desfase sigue a PHP solo.
- **Participaron:** P1 (base de datos y hosting)

---

## DEC-022 · 2026-11-10 · Plan semanal: lo que falta gastando la despensa en orden y "Armá mi semana"
- **Contexto:** el plan semanal (HU-35 a HU-37) tiene que decir qué le falta a cada comida y armar la semana sola. Si cada comida se mira por separado, el almuerzo y la cena "usan" los mismos 2 huevos y la lista sale corta. El hosting no tiene tareas programadas y la IA tiene un cupo diario.
- **Decisión:**
  - **Lógica pura** en `src/Dominio/PlanSemanal.php` (sin base de datos, con `PlanSemanalTest`). La semana son los 7 días desde hoy, con almuerzo y cena. En cada lugar va una receta del recetario o una de "Mis recetas de IA", con sus porciones (de 1 a 12; si no se eligen, las de la receta).
  - **Simulación en orden:** `simular()` recorre las comidas de hoy en adelante y "gasta" lo que usa cada una con la lógica de `Descuento` (resta la cantidad, o baja un nivel si no se puede comparar). Cada ingrediente queda como **tengo**, **usado** (lo gastó una comida anterior, y dice cuál), **vence** (vence antes de ese día) o **falta**. Lo opcional, los básicos, "Siempre tengo" y lo que la persona no come no cuentan, como en la lista de compras.
  - **"Armá mi semana"** (`armar()`) completa solo los lugares vacíos, en orden. En cada uno elige con el `Puntaje` de Mi cocina, mirando lo que dejaron las comidas anteriores: primero las que entran en un grupo (ahora, falta 1, casi) y si no, la de más puntaje. No repite recetas en la semana ni usa las que tienen algo que la persona no come. **No usa la IA**: las recetas de IA guardadas entran solo si se marca "Incluir mis recetas de IA".
  - **El desplegable** de cada lugar agrupa las recetas por lo que les faltaría **ahí** ("Tenés todo", "Te falta 1 cosa", "Te faltan 2 cosas", "Te faltan 3 o más"), contando lo que usan las comidas de antes. Las favoritas llevan ♥ y las de IA, "(IA)".
  - **Lo que falta, a la lista:** de una comida o de toda la semana, con las cantidades de la simulación y la suma de la lista (DEC-018).
  - **Sin tareas programadas:** lo planeado para días que ya pasaron se borra cuando la persona guarda algo.
  - **Con JavaScript** (`plan.js`), guardar, quitar y "+ lista" no recargan la página. Como un cambio cambia lo que falta en las comidas siguientes, después de cada cambio se vuelve a pedir la página (con `X-Requested-With`) y se reemplazan las comidas. Sin JavaScript todo anda con formularios comunes.
  - **Nota "Hoy" en Mi cocina:** el almuerzo y la cena de hoy, con "Cocinar" (modo cocina con las porciones del plan). Se cierra y se apaga como la nota de la lista (`usuario.nota_hoy`, migración 009).
- **Alternativas descartadas:**
  - Calcular cada comida por separado: la lista de la semana sale corta y "Tenés todo" engaña.
  - Armar la semana con la IA: gasta el cupo diario y puede tardar más de los 20 segundos del hosting.
  - Buscar la mejor combinación de toda la semana: son demasiadas combinaciones para 14 lugares. Elegir lugar por lugar, en orden, ya usa primero lo que vence y responde enseguida.
  - Que `plan.js` arme el HTML de las comidas: duplicaría en JavaScript la lógica de PHP. Pedir la página otra vez reusa la misma vista.
- **Consecuencias:** la tabla `plan_comida` ya venía en la migración 007 (DEC-018); la 009 suma `usuario.nota_hoy`. API nueva: `GET /plan`, `PUT` y `DELETE /plan/{fecha}/{momento}` (con `Router::put()`). 22 pruebas nuevas (`PlanSemanalTest` y `PlanTest`).
- **Participaron:** P3 (lógica del plan y recetas), P2 (pantallas, `plan.js` y la lista)

---

## DEC-021 · 2026-11-09 · "Volver" deja la pantalla a la misma altura
- **Contexto:** la flecha de volver (DEC-017) sabe de qué página venís, pero te llevaba al principio. Si en Mi cocina bajabas hasta las recetas, abrías una y tocabas "Volver a Mi cocina", tenías que volver a bajar.
- **Decisión:** un JavaScript chico para todo el sitio (`sitio.js`, sección 9). Antes de salir de cada página anota en `sessionStorage` hasta dónde se había bajado, por dirección (ruta y parámetros, sin `atras`; guarda las últimas 30). Al tocar una flecha `.volver` anota adónde se va; si la página que se abre es esa, baja a la altura guardada sin desplazamiento suave, y otra vez cuando terminan de cargar las fotos si la persona no se movió. La marca se usa una sola vez. Si `sessionStorage` no se puede usar (ventana privada, sitio bloqueado), todo está en `try/catch` y la flecha anda como antes.
- **Alternativas descartadas:**
  - `history.back()`: si la receta se recargó mientras la mirabas (porciones, "+ lista", favorita), vuelve a la misma receta y no a Mi cocina.
  - Guardar la altura en la sesión de PHP o en la dirección (`#ancla`): hace falta un pedido más o ensucia los enlaces, y no sirve para las listas sin anclas.
- **Consecuencias:** sin JavaScript la flecha lleva al principio de la página, como antes. Entrar a una página por el menú o por un enlace común la abre arriba, como siempre.
- **Participaron:** P2 (pantallas y `sitio.js`)

---

## DEC-020 · 2026-11-09 · La IA: Gemini gratuito, con límites, caché y revisión de la administración
- **Contexto:** el incremento 3 suma tres usos de la IA: una receta nueva con lo que hay en la despensa (HU-30), adaptar una receta del recetario (HU-31) y "¿Con qué lo reemplazo?" (HU-32). El hosting gratuito corta cada página a los 20 segundos y no tiene tareas programadas. El proyecto no tiene presupuesto, una respuesta de la IA puede estar mal y nadie tiene que mandar datos personales a otra empresa.
- **Decisión:**
  - **Gemini, plan gratuito**, modelo `gemini-3.5-flash-lite` con `thinkingLevel: minimal` (respondió en 1,3 s en la prueba del hosting). El modelo va **solo** en `IA_MODELO`: Google retira modelos, y si pasa, Administración → IA lo avisa. Sin `IA_CLAVE` la IA queda apagada y el resto del sitio anda igual. Todo pasa por la interfaz `ProveedorIa`, así las pruebas usan un Gemini de mentira y se podría cambiar de proveedor.
  - **Privacidad:** a Google se le mandan solo ingredientes, restricciones y las opciones elegidas, nunca el nombre ni el correo. La persona elige opciones (porciones, tiempo, tipo, adaptación), no escribe texto libre: así nadie le da instrucciones raras a la IA.
  - **No se confía en la respuesta:** `RecetaIa` la valida (unidades, cantidades, hasta 15 ingredientes y 12 pasos), la cruza con el catálogo por nombre, plural y sinónimo, y la **rechaza** si usa algo que la persona no come o si no cumple la adaptación pedida. Cada receta lleva el sello "Sugerida por IA · revisala antes de cocinar".
  - **El tiempo:** `IA_TIMEOUT` de 12 s y un solo reintento, solo si la respuesta vino mal y todavía da el tiempo.
  - **Límites:** `IA_LIMITE_USUARIO_DIA` (5) por persona y `IA_LIMITE_GLOBAL_DIA` (200) para todo el sitio, por debajo del cupo gratuito. A la persona solo le descuentan los pedidos que salieron bien; al sitio, todas las llamadas reales. Los reemplazos gastan **1 pedido cada 5** (el primero de cada 5), y la pantalla dice cuántos quedan sin gastar.
  - **Caché de 7 días:** la misma consulta (mismo tipo y mismos datos, en cualquier orden) sale de la caché sin llamar a Google ni descontar, y la pantalla marca "ya consultado · no gasta". "Pedir otra" no sale de la caché: le pasa a la IA los títulos que ya vio. Solo "Con lo que tengo" manda la despensa, así las otras adaptaciones sirven para todos.
  - **Sin tareas programadas:** la caché vieja y las recetas que nadie guardó se borran a los 7 días, cuando alguien le pide algo a la IA.
  - **Solo lo que hace falta:** "Adaptar con IA" ofrece las adaptaciones que la receta no cumple; "¿Con qué lo reemplazo?" aparece en lo que falta y no tiene reemplazo en la tabla. La respuesta del reemplazo no se guarda en la cuenta.
  - **Nada de la IA entra solo al recetario.** En Administración → IA se ve el uso de hoy y de 7 días por tipo, con los errores. "Pasar al recetario" abre la receta en el editor, revisable; recién al guardar se publica, y queda anotada para no pasarla dos veces. Lo que no está en el catálogo general queda afuera con un aviso. Se convierte directo al formulario, con los mismos campos y unidades que el importador JSON, porque el importador rechaza la receta entera si falta un ingrediente. Los reemplazos sugeridos se pasan a `sustitucion` con calidad 3 o se descartan (y no vuelven). Las recetas se muestran sin decir quién las guardó.
- **Alternativas descartadas:**
  - Una IA paga o un modelo propio: no hay presupuesto ni servidor.
  - Un campo de texto libre para pedir la receta: abre la puerta a instrucciones raras y no deja usar la caché.
  - Descontar también los errores: la persona pagaría por fallas de Google.
  - Limpiar con una tarea programada (cron): el hosting no tiene.
  - Pasar las recetas de IA por `ImportadorRecetas`: no deja revisar la receta si le falta un solo ingrediente del catálogo.
  - Publicar sola una receta de IA bien valorada: una receta mal escrita no puede llegar al recetario sin que alguien la lea.
- **Consecuencias:** variables `IA_*` nuevas en el `.env` ([publicar.md](publicar.md), paso 7). Las tablas ya estaban en la migración 007 (DEC-018); `sugerencia_reemplazo.pasada` quiere decir "ya revisada". Ninguna prueba usa la IA real (`servidor-ia-falso.php`, `IaTest`, `ClienteGeminiTest`, `RecetaIaTest`). Hay una nota **IA** en el panel.
- **Participaron:** P1 (límites, privacidad y administración), P3 (recetas, catálogo y base de datos), P2 (pantallas y `ia.js`)

---

## DEC-019 · 2026-11-09 · La lista a mano en Mi cocina y Mi despensa, otra cantidad y comprar todo
- **Contexto:** al probar la lista, el equipo pidió verla sin entrar a la página Lista, poder cerrarla o apagarla, anotar cuando se compra otra cantidad de la prevista y marcar todo junto. En Mi despensa, los "+ lista" quedaban abajo de todo y no se veía de qué ingrediente eran.
- **Decisión:**
  - **Nota de la lista:** un post-it celeste al lado de "Usalo pronto" (Mi cocina) y arriba en el medio, entre el título con los filtros y "+ Agregar producto" (Mi despensa). Muestra 4 cosas; "Ver N más" despliega el resto por encima de lo que hay abajo, sin empujar la página (un `<details>`, anda sin JavaScript). "Ir a mi lista" lleva a la página Lista. "✕" la cierra y queda un recuadro chico ("Lista de compras · 3") que la vuelve a desplegar.
  - **Se guarda en la cuenta** (`usuario.nota_lista`: `abierta`, `cerrada` o `nunca`), como el color de la heladera. En Mis preferencias, "Mostrar mi lista de compras en Mi cocina y Mi despensa": apagada, no aparece ni siquiera cerrada. Va en la migración 008, porque la 007 ya estaba importada en el hosting.
  - **"+ lista" en Mi despensa** va al lado de la cantidad, en la misma fila del ingrediente.
  - **Otra cantidad:** cada renglón tiene "Otra cantidad", que abre un campito con la cantidad y la unidad y "Lo compré". Esa cantidad es la que pasa a la despensa y queda en el renglón; "Deshacer" vuelve a la prevista (se guarda en `deshacer`).
  - **Marcar todo como comprado:** un botón que pasa todo lo que falta a la despensa, en una transacción. Cada cosa se puede deshacer por separado.
- **Alternativas descartadas:**
  - Guardar si la nota está cerrada en una cookie: en el celular volvería a aparecer.
  - La nota "asomada" en el costado de la pantalla: se pisa con la manija de la heladera. El recuadro chico queda en el mismo lugar.
  - Editar la cantidad tocándola: sin JavaScript no anda.
- **Consecuencias:** migración nueva `008-nota-lista.sql`. Pruebas nuevas en `ListaTest`.
- **Participaron:** P2 (lista y pantallas), P1 (preferencias de la cuenta)

---

## DEC-018 · 2026-11-09 · Tablas del incremento 3 y lista de compras
- **Contexto:** el incremento 3 suma la lista de compras, el plan semanal y la IA. El hosting usa MySQL y Docker usa MariaDB 11.4, que guarda `JSON` como texto y trata algunos `CHECK` distinto. La lista tiene que conectarse con la despensa sin perder datos si algo falla.
- **Decisión:**
  - **Una sola migración** (`007-incremento-3.sql`) con las seis tablas, aunque la IA y el plan se programen después: en el hosting se importa una vez.
  - **`TEXT` en lugar de `JSON`, y sin `CHECK` entre columnas:** lo que tiene estructura (la receta de la IA, la caché, el estado para "Deshacer") se guarda como JSON en un `TEXT`, y reglas como "un renglón tiene ingrediente o texto" se validan en PHP. Así el mismo archivo anda en las dos bases.
  - **Sumar en la lista:** si el ingrediente ya está sin comprar con la misma unidad (o g con kg, ml con l), se suma en el mismo renglón; si no, va aparte. Tocar dos veces "Agregar lo que falta" de la misma receta no duplica.
  - **Comprar:** al tildar, el ingrediente pasa a la despensa en una transacción. Queda en nivel "Normal" (o "Mucho" si ya lo tenía), vence hoy + vida útil y va a la ubicación que ya tenía. Si es nuevo: heladera para lácteos y carnes, y para verduras, frutas y huevos que duran 14 días o menos; alacena para el resto. Si se sabe cuánto había y cuánto se compró, se suman las cantidades.
  - **Deshacer:** se guarda cómo estaba la despensa antes (en `deshacer`) y se puede volver atrás hasta que termina el día.
  - **Lo que falta de una receta** no incluye lo que hay en la despensa, los básicos, lo de "Siempre tengo", lo que la persona no come ni lo opcional, y usa las cantidades de las porciones elegidas.
  - **Compartir:** "Copiar la lista", un enlace `wa.me` con el texto (no se manda nada a otro servidor) y una vista de impresión con `@media print`.
  - **El buscador de stickers** pasó de `despensa.js` a `elegir.js`, que usan la despensa y la lista.
- **Alternativas descartadas:**
  - Columnas `JSON` y `CHECK`: dependen de la versión de la base del hosting.
  - Una tabla aparte para el historial de compras: alcanza con guardar el estado anterior en el mismo renglón.
  - Que tildar solo marque y que la despensa se actualice recién con "Pasar todo": con JavaScript, tildar ya pasa el ingrediente (con Deshacer); "Pasar lo tildado a mi despensa" queda para cuando no hay JavaScript.
- **Consecuencias:** las reglas que no controla la base tienen pruebas (`ListaComprasTest`, `ListaTest`). Si se borra un ingrediente que está en alguna lista, se borra también de la lista. Hay un imán nuevo, **Lista**, en el menú.
- **Participaron:** P2 (lista de compras), P3 (base de datos)

---

## DEC-017 · 2026-11-04 · Flecha de volver a la página anterior, vencidos aparte e ingredientes "a gusto"
- **Contexto:** la flecha de una receta siempre llevaba al catálogo, aunque se hubiera llegado desde Mi cocina o desde las favoritas. En "Usalo pronto" aparecía lo vencido, que ya no se puede usar. Y un ingrediente de receta sin cantidad se mostraba solo con el nombre.
- **Decisión:**
  - **Volver:** `enlaceVolver()` vuelve a la página de la que se vino (con sus filtros y su página), tomada de la dirección anterior del navegador. Solo se aceptan páginas de este sitio que están en `PAGINAS_PARA_VOLVER`. Se recuerda en la sesión por página, así se mantiene aunque la página se recargue (porciones, favorito). Si no se sabe de dónde vino, va a la página de siempre. Al lado puede llevar atajos a otras secciones, y no se repite el destino de la flecha. Los formularios dentro de un listado (editar un usuario o un ingrediente) vuelven siempre al listado.
  - **Vencidos:** Mi cocina los cuenta en un papelito al lado de "Usalo pronto", con un enlace a la despensa filtrada por vencidos.
  - **"A gusto":** sin cantidad ni unidad, la receta dice "a gusto" (la pizca sigue siendo "una pizca"). Con unidad y sin cantidad, el editor avisa del error.
- **Alternativas descartadas:** `history.back()` con JavaScript (no funciona si se entró directo con un enlace, y no se puede mostrar adónde vuelve); pasar el origen en cada enlace con `?desde=` (hay que tocar todos los enlaces del sitio).
- **Consecuencias:** depende de que el navegador mande la dirección anterior, lo que asegura `Referrer-Policy: same-origin` (DEC-016). Sin ella, la flecha va a la página de siempre.
- **Participaron:** P3

---

## DEC-016 · 2026-11-03 · API ampliada y preparación para el hosting
- **Contexto:** el contrato de la API (docs/api.md) dejaba para el incremento 2 el registro, el ingreso y los datos de cada usuario. Además, el sistema tiene que publicarse en un hosting gratuito.
- **Decisión:**
  - **API:** `POST /usuarios`, `POST /sesion` y `DELETE /sesion`, `GET /yo`, `GET /recetas` (paginado), `GET /recetas/{id}?porciones=N`, `GET /recomendaciones`, `GET /despensa` y `POST`/`DELETE /favoritos/{id}`. Usan la misma sesión que las páginas. Las que modifican datos solo aceptan JSON, lo que también protege contra CSRF. El ingreso por la API tiene el mismo bloqueo por intentos que la página.
  - **Producción** (`APP_ENV=produccion`): los errores no se muestran, quedan en el log, y la persona ve la página de error común.
  - **Encabezados de seguridad** en todas las respuestas: `nosniff`, `SAMEORIGIN`, `Referrer-Policy: same-origin` y `Permissions-Policy`.
  - **HTTPS:** `FORZAR_HTTPS=1` manda todo a https, y la cookie de sesión es `secure` cuando la página llega por https (también detrás del proxy del hosting).
  - **Paquete:** `scripts/empaquetar.php` arma el zip para subir, y `docs/publicar.md` tiene el paso a paso.
- **Alternativas descartadas:**
  - Tokens (JWT) para la API: la app móvil todavía no existe y la cookie de sesión alcanza.
  - Política de contenido (CSP): queda pendiente, porque el mapa de Contacto y los estilos en línea necesitan excepciones que hay que probar en el hosting.
- **Consecuencias:** pruebas nuevas en `ApiTest`. El hosting necesita PHP 8.2 o más nuevo, `pdo_mysql` y `fileinfo`.
- **Participaron:** P3 (API), P1 (hosting y seguridad)

---

## DEC-015 · 2026-11-03 · Foto de receta y paginación
- **Contexto:** el plan del incremento 2 pide que las recetas puedan tener foto y que los listados largos se paginen. Con 62 recetas y 107 ingredientes, las listas ya eran largas.
- **Decisión:**
  - **Foto:** se sube desde el editor de recetas. Puede ser JPG, PNG o WebP, pesar hasta 2 MB y medir entre 200 y 6000 px.
    - El tipo se comprueba por el contenido (`finfo` y `getimagesize`), no por la extensión.
    - El nombre del archivo lo arma el sistema (`receta-ID-azar.ext`).
    - Se guarda en `public/img/recetas/`, que no va al repositorio y tiene un `.htaccess` que impide ejecutar código.
    - Al reemplazar o quitar la foto, y al borrar la receta, se borra el archivo.
  - **Paginación:** `Dominio\Paginacion` y la vista `paginacion.php`. Se usa en el catálogo (12 por página), en las recetas y los usuarios de administración (20) y en los ingredientes (30). Los enlaces conservan la búsqueda y los filtros, y funcionan sin JavaScript.
- **Alternativas descartadas:**
  - Guardar la foto en la base (BLOB): agranda los volcados y complica el hosting.
  - Achicar las fotos con GD: no todos los hostings gratuitos la tienen; el límite de 2 MB alcanza.
  - Paginar en SQL con `LIMIT`: el orden "recomendadas" se calcula en PHP (el puntaje), así que se corta la lista ya ordenada.
- **Consecuencias:**
  - La carpeta `public/img/recetas/` tiene que tener permiso de escritura en el hosting.
  - Pruebas `FotoRecetaTest`, `PaginacionTest` y `ListadosTest`.
- **Participaron:** P3 (foto y catálogo), P5 (listados de administración)

---

## DEC-014 · 2026-11-03 · Bloqueo por intentos de ingreso
- **Contexto:** sin límite, alguien puede probar miles de contraseñas contra una cuenta.
- **Decisión:**
  - **Regla:** 5 contraseñas mal en 15 minutos para el mismo email bloquean ese email 15 minutos. Está en `Dominio\Bloqueo`, que se prueba sin base de datos.
  - **Mientras dura** no se prueba ninguna contraseña, ni siquiera la correcta, y se ve "Demasiados intentos" (código 429).
  - **Cuándo se borran los fallos:** al ingresar bien y al cambiar la contraseña con el enlace del correo.
  - **El registro de fallos:** tabla `intento_ingreso` (email, IP, momento). Se guarda aunque la cuenta no exista, para no revelar qué emails están registrados, y se limpia sola después de un día.
- **Alternativas descartadas:**
  - Bloquear por IP: en una facultad o un hogar muchas personas comparten la misma.
  - Un captcha: depende de un servicio externo.
  - Bloquear la cuenta hasta que la desbloquee un administrador: cualquiera podría bloquear la cuenta de otro.
- **Consecuencias:** migración `006-incremento-2-b.sql`. Pruebas `BloqueoTest` y `RecuperarTest`.
- **Participaron:** P1

---

## DEC-013 · 2026-11-03 · Recuperar la contraseña por correo, con un cliente SMTP propio
- **Contexto:** quien se olvida la contraseña no tenía cómo entrar. Para mandar el enlace hace falta un correo que funcione también en el hosting, y el proyecto no usa Composer en producción.
- **Decisión:**
  - **Cliente SMTP propio** (`src/Smtp.php`). Habla con el servidor de correo por un socket: EHLO, STARTTLS o SSL, AUTH LOGIN, MAIL FROM, RCPT TO, DATA y QUIT.
    - Se configura en `.env` (`MAIL_HOST`, `MAIL_PORT`, `MAIL_SEGURIDAD`, `MAIL_USUARIO` y `MAIL_CONTRASENA`).
    - Con Docker va a Mailpit.
    - Si `MAIL_HOST` está vacío, `Correo` usa `mail()` como antes.
    - `Correo::armar()` arma el mensaje: asunto codificado y cuerpo en base64.
  - **"¿Olvidaste tu contraseña?"** (`olvide.php`) manda un enlace a `restablecer.php` con un token de 64 caracteres.
    - En la base se guarda solo su hash SHA-256 (tabla `recuperacion`).
    - El enlace vale 1 hora y una sola vez; al usarlo se anulan los demás.
    - Como mucho se mandan 3 por hora por cuenta.
    - La respuesta es la misma exista o no la cuenta.
- **Alternativas descartadas:**
  - PHPMailer: es la opción más usada, pero suma una dependencia de Composer, y escribir el cliente sirve para entender el protocolo.
  - Mandar una contraseña nueva por correo: viaja en texto y queda en la casilla.
  - Preguntas secretas: son fáciles de adivinar.
- **Consecuencias:**
  - Migración `006-incremento-2-b.sql`.
  - Pruebas `SmtpTest`, con un servidor SMTP de mentira en otro proceso, y `RecuperarTest`.
  - En el hosting hay que configurar un servidor de correo (ver `docs/publicar.md`).
- **Participaron:** P1

---

## DEC-012 · 2026-11-03 · Preferencias: siempre tengo, no puedo comer y favoritas
- **Contexto:** las tablas `usuario_basico`, `restriccion_usuario` y `favorito` estaban desde el incremento 1, y la recomendación ya las consultaba, pero no había pantalla para cargarlas.
- **Decisión:**
  - Página `app/mis-preferencias.php`, a la que se llega desde el menú de la cuenta. Tiene dos hojas con los ingredientes como stickers (se agregan eligiendo de la lista y se quitan con ×) y las recetas favoritas.
  - **"Siempre tengo":** cuenta como disponible en todas las recetas (también en el "Tenés X de Y" del catálogo) y no se descuenta al cocinar.
  - **"No puedo comer":** esas recetas no se recomiendan; en el catálogo llevan "Tiene algo que no comés" y en el detalle el ingrediente dice "No lo comés".
  - **Favoritas:** botón ♡ en el detalle de la receta (sin recargar, con JavaScript), ♥ en las tarjetas y "Solo mis favoritas" en el buscador.
- **Alternativas descartadas:**
  - Ocultar del catálogo las recetas con algo que no come: es mejor mostrarlas con el aviso, porque a veces se puede reemplazar.
  - Favoritas solo en el navegador: no siguen al usuario.
- **Consecuencias:**
  - Sin cambios en la base. María (seed) trae ajo en "Siempre tengo" y dos favoritas.
  - Pruebas en `PreferenciasTest`.
- **Participaron:** P1 (página y cuenta), P3 (consultas y recomendación)

---

## DEC-011 · 2026-11-03 · Modo cocina con el progreso en la cuenta y descuento de la despensa
- **Contexto:** el detalle de la receta solo recordaba los pasos tildados en el navegador. El plan pide un modo cocina que sobreviva a recargar la página y que, al terminar, descuente de la despensa lo que se usó una sola vez.
- **Decisión:**
  - **Página `app/cocinar.php`:** se empieza con "Cocinar paso a paso" desde la receta (con las porciones elegidas).
    - Un paso por hoja, con letra grande y el paso actual resaltado; "Listo" lo marca sin recargar la página.
    - Temporizadores que suenan, vibran y avisan a los lectores de pantalla.
    - Pide no apagar la pantalla.
  - **El progreso** queda en `sesion_cocina` y `paso_completado`: se sigue desde Mi cocina, desde la receta o desde otro dispositivo. Cada usuario cocina una receta a la vez.
  - **Al terminar** se muestra cómo queda la despensa ("Papa: 1 kg → 0,4 kg") y se puede destildar lo que no se usó.
    - El descuento (`Dominio\Descuento`) resta la cantidad cuando las unidades se pueden comparar: g y kg, ml y l, y unidades con gramos si se sabe cuánto pesa una. Si no, baja un nivel.
    - No se descuentan los básicos ni lo que el usuario marcó como "Siempre tengo".
    - `stock_descontado` y una transacción evitan descontar dos veces.
- **Alternativas descartadas:**
  - Guardar el progreso solo en el navegador: se pierde al cambiar de dispositivo.
  - Descontar sin preguntar: el usuario puede haber usado otra cosa.
  - Pedir la cantidad usada de cada ingrediente: es lento mientras se cocina.
- **Consecuencias:**
  - Las recetas terminadas pesan en el puntaje ("−8 si la cocinó en la última semana", DEC-008).
  - El tiempo de los temporizadores se guarda en el navegador.
  - Pruebas `DescuentoTest` y `CocinaTest`.
- **Participaron:** P4 (modo cocina), P3 (descuento)

---

## DEC-010 · 2026-10-31 · Perfil: cambiar datos y contraseña, y dar de baja la cuenta
- **Contexto:** el incremento 1 no dejaba al usuario cambiar su nombre, su email ni su contraseña, ni borrar su cuenta. Lo pide el bloque 2.4 del plan.
- **Decisión:**
  - Página `app/perfil.php` con tres formularios. Para cambiar la contraseña o borrar la cuenta pide la contraseña actual.
  - La baja pide además una casilla de confirmación.
  - Al borrar la cuenta, la despensa, los ingredientes propios y las preferencias se van con ella (`ON DELETE CASCADE`). Las consultas de contacto quedan sin usuario.
  - La última cuenta de administración no se puede borrar.
  - Se entra desde el menú de la cuenta.
- **Alternativas descartadas:**
  - Una baja lógica (marcar la cuenta como inactiva): conserva datos personales que ya no hacen falta.
  - Pedir la confirmación por mail: queda para cuando esté el correo real (entrega B).
- **Consecuencias:** sin cambios en la base. Pruebas en `tests/Integracion/PerfilTest.php`.
- **Participaron:** P1

---

## DEC-009 · 2026-10-31 · Recetario en JSON con importador y validador
- **Contexto:** cargar decenas de recetas desde el ABM, de a una, es lento y no deja revisarlas entre todos en un PR.
- **Decisión:**
  - Cada receta es un archivo en `database/recetas/*.json` (formato en `docs/guia-recetas.md`).
  - `scripts/importar-recetas.php` las valida contra el catálogo y las carga en la base. Si la receta ya existe (mismo título), la actualiza.
  - Con `--sql` genera `database/recetas.sql`, que Docker carga al crear la base y que sirve para el hosting.
  - El validador revisa ingredientes, números, unidades y marcadores `{ing:...}`, y que las etiquetas `vegetariana` y `sin_tacc` sean ciertas.
  - Se suman la etiqueta `dulce`, 31 ingredientes (con dibujo y otros nombres) y **50 recetas originales del equipo**: 62 en total.
  - Los otros nombres de cada ingrediente se editan en el ABM de ingredientes.
  - Los pasos con temporizador se escriben `[⏱ 15 min]` en el ABM de recetas.
- **Alternativas descartadas:**
  - Planilla CSV: no representa bien la lista de ingredientes y los pasos de cada receta.
  - Copiar recetas de sitios web: tienen derechos de autor.
- **Consecuencias:**
  - Migración `005-incremento-2-a.sql` (ingredientes, otros nombres, etiqueta y sustituciones).
  - La prueba `RecetarioTest` falla si alguien cambia un .json y no regenera `recetas.sql`.
- **Participaron:** P3 (importador y recetas), P2 (dibujos)

---

## DEC-008 · 2026-10-31 · Recomendación con puntaje, sustituciones y porciones
- **Contexto:** en el incremento 1, "Podés cocinar" ordenaba solo por cuántos ingredientes tenía el usuario. El informe del proyecto (sección 10) define un puntaje con pesos, prioridad a lo que vence y sustituciones.
- **Decisión:**
  - `Dominio\Puntaje::calcular()` aplica la fórmula del informe:
    - disponibilidad 1, ½ (con sustituto) o 0;
    - cobertura ponderada con pesos 3, 2 y 1 (los opcionales no cuentan);
    - +5 por cada ingrediente que vence en 3 días o menos (hasta +15);
    - −6 por cada principal que falta;
    - −8 si la cocinó en la última semana.
  - Agrupa en "Podés hacerla ahora", "Te falta 1" y "Casi". No muestra las que no tienen ni la mitad de lo principal ni las que chocan con una restricción del usuario.
  - El peso se elige en el ABM de recetas ("Importancia").
  - Las sustituciones se cargan en la tabla `sustitucion`.
  - `Dominio\Porciones` escala cantidades y pasos (`{ing:papa}` → "papa (600 g)") de 1 a 12 porciones, con redondeo de cocina.
- **Alternativas descartadas:**
  - Calcular el puntaje en SQL: difícil de leer y de probar.
  - Mostrar una sola lista ordenada: no responde "¿qué puedo hacer ya?".
- **Consecuencias:**
  - Mi cocina muestra los tres grupos.
  - El listado de recetas suma "Ordenar: recomendadas".
  - Las tarjetas avisan qué usan de lo que vence y con qué reemplazar lo que falta.
  - Pruebas unitarias (`PuntajeTest`, `PorcionesTest`) y de integración (`RecomendacionTest`).
- **Participaron:** P3

---

## DEC-007 · 2026-10-28 · Respuestas a las consultas desde la administración
- **Contexto:** las consultas de contacto solo se podían marcar como respondidas; la respuesta había que mandarla por fuera del sistema.
- **Decisión:** columnas `contacto.respuesta`, `respondida_en`, `respondida_por` (→ usuario) y `respuesta_enviada`. Desde `admin/consultas.php` se escribe la respuesta: se guarda, se manda por correo con `Correo::enviar()` (en Docker llega a Mailpit) y la consulta queda como respondida. Si quien consultó tenía cuenta, la ve en Contacto → "Mis consultas".
- **Alternativas descartadas:** solo abrir el programa de correo con un enlace `mailto:` (no queda registro en el sistema); solo mostrarla en la página (quien escribió sin cuenta no se entera).
- **Consecuencias:** migración `database/migraciones/004-tanda-heladera-4.sql`. Si el correo no sale, la respuesta queda guardada igual y se avisa.
- **Participaron:** P3

---

## DEC-006 · 2026-10-28 · Ingredientes propios de cada usuario y color sin cuenta
- **Contexto:** al cargar la despensa, el usuario puede tener algo que no está en la lista de ingredientes. Además, quien no tiene cuenta también quiere elegir el color de la heladera.
- **Decisión:**
  - columna `ingrediente.usuario_id` (NULL = lista general; con un usuario = ingrediente propio, que solo ve él). El nombre deja de ser único en toda la tabla: es único dentro de la lista general y dentro de los propios de cada usuario (columna generada `ambito` + `UNIQUE (nombre, ambito)`). Si el nombre ya existe en la lista general (o es un sinónimo, como "piña"), se usa ese y no se crea otro. Los propios llevan siempre el dibujo del frasco, que no usa ningún ingrediente de la lista. El administrador los ve marcados y los puede pasar a la lista general; recién ahí se pueden usar en recetas;
  - sin cuenta, el color se guarda en la cookie `cooki_color` (un año) y pasa a la cuenta al registrarse.
- **Alternativas descartadas:** que el ingrediente nuevo vaya directo a la lista general (se llenaría de nombres repetidos o mal escritos); una tabla aparte para los propios (habría que duplicar todas las consultas de la despensa); guardar el color sin cuenta en el navegador con JavaScript (la página cargaría primero en verde y después cambiaría).
- **Consecuencias:** migración `database/migraciones/004-tanda-heladera-4.sql`. `IngredienteRepositorio::todos()` y `buscar()` (la API) muestran solo la lista general, salvo en la despensa del dueño. Al borrar un usuario se borran sus ingredientes propios.
- **Participaron:** P3

---

## DEC-005 · 2026-10-28 · Volumen de los sonidos por usuario y más ingredientes
- **Contexto:** los sonidos necesitan poder bajarse o subirse, y la lista de ingredientes tenía pocas frutas y verduras.
- **Decisión:** columna `usuario.volumen` (0 a 100, por defecto 50), guardada desde el menú de la cuenta como el color y la disposición (`app/preferencias.php`). Para quien no ingresó, el volumen se guarda en el navegador. Se suman 32 ingredientes (ids 45 a 76), cada uno con su dibujo, y "Pollo (pechuga)" pasa a llamarse "Pollo" ("pechuga" queda como sinónimo).
- **Alternativas descartadas:** guardar el volumen solo en el navegador (no sigue al usuario en otra computadora).
- **Consecuencias:** migración `database/migraciones/003-tanda-heladera-3.sql`. La prueba de dibujos exige que los 76 ingredientes tengan uno propio.
- **Participaron:** P3

---

## DEC-004 · 2026-10-17 · Disposición de la pantalla guardada en la cuenta
- **Contexto:** en la computadora, algunos usuarios prefieren ver todo sin desplazarse hacia abajo (más cosas a lo ancho).
- **Decisión:** columna `usuario.disposicion` (`normal` o `panoramica`, por defecto `normal`), igual que el color (DEC-003): valores en `UsuarioRepositorio::DISPOSICIONES`, se guarda desde el menú de la cuenta con `app/preferencias.php` y se aplica con `<html data-disposicion="...">`. En pantallas angostas siempre se ve la disposición normal.
- **Alternativas descartadas:** guardarlo en el navegador (se pierde al cambiar de computadora); una sola disposición ancha para todos (en notebooks chicas queda apretado).
- **Consecuencias:** migración `database/migraciones/002-tanda-heladera-2.sql`. Se suma también el ingrediente "Bife" (44) para tener un dibujo de carne distinto de la carne picada.
- **Participaron:** P3

---

## DEC-003 · 2026-10-17 · Color de la heladera guardado en la cuenta
- **Contexto:** en el estilo Heladera cada usuario puede elegir el color de la puerta (verde agua, crema, celeste, rosa o noche, que es oscuro). La elección tiene que seguirlo aunque entre desde otra computadora.
- **Decisión:** columna `usuario.color` (`VARCHAR(10)`, por defecto `verde`). Los valores válidos están en `UsuarioRepositorio::COLORES`; la página `app/color.php` (desde la tanda 2, `app/preferencias.php`) lo guarda y lo actualiza en la sesión. El color se aplica con `<html data-color="...">` y variables CSS.
- **Alternativas descartadas:** guardarlo solo en el navegador (`localStorage`): no necesita cambiar la base, pero se pierde al cambiar de computadora o de navegador.
- **Consecuencias:** quien ya tenía la base creada corre `database/migraciones/001-tanda-heladera.sql` (o, con Docker, `docker compose down -v`). Adelanta una parte de "Preferencias del usuario" del incremento 2.
- **Participaron:** P3

---

## DEC-002 · 2026-10-15 · Incremento 1: páginas PHP para el 2.º parcial de Programación 4
- **Contexto:** el 2.º parcial de Programación 4 pide, en dos semanas, páginas concretas: principal con registro e ingreso, contacto con mapa y `mail()`, sesiones con dos roles, página interna para el usuario general, página de administración con ABM y un buscador, con al menos tres tablas (contactos, usuarios y contenido).
- **Decisión:** el incremento 1 se arma con páginas PHP que procesan formularios y generan el HTML en el servidor (`public/*.php`, `public/app/`, `public/admin/`), con sesiones de PHP y JavaScript para validar, filtrar y armar formularios dinámicos. Se agregan el rol del usuario (`general` o `admin`), la tabla `contacto` y el autor de cada receta. La API JSON queda solo para el buscador de ingredientes. El modo cocina, la recomendación con puntaje y el hosting pasan al incremento 2.
- **Alternativas descartadas:** la aplicación de una sola página que consume la API (más trabajo y menos directo para cumplir cada punto del parcial en dos semanas).
- **Consecuencias:** cada requisito del parcial corresponde a una página concreta y fácil de mostrar ([requisitos-parcial.md](requisitos-parcial.md)). El plan anterior del Sprint 0 se reemplaza por este y el repositorio se rehace con el kit nuevo, ya que todavía no se había programado nada.
- **Participaron:** P1, P2, P3, P4

---

## DEC-001 · (completar en C-01) · Stack tecnológico
- **Contexto:** la materia de Programación Web exige HTML, CSS, JavaScript, PHP y MySQL/MariaDB, y el proyecto final debe poder presentarse también ahí.
- **Decisión:** frontend en HTML + CSS + JavaScript sin frameworks; API REST en PHP 8 sin framework; base MariaDB (compatible con MySQL); entorno local con Docker; hosting PHP + MySQL gratuito.
- **Alternativas descartadas:** TypeScript + React + Node + PostgreSQL (no cumple la materia); Laravel (pendiente de confirmar con la cátedra si se permite).
- **Consecuencias:** un solo proyecto sirve para las dos materias; la lógica de recomendación se escribe en PHP; la app móvil futura reutiliza la misma API.
- **Participaron:** P1, P2, P3, P4
