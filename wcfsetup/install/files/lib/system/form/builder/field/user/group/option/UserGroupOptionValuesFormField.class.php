<?php

namespace wcf\system\form\builder\field\user\group\option;

use wcf\data\user\group\option\UserGroupOption;
use wcf\data\user\group\UserGroup;
use wcf\system\exception\UserInputException;
use wcf\system\form\builder\field\AbstractFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\option\user\group\IUserGroupGroupOptionType;
use wcf\system\option\user\group\IUserGroupOptionType;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Form field to edit the values of a single user group option for multiple
 * user groups at once.
 *
 * The form elements are provided by the option type of the user group option,
 * the values are stored per user group id.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UserGroupOptionValuesFormField extends AbstractFormField
{
    /**
     * @inheritDoc
     */
    protected $javaScriptDataHandlerModule = 'WoltLabSuite/Core/Form/Builder/Field/UserGroupOptionValues';

    /**
     * @inheritDoc
     */
    protected $templateName = 'userGroupOptionValuesFormField';

    private UserGroupOption $option;

    private IUserGroupOptionType $optionType;

    /**
     * @var array<int, UserGroup>
     */
    private array $editableGroups = [];

    /**
     * HTML representation of the values of the groups that cannot be edited.
     *
     * @var array<int, array{group: UserGroup, value: string}>
     */
    private array $readOnlyGroups = [];

    /**
     * Sets the user group option whose values are edited.
     */
    public function option(UserGroupOption $option): static
    {
        $className = 'wcf\system\option\user\group\\' . StringUtil::firstCharToUpperCase($option->optionType) . 'UserGroupOptionType';
        if (!\class_exists($className) || !\is_subclass_of($className, IUserGroupOptionType::class)) {
            throw new \InvalidArgumentException("Unable to find the option type for '{$option->optionType}'.");
        }

        $this->option = $option;
        $this->optionType = new $className();

        return $this;
    }

    /**
     * Sets the groups whose values can be edited.
     *
     * @param array<int, UserGroup> $groups
     */
    public function editableGroups(array $groups): static
    {
        $this->editableGroups = $groups;

        return $this;
    }

    /**
     * @return array<int, UserGroup>
     */
    public function getEditableGroups(): array
    {
        return $this->editableGroups;
    }

    /**
     * Sets the groups that are shown with their current value, but cannot be
     * edited. The values must be HTML-safe.
     *
     * @param array<int, array{group: UserGroup, value: string}> $groups
     */
    public function readOnlyGroups(array $groups): static
    {
        $this->readOnlyGroups = $groups;

        return $this;
    }

    /**
     * @return array<int, array{group: UserGroup, value: string}>
     */
    public function getReadOnlyGroups(): array
    {
        return $this->readOnlyGroups;
    }

    /**
     * Returns the form element of the option for the given group.
     */
    public function getFormElement(UserGroup $group): string
    {
        if ($this->optionType instanceof IUserGroupGroupOptionType) {
            $this->optionType->setUserGroup($group);
        }

        return $this->optionType->getFormElement(
            $this->option,
            $this->value[$group->groupID] ?? $this->option->defaultValue
        );
    }

    #[\Override]
    public function getLabelTarget(): ?string
    {
        return null;
    }

    #[\Override]
    public function readValue()
    {
        $requestData = [];
        if ($this->getDocument()->hasRequestData($this->getPrefixedId())) {
            $requestData = $this->getDocument()->getRequestData($this->getPrefixedId());
            if (!\is_array($requestData)) {
                $requestData = [];
            }
        }

        $this->value = [];
        foreach ($this->editableGroups as $groupID => $group) {
            $rawValue = $requestData[$groupID] ?? null;
            if ($rawValue === null) {
                $rawValue = match ($this->option->optionType) {
                    'boolean' => 0,
                    'BBCodeSelect', 'userGroups' => [],
                    default => '',
                };
            }

            $this->value[$groupID] = $this->optionType->getData($this->option, $rawValue);
        }

        return $this;
    }

    #[\Override]
    public function validate()
    {
        foreach ($this->editableGroups as $groupID => $group) {
            $value = $this->value[$groupID] ?? null;

            $errorType = null;
            try {
                $this->optionType->validate($this->option, $value);
            } catch (UserInputException $e) {
                $errorType = $e->getType();
            }

            if ($this->option->exceedsOwnPermission($this->optionType, $value)) {
                $errorType = 'exceedsOwnPermission';
            }

            if ($errorType !== null) {
                $this->addValidationError(new FormFieldValidationError(
                    $errorType,
                    'wcf.acp.user.permission.error',
                    [
                        'errorMessage' => WCF::getLanguage()->getDynamicVariable(
                            $errorType === 'empty'
                                ? 'wcf.global.form.error.empty'
                                : 'wcf.acp.group.option.error.' . $errorType,
                            ['option' => $this->option]
                        ),
                        'groupName' => $group->getName(),
                    ]
                ));
            }
        }

        parent::validate();
    }

    #[\Override]
    public function value(mixed $value)
    {
        if (!\is_array($value)) {
            throw new \InvalidArgumentException("Expected an array of values per group id.");
        }

        return parent::value($value);
    }
}
