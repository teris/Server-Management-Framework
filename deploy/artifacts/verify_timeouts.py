import importlib.util
from pathlib import Path

spec = importlib.util.spec_from_file_location('ra', Path.home() / '.config/smf/remote_access.py')
ra = importlib.util.module_from_spec(spec)
spec.loader.exec_module(ra)

CMD = r'''set -eu
systemctl is-active mariadb
grep -n "fastcgi_read_timeout\|request_terminate_timeout" /etc/nginx/sites-enabled/smf.conf /etc/php/8.4/fpm/pool.d/smf.conf || true
# re-apply if deploy reset them
sed -i 's/fastcgi_read_timeout [0-9]*s;/fastcgi_read_timeout 600s;/' /etc/nginx/sites-available/smf.conf /etc/nginx/sites-enabled/smf.conf
sed -i 's/request_terminate_timeout = [0-9]*s/request_terminate_timeout = 600s/' /etc/php/8.4/fpm/pool.d/smf.conf
grep -n "fastcgi_read_timeout\|request_terminate_timeout" /etc/nginx/sites-enabled/smf.conf /etc/php/8.4/fpm/pool.d/smf.conf
nginx -t && systemctl reload nginx && systemctl reload php8.4-fpm
mysql -e "SHOW DATABASES LIKE 'smf';"
'''

with ra.connect() as ssh:
    ra.run(ssh, CMD)
