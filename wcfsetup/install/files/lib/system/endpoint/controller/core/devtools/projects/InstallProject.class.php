<?php

namespace wcf\system\endpoint\controller\core\devtools\projects;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\command\package\installation\queue\CreatePackageInstallationQueue;
use wcf\data\devtools\project\DevtoolsProject;
use wcf\data\package\installation\queue\PackageInstallationQueue;
use wcf\data\package\installation\queue\PackageInstallationQueueBuilder;
use wcf\http\Helper;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\exception\UserInputException;
use wcf\system\WCF;

/**
 * Prepares the installation of a package that is only available as a devtools project.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[PostRequest('/core/devtools/projects/{id:\d+}/install')]
#[RequiresAcpAuthentication]
final class InstallProject implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $this->assertProjectCanBeManaged();

        $project = Helper::fetchObjectFromRequestParameter($variables['id'], DevtoolsProject::class);
        $this->assertProjectCanBeInstalled($project);

        $packageArchive = $project->getPackageArchive();

        $queue = new CreatePackageInstallationQueue(
            PackageInstallationQueueBuilder::forCreate()
                ->setProcessNo(PackageInstallationQueue::getNewProcessNo())
                ->setUserID(WCF::getUser()->userID)
                ->setPackage($packageArchive->getPackageInfo('name'))
                ->setPackageName($packageArchive->getLocalizedPackageInfo('packageName'))
                ->setAction('install')
                ->setIsApplication($packageArchive->getPackageInfo('isApplication') === 1)
        )();

        return new JsonResponse([
            'queueID' => $queue->queueID,
        ]);
    }

    private function assertProjectCanBeManaged(): void
    {
        if (\ENABLE_DEVELOPER_TOOLS === 0 || !WCF::getSession()->hasPermission('admin.configuration.package.canInstallPackage')) {
            throw new PermissionDeniedException();
        }
    }

    private function assertProjectCanBeInstalled(DevtoolsProject $project): void
    {
        if ($project->validate(pathOnly: true) !== '') {
            throw new UserInputException('projectID', 'invalidPath');
        }

        $packageArchive = $project->getPackageArchive();
        if ($project->hasFailedPackageXmlValidation()) {
            throw new UserInputException('projectID', 'invalidPackage');
        }

        if ($project->getPackage() !== null) {
            throw new UserInputException('projectID', 'alreadyInstalled');
        }

        if ($packageArchive->getOpenRequirements() !== []) {
            throw new UserInputException('projectID', 'openRequirements');
        }
    }
}
