<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * @deprecated since WebUI 5.0.2 – use {@see \Smf\WebUi\Modules\Ovh\OvhWorkspace}
 * Compatibility alias while modules absorb Core workspace classes (N4).
 */
class_exists(\Smf\WebUi\Modules\Ovh\OvhWorkspace::class, true);
class_alias(\Smf\WebUi\Modules\Ovh\OvhWorkspace::class, __NAMESPACE__ . '\\OvhWorkspace');
