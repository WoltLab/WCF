/**
 * @woltlabExcludeBundle all
 */

import { getPhrase } from "WoltLabSuite/Core/Language";
import * as StringUtil from "../../StringUtil";
import DomChangeListener from "../../Dom/Change/Listener";
import DomUtil from "../../Dom/Util";
import UiUserSearchInput from "../User/Search/Input";

class UiAclSimple {
  private readonly list: HTMLUListElement;
  private readonly searchField: HTMLInputElement;
  private readonly prefix: string;
  private readonly inputName: string;
  private readonly searchInput: UiUserSearchInput;

  constructor(prefix?: string, inputName?: string) {
    this.prefix = prefix || "";
    this.inputName = inputName || "aclValues";

    const container = document.getElementById(this.prefix + "aclInputContainer")!;
    const allowAll = document.getElementById(this.prefix + "aclAllowAll") as HTMLInputElement;
    const grantSelected = document.getElementById(this.prefix + "aclAllowAll_no") as HTMLInputElement;
    const denySelected = document.getElementById(this.prefix + "aclDenySelected") as HTMLInputElement | null;
    const invertPermissions = document.getElementById(this.prefix + "invertPermissions") as HTMLInputElement | null;

    const updateMode = () => {
      if (allowAll.checked) {
        DomUtil.hide(container);
      } else {
        DomUtil.show(container);
      }

      const invert = denySelected !== null && denySelected.checked;
      if (invertPermissions) {
        invertPermissions.value = invert ? "1" : "0";
      }

      document.getElementById(this.prefix + "aclSearchInputLabel")!.textContent = getPhrase(
        invert ? "wcf.acl.access.denied" : "wcf.acl.access.granted",
      );
    };

    for (const input of [allowAll, grantSelected, denySelected]) {
      input?.addEventListener("change", () => updateMode());
    }

    this.list = document.getElementById(this.prefix + "aclAccessList") as HTMLUListElement;
    this.list.querySelectorAll<HTMLButtonElement>(".aclChip__remove").forEach((button) => {
      button.addEventListener("click", (event) => this.removeItem(event));
    });

    const excludedSearchValues: string[] = [];
    this.list.querySelectorAll(".aclChip__label").forEach((label) => {
      excludedSearchValues.push(label.textContent);
    });

    this.searchField = document.getElementById(this.prefix + "aclSearchInput") as HTMLInputElement;
    this.searchInput = new UiUserSearchInput(this.searchField, {
      callbackSelect: this.select.bind(this),
      includeUserGroups: true,
      excludedSearchValues: excludedSearchValues,
      preventSubmit: true,
    });

    DomChangeListener.trigger();
  }

  private select(listItem: HTMLLIElement): boolean {
    const type = listItem.dataset.type!;
    const label = listItem.dataset.label!;
    const objectId = listItem.dataset.objectId!;

    const iconName = type === "group" ? "users" : "user";
    const html = `<fa-icon name="${iconName}"></fa-icon>
      <span class="aclChip__label">${StringUtil.escapeHTML(label)}</span>
      <button type="button" class="aclChip__remove jsTooltip" title="${getPhrase("wcf.acl.access.remove", { label })}">
        <fa-icon name="xmark"></fa-icon>
      </button>
      <input type="hidden" name="${this.inputName}[${type}][]" value="${objectId}">`;

    const item = document.createElement("li");
    item.classList.add("aclChip");
    item.innerHTML = html;

    const firstUser = this.list.querySelector('fa-icon[name="user"]');
    if (firstUser === null) {
      this.list.appendChild(item);
    } else {
      this.list.insertBefore(item, firstUser.parentNode);
    }

    this.searchInput.addExcludedSearchValues(label);

    const removeButton = item.querySelector(".aclChip__remove") as HTMLButtonElement;
    removeButton.addEventListener("click", (event) => this.removeItem(event));

    DomChangeListener.trigger();

    return false;
  }

  private removeItem(event: MouseEvent): void {
    const target = event.currentTarget as HTMLButtonElement;
    const item = target.parentElement!;
    const label = item.querySelector(".aclChip__label")!;
    this.searchInput.removeExcludedSearchValues(label.textContent);

    item.remove();

    // The removed button had the focus.
    this.searchField.focus();
  }
}

export = UiAclSimple;
