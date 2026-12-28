<?php

namespace wcf\acp\form;

use Laminas\Diactoros\Response\RedirectResponse;
use wcf\acp\action\UserBulkProcessingExportAction;
use wcf\data\object\type\ObjectType;
use wcf\data\object\type\ObjectTypeCache;
use wcf\data\user\UserList;
use wcf\form\AbstractForm;
use wcf\form\AbstractFormBuilderForm;
use wcf\page\AbstractPage;
use wcf\system\bulk\processing\IBulkProcessingAction;
use wcf\system\bulk\processing\IFormBuilderBulkProcessingAction;
use wcf\system\bulk\processing\user\ExportMailAddressUserBulkProcessingAction;
use wcf\system\exception\InvalidSecurityTokenException;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\exception\UserInputException;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\dependency\ValueFormFieldDependency;
use wcf\system\form\builder\field\ObjectFilterFormField;
use wcf\system\form\builder\field\RadioButtonFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\TemplateFormNode;
use wcf\system\object\filter\builder\UserBulkProcessingObjectFilterBuilder;
use wcf\system\request\LinkHandler;
use wcf\system\WCF;

/**
 * Shows the user bulk processing form.
 *
 * Submitting the form only determines the affected users and stores them with
 * the action in the session. The action is executed after the user confirmed it
 * on the page that is shown for the `bulkProcessingID`.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractFormBuilderForm<null>
 */
class UserBulkProcessingForm extends AbstractFormBuilderForm
{
    /**
     * Unconfirmed jobs are discarded after one day, because they can contain a
     * large number of user ids.
     */
    private const JOB_LIFETIME = 86400;

    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.user.bulkProcessing';

    /**
     * @inheritDoc
     */
    public $templateName = 'userBulkProcessingForm';

    /**
     * available actions indexed by their name
     * @var array<string, ObjectType>
     */
    public array $actions = [];

    public string $bulkProcessingID = '';

    /**
     * @var ?array{
     *  objectTypeID: int,
     *  additionalParameters: mixed[],
     *  objectIDs: list<int>,
     *  form: string,
     *  conditions: list<string>,
     *  time: int,
     *  formParameters?: mixed[],
     * }
     */
    private ?array $job = null;

    /**
     * @var list<int>
     */
    private array $userIDs = [];

    #[\Override]
    public function readParameters(): void
    {
        parent::readParameters();

        $this->readActions();

        if (!isset($_GET['bulkProcessingID']) || !\is_string($_GET['bulkProcessingID'])) {
            return;
        }

        $this->bulkProcessingID = $_GET['bulkProcessingID'];
        $this->job = $this->getJobs()[$this->bulkProcessingID] ?? null;
        if ($this->job === null || $this->getJobObjectType() === null) {
            // The job has already been completed or belongs to a previous session.
            $this->setPsr7Response(new RedirectResponse(
                LinkHandler::getInstance()->getControllerLink(static::class)
            ));

            return;
        }

        $this->templateName = 'userBulkProcessingConfirmation';
    }

    private function readActions(): void
    {
        $objectTypes = ObjectTypeCache::getInstance()->getObjectTypes('com.woltlab.wcf.bulkProcessing.user.action');
        foreach ($objectTypes as $objectType) {
            if (isset($this->actions[$objectType->action])) {
                throw new \LogicException("Duplicate action with name '" . $objectType->action . "'");
            }

            if (
                $objectType->validateOptions()
                && $objectType->validatePermissions()
                && $objectType->getProcessor()->isAvailable()
            ) {
                $this->actions[$objectType->action] = $objectType;
            }
        }

        if ($this->actions === []) {
            throw new PermissionDeniedException();
        }
    }

    #[\Override]
    protected function createForm(): void
    {
        parent::createForm();

        $this->form->appendChild(
            FormContainer::create('actionContainer')
                ->appendChild(
                    RadioButtonFormField::create('action')
                        ->label('wcf.acp.user.bulkProcessing.action')
                        ->options(\array_map($this->getActionTitle(...), $this->actions))
                        ->required()
                )
        );

        foreach ($this->actions as $name => $objectType) {
            $action = $objectType->getProcessor();
            if ($action instanceof IFormBuilderBulkProcessingAction) {
                $nodes = $action->getFormNodes();
            } else {
                $nodes = [
                    TemplateFormNode::create($name . 'LegacyParameters')
                        ->templateName('userBulkProcessingLegacyAction')
                        ->variables(['bulkProcessingAction' => $action]),
                ];
            }

            if ($nodes === []) {
                continue;
            }

            $this->form->appendChild(
                FormContainer::create($name . 'Container')
                    ->label($this->getActionTitle($objectType))
                    ->appendChildren($nodes)
                    ->addDependency(
                        ValueFormFieldDependency::create('action')
                            ->fieldId('action')
                            ->values([$name])
                    )
            );
        }

        $this->form->appendChild(
            FormContainer::create('conditionsContainer')
                ->label('wcf.acp.user.bulkProcessing.conditions')
                ->appendChild(
                    ObjectFilterFormField::create('conditions')
                        ->builder(new UserBulkProcessingObjectFilterBuilder())
                        ->required()
                )
        );
    }

    #[\Override]
    public function readFormParameters(): void
    {
        parent::readFormParameters();

        $action = $this->getSelectedAction();
        if ($action !== null && !($action instanceof IFormBuilderBulkProcessingAction)) {
            $action->readFormParameters();
        }
    }

    #[\Override]
    public function validate(): void
    {
        parent::validate();

        $action = $this->getSelectedAction();
        if ($action instanceof IFormBuilderBulkProcessingAction) {
            $action->readFormData($this->form);
        } else {
            try {
                $action->validate();
            } catch (UserInputException $e) {
                $this->form->invalid();

                throw $e;
            }
        }

        $this->userIDs = $this->getMatchingUserIDs($action);
        if ($this->userIDs === []) {
            $this->form->getFormField('conditions')->addValidationError(
                new FormFieldValidationError('noMatches', 'wcf.acp.user.bulkProcessing.conditions.error.noMatches')
            );

            throw new UserInputException('conditions', 'noMatches');
        }
    }

    /**
     * @param IBulkProcessingAction<UserList> $action
     * @return list<int>
     */
    private function getMatchingUserIDs(IBulkProcessingAction $action): array
    {
        $userList = $action->getObjectList();
        new UserBulkProcessingObjectFilterBuilder()->applyFilters(
            $this->form->getFormField('conditions')->getSaveValue(),
            $userList
        );
        $userList->readObjectIDs();

        return $userList->getObjectIDs();
    }

    #[\Override]
    public function save(): void
    {
        AbstractForm::save();

        $action = $this->getSelectedAction();
        $bulkProcessingID = \bin2hex(\random_bytes(16));

        $conditionsField = $this->form->getFormField('conditions');
        \assert($conditionsField instanceof ObjectFilterFormField);

        $jobs = \array_filter(
            $this->getJobs(),
            static fn(array $job) => !isset($job['time']) || $job['time'] > \TIME_NOW - self::JOB_LIFETIME
        );
        $jobs[$bulkProcessingID] = [
            'objectTypeID' => $this->getSelectedObjectType()->objectTypeID,
            'additionalParameters' => $action->getAdditionalParameters(),
            'objectIDs' => $this->userIDs,
            'form' => $this->getSuccessLink(\count($this->userIDs)),
            'conditions' => \array_column(
                \json_decode($conditionsField->toJson(), true, flags: \JSON_THROW_ON_ERROR),
                'summary'
            ),
            'time' => \TIME_NOW,
        ];
        if (!($action instanceof IFormBuilderBulkProcessingAction) && !$action->canRunInWorker()) {
            // These actions are not required to support `getAdditionalParameters()`.
            $jobs[$bulkProcessingID]['formParameters'] = $_POST;
        }
        WCF::getSession()->register('bulkProcessingData', $jobs);

        AbstractForm::saved();

        $this->setPsr7Response(new RedirectResponse(
            LinkHandler::getInstance()->getControllerLink(static::class, [
                'bulkProcessingID' => $bulkProcessingID,
            ])
        ));
    }

    #[\Override]
    public function readData(): void
    {
        if ($this->job === null) {
            parent::readData();

            return;
        }

        if ($_POST !== []) {
            $this->executeJob();

            return;
        }

        AbstractPage::readData();
    }

    /**
     * Executes the actions of third-party packages that do not support workers.
     */
    private function executeJob(): void
    {
        if (!WCF::getSession()->checkSecurityToken($_POST['t'] ?? '')) {
            throw new InvalidSecurityTokenException();
        }

        $action = $this->getJobObjectType()->getProcessor();
        if ($action->canRunInWorker() || $action instanceof ExportMailAddressUserBulkProcessingAction) {
            throw new \BadMethodCallException('The action cannot be executed directly.');
        }

        $action->loadAdditionalParameters($this->job['additionalParameters']);
        if (isset($this->job['formParameters'])) {
            $_POST = $this->job['formParameters'];
            $action->readFormParameters();
        }

        // Large lists exceed the maximum number of placeholders of a prepared statement.
        foreach (\array_chunk($this->job['objectIDs'], 1000) as $userIDs) {
            $userList = $action->getObjectList();
            $userList->setObjectIDs($userIDs);
            $userList->readObjects();

            $action->executeAction($userList);
        }

        $jobs = $this->getJobs();
        unset($jobs[$this->bulkProcessingID]);
        WCF::getSession()->register('bulkProcessingData', $jobs);

        $action->reset();

        $this->setPsr7Response(new RedirectResponse($this->job['form']));
    }

    #[\Override]
    public function assignVariables(): void
    {
        parent::assignVariables();

        if ($this->job !== null) {
            $action = $this->getJobObjectType()->getProcessor();
            $isExport = $action instanceof ExportMailAddressUserBulkProcessingAction;

            WCF::getTPL()->assign([
                'actionTitle' => $this->getActionTitle($this->getJobObjectType()),
                'affectedObjectCount' => \count($this->job['objectIDs']),
                'bulkProcessingID' => $this->bulkProcessingID,
                'conditions' => $this->job['conditions'],
                'canRunInWorker' => $action->canRunInWorker(),
                'exportLink' => $isExport ? LinkHandler::getInstance()->getControllerLink(
                    UserBulkProcessingExportAction::class,
                    ['bulkProcessingID' => $this->bulkProcessingID]
                ) : '',
            ]);

            return;
        }

        if ($_POST === [] && isset($_GET['success'], $_GET['count'])) {
            WCF::getTPL()->assign([
                'success' => true,
                'affectedObjectCount' => (int)$_GET['count'],
            ]);
        }
    }

    private function getSelectedObjectType(): ?ObjectType
    {
        return $this->actions[$this->form->getFormField('action')->getValue() ?? ''] ?? null;
    }

    /**
     * @return ?IBulkProcessingAction<UserList>
     */
    private function getSelectedAction(): ?IBulkProcessingAction
    {
        return $this->getSelectedObjectType()?->getProcessor();
    }

    /**
     * Returns the action of the job unless it is unavailable for the active user.
     */
    private function getJobObjectType(): ?ObjectType
    {
        return \array_find(
            $this->actions,
            fn(ObjectType $objectType) => $objectType->objectTypeID === $this->job['objectTypeID']
        );
    }

    /**
     * @return array<string, mixed[]>
     */
    private function getJobs(): array
    {
        return WCF::getSession()->getVar('bulkProcessingData') ?? [];
    }

    private function getActionTitle(ObjectType $objectType): string
    {
        return WCF::getLanguage()->get('wcf.acp.user.bulkProcessing.' . $objectType->action);
    }

    private function getSuccessLink(int $affectedUsers): string
    {
        return LinkHandler::getInstance()->getControllerLink(static::class, [
            'isACP' => true,
            'success' => true,
            'count' => $affectedUsers,
        ]);
    }
}
