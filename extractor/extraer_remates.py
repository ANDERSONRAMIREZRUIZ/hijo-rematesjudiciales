#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Extrae los avisos de remate de las páginas de El Espectador y arma un CSV
con una fila por remate, listo para revisar e importar.

Uso:
    py -3 extraer_remates.py                 # procesa extractor/entrada/*.pdf
    py -3 extraer_remates.py archivo1.pdf archivo2.pdf
    py -3 extraer_remates.py carpeta_con_pdfs

Salida:
    salida/remates_AAAAMMDD_HHMM.csv

El CSV no publica nada: es un borrador. Las filas con `revisar=si` tienen
algún dato que hay que confirmar a mano antes de cargarlas.
"""

from __future__ import annotations

import argparse
import csv
import json
import re
import sys
import unicodedata
from datetime import date, datetime
from pathlib import Path

AQUI = Path(__file__).resolve().parent
VENDOR = AQUI / "vendor"
if VENDOR.is_dir():
    sys.path.insert(0, str(VENDOR))

try:
    from pypdf import PdfReader
except ImportError:  # pragma: no cover
    print("Falta pypdf. Ejecuta PROCESAR.cmd o instala con: py -3 -m pip install pypdf")
    raise SystemExit(1)


# ---------------------------------------------------------------------------
# Utilidades de texto
# ---------------------------------------------------------------------------

MESES = {
    "enero": 1,
    "febrero": 2,
    "marzo": 3,
    "abril": 4,
    "mayo": 5,
    "junio": 6,
    "julio": 7,
    "agosto": 8,
    "septiembre": 9,
    "setiembre": 9,
    "octubre": 10,
    "noviembre": 11,
    "diciembre": 12,
}

MESES_RE = "|".join(MESES.keys())

DEPARTAMENTOS = [
    "Amazonas", "Antioquia", "Arauca", "Atlántico", "Bolívar", "Boyacá",
    "Caldas", "Caquetá", "Casanare", "Cauca", "Cesar", "Chocó", "Córdoba",
    "Cundinamarca", "Guainía", "Guaviare", "Huila", "La Guajira", "Magdalena",
    "Meta", "Nariño", "Norte de Santander", "Putumayo", "Quindío", "Risaralda",
    "San Andrés y Providencia", "Santander", "Sucre", "Tolima",
    "Valle del Cauca", "Vaupés", "Vichada", "Bogotá D.C.",
]


def sin_tildes(texto: str) -> str:
    """Devuelve el texto en minúsculas y sin tildes, para comparar."""
    descompuesto = unicodedata.normalize("NFD", texto)
    limpio = "".join(c for c in descompuesto if unicodedata.category(c) != "Mn")
    return limpio.lower()


def pesos(valor: int | None) -> str:
    return "" if not valor else "$" + f"{valor:,}".replace(",", ".")


def limpiar_espacios(texto: str) -> str:
    return re.sub(r"\s+", " ", texto).strip()


# ---------------------------------------------------------------------------
# Lectura y limpieza de los PDFs
# ---------------------------------------------------------------------------

FURNITURE = [
    re.compile(r"^\d{1,4}$"),
    re.compile(r"^el espectador$", re.I),
    re.compile(
        r"^[A-ZÁÉÍÓÚÑ]+\s+\d{1,2}\s+y\s+domingo\s+\d{1,2}\s+de\s+[A-ZÁÉÍÓÚÑ]+\s+de\s+\d{4}$",
        re.I,
    ),
    re.compile(r"^encuentre publicados estos edictos", re.I),
    re.compile(r"^avisos judiciales$", re.I),
    re.compile(r"^art[ií]culo\s+450\s+c[oó]digo general del proceso", re.I),
    re.compile(r"^domingo\s+\d{1,2}\s+de\s+[a-záéíóúñ]+\s+de\s+\d{4}$", re.I),
]


def limpiar_pagina(texto: str) -> str:
    """Quita encabezados, pies y números de página, y une palabras partidas."""
    lineas = []
    for linea in texto.splitlines():
        limpia = linea.strip()
        if not limpia:
            continue
        if any(patron.match(limpia) for patron in FURNITURE):
            continue
        lineas.append(limpia)

    unido = "\n".join(lineas)
    # "inmo-\nbiliaria" -> "inmobiliaria"; solo si sigue una minúscula.
    unido = re.sub(r"-\s*\n\s*(?=[a-záéíóúñü])", "", unido)
    unido = unido.replace("\u00ad", "")
    return limpiar_espacios(unido)


def leer_pdfs(rutas: list[Path]) -> tuple[str, list[dict]]:
    """Devuelve el texto de todos los PDFs y un mapa de offsets a archivo/página."""
    partes: list[str] = []
    mapa: list[dict] = []
    offset = 0

    for ruta in rutas:
        lector = PdfReader(str(ruta))
        for numero, pagina in enumerate(lector.pages, start=1):
            texto = limpiar_pagina(pagina.extract_text() or "")
            if not texto:
                continue
            if partes:
                partes.append(" ")
                offset += 1
            mapa.append({"offset": offset, "archivo": ruta.name, "pagina": numero})
            partes.append(texto)
            offset += len(texto)

    return "".join(partes), mapa


def ubicar(mapa: list[dict], posicion: int) -> dict:
    elegido = mapa[0] if mapa else {"archivo": "", "pagina": ""}
    for entrada in mapa:
        if entrada["offset"] <= posicion:
            elegido = entrada
        else:
            break
    return elegido


# ---------------------------------------------------------------------------
# División por avisos
# ---------------------------------------------------------------------------

# Un aviso termina con un código corto de El Espectador (JA28., H56, C42...)
# y el siguiente empieza con una de estas palabras. Es la señal más estable:
# partir por "AVISO DE REMATE" falla porque la frase también aparece dentro
# del texto ("se fija el presente aviso de remate...").
INICIO = (
    r"(?:AVISO|BIEN(?:ES)?|FORMATO|LISTADO|RAMA\s+JUDICIAL|"
    r"REP[UÚ]BLICA\s+DE\s+COLOMBIA|REMATE|JUZGADO|EL\s+JUZGADO|"
    r"LA\s+SECRETARIA|ALCALD[IÍ]A|ART[IÍ]CULO|ARTICULO)"
)

CODIGO_RE = re.compile(
    r"(?<![\w.])([A-Z]{1,3}\d{1,3})\.?(?=\s+" + INICIO + r"\b|\s*$)"
)


def dividir_avisos(texto: str, mapa: list[dict]) -> list[dict]:
    cortes = list(CODIGO_RE.finditer(texto))
    avisos: list[dict] = []
    inicio = 0

    for corte in cortes:
        bloque = texto[inicio:corte.start()].strip()
        if bloque:
            avisos.append(
                {
                    "texto": bloque,
                    "codigo": corte.group(1),
                    "posicion": inicio,
                }
            )
        inicio = corte.end()

    sobrante = texto[inicio:].strip()
    if sobrante:
        avisos.append({"texto": sobrante, "codigo": "", "posicion": inicio})

    # Un bloque diminuto suele ser una repetición del encabezado: se pega al
    # siguiente para no perder el aviso real.
    unidos: list[dict] = []
    pendiente = ""
    for aviso in avisos:
        aviso["texto"] = pendiente + aviso["texto"]
        pendiente = ""
        if len(aviso["texto"]) < 220:
            pendiente = aviso["texto"] + " "
            continue
        unidos.append(aviso)
    if pendiente.strip():
        if unidos:
            unidos[-1]["texto"] += " " + pendiente.strip()
        else:
            unidos.append({"texto": pendiente.strip(), "codigo": "", "posicion": 0})

    # Quitar el encabezado de periódico que quedó antes del primer aviso.
    if unidos:
        unidos[0]["texto"] = re.sub(
            r"^.*?avisos judiciales\s*", "", unidos[0]["texto"], flags=re.I
        )
        unidos[0]["texto"] = re.sub(
            r"^(aviso de remate\.\s*){2,}", "AVISO DE REMATE. ", unidos[0]["texto"], flags=re.I
        )

    for aviso in unidos:
        ubicacion = ubicar(mapa, aviso["posicion"])
        aviso["archivo"] = ubicacion["archivo"]
        aviso["pagina"] = ubicacion["pagina"]

    return unidos


# ---------------------------------------------------------------------------
# Montos
# ---------------------------------------------------------------------------

def parsear_monto(bruto: str) -> int | None:
    """Convierte $476,814,000.00, $110.322.060,oo o $ 85.204.226,1 a entero."""
    limpio = bruto.strip().replace(" ", "").replace("\u00a0", "")
    limpio = limpio.replace("�", ".").replace("°", "")
    limpio = re.sub(r"[^\d.,]", "", limpio)
    limpio = limpio.strip(".,")
    if not limpio:
        return None

    if "," in limpio and "." in limpio:
        if limpio.rfind(",") > limpio.rfind("."):
            limpio = limpio.replace(".", "").replace(",", ".")
        else:
            limpio = limpio.replace(",", "")
    elif "," in limpio:
        if limpio.count(",") == 1 and re.search(r",\d{1,2}$", limpio):
            limpio = limpio.replace(",", ".")
        else:
            limpio = limpio.replace(",", "")
    elif "." in limpio:
        if not re.search(r"\.\d{1,2}$", limpio) or limpio.count(".") > 1:
            limpio = limpio.replace(".", "")

    try:
        return int(round(float(limpio)))
    except ValueError:
        return None


def montos(texto: str) -> list[dict]:
    salida = []
    for match in re.finditer(r"\$\s*([\d][\d.,]*)", texto):
        valor = parsear_monto(match.group(1))
        if valor:
            salida.append({"pos": match.start(), "valor": valor, "texto": match.group(0)})
    return salida


# ---------------------------------------------------------------------------
# Campos
# ---------------------------------------------------------------------------

def extraer_avaluo(texto: str) -> tuple[int | None, str]:
    candidatos = []
    for match in re.finditer(r"AVALU", texto, re.I):
        antes = sin_tildes(texto[max(0, match.start() - 80):match.start()])
        despues = texto[match.end():match.end() + 320]
        for monto in re.finditer(r"\$\s*([\d][\d.,]*)", despues):
            valor = parsear_monto(monto.group(1))
            if not valor or valor < 1_000_000:
                continue
            contexto = sin_tildes(despues[:monto.start()])
            puntos = 0
            if re.search(r"\bvalor\b|\baprobado\b|\bcomercial\b", antes):
                puntos += 2
            if re.search(r"70\s*%|setenta por ciento|base|equivalente|40\s*%|cuarenta por ciento", contexto):
                puntos -= 4
            if re.search(r"suma|millones|m/cte|mcte|pesos", contexto):
                puntos += 1
            candidatos.append((puntos, valor))

    if candidatos:
        candidatos.sort(key=lambda par: (-par[0], par[1]))
        mejor = candidatos[0]
        if mejor[0] > 0:
            return mejor[1], "etiqueta"
        return mejor[1], "dudoso"

    grandes = [m["valor"] for m in montos(texto) if m["valor"] >= 1_000_000]
    distintos = sorted(set(grandes))
    if len(distintos) == 1:
        return distintos[0], "único monto"
    return None, ""


def extraer_base(texto: str, avaluo: int | None) -> tuple[int | None, str]:
    candidatos = []
    for monto in montos(texto):
        antes = sin_tildes(texto[max(0, monto["pos"] - 180):monto["pos"]])
        puntos = 0
        if re.search(r"\bbase\b", antes):
            puntos += 4
        if "postura admisible" in antes:
            puntos += 3
        if "licitacion" in antes or "licitación" in antes:
            puntos += 2
        if re.search(r"70\s*%|setenta por ciento", antes):
            puntos += 2
        if re.search(r"40\s*%|cuarenta por ciento|consignar|deposito|depósito", antes):
            puntos -= 6
        if re.search(r"avaluo|avalúo", antes) and puntos == 0:
            puntos -= 2
        if re.search(r"multa|impuesto|gastos|honorarios", antes):
            puntos -= 3
        candidatos.append((puntos, monto["valor"], monto["pos"]))

    candidatos.sort(key=lambda t: (-t[0], t[1]))
    if candidatos and candidatos[0][0] > 0:
        return candidatos[0][1], "etiqueta"

    if avaluo:
        # ¿El edicto habla de un porcentaje distinto al 70%?
        porcentaje = 70
        for match in re.finditer(r"(\d{1,2})\s*%", texto):
            numero = int(match.group(1))
            if numero in (30, 40, 50, 60, 70, 80, 90):
                contexto = sin_tildes(texto[max(0, match.start() - 90):match.start() + 90])
                if "postura" in contexto or "base" in contexto or "licitacion" in contexto:
                    porcentaje = numero
                    break
        return int(round(avaluo * porcentaje / 100)), f"calculada al {porcentaje}%"

    return None, ""


def extraer_fecha(texto: str) -> tuple[str, str, str]:
    """Devuelve (AAAA-MM-DD, hora HH:MM, nota)."""
    normalizado = re.sub(
        r"\b(" + MESES_RE.upper() + r")DE\b", r"\1 DE", texto, flags=re.I
    )
    candidatos = []

    for match in re.finditer(r"\b(" + MESES_RE + r")\b", normalizado, re.I):
        mes = MESES[match.group(1).lower()]
        antes = normalizado[max(0, match.start() - 90):match.start()]
        numeros = re.findall(r"(?<![\d])(\d{1,2})(?![\d])", antes)
        if not numeros:
            continue
        dia = int(numeros[-1])
        despues = normalizado[match.end():match.end() + 100]
        anio = None
        match_anio = re.search(r"\b(20\d{2})\b", despues)
        if match_anio:
            anio = int(match_anio.group(1))
        else:
            palabras = sin_tildes(despues)
            for clave, valor in (
                ("dos mil veintiseis", 2026),
                ("dos mil veintisiete", 2027),
                ("dos mil veintiocho", 2028),
                ("dos mil veintinueve", 2029),
                ("dos mil treinta", 2030),
            ):
                if clave in palabras:
                    anio = valor
                    break
        if not anio:
            continue
        try:
            fecha = date(anio, mes, dia)
        except ValueError:
            continue
        contexto = sin_tildes(
            normalizado[max(0, match.start() - 320):match.start() + 320]
        )
        puntos = 0
        if re.search(r"remate|licitacion|audiencia|diligencia|subasta|postura", contexto):
            puntos += 3
        candidatos.append({"fecha": fecha, "pos": match.start(), "puntos": puntos})

    if not candidatos:
        return "", "", "sin fecha"

    hoy = date.today()
    futuras = [c for c in candidatos if c["fecha"] >= hoy]
    grupo = futuras or candidatos
    elegida = max(grupo, key=lambda c: (c["puntos"], c["fecha"]))

    hora = ""
    mejor_distancia = 10000
    for match in re.finditer(
        r"\b(\d{1,2}):(\d{2})\s*(a\.?\s*m\.?|p\.?\s*m\.?|am|pm)?", normalizado, re.I
    ):
        distancia = abs(match.start() - elegida["pos"])
        if distancia < mejor_distancia and distancia < 260:
            h = int(match.group(1))
            minuto = int(match.group(2))
            sufijo = (match.group(3) or "").replace(".", "").replace(" ", "").lower()
            if sufijo.startswith("p") and h < 12:
                h += 12
            if sufijo.startswith("a") and h == 12:
                h = 0
            if 0 <= h <= 23 and 0 <= minuto <= 59:
                hora = f"{h:02d}:{minuto:02d}"
                mejor_distancia = distancia

    nota = ""
    if elegida["fecha"] < hoy:
        nota = "fecha pasada"
    return elegida["fecha"].isoformat(), hora, nota


def extraer_tipo(texto: str) -> str:
    plano = sin_tildes(texto)

    if re.search(r"motocicleta|moto\b", plano):
        return "Moto"
    if re.search(
        r"vehiculo automotor|tractocamion|camioneta|automovil|camion\b|"
        r"placas?\s+[a-z]{3}[\s-]?\d{3}|clase:\s*automovil",
        plano,
    ):
        return "Carro"
    if re.search(r"muebles y enseres|bienes muebles|muebles:", plano) and "inmueble" not in plano:
        return "Mueble"
    if re.search(r"apartamento|apto\.?\b", plano):
        return "Apartamento"
    if re.search(
        r"local comercial|local\s+\d+|oficina\s+\d+|oficina ubicada|bodega|"
        r"consultorio|centro comercial",
        plano,
    ):
        return "Local comercial"
    if re.search(r"\bfinca\b|predio rural|parcela|hacienda|\bvereda\b", plano) or re.search(
        r"\d+[.,]?\d*\s*(?:hect|ha)\b", plano
    ):
        return "Finca"
    if re.search(r"\bcasa\b|vivienda|bifamiliar", plano):
        return "Casa"
    if re.search(r"\blote\b|terreno", plano):
        return "Lote"
    return ""


def extraer_matricula(texto: str) -> str:
    for match in re.finditer(
        r"(?:matr[ií]cula|folio|fmi)[^.$]{0,70}?"
        r"([0-9]{2,3}[A-Z]?\s*[-–]\s*[0-9]{3,8}(?:\s*[-–]\s*[0-9]{1,8})?)",
        texto,
        re.I,
    ):
        valor = re.sub(r"\s+", "", match.group(1)).replace("–", "-")
        if len(re.sub(r"\D", "", valor)) >= 5:
            return valor
    return ""


def extraer_direccion(texto: str) -> str:
    patron = re.compile(
        r"((?:Carrera|Cra\.?|Calle|Cl\.?|Diagonal|Diag\.?|Transversal|Transv\.?|"
        r"Avenida|Av\.?|Autopista|Manzana|Mz\.?|LT|Lote|Predio|Vereda|"
        r"Kil[oó]metro|Km\.?)\s+[^.;]{2,90})",
        re.I,
    )
    candidatos = []
    for match in patron.finditer(texto):
        valor = limpiar_espacios(match.group(1))
        if len(valor) < 6:
            continue
        contexto = sin_tildes(texto[max(0, match.start() - 120):match.start()])
        puntos = 0
        if re.search(r"ubicado|ubicada|direccion|nomenclatura|inmueble|se encuentra", contexto):
            puntos += 2
        if re.search(r"secuestre|telefono|correo|notaria|notaría|oficina de registro", contexto):
            puntos -= 2
        candidatos.append((puntos, valor))

    candidatos.sort(key=lambda par: -par[0])
    if candidatos and candidatos[0][0] >= 0:
        return candidatos[0][1]
    return ""


def extraer_juzgado(texto: str) -> str:
    match = re.search(
        r"((?:EL\s+|LA\s+)?(?:JUZGADO|JUZGADOS|ALCALD[IÍ]A)[^.;]{3,160})",
        texto,
        re.I,
    )
    if not match:
        return ""
    valor = limpiar_espacios(match.group(1))
    for corte in (
        " HACE SABER", " INFORMA", " Código", " CODIGO", " Radicado", " RADICADO",
        " NÚMERO", " NUMERO", " No.", " Correo", " CORREO", " Teléfono", " TELEFONO",
        " Dirección", " DIRECCION", " Carrera", " Calle", " Cra", " Diagonal",
        " Transversal", " Avenida", " dentro del", " en la ciudad", " ubicado",
        " Que dentro", " que dentro",
    ):
        posicion = valor.find(corte)
        if posicion > 8:
            valor = valor[:posicion]
    return valor.strip(" ,.")


def extraer_radicado(texto: str) -> str:
    for match in re.finditer(
        r"(?:radicad[oa]|expediente|proceso)\s*(?:No\.?|N[°º]|número|numero)?\s*[:#]?\s*"
        r"([0-9][0-9\s\-–]{9,40})",
        texto,
        re.I,
    ):
        digitos = re.sub(r"\D", "", match.group(1))
        if len(digitos) >= 8:
            return digitos
    for match in re.finditer(
        r"\b(\d{5}[\s-]\d{2,3}[\s-]\d{2,3}[\s-]\d{2,4}[\s-]\d{2,6}[\s-]\d{2,4})\b",
        texto,
    ):
        digitos = re.sub(r"\D", "", match.group(1))
        if len(digitos) >= 15:
            return digitos
    return ""


def extraer_barrio(texto: str) -> str:
    match = re.search(r"\bbarrio\s+([A-ZÁÉÍÓÚÑ][\wáéíóúñü ]{2,40})", texto, re.I)
    if not match:
        return ""
    valor = limpiar_espacios(match.group(1))
    return re.split(r"\s+(?:de|del|en|con|y)\s+", valor, maxsplit=1)[0]


def extraer_entidad(texto: str) -> str:
    match = re.search(
        r"\b(BANCO\s+[A-ZÁÉÍÓÚÑ][A-ZÁÉÍÓÚÑ ]{2,40}|DIAN|"
        r"COOPERATIVA\s+[A-ZÁÉÍÓÚÑ][A-ZÁÉÍÓÚÑ ]{2,40}|FONDO\s+[A-ZÁÉÍÓÚÑ][A-ZÁÉÍÓÚÑ ]{2,40})",
        texto,
    )
    if match:
        return limpiar_espacios(match.group(1)).title()
    if re.search(r"ALCALD[IÍ]A", texto, re.I):
        return "Alcaldía"
    return "Rama Judicial"


def cargar_municipios() -> dict[str, str]:
    ruta = AQUI / "municipios.json"
    if not ruta.exists():
        return {}
    with ruta.open(encoding="utf-8") as archivo:
        datos = json.load(archivo)
    # El archivo guarda {clave: {ciudad, departamento}}.
    return {clave: valor["departamento"] for clave, valor in datos.items()}


def extraer_ubicacion(texto: str) -> tuple[str, str, str]:
    plano = sin_tildes(texto)
    municipios = cargar_municipios()

    # Departamentos mencionados explícitamente.
    deptos_texto = []
    for depto in DEPARTAMENTOS:
        clave = sin_tildes(depto)
        for match in re.finditer(r"\b" + re.escape(clave) + r"\b", plano):
            deptos_texto.append((match.start(), depto))

    # Ciudades del diccionario, de la más larga a la más corta.
    candidatos = []
    for clave in sorted(municipios, key=len, reverse=True):
        for match in re.finditer(r"\b" + re.escape(clave) + r"\b", plano):
            antes = plano[max(0, match.start() - 45):match.start()]
            despues = plano[match.end():match.end() + 45]
            puntos = 1
            if re.search(
                r"municipio de|ciudad de|ubicad[oa] en|jurisdiccion del municipio de|"
                r"en el municipio de|corregimiento de|vereda .* de",
                antes,
            ):
                puntos += 5
            if re.search(r"juzgado|despacho|circuito|promiscuo", antes):
                puntos += 2
            if re.search(r"oficina de registro|orip|notaria", antes):
                puntos -= 2
            if re.search(
                r",\s*(cundinamarca|antioquia|valle|tolima|boyaca|magdalena|cordoba|"
                r"casanare|huila|risaralda|cauca|narino|santander|cesar|caldas|meta)|"
                r"\s*[-–]\s*(cundinamarca|tolima|boyaca|magdalena|cordoba|casanare|huila)",
                despues,
            ):
                puntos += 3
            candidatos.append((puntos, match.start(), clave))

    ciudad = depto = ""
    if candidatos:
        candidatos.sort(key=lambda t: (-t[0], t[1]))
        puntos, posicion, clave = candidatos[0]
        # Recuperar el nombre con tildes desde el texto original.
        match = re.search(r"\b" + re.escape(clave) + r"\b", plano)
        if match:
            ciudad = limpiar_espacios(texto[match.start():match.end()])
        if sin_tildes(ciudad) == "bogota":
            ciudad = "Bogotá"
        depto = municipios[clave]
        # Si el departamento aparece junto a la ciudad, ese manda.
        for pos_depto, nombre_depto in deptos_texto:
            if 0 <= pos_depto - posicion <= 90:
                depto = nombre_depto
                break

    # Bogotá D.C. siempre.
    if sin_tildes(ciudad) == "bogota":
        depto = "Bogotá D.C."

    # Si no hubo ciudad pero sí un solo departamento, al menos el departamento.
    if not depto:
        distintos = sorted(set(nombre for _, nombre in deptos_texto))
        if len(distintos) == 1:
            depto = distintos[0]

    return ciudad, depto, ""


def revisar_campos(campos: dict) -> list[str]:
    notas = []
    if not campos["tipo"]:
        notas.append("tipo sin identificar")
    if not campos["departamento"]:
        notas.append("departamento sin identificar")
    if not campos["ciudad"]:
        notas.append("ciudad sin identificar")
    if not campos["fecha_remate"]:
        notas.append("sin fecha")
    if not campos["precio_base"]:
        notas.append("sin base de licitación")
    if not campos["avaluo"]:
        notas.append("sin avalúo")
    if campos.get("_base_nota"):
        notas.append(campos["_base_nota"])
    if campos.get("_fecha_nota"):
        notas.append(campos["_fecha_nota"])
    if campos.get("_avaluo_nota") == "dudoso":
        notas.append("avalúo dudoso")
    if campos.get("_varios_avisos"):
        notas.append("posible aviso unido a otro")
    if campos.get("_corto"):
        notas.append("texto muy corto")
    return notas


def extraer_campos(aviso: dict) -> dict:
    texto = aviso["texto"]
    avaluo, avaluo_nota = extraer_avaluo(texto)
    base, base_nota = extraer_base(texto, avaluo)
    fecha, hora, fecha_nota = extraer_fecha(texto)
    ciudad, depto, _ = extraer_ubicacion(texto)
    tipo = extraer_tipo(texto)

    # Si falta el avalúo pero hay base y el edicto habla del 70%, se deduce.
    if not avaluo and base and "70" in texto:
        avaluo = int(round(base / 0.7))

    # Validar que la base explícita cuadre con el 70% del avalúo.
    if avaluo and base and "calculada" not in base_nota:
        esperado = avaluo * 0.7
        if abs(base - esperado) / max(esperado, 1) > 0.02 and "70" in texto:
            notas_base = f"base del edicto no cuadra con 70% (se usó el 70%)"
            base = int(round(esperado))
            base_nota = notas_base

    descripcion = ""
    if tipo and ciudad:
        descripcion = f"{tipo} en {ciudad}, {depto}."
        if aviso.get("_direccion"):
            descripcion += f" {aviso['_direccion']}."
    if not descripcion:
        descripcion = "Remate judicial."

    campos = {
        "tipo": tipo,
        "departamento": depto,
        "ciudad": ciudad,
        "barrio": extraer_barrio(texto),
        "direccion": extraer_direccion(texto),
        "precio_base": base or "",
        "avaluo": avaluo or "",
        "fecha_remate": fecha,
        "hora_remate": hora,
        "entidad": extraer_entidad(texto),
        "juzgado": extraer_juzgado(texto),
        "radicado": extraer_radicado(texto),
        "matricula": extraer_matricula(texto),
        "descripcion": "",
        "publicacion": texto,
        "archivo": aviso["archivo"],
        "pagina": aviso["pagina"],
        "codigo": aviso["codigo"],
        "_base_nota": "" if "calculada" not in base_nota else "base calculada",
        "_avaluo_nota": avaluo_nota,
        "_fecha_nota": fecha_nota,
        "_varios_avisos": bool(
            len(
                re.findall(
                    r"AVISO DE REMATE|AVISO REMATE|FORMATO ART\.? 450|LISTADO DE REMATES",
                    texto,
                    re.I,
                )
            )
            > 1
        ),
        "_corto": len(texto) < 400,
    }
    if "no cuadra" in base_nota:
        campos["_base_nota"] = base_nota

    campos["descripcion"] = descripcion
    notas = revisar_campos(campos)
    campos["revisar"] = "si" if notas else "no"
    campos["notas"] = "; ".join(notas)
    return campos


# ---------------------------------------------------------------------------
# Programa
# ---------------------------------------------------------------------------

COLUMNAS = [
    "tipo", "departamento", "ciudad", "barrio", "direccion", "precio_base",
    "avaluo", "fecha_remate", "hora_remate", "entidad", "juzgado", "radicado",
    "matricula", "descripcion", "publicacion", "archivo", "pagina", "codigo",
    "revisar", "notas",
]


def recolectar_pdfs(argumentos: list[str]) -> list[Path]:
    rutas: list[Path] = []
    if not argumentos:
        argumentos = [str(AQUI / "entrada")]
    for argumento in argumentos:
        ruta = Path(argumento)
        if ruta.is_dir():
            rutas.extend(sorted(ruta.glob("*.pdf")))
        elif ruta.is_file() and ruta.suffix.lower() == ".pdf":
            rutas.append(ruta)
        else:
            print(f"Aviso: no encontrado {ruta}")
    # Orden natural: 82, 83, 84...
    return sorted(rutas, key=lambda p: [int(t) if t.isdigit() else t.lower() for t in re.split(r"(\d+)", p.name)])


def main() -> int:
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")

    parser = argparse.ArgumentParser(description="Extrae remates de PDFs de El Espectador.")
    parser.add_argument("archivos", nargs="*", help="PDFs o carpetas")
    parser.add_argument("--salida", default=str(AQUI / "salida"), help="carpeta de salida")
    args = parser.parse_args()

    rutas = recolectar_pdfs(args.archivos)
    if not rutas:
        print("No hay PDFs para procesar.")
        print(f"Pon los archivos en {AQUI / 'entrada'} o pásalos por la línea de comandos.")
        return 1

    print(f"Leyendo {len(rutas)} PDF(s)...")
    texto, mapa = leer_pdfs(rutas)
    avisos = dividir_avisos(texto, mapa)
    print(f"Avisos detectados: {len(avisos)}")

    filas = [extraer_campos(aviso) for aviso in avisos]

    salida = Path(args.salida)
    salida.mkdir(parents=True, exist_ok=True)
    destino = salida / f"remates_{datetime.now():%Y%m%d_%H%M}.csv"

    with destino.open("w", encoding="utf-8-sig", newline="") as archivo:
        escritor = csv.DictWriter(archivo, fieldnames=COLUMNAS, delimiter=";", extrasaction="ignore")
        escritor.writeheader()
        for fila in filas:
            escritor.writerow(fila)

    revisar = sum(1 for fila in filas if fila["revisar"] == "si")
    print(f"CSV: {destino}")
    print(f"Filas: {len(filas)} | Para revisar: {revisar}")
    for fila in filas:
        print(
            f"  - {fila['tipo'] or '?':16s} {fila['ciudad'] or '?':18s} "
            f"{pesos(fila['precio_base']) or 'sin base':>16s} "
            f"{fila['fecha_remate'] or 'sin fecha':>10s}  {fila['notas']}"
        )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
