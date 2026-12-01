/**
 * Handles the simple ACL input that grants or denies access to selected users
 * and user groups.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle all
 */
define(["require", "exports", "tslib", "WoltLabSuite/Core/Language", "WoltLabSuite/Core/Dom/Change/Listener", "WoltLabSuite/Core/Ui/User/Search/Input"], function (require, exports, tslib_1, Language_1, Listener_1, Input_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
    Listener_1 = tslib_1.__importDefault(Listener_1);
    Input_1 = tslib_1.__importDefault(Input_1);
    function getElement(id) {
        const element = document.getElementById(id);
        if (element === null) {
            throw new Error(`Unable to find the element '${id}'.`);
        }
        return element;
    }
    function createChip(type, label, objectId, inputName) {
        const icon = document.createElement("fa-icon");
        icon.setIcon(type === "group" ? "users" : "user");
        const labelElement = document.createElement("span");
        labelElement.classList.add("aclChip__label");
        labelElement.textContent = label;
        const removeIcon = document.createElement("fa-icon");
        removeIcon.setIcon("xmark");
        const removeButton = document.createElement("button");
        removeButton.type = "button";
        removeButton.classList.add("aclChip__remove", "jsTooltip");
        removeButton.title = (0, Language_1.getPhrase)("wcf.acl.access.remove", { label });
        removeButton.append(removeIcon);
        const input = document.createElement("input");
        input.type = "hidden";
        input.name = `${inputName}[${type}][]`;
        input.value = objectId;
        const chip = document.createElement("li");
        chip.classList.add("aclChip");
        chip.append(icon, labelElement, removeButton, input);
        return chip;
    }
    function setup(prefix = "", inputName = "aclValues") {
        const container = getElement(`${prefix}aclInputContainer`);
        const allowAll = getElement(`${prefix}aclAllowAll`);
        const denySelected = document.getElementById(`${prefix}aclDenySelected`);
        const invertPermissions = document.getElementById(`${prefix}invertPermissions`);
        const searchLabel = getElement(`${prefix}aclSearchInputLabel`);
        const list = getElement(`${prefix}aclAccessList`);
        const searchField = getElement(`${prefix}aclSearchInput`);
        allowAll.closest(".aclChoice").addEventListener("change", () => {
            container.hidden = allowAll.checked;
            const invert = denySelected?.checked === true;
            if (invertPermissions !== null) {
                invertPermissions.value = invert ? "1" : "0";
            }
            searchLabel.textContent = (0, Language_1.getPhrase)(invert ? "wcf.acl.access.denied" : "wcf.acl.access.granted");
        });
        const searchInput = new Input_1.default(searchField, {
            callbackSelect(item) {
                const { type, label, objectId } = item.dataset;
                const chip = createChip(type, label, objectId, inputName);
                // User groups are listed before users.
                const firstUser = list.querySelector('fa-icon[name="user"]')?.closest("li");
                if (firstUser) {
                    firstUser.before(chip);
                }
                else {
                    list.append(chip);
                }
                searchInput.addExcludedSearchValues(label);
                Listener_1.default.trigger();
                return false;
            },
            includeUserGroups: true,
            excludedSearchValues: Array.from(list.querySelectorAll(".aclChip__label"), (label) => label.textContent),
            preventSubmit: true,
        });
        list.addEventListener("click", (event) => {
            const removeButton = event.target.closest(".aclChip__remove");
            if (removeButton === null) {
                return;
            }
            const chip = removeButton.closest(".aclChip");
            searchInput.removeExcludedSearchValues(chip.querySelector(".aclChip__label").textContent);
            chip.remove();
            // The removed button had the focus.
            searchField.focus();
        });
        Listener_1.default.trigger();
    }
});
