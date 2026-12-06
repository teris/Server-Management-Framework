<?php
if (PHP_SAPI !== 'cli' && (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__ || (get_included_files()[0] ?? null) === __FILE__)) { http_response_code(404); exit; }

/**
 * Server Management Framework
 * 
 * @author Teris
 * @version 3.1.4
 */

$resourceTabs = [
    'vms' => ['vms', 'display', 'vms'],
    'websites' => ['websites', 'globe', 'websites'],
    'databases' => ['databases', 'database', 'databases'],
    'emails' => ['emails', 'envelope', 'emails'],
    'domains' => ['domains', 'link-45deg', 'domains'],
    'ip' => ['ip', 'ethernet', 'ip'],
    'ogp-servers' => ['ogp_servers', 'server', 'ogp_servers'],
    'ogp-gameservers' => ['ogp_gameservers', 'controller', 'ogp_gameservers'],
    'ogp-games' => ['ogp_games', 'gamepad', 'ogp_games'],
];
$tab = $_GET['tab'] ?? 'vms';
if (!is_string($tab) || !isset($resourceTabs[$tab])) $tab = 'vms';
$rows = $tab === 'ip' ? [] : $adminCore->getResources($resourceTabs[$tab][2]);
// Websites nach Hauptdomain (system_user/system_group) und Subdomain/AliasDomain gruppieren
$grouped = [];
$aliasDomains = [];
foreach ($tab === 'websites' ? $rows : [] as $site) {
    $user = $site['system_user'] ?? '';
    $group = $site['system_group'] ?? '';
    if (empty($user) && empty($group)) {
        // AliasDomain
        $aliasDomains[] = $site;
    } else {
        $key = $user . '|' . $group;
        if (!isset($grouped[$key])) {
            $grouped[$key] = [
                'main' => $site,
                'subdomains' => []
            ];
        } else {
            $grouped[$key]['subdomains'][] = $site;
        }
    }
}
?>
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h2 class="mb-0"><i class="bi bi-hdd-stack"></i> <?= t('resources') ?></h2>
            </div>
            <div class="card-body">
                <nav id="resourceTabs" class="nav nav-pills mb-3 dashboard-resource-tabs" aria-label="Ressourcenbereiche">
                    <?php foreach ($resourceTabs as $key => [$label, $icon]): ?>
                        <a class="nav-link<?= $key === $tab ? ' active' : '' ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>
                           href="?option=resources&amp;tab=<?= dashboardEscape($key) ?>">
                            <i class="bi bi-<?= dashboardEscape($icon) ?>" aria-hidden="true"></i> <?= dashboardEscape(t($label)) ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
                <div class="tab-content" id="resourceTabContent">
                    <!-- VM Management -->
                    <?php if ($tab === 'vms'): ?>
                    <div id="resource-vms">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h4>Virtuelle Maschinen und LXC-Container</h4>
                            <a class="btn btn-primary btn-sm" href="?option=resources&amp;tab=<?= dashboardEscape($tab) ?>">
                                <i class="bi bi-arrow-clockwise"></i> <?= t('refresh') ?>
                            </a>
                        </div>
                        <div id="vm-content" class="table-responsive">
                            <?php if (!empty($rows)): ?>
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th><?= t('name') ?></th>
                                            <th>Typ</th>
                                            <th>Node</th>
                                            <th><?= t('status') ?></th>
                                            <th>CPU</th>
                                            <th>RAM</th>
                                            <th>Uptime</th>
                                            <th><?= t('actions') ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($rows as $vm): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($vm['vmid'] ?? $vm['id'] ?? '-') ?></td>
                                                <td><?= htmlspecialchars($vm['name'] ?? '-') ?></td>
                                                <td><?= ($vm['type'] ?? 'qemu') === 'lxc' ? 'LXC' : 'QEMU' ?></td>
                                                <td><?= htmlspecialchars($vm['node'] ?? '-') ?></td>
                                                <td>
                                                    <?php
                                                        $status = $vm['status'] ?? $vm['state'] ?? 'unbekannt';
                                                        echo htmlspecialchars($status);
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php
                                                        $cores = $vm['cores'] ?? 1;
                                                        $cpu = $vm['cpu_usage'] ?? 0;
                                                        $cpuPercent = round($cpu * 100, 2);
                                                        echo htmlspecialchars($cores) . ' - ' . $cpuPercent . ' %';
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php
                                                        $memTotal = $vm['memory'] ?? 0;
                                                        $memUsed = $vm['memory_usage'] ?? 0;
                                                        $formatMem = function($bytes) {
                                                            if ($bytes >= 1073741824) {
                                                                return round($bytes / 1073741824, 2) . ' GB';
                                                            } elseif ($bytes >= 1048576) {
                                                                return round($bytes / 1048576, 2) . ' MB';
                                                            } elseif ($bytes > 0) {
                                                                return $bytes . ' B';
                                                            } else {
                                                                return '-';
                                                            }
                                                        };
                                                        echo $formatMem($memUsed) . ' / ' . $formatMem($memTotal);
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php
                                                        $uptime = $vm['uptime'] ?? 0;
                                                        $days = floor($uptime / 86400);
                                                        $hours = floor(($uptime % 86400) / 3600);
                                                        $minutes = floor(($uptime % 3600) / 60);
                                                        $uptimeStr = [];
                                                        if ($days > 0) $uptimeStr[] = $days . 'd';
                                                        if ($hours > 0) $uptimeStr[] = $hours . 'h';
                                                        if ($minutes > 0) $uptimeStr[] = $minutes . 'm';
                                                        echo $uptimeStr ? implode(' ', $uptimeStr) : '-';
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php if (ModuleLoader::getInstance()->getModule('proxmox')): ?>
                                                        <a class="btn btn-outline-secondary btn-sm" href="?option=modules&amp;mod=proxmox">Proxmox öffnen</a>
                                                    <?php else: ?>–<?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="alert alert-info"><?= t('no_data') ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <!-- Website Management -->
                    <?php if ($tab === 'websites'): ?>
                    <div id="resource-websites">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h4><?= t('websites') ?></h4>
                            <a class="btn btn-primary btn-sm" href="?option=resources&amp;tab=<?= dashboardEscape($tab) ?>">
                                <i class="bi bi-arrow-clockwise"></i> <?= t('refresh') ?>
                            </a>
                        </div>
                        <div id="website-content" class="table-responsive">
                            <?php if (!empty($grouped) || !empty($aliasDomains)): ?>
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th><?= t('name') ?></th>
                                            <th><?= t('status') ?></th>
                                            <th><?= t('actions') ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($grouped as $key => $data): ?>
                                            <?php $site = $data['main']; ?>
                                            <tr>
                                                <td><?= htmlspecialchars($site['name'] ?? $site['domain'] ?? '-') ?></td>
                                                <td>
                                                    <?php
                                                        $active = $site['active'] ?? $site['status'] ?? '';
                                                        echo ($active === 'y' || $active === 'active') ? 'Aktiv' : 'Inaktiv';
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php
                                                        $id = $site['id'] ?? $site['domain'] ?? '';
                                                        $isActive = ($active === 'y' || $active === 'active');
                                                        echo '<a href="?option=resources&action=delete_website&id=' . urlencode($id) . '" class="btn btn-danger btn-sm">'.t('delete').'</a> ';
                                                        if ($isActive) {
                                                            echo '<a href="?option=resources&action=deactivate_website&id=' . urlencode($id) . '" class="btn btn-warning btn-sm">'.t('deactivate').'</a>';
                                                        } else {
                                                            echo '<a href="?option=resources&action=activate_website&id=' . urlencode($id) . '" class="btn btn-success btn-sm">'.t('activate').'</a>';
                                                        }
                                                    ?>
                                                </td>
                                            </tr>
                                            <?php if (!empty($data['subdomains'])): ?>
                                                <?php foreach ($data['subdomains'] as $sub): ?>
                                                    <tr>
                                                        <td style="padding-left: 2em;">&rarr; <?= htmlspecialchars($sub['name'] ?? $sub['domain'] ?? '-') ?></td>
                                                        <td>
                                                            <?php
                                                                $active = $sub['active'] ?? $sub['status'] ?? '';
                                                                echo ($active === 'y' || $active === 'active') ? 'Subdomain aktiv' : 'Subdomain inaktiv';
                                                            ?>
                                                        </td>
                                                        <td>
                                                            <?php
                                                                $id = $sub['id'] ?? $sub['domain'] ?? '';
                                                                $isActive = ($active === 'y' || $active === 'active');
                                                                echo '<a href="?option=resources&action=delete_website&id=' . urlencode($id) . '" class="btn btn-danger btn-sm">'.t('delete').'</a> ';
                                                                if ($isActive) {
                                                                    echo '<a href="?option=resources&action=deactivate_subdomain&id=' . urlencode($id) . '" class="btn btn-warning btn-sm">'.t('deactivate').'</a>';
                                                                } else {
                                                                    echo '<a href="?option=resources&action=activate_subdomain&id=' . urlencode($id) . '" class="btn btn-success btn-sm">'.t('activate').'</a>';
                                                                }
                                                            ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                        <?php foreach ($aliasDomains as $alias): ?>
                                            <tr style="background-color: #e6ffe6;">
                                                <td><?= htmlspecialchars($alias['name'] ?? $alias['domain'] ?? '-') ?> <span class="badge bg-success">AliasDomain</span></td>
                                                <td>
                                                    <?php
                                                        $active = $alias['active'] ?? $alias['status'] ?? '';
                                                        echo ($active === 'y' || $active === 'active') ? 'Aktiv' : 'Inaktiv';
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php
                                                        $id = $alias['id'] ?? $alias['domain'] ?? '';
                                                        $isActive = ($active === 'y' || $active === 'active');
                                                        echo '<a href="?option=resources&action=delete_website&id=' . urlencode($id) . '" class="btn btn-danger btn-sm">'.t('delete').'</a> ';
                                                        if ($isActive) {
                                                            echo '<a href="?option=resources&action=deactivate_website&id=' . urlencode($id) . '" class="btn btn-warning btn-sm">'.t('deactivate').'</a>';
                                                        } else {
                                                            echo '<a href="?option=resources&action=activate_website&id=' . urlencode($id) . '" class="btn btn-success btn-sm">'.t('activate').'</a>';
                                                        }
                                                    ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="alert alert-info"><?= t('no_data') ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <!-- Database Management -->
                    <?php if ($tab === 'databases'): ?>
                    <div id="resource-databases">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h4><?= t('databases') ?></h4>
                            <a class="btn btn-primary btn-sm" href="?option=resources&amp;tab=<?= dashboardEscape($tab) ?>">
                                <i class="bi bi-arrow-clockwise"></i> <?= t('refresh') ?>
                            </a>
                        </div>
                        <div id="database-content" class="table-responsive">
                            <?php if (!empty($rows)): ?>
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th><?= t('name') ?></th>
                                            <th>Typ</th>
                                            <th><?= t('status') ?></th>
                                            <th>Remote Access</th>
                                            <th><?= t('actions') ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($rows as $db): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($db['database_id'] ?? $db['id'] ?? '-') ?></td>
                                                <td><?= htmlspecialchars($db['database_name'] ?? $db['name'] ?? '-') ?></td>
                                                <td><?= htmlspecialchars($db['database_type'] ?? '-') ?></td>
                                                <td>
                                                    <?php
                                                        $active = $db['active'] ?? $db['status'] ?? '';
                                                        echo ($active === 'y' || $active === 'active') ? 'Aktiv' : 'Inaktiv';
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php
                                                        $remote = $db['remote_access'] ?? '';
                                                        echo ($remote === 'y') ? 'Ja' : 'Nein';
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php
                                                        $id = $db['database_id'] ?? $db['id'] ?? $db['name'] ?? '';
                                                        $isActive = ($active === 'y' || $active === 'active');
                                                        echo '<a href="?option=resources&action=delete_database&id=' . urlencode($id) . '" class="btn btn-danger btn-sm">'.t('delete').'</a> ';
                                                        if ($isActive) {
                                                            echo '<a href="?option=resources&action=deactivate_database&id=' . urlencode($id) . '" class="btn btn-warning btn-sm">'.t('deactivate').'</a>';
                                                        } else {
                                                            echo '<a href="?option=resources&action=activate_database&id=' . urlencode($id) . '" class="btn btn-success btn-sm">'.t('activate').'</a>';
                                                        }
                                                    ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="alert alert-info"><?= t('no_data') ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <!-- Email Management -->
                    <?php if ($tab === 'emails'): ?>
                    <div id="resource-emails">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h4><?= t('email_accounts') ?></h4>
                            <a class="btn btn-primary btn-sm" href="?option=resources&amp;tab=<?= dashboardEscape($tab) ?>">
                                <i class="bi bi-arrow-clockwise"></i> <?= t('refresh') ?>
                            </a>
                        </div>
                        <div id="email-content" class="table-responsive">
                            <?php if (!empty($rows)): ?>
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>E-Mail</th>
                                            <th><?= t('name') ?></th>
                                            <th>Quota</th>
                                            <th><?= t('status') ?></th>
                                            <th>Autoresponder</th>
                                            <th><?= t('actions') ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($rows as $mail): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($mail['mailuser_id'] ?? $mail['id'] ?? '-') ?></td>
                                                <td><?= htmlspecialchars($mail['email'] ?? '-') ?></td>
                                                <td><?= htmlspecialchars($mail['name'] ?? '-') ?></td>
                                                <td>
                                                    <?php
                                                        $quota = $mail['quota'] ?? 0;
                                                        if ($quota >= 1073741824) {
                                                            echo round($quota / 1073741824, 2) . ' GB';
                                                        } elseif ($quota >= 1048576) {
                                                            echo round($quota / 1048576, 2) . ' MB';
                                                        } elseif ($quota > 0) {
                                                            echo $quota . ' B';
                                                        } else {
                                                            echo '-';
                                                        }
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php
                                                        $active = $mail['active'] ?? '';
                                                        echo ($active === 'y' || $active === 'active') ? 'Aktiv' : 'Inaktiv';
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php
                                                        $ar = $mail['autoresponder'] ?? '';
                                                        echo ($ar === 'y') ? 'Ja' : 'Nein';
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php
                                                        $id = $mail['mailuser_id'] ?? $mail['id'] ?? $mail['email'] ?? '';
                                                        $isActive = ($active === 'y' || $active === 'active');
                                                        echo '<a href="?option=resources&action=delete_email&id=' . urlencode($id) . '" class="btn btn-danger btn-sm">'.t('delete').'</a> ';
                                                        if ($isActive) {
                                                            echo '<a href="?option=resources&action=deactivate_email&id=' . urlencode($id) . '" class="btn btn-warning btn-sm">'.t('deactivate').'</a>';
                                                        } else {
                                                            echo '<a href="?option=resources&action=activate_email&id=' . urlencode($id) . '" class="btn btn-success btn-sm">'.t('activate').'</a>';
                                                        }
                                                    ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="alert alert-info"><?= t('no_data') ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <!-- Domain Management -->
                    <?php if ($tab === 'domains'): ?>
                    <div id="resource-domains">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h4><?= t('domains') ?></h4>
                            <a class="btn btn-primary btn-sm" href="?option=resources&amp;tab=<?= dashboardEscape($tab) ?>">
                                <i class="bi bi-arrow-clockwise"></i> <?= t('refresh') ?>
                            </a>
                        </div>
                        <div id="domain-content" class="table-responsive">
                            <?php if (!empty($rows)): ?>
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Domain</th>
                                            <th>Status</th>
                                            <th>Registrar</th>
                                            <th>NameServer</th>
                                            <th><?= t('actions') ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($rows as $domain): ?>
                                            <?php
                                                $status = $domain['state'] ?? $domain['status'] ?? '';
                                                $rowClass = ($status === 'expired') ? 'table-warning' : '';
                                            ?>
                                            <tr class="<?= $rowClass ?>">
                                                <td><?= htmlspecialchars($domain['domain'] ?? $domain['name'] ?? '-') ?></td>
                                                <td>
                                                    <?php
                                                        echo ($status === 'ok' || $status === 'active') ? 'Aktiv' : htmlspecialchars($status);
                                                    ?>
                                                </td>
                                                <td><?= htmlspecialchars($domain['registrar'] ?? '-') ?></td>
                                                <td>
                                                    <?php
                                                        $nsArr = $domain['nameServers'] ?? [];
                                                        if (is_array($nsArr)) {
                                                            $nsList = array_map(function($ns) {
                                                                return htmlspecialchars($ns['nameServer'] ?? $ns);
                                                            }, $nsArr);
                                                            echo implode(', ', $nsList);
                                                        } else {
                                                            echo '-';
                                                        }
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php
                                                        $id = $domain['domain'] ?? $domain['name'] ?? '';
                                                        echo '<a href="?option=resources&action=delete_domain&id=' . urlencode($id) . '" class="btn btn-danger btn-sm">'.t('delete').'</a>';
                                                    ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="alert alert-info"><?= t('no_data') ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <!-- IP Management -->
                    <?php if ($tab === 'ip'): ?>
                    <div id="resource-ip">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h4><?= t('ip') ?></h4>
                            <a class="btn btn-primary btn-sm" href="?option=resources&amp;tab=<?= dashboardEscape($tab) ?>">
                                <i class="bi bi-arrow-clockwise"></i> <?= t('refresh') ?>
                            </a>
                        </div>
                        <button class="btn btn-outline-secondary btn-sm mb-3" id="ip-details" type="button" disabled>Reverse-DNS und MAC laden</button>
                        <p id="ip-status" role="status">IP-Bereiche werden geladen …</p>
                        <div id="ip-content" class="table-responsive"></div>
                        <script src="assets/dashboard-ip.js?v=<?= hash_file('sha256', __DIR__ . '/../assets/dashboard-ip.js') ?>" defer></script>
                    </div>
                    <?php endif; ?>
                    <!-- OGP Server Management -->
                    <?php if ($tab === 'ogp-servers'): ?>
                    <div id="resource-ogp-servers">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h4><?= t('ogp_servers') ?></h4>
                            <a class="btn btn-primary btn-sm" href="?option=resources&amp;tab=<?= dashboardEscape($tab) ?>">
                                <i class="bi bi-arrow-clockwise"></i> <?= t('refresh') ?>
                            </a>
                        </div>
                        <div id="ogp-servers-content" class="table-responsive">

                            <?php if (!empty($rows)): ?>
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th><?= t('server_name') ?></th>
                                            <th><?= t('display_public_ip') ?></th>
                                            <th><?= t('use_nat') ?></th>
                                            <th><?= t('timeout') ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($rows as $server): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($server['remote_server_name'] ?? '-') ?></td>
                                                <td><?= htmlspecialchars($server['display_public_ip'] ?? '-') ?></td>
                                                <td><?= ($server['use_nat'] ?? 0) ? 'Ja' : 'Nein' ?></td>
                                                <td><?= htmlspecialchars($server['timeout'] ?? '-') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="alert alert-info"><?= t('no_data') ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <!-- OGP GameServer Management -->
                    <?php if ($tab === 'ogp-gameservers'): ?>
                    <div id="resource-ogp-gameservers">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h4><?= t('ogp_gameservers') ?></h4>
                            <a class="btn btn-primary btn-sm" href="?option=resources&amp;tab=<?= dashboardEscape($tab) ?>">
                                <i class="bi bi-arrow-clockwise"></i> <?= t('refresh') ?>
                            </a>
                        </div>
                        <div id="ogp-gameservers-content" class="table-responsive">

                            <?php if (!empty($rows)): ?>
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th><?= t('game_name') ?></th>
                                            <th><?= t('remote_server_name') ?></th>
                                            <th><?= t('agent_ip') ?></th>
                                            <th><?= t('server_expiration_date') ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($rows as $gameServer): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($gameServer['game_name'] ?? '-') ?></td>
                                                <td><?= htmlspecialchars($gameServer['remote_server_name'] ?? '-') ?></td>
                                                <td><?= htmlspecialchars($gameServer['agent_ip'] ?? '-') ?></td>
                                                <td><?= htmlspecialchars($gameServer['server_expiration_date'] ?? '-') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="alert alert-info"><?= t('no_data') ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <!-- OGP Games Management -->
                    <?php if ($tab === 'ogp-games'): ?>
                    <div id="resource-ogp-games">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h4><?= t('ogp_games') ?></h4>
                            <a class="btn btn-primary btn-sm" href="?option=resources&amp;tab=<?= dashboardEscape($tab) ?>">
                                <i class="bi bi-arrow-clockwise"></i> <?= t('refresh') ?>
                            </a>
                        </div>
                        <div id="ogp-games-content" class="table-responsive">

                            <?php if (!empty($rows)): ?>
                                <?php
                                // Gruppiere Spiele nach Namen
                                $groupedGames = [];
                                foreach ($rows as $game) {
                                    $gameName = $game['game_name'] ?? '';
                                    if (!isset($groupedGames[$gameName])) {
                                        $groupedGames[$gameName] = [
                                            'game_name' => $gameName,
                                            'variants' => [],
                                            'all_mods' => []
                                        ];
                                    }
                                    
                                    // Sammle alle Varianten und Mods für dieses Spiel
                                    if (!empty($game['variants'])) {
                                        foreach ($game['variants'] as $variant) {
                                            $groupedGames[$gameName]['variants'][] = $variant;
                                            
                                            // Sammle Mods
                                            if (!empty($variant['mods'])) {
                                                foreach ($variant['mods'] as $mod) {
                                                    $modKey = $mod['mod_key'] ?? '';
                                                    $modName = $mod['mod_name'] ?? '';
                                                    if ($modKey && $modName) {
                                                        $groupedGames[$gameName]['all_mods'][$modKey] = $modName;
                                                    }
                                                }
                                            }
                                        }
                                    }
                                }
                                ?>
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th><?= t('game_name') ?></th>
                                            <th><?= t('variants') ?></th>
                                            <th><?= t('mods') ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($groupedGames as $gameName => $gameData): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($gameName) ?></td>
                                                <td>
                                                    <?php 
                                                                                                        $variantTypes = [];
                                                    foreach ($gameData['variants'] as $variant) {
                                                        // Extrahiere Variantentyp aus system und architecture
                                                        $system = $variant['system'] ?? '';
                                                        $architecture = $variant['architecture'] ?? '';
                                                        
                                                        if ($system && $architecture) {
                                                            $systemName = ($system === 'linux') ? 'Linux' : 'Windows';
                                                            $archName = $architecture . '-bit';
                                                            $variantKey = $systemName . ' ' . $archName;
                                                            $variantTypes[$variantKey] = true;
                                                        }
                                                    }
                                                    
                                                    // Alternative: Direkte Verarbeitung der ursprünglichen Spiele
                                                    if (empty($variantTypes)) {
                                                        foreach ($rows as $originalGame) {
                                                            if (($originalGame['game_name'] ?? '') === $gameName) {
                                                                foreach ($originalGame['variants'] ?? [] as $variant) {
                                                                    // Extrahiere Variantentyp aus system und architecture (Alternative)
                                                                    $system = $variant['system'] ?? '';
                                                                    $architecture = $variant['architecture'] ?? '';
                                                                    
                                                                    if ($system && $architecture) {
                                                                        $systemName = ($system === 'linux') ? 'Linux' : 'Windows';
                                                                        $archName = $architecture . '-bit';
                                                                        $variantKey = $systemName . ' ' . $archName;
                                                                        $variantTypes[$variantKey] = true;
                                                                    }
                                                                }
                                                                break;
                                                            }
                                                        }
                                                    }
                                                    
                                                    if (!empty($variantTypes)): ?>
                                                        <ul class="list-unstyled mb-0">
                                                            <?php foreach (array_keys($variantTypes) as $variantType): ?>
                                                                <li>
                                                                    <?php
                                                                    // Bestimme Farbe und Symbol basierend auf der Variante
                                                                    $badgeClass = '';
                                                                    $icon = '';
                                                                    
                                                                    if (strpos($variantType, 'Linux') !== false) {
                                                                        $badgeClass = 'bg-warning text-dark';
                                                                        $icon = 'bi-ubuntu';
                                                                    } elseif (strpos($variantType, 'Windows') !== false) {
                                                                        $badgeClass = 'bg-success';
                                                                        $icon = 'bi-windows';
                                                                    } else {
                                                                        $badgeClass = 'bg-primary';
                                                                        $icon = 'bi-cpu';
                                                                    }
                                                                    ?>
                                                                    <span class="badge <?= $badgeClass ?>">
                                                                        <i class="bi <?= $icon ?> me-1"></i>
                                                                        <?= htmlspecialchars($variantType) ?>
                                                                    </span>
                                                                </li>
                                                            <?php endforeach; ?>
                                                        </ul>
                                                    <?php else: ?>
                                                       -
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if (!empty($gameData['all_mods'])): ?>
                                                        <ul class="list-unstyled mb-0">
                                                            <?php foreach ($gameData['all_mods'] as $modKey => $modName): ?>
                                                                <li>
                                                                    <small class="text-muted"><?= htmlspecialchars($modKey) ?>:</small> <?= htmlspecialchars($modName) ?>
                                                                </li>
                                                            <?php endforeach; ?>
                                                        </ul>
                                                    <?php else: ?>
                                                        -
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="alert alert-info"><?= t('no_data') ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
