"use client";

import { useRef, useState } from "react";
import { ConfirmDialog } from "@/components/ui/Dialog";
import { SESSION_EXPIRED_MESSAGE, tooManyAttemptsMessage } from "@/components/auth/outcomes";
import { ApiError, servicesApi, type CoachService, type ServiceStatus } from "@/lib/api";
import { NOT_DISCOVERABLE } from "@/lib/services/catalog";
import { useAccessCheck } from "./useServiceData";

export type ServiceAction = "publish" | "unpublish" | "archive";
type Target = { id: string; revision: number; status: ServiceStatus; title: string };

/** The confirmation each status change needs, with its consequences (FR-037). `status` is null for a new service. */
export function confirmation(action: ServiceAction, status: ServiceStatus | null) {
  switch (action) {
    case "publish": {
      const verb = status === "unpublished" ? "Republish" : "Publish";
      return {
        title: `${verb} this service?`,
        text: `Its status becomes Published, with the information you've entered. ${NOT_DISCOVERABLE} Publishing doesn't allow paid bookings. You can unpublish the service later.`,
        confirm: verb,
        busy: "Publishing…",
      };
    }
    case "unpublish":
      return {
        title: "Unpublish this service?",
        text: "Its status becomes Unpublished. The service and its details are kept. Publishing it again checks every requirement again.",
        confirm: "Unpublish",
        busy: "Unpublishing…",
      };
    case "archive":
      return {
        title: "Archive this service?",
        text: "This can't be undone. The service is kept as read-only: you can still view it, but you can't edit, publish or restore it.",
        confirm: "Archive",
        busy: "Archiving…",
      };
  }
}

/** No answer arrived, or the server failed on the way: the outcome is unknown. */
export const isUnconfirmed = (error: unknown) => !(error instanceof ApiError) || error.status >= 500;

export const publishedMessage = `Service published. ${NOT_DISCOVERABLE}`;

/**
 * What to tell the Coach about a refused or failed request that no field explains. Without an answer, or after a server
 * error, the change may or may not have been made, so `unconfirmed` must not say that nothing changed.
 */
export function failureText(error: unknown, unconfirmed: string): string {
  if (!(error instanceof ApiError) || isUnconfirmed(error)) return unconfirmed;
  if (error.status === 419) return SESSION_EXPIRED_MESSAGE;
  if (error.status === 429) return tooManyAttemptsMessage(error);
  return error.body.message ?? "This change couldn't be made. Please try again.";
}

const DONE: Record<ServiceAction, string> = { publish: "published", unpublish: "unpublished", archive: "archived" };

type Handlers = {
  /** The backend confirmed the change. */
  onDone: (message: string, service: CoachService) => void;
  /** The change was refused or could not be confirmed. `outdated` means that what is on screen may be old. */
  onProblem: (message: string, outdated: boolean) => void;
};

/** Publish, unpublish and archive a saved service from the list or the saved preview, each after a confirmation. */
export function useServiceActions({ onDone, onProblem }: Handlers) {
  const [target, setTarget] = useState<{ action: ServiceAction; service: Target } | null>(null);
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const running = useRef(false);
  const checkAccess = useAccessCheck();

  async function run() {
    if (!target || running.current) return;
    running.current = true;
    setBusy(true);
    const { action, service } = target;
    try {
      const { message, data } = await (action === "publish"
        ? servicesApi.publish(service.id, { revision: service.revision })
        : servicesApi[action](service.id, service.revision));
      setOpen(false);
      onDone(action === "publish" ? publishedMessage : message, data);
    } catch (error) {
      setOpen(false);
      const status = error instanceof ApiError ? error.status : 0;
      if ((status === 401 || status === 403) && !(await checkAccess())) return;
      const unmet = status === 422 && error instanceof ApiError ? Object.values(error.body.errors ?? {}).flat() : [];
      onProblem(
        unmet.length > 0
          ? `This service can't be published yet. ${unmet.join(" ")}`
          : failureText(error, `We couldn't confirm whether the service was ${DONE[action]}. Check its status here before you try again.`),
        // Reading again is safe and shows what really happened; the change itself is never repeated automatically.
        isUnconfirmed(error) || status === 403 || status === 404 || status === 409 || status === 422,
      );
    } finally {
      running.current = false;
      setBusy(false);
    }
  }

  const copy = target && confirmation(target.action, target.service.status);
  const dialog = (
    <ConfirmDialog
      open={open}
      title={copy?.title ?? ""}
      description={
        <>
          <p className="font-semibold text-navy wrap-anywhere">{target?.service.title}</p>
          <p className="mt-2">{copy?.text}</p>
        </>
      }
      confirmLabel={copy?.confirm ?? ""}
      busyLabel={copy?.busy}
      cancelLabel="Cancel"
      destructive={target?.action === "archive"}
      busy={busy}
      onConfirm={() => void run()}
      onCancel={() => setOpen(false)}
    />
  );

  function ask(action: ServiceAction, service: CoachService<{ title: string | null }>) {
    setTarget({ action, service: { id: service.id, revision: service.revision, status: service.status, title: service.fields.title ?? "" } });
    setOpen(true);
  }

  return { ask, dialog };
}
