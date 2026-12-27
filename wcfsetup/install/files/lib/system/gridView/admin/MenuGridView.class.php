<?php

namespace wcf\system\gridView\admin;

use wcf\acp\form\MenuEditForm;
use wcf\acp\page\MenuItemListPage;
use wcf\data\box\Box;
use wcf\data\DatabaseObject;
use wcf\data\menu\I18nMenuList;
use wcf\data\menu\Menu;
use wcf\event\gridView\admin\MenuGridViewInitialized;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\gridView\AbstractGridView;
use wcf\system\gridView\GridViewColumn;
use wcf\system\gridView\GridViewRowLink;
use wcf\system\gridView\renderer\AbstractColumnRenderer;
use wcf\system\gridView\renderer\ILinkColumnRenderer;
use wcf\system\gridView\renderer\NumberColumnRenderer;
use wcf\system\gridView\renderer\ObjectIdColumnRenderer;
use wcf\system\gridView\renderer\PhraseColumnRenderer;
use wcf\system\interaction\admin\MenuInteractions;
use wcf\system\interaction\Divider;
use wcf\system\interaction\EditInteraction;
use wcf\system\interaction\ToggleInteraction;
use wcf\system\request\LinkHandler;
use wcf\system\view\filter\I18nTextFilter;
use wcf\system\view\filter\IntegerFilter;
use wcf\system\view\filter\SelectFilter;
use wcf\system\WCF;

/**
 * Grid view for the list of menus.
 *
 * @author      Olaf Braun
 * @copyright   2001-2025 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 *
 * @extends AbstractGridView<Menu, I18nMenuList>
 */
#[RequiresAcpAuthentication]
final class MenuGridView extends AbstractGridView
{
    public function __construct()
    {
        $this->addColumns([
            GridViewColumn::for("menuID")
                ->label("wcf.global.objectID")
                ->renderer(new ObjectIdColumnRenderer())
                ->sortable(),
            GridViewColumn::for("title")
                ->label("wcf.global.name")
                ->titleColumn()
                ->renderer(new PhraseColumnRenderer())
                ->filter(I18nTextFilter::class)
                ->sortable(sortByDatabaseColumn: "titleI18n"),
            GridViewColumn::for("items")
                ->label("wcf.acp.menu.item.list")
                ->filter(new IntegerFilter('items', 'wcf.acp.menu.item.list', $this->subSelectItems()))
                ->renderer(new class extends NumberColumnRenderer implements ILinkColumnRenderer {
                    #[\Override]
                    public function render(mixed $value, DatabaseObject $row): string
                    {
                        if ((int)$value === 0) {
                            return parent::render($value, $row);
                        }

                        return \sprintf(
                            '<a href="%s">%s</a>',
                            LinkHandler::getInstance()->getControllerLink(MenuItemListPage::class, ['object' => $row]),
                            parent::render($value, $row)
                        );
                    }
                })
                ->sortable(sortByDatabaseColumn: $this->subSelectItems(), defaultSortOrder: 'DESC'),
            GridViewColumn::for("position")
                ->label("wcf.acp.box.position")
                ->filter(
                    new SelectFilter(
                        \array_combine(
                            Box::$availableMenuPositions,
                            \array_map(static function (string $position): string {
                                return 'wcf.acp.box.position.' . $position;
                            }, Box::$availableMenuPositions)
                        ),
                        'position',
                        'wcf.acp.box.position',
                        $this->subSelectPosition()
                    )
                )
                ->renderer(
                    new class extends AbstractColumnRenderer {
                        #[\Override]
                        public function render(mixed $value, DatabaseObject $row): string
                        {
                            return WCF::getLanguage()->get("wcf.acp.box.position." . $value);
                        }
                    }
                )
                ->sortable(sortByDatabaseColumn: $this->subSelectPosition()),
            GridViewColumn::for("showOrder")
                ->label("wcf.global.showOrder")
                ->filter(new IntegerFilter('showOrder', 'wcf.global.showOrder', $this->subSelectShowOrder()))
                ->renderer(new NumberColumnRenderer())
                ->sortable(sortByDatabaseColumn: $this->subSelectShowOrder()),
        ]);

        $provider = new MenuInteractions();
        $provider->prependInteractions([
            new EditInteraction(MenuEditForm::class),
            new Divider(),
        ]);
        $this->setInteractionProvider($provider);

        $this->addQuickInteraction(new ToggleInteraction(
            'enable',
            'core/menus/%s/enable',
            'core/menus/%s/disable',
            isAvailableCallback: static fn(Menu $menu) => !$menu->isMainMenu()
        ));

        $this->setDefaultSortField("title");
        $this->addRowLink(new GridViewRowLink(MenuEditForm::class));
    }

    private function subSelectItems(): string
    {
        return "(
            SELECT  COUNT(*)
            FROM    wcf1_menu_item
            WHERE   menuID = menu.menuID
        )";
    }

    #[\Override]
    public function isAccessible(): bool
    {
        return WCF::getSession()->hasPermission("admin.content.cms.canManageMenu");
    }

    #[\Override]
    protected function createObjectList(): I18nMenuList
    {
        $list = new I18nMenuList();
        if ($list->sqlSelects !== '') {
            $list->sqlSelects .= ', ';
        }

        $list->sqlSelects .= \sprintf(
            "%s as items, %s as position, %s as showOrder, %s as isDisabled",
            $this->subSelectItems(),
            $this->subSelectPosition(),
            $this->subSelectShowOrder(),
            $this->subSelectIsDisabled()
        );

        return $list;
    }

    private function subSelectPosition(): string
    {
        return " (
            SELECT  position
            FROM    wcf1_box
            WHERE   menuID = menu.menuID
        )";
    }

    private function subSelectShowOrder(): string
    {
        return "(
            SELECT  showOrder
            FROM    wcf1_box
            WHERE   menuID = menu.menuID
        )";
    }

    private function subSelectIsDisabled(): string
    {
        return "(
            SELECT  isDisabled
            FROM    wcf1_box
            WHERE   menuID = menu.menuID
        )";
    }

    #[\Override]
    protected function getInitializedEvent(): MenuGridViewInitialized
    {
        return new MenuGridViewInitialized($this);
    }
}
