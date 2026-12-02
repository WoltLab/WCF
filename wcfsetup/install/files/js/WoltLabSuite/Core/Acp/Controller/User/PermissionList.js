/**
 * Handles the overview of the effective permissions of a user: Editing the
 * values of a permission for the user's groups and filtering the list of
 * permissions by a search term.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */
define(["require", "exports", "tslib", "WoltLabSuite/Core/Component/Dialog", "WoltLabSuite/Core/Component/Snackbar", "WoltLabSuite/Core/Dom/Change/Listener", "WoltLabSuite/Core/Dom/Util", "WoltLabSuite/Core/Environment"], function (require, exports, tslib_1, Dialog_1, Snackbar_1, Listener_1, Util_1, Environment_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
    Listener_1 = tslib_1.__importDefault(Listener_1);
    Util_1 = tslib_1.__importDefault(Util_1);
    const searchingClassName = "userPermissionList--searching";
    async function editPermission(container, endpoint) {
        const { ok, result } = await (0, Dialog_1.dialogFactory)().usingFormBuilder().fromEndpoint(endpoint);
        if (!ok) {
            return;
        }
        for (const [optionId, html] of Object.entries(result.items)) {
            const item = container.querySelector(`.userPermission[data-option-id="${optionId}"]`);
            if (item === null) {
                continue;
            }
            const fragment = Util_1.default.createFragmentFromHtml(html);
            const newItem = fragment.firstElementChild;
            newItem.hidden = item.hidden;
            item.replaceWith(newItem);
        }
        Listener_1.default.trigger();
        (0, Snackbar_1.showDefaultSuccessSnackbar)();
    }
    function getSearchText(item) {
        return [
            item.dataset.optionName,
            item.querySelector(".userPermission__title")?.textContent ?? "",
            item.querySelector(".userPermission__description")?.textContent ?? "",
        ]
            .join(" ")
            .toLowerCase();
    }
    function resetFilter(content, noResults) {
        content.classList.remove(searchingClassName);
        content
            .querySelectorAll(".userPermission, .userPermissionList__section, .userPermissionList__category")
            .forEach((element) => {
            element.hidden = false;
        });
        noResults.hidden = true;
    }
    function filter(content, noResults, searchTerm) {
        const value = searchTerm.trim().toLowerCase();
        if (value === "") {
            resetFilter(content, noResults);
            return;
        }
        content.classList.add(searchingClassName);
        let hasMatches = false;
        content.querySelectorAll(".userPermission").forEach((item) => {
            const isMatch = getSearchText(item).includes(value);
            item.hidden = !isMatch;
            if (isMatch) {
                hasMatches = true;
            }
        });
        // Hide the sections and categories that do not contain any matches,
        // categories are nested, so the inner ones must be processed first.
        for (const selector of [".userPermissionList__section", ".userPermissionList__category"]) {
            Array.from(content.querySelectorAll(selector))
                .reverse()
                .forEach((element) => {
                element.hidden = element.querySelector(".userPermission:not([hidden])") === null;
            });
        }
        noResults.hidden = hasMatches;
    }
    function setupFilter(container) {
        const input = container.querySelector("#userPermissionListFilter");
        const content = container.querySelector(".userPermissionList__content");
        const noResults = container.querySelector(".userPermissionList__noResults");
        input.addEventListener("input", () => filter(content, noResults, input.value));
        input.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && input.value !== "") {
                event.preventDefault();
                input.value = "";
                resetFilter(content, noResults);
            }
        });
        if (!(0, Environment_1.touch)()) {
            input.focus();
        }
    }
    function setup(container) {
        container.addEventListener("click", (event) => {
            const button = event.target.closest(".userPermission__edit");
            if (button === null) {
                return;
            }
            event.preventDefault();
            void editPermission(container, button.dataset.endpoint);
        });
        setupFilter(container);
    }
});
