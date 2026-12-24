<?php

namespace wcf\command\template;

use wcf\data\template\Template;
use wcf\data\template\TemplateBuilder;
use wcf\event\template\TemplateCreated;
use wcf\system\event\EventHandler;
use wcf\system\template\TemplateEngine;

/**
 * Creates a template.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class CreateTemplate
{
    public function __construct(
        private readonly TemplateBuilder $builder,
    ) {}

    public function __invoke(): Template
    {
        $template = $this->builder->create();

        TemplateEngine::resetUpToDateTemplates();

        EventHandler::getInstance()->fire(new TemplateCreated(
            $template,
            $this->builder
        ));

        return $template;
    }
}
