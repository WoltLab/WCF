<?php

namespace wcf\action;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use wcf\data\DatabaseObject;
use wcf\data\DatabaseObjectList;
use wcf\http\Helper;
use wcf\system\exception\IllegalLinkException;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\exception\UserInputException;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\Psr15DialogForm;
use wcf\system\gridView\AbstractGridView;
use wcf\system\WCF;

/**
 * Handles the filter dialog of grid views.
 *
 * @author      Marcel Werk
 * @copyright   2001-2024 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 */
final class GridViewFilterAction implements RequestHandlerInterface
{
    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /**
         * @var array{
         *  gridView:string,
         *  filters: string[],
         *  gridViewParameters: array<string, string|string[]>
         * } $parameters
         */
        $parameters = Helper::mapQueryParameters(
            $request->getQueryParams(),
            <<<'EOT'
                array {
                    gridView: string,
                    filters: string[],
                    gridViewParameters: array<string, string|string[]>
                }
                EOT
        );

        if (
            !\is_subclass_of($parameters['gridView'], AbstractGridView::class)
            || !new \ReflectionClass($parameters['gridView'])->isInstantiable()
        ) {
            throw new UserInputException('gridView', 'invalid');
        }

        /** @var AbstractGridView<DatabaseObject, DatabaseObjectList<DatabaseObject>> $view */
        $view = Helper::mapQueryParametersToConstructor(
            $parameters['gridViewParameters'],
            $parameters['gridView']
        );

        if (!$view->isAccessible()) {
            throw new PermissionDeniedException();
        }

        if (!$view->isFilterable()) {
            throw new IllegalLinkException();
        }

        $form = $this->getForm($view, $request->getMethod() === 'GET' ? $parameters['filters'] : []);

        if ($request->getMethod() === 'GET') {
            return $form->toResponse();
        } elseif ($request->getMethod() === 'POST') {
            $response = $form->validateRequest($request);
            if ($response !== null) {
                return $response;
            }

            $rawData = $form->getData();
            $data = $rawData['data'];

            foreach ($view->getAvailableFilters() as $filter) {
                if (!isset($rawData[$filter->getFormDataId()])) {
                    continue;
                }

                $data[$filter->getId()] = $filter->serializeValue($rawData[$filter->getFormDataId()]);
            }

            foreach ($data as $key => $value) {
                if ($value === '' || $value === null || $value === 0) {
                    unset($data[$key]);
                }
            }

            return new JsonResponse([
                'result' => $data
            ]);
        } else {
            throw new \LogicException('Unreachable');
        }
    }

    /**
     * @param AbstractGridView<DatabaseObject, DatabaseObjectList<DatabaseObject>> $gridView
     * @param array<string, mixed> $values
     */
    private function getForm(AbstractGridView $gridView, array $values): Psr15DialogForm
    {
        $form = new Psr15DialogForm(
            static::class,
            WCF::getLanguage()->get('wcf.global.filter')
        );

        foreach ($gridView->getAvailableFilterGroups() as $group) {
            $container = FormContainer::create($group->label === null ? 'container' : 'filterGroup_' . $group->id);
            $container->addClass('gridView__filter__list');
            if ($group->label !== null) {
                $container->label($group->label);
            }
            $form->appendChild($container);

            foreach ($group->filters as $filter) {
                $formField = $filter->getFormField();

                if (isset($values[$filter->getId()])) {
                    $value = $filter->unserializeValue($values[$filter->getId()]);
                    $formField->value($value);
                }

                $formField->addClass('gridView__filter__item');
                $container->appendChild($formField);
            }
        }

        $form->markRequiredFields(false);
        $form->build();

        return $form;
    }
}
