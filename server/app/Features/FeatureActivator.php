<?php

declare(strict_types=1);

namespace App\Features;

use Illuminate\Container\Container;
use Nwidart\Modules\Activators\FileActivator;
use Nwidart\Modules\Module;

/**
 * The module loader's switch file (modules_statuses.json), with one rule more: a module the feature registry refuses is off.
 *
 * FeatureRegistry reads the feature.json of every module the file switches on and puts into failed() the ones it cannot trust: a broken manifest, a requirement
 * that is not installed or not valid, a dependency cycle, a duplicate slug, a catalogue name that came from another folder, a content that no longer matches its
 * signature. The registry leaves such a feature out of every answer it gives, but the loader only read the switch file, so the provider of a module the
 * platform had just refused still ran: its routes, listeners, migrations and translations were registered by code nothing else would admit was installed.
 * Every question the loader asks about a module's status goes through hasStatus() (the providers and aliases it starts, the migration paths, allEnabled()),
 * so this is the one place that says it.
 *
 * It costs no boot time: with no module on, the registry is never asked; with modules on, the registry is the one FeatureRegistry::make() shares while the
 * application boots (the route and screen providers that ask next get the scan this one already made, where each of them used to scan for itself).
 */
class FeatureActivator extends FileActivator
{
    /** @var array<string,string>|null module folder => why the registry refused it; asked once per activator (the loader's statuses are read once as well) */
    private ?array $refused = null;

    public function __construct(Container $app, private readonly ?FeatureRegistry $registry = null)
    {
        parent::__construct($app);
    }

    public function hasStatus(Module|string $module, bool $status): bool
    {
        $name = $module instanceof Module ? $module->getName() : $module;

        if (parent::hasStatus($name, true) && isset($this->refused()[$name])) {
            return $status === false;
        }

        return parent::hasStatus($name, $status);
    }

    /** @return array<string,string> */
    private function refused(): array
    {
        return $this->refused ??= ($this->registry ?? FeatureRegistry::make())->failed();
    }
}
