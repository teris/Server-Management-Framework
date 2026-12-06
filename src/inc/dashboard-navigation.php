<?php
if (!defined('FRAMEWORK_LOADED')) {
    http_response_code(404);
    exit;
}

function dashboardEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$navigation = [
    ''                     => ['label' => 'Übersicht', 'view' => 'dashboard-home', 'icon' => 'grid-1x2', 'group' => 'Betrieb'],
    'monitor'              => ['label' => 'Servermonitor', 'view' => 'module', 'module' => 'monitor', 'icon' => 'activity', 'group' => 'Betrieb'],
    'resources'            => ['label' => t('resources'), 'view' => 'resources', 'icon' => 'hdd-stack', 'group' => 'Betrieb'],
    'modules'              => ['label' => t('modules'), 'view' => 'module', 'icon' => 'puzzle', 'group' => 'Betrieb'],
    'portainer'            => ['label' => 'Portainer', 'view' => 'module', 'module' => 'portainer', 'icon' => 'boxes', 'group' => 'Betrieb'],
    'certificates'         => ['label' => 'Zertifikate', 'view' => 'module', 'module' => 'certificates', 'icon' => 'shield-check', 'group' => 'Betrieb'],
    'domain-registrations' => ['label' => t('domain_registrations'), 'view' => 'domain-registrations', 'icon' => 'globe2', 'group' => 'Betrieb'],
    'users'                => ['label' => t('users'), 'view' => 'users', 'icon' => 'people', 'group' => 'Verwaltung'],
    'createuser'           => ['label' => t('create_user'), 'view' => 'createuser', 'icon' => 'person-plus', 'group' => 'Verwaltung'],
    'admin'                => ['label' => t('administration'), 'view' => 'admin', 'icon' => 'sliders', 'group' => 'Verwaltung'],
    'logs'                 => ['label' => t('logs'), 'view' => 'logs', 'icon' => 'journal-text', 'group' => 'Verwaltung'],
    'system'               => ['label' => t('system_settings'), 'view' => 'system', 'icon' => 'cpu', 'group' => 'Konfiguration'],
    'settings'             => ['label' => t('settings'), 'view' => 'settings', 'icon' => 'gear', 'group' => 'Konfiguration'],
    'domain-settings'      => ['label' => t('domain_settings'), 'view' => 'domain-settings', 'icon' => 'diagram-3', 'group' => 'Konfiguration'],
    'email-templates'      => ['label' => t('email_templates'), 'view' => 'email-templates', 'icon' => 'envelope', 'group' => 'Konfiguration'],
    'manualupdater'        => ['label' => t('manual_updater'), 'view' => 'manualupdater', 'icon' => 'arrow-repeat', 'group' => 'Konfiguration'],
    'profile'              => ['label' => t('profile'), 'view' => 'profile', 'icon' => 'person-circle', 'group' => 'Konto'],
];

foreach (['monitor', 'portainer', 'certificates'] as $module) {
    if (!$pluginManager->getModule($module)) unset($navigation[$module]);
}
foreach ($pluginManager->getAllModules() as $key => $module) {
    if (isset($navigation[$key])) continue;
    $configuration = getPluginConfig($key);
    $navigation[$key] = [
        'label' => $configuration['name'] ?? $key,
        'view' => 'module',
        'module' => $key,
        'icon' => 'puzzle',
        'group' => 'Aktive Module',
        'href' => '?option=modules&mod=' . rawurlencode($key),
    ];
}
return $navigation;
