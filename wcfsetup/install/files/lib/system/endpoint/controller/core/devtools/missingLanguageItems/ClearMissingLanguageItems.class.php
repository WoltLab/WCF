<?php

namespace wcf\system\endpoint\controller\core\devtools\missingLanguageItems;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\command\devtools\missing\language\item\ClearDevtoolsMissingLanguageItems;
use wcf\system\endpoint\DeleteRequest;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\WCF;

/**
 * Deletes all missing language item log entries.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[DeleteRequest('/core/devtools/missing-language-items')]
#[RequiresAcpAuthentication]
final class ClearMissingLanguageItems implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $this->assertLogCanBeManaged();

        new ClearDevtoolsMissingLanguageItems()();

        return new JsonResponse([]);
    }

    private function assertLogCanBeManaged(): void
    {
        if (\ENABLE_DEVELOPER_TOOLS === 0 || !WCF::getSession()->hasPermission('admin.configuration.package.canInstallPackage')) {
            throw new PermissionDeniedException();
        }
    }
}
