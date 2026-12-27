<?php

namespace wcf\system\endpoint\controller\core\packages;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\exception\UserInputException;
use wcf\system\package\PackageUpdateDispatcher;
use wcf\system\WCF;

/**
 * Refreshes the lists of the packages that are available on the package servers.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[PostRequest('/core/packages/refresh')]
#[RequiresAcpAuthentication]
final class RefreshPackageDatabase implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $this->assertPackageDatabaseCanBeRefreshed();

        PackageUpdateDispatcher::getInstance()->refreshPackageDatabase();

        return new JsonResponse([]);
    }

    private function assertPackageDatabaseCanBeRefreshed(): void
    {
        WCF::getSession()->checkPermissions(['admin.configuration.package.canInstallPackage']);

        if (\ENABLE_BENCHMARK !== 0) {
            throw new UserInputException(
                'benchmark',
                WCF::getLanguage()->getDynamicVariable('wcf.acp.package.searchForUpdates.benchmark')
            );
        }
    }
}
