<?php

namespace wcf\system\gridView\admin;

use wcf\acp\form\LabelGroupEditForm;
use wcf\acp\page\LabelListPage;
use wcf\data\DatabaseObject;
use wcf\data\label\group\L10nLabelGroupList;
use wcf\data\label\group\LabelGroup;
use wcf\event\gridView\admin\LabelGroupGridViewInitialized;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\gridView\AbstractGridView;
use wcf\system\gridView\GridViewColumn;
use wcf\system\gridView\GridViewRowLink;
use wcf\system\gridView\renderer\ILinkColumnRenderer;
use wcf\system\gridView\renderer\NumberColumnRenderer;
use wcf\system\gridView\renderer\ObjectIdColumnRenderer;
use wcf\system\gridView\renderer\TruncatedTextColumnRenderer;
use wcf\system\interaction\admin\LabelGroupInteractions;
use wcf\system\interaction\Divider;
use wcf\system\interaction\EditInteraction;
use wcf\system\request\LinkHandler;
use wcf\system\view\filter\IntegerFilter;
use wcf\system\view\filter\L10nTextFilter;
use wcf\system\view\filter\TextFilter;
use wcf\system\WCF;

/**
 * Grid view for the list of label groups.
 *
 * @author      Olaf Braun
 * @copyright   2001-2025 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 *
 * @extends AbstractGridView<LabelGroup, L10nLabelGroupList>
 */
#[RequiresAcpAuthentication]
final class LabelGroupGridView extends AbstractGridView
{
    public function __construct()
    {
        $this->addColumns([
            GridViewColumn::for('groupID')
                ->label('wcf.global.objectID')
                ->renderer(new ObjectIdColumnRenderer())
                ->sortable(),
            GridViewColumn::for('groupName')
                ->label('wcf.global.title')
                ->titleColumn()
                ->filter(new L10nTextFilter(
                    LabelGroup::getL10nDefinition(),
                    'groupName',
                    'groupName',
                    'wcf.global.title',
                ))
                ->sortable(sortByDatabaseColumn: 'groupName'),
            GridViewColumn::for('groupDescription')
                ->label('wcf.global.description')
                ->filter(TextFilter::class)
                ->unsafeDisableEncoding()
                ->renderer(new TruncatedTextColumnRenderer())
                ->sortable(),
            GridViewColumn::for('labels')
                ->label('wcf.acp.label.list')
                ->filter(new IntegerFilter('labels', 'wcf.acp.label.list', $this->subSelectLabels()))
                ->renderer(new class extends NumberColumnRenderer implements ILinkColumnRenderer {
                    #[\Override]
                    public function render(mixed $value, DatabaseObject $row): string
                    {
                        if ((int)$value === 0) {
                            return parent::render($value, $row);
                        }

                        return \sprintf(
                            '<a href="%s">%s</a>',
                            LinkHandler::getInstance()->getControllerLink(LabelListPage::class, [
                                'filters' => [
                                    'groupID' => $row->getObjectID(),
                                ],
                            ]),
                            parent::render($value, $row)
                        );
                    }
                })
                ->sortable(sortByDatabaseColumn: $this->subSelectLabels(), defaultSortOrder: 'DESC'),
            GridViewColumn::for('showOrder')
                ->label('wcf.global.showOrder')
                ->renderer(new NumberColumnRenderer())
                ->filter(IntegerFilter::class)
                ->sortable()
        ]);

        $provider = new LabelGroupInteractions();
        $provider->prependInteractions([
            new EditInteraction(LabelGroupEditForm::class),
            new Divider(),
        ]);
        $this->setInteractionProvider($provider);

        $this->setDefaultSortField('showOrder');
        $this->addRowLink(new GridViewRowLink(LabelGroupEditForm::class));
    }

    #[\Override]
    public function isAccessible(): bool
    {
        return WCF::getSession()->hasPermission('admin.content.label.canManageLabel');
    }

    #[\Override]
    protected function createObjectList(): L10nLabelGroupList
    {
        $list = new L10nLabelGroupList();
        if ($list->sqlSelects !== '') {
            $list->sqlSelects .= ', ';
        }

        $list->sqlSelects .= '(
            SELECT  COUNT(*)
            FROM    wcf1_label
            WHERE   groupID = label_group.groupID
        ) AS labels';

        return $list;
    }

    #[\Override]
    protected function getInitializedEvent(): LabelGroupGridViewInitialized
    {
        return new LabelGroupGridViewInitialized($this);
    }

    private function subSelectLabels(): string
    {
        return "(
            SELECT  COUNT(*)
            FROM    wcf1_label
            WHERE   groupID = label_group.groupID
        )";
    }
}
