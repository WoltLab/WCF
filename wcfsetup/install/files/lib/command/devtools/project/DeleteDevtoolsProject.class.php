<?php

namespace wcf\command\devtools\project;

use wcf\data\devtools\project\DevtoolsProject;
use wcf\data\devtools\project\DevtoolsProjectBuilder;

/**
 * Deletes a devtools project, the files of the project are left untouched.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DeleteDevtoolsProject
{
    public function __construct(
        private readonly DevtoolsProject $project,
    ) {}

    public function __invoke(): void
    {
        DevtoolsProjectBuilder::delete($this->project);
    }
}
