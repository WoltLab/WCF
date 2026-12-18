/**
 * Executes the `edit` interaction of an interaction button on double click.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */
define(["require", "exports", "tslib", "WoltLabSuite/Core/Helper/Selector", "WoltLabSuite/Core/Ui/Dropdown/Simple"], function (require, exports, tslib_1, Selector_1, Simple_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
    Simple_1 = tslib_1.__importDefault(Simple_1);
    function getDropdownMenu(button) {
        if (button.dataset.target) {
            const dropdown = Simple_1.default.getDropdownMenu(button.dataset.target);
            if (dropdown) {
                return dropdown;
            }
        }
        return button.closest(".dropdown")?.querySelector(".dropdownMenu") ?? null;
    }
    function setup() {
        (0, Selector_1.wheneverFirstSeen)(".interactionButton", (button) => {
            button.addEventListener("dblclick", (event) => {
                const interaction = getDropdownMenu(button)
                    ?.querySelector('[data-interaction-identifier="edit"]')
                    ?.querySelector("a, button");
                if (!interaction) {
                    return;
                }
                event.preventDefault();
                interaction.click();
            });
        });
    }
});
