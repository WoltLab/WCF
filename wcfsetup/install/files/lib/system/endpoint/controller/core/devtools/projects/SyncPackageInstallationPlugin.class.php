<?php

namespace wcf\system\endpoint\controller\core\devtools\projects;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\command\devtools\project\SyncPackageInstallationPlugin as SyncPackageInstallationPluginCommand;
use wcf\data\devtools\project\DevtoolsProject;
use wcf\data\package\installation\plugin\PackageInstallationPlugin;
use wcf\http\Helper;
use wcf\system\devtools\pip\DevtoolsPip;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\exception\UserInputException;
use wcf\system\WCF;

/**
 * Syncs a single target of a package installation plugin from a devtools project
 * into the installation.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[PostRequest('/core/devtools/projects/{id:\d+}/sync')]
#[RequiresAcpAuthentication]
final class SyncPackageInstallationPlugin implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $this->assertProjectCanBeManaged();

        $project = Helper::fetchObjectFromRequestParameter($variables['id'], DevtoolsProject::class);
        $parameters = Helper::mapApiParameters($request, SyncPackageInstallationPluginParameters::class);

        if ($project->validate() !== '') {
            throw new UserInputException('projectID');
        }

        $devtoolsPip = $this->getDevtoolsPip($project, $parameters);

        $start = \microtime(true);

        $invokeAgain = new SyncPackageInstallationPluginCommand(
            $project,
            $devtoolsPip,
            $parameters->target,
        )();

        return new JsonResponse([
            'invokeAgain' => $invokeAgain,
            'timeElapsed' => WCF::getLanguage()->getDynamicVariable(
                'wcf.acp.devtools.sync.status.success',
                ['timeElapsed' => \round(\microtime(true) - $start, 3)]
            ),
        ]);
    }

    private function assertProjectCanBeManaged(): void
    {
        if (\ENABLE_DEVELOPER_TOOLS === 0 || !WCF::getSession()->hasPermission('admin.configuration.package.canInstallPackage')) {
            throw new PermissionDeniedException();
        }
    }

    private function getDevtoolsPip(
        DevtoolsProject $project,
        SyncPackageInstallationPluginParameters $parameters
    ): DevtoolsPip {
        $packageInstallationPlugin = new PackageInstallationPlugin($parameters->pluginName);
        if ($packageInstallationPlugin->isNil()) {
            throw new UserInputException('pluginName');
        }

        $devtoolsPip = new DevtoolsPip($packageInstallationPlugin);
        if ($devtoolsPip->isUnsafe() && !$parameters->allowUnsafe) {
            throw new UserInputException('allowUnsafe');
        }

        if (!\in_array($parameters->target, $devtoolsPip->getTargets($project), true)) {
            throw new UserInputException('target');
        }

        return $devtoolsPip;
    }
}

/** @internal */
final class SyncPackageInstallationPluginParameters
{
    public function __construct(
        /** @var non-empty-string */
        public readonly string $pluginName,

        /** @var non-empty-string */
        public readonly string $target,
        public readonly bool $allowUnsafe = false,
    ) {}
}
