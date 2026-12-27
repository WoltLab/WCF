<?php

namespace wcf\system\endpoint\controller\core\cronjobs\logs;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\data\cronjob\log\CronjobLogBuilder;
use wcf\system\endpoint\DeleteRequest;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\WCF;

/**
 * Clears the cronjob log.
 *
 * @author      Marcel Werk
 * @copyright   2001-2024 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 */
#[DeleteRequest('/core/cronjobs/logs')]
#[RequiresAcpAuthentication]
final class ClearLogs implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        WCF::getSession()->checkPermissions(['admin.management.canManageCronjob']);

        CronjobLogBuilder::clearAll();

        return new JsonResponse([]);
    }
}
