<?php

namespace wcf\system\endpoint\controller\core\devtools\missingLanguageItems;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\command\devtools\missing\language\item\DeleteDevtoolsMissingLanguageItem;
use wcf\data\devtools\missing\language\item\DevtoolsMissingLanguageItem;
use wcf\http\Helper;
use wcf\system\endpoint\DeleteRequest;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\WCF;

/**
 * Deletes the missing language item log entry with the given ID.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[DeleteRequest('/core/devtools/missing-language-items/{id:\d+}')]
#[RequiresAcpAuthentication]
final class DeleteMissingLanguageItem implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $logEntry = Helper::fetchObjectFromRequestParameter($variables['id'], DevtoolsMissingLanguageItem::class);

        $this->assertLogCanBeManaged();

        new DeleteDevtoolsMissingLanguageItem($logEntry)();

        return new JsonResponse([]);
    }

    private function assertLogCanBeManaged(): void
    {
        if (\ENABLE_DEVELOPER_TOOLS === 0 || !WCF::getSession()->hasPermission('admin.configuration.package.canInstallPackage')) {
            throw new PermissionDeniedException();
        }
    }
}
