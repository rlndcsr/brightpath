"use client";

import { useEffect, useRef, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { ConfirmDialog } from "@/components/ui/Dialog";
import { ApiError, coachApi, type CoachStatus } from "@/lib/api";
import { useCoachStatus } from "./CoachStatusProvider";

/**
 * Lifecycle section of My Coach Profile (contracts/ui-routes.md §6.3; contracts §7; US7, US9; FR-080, FR-086, FR-087).
 *
 * - Pause, Resume, Deactivate and Reactivate are rendered only when `capabilities` grants them, so an action the
 *   backend would refuse (for example Resume or Reactivate without eligibility, anything while Suspended) is never
 *   offered as enabled. The backend still decides every request on its own.
 * - Each action opens a confirmation stating its consequences; cancelling does nothing.
 * - Pause, Resume and Reactivate send the `status_revision` of the latest `GET /coach`; Deactivate sends `{}`.
 * - Success applies the returned §1 state. A 403, 409 or 422 refreshes the state and shows "Your Coach status changed.
 *   Review it and try again."; a 403 first re-checks the session (contracts §0.4).
 */

type Action = "pause" | "resume" | "deactivate" | "reactivate";

const ACTIONS: Record<Action, { label: string; title: string; confirm: string; busy: string; description: string[]; destructive?: boolean }> = {
  pause: {
    label: "Pause participation",
    title: "Pause your Coach participation?",
    confirm: "Pause participation",
    busy: "Pausing…",
    description: [
      "While paused, you won't be considered for new coaching opportunities when BrightPath offers them.",
      "Your Coach profile and information are kept, and you can still view and edit them. You can resume at any time while Coach features are available for your account.",
    ],
  },
  resume: {
    label: "Resume participation",
    title: "Resume your Coach participation?",
    confirm: "Resume participation",
    busy: "Resuming…",
    description: ["Your Coach participation becomes active again. Your profile and information stay exactly as they are."],
  },
  deactivate: {
    label: "Deactivate Coach profile",
    title: "Deactivate your Coach profile?",
    confirm: "Deactivate profile",
    busy: "Deactivating…",
    destructive: true,
    description: [
      "Your Coach profile and information are kept, but they become read-only: you won't be able to edit your profile or photo or use the Coach Dashboard until you reactivate.",
      "Reactivating later depends on Coach features being available for your account. Your Learner account isn't affected.",
    ],
  },
  reactivate: {
    label: "Reactivate Coach profile",
    title: "Reactivate your Coach profile?",
    confirm: "Reactivate profile",
    busy: "Reactivating…",
    description: ["Your existing Coach profile becomes active again with the information you saved. You won't need to repeat onboarding."],
  },
};

const ORDER: Action[] = ["resume", "reactivate", "pause", "deactivate"];

export const STATUS_CHANGED = "Your Coach status changed. Review it and try again.";

type Outcome = { kind: "success" | "error"; text: string } | null;

export function LifecyclePanel({ coach }: { coach: CoachStatus }) {
  const auth = useAuth();
  const coachStatus = useCoachStatus();
  const [pending, setPending] = useState<Action | null>(null);
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [outcome, setOutcome] = useState<Outcome>(null);
  const messageRef = useRef<HTMLParagraphElement>(null);
  const submitting = useRef(false);

  const available = ORDER.filter((action) => coach.capabilities[action]);

  // The button that opened the dialog may be gone after a transition: focus the outcome message instead.
  useEffect(() => {
    if (outcome && !open) messageRef.current?.focus();
  }, [outcome, open]);

  async function run(action: Action) {
    if (submitting.current) return;
    submitting.current = true;
    setBusy(true);
    try {
      const { message, data } = await coachApi.lifecycle(action, coach.status_revision);
      coachStatus.apply(data);
      setOutcome({ kind: "success", text: message });
    } catch (error) {
      if (error instanceof ApiError && (error.status === 403 || error.status === 409 || error.status === 422)) {
        if (error.status === 403) {
          const status = await auth.refresh();
          if (status === "authenticated") void coachStatus.refresh();
        } else void coachStatus.refresh();
        setOutcome({ kind: "error", text: STATUS_CHANGED });
      } else if (error instanceof ApiError && error.status === 429) {
        setOutcome({ kind: "error", text: `Too many requests. Try again in about ${error.retryAfter ?? 60} seconds.` });
      } else if (error instanceof ApiError && error.status === 401) {
        void auth.refresh();
        setOutcome(null);
      } else {
        setOutcome({ kind: "error", text: "We couldn't update your Coach status. Check your connection and try again." });
      }
    } finally {
      submitting.current = false;
      setBusy(false);
      setOpen(false);
    }
  }

  const config = pending ? ACTIONS[pending] : null;

  return (
    <div className="mt-6 border-t border-navy/8 pt-5">
      <h3 className="text-[15px] font-semibold text-navy">Coach participation</h3>
      {available.length > 0 ? (
        <div className="mt-3 flex flex-col gap-2.5">
          {available.map((action) => (
            <button
              key={action}
              type="button"
              onClick={() => {
                setOutcome(null);
                setPending(action);
                setOpen(true);
              }}
              className={
                action === "resume" || action === "reactivate"
                  ? "btn btn-primary w-full"
                  : `btn btn-secondary w-full ring-1 ${action === "deactivate" ? "ring-error/40 text-error" : "ring-navy/15"}`
              }
            >
              {ACTIONS[action].label}
            </button>
          ))}
        </div>
      ) : (
        <p className="mt-2 text-[14px] leading-[1.55] text-ink">No participation changes are available right now.</p>
      )}

      <div role="status" aria-live="polite">
        {outcome && (
          <p
            ref={messageRef}
            tabIndex={-1}
            className={`mt-4 rounded-2xl px-4 py-3 text-[14px] font-medium leading-snug text-navy outline-none ring-1 ${
              outcome.kind === "success" ? "bg-mint/15 ring-mint/50" : "bg-white ring-error/40"
            }`}
          >
            {outcome.text}
          </p>
        )}
      </div>

      {config && pending && (
        <ConfirmDialog
          open={open}
          title={config.title}
          description={
            <>
              {config.description.map((line) => (
                <p key={line} className="mt-2 first:mt-0">
                  {line}
                </p>
              ))}
            </>
          }
          cancelLabel="Cancel"
          confirmLabel={config.confirm}
          busy={busy}
          busyLabel={config.busy}
          destructive={config.destructive}
          onCancel={() => setOpen(false)}
          onConfirm={() => void run(pending)}
        />
      )}
    </div>
  );
}
