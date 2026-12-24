<?php

namespace wcf\command\template;

use wcf\data\template\Template;
use wcf\data\template\TemplateBuilder;
use wcf\event\template\TemplateUpdated;
use wcf\system\event\EventHandler;
use wcf\system\template\TemplateEngine;

/**
 * Updates a template.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UpdateTemplate
{
    public function __construct(
        private readonly TemplateBuilder $builder,
    ) {}

    public function __invoke(): Template
    {
        $oldTemplate = $this->builder->getExistingObject();
        $template = $this->builder->update();

        if (
            $template->templateName !== $oldTemplate->templateName
            || $template->templateGroupID !== $oldTemplate->templateGroupID
        ) {
            new DeleteCompiledTemplates()();
        } else {
            TemplateEngine::resetUpToDateTemplates();
        }

        EventHandler::getInstance()->fire(new TemplateUpdated(
            $template,
            $this->builder
        ));

        return $template;
    }
}
