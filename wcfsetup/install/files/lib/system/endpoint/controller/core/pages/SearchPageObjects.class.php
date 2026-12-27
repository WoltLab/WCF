<?php

namespace wcf\system\endpoint\controller\core\pages;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\data\page\Page;
use wcf\http\Helper;
use wcf\system\endpoint\GetRequest;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\exception\IllegalLinkException;
use wcf\system\page\handler\ILookupPageHandler;
use wcf\system\WCF;

/**
 * Searches for the objects that can be displayed by a page, for example the
 * users for the user profile page.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[GetRequest('/core/pages/{id:\d+}/objects')]
#[RequiresAcpAuthentication]
final class SearchPageObjects implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        WCF::getSession()->checkPermissions(['admin.general.canUseAcp']);

        $page = Helper::fetchObjectFromRequestParameter($variables['id'], Page::class);
        $parameters = Helper::mapApiParameters($request, SearchPageObjectsParameters::class);

        $handler = $page->getHandler();
        if (!($handler instanceof ILookupPageHandler)) {
            throw new IllegalLinkException();
        }

        return new JsonResponse($handler->lookup($parameters->query));
    }
}

/** @internal */
final class SearchPageObjectsParameters
{
    public function __construct(
        /** @var non-empty-string */
        public readonly string $query,
    ) {}
}
