cd ~/domains/rematesjudiciales.click/public_html || exit 1
echo "=== PAGINA CASAS ==="
wp post list --post_type=page --fields=ID,post_title,post_name,post_parent --format=csv | grep -i -E "casas|apartamentos|inmuebles|remates" | head -20
echo "=== BUSCAR PLANTILLA DEL LISTADO ==="
grep -rln "resultados-container" wp-content/themes wp-content/plugins wp-content/mu-plugins 2>/dev/null | head -20
echo "=== CHILD THEMES ==="
ls wp-content/themes
echo "=== SNIPPETS ==="
wp plugin list --field=name | grep -i snippet
echo "=== CONTENIDO PAGINA /casas/ ==="
CID=$(wp post list --post_type=page --name=casas --field=ID | head -1)
echo "page id: $CID"
wp post get "$CID" --field=post_content | head -40
echo "=== PLANTILLA ASIGNADA ==="
wp post meta get "$CID" _wp_page_template 2>/dev/null || echo "sin plantilla"
echo "=== PLUGINS DE LISTADO ==="
wp plugin list --status=active --fields=name,version --format=csv
