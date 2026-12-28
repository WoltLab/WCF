<?php

namespace wcf\command\devtools\project;

use wcf\data\devtools\project\DevtoolsProject;
use wcf\data\devtools\project\DevtoolsProjectBuilder;
use wcf\data\devtools\project\DevtoolsProjectList;
use wcf\util\DirectoryUtil;
use wcf\util\FileUtil;

/**
 * Creates a devtools project for every package that is located directly inside
 * the given directory and does not belong to a project yet.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ImportDevtoolsProjects
{
    /**
     * @param string $path must be an existing directory
     */
    public function __construct(
        private readonly string $path,
    ) {}

    /**
     * @return list<DevtoolsProject> the created projects
     */
    public function __invoke(): array
    {
        $path = FileUtil::addTrailingSlash(FileUtil::unifyDirSeparator($this->path));
        $knownPaths = $this->getKnownPaths();

        $projects = [];
        foreach (DirectoryUtil::getInstance($path, false)->getFiles() as $directory) {
            $projectPath = $path . $directory . '/';
            if (
                DevtoolsProject::validatePath($projectPath) !== ''
                || \in_array($projectPath, $knownPaths, true)
            ) {
                continue;
            }

            $projects[] = new CreateDevtoolsProject(
                DevtoolsProjectBuilder::forCreate()
                    ->setName($this->getUniqueName($directory))
                    ->setPath($projectPath)
            )();
        }

        return $projects;
    }

    /**
     * @return list<?string>
     */
    private function getKnownPaths(): array
    {
        $projectList = new DevtoolsProjectList();
        $projectList->readObjects();

        return \array_values(\array_map(
            static fn (DevtoolsProject $project) => $project->path,
            $projectList->getObjects()
        ));
    }

    private function getUniqueName(string $directory): string
    {
        $name = $directory;
        $iteration = 1;
        while ($this->isNameInUse($name)) {
            $name = $directory . ' (' . ($iteration++) . ')';
        }

        return $name;
    }

    /**
     * The database decides whether two names are equal, because the collation
     * of the unique index ignores differences in case and accents.
     */
    private function isNameInUse(string $name): bool
    {
        $projectList = new DevtoolsProjectList();
        $projectList->getConditionBuilder()->add('name = ?', [$name]);

        return $projectList->countObjects() > 0;
    }
}
