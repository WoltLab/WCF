<?php

namespace wcf\system\package\plugin;

use wcf\data\user\profile\menu\item\UserProfileMenuItem;
use wcf\data\user\profile\menu\item\UserProfileMenuItemBuilder;
use wcf\data\user\profile\menu\item\UserProfileMenuItemList;
use wcf\system\cache\builder\UserProfileMenuCacheBuilder;
use wcf\system\devtools\pip\IDevtoolsPipEntryList;
use wcf\system\devtools\pip\IGuiPackageInstallationPlugin;
use wcf\system\devtools\pip\TXmlGuiPackageInstallationPlugin;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\ClassNameFormField;
use wcf\system\form\builder\field\IntegerFormField;
use wcf\system\form\builder\field\option\OptionFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\field\user\group\option\UserGroupOptionFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\system\form\builder\IFormDocument;
use wcf\system\menu\user\profile\content\IUserProfileMenuContent;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Installs, updates and deletes user profile menu items.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class UserProfileMenuPackageInstallationPlugin extends AbstractXMLPackageInstallationPlugin implements
    IGuiPackageInstallationPlugin,
    IUniqueNameXMLPackageInstallationPlugin
{
    use TXmlGuiPackageInstallationPlugin {
        saveObject as private traitSaveObject;
        deleteObject as private traitDeleteObject;
    }

    /**
     * @inheritDoc
     */
    public $tableName = 'user_profile_menu_item';

    /**
     * @inheritDoc
     */
    public $tagName = 'userprofilemenuitem';

    #[\Override]
    protected function handleDelete(array $items)
    {
        $sql = "DELETE FROM wcf1_" . $this->tableName . "
                WHERE       menuItem = ?
                        AND packageID = ?";
        $statement = WCF::getDB()->prepare($sql);
        foreach ($items as $item) {
            $statement->execute([
                $item['attributes']['name'],
                $this->installation->getPackageID(),
            ]);
        }
    }

    #[\Override]
    protected function prepareImport(array $data)
    {
        // adjust show order
        $showOrder = $data['elements']['showorder'] ?? null;
        $showOrder = $this->getShowOrder($showOrder);

        // merge values and default values
        return [
            'menuItem' => $data['attributes']['name'],
            'options' => isset($data['elements']['options']) ? StringUtil::normalizeCsv($data['elements']['options']) : '',
            'permissions' => isset($data['elements']['permissions']) ? StringUtil::normalizeCsv($data['elements']['permissions']) : '',
            'showOrder' => $showOrder,
            'className' => $data['elements']['classname'],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $data
     */
    #[\Override]
    protected function import(array $row, array $data): UserProfileMenuItem
    {
        if ($row === []) {
            $this->prepareCreate($data);

            $builder = UserProfileMenuItemBuilder::forCreate()
                ->setPackageID($data['packageID']);
        } else {
            $builder = UserProfileMenuItemBuilder::forUpdate(new UserProfileMenuItem(null, $row));
        }

        $builder
            ->setMenuItem($data['menuItem'])
            ->setOptions($data['options'])
            ->setPermissions($data['permissions'])
            ->setClassName($data['className']);

        // The GUI omits the show order when editing an entry without an explicit value.
        if (isset($data['showOrder'])) {
            $builder->setShowOrder($data['showOrder']);
        }

        if ($builder->isUpdate()) {
            return $builder->update();
        }

        return $builder->create();
    }

    #[\Override]
    public function getNameByData(array $data): string
    {
        return $data['menuItem'];
    }

    /**
     * @return mixed[]
     */
    #[\Override]
    protected function findExistingItem(array $data)
    {
        $sql = "SELECT  *
                FROM    wcf1_" . $this->tableName . "
                WHERE   menuItem = ?
                    AND packageID = ?";
        $parameters = [
            $data['menuItem'],
            $this->installation->getPackageID(),
        ];

        return [
            'sql' => $sql,
            'parameters' => $parameters,
        ];
    }

    #[\Override]
    public static function getSyncDependencies()
    {
        return [];
    }

    /**
     * @return void
     * @since   5.2
     */
    #[\Override]
    protected function addFormFields(IFormDocument $form)
    {
        /** @var FormContainer $dataContainer */
        $dataContainer = $form->getNodeById('data');

        $dataContainer->appendChildren([
            TextFormField::create('menuItem')
                ->objectProperty('name')
                ->label('wcf.acp.pip.userProfileMenu.menuItem')
                ->description('wcf.acp.pip.userProfileMenu.menuItem.description')
                ->required()
                ->addValidator(new FormFieldValidator('format', static function (TextFormField $formField) {
                    if (!\preg_match('~^[a-z][A-Za-z]*$~', $formField->getValue())) {
                        $formField->addValidationError(
                            new FormFieldValidationError(
                                'format',
                                'wcf.acp.pip.userProfileMenu.menuItem.error.format'
                            )
                        );
                    }
                }))
                ->addValidator(new FormFieldValidator('uniqueness', function (TextFormField $formField) {
                    if (
                        $formField->getDocument()->getFormMode() === IFormDocument::FORM_MODE_CREATE
                        || $this->editedEntry->getAttribute('name') !== $formField->getValue()
                    ) {
                        $menuItemList = new UserProfileMenuItemList();
                        $menuItemList->getConditionBuilder()->add(
                            'user_profile_menu_item.menuItem = ?',
                            [$formField->getValue()]
                        );

                        if ($menuItemList->countObjects() > 0) {
                            $formField->addValidationError(
                                new FormFieldValidationError(
                                    'notUnique',
                                    'wcf.acp.pip.userProfileMenu.menuItem.error.notUnique'
                                )
                            );
                        }
                    }
                })),

            ClassNameFormField::create()
                ->objectProperty('classname')
                ->required()
                ->implementedInterface(IUserProfileMenuContent::class),

            IntegerFormField::create('showOrder')
                ->objectProperty('showorder')
                ->label('wcf.form.field.showOrder')
                ->description('wcf.acp.pip.userProfileMenu.showOrder.description')
                ->nullable()
                ->minimum(1),

            OptionFormField::create()
                ->description('wcf.acp.pip.abstractMenu.options.description')
                ->packageIDs(\array_merge(
                    [$this->installation->getPackage()->packageID],
                    \array_keys($this->installation->getPackage()->getAllRequiredPackages())
                )),

            UserGroupOptionFormField::create()
                ->description('wcf.acp.pip.abstractMenu.options.description')
                ->packageIDs(\array_merge(
                    [$this->installation->getPackage()->packageID],
                    \array_keys($this->installation->getPackage()->getAllRequiredPackages())
                )),
        ]);
    }

    /**
     * @return array<string, int|string>
     * @since   5.2
     */
    #[\Override]
    protected function fetchElementData(\DOMElement $element, bool $saveData)
    {
        $data = [
            'className' => $element->getElementsByTagName('classname')->item(0)->nodeValue,
            'menuItem' => $element->getAttribute('name'),
            'packageID' => $this->installation->getPackage()->packageID,
        ];

        $options = $element->getElementsByTagName('options')->item(0);
        if ($options !== null) {
            $data['options'] = StringUtil::normalizeCsv($options->nodeValue);
        } elseif ($saveData) {
            $data['options'] = '';
        }

        $permissions = $element->getElementsByTagName('permissions')->item(0);
        if ($permissions !== null) {
            $data['permissions'] = StringUtil::normalizeCsv($permissions->nodeValue);
        } elseif ($saveData) {
            $data['permissions'] = '';
        }

        $showOrder = $element->getElementsByTagName('showorder')->item(0);
        if ($showOrder !== null) {
            $data['showOrder'] = \intval($showOrder->nodeValue);
        }
        if ($saveData && $this->editedEntry === null) {
            // only set explicit showOrder when adding new menu item
            $data['showOrder'] = $this->getShowOrder($data['showOrder'] ?? null);
        }

        return $data;
    }

    /**
     * @return string
     * @since   5.2
     */
    #[\Override]
    public function getElementIdentifier(\DOMElement $element)
    {
        return $element->getAttribute('name');
    }

    /**
     * @return void
     * @since   5.2
     */
    #[\Override]
    protected function setEntryListKeys(IDevtoolsPipEntryList $entryList)
    {
        $entryList->setKeys([
            'menuItem' => 'wcf.acp.pip.userProfileMenu.menuItem',
            'className' => 'wcf.form.field.className',
        ]);
    }

    /**
     * @return \DOMElement
     * @since   5.2
     */
    #[\Override]
    protected function prepareXmlElement(\DOMDocument $document, IFormDocument $form)
    {
        $data = $form->getData()['data'];

        $userProfileMenuItem = $document->createElement($this->tagName);
        $userProfileMenuItem->setAttribute('name', $data['name']);

        $this->appendElementChildren(
            $userProfileMenuItem,
            [
                'classname',
                'options' => '',
                'permissions' => '',
                'showorder' => null,
            ],
            $form
        );

        return $userProfileMenuItem;
    }

    /**
     * @return void
     */
    protected function saveObject(\DOMElement $newElement, ?\DOMElement $oldElement = null)
    {
        $this->traitSaveObject($newElement, $oldElement);

        UserProfileMenuCacheBuilder::getInstance()->reset();
    }

    /**
     * @return void
     */
    protected function deleteObject(\DOMElement $element)
    {
        $this->traitDeleteObject($element);

        UserProfileMenuCacheBuilder::getInstance()->reset();
    }
}
