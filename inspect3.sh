cd ~/domains/rematesjudiciales.click/public_html || exit 1
echo "=== PAGINA 293 ==="
wp post get 293 --fields=ID,post_title,post_name,post_type,post_status --format=csv
echo "=== HIJOS DE CAT-CASAS (17) ==="
wp term list category --parent=17 --fields=term_id,name,slug,count --format=csv | head -40
echo "=== CATEGORIA cat-casas ==="
wp term list category --slug=cat-casas --fields=term_id,name,slug,parent,count --format=csv
echo "=== SUBCAT cundinamarca ==="
wp term list category --slug=cundinamarca --fields=term_id,name,slug,parent,count --format=csv
echo "=== REGLAS MEMBERSHIPS ==="
wp option get wc_memberships_rules --format=json 2>&1 | head -c 2500
echo
echo "=== PLANES ==="
wp post list --post_type=wc_membership_plan --fields=ID,post_title,post_status --format=csv
echo "=== META DE UN POST ==="
PID=$(wp post list --post_type=post --category_name=cat-casas --posts_per_page=1 --field=ID | head -1)
echo "post: $PID"
wp post meta list "$PID" --format=csv | head -30
