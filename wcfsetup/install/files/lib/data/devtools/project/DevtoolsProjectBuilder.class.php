<?php

namespace wcf\data\devtools\project;

use wcf\data\DatabaseObjectBuilder;

/**
 * Builder for creating, updating and deleting devtools projects.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<DevtoolsProject>
 */
final class DevtoolsProjectBuilder extends DatabaseObjectBuilder
{
    public function setName(string $name): static
    {
        $this->properties['name'] = $name;

        return $this;
    }

    /**
     * Sets the absolute path of the project, must end with a slash.
     */
    public function setPath(string $path): static
    {
        $this->properties['path'] = $path;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['name', 'path'];
    }
}
