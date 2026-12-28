<?php

namespace wcf\system\package\plugin;

use wcf\data\object\type\definition\ObjectTypeDefinition;
use wcf\data\object\type\definition\ObjectTypeDefinitionBuilder;
use wcf\system\cache\eager\ObjectTypeRowCache;
use wcf\system\devtools\pip\DevtoolsPackageInstallationDispatcher;
use wcf\system\devtools\pip\IDevtoolsPipEntryList;
use wcf\system\devtools\pip\IGuiPackageInstallationPlugin;
use wcf\system\devtools\pip\TXmlGuiPackageInstallationPlugin;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\system\form\builder\field\validation\FormFieldValidatorUtil;
use wcf\system\form\builder\IFormDocument;
use wcf\system\WCF;

/**
 * Installs, updates and deletes object type definitions.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class ObjectTypeDefinitionPackageInstallationPlugin extends AbstractXMLPackageInstallationPlugin implements
    IGuiPackageInstallationPlugin,
    IUniqueNameXMLPackageInstallationPlugin
{
    use TXmlGuiPackageInstallationPlugin {
        saveObject as private traitSaveObject;
    }

    /**
     * @inheritDoc
     */
    public $tableName = 'object_type_definition';

    /**
     * @inheritDoc
     */
    public $tagName = 'definition';

    #[\Override]
    protected function handleDelete(array $items)
    {
        $sql = "DELETE FROM wcf1_" . $this->tableName . "
                WHERE       definitionName = ?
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
        return [
            'interfaceName' => $data['elements']['interfacename'] ?? '',
            'definitionName' => $data['elements']['name'],
            'categoryName' => $data['elements']['categoryname'] ?? '',
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $data
     */
    #[\Override]
    protected function import(array $row, array $data): ObjectTypeDefinition
    {
        if ($row === []) {
            $this->prepareCreate($data);

            $builder = ObjectTypeDefinitionBuilder::forCreate()
                ->setPackageID($data['packageID']);
        } else {
            $builder = ObjectTypeDefinitionBuilder::forUpdate(new ObjectTypeDefinition(null, $row));
        }

        $builder
            ->setDefinitionName($data['definitionName'])
            ->setInterfaceName($data['interfaceName']);

        // The developer tools do not support the category name.
        if (isset($data['categoryName'])) {
            $builder->setCategoryName($data['categoryName']);
        }

        if ($builder->isUpdate()) {
            return $builder->update();
        }

        return $builder->create();
    }

    #[\Override]
    public function getNameByData(array $data): string
    {
        return $data['definitionName'];
    }

    /**
     * @return mixed[]
     */
    #[\Override]
    protected function findExistingItem(array $data)
    {
        $sql = "SELECT  *
                FROM    wcf1_" . $this->tableName . "
                WHERE   definitionName = ?";
        $parameters = [$data['definitionName']];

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

        \assert($this->installation instanceof DevtoolsPackageInstallationDispatcher);
        $dataContainer->appendChildren([
            TextFormField::create('definitionName')
                ->objectProperty('name')
                ->label('wcf.acp.pip.objectTypeDefinition.definitionName')
                ->description(
                    'wcf.acp.pip.objectTypeDefinition.definitionName.description',
                    ['project' => $this->installation->getProject()]
                )
                ->required()
                ->addValidator(FormFieldValidatorUtil::getDotSeparatedStringValidator(
                    'wcf.acp.pip.objectTypeDefinition.definitionName',
                    4
                ))
                ->addValidator(new FormFieldValidator('uniqueness', function (TextFormField $formField) {
                    $definitionID = $this->getDefinitionID($formField->getValue());
                    if ($definitionID === null) {
                        return;
                    }

                    if (
                        $formField->getDocument()->getFormMode() === IFormDocument::FORM_MODE_CREATE
                        || $this->getDefinitionID($this->getElementIdentifier($this->editedEntry)) !== $definitionID
                    ) {
                        $formField->addValidationError(
                            new FormFieldValidationError(
                                'notUnique',
                                'wcf.acp.pip.objectTypeDefinition.definitionName.error.notUnique'
                            )
                        );
                    }
                })),

            TextFormField::create('interfaceName')
                ->objectProperty('interfacename')
                ->label('wcf.acp.pip.objectTypeDefinition.interfaceName')
                ->description('wcf.acp.pip.objectTypeDefinition.interfaceName.description')
                ->addValidator(new FormFieldValidator('interfaceExists', static function (TextFormField $formField) {
                    if (!empty($formField->getValue()) && !\interface_exists($formField->getValue())) {
                        $formField->addValidationError(
                            new FormFieldValidationError(
                                'nonExistent',
                                'wcf.acp.pip.objectTypeDefinition.interfaceName.error.nonExistent'
                            )
                        );
                    }
                })),
        ]);
    }

    /**
     * Queries the database instead of the cache, because only the collation of
     * the unique index decides which names are considered equal.
     */
    private function getDefinitionID(string $definitionName): ?int
    {
        $sql = "SELECT  definitionID
                FROM    wcf1_object_type_definition
                WHERE   definitionName = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$definitionName]);
        $definitionID = $statement->fetchSingleColumn();

        return $definitionID === false ? null : $definitionID;
    }

    /**
     * @return array<string, int|string>
     * @since   5.2
     */
    #[\Override]
    protected function fetchElementData(\DOMElement $element, bool $saveData)
    {
        $data = [
            'definitionName' => $element->getElementsByTagName('name')->item(0)->nodeValue,
            'packageID' => $this->installation->getPackage()->packageID,
        ];

        $interfaceName = $element->getElementsByTagName('interfacename')->item(0);
        if ($interfaceName !== null) {
            $data['interfaceName'] = $interfaceName->nodeValue;
        } elseif ($saveData) {
            $data['interfaceName'] = '';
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
        return $element->getElementsByTagName('name')->item(0)->nodeValue;
    }

    /**
     * @return void
     * @since   5.2
     */
    #[\Override]
    protected function setEntryListKeys(IDevtoolsPipEntryList $entryList)
    {
        $entryList->setKeys([
            'definitionName' => 'wcf.acp.pip.objectTypeDefinition.definitionName',
            'interfaceName' => 'wcf.acp.pip.objectTypeDefinition.interfaceName',
        ]);
    }

    /**
     * @return \DOMElement
     * @since   5.2
     */
    #[\Override]
    protected function prepareXmlElement(\DOMDocument $document, IFormDocument $form)
    {
        $definition = $document->createElement($this->tagName);

        $this->appendElementChildren(
            $definition,
            [
                'name',
                'interfacename' => '',
            ],
            $form
        );

        return $definition;
    }

    /**
     * @return ?\DOMElement
     * @since   5.2
     */
    protected function prepareDeleteXmlElement(\DOMElement $element)
    {
        $objectTypeDefinition = $element->ownerDocument->createElement($this->tagName);
        $objectTypeDefinition->setAttribute(
            'name',
            $element->getElementsByTagName('name')->item(0)->nodeValue
        );

        return $objectTypeDefinition;
    }

    /**
     * @return void
     * @since   5.2
     */
    protected function deleteObject(\DOMElement $element)
    {
        $this->handleDelete([
            [
                'attributes' => [
                    'name' => $element->getElementsByTagName('name')->item(0)->nodeValue,
                ],
            ],
        ]);

        new ObjectTypeRowCache()->rebuild();
    }

    /**
     * @return void
     */
    protected function saveObject(\DOMElement $newElement, ?\DOMElement $oldElement = null)
    {
        $this->traitSaveObject($newElement, $oldElement);

        new ObjectTypeRowCache()->rebuild();
    }
}
