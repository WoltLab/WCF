/**
 * @woltlabExcludeBundle all
 */
define(["require", "exports", "tslib", "WoltLabSuite/Core/Language", "../../StringUtil", "../../Dom/Change/Listener", "../../Dom/Util", "../User/Search/Input"], function (require, exports, tslib_1, Language_1, StringUtil, Listener_1, Util_1, Input_1) {
    "use strict";
    StringUtil = tslib_1.__importStar(StringUtil);
    Listener_1 = tslib_1.__importDefault(Listener_1);
    Util_1 = tslib_1.__importDefault(Util_1);
    Input_1 = tslib_1.__importDefault(Input_1);
    class UiAclSimple {
        list;
        searchField;
        prefix;
        inputName;
        searchInput;
        constructor(prefix, inputName) {
            this.prefix = prefix || "";
            this.inputName = inputName || "aclValues";
            const container = document.getElementById(this.prefix + "aclInputContainer");
            const allowAll = document.getElementById(this.prefix + "aclAllowAll");
            const grantSelected = document.getElementById(this.prefix + "aclAllowAll_no");
            const denySelected = document.getElementById(this.prefix + "aclDenySelected");
            const invertPermissions = document.getElementById(this.prefix + "invertPermissions");
            const updateMode = () => {
                if (allowAll.checked) {
                    Util_1.default.hide(container);
                }
                else {
                    Util_1.default.show(container);
                }
                const invert = denySelected !== null && denySelected.checked;
                if (invertPermissions) {
                    invertPermissions.value = invert ? "1" : "0";
                }
                document.getElementById(this.prefix + "aclSearchInputLabel").textContent = (0, Language_1.getPhrase)(invert ? "wcf.acl.access.denied" : "wcf.acl.access.granted");
            };
            for (const input of [allowAll, grantSelected, denySelected]) {
                input?.addEventListener("change", () => updateMode());
            }
            this.list = document.getElementById(this.prefix + "aclAccessList");
            this.list.querySelectorAll(".aclChip__remove").forEach((button) => {
                button.addEventListener("click", (event) => this.removeItem(event));
            });
            const excludedSearchValues = [];
            this.list.querySelectorAll(".aclChip__label").forEach((label) => {
                excludedSearchValues.push(label.textContent);
            });
            this.searchField = document.getElementById(this.prefix + "aclSearchInput");
            this.searchInput = new Input_1.default(this.searchField, {
                callbackSelect: this.select.bind(this),
                includeUserGroups: true,
                excludedSearchValues: excludedSearchValues,
                preventSubmit: true,
            });
            Listener_1.default.trigger();
        }
        select(listItem) {
            const type = listItem.dataset.type;
            const label = listItem.dataset.label;
            const objectId = listItem.dataset.objectId;
            const iconName = type === "group" ? "users" : "user";
            const html = `<fa-icon name="${iconName}"></fa-icon>
      <span class="aclChip__label">${StringUtil.escapeHTML(label)}</span>
      <button type="button" class="aclChip__remove jsTooltip" title="${(0, Language_1.getPhrase)("wcf.acl.access.remove", { label })}">
        <fa-icon name="xmark"></fa-icon>
      </button>
      <input type="hidden" name="${this.inputName}[${type}][]" value="${objectId}">`;
            const item = document.createElement("li");
            item.classList.add("aclChip");
            item.innerHTML = html;
            const firstUser = this.list.querySelector('fa-icon[name="user"]');
            if (firstUser === null) {
                this.list.appendChild(item);
            }
            else {
                this.list.insertBefore(item, firstUser.parentNode);
            }
            this.searchInput.addExcludedSearchValues(label);
            const removeButton = item.querySelector(".aclChip__remove");
            removeButton.addEventListener("click", (event) => this.removeItem(event));
            Listener_1.default.trigger();
            return false;
        }
        removeItem(event) {
            const target = event.currentTarget;
            const item = target.parentElement;
            const label = item.querySelector(".aclChip__label");
            this.searchInput.removeExcludedSearchValues(label.textContent);
            item.remove();
            // The removed button had the focus.
            this.searchField.focus();
        }
    }
    return UiAclSimple;
});
