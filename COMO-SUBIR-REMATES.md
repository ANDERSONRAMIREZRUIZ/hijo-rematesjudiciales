# Cómo subir remates nuevos

Dos etapas: mientras el plugin está en construcción (WordPress actual) y la operación definitiva.

---

## 1. Hoy, en el WordPress actual

Se sigue usando **Entradas → Añadir nueva**, pero respetando un patrón fijo. El patrón es lo que permite que la migración futura lea precio y fecha sola.

### Paso a paso

1. **Entradas → Añadir nueva.**
2. **Título** con este patrón exacto:

   ```
   {Tipo} en {Municipio}, {Departamento}. Base Licitación ${Precio} el {d} de {mes} de {año}
   ```

   Ejemplo: `Casa en Soacha, Cundinamarca. Base Licitación $93.912.000 el 12 de mayo de 2027`

   Reglas: el tipo en singular y con mayúscula (Casa, Apartamento, Lote, Finca, Local), el precio con puntos de miles y sin decimales, el mes en minúscula y completo (mayo, no may).

3. **Categoría**: la de tipo (Casas, Apartamentos, Lotes, Fincas, Comerciales) **y** la subcategoría de departamento. No crear categorías nuevas por ciudad ni por barrio.
4. **Etiquetas**: la de rango de precio que corresponda (`Remates de $0 a $100 Millones`, etc. — deben existir y estar bien escritas), la ciudad si ya existe, la entidad (banco o juzgado) y `DESTACADO` solo si va a la home.
5. **Extracto**: dos frases de qué es y dónde está, y luego estos tres datos en el mismo formato, uno por línea:
   ```
   Avalúo: $134.160.000
   Fecha del remate: 12 de mayo de 2027
   Hora: 9:00 a. m.
   ```
   El extracto es la parte que se ve gratis y la que el sistema lee.
6. **Cuerpo**: el aviso completo transcrito. Queda detrás del muro de miembros.
7. **Imagen destacada**: si hay foto del inmueble, subirla. Si no, dejarla vacía; el sitio pondrá el marcador de posición por tipo.
8. **Publicar**.

Tiempo esperado: 3–4 minutos por remate.

### Prohibido (rompe la migración)

- No mover precio ni fecha al cuerpo del texto.
- No escribir "70%" o "base" en lugar del precio en el título.
- No crear una categoría nueva para una ciudad o un barrio.
- No usar fechas sin año ni abreviaturas de mes.
- No subir una foto que no corresponda al inmueble.

---

## 2. Definitivo: formulario de inmuebles (cuando el plugin esté activo)

**Inmuebles → Añadir nuevo.** Se deja de escribir el título: lo arma el sistema.

| Campo | Obligatorio | Formato | Nota |
|---|---|---|---|
| Tipo | Sí | lista | Casa, Apartamento, Lote, Finca, Local, Oficina, Bodega, Parqueadero |
| Departamento | Sí | lista | las 32 + Bogotá D.C. |
| Ciudad / Municipio | Sí | texto con autocompletar | se crea sola si no existe |
| Barrio | No | texto | |
| Dirección | No | texto | |
| Precio base | Sí | número | sin puntos ni símbolos |
| Avalúo | Sí | número | para calcular el descuento |
| Área (m²) | No | número | |
| Habitaciones / Baños / Parqueaderos | No | número | |
| Fecha del remate | Sí | fecha | obligatoria: sin ella no publica |
| Hora | No | hora | |
| Entidad | No | lista | banco, DIAN, juzgado |
| Juzgado y radicado | No | texto | parte del bloque de pago |
| Destacado | No | sí/no | home y gangas |
| Estado | Sí | lista | Activo por defecto; Vencido lo pone el sistema |
| Descripción | Sí | texto | lo que hoy va en el extracto |
| Información del proceso | Sí | texto | el aviso completo, detrás del muro |
| Fotos | No | imágenes | si no hay, marcador de posición |
| Edicto (PDF) | No | archivo | |

El título se genera así y no se edita a mano:

```
Casa en Soacha, Cundinamarca — $93.912.000 | 12 may 2027
```

Tiempo esperado: 90 segundos por remate.

**Flujo de revisión:** el redactor guarda como **Borrador**; un revisor marca "Revisado" y publica. El sistema rechaza duplicados por radicado + fecha, y avisa si el precio está fuera del rango del avalúo.

---

## 3. Carga por lote (el flujo semanal real)

Como los avisos llegan por periódico, lo eficiente es cargar en lote una vez por semana:

1. Abrir `plantilla-nuevos-remates.csv` en Excel o Google Sheets.
2. Una fila por remate. Guardar como CSV UTF-8 separado por punto y coma.
3. En WordPress: **Inmuebles → Importar**. Subir el archivo.
4. La pantalla muestra una vista previa: cuántas filas son válidas, cuántas tienen errores y cuántas están duplicadas.
5. Corregir lo marcado y confirmar. Los errores nunca se importan a medias.
6. Revisar los borradores y publicar en bloque.

Columnas aceptadas (mismo orden que la plantilla):

`tipo;departamento;ciudad;barrio;direccion;precio_base;avaluo;area_m2;habitaciones;banos;parqueaderos;fecha_remate;hora_remate;entidad;juzgado;radicado;destacado;descripcion;link_edicto`

- Fechas en `AAAA-MM-DD` (o `DD/MM/AAAA`, el importador entiende ambas).
- Precios solo dígitos.
- `destacado`: `si` o `no`.
- Texto con punto y coma va entre comillas.

---

## 4. Qué pasa con los vencidos

No se borran ni se editan a mano. Un proceso diario cambia a **Vencido** todo remate cuya fecha ya pasó y lo saca de listados y home. Queda accesible por URL y en el archivo histórico, que también posiciona en Google.

Si un remate se aplaza o se suspende, se cambia la fecha en el formulario y vuelve a Activo automáticamente.
