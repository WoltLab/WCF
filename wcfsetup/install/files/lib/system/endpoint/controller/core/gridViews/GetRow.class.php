<?php

namespace wcf\system\endpoint\controller\core\gridViews;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\http\Helper;
use wcf\system\endpoint\GetRequest;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\exception\UserInputException;
use wcf\system\gridView\AbstractGridView;

/**
 * Retrieves the HTML code for the rendering of a grid view row.
 *
 * @author      Marcel Werk
 * @copyright   2001-2024 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 */
#[GetRequest('/core/grid-views/row')]
final class GetRow implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $parameters = Helper::mapApiParameters($request, GetRowParameters::class);

        if (
            !\is_subclass_of($parameters->gridView, AbstractGridView::class)
            || !new \ReflectionClass($parameters->gridView)->isInstantiable()
        ) {
            throw new UserInputException('gridView', 'invalid');
        }

        RequiresAcpAuthentication::enforce($parameters->gridView);

        $view = Helper::mapQueryParametersToConstructor(
            $parameters->gridViewParameters,
            $parameters->gridView
        );
        // @phpstan-ignore function.alreadyNarrowedType, instanceof.alwaysTrue
        \assert($view instanceof AbstractGridView);

        if (!$view->isAccessible()) {
            throw new PermissionDeniedException();
        }

        if ($parameters->filters !== []) {
            $view->setActiveFilters($parameters->filters);
        }

        if ($parameters->columns !== []) {
            $view->setVisibleColumnIDs($parameters->columns);
        }

        $view->setObjectIDFilter($parameters->objectID);

        return new JsonResponse([
            'template' => $view->renderRows(),
        ]);
    }
}

/** @internal */
final class GetRowParameters
{
    public function __construct(
        /** @var non-empty-string */
        public readonly string $gridView,
        public readonly string|int $objectID,
        /** @var string[] */
        public readonly array $filters,
        /** @var array<string, string|string[]> */
        public readonly array $gridViewParameters,
        /** @var list<string> */
        public readonly array $columns = [],
    ) {}
}
