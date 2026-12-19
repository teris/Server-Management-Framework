import importlib.util
from pathlib import Path

spec = importlib.util.spec_from_file_location('ra', Path.home() / '.config/smf/remote_access.py')
ra = importlib.util.module_from_spec(spec)
spec.loader.exec_module(ra)

CMD = r'''set -eu
systemctl enable --now mariadb
systemctl is-active mariadb
# unix_socket root; create app DB + user for WebUI migration tests
mysql -e "CREATE DATABASE IF NOT EXISTS smf CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -e "CREATE USER IF NOT EXISTS 'smf'@'localhost' IDENTIFIED BY 'smf-local-change-me';"
mysql -e "CREATE USER IF NOT EXISTS 'smf'@'127.0.0.1' IDENTIFIED BY 'smf-local-change-me';"
mysql -e "GRANT ALL PRIVILEGES ON smf.* TO 'smf'@'localhost';"
mysql -e "GRANT ALL PRIVILEGES ON smf.* TO 'smf'@'127.0.0.1';"
mysql -e "FLUSH PRIVILEGES;"
ss -lntp | awk '/3306/{print}'
# Raise timeouts so metric migration (~600k rows) does not hit nginx 504
sed -i 's/fastcgi_read_timeout 120s;/fastcgi_read_timeout 600s;/' /etc/nginx/sites-available/smf.conf /etc/nginx/sites-enabled/smf.conf 2>/dev/null || true
sed -i 's/request_terminate_timeout = 120s/request_terminate_timeout = 600s/' /etc/php/8.4/fpm/pool.d/smf.conf
grep -n "fastcgi_read_timeout\|request_terminate_timeout" /etc/nginx/sites-enabled/smf.conf /etc/php/8.4/fpm/pool.d/smf.conf
nginx -t
systemctl reload nginx
systemctl reload php8.4-fpm
echo DONE
'''

with ra.connect() as ssh:
    ra.run(ssh, CMD)
