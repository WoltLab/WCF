<?php

namespace wcf\system\endpoint\controller\core\users\ranks;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\command\user\rank\DeleteUserRank as DeleteUserRankCommand;
use wcf\data\user\rank\UserRank;
use wcf\http\Helper;
use wcf\system\endpoint\DeleteRequest;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\WCF;

/**
 * Deletes the user rank with the given ID.
 *
 * @author      Marcel Werk
 * @copyright   2001-2024 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.1
 */
#[DeleteRequest('/core/users/ranks/{id:\d+}')]
#[RequiresAcpAuthentication]
final class DeleteUserRank implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        WCF::getSession()->checkPermissions(['admin.user.rank.canManageRank']);

        $rank = Helper::fetchObjectFromRequestParameter($variables['id'], UserRank::class);

        new DeleteUserRankCommand($rank)();

        return new JsonResponse([]);
    }
}
