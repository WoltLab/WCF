<?php

namespace wcf\acp\form;

use wcf\command\object\type\UpdateObjectType;
use wcf\data\object\type\ObjectType;
use wcf\data\object\type\ObjectTypeBuilder;
use wcf\data\object\type\ObjectTypeCache;
use wcf\form\AbstractForm;
use wcf\form\AbstractFormBuilderForm;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\IntegerFormField;
use wcf\system\form\builder\IFormDocument;

/**
 * Provides the user activity point option form.
 *
 * @author      Tim Duesterhus, Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractFormBuilderForm<null>
 */
class UserActivityPointOptionForm extends AbstractFormBuilderForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.activityPoint';

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['admin.user.canEditActivityPoints'];

    #[\Override]
    protected function createForm()
    {
        parent::createForm();

        $this->form->formMode(IFormDocument::FORM_MODE_UPDATE);

        $this->form->appendChild(
            FormContainer::create('pointsPerObject')
                ->label('wcf.user.activityPoint.pointsPerObject')
                ->appendChildren(\array_map(
                    $this->getPointsFormField(...),
                    \array_values($this->getObjectTypes())
                ))
        );
    }

    private function getPointsFormField(ObjectType $objectType): IntegerFormField
    {
        return IntegerFormField::create($this->getFieldID($objectType))
            ->label('wcf.user.activityPoint.objectType.' . $objectType->objectType)
            ->required()
            ->minimum(0)
            ->value((int)$objectType->points);
    }

    private function getFieldID(ObjectType $objectType): string
    {
        return 'points' . $objectType->objectTypeID;
    }

    /**
     * @return array<string, ObjectType>
     */
    private function getObjectTypes(): array
    {
        return ObjectTypeCache::getInstance()->getObjectTypes('com.woltlab.wcf.user.activityPointEvent');
    }

    #[\Override]
    public function save()
    {
        AbstractForm::save();

        foreach ($this->getObjectTypes() as $objectType) {
            $points = $this->form->getFormField($this->getFieldID($objectType))?->getSaveValue();

            // Every update rebuilds the object type cache.
            if ($points === null || $points === (int)$objectType->points) {
                continue;
            }

            $additionalData = $objectType->additionalData;
            $additionalData['points'] = $points;

            new UpdateObjectType(
                ObjectTypeBuilder::forUpdate($objectType)
                    ->setAdditionalData($additionalData)
            )();
        }

        $this->saved();
    }

    #[\Override]
    public function saved()
    {
        AbstractForm::saved();

        // The form must not be rebuilt, `ObjectTypeCache` still returns the previous points in this request.
        $this->form->showSuccessMessage();
    }
}
