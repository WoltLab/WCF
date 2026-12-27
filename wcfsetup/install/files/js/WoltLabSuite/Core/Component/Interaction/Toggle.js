/**
 * Handles a toggle interaction.
 *
 * @author Marcel Werk
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */
define(["require", "exports", "WoltLabSuite/Core/Helper/Selector", "WoltLabSuite/Core/Api/PostObject"], function (require, exports, Selector_1, PostObject_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
    async function handleToggle(checked, enableEndpoint, disableEndpoint) {
        (await (0, PostObject_1.postObject)(checked ? enableEndpoint : disableEndpoint)).unwrap();
    }
    function setup(identifier, container) {
        (0, Selector_1.wheneverFirstSeen)(`#${container.id} [data-interaction="${identifier}"]`, (toggleButton) => {
            let savedState = toggleButton.hasAttribute("checked");
            let isReverting = false;
            toggleButton.addEventListener("change", (event) => {
                // Changing the state through code fires this event too.
                if (isReverting) {
                    return;
                }
                const checked = event.detail.checked;
                void handleToggle(checked, toggleButton.dataset.enableEndpoint, toggleButton.dataset.disableEndpoint).then(() => {
                    savedState = checked;
                }, (error) => {
                    isReverting = true;
                    toggleButton.checked = savedState;
                    isReverting = false;
                    throw error;
                });
            });
        });
    }
});
