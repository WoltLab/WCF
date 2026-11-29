<?php

namespace wcf\data\event\listener;

use wcf\data\DatabaseObjectBuilder;

/**
 * Builder for creating and updating event listeners.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<EventListener>
 */
final class EventListenerBuilder extends DatabaseObjectBuilder
{
    public function setPackageID(int $packageID): static
    {
        $this->properties['packageID'] = $packageID;

        return $this;
    }

    public function setListenerName(string $listenerName): static
    {
        $this->properties['listenerName'] = $listenerName;

        return $this;
    }

    /**
     * @param 'admin'|'user'|'all' $environment
     */
    public function setEnvironment(string $environment): static
    {
        $this->properties['environment'] = $environment;

        return $this;
    }

    public function setEventClassName(string $eventClassName): static
    {
        $this->properties['eventClassName'] = $eventClassName;

        return $this;
    }

    /**
     * @param string $eventName comma separated list of event names
     */
    public function setEventName(string $eventName): static
    {
        $this->properties['eventName'] = $eventName;

        return $this;
    }

    public function setListenerClassName(string $listenerClassName): static
    {
        $this->properties['listenerClassName'] = $listenerClassName;

        return $this;
    }

    public function setInherit(bool $inherit): static
    {
        $this->properties['inherit'] = $inherit ? 1 : 0;

        return $this;
    }

    public function setNiceValue(int $niceValue): static
    {
        $this->properties['niceValue'] = $niceValue;

        return $this;
    }

    /**
     * @param string $options comma separated list of options
     */
    public function setOptions(string $options): static
    {
        $this->properties['options'] = $options;

        return $this;
    }

    /**
     * @param string $permissions comma separated list of user group permissions
     */
    public function setPermissions(string $permissions): static
    {
        $this->properties['permissions'] = $permissions;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['packageID', 'listenerName', 'eventClassName', 'eventName', 'listenerClassName'];
    }
}
