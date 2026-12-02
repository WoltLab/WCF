/**
 * Data handler for the values of a user group option for multiple user groups.
 *
 * The form elements are provided by the user group option types and use the
 * name of the option, the elements are renamed to be unique per user group.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */
define(["require", "exports", "tslib", "./Field"], function (require, exports, tslib_1, Field_1) {
    "use strict";
    Field_1 = tslib_1.__importDefault(Field_1);
    // Groups that implicitly allow all BBCodes, see `userGroupOption.tpl`.
    const GROUP_TYPES_WITHOUT_HTML_RESTRICTION = ["1", "2", "3"];
    class UserGroupOptionValues extends Field_1.default {
        init(fieldId) {
            super.init(fieldId);
            this.getGroups().forEach((group) => this.prepareGroup(group));
        }
        getGroups() {
            return Array.from(this._field.querySelectorAll(".userGroupOptionValues__group[data-group-id]"));
        }
        getFormElements(group) {
            return Array.from(group.querySelectorAll("input, select, textarea")).filter((element) => element.name !== "");
        }
        prepareGroup(group) {
            const groupId = group.dataset.groupId;
            this.getFormElements(group).forEach((element) => {
                const isList = element.name.endsWith("[]");
                element.name = `${this._fieldId}[${groupId}]${isList ? "[]" : ""}`;
                // Radio buttons of all groups initially share the same name, which
                // causes the browser to only keep the last checked one.
                if (element instanceof HTMLInputElement && (element.type === "checkbox" || element.type === "radio")) {
                    element.checked = element.defaultChecked;
                }
                if (element.id !== "") {
                    const id = `${element.id}_${this._fieldId}_${groupId}`;
                    group.querySelectorAll(`label[for="${CSS.escape(element.id)}"]`).forEach((label) => {
                        label.setAttribute("for", id);
                    });
                    element.id = id;
                }
            });
            if (GROUP_TYPES_WITHOUT_HTML_RESTRICTION.includes(group.dataset.groupType)) {
                group.querySelectorAll(".jsBbcodeSelectOptionHtml").forEach((label) => {
                    label.querySelector('input[type="checkbox"]').checked = true;
                    label.hidden = true;
                });
            }
        }
        getGroupValue(group) {
            let value = undefined;
            let list = undefined;
            this.getFormElements(group).forEach((element) => {
                if (element.name.endsWith("[]")) {
                    list ??= [];
                    if (element instanceof HTMLSelectElement) {
                        Array.from(element.selectedOptions).forEach((option) => list.push(option.value));
                    }
                    else if (element instanceof HTMLInputElement && (element.type === "checkbox" || element.type === "radio")) {
                        if (element.checked) {
                            list.push(element.value);
                        }
                    }
                    else {
                        list.push(element.value);
                    }
                    return;
                }
                if (element instanceof HTMLInputElement && (element.type === "checkbox" || element.type === "radio")) {
                    if (element.checked) {
                        value = element.value;
                    }
                }
                else {
                    value = element.value;
                }
            });
            return list ?? value ?? "";
        }
        _getData() {
            const values = {};
            this.getGroups().forEach((group) => {
                values[group.dataset.groupId] = this.getGroupValue(group);
            });
            return {
                [this._fieldId]: values,
            };
        }
    }
    return UserGroupOptionValues;
});
