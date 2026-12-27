<?php

namespace wcf\system\endpoint\controller\core\users\options;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\data\user\option\UserOption;
use wcf\http\Helper;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\WCF;

/**
 * Disables the user option with the given ID.
 *
 * @author      Marcel Werk
 * @copyright   2001-2024 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 */
#[PostRequest('/core/users/options/{id:\d+}/disable')]
#[RequiresAcpAuthentication]
final class DisableOption implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $option = Helper::fetchObjectFromRequestParameter($variables['id'], UserOption::class);

        $this->assertOptionCanBeDisabled();

        if ($option->isDisabled === 0) {
            new \wcf\command\user\option\DisableOption($option)();
        }

        return new JsonResponse([]);
    }

    private function assertOptionCanBeDisabled(): void
    {
        WCF::getSession()->checkPermissions(['admin.user.canManageUserOption']);
    }
}
