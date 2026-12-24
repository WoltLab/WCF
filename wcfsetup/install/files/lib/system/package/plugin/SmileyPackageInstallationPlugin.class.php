<?php

namespace wcf\system\package\plugin;

use wcf\data\smiley\Smiley;
use wcf\data\smiley\SmileyBuilder;
use wcf\data\smiley\SmileyList;
use wcf\system\cache\builder\SmileyCacheBuilder;
use wcf\system\devtools\pip\IDevtoolsPipEntryList;
use wcf\system\devtools\pip\IGuiPackageInstallationPlugin;
use wcf\system\devtools\pip\TXmlGuiPackageInstallationPlugin;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\data\processor\CustomFormDataProcessor;
use wcf\system\form\builder\field\IntegerFormField;
use wcf\system\form\builder\field\ItemListFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\field\TitleFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\system\form\builder\IFormDocument;
use wcf\system\l10n\L10nLanguageItemSync;
use wcf\system\l10n\L10nStorage;
use wcf\util\StringUtil;

/**
 * Installs, updates and deletes smilies.
 *
 * @author  Matthias Schmidt, Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class SmileyPackageInstallationPlugin extends AbstractXMLPackageInstallationPlugin implements
    IGuiPackageInstallationPlugin,
    IUniqueNameXMLPackageInstallationPlugin
{
    use TXmlGuiPackageInstallationPlugin;

    /**
     * @inheritDoc
     */
    public $tableName = 'smiley';

    /**
     * @inheritDoc
     */
    public $tagName = 'smiley';

    private bool $hasLanguageItems = false;

    #[\Override]
    protected function handleDelete(array $items)
    {
        $smileyList = new SmileyList();
        $smileyList->getConditionBuilder()->add(
            'smileyCode IN (?)',
            [\array_map(static fn(array $item) => $item['attributes']['name'], $items)]
        );
        $smileyList->getConditionBuilder()->add('packageID = ?', [$this->installation->getPackageID()]);
        $smileyList->readObjectIDs();

        if ($smileyList->getObjectIDs() !== []) {
            SmileyBuilder::deleteAll($smileyList->getObjectIDs());
        }
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $data
     */
    #[\Override]
    protected function import(array $row, array $data): Smiley
    {
        if ($row === []) {
            $this->prepareCreate($data);

            $builder = SmileyBuilder::forCreate()
                ->setPackageID($data['packageID']);
        } else {
            $builder = SmileyBuilder::forUpdate(new Smiley(null, $row));
        }

        $title = Smiley::getL10nDefinition()->truncateValue('smileyTitle', $data['smileyTitle']);
        $isLanguageItem = $this->isLanguageItem($data['smileyTitle']);
        if ($isLanguageItem) {
            $this->hasLanguageItems = true;

            $builder->setL10nIdentifier($data['smileyTitle']);
        } else {
            $builder
                ->setL10nIdentifier(null)
                ->setSmileyTitle([L10nStorage::MONOLINGUAL => $title]);
        }

        $builder
            ->setSmileyCode($data['smileyCode'])
            ->setSmileyPath($data['smileyPath'])
            ->setSmileyPath2x($data['smileyPath2x'])
            ->setAliases($data['aliases'] !== '' ? \explode("\n", StringUtil::unifyNewlines($data['aliases'])) : [])
            ->setShowOrder($data['showOrder']);

        $smiley = $builder->isUpdate() ? $builder->update() : $builder->create();

        if ($isLanguageItem && ($row['l10nIdentifier'] ?? null) === null) {
            $storage = new L10nStorage(Smiley::getL10nDefinition());

            // A literal title is stored as modified, it would permanently
            // suppress the values of the phrase that replaces it.
            $storage->deleteValues($smiley->smileyID);

            // The phrase may be missing until the `language` PIP has been
            // executed. The pristine value is replaced once the phrase exists.
            $storage->syncValues($smiley->smileyID, [
                'smileyTitle' => [L10nStorage::MONOLINGUAL => $title],
            ]);
        }

        return $smiley;
    }

    /**
     * Returns `true` if the title is the name of a language variable, which
     * consists of at least three segments that are separated by dots.
     */
    private function isLanguageItem(string $title): bool
    {
        return \preg_match('~^[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+){2,}$~D', $title) === 1;
    }

    #[\Override]
    protected function postImport()
    {
        if ($this->hasLanguageItems) {
            L10nLanguageItemSync::sync(Smiley::getL10nDefinition());
        }

        SmileyCacheBuilder::getInstance()->reset();
    }

    #[\Override]
    protected function prepareImport(array $data)
    {
        $showOrder = $this->getShowOrder($data['elements']['showorder'] ?? null);

        return [
            'smileyCode' => $data['attributes']['name'],
            'smileyTitle' => $data['elements']['title'],
            'smileyPath' => $data['elements']['path'],
            'smileyPath2x' => $data['elements']['path2x'] ?? '',
            'aliases' => $data['elements']['aliases'] ?? '',
            'showOrder' => $showOrder,
        ];
    }

    #[\Override]
    public function getNameByData(array $data): string
    {
        return $data['smileyCode'];
    }

    /**
     * @return mixed[]
     */
    #[\Override]
    protected function findExistingItem(array $data)
    {
        $sql = "SELECT  *
                FROM    wcf1_" . $this->tableName . "
                WHERE   smileyCode = ?
                    AND packageID = ?";
        $parameters = [
            $data['smileyCode'],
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

        $fileValidator = new FormFieldValidator('fileExists', static function (TextFormField $formField) {
            if (!\file_exists(\WCF_DIR . $formField->getValue())) {
                $formField->addValidationError(
                    new FormFieldValidationError(
                        'fileDoesNotExist',
                        'wcf.acp.pip.smiley.smileyPath.error.fileDoesNotExist'
                    )
                );
            }
        });

        $smileyList = new SmileyList();
        $smileyList->readObjects();

        $smileyCodes = [];
        foreach ($smileyList as $smiley) {
            $smileyCodes[] = $smiley->smileyCode;
            $smileyCodes = \array_merge($smileyCodes, $smiley->getAliases());
        }

        // add fields
        $dataContainer->appendChildren([
            TextFormField::create('smileyCode')
                ->objectProperty('name')
                ->label('wcf.acp.pip.smiley.smileyCode')
                ->description('wcf.acp.pip.smiley.smileyCode.description')
                ->required()
                ->maximumLength(255)
                ->addValidator(new FormFieldValidator(
                    'uniqueness',
                    function (TextFormField $formField) use ($smileyCodes) {
                        if (
                            $formField->getDocument()->getFormMode() === IFormDocument::FORM_MODE_CREATE
                            || $this->editedEntry->getAttribute('name') !== $formField->getSaveValue()
                        ) {
                            if (\in_array($formField->getValue(), $smileyCodes, true)) {
                                $formField->addValidationError(
                                    new FormFieldValidationError(
                                        'notUnique',
                                        'wcf.acp.pip.smiley.smileyCode.error.notUnique'
                                    )
                                );
                            }
                        }
                    }
                )),

            TitleFormField::create('smileyTitle')
                ->objectProperty('title')
                ->required()
                ->maximumLength(255),

            ItemListFormField::create('aliases')
                ->label('wcf.acp.pip.smiley.aliases')
                ->description('wcf.acp.pip.smiley.aliases.description')
                ->saveValueType(ItemListFormField::SAVE_VALUE_TYPE_NSV)
                ->addValidator(new FormFieldValidator(
                    'uniqueness',
                    function (ItemListFormField $formField) use ($smileyCodes) {
                        if (empty($formField->getValue())) {
                            return;
                        }

                        $aliases = null;
                        if ($this->editedEntry !== null) {
                            $aliases = $this->editedEntry->getElementsByTagName('aliases')->item(0);
                        }

                        if (
                            $formField->getDocument()->getFormMode() === IFormDocument::FORM_MODE_CREATE
                            || $aliases === null
                            || $aliases->nodeValue !== $formField->getSaveValue()
                        ) {
                            $notUniqueCodes = [];
                            foreach ($formField->getValue() as $alias) {
                                if (\in_array($alias, $smileyCodes, true)) {
                                    $notUniqueCodes[] = $alias;
                                }
                            }

                            if ($notUniqueCodes !== []) {
                                $formField->addValidationError(
                                    new FormFieldValidationError(
                                        'notUnique',
                                        'wcf.acp.pip.smiley.aliases.error.notUnique',
                                        ['notUniqueCodes' => $notUniqueCodes]
                                    )
                                );
                            }
                        }
                    }
                )),

            IntegerFormField::create('showOrder')
                ->objectProperty('showorder')
                ->label('wcf.form.field.showOrder')
                ->description('wcf.acp.pip.smiley.showOrder.description')
                ->nullable(),

            TextFormField::create('smileyPath')
                ->objectProperty('path')
                ->label('wcf.acp.pip.smiley.smileyPath')
                ->description(
                    'wcf.acp.pip.smiley.smileyPath.description',
                    ['path' => \WCF_DIR]
                )
                ->required()
                ->maximumLength(255)
                ->addValidator($fileValidator),

            TextFormField::create('smileyPath2x')
                ->objectProperty('path2x')
                ->label('wcf.acp.pip.smiley.smileyPath2x')
                ->description(
                    'wcf.acp.pip.smiley.smileyPath2x.description',
                    ['path' => \WCF_DIR]
                )
                ->maximumLength(255)
                ->addValidator($fileValidator),
        ]);

        // ensure proper normalization of template code
        $form->getDataHandler()->addProcessor(new CustomFormDataProcessor(
            'templateCode',
            static function (IFormDocument $document, array $parameters) {
                $parameters['data']['aliases'] = StringUtil::unifyNewlines(
                    StringUtil::escapeCDATA($parameters['data']['aliases'])
                );

                return $parameters;
            }
        ));
    }

    /**
     * @return array<string, int|string>
     * @since   5.2
     */
    #[\Override]
    protected function fetchElementData(\DOMElement $element, bool $saveData)
    {
        $data = [
            'packageID' => $this->installation->getPackage()->packageID,
            'smileyCode' => $element->getAttribute('name'),
            'smileyPath' => $element->getElementsByTagName('path')->item(0)->nodeValue,
            'smileyTitle' => $element->getElementsByTagName('title')->item(0)->nodeValue,
        ];

        $optionalElements = [
            'aliases' => 'aliases',
            'smileyPath2x' => 'path2x',
        ];
        foreach ($optionalElements as $arrayKey => $elementName) {
            $child = $element->getElementsByTagName($elementName)->item(0);
            if ($child !== null) {
                $data[$arrayKey] = $child->nodeValue;
            } else {
                $data[$arrayKey] = '';
            }
        }

        $showOrder = $element->getElementsByTagName('showorder')->item(0);
        if ($showOrder !== null && $showOrder->nodeValue !== null) {
            $data['showOrder'] = \intval($showOrder->nodeValue);
        }
        if ($saveData && $this->editedEntry === null) {
            // only set explicit showOrder when adding new menu item
            $data['showOrder'] = $this->getShowOrder(
                $data['showOrder'] ?? null
            );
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
            'smileyCode' => 'wcf.acp.pip.smiley.smileyCode',
            'smileyTitle' => 'wcf.global.title',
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

        $smiley = $document->createElement($this->tagName);
        $smiley->setAttribute('name', $data['name']);

        $this->appendElementChildren(
            $smiley,
            [
                'title',
                'path',
                'path2x' => '',
                'aliases' => [
                    'cdata' => true,
                    'defaultValue' => '',
                ],
                'showOrder' => null,
            ],
            $form
        );

        return $smiley;
    }
}
