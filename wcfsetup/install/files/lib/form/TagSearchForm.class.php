<?php

namespace wcf\form;

use Laminas\Diactoros\Response\RedirectResponse;
use wcf\data\tag\Tag;
use wcf\page\CombinedTaggedPage;
use wcf\page\SearchPage;
use wcf\system\form\builder\field\language\ContentLanguageFormField;
use wcf\system\form\builder\field\tag\TagFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\system\language\LanguageFactory;
use wcf\system\request\LinkHandler;
use wcf\system\tagging\TagCloud;
use wcf\system\tagging\TagEngine;
use wcf\system\view\component\ContentInteractionTabsComponent;
use wcf\system\WCF;

/**
 * Shows the tag search form.
 *
 * @author      Alexander Ebert, Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       5.2
 *
 * @extends AbstractFormBuilderForm<null>
 */
class TagSearchForm extends AbstractFormBuilderForm
{
    /**
     * @inheritDoc
     */
    public $neededModules = ['MODULE_TAGGING'];

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['user.tag.canViewTag'];

    /**
     * @var Tag[]
     */
    private array $matchingTags = [];

    #[\Override]
    protected function createForm(): void
    {
        parent::createForm();

        $this->form->appendChildren([
            ContentLanguageFormField::create()
                ->required()
                ->value($this->getPreselectedLanguageID()),
            TagFormField::create('tagNames')
                ->description(null)
                ->required()
                ->restricted()
                ->maximumMultiples(\SEARCH_MAX_COMBINED_TAGS)
                ->censorship(false)
                ->addValidator(new FormFieldValidator('unknownTags', $this->validateTags(...))),
        ]);
    }

    private function getPreselectedLanguageID(): ?int
    {
        $languageIDs = LanguageFactory::getInstance()->getContentLanguageIDs();
        foreach ([WCF::getLanguage()->languageID, LanguageFactory::getInstance()->getDefaultLanguageID()] as $languageID) {
            if (\in_array($languageID, $languageIDs, true)) {
                return $languageID;
            }
        }

        return $languageIDs[0] ?? null;
    }

    private function validateTags(TagFormField $field): void
    {
        $tagNames = \array_unique($field->getValue());

        $languageField = $field->getDocument()->getFormField('languageID');
        \assert($languageField instanceof ContentLanguageFormField);

        // Tags of content without a language are stored using the default language.
        $languageID = $languageField->isAvailable()
            ? $languageField->getValue()
            : LanguageFactory::getInstance()->getDefaultLanguageID();

        $this->matchingTags = TagEngine::getInstance()->getTagsByName($tagNames, $languageID);
        if (\count($tagNames) !== \count($this->matchingTags)) {
            $field->addValidationError(new FormFieldValidationError(
                'unknownTags',
                'wcf.tagging.tags.error.unknownTags',
                [
                    'unknownTags' => \array_diff(
                        $tagNames,
                        \array_map(static fn(Tag $tag) => $tag->getTitle(), $this->matchingTags)
                    ),
                ]
            ));
        }
    }

    #[\Override]
    public function save(): void
    {
        AbstractForm::save();

        $this->saved();
    }

    #[\Override]
    public function saved(): void
    {
        AbstractForm::saved();

        $this->setPsr7Response(new RedirectResponse(
            LinkHandler::getInstance()->getControllerLink(CombinedTaggedPage::class, [
                'tagIDs' => \array_column($this->matchingTags, 'tagID'),
            ]),
            303
        ));
    }

    #[\Override]
    public function assignVariables(): void
    {
        parent::assignVariables();

        WCF::getTPL()->assign([
            'tags' => new TagCloud()->getTags(),
            'contentInteractionTabsComponent' => $this->getContentInteractionTabsComponent(),
        ]);
    }

    private function getContentInteractionTabsComponent(): ContentInteractionTabsComponent
    {
        $component = new ContentInteractionTabsComponent();
        $component->addTab(
            'wcf.search.type.text',
            LinkHandler::getInstance()->getControllerLink(SearchPage::class)
        );
        $component->addTab(
            'wcf.search.type.tags',
            LinkHandler::getInstance()->getControllerLink(self::class),
            true
        );

        return $component;
    }
}
