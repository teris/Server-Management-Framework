import importlib.util
from pathlib import Path

spec = importlib.util.spec_from_file_location('ra', Path.home() / '.config/smf/remote_access.py')
ra = importlib.util.module_from_spec(spec)
spec.loader.exec_module(ra)

CMD = r'''set -eu
systemctl is-active mariadb || systemctl is-active mysql || echo inactive
systemctl status mariadb --no-pager -l 2>&1 | head -40 || true
ss -lntp | head -30
# row counts from sqlite if present
php -r '
$p="/var/lib/smf/state/webui.sqlite3";
if (!is_file($p)) { echo "no sqlite\n"; exit; }
$db=new PDO("sqlite:$p");
foreach (["webui_settings","webui_metrics","webui_history","webui_activity","webui_events"] as $t) {
  try { $n=$db->query("SELECT COUNT(*) FROM $t")->fetchColumn(); echo "$t=$n\n"; }
  catch (Throwable $e) { echo "$t=?\n"; }
}
'
'''

with ra.connect() as ssh:
    ra.run(ssh, CMD)
