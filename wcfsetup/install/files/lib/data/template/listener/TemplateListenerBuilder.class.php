<?php

namespace wcf\data\template\listener;

use wcf\data\DatabaseObjectBuilder;

/**
 * Builder for creating and updating template listeners.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<TemplateListener>
 */
final class TemplateListenerBuilder extends DatabaseObjectBuilder
{
    public function setPackageID(int $packageID): static
    {
        $this->properties['packageID'] = $packageID;

        return $this;
    }

    public function setName(string $name): static
    {
        $this->properties['name'] = $name;

        return $this;
    }

    /**
     * @param 'admin'|'user' $environment
     */
    public function setEnvironment(string $environment): static
    {
        $this->properties['environment'] = $environment;

        return $this;
    }

    public function setTemplateName(string $templateName): static
    {
        $this->properties['templateName'] = $templateName;

        return $this;
    }

    public function setEventName(string $eventName): static
    {
        $this->properties['eventName'] = $eventName;

        return $this;
    }

    public function setTemplateCode(string $templateCode): static
    {
        $this->properties['templateCode'] = $templateCode;

        return $this;
    }

    /**
     * @param int<-128, 127> $niceValue
     */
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
        return ['packageID', 'name', 'templateName', 'eventName', 'templateCode'];
    }
}
