<?php

namespace wcf\system\gridView\admin;

use wcf\acp\form\PaidSubscriptionEditForm;
use wcf\data\DatabaseObject;
use wcf\data\paid\subscription\L10nPaidSubscriptionList;
use wcf\data\paid\subscription\PaidSubscription;
use wcf\event\gridView\admin\PaidSubscriptionGridViewInitialized;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\gridView\AbstractGridView;
use wcf\system\gridView\GridViewColumn;
use wcf\system\gridView\GridViewRowLink;
use wcf\system\gridView\renderer\NumberColumnRenderer;
use wcf\system\gridView\renderer\ObjectIdColumnRenderer;
use wcf\system\interaction\admin\PaidSubscriptionInteractions;
use wcf\system\interaction\Divider;
use wcf\system\interaction\EditInteraction;
use wcf\system\interaction\ToggleInteraction;
use wcf\system\payment\method\PaymentMethodHandler;
use wcf\system\view\filter\FloatFilter;
use wcf\system\view\filter\IntegerFilter;
use wcf\system\view\filter\L10nTextFilter;
use wcf\system\view\filter\SelectFilter;
use wcf\system\WCF;

/**
 * Grid view for the list of paid subscriptions.
 *
 * @author      Olaf Braun
 * @copyright   2001-2025 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 *
 * @extends AbstractGridView<PaidSubscription, L10nPaidSubscriptionList>
 */
#[RequiresAcpAuthentication]
final class PaidSubscriptionGridView extends AbstractGridView
{
    public function __construct()
    {
        $this->addColumns([
            GridViewColumn::for('subscriptionID')
                ->label('wcf.global.objectID')
                ->renderer(new ObjectIdColumnRenderer())
                ->sortable(),
            GridViewColumn::for('title')
                ->label('wcf.global.title')
                ->titleColumn()
                ->filter(new L10nTextFilter(
                    PaidSubscription::getL10nDefinition(),
                    'title',
                    'title',
                    'wcf.global.title',
                ))
                ->sortable(sortByDatabaseColumn: 'title'),
            GridViewColumn::for('cost')
                ->label('wcf.acp.paidSubscription.cost')
                ->sortable()
                ->filter(FloatFilter::class)
                ->renderer(
                    new class extends NumberColumnRenderer {
                        #[\Override]
                        public function render(mixed $value, DatabaseObject $row): string
                        {
                            \assert($row instanceof PaidSubscription);
                            $locale = WCF::getLanguage()->getLocale();

                            return \NumberFormatter::create($locale, \NumberFormatter::CURRENCY)
                                ->formatCurrency((float)$row->cost, $row->currency);
                        }
                    }
                ),
            GridViewColumn::for('subscriptionLength')
                ->label('wcf.acp.paidSubscription.subscriptionLength')
                ->sortable()
                ->renderer(
                    new class extends NumberColumnRenderer {
                        #[\Override]
                        public function render(mixed $value, DatabaseObject $row): string
                        {
                            \assert($row instanceof PaidSubscription);
                            if ($row->subscriptionLength === 0) {
                                return '&infin;';
                            }

                            return \sprintf(
                                "%d %s",
                                $row->subscriptionLength,
                                WCF::getLanguage()->get(
                                    "wcf.acp.paidSubscription.subscriptionLengthUnit." . $row->subscriptionLengthUnit
                                )
                            );
                        }
                    }
                ),
            GridViewColumn::for('showOrder')
                ->label('wcf.global.showOrder')
                ->sortable()
                ->renderer(new NumberColumnRenderer())
                ->filter(IntegerFilter::class)
        ]);

        $this->addAvailableFilters([
            new L10nTextFilter(
                PaidSubscription::getL10nDefinition(),
                'description',
                'description',
                'wcf.global.description',
            ),
            new SelectFilter(
                $this->getAvailableCurrencies(),
                'currency',
                'wcf.acp.paidSubscription.currency',
                labelLanguageItems: false
            ),
        ]);
        $provider = new PaidSubscriptionInteractions();
        $provider->prependInteractions([
            new EditInteraction(PaidSubscriptionEditForm::class),
            new Divider(),
        ]);
        $this->setInteractionProvider($provider);
        $this->addQuickInteraction(
            new ToggleInteraction(
                'enable',
                'core/paid-subscriptions/%s/enable',
                'core/paid-subscriptions/%s/disable'
            )
        );

        $this->setDefaultSortField('showOrder');
        $this->addRowLink(new GridViewRowLink(PaidSubscriptionEditForm::class));
    }

    /**
     * @return string[]
     */
    private function getAvailableCurrencies(): array
    {
        $availableCurrencies = [];
        foreach (PaymentMethodHandler::getInstance()->getPaymentMethods() as $paymentMethod) {
            $availableCurrencies = \array_merge(
                $availableCurrencies,
                $paymentMethod->getSupportedCurrencies()
            );
        }

        $availableCurrencies = \array_unique($availableCurrencies);
        \sort($availableCurrencies);

        return \array_combine($availableCurrencies, $availableCurrencies);
    }

    #[\Override]
    public function isAccessible(): bool
    {
        return \MODULE_PAID_SUBSCRIPTION !== 0
            && WCF::getSession()->hasPermission('admin.paidSubscription.canManageSubscription');
    }

    #[\Override]
    protected function createObjectList(): L10nPaidSubscriptionList
    {
        return new L10nPaidSubscriptionList();
    }

    #[\Override]
    protected function getInitializedEvent(): PaidSubscriptionGridViewInitialized
    {
        return new PaidSubscriptionGridViewInitialized($this);
    }
}
