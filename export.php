<?php
// Exporta los remates del sitio y extrae precio/fecha/avaluo del titulo y el extracto.
$outDir = __DIR__;
$all = [];

foreach (glob($outDir . '/data/page-*.json') as $archivo) {
    $data = json_decode(file_get_contents($archivo), true);
    if (is_array($data)) $all = array_merge($all, $data);
}

fwrite(STDERR, "Posts descargados: " . count($all) . "\n");

$meses = ['enero'=>1,'febrero'=>2,'marzo'=>3,'abril'=>4,'mayo'=>5,'junio'=>6,'julio'=>7,
          'agosto'=>8,'septiembre'=>9,'setiembre'=>9,'octubre'=>10,'noviembre'=>11,'diciembre'=>12];

$tipos = [
    'cat-casas'=>'Casa','cat-apartamentos'=>'Apartamento','cat-lotes'=>'Lote',
    'cat-fincas'=>'Finca','cat-carros'=>'Carro','cat-motos'=>'Moto',
    'cat-locales-comerciales'=>'Local comercial','comerciales'=>'Local comercial','muebles-y-enseres'=>'Muebles y enseres','blog'=>'Blog',
];

$deptos = [
    'bogota'=>'BogotÃ¡ D.C.','cundinamarca'=>'Cundinamarca','antioquia'=>'Antioquia','valle-del-cauca'=>'Valle del Cauca',
    'atlantico'=>'AtlÃ¡ntico','bolivar'=>'BolÃ­var','boyaca'=>'BoyacÃ¡','caldas'=>'Caldas','caqueta'=>'CaquetÃ¡',
    'cauca'=>'Cauca','cesar'=>'Cesar','cordoba'=>'CÃ³rdoba','choco'=>'ChocÃ³','huila'=>'Huila','la-guajira'=>'La Guajira',
    'magdalena'=>'Magdalena','meta'=>'Meta','narino'=>'NariÃ±o','norte-de-santander'=>'Norte de Santander',
    'quindio'=>'QuindÃ­o','risaralda'=>'Risaralda','santander'=>'Santander','sucre'=>'Sucre','tolima'=>'Tolima',
    'arauca'=>'Arauca','casanare'=>'Casanare','guainia'=>'GuainÃ­a','guaviare'=>'Guaviare','putumayo'=>'Putumayo',
    'vaupes'=>'VaupÃ©s','vichada'=>'Vichada','amazonas'=>'Amazonas',
];

$hoy = new DateTime('2026-12-09');
$rows = [];
$stats = ['sin_precio'=>0,'sin_fecha'=>0,'vencidos'=>0,'multi_precio'=>0];

foreach ($all as $p) {
    $titulo = html_entity_decode(strip_tags($p['title']['rendered']), ENT_QUOTES, 'UTF-8');
    $extracto = html_entity_decode(strip_tags($p['excerpt']['rendered'] ?? ''), ENT_QUOTES, 'UTF-8');
    $link = $p['link'];
    $partes = array_values(array_filter(explode('/', parse_url($link, PHP_URL_PATH))));

    $tipoSlug = $partes[0] ?? '';
    $deptSlug = $partes[1] ?? '';
    $deptSlug = preg_replace('/-(apto?|lot|car|fin|moto|muebles|local)$/', '', $deptSlug);

    $tipo = $tipos[$tipoSlug] ?? $tipoSlug;
    $depto = $deptos[$deptSlug] ?? ucfirst(str_replace('-', ' ', $deptSlug));

    // Precio base: primer monto con $ en el titulo
    $precio = null;
    if (preg_match_all('/\$\s*([\d\.]+(?:,\d+)?)/', $titulo, $m)) {
        if (count($m[1]) > 1) $stats['multi_precio']++;
        $precio = (int) str_replace(['.', ',00'], '', explode(',', $m[1][0])[0]);
        if ($precio < 1000) $precio = null;
    }
    if ($precio === null) $stats['sin_precio']++;

    // Fecha del remate: "12 de mayo de 2027"
    $fecha = null;
    if (preg_match('/(\d{1,2})\s+de\s+([a-zÃ¡Ã©Ã­Ã³Ãº]+)\s+de\s+(\d{4})/iu', strip_tags($p['title']['rendered']), $f)) {
        $mes = $meses[strtolower($f[2])] ?? null;
        if ($mes) $fecha = sprintf('%04d-%02d-%02d', (int)$f[3], $mes, (int)$f[1]);
    }
    if ($fecha === null) $stats['sin_fecha']++;

    // AvalÃºo desde el extracto o el titulo
    $avaluo = null;
    if (preg_match('/Aval[uÃº]o:?\s*\$\s*([\d\.]+)/iu', $extracto . ' ' . $titulo, $a)) {
        $avaluo = (int) str_replace('.', '', $a[1]);
    }

    $estado = 'Activo';
    if ($fecha === null) $estado = 'Sin fecha';
    elseif (new DateTime($fecha) < $hoy) { $estado = 'Vencido'; $stats['vencidos']++; }

    $rows[] = [
        'id' => $p['id'], 'tipo' => $tipo, 'departamento' => $depto,
        'precio_base' => $precio, 'avaluo' => $avaluo, 'fecha_remate' => $fecha,
        'estado' => $estado, 'publicado' => substr($p['date'], 0, 10),
        'titulo' => $titulo, 'link' => $link,
    ];
}

$fp = fopen($outDir . '/remates-export.csv', 'w');
fwrite($fp, "\xEF\xBB\xBF");
fputcsv($fp, array_keys($rows[0]), ';');
foreach ($rows as $r) fputcsv($fp, $r, ';');
fclose($fp);
fwrite(STDERR, "CSV escrito: remates-export.csv (" . count($rows) . " filas)\n");

// Resumen
$porTipo = array_count_values(array_column($rows, 'tipo'));
arsort($porTipo);
$porEstado = array_count_values(array_column($rows, 'estado'));
$conPrecio = count(array_filter($rows, fn($r) => $r['precio_base'] !== null));
$conFecha = count(array_filter($rows, fn($r) => $r['fecha_remate'] !== null));
$conAvaluo = count(array_filter($rows, fn($r) => $r['avaluo'] !== null));

echo "RESUMEN\n";
echo "Total: " . count($rows) . "\n";
echo "Con precio: $conPrecio / " . count($rows) . "\n";
echo "Con fecha: $conFecha / " . count($rows) . "\n";
echo "Con avaluo: $conAvaluo / " . count($rows) . "\n";
echo "Por tipo: " . json_encode($porTipo, JSON_UNESCAPED_UNICODE) . "\n";
echo "Por estado: " . json_encode($porEstado, JSON_UNESCAPED_UNICODE) . "\n";
echo "Vencidos: {$stats['vencidos']} | Titulos con varios precios: {$stats['multi_precio']}\n";

// Los 25 activos mas baratos, para el prototipo
$activos = array_values(array_filter($rows, fn($r) => $r['estado'] === 'Activo' && $r['precio_base']));
usort($activos, fn($a, $b) => $a['precio_base'] <=> $b['precio_base']);
$muestra = array_slice($activos, 0, 25);
file_put_contents($outDir . '/muestra-prototipo.json', json_encode($muestra, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo "Muestra para prototipo: " . count($muestra) . " remates activos\n";

