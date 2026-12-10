cd ~/domains/rematesjudiciales.click/public_html || exit 1
echo "--- PERMALINKS ---"
wp option get permalink_structure
echo "--- LIMITES PHP ---"
php -i | grep -E '^(memory_limit|max_execution_time|upload_max_filesize|post_max_size)'
echo "--- PAGINAS ---"
wp post list --post_type=page --fields=ID,post_title,post_name --format=csv | head -30
echo "--- STAGING ---"
ls ~/domains | grep -i staging || echo "staging aun no"
