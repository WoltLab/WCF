/**
 * Handles bulk interactions that call an RPC endpoint.
 *
 * @author Marcel Werk
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */
define(["require", "exports", "WoltLabSuite/Core/Api/DeleteObject", "WoltLabSuite/Core/Api/PostObject", "../Confirmation", "WoltLabSuite/Core/Component/Snackbar"], function (require, exports, DeleteObject_1, PostObject_1, Confirmation_1, Snackbar_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
    async function handleRpcInteraction(container, objectIds, endpoint, label, confirmationType, customConfirmationMessage = "", affectedObjects = [], isDangerous = false) {
        const confirmationResult = await (0, Confirmation_1.handleConfirmation)("", confirmationType, customConfirmationMessage, affectedObjects, isDangerous);
        if (!confirmationResult.result) {
            return;
        }
        const length = objectIds.length;
        const snackbar = (0, Snackbar_1.showProgressSnackbar)(label, length);
        try {
            for (let i = 0; i < length; i++) {
                const objectEndpoint = endpoint.replace(/%s/, objectIds[i].toString());
                const result = confirmationType === Confirmation_1.ConfirmationType.Delete
                    ? await (0, DeleteObject_1.deleteObject)(objectEndpoint)
                    : await (0, PostObject_1.postObject)(objectEndpoint, confirmationResult.reason ? { reason: confirmationResult.reason } : undefined);
                // The requests for the remaining objects would be rejected for the same reason. The
                // selection is kept to allow the user to repeat the action.
                if (!result.ok && result.error.code === "acp_reauthentication_required") {
                    result.unwrap();
                }
                snackbar.setIteration(i + 1);
                if (!result.ok) {
                    continue;
                }
                const element = container.querySelector(`[data-object-id="${objectIds[i]}"]`);
                if (!element) {
                    continue;
                }
                if (confirmationType === Confirmation_1.ConfirmationType.Delete) {
                    element.dispatchEvent(new CustomEvent("interaction:remove", {
                        bubbles: true,
                    }));
                }
                else {
                    element.dispatchEvent(new CustomEvent("interaction:invalidate", {
                        bubbles: true,
                    }));
                }
            }
        }
        catch (error) {
            snackbar.element.close();
            throw error;
        }
        snackbar.markAsDone();
        container.dispatchEvent(new CustomEvent("interaction:reset-selection"));
        container.dispatchEvent(new CustomEvent("interaction:bulk-completed"));
    }
    function setup(identifier, container) {
        container.addEventListener("bulk-interaction", (event) => {
            if (event.detail.bulkInteraction === identifier) {
                void handleRpcInteraction(container, JSON.parse(event.detail.objectIds), event.detail.endpoint, event.detail.label, event.detail.confirmationType, event.detail.confirmationMessage, (0, Confirmation_1.parseAffectedObjects)(event.detail.affectedObjects), event.detail.isDangerous !== undefined);
            }
        });
    }
});
