<?php

namespace wcf\system\gridView\admin;

use wcf\acp\form\UserOptionEditForm;
use wcf\data\DatabaseObject;
use wcf\data\user\option\L10nUserOptionList;
use wcf\data\user\option\UserOption;
use wcf\data\user\option\UserOptionList;
use wcf\event\gridView\admin\UserOptionGridViewInitialized;
use wcf\system\cache\builder\UserOptionCacheBuilder;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\gridView\AbstractGridView;
use wcf\system\gridView\GridViewColumn;
use wcf\system\gridView\GridViewRowLink;
use wcf\system\gridView\renderer\DefaultColumnRenderer;
use wcf\system\gridView\renderer\NumberColumnRenderer;
use wcf\system\gridView\renderer\ObjectIdColumnRenderer;
use wcf\system\interaction\admin\UserOptionInteractions;
use wcf\system\interaction\bulk\admin\UserOptionBulkInteractions;
use wcf\system\interaction\Divider;
use wcf\system\interaction\EditInteraction;
use wcf\system\interaction\ToggleInteraction;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Grid view for the list of user options.
 *
 * @author      Marcel Werk
 * @copyright   2001-2024 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 *
 * @extends AbstractGridView<UserOption, UserOptionList>
 */
#[RequiresAcpAuthentication]
final class UserOptionGridView extends AbstractGridView
{
    public function __construct()
    {
        $this->addColumns([
            GridViewColumn::for('optionID')
                ->label('wcf.global.objectID')
                ->renderer(new ObjectIdColumnRenderer())
                ->sortable(),
            GridViewColumn::for('title')
                ->label('wcf.global.name')
                ->titleColumn()
                ->sortable(sortByDatabaseColumn: 'title'),
            GridViewColumn::for('categoryName')
                ->label('wcf.global.category')
                ->sortable()
                ->renderer([
                    new class extends DefaultColumnRenderer {
                        #[\Override]
                        public function render(mixed $value, DatabaseObject $row): string
                        {
                            \assert($row instanceof UserOption);

                            $category = UserOptionCacheBuilder::getInstance()->getData([], 'categories')[$row->categoryName] ?? null;

                            return StringUtil::encodeHTML($category?->getTitle() ?? $row->categoryName);
                        }
                    }
                ]),
            GridViewColumn::for('optionType')
                ->label('wcf.acp.user.option.optionType')
                ->sortable(),
            GridViewColumn::for('showOrder')
                ->label('wcf.global.showOrder')
                ->sortable()
                ->renderer(new NumberColumnRenderer()),
        ]);

        $provider = new UserOptionInteractions();
        $provider->prependInteractions([
            new EditInteraction(UserOptionEditForm::class),
            new Divider(),
        ]);
        $this->setInteractionProvider($provider);
        $this->setBulkInteractionProvider(new UserOptionBulkInteractions());
        $this->addQuickInteraction(
            new ToggleInteraction(
                'enable',
                'core/users/options/%s/enable',
                'core/users/options/%s/disable'
            )
        );
        $this->addRowLink(new GridViewRowLink(UserOptionEditForm::class));
        $this->setDefaultSortField('showOrder');
    }

    #[\Override]
    public function isAccessible(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canManageUserOption');
    }

    #[\Override]
    protected function createObjectList(): UserOptionList
    {
        $list = new L10nUserOptionList();
        $list->getConditionBuilder()->add(
            "user_option.categoryName IN (
                SELECT  categoryName
                FROM    wcf" . \WCF_N . "_user_option_category
                WHERE   parentCategoryName = ?
            )",
            ['profile']
        );

        return $list;
    }

    #[\Override]
    protected function getInitializedEvent(): UserOptionGridViewInitialized
    {
        return new UserOptionGridViewInitialized($this);
    }
}
