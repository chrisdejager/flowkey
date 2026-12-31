/**
 * jsdom has no modal dialogs: whether one is open is all a component spec needs. The focus and Escape are the browser's own,
 * proven in web/e2e/new-playlist.spec.ts.
 */
export function modalDialogs(): void {
  HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
  HTMLDialogElement.prototype.close = function () {
    this.open = false;
  };
}
