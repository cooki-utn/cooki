# P4-D: Lista de requisitos y validación W3C y accesibilidad

## 1. Objetivo

Documentar los requisitos funcionales y técnicos del proyecto Cooki, y registrar las verificaciones de accesibilidad y validación del HTML realizadas sobre sus páginas.

## 2. Lista de requisitos

| ID | Requisito | Página o módulo | Estado | Evidencia |
|---|---|---|---|---|
| RF-01 | Registro de usuarios | `public/registro.php` | Verificado correctamente | Prueba funcional |
| RF-02 | Inicio y cierre de sesión | Módulo de autenticación | Verificado correctamente | Prueba funcional |
| RF-03 | Consulta y gestión de recetas | Módulo de recetas | Verificado correctamente | Prueba funcional |
| RF-04 | Gestión de la despensa | `public/app/despensa.php` | Verificado correctamente | Prueba funcional |
| RF-05 | Envío de consultas de contacto | Página de contacto | Verificado correctamente | Prueba funcional |
| RF-06 | Administración de consultas recibidas | `public/admin/consultas.php` | Verificado correctamente | Prueba funcional |
| RT-01 | Uso de consultas preparadas para acceder a la base de datos | Repositorios y acceso a datos | Pendiente de verificar | Revisión de código |
| RT-02 | Validación de datos del lado del servidor | Formularios y controladores | Pendiente de verificar | Revisión de código |
| RT-03 | Protección de formularios mediante CSRF cuando corresponda | Formularios que modifican datos | Pendiente de verificar | Revisión de código |
| RT-04 | Escapado de datos al generar HTML | Vistas PHP | Pendiente de verificar | Revisión de código |

Los estados deberán actualizarse después de comprobar cada requisito. No se considera cumplido un requisito solamente porque exista el archivo correspondiente.

## 3. Verificación de accesibilidad

Revisar las páginas y formularios del proyecto considerando:

- Declaración del idioma del documento mediante `lang`.
- Título de página descriptivo.
- Uso de elementos HTML semánticos, como `header`, `nav` y `main`.
- Jerarquía lógica de encabezados.
- Imágenes con texto alternativo apropiado.
- Campos de formulario con etiquetas asociadas.
- Mensajes de error comprensibles.
- Navegación mediante teclado y foco visible.
- Contraste suficiente entre texto y fondo.
- Tablas con encabezados correctamente identificados.

Registrar las observaciones y corregir los problemas encontrados dentro del alcance de la tarea.

## 4. Validación W3C

Validar el HTML generado por las páginas relevantes mediante el validador oficial:

https://validator.w3.org/

Cuando corresponda, utilizar la opción de validar mediante entrada directa o archivo HTML. Si se valida una página PHP, utilizar el HTML que genera al ejecutarse.

Registrar para cada página la fecha de validación, los errores encontrados y las correcciones realizadas. No declarar una página validada hasta haber realizado la comprobación.

### Resultados del 20/11/2026 (cierre del incremento 3)

Se validó el HTML que genera cada página (con la base de ejemplo, el plan armado, la lista con ítems y dos recetas
de IA guardadas) con el validador Nu de W3C en Docker (`ghcr.io/validator/validator`, sin conexión a internet).
En las mismas páginas se corrió axe-core 4.10 (WCAG 2.1 A y AA y buenas prácticas) a 1280 px y a 390 px de ancho.

| Páginas (27) | W3C | axe-core |
|---|---|---|
| Sin cuenta: inicio, ingresar, crear cuenta, contacto, quiénes somos, ¿olvidaste tu contraseña? | 0 errores | 0 problemas |
| Usuario: Mi cocina, Mi despensa, Recetas, receta, modo cocina, plan, lista, dos recetas de IA (nueva y adaptada), Mis recetas de IA, Mis preferencias, Mi cuenta, bienvenida, contacto | 0 errores | 0 problemas |
| Administración: panel, IA, recetas, editar receta, ingredientes, usuarios, consultas | 0 errores | 0 problemas |

Errores encontrados en la primera pasada y corregidos (los dos venían de antes del incremento 3):

- **El volumen del menú de la cuenta** (en todas las páginas): un `<label>` envolvía la barra y el número, y un label
  puede tener un solo control. Ahora el label es solo la palabra "Volumen", unida a la barra con `for`, y el número
  es un `<output for>` al lado (`src/Vistas/encabezado.php`).
- **Las porciones de la receta:** `aria-label` en un `<p>` sin rol. Ahora tiene `role="group"` (`public/app/receta.php`).

## 5. Pruebas automáticas

Ejecutar desde la raíz del proyecto:

```powershell
composer lint
composer test
```

Registrar los resultados. Si existen pruebas omitidas, documentarlas sin considerarlas pruebas aprobadas.

## 6. Evidencias y cierre

Para cerrar la tarea:

- Actualizar el estado de los requisitos comprobados.
- Registrar los resultados de accesibilidad y validación W3C.
- Corregir los problemas detectados que estén dentro del alcance.
- Ejecutar nuevamente las pruebas automáticas.
- Adjuntar evidencias relevantes en el Pull Request.
- Solicitar revisión de otro integrante del equipo.
