<?php

namespace wcf\system\endpoint\controller\core\devtools\projects;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\command\devtools\project\DeleteDevtoolsProject;
use wcf\data\devtools\project\DevtoolsProject;
use wcf\http\Helper;
use wcf\system\endpoint\DeleteRequest;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\WCF;

/**
 * Deletes the devtools project with the given ID.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[DeleteRequest('/core/devtools/projects/{id:\d+}')]
#[RequiresAcpAuthentication]
final class DeleteProject implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $this->assertProjectCanBeManaged();

        $project = Helper::fetchObjectFromRequestParameter($variables['id'], DevtoolsProject::class);

        new DeleteDevtoolsProject($project)();

        return new JsonResponse([]);
    }

    private function assertProjectCanBeManaged(): void
    {
        if (\ENABLE_DEVELOPER_TOOLS === 0 || !WCF::getSession()->hasPermission('admin.configuration.package.canInstallPackage')) {
            throw new PermissionDeniedException();
        }
    }
}
