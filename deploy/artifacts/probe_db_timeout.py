import importlib.util
from pathlib import Path

spec = importlib.util.spec_from_file_location('ra', Path.home() / '.config/smf/remote_access.py')
ra = importlib.util.module_from_spec(spec)
spec.loader.exec_module(ra)

CMD = r'''set -eu
command -v mysql || true
command -v mariadb || true
dpkg -l | awk '/mariadb|mysql-server|mysql-client/{print}' || true
ss -lntp | awk '/3306|5432/{print}' || echo "no mysql/pgsql listen"
grep -R "fastcgi_read_timeout\|request_terminate\|max_execution" /etc/nginx /etc/php 2>/dev/null | head -40 || true
ls -la /var/lib/smf/config/database.json 2>/dev/null || echo no-database-json
tail -n 50 /var/log/nginx/error.log 2>/dev/null || true
journalctl -u php8.4-fpm -n 30 --no-pager 2>/dev/null || true
'''

with ra.connect() as ssh:
    ra.run(ssh, CMD)
