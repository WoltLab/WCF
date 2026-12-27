<?php

namespace wcf\system\endpoint\controller\core\contact\options;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\command\contact\option\DisableContactOption;
use wcf\data\contact\option\ContactOption;
use wcf\http\Helper;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\exception\IllegalLinkException;
use wcf\system\WCF;

/**
 * Disables the contact option with the given ID.
 *
 * @author Olaf Braun
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */
#[PostRequest("/core/contact/options/{id:\d+}/disable")]
#[RequiresAcpAuthentication]
final class DisableOption implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $this->assertOptionCanBeDisabled();

        $option = Helper::fetchObjectFromRequestParameter($variables['id'], ContactOption::class);

        if ($option->isDisabled === 0) {
            new DisableContactOption($option)();
        }

        return new JsonResponse([]);
    }

    private function assertOptionCanBeDisabled(): void
    {
        if (\MODULE_CONTACT_FORM === 0) {
            throw new IllegalLinkException();
        }

        WCF::getSession()->checkPermissions(["admin.contact.canManageContactForm"]);
    }
}
