<?php

namespace wcf\system\gridView\admin;

use wcf\acp\form\ReactionTypeEditForm;
use wcf\data\DatabaseObject;
use wcf\data\reaction\type\L10nReactionTypeList;
use wcf\data\reaction\type\ReactionType;
use wcf\event\gridView\admin\ReactionTypeGridViewInitialized;
use wcf\system\cache\runtime\FileRuntimeCache;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\gridView\AbstractGridView;
use wcf\system\gridView\GridViewColumn;
use wcf\system\gridView\GridViewRowLink;
use wcf\system\gridView\renderer\AbstractColumnRenderer;
use wcf\system\gridView\renderer\NumberColumnRenderer;
use wcf\system\gridView\renderer\ObjectIdColumnRenderer;
use wcf\system\interaction\admin\ReactionTypeInteractions;
use wcf\system\interaction\bulk\admin\ReactionTypeBulkInteractions;
use wcf\system\interaction\Divider;
use wcf\system\interaction\EditInteraction;
use wcf\system\interaction\ToggleInteraction;
use wcf\system\view\filter\IntegerFilter;
use wcf\system\view\filter\L10nTextFilter;
use wcf\system\WCF;

/**
 * GridView for the list of reaction types.
 *
 * @author Olaf Braun
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 *
 * @extends AbstractGridView<ReactionType, L10nReactionTypeList>
 */
#[RequiresAcpAuthentication]
final class ReactionTypeGridView extends AbstractGridView
{
    public function __construct()
    {
        $this->addColumns([
            GridViewColumn::for("reactionTypeID")
                ->label("wcf.global.objectID")
                ->renderer(new ObjectIdColumnRenderer())
                ->sortable(),
            GridViewColumn::for("image")
                ->label("wcf.acp.reactionType.image")
                ->renderer(
                    new class extends AbstractColumnRenderer {
                        #[\Override]
                        public function render(mixed $value, DatabaseObject $row): string
                        {
                            \assert($row instanceof ReactionType);

                            return $row->renderIcon();
                        }

                        #[\Override]
                        public function prepare(mixed $value, DatabaseObject $row): void
                        {
                            \assert($row instanceof ReactionType);

                            if ($row->iconFileID !== null) {
                                FileRuntimeCache::getInstance()->cacheObjectID($row->iconFileID);
                            }
                        }

                        #[\Override]
                        public function getClasses(): string
                        {
                            return "gridView__column--icon reactionTypeListImage";
                        }
                    }
                ),
            GridViewColumn::for("title")
                ->titleColumn()
                ->label("wcf.global.title")
                ->filter(new L10nTextFilter(
                    ReactionType::getL10nDefinition(),
                    "title",
                    "title",
                    "wcf.global.title",
                ))
                ->sortable(sortByDatabaseColumn: "title"),
            GridViewColumn::for("showOrder")
                ->label("wcf.global.showOrder")
                ->renderer(new NumberColumnRenderer())
                ->filter(IntegerFilter::class)
                ->sortable(),
        ]);

        $provider = new ReactionTypeInteractions();
        $provider->prependInteractions([
            new EditInteraction(ReactionTypeEditForm::class),
            new Divider(),
        ]);
        $this->setInteractionProvider($provider);
        $this->setBulkInteractionProvider(new ReactionTypeBulkInteractions());

        $this->addQuickInteraction(
            new ToggleInteraction(
                'enable',
                'core/reactions/types/%s/enable',
                'core/reactions/types/%s/disable',
                'isAssignable',
                false
            )
        );

        $this->setDefaultSortField("showOrder");
        $this->addRowLink(new GridViewRowLink(ReactionTypeEditForm::class));
    }

    #[\Override]
    public function isAccessible(): bool
    {
        return \MODULE_LIKE !== 0
            && WCF::getSession()->hasPermission("admin.content.reaction.canManageReactionType");
    }

    #[\Override]
    protected function createObjectList(): L10nReactionTypeList
    {
        return new L10nReactionTypeList();
    }

    #[\Override]
    protected function getInitializedEvent(): ReactionTypeGridViewInitialized
    {
        return new ReactionTypeGridViewInitialized($this);
    }
}
