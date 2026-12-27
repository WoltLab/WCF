<?php

namespace wcf\system\endpoint\controller\core\pages;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\command\page\ResetPageBoxOrder;
use wcf\data\page\Page;
use wcf\http\Helper;
use wcf\system\endpoint\DeleteRequest;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\WCF;

/**
 * Removes the custom show order of the boxes on a page.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[DeleteRequest('/core/pages/{id:\d+}/box-order')]
#[RequiresAcpAuthentication]
final class ResetBoxOrder implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        WCF::getSession()->checkPermissions(['admin.content.cms.canManagePage']);

        $page = Helper::fetchObjectFromRequestParameter($variables['id'], Page::class);

        new ResetPageBoxOrder($page)();

        return new JsonResponse([]);
    }
}
