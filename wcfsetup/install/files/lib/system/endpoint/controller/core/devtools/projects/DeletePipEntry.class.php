<?php

namespace wcf\system\endpoint\controller\core\devtools\projects;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\data\devtools\project\DevtoolsProject;
use wcf\data\package\installation\plugin\PackageInstallationPlugin;
use wcf\http\Helper;
use wcf\system\devtools\pip\DevtoolsPip;
use wcf\system\devtools\pip\IGuiPackageInstallationPlugin;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\exception\UserInputException;
use wcf\system\WCF;

/**
 * Deletes an entry of a package installation plugin from the installation and
 * from the XML file of the devtools project.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[PostRequest('/core/devtools/projects/{id:\d+}/delete-pip-entry')]
#[RequiresAcpAuthentication]
final class DeletePipEntry implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $this->assertProjectCanBeManaged();

        $project = Helper::fetchObjectFromRequestParameter($variables['id'], DevtoolsProject::class);
        $parameters = Helper::mapApiParameters($request, DeletePipEntryParameters::class);

        if ($project->validate() !== '') {
            throw new UserInputException('projectID');
        }

        $pip = $this->getPip($project, $parameters);
        if (!$pip->getEntryList()->hasEntry($parameters->identifier)) {
            throw new UserInputException('identifier');
        }

        if ($parameters->addDeleteInstruction && !$pip->supportsDeleteInstruction()) {
            throw new UserInputException('addDeleteInstruction');
        }

        $pip->deleteEntry($parameters->identifier, $parameters->addDeleteInstruction);

        return new JsonResponse([]);
    }

    private function assertProjectCanBeManaged(): void
    {
        if (\ENABLE_DEVELOPER_TOOLS === 0 || !WCF::getSession()->hasPermission('admin.configuration.package.canInstallPackage')) {
            throw new PermissionDeniedException();
        }
    }

    private function getPip(DevtoolsProject $project, DeletePipEntryParameters $parameters): IGuiPackageInstallationPlugin
    {
        $packageInstallationPlugin = new PackageInstallationPlugin($parameters->pluginName);
        if ($packageInstallationPlugin->isNil()) {
            throw new UserInputException('pluginName');
        }

        $devtoolsPip = new DevtoolsPip($packageInstallationPlugin);
        $devtoolsPip->setProject($project);
        if (!$devtoolsPip->supportsGui()) {
            throw new UserInputException('pluginName');
        }

        $pip = $devtoolsPip->getPip();
        \assert($pip instanceof IGuiPackageInstallationPlugin);

        if ($parameters->entryType !== null) {
            try {
                $pip->setEntryType($parameters->entryType);
            } catch (\InvalidArgumentException) {
                throw new UserInputException('entryType');
            }
        } elseif ($pip->getEntryTypes() !== []) {
            throw new UserInputException('entryType');
        }

        return $pip;
    }
}

/** @internal */
final class DeletePipEntryParameters
{
    public function __construct(
        /** @var non-empty-string */
        public readonly string $pluginName,

        /** @var non-empty-string */
        public readonly string $identifier,

        /** @var non-empty-string|null */
        public readonly ?string $entryType = null,
        public readonly bool $addDeleteInstruction = false,
    ) {}
}
