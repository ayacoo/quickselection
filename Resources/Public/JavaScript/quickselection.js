/**
 * Quick Selection: list and previous/next buttons in the record edit views.
 *
 * Without changes the browser simply follows the button. With unsaved changes the
 * editor can cancel, discard the changes or save and continue.
 *
 * - Full edit form: "Save and continue" reuses the core "save and close" action and
 *   points its return URL to the target record.
 * - Contextual side panel (page module): the panel saves with the core "save" action;
 *   after the reload the target is opened, but only if the save succeeded.
 *
 * Keyboard shortcuts: Alt+PageUp (previous) and Alt+PageDown (next), also while typing in a field.
 *
 * Quick selection: the position ("3 / 12") opens a dropdown with the siblings. The items are
 * loaded via AJAX when it is opened. Up to 200 siblings the list is complete and the filter
 * works in the browser. With more, the list shows the 200 around the current record and the
 * filter searches all siblings on the server. The dropdown differs between the TYPO3 versions:
 *
 * - v14: the core turns dropdowns into native popovers (@typo3/backend/dropdown.js), so there
 *   are popover events ("beforetoggle"/"toggle") on the menu and any click inside closes it.
 * - v13: Bootstrap dropdowns (loaded with the modal), events "show.bs.dropdown" and
 *   "shown.bs.dropdown" on the toggle; "data-bs-auto-close" keeps it open for the filter.
 */
import DocumentService from '@typo3/core/document-service.js';
import FormEngine from '@typo3/backend/form-engine.js';
import Modal from '@typo3/backend/modal.js';
import Severity from '@typo3/backend/severity.js';
import RegularEvent from '@typo3/core/event/regular-event.js';
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import '@typo3/backend/element/icon-element.js';

const selector = '.t3js-quickselection[data-quickselection-url]';
const pendingStorageKey = 'ayacoo.quickselection.pending';
const pendingMaxAge = 30000;
const shortcutKeys = { PageUp: 'previous', PageDown: 'next' };
const quickMenuSelector = '.quickselection-menu';
// Where the extension renders its buttons: the doc header and the header of the side panel
const ownAreaSelector = '.module-docheader, .contextual-record-edit-actions';
// The rich text editor shows stored content in the same document
const editableContentSelector = '[contenteditable], .ck';
const uidPlaceholder = '___UID___';
const filterThreshold = 10;
// Delay of the server search of long lists after the last key stroke (ms)
const searchDelay = 300;

class Quickselection {
  constructor() {
    this.labels = {};
    this.mode = 'full';
    this.record = '';
    this.initialized = false;
    this.dialogOpen = false;
  }

  /**
   * Full edit form: the buttons are rendered server-side into the doc header.
   */
  initialize(labels) {
    this.labels = labels || {};
    if (this.initialized) {
      return;
    }
    this.initialized = true;

    new RegularEvent('click', (event, target) => {
      if (!this.isOwnElement(target)) {
        return;
      }
      event.preventDefault();
      this.navigate(target.dataset.quickselectionUrl);
    }).delegateTo(document, selector);

    // Capture phase, so the shortcut also works inside fields and the rich text editor
    window.addEventListener('keydown', (event) => this.handleShortcut(event), { capture: true });

    new RegularEvent('click', (event, target) => {
      if (!this.isOwnElement(target)) {
        return;
      }
      event.preventDefault();
      if (target.dataset.quickselectionUrl) {
        this.navigate(target.dataset.quickselectionUrl);
      }
    }).delegateTo(document, `${quickMenuSelector} .dropdown-item`);

    // TYPO3 v14: popover events on the menu; they do not bubble, hence the capture phase
    document.addEventListener('beforetoggle', (event) => {
      if (event.newState === 'open' && this.isQuickMenu(event.target)) {
        this.loadQuickSelection(event.target);
      }
    }, true);
    document.addEventListener('toggle', (event) => {
      if (event.newState === 'open' && this.isQuickMenu(event.target)) {
        this.focusQuickSelection(event.target);
      }
    }, true);

    // TYPO3 v13: Bootstrap dropdown events on the toggle
    document.addEventListener('show.bs.dropdown', (event) => {
      const menu = this.getQuickMenuOfToggle(event.target);
      if (menu !== null) {
        this.loadQuickSelection(menu);
      }
    });
    document.addEventListener('shown.bs.dropdown', (event) => {
      const menu = this.getQuickMenuOfToggle(event.target);
      if (menu !== null) {
        this.focusQuickSelection(menu);
      }
    });
  }

  /**
   * Only the buttons and lists of this extension count, not elements with the same classes and
   * attributes in stored rich text.
   */
  isOwnElement(element) {
    return element.closest(ownAreaSelector) !== null && element.closest(editableContentSelector) === null;
  }

  /**
   * Same origin and protocol as the backend, so neither external nor "javascript:" URLs
   */
  isBackendUrl(url) {
    if (typeof url !== 'string' || url === '') {
      return false;
    }
    try {
      const target = new URL(url, window.location.href);
      return target.origin === window.location.origin && target.protocol === window.location.protocol;
    } catch {
      return false;
    }
  }

  isQuickMenu(element) {
    return element instanceof HTMLElement && element.matches(quickMenuSelector) && this.isOwnElement(element);
  }

  getQuickMenuOfToggle(toggle) {
    if (!(toggle instanceof HTMLElement) || !toggle.matches('.t3js-quickselection-toggle')) {
      return null;
    }
    const menu = toggle.nextElementSibling;
    return this.isQuickMenu(menu) ? menu : null;
  }

  /**
   * v14: open popover, v13: Bootstrap adds "show"
   */
  isMenuOpen(menu) {
    if (menu.classList.contains('show')) {
      return true;
    }
    try {
      return menu.matches(':popover-open');
    } catch {
      // Browser without popover support
      return false;
    }
  }

  async loadQuickSelection(menu) {
    if (menu.dataset.state === 'loaded' || menu.dataset.state === 'loading') {
      return;
    }
    const toggle = menu.previousElementSibling;
    menu.dataset.state = 'loading';
    menu.replaceChildren(this.createInfo(this.labels.quickLoading));
    try {
      const response = await new AjaxRequest(toggle.dataset.quickselectionItemsUrl).get();
      const data = await response.resolve();
      this.renderQuickSelection(menu, toggle, data);
      menu.dataset.state = 'loaded';
      if (this.isMenuOpen(menu)) {
        this.focusQuickSelection(menu);
      }
    } catch {
      menu.replaceChildren(this.createInfo(this.labels.quickError));
      // Try again the next time the dropdown is opened
      delete menu.dataset.state;
    }
  }

  /**
   * Complete lists are filtered in the browser. Long lists ("complete" false) show the records
   * around the current one, with the number of records left out before and after them; their
   * filter searches all records on the server.
   */
  renderQuickSelection(menu, toggle, data) {
    const items = data.items || [];
    const urlTemplate = toggle.dataset.quickselectionUrlTemplate;
    const list = document.createElement('ul');
    list.className = 'quickselection-list';
    // "No matches", hint for too many matches or loading
    const status = this.createInfo(this.labels.quickEmpty);
    status.hidden = true;
    const showInitialList = () => {
      this.fillList(list, items, urlTemplate, data.skippedBefore || 0, data.skippedAfter || 0);
      status.hidden = true;
    };
    showInitialList();

    const children = [];
    if (data.complete === false) {
      const search = this.createServerSearch(toggle, list, status, showInitialList);
      children.push(this.createFilter(this.format(this.labels.quickFilterAll, data.total), search));
    } else if (items.length > filterThreshold) {
      children.push(this.createFilter(this.labels.quickFilter, {
        input: (query) => this.applyFilter(list, status, query),
        enter: () => this.openFirst(list),
      }));
    }
    children.push(list, status);
    menu.replaceChildren(...children);
  }

  fillList(list, items, urlTemplate, skippedBefore = 0, skippedAfter = 0) {
    const entries = items.map((item) => this.createQuickItem(item, urlTemplate));
    if (skippedBefore > 0) {
      entries.unshift(this.createSkipped(this.format(this.labels.quickSkippedBefore, skippedBefore)));
    }
    if (skippedAfter > 0) {
      entries.push(this.createSkipped(this.format(this.labels.quickSkippedAfter, skippedAfter)));
    }
    list.replaceChildren(...entries);
  }

  /**
   * Line for the records a long list leaves out; not an item, so the arrow keys skip it
   */
  createSkipped(text) {
    const listItem = document.createElement('li');
    listItem.className = 'quickselection-skipped';
    listItem.textContent = text;
    return listItem;
  }

  /**
   * Filter of long lists: searches all records on the server, a moment after the last key
   * stroke; a newer search cancels the running one. "Enter" opens the first match, also if
   * the search is still pending. An empty filter shows the initial list again.
   */
  createServerSearch(toggle, list, status, showInitialList) {
    const urlTemplate = toggle.dataset.quickselectionUrlTemplate;
    let timer = null;
    let request = null;
    let openFirstMatch = false;

    const search = async (needle) => {
      request?.abort();
      const current = new AjaxRequest(toggle.dataset.quickselectionItemsUrl).withQueryArguments({ search: needle });
      request = current;
      status.textContent = this.labels.quickLoading;
      status.hidden = false;
      try {
        const data = await (await current.get()).resolve();
        if (request !== current) {
          return;
        }
        request = null;
        const items = data.items || [];
        this.fillList(list, items, urlTemplate);
        list.scrollTop = 0;
        if (items.length === 0) {
          status.textContent = this.labels.quickEmpty;
        } else if ((data.matches ?? 0) > items.length) {
          status.textContent = this.format(this.labels.quickMoreMatches, items.length, data.matches);
        } else {
          status.hidden = true;
        }
        if (openFirstMatch) {
          openFirstMatch = false;
          this.openFirst(list);
        }
      } catch {
        if (request !== current) {
          // Cancelled by a newer search or by clearing the filter
          return;
        }
        request = null;
        openFirstMatch = false;
        status.textContent = this.labels.quickError;
        status.hidden = false;
      }
    };
    const cancel = () => {
      clearTimeout(timer);
      timer = null;
      request?.abort();
      request = null;
      openFirstMatch = false;
    };

    return {
      input: (query) => {
        const needle = query.trim();
        cancel();
        if (needle === '') {
          showInitialList();
          this.scrollToCurrent(list);
          return;
        }
        timer = setTimeout(() => {
          timer = null;
          search(needle);
        }, searchDelay);
      },
      enter: (query) => {
        const needle = query.trim();
        if (timer !== null && needle !== '') {
          // Do not wait for the delay
          cancel();
          openFirstMatch = true;
          search(needle);
        } else if (request !== null) {
          openFirstMatch = true;
        } else {
          this.openFirst(list);
        }
      },
    };
  }

  openFirst(list) {
    list.querySelector('.dropdown-item[data-quickselection-url]:not(:disabled)')?.click();
  }

  /**
   * "%s" / "%1$s" placeholders of a label; numbers in the format of the backend language
   */
  format(label, ...values) {
    let next = 0;
    return String(label ?? '').replace(/%(?:(\d+)\$)?[sd]/g, (match, position) => {
      const value = values[position ? Number(position) - 1 : next++];
      if (typeof value !== 'number') {
        return String(value ?? '');
      }
      try {
        return value.toLocaleString(document.documentElement.lang || undefined);
      } catch {
        return String(value);
      }
    });
  }

  /**
   * "Title [UID]"; the current record is marked, records without edit permission are disabled.
   * The title is cropped to the user's "titleLen", tooltip and filter use the full title.
   * Elements inside grids are indented by their nesting level ("depth").
   */
  createQuickItem(item, urlTemplate) {
    const label = `${item.title} [${item.uid}]`;
    const fullLabel = `${item.fullTitle ?? item.title} [${item.uid}]`;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'dropdown-item';
    button.dataset.filterText = fullLabel.toLowerCase();
    if (item.depth > 0) {
      button.style.setProperty('--quickselection-depth', String(item.depth));
    }

    const icon = document.createElement('typo3-backend-icon');
    icon.setAttribute('identifier', item.icon);
    icon.setAttribute('size', 'small');
    if (item.overlay) {
      icon.setAttribute('overlay', item.overlay);
    }
    const text = document.createElement('span');
    text.className = 'quickselection-label';
    text.textContent = label;
    button.append(icon, text);

    const listItem = document.createElement('li');
    const hints = [fullLabel];
    if (item.hidden) {
      listItem.classList.add('quickselection-hidden');
      hints.push(this.labels.quickHidden);
    }
    if (item.current) {
      button.classList.add('active');
      button.setAttribute('aria-current', 'true');
      hints.push(this.labels.quickCurrent);
    } else if (!item.editable) {
      button.disabled = true;
      button.dataset.noAccess = 'true';
      hints.push(this.labels.quickNoAccess);
    } else {
      button.dataset.quickselectionUrl = urlTemplate.replace(uidPlaceholder, String(item.uid));
    }
    button.title = hints.join(' – ');
    listItem.append(button);
    return listItem;
  }

  /**
   * @param {string} placeholder
   * @param {{input: function(string): void, enter: function(string): void}} handlers
   */
  createFilter(placeholder, handlers) {
    const input = document.createElement('input');
    input.type = 'search';
    input.className = 'form-control form-control-sm';
    input.placeholder = placeholder;
    input.setAttribute('aria-label', placeholder);
    input.addEventListener('input', () => handlers.input(input.value));
    input.addEventListener('keydown', (event) => {
      if (event.key === 'Home' || event.key === 'End') {
        // The core dropdown would move the focus to the first/last item instead of the cursor
        event.stopPropagation();
      } else if (event.key === 'Enter') {
        event.preventDefault();
        handlers.enter(input.value);
      }
    });

    const wrapper = document.createElement('div');
    wrapper.className = 'quickselection-filter';
    // The v14 core dropdown closes on any click inside the menu
    wrapper.addEventListener('click', (event) => event.stopPropagation());
    wrapper.append(input);
    return wrapper;
  }

  applyFilter(list, empty, query) {
    const needle = query.trim().toLowerCase();
    let matches = 0;
    for (const button of list.querySelectorAll('.dropdown-item')) {
      const match = needle === '' || button.dataset.filterText.includes(needle);
      button.closest('li').hidden = !match;
      // Disabled items are skipped by the arrow key navigation of the core dropdown
      button.disabled = !match || button.dataset.noAccess === 'true';
      matches += match ? 1 : 0;
    }
    empty.hidden = matches > 0;
  }

  /**
   * Scroll the current record into the middle of the list, focus the filter (or the current record).
   */
  focusQuickSelection(menu) {
    const list = menu.querySelector('.quickselection-list');
    const current = list === null ? null : this.scrollToCurrent(list);
    (menu.querySelector('.quickselection-filter input') ?? current)?.focus({ preventScroll: true });
  }

  /**
   * Scrolls the current record into the middle of the list and returns it (null if not listed)
   */
  scrollToCurrent(list) {
    const current = list.querySelector('[aria-current="true"]');
    if (current !== null) {
      list.scrollTop = current.offsetTop - (list.clientHeight - current.offsetHeight) / 2;
    }
    return current;
  }

  createInfo(text) {
    const info = document.createElement('div');
    info.className = 'quickselection-info';
    info.textContent = text;
    return info;
  }

  handleShortcut(event) {
    const direction = shortcutKeys[event.key];
    if (direction === undefined || !event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || event.isComposing) {
      return;
    }
    event.preventDefault();
    // Ignore key repeat and shortcuts while the "unsaved changes" dialog is open
    if (event.repeat || this.dialogOpen) {
      return;
    }
    const button = [...document.querySelectorAll(`${selector}[data-quickselection-direction="${direction}"]`)]
      .find((element) => this.isOwnElement(element));
    if (button === undefined) {
      // First or last record
      return;
    }
    // FormEngine marks a text field as changed on "change", which the browser only fires when
    // the field loses focus. Leave the field first, so unsaved changes are detected.
    const activeElement = document.activeElement;
    if (activeElement instanceof HTMLElement && activeElement !== document.body) {
      activeElement.blur();
    }
    button.click();
  }

  /**
   * Contextual side panel: no doc header, the buttons go next to "Save" / "Close".
   */
  initializeContextual(config) {
    this.mode = 'contextual';
    this.record = config.record || '';
    this.initialize(config.labels);
    const pending = this.takePendingNavigation();
    DocumentService.ready().then(() => {
      if (pending !== null) {
        this.continuePendingNavigation(pending);
        return;
      }
      this.renderContextualButtons(config);
    });
  }

  navigate(url) {
    if (!this.isBackendUrl(url)) {
      return;
    }
    if (!this.hasUnsavedChanges()) {
      window.location.href = url;
      return;
    }

    const buttons = [
      { text: this.labels.cancel, btnClass: 'btn-default', name: 'cancel' },
      { text: this.labels.discard, btnClass: 'btn-default', name: 'discard' },
    ];
    // Same rule as the core "close" dialog: no save option while fields have validation errors
    if (document.querySelector('.has-error') === null) {
      buttons.push({ text: this.labels.save, btnClass: 'btn-primary', name: 'save', active: true });
    }

    const modal = Modal.confirm(this.labels.title, this.labels.content, Severity.warning, buttons);
    this.dialogOpen = true;
    modal.addEventListener('typo3-modal-hidden', () => {
      this.dialogOpen = false;
    });
    modal.addEventListener('button.clicked', (event) => {
      modal.hideModal();
      if (event.target.name === 'discard') {
        window.location.href = url;
      } else if (event.target.name === 'save') {
        this.saveAndContinue(url);
      }
    });
  }

  hasUnsavedChanges() {
    return typeof FormEngine.hasChange === 'function' && FormEngine.hasChange();
  }

  saveAndContinue(url) {
    if (this.mode === 'contextual') {
      sessionStorage.setItem(pendingStorageKey, JSON.stringify({
        from: this.record,
        to: url,
        time: Date.now(),
      }));
      FormEngine.saveDocument();
      return;
    }

    const form = FormEngine.formElement || document.forms.namedItem(FormEngine.formName);
    const returnUrlField = form?.querySelector('input[name="returnUrl"]');
    if (!returnUrlField) {
      // Should not happen in the record edit form. Saving without leaving is the safe fallback.
      FormEngine.saveDocument();
      return;
    }
    returnUrlField.value = url;
    FormEngine.saveAndCloseDocument();
  }

  /**
   * Contextual panel after "Save and continue": the panel reloads the saved record first.
   * Returns the pending navigation if the save went through ("justSaved"), otherwise null.
   */
  takePendingNavigation() {
    let pending = null;
    try {
      pending = JSON.parse(sessionStorage.getItem(pendingStorageKey) || 'null');
    } catch {
      pending = null;
    }
    sessionStorage.removeItem(pendingStorageKey);

    if (!pending || pending.from !== this.record || Date.now() - pending.time > pendingMaxAge || !this.isBackendUrl(pending.to)) {
      return null;
    }
    if (new URL(window.location.href).searchParams.get('justSaved') !== '1') {
      // Saving failed, stay on the record so the editor sees the error
      return null;
    }
    return pending;
  }

  continuePendingNavigation(pending) {
    // Let the page module know a record was saved, so it refreshes when the panel is closed.
    // The title is read after the reload, so it is the saved one.
    window.parent.postMessage(
      {
        actionName: 'typo3:editform:saved',
        recordTitle: document.querySelector('.contextual-record-edit-title')?.textContent.trim() || '',
        record: this.record,
      },
      window.location.origin
    );
    window.location.replace(pending.to);
  }

  renderContextualButtons(config) {
    const actions = document.querySelector('.contextual-record-edit-actions');
    if (actions === null || actions.querySelector('.quickselection') !== null) {
      return;
    }
    const group = document.createElement('div');
    group.className = 'btn-group quickselection';
    group.setAttribute('role', 'group');
    group.append(
      this.createContextualButton(config.previous, 'previous'),
      this.createQuickSelectionToggle(config.position, config.quick),
      this.createContextualButton(config.next, 'next')
    );
    actions.prepend(group);
  }

  createContextualButton(item, direction) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-default';
    button.title = item.title;
    button.setAttribute('aria-label', item.label);

    const icon = document.createElement('typo3-backend-icon');
    icon.setAttribute('identifier', item.icon);
    icon.setAttribute('size', 'small');
    button.append(icon);

    if (item.url) {
      button.classList.add('t3js-quickselection');
      button.dataset.quickselectionUrl = item.url;
      button.dataset.quickselectionDirection = direction;
      button.setAttribute('aria-keyshortcuts', item.keyShortcut);
    } else {
      button.disabled = true;
    }
    return button;
  }

  /**
   * Same markup as the QuickSelectionButton of the full edit form
   */
  createQuickSelectionToggle(position, quick) {
    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'btn btn-default dropdown-toggle t3js-quickselection-toggle';
    toggle.dataset.bsToggle = 'dropdown';
    toggle.dataset.quickselectionItemsUrl = quick.url;
    toggle.dataset.quickselectionUrlTemplate = quick.urlTemplate;
    toggle.title = position.title;
    toggle.textContent = position.label;

    const menu = document.createElement('div');
    menu.className = 'dropdown-menu dropdown-menu-end quickselection-menu';

    const wrapper = document.createElement('div');
    wrapper.className = 'btn-group quickselection-dropdown';
    wrapper.append(toggle, menu);
    return wrapper;
  }
}

export default new Quickselection();
