# Neve Remates — tema hijo

Tema hijo de **Neve 4.2.20** para el portal de remates judiciales.

## Qué va aquí y qué no

| Capa | Dónde vive | Por qué |
|---|---|---|
| Tarjetas, rejilla, ficha, tipografía, color | **Tema hijo** (`style.css`, `template-parts/content-single.php`) | Es presentación: se puede cambiar sin tocar datos. |
| Campos (precio, avalúo, fecha, área), filtros, migración, importación CSV, archivado por fecha | **Plugin** `remates-inmuebles` | Si mañana cambias de tema, los datos y las URLs siguen intactos. |

Regla práctica: si al desactivar el tema el sitio pierde **contenido**, estaba en el lugar equivocado.

## Instalación

1. Subir la carpeta `neve-remates` a `wp-content/themes/`.
2. Apariencia → Temas → Activar **Neve Remates**.
3. Verificar que Neve siga instalado: el hijo no funciona sin el padre.
4. Ajustar la URL de la membresía con el filtro `rj_url_membresia`:

```php
add_filter( 'rj_url_membresia', fn() => home_url( '/planes/' ) );
```

## Qué cambia en el sitio

- **Ficha de inmueble** (`single` de las categorías 17, 18, 19 y 21, o cualquier entrada con el campo `ri_precio`):
  reemplaza la plantilla de Neve por una ficha con precio, avalúo, fecha, área, habitaciones
  y una columna lateral con el precio base y el acceso a la membresía.
- **El edicto no se reescribe**: se sigue imprimiendo con `the_content()`, así que las reglas de
  WooCommerce Memberships siguen aplicando sin duplicar el paywall.
- **Resto del sitio** (páginas, notas, categorías): usa la plantilla original de Neve.

## Pendiente antes de producción

- Confirmar el slug real de la página de planes (`/membresias/` es solo el valor por defecto).
- Revisar en el staging si Neve muestra la barra lateral en la ficha; si aparece, desactivarla
  desde Personalizar → Diseño de la entrada individual (es configuración del tema, no código).
- El listado (`/casas/`) todavía lo genera el snippet 11. Cuando el plugin exponga su renderizador,
  se reemplaza el shortcode y se retira el snippet, no antes.

## Convenciones

- Clases con prefijo `rj-` para no chocar con Neve ni con WooCommerce.
- Tokens en `:root` (`--rj-*`), sin frameworks ni build.
- Sin `!important`; si hace falta, es señal de que el selector correcto es otro.
