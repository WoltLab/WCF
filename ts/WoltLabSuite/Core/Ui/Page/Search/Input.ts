/**
 * Suggestions for page object ids with external response data processing.
 *
 * @author  Alexander Ebert
 * @copyright  2001-2019 WoltLab GmbH
 * @license  GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @woltlabExcludeBundle all
 */

import UiSearchInput from "../../Search/Input";
import { SearchInputOptions } from "../../Search/Data";
import { PageObject, searchPageObjects } from "../../../Api/Pages/SearchPageObjects";

type CallbackSuccess = (objects: PageObject[]) => void;

interface PageSearchOptions extends SearchInputOptions {
  callbackSuccess: CallbackSuccess;
}

class UiPageSearchInput extends UiSearchInput {
  private readonly callbackSuccess: CallbackSuccess;
  private pageId = 0;
  private searchCounter = 0;

  constructor(element: HTMLInputElement, options: PageSearchOptions) {
    if (typeof options.callbackSuccess !== "function") {
      throw new Error("Expected a valid callback function for 'callbackSuccess'.");
    }

    super(element, options);

    this.callbackSuccess = options.callbackSuccess;
  }

  /**
   * Sets the target page id.
   */
  setPageId(pageId: number): void {
    this.pageId = pageId;

    // Discard the results of a pending request for the previous page.
    this.searchCounter++;
  }

  protected search(value: string): void {
    void this.searchObjects(value);
  }

  private async searchObjects(value: string): Promise<void> {
    const searchId = ++this.searchCounter;
    const objects = await searchPageObjects(this.pageId, value);

    // A newer search has been started in the meantime.
    if (searchId !== this.searchCounter) {
      return;
    }

    this.callbackSuccess(objects);
  }
}

export = UiPageSearchInput;
