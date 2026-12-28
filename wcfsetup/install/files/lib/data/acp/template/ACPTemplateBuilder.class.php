<?php

namespace wcf\data\acp\template;

use wcf\data\DatabaseObjectBuilder;

/**
 * Builder for creating, updating and deleting ACP templates.
 *
 * Writes the database row only, the template file is managed by the package
 * system.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<ACPTemplate>
 */
final class ACPTemplateBuilder extends DatabaseObjectBuilder
{
    public function setPackageID(int $packageID): static
    {
        $this->properties['packageID'] = $packageID;

        return $this;
    }

    public function setTemplateName(string $templateName): static
    {
        $this->properties['templateName'] = $templateName;

        return $this;
    }

    /**
     * @param string $application abbreviation of the application, for example `wcf`
     */
    public function setApplication(string $application): static
    {
        $this->properties['application'] = $application;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['packageID', 'templateName', 'application'];
    }
}
