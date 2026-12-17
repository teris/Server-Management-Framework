<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Smf\WebUi\Core\{ConnectionWizard, LanguageManager, WebUiVersion};

function leWizardCheck(bool $ok, string $why): void
{
    if (!$ok) {
        throw new RuntimeException($why);
    }
}

leWizardCheck(version_compare(WebUiVersion::VERSION, '5.0.0', '>='), 'webui >= 5.0.0');

$fieldsFor = new ReflectionMethod(ConnectionWizard::class, 'fieldsFor');
$fieldsFor->setAccessible(true);
$defaults = ['auth' => [], 'protocol' => 'certbot', 'config_dir' => '/etc/letsencrypt', 'archive_dir' => '/etc/letsencrypt/archive'];

$certbot = $fieldsFor->invoke(null, 'letsencrypt', 'certbot', $defaults, 'password');
leWizardCheck($certbot === [], 'certbot local has no auth fields');

$sshPassword = $fieldsFor->invoke(null, 'letsencrypt', 'ssh', $defaults, 'password');
leWizardCheck($sshPassword === ['host', 'port', 'username', 'password', 'fingerprint'], 'ssh password fields');

$sshKey = $fieldsFor->invoke(null, 'letsencrypt', 'ssh', $defaults, 'key');
leWizardCheck($sshKey === ['host', 'port', 'username', 'private_key', 'passphrase', 'fingerprint'], 'ssh key fields');

$sentry = $fieldsFor->invoke(null, 'letsencrypt', 'sentry', $defaults, 'password');
leWizardCheck($sentry === ['inventory_token', 'control_token'], 'sentry token fields');

$view = file_get_contents(dirname(__DIR__) . '/setup/view.php');
leWizardCheck(str_contains($view, 'connection-protocol') && str_contains($view, 'wizard_protocol_switch_hint'), 'protocol switch has select and fallback links');
leWizardCheck(!str_contains($view, '<script>'), 'setup view has no blocked inline script');
leWizardCheck(str_contains($view, 'fingerprint_confirmed'), 'fingerprint confirmation checkbox');
leWizardCheck(str_contains($view, 'ssh-auth-method'), 'ssh auth method select');
$wizardJs = file_get_contents(dirname(__DIR__) . '/public/ui/connection-wizard.js');
leWizardCheck(str_contains($wizardJs, 'connection-protocol') && str_contains($wizardJs, 'protocol'), 'external wizard JS switches protocol via GET');
$front = file_get_contents(dirname(__DIR__) . '/src/Core/FrontController.php');
leWizardCheck(str_contains($front, 'connection-wizard.js'), 'shell loads connection-wizard.js on setup');

$runner = file_get_contents(dirname(__DIR__, 2) . '/sdk/php/src/Host/host_runner.py');
leWizardCheck(str_contains($runner, 'args == ["--version"]'), 'host_runner allows certbot --version');
leWizardCheck(str_contains($runner, '/bin/bash -c') && str_contains($runner, '/usr/bin/certbot') && str_contains($runner, 'SMF_CERTBOT_NOT_FOUND') && str_contains($runner, 'timeout '), 'remote certbot resolves binaries with timeout');
leWizardCheck(str_contains($runner, 'set_combine_stderr') && str_contains($runner, 'ssh_unreachable'), 'host_runner avoids channel deadlock and maps unreachable');
$wizard = file_get_contents(dirname(__DIR__) . '/src/Core/ConnectionWizard.php');
leWizardCheck(str_contains($wizard, 'fingerprint_probed') && str_contains($wizard, "error=' . \$errorCode"), 'wizard keeps probed fingerprint and shows host error codes');
leWizardCheck(str_contains($wizard, "'ssh_timeout' => 'pve_ssh_timeout'"), 'wizard maps ssh_timeout distinctly');
leWizardCheck(str_contains($wizard, "\$_GET['protocol']") && str_contains($wizard, '$switchedViaGet'), 'wizard honors GET protocol switch');

$keys = [
    'wizard_protocol_switch_hint',
    'wizard_letsencrypt_protocol_help',
    'wizard_letsencrypt_ssh_help',
    'wizard_letsencrypt_ssh_username',
    'wizard_letsencrypt_ssh_password',
    'wizard_letsencrypt_probe_ssh',
    'wizard_letsencrypt_fingerprint_confirm',
    'wizard_letsencrypt_fingerprint_required',
    'wizard_letsencrypt_fingerprint_confirm_required',
    'wizard_letsencrypt_certbot_missing',
    'wizard_letsencrypt_certbot_failed',
    'wizard_letsencrypt_local_certbot_missing',
];
foreach (['de', 'en'] as $language) {
    LanguageManager::getInstance()->setLanguage($language);
    foreach ($keys as $key) {
        $text = \Smf\WebUi\Core\t($key);
        leWizardCheck(trim($text) !== '' && $text !== $key, $language . ':' . $key);
    }
}

echo "Let's Encrypt connection wizard contracts passed.\n";
