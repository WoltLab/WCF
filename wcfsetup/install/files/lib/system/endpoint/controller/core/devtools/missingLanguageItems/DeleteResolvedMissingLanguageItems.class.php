<?php

namespace wcf\system\endpoint\controller\core\devtools\missingLanguageItems;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\command\devtools\missing\language\item\DeleteResolvedDevtoolsMissingLanguageItems;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\WCF;

/**
 * Deletes the missing language item log entries whose language item exists by now.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[PostRequest('/core/devtools/missing-language-items/delete-resolved')]
#[RequiresAcpAuthentication]
final class DeleteResolvedMissingLanguageItems implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $this->assertLogCanBeManaged();

        new DeleteResolvedDevtoolsMissingLanguageItems()();

        return new JsonResponse([]);
    }

    private function assertLogCanBeManaged(): void
    {
        if (\ENABLE_DEVELOPER_TOOLS === 0 || !WCF::getSession()->hasPermission('admin.configuration.package.canInstallPackage')) {
            throw new PermissionDeniedException();
        }
    }
}
