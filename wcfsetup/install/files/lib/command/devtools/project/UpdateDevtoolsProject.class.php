<?php

namespace wcf\command\devtools\project;

use wcf\data\devtools\project\DevtoolsProject;
use wcf\data\devtools\project\DevtoolsProjectBuilder;

/**
 * Updates a devtools project.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UpdateDevtoolsProject
{
    public function __construct(
        private readonly DevtoolsProjectBuilder $builder,
    ) {}

    public function __invoke(): DevtoolsProject
    {
        return $this->builder->update();
    }
}
