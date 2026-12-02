<?php

namespace wcf\acp\action;

use CuyZ\Valinor\Mapper\MappingError;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use wcf\data\user\group\option\UserGroupOption;
use wcf\data\user\group\option\UserGroupOptionAction;
use wcf\data\user\group\UserGroup;
use wcf\data\user\User;
use wcf\http\Helper;
use wcf\system\exception\IllegalLinkException;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\form\builder\field\user\group\option\UserGroupOptionValuesFormField;
use wcf\system\form\builder\Psr15DialogForm;
use wcf\system\user\group\permission\UserPermissionListView;
use wcf\system\user\group\permission\UserPermissionValueFormatter;
use wcf\system\WCF;

/**
 * Edits the values of a user group option for the groups of a user.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UserPermissionEditAction implements RequestHandlerInterface
{
    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (
            !WCF::getSession()->hasPermission('admin.user.canEditUser')
            || !WCF::getSession()->hasPermission('admin.user.canEditGroup')
        ) {
            throw new PermissionDeniedException();
        }

        try {
            $parameters = Helper::mapQueryParameters(
                $request->getQueryParams(),
                <<<'EOT'
                    array {
                        id: positive-int,
                        optionID: positive-int
                    }
                    EOT
            );
        } catch (MappingError) {
            throw new IllegalLinkException();
        }

        $user = Helper::fetchObjectFromRequestParameter($parameters['id'], User::class);
        if (!$user->canEdit()) {
            throw new PermissionDeniedException();
        }

        $listView = new UserPermissionListView($user);
        $option = $listView->getOption($parameters['optionID']);
        if ($option === null) {
            throw new IllegalLinkException();
        }
        if (!$listView->canEdit($option)) {
            throw new PermissionDeniedException();
        }

        $form = $this->getForm($listView, $option);

        if ($request->getMethod() === 'GET') {
            return $form->toResponse();
        } elseif ($request->getMethod() === 'POST') {
            $response = $form->validateRequest($request);
            if ($response !== null) {
                return $response;
            }

            $field = $form->getNodeById('values');
            \assert($field instanceof UserGroupOptionValuesFormField);

            new UserGroupOptionAction([$option], 'updateValues', [
                'values' => $field->getValue(),
            ])->executeAction();

            return new JsonResponse([
                'result' => [
                    'items' => $this->renderItems($user, $option),
                ],
            ]);
        } else {
            throw new \LogicException('Unreachable');
        }
    }

    private function getForm(UserPermissionListView $listView, UserGroupOption $option): Psr15DialogForm
    {
        $editableGroups = $listView->getEditableGroups($option);

        $values = \array_map(
            static fn(UserGroup $group) => $group->getGroupOption($option->optionName) ?? $option->defaultValue,
            $editableGroups
        );

        $formatter = new UserPermissionValueFormatter();
        $readOnlyGroups = [];
        foreach ($listView->getGroups() as $groupID => $group) {
            if (isset($editableGroups[$groupID])) {
                continue;
            }

            $readOnlyGroups[$groupID] = [
                'group' => $group,
                'value' => $formatter->format($option, $group->getGroupOption($option->optionName)),
            ];
        }

        $form = new Psr15DialogForm(
            static::class,
            WCF::getLanguage()->get('wcf.acp.group.option.' . $option->optionName)
        );
        $form->appendChild(
            UserGroupOptionValuesFormField::create('values')
                ->option($option)
                ->editableGroups($editableGroups)
                ->readOnlyGroups($readOnlyGroups)
                ->description('wcf.acp.user.permission.edit.description')
                ->value($values)
        );
        $form->build();

        return $form;
    }

    /**
     * Renders the list items of the edited option and of the options that
     * depend on it, because their effective value might have changed too.
     *
     * @return array<int, string>
     */
    private function renderItems(User $user, UserGroupOption $option): array
    {
        // Use a new instance to read the updated permissions.
        $listView = new UserPermissionListView($user);

        $items = [];
        foreach ($listView->getAffectedOptions($option) as $affectedOption) {
            $items[$affectedOption->optionID] = $listView->renderItem($affectedOption);
        }

        return $items;
    }
}
