"use client";

import { useEffect, useId, useRef } from "react";

/**
 * Native modal dialogs (contracts/ui-routes.md §3.1, §6.1; research R20, M-9).
 *
 * - Opened with `showModal()`, so focus moves inside, the page is inert and Tab stays within the dialog.
 * - Escape fires `cancel`: it is intercepted and turned into a dismissal request, which the owner decides on.
 * - Under the HTML close-watcher rules a repeated Escape can close the dialog anyway. The `close` handler therefore
 *   treats any close the owner did not ask for as a dismissal request, or re-opens the dialog while it may not be
 *   dismissed (for example during a save).
 * - A click on the dialog element itself (outside its content) is a backdrop click: also a dismissal request.
 * - On close, focus returns to the element that had it before the dialog opened, if it is still on the page.
 * - Labelled by its title and described by its description; initial focus goes to the least destructive action.
 */

type DialogProps = {
  open: boolean;
  /** Escape, a backdrop click or an unexpected close, while `dismissible`. */
  onDismiss: () => void;
  /** While false, dismissal requests are ignored and an unexpected close re-opens the dialog. */
  dismissible?: boolean;
  titleId: string;
  descriptionId?: string;
  /** Receives focus when the dialog opens. */
  initialFocus?: React.RefObject<HTMLElement | null>;
  /** `wide` is a form dialog: full screen below the small breakpoint (FR-044). */
  size?: "default" | "wide";
  /**
   * When true, an unexpected close (for example a repeated Escape) re-opens the dialog with `showModal()` before the
   * dismissal request, so the owner can ask for confirmation without losing the dialog (ui-routes §6.1).
   */
  reopenOnClose?: boolean;
  children: React.ReactNode;
};

const SIZE = {
  default: "m-auto max-h-[calc(100dvh-2rem)] w-[min(30rem,calc(100vw-2rem))] rounded-2xl",
  wide: "m-0 h-dvh max-h-dvh w-screen max-w-none rounded-none sm:m-auto sm:h-auto sm:max-h-[calc(100dvh-2rem)] sm:w-[min(48rem,calc(100vw-2rem))] sm:rounded-2xl",
} as const;

export function Dialog({ open, onDismiss, dismissible = true, titleId, descriptionId, initialFocus, size = "default", reopenOnClose = false, children }: DialogProps) {
  const ref = useRef<HTMLDialogElement | null>(null);
  const latest = useRef({ open, dismissible, onDismiss, reopenOnClose });
  const opener = useRef<HTMLElement | null>(null);

  // Declared first, so the handlers below always see the current props before the open/close effect runs.
  useEffect(() => {
    latest.current = { open, dismissible, onDismiss, reopenOnClose };
  });

  useEffect(() => {
    const dialog = ref.current;
    if (!dialog) return;
    if (open && !dialog.open) {
      opener.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
      dialog.showModal();
      initialFocus?.current?.focus();
    } else if (!open && dialog.open) {
      dialog.close();
      restoreFocus(opener.current);
    }
  }, [open, initialFocus]);

  function requestDismiss() {
    if (latest.current.dismissible) latest.current.onDismiss();
  }

  return (
    <dialog
      ref={ref}
      aria-labelledby={titleId}
      aria-describedby={descriptionId}
      onCancel={(e) => {
        e.preventDefault();
        requestDismiss();
      }}
      onClose={() => {
        // A close the owner asked for has already set `open` to false.
        if (!latest.current.open) return;
        if (latest.current.dismissible) {
          if (latest.current.reopenOnClose) ref.current?.showModal();
          else restoreFocus(opener.current);
          latest.current.onDismiss();
        } else ref.current?.showModal();
      }}
      onClick={(e) => {
        if (e.target !== e.currentTarget) return;
        const r = e.currentTarget.getBoundingClientRect();
        const inside = e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom;
        if (!inside) requestDismiss();
      }}
      className={`${SIZE[size]} overflow-y-auto border border-navy/10 bg-white p-0 text-navy shadow-[0_24px_64px_-16px_rgb(27_37_80/0.35),0_4px_12px_rgb(27_37_80/0.08)] backdrop:bg-navy/40`}
    >
      <div className="p-6 sm:p-7">{children}</div>
    </dialog>
  );
}

function restoreFocus(element: HTMLElement | null) {
  if (element?.isConnected && element.getClientRects().length > 0) element.focus();
}

const secondary = "btn btn-secondary aria-disabled:cursor-not-allowed aria-disabled:opacity-60";

type ConfirmDialogProps = {
  open: boolean;
  title: string;
  description: React.ReactNode;
  confirmLabel: string;
  /** The least destructive choice; it receives initial focus. */
  cancelLabel: string;
  onConfirm: () => void;
  onCancel: () => void;
  /** While true, the confirm button shows `busyLabel` and nothing can be dismissed or pressed twice. */
  busy?: boolean;
  busyLabel?: string;
  destructive?: boolean;
};

/** Two-choice confirmation; Escape and the backdrop cancel. */
export function ConfirmDialog({ open, title, description, confirmLabel, cancelLabel, onConfirm, onCancel, busy, busyLabel, destructive }: ConfirmDialogProps) {
  const id = useId();
  const cancelRef = useRef<HTMLButtonElement | null>(null);
  return (
    <Dialog open={open} onDismiss={onCancel} dismissible={!busy} titleId={`${id}-title`} descriptionId={`${id}-desc`} initialFocus={cancelRef}>
      <h2 id={`${id}-title`} className="font-serif text-[24px] font-medium leading-[1.15] tracking-[-0.02em] text-navy">
        {title}
      </h2>
      <div id={`${id}-desc`} className="mt-3 text-[15px] leading-[1.55] text-ink">
        {description}
      </div>
      <div className="mt-7 flex flex-col-reverse gap-2.5 sm:flex-row sm:justify-end">
        <button ref={cancelRef} type="button" onClick={() => !busy && onCancel()} aria-disabled={busy || undefined} className={secondary}>
          {cancelLabel}
        </button>
        <button
          type="button"
          onClick={() => !busy && onConfirm()}
          aria-disabled={busy || undefined}
          className={`btn aria-disabled:cursor-progress aria-disabled:opacity-80 ${destructive ? "btn-danger-solid" : "btn-primary"}`}
        >
          {busy ? (busyLabel ?? confirmLabel) : confirmLabel}
        </button>
      </div>
    </Dialog>
  );
}

type UnsavedChangesDialogProps = {
  open: boolean;
  /** Cancel the navigation and keep editing. */
  onStay: () => void;
  /** Discard only the unsaved changes and continue. */
  onLeave: () => void;
  /** Save, then continue; on failure the owner closes the dialog and shows its own failure message. */
  onSaveAndExit: () => void;
  saving?: boolean;
  /** A save sent earlier is still on its way (`newer`: and more was entered since). The dialog can't promise to stop it. */
  waiting?: false | "sent" | "newer";
};

const UNSAVED_COPY = {
  ask: {
    title: "You have unsaved changes",
    text: "Your latest changes haven't been saved yet. If you leave without saving, only those changes are lost; what you saved before stays as it is.",
  },
  sent: {
    title: "Your changes are being saved",
    text: "They have already been sent. You'll leave this page as soon as the save finishes. If you leave now, the save may still go through.",
  },
  newer: {
    title: "Your earlier changes are being saved",
    text: "What you entered since then isn't saved yet. When the save finishes, you can choose what to do with it. If you leave now, it is lost, and the earlier save may still go through.",
  },
} as const;

/** The three-choice dialog for application-controlled navigation with unsaved changes (FR-108). */
export function UnsavedChangesDialog({ open, onStay, onLeave, onSaveAndExit, saving, waiting }: UnsavedChangesDialogProps) {
  const id = useId();
  const stayRef = useRef<HTMLButtonElement | null>(null);
  const copy = UNSAVED_COPY[waiting || "ask"];
  const idle = (action: () => void) => () => {
    if (!saving) action();
  };
  return (
    <Dialog open={open} onDismiss={onStay} dismissible={!saving} titleId={`${id}-title`} descriptionId={`${id}-desc`} initialFocus={stayRef}>
      <h2 id={`${id}-title`} className="font-serif text-[24px] font-medium leading-[1.15] tracking-[-0.02em] text-navy">
        {copy.title}
      </h2>
      <p id={`${id}-desc`} aria-live="polite" className="mt-3 text-[15px] leading-[1.55] text-ink">
        {copy.text}
      </p>
      <div className="mt-7 flex flex-col-reverse gap-2.5 sm:flex-row sm:flex-wrap sm:justify-end">
        <button ref={stayRef} type="button" onClick={idle(onStay)} aria-disabled={saving || undefined} className={secondary}>
          Stay
        </button>
        <button type="button" onClick={idle(onLeave)} aria-disabled={saving || undefined} className={secondary}>
          {waiting ? "Leave now" : "Leave without saving"}
        </button>
        {!waiting && (
          <button
            type="button"
            onClick={idle(onSaveAndExit)}
            aria-disabled={saving || undefined}
            className="btn btn-primary aria-disabled:cursor-progress aria-disabled:opacity-80"
          >
            {saving ? "Saving…" : "Save and exit"}
          </button>
        )}
      </div>
    </Dialog>
  );
}
