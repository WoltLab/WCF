/**
 * Provides helper functions to sort boxes per page.
 *
 * @author      Alexander Ebert
 * @copyright  2001-2019 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
define(["require", "exports", "tslib", "../../../Dom/Change/Listener", "WoltLabSuite/Core/Language", "../../../Ui/Confirmation", "WoltLabSuite/Core/Component/Snackbar", "WoltLabSuite/Core/Api/Pages/ResetBoxOrder", "WoltLabSuite/Core/Api/Pages/SetBoxOrder", "sortablejs"], function (require, exports, tslib_1, Listener_1, Language_1, UiConfirmation, Snackbar_1, ResetBoxOrder_1, SetBoxOrder_1, sortablejs_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.init = init;
    Listener_1 = tslib_1.__importDefault(Listener_1);
    UiConfirmation = tslib_1.__importStar(UiConfirmation);
    sortablejs_1 = tslib_1.__importDefault(sortablejs_1);
    class AcpUiPageBoxOrder {
        pageId;
        pbo;
        /**
         * Initializes the sorting capabilities.
         */
        constructor(pageId, boxes) {
            this.pageId = pageId;
            this.pbo = document.getElementById("pbo");
            boxes.forEach((boxData, position) => {
                const container = document.createElement("ul");
                boxData.forEach((box) => {
                    const item = document.createElement("li");
                    item.dataset.boxId = box.boxId.toString();
                    const sortableIndicator = document.createElement("fa-icon");
                    sortableIndicator.setIcon("up-down");
                    item.append(sortableIndicator, box.name);
                    if (box.isDisabled) {
                        const disabledIcon = document.createElement("fa-icon");
                        disabledIcon.setIcon("triangle-exclamation", true);
                        const tooltip = document.createElement("span");
                        tooltip.classList.add("jsTooltip");
                        tooltip.title = (0, Language_1.getPhrase)("wcf.acp.box.isDisabled");
                        tooltip.append(disabledIcon);
                        item.append(" ", tooltip);
                    }
                    container.appendChild(item);
                });
                if (boxData.length > 1) {
                    container.classList.add("pboSortable");
                    new sortablejs_1.default(container, {
                        animation: 150,
                        draggable: "li",
                        ghostClass: "sortablePlaceholder",
                    });
                }
                const wrapper = this.pbo.querySelector(`[data-placeholder="${position}"]`);
                wrapper.appendChild(container);
            });
            const submitButton = document.querySelector('button[data-type="submit"]');
            submitButton.addEventListener("click", (ev) => void this.save(ev));
            const buttonDiscard = document.querySelector(".jsButtonCustomShowOrder");
            if (buttonDiscard)
                buttonDiscard.addEventListener("click", (ev) => this.discard(ev));
            Listener_1.default.trigger();
        }
        /**
         * Saves the order of all boxes per position.
         */
        async save(event) {
            event.preventDefault();
            const positions = {};
            // collect data
            this.pbo.querySelectorAll("[data-placeholder]").forEach((position) => {
                const boxIds = Array.from(position.querySelectorAll("li"))
                    .map((element) => ~~element.dataset.boxId)
                    .filter((id) => id > 0);
                const placeholder = position.dataset.placeholder;
                positions[placeholder] = boxIds;
            });
            await (0, SetBoxOrder_1.setBoxOrder)(this.pageId, positions);
            (0, Snackbar_1.showDefaultSuccessSnackbar)();
        }
        /**
         * Shows an dialog to discard the individual box show order for this page.
         */
        discard(event) {
            event.preventDefault();
            UiConfirmation.show({
                confirm: () => {
                    void this.reset();
                },
                message: (0, Language_1.getPhrase)("wcf.acp.page.boxOrder.discard.confirmMessage"),
            });
        }
        async reset() {
            await (0, ResetBoxOrder_1.resetBoxOrder)(this.pageId);
            (0, Snackbar_1.showDefaultSuccessSnackbar)().addEventListener("snackbar:close", () => {
                window.location.reload();
            });
        }
    }
    let acpUiPageBoxOrder;
    /**
     * Initializes the sorting capabilities.
     */
    function init(pageId, boxes) {
        if (!acpUiPageBoxOrder) {
            acpUiPageBoxOrder = new AcpUiPageBoxOrder(pageId, boxes);
        }
    }
});
