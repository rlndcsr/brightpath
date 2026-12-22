"use client";

import { useEffect, useRef } from "react";
import { Chip } from "@/components/coach/fields";
import { Icon } from "@/components/dashboard/icons";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import { Dialog } from "@/components/ui/Dialog";
import { BOOKING_STATUSES, personName, sessionDate, statusLabel, type Booking, type BookingStatus } from "./bookings";
import { FORMAT_LABEL, areaLabel, formatMinutes, formatPeso } from "./fixtures";
import { Monogram } from "./ui";

/** PRESENTATION PROTOTYPE. Booking pieces shared by the Learner's My Bookings and the Coach's Booking Requests. */

export type Perspective = "learner" | "coach";

const STATUS_STYLE: Record<BookingStatus, string> = {
  pending: "bg-sun-soft text-navy",
  awaiting_payment: "bg-sky-pale text-navy",
  confirmed: "bg-success/10 text-success",
  completed: "bg-navy/[0.06] text-navy",
  declined: "bg-error/10 text-error",
  cancelled: "tag-muted",
};

/** Status in words; the colour only supports it. */
export function BookingStatusTag({ status }: { status: BookingStatus }) {
  return (
    <span className={`tag shrink-0 font-semibold ${STATUS_STYLE[status]}`}>
      <span aria-hidden="true" className="size-1.5 rounded-full bg-current" />
      {statusLabel(status)}
    </span>
  );
}

/** Status filter: All plus one chip per status, each with its count. */
export function StatusFilter({
  value,
  onChange,
  counts,
  total,
}: {
  value: BookingStatus | "all";
  onChange: (v: BookingStatus | "all") => void;
  counts: Record<BookingStatus, number>;
  total: number;
}) {
  return (
    <div role="group" aria-label="Filter by status" className="flex flex-wrap gap-2">
      <Chip selected={value === "all"} onToggle={() => onChange("all")}>
        All <span className="tabular-nums opacity-75">{total}</span>
      </Chip>
      {BOOKING_STATUSES.map((s) => (
        <Chip key={s.key} selected={value === s.key} onToggle={() => onChange(s.key)}>
          {s.label} <span className="tabular-nums opacity-75">{counts[s.key]}</span>
        </Chip>
      ))}
    </div>
  );
}

/** One booking in a list; `actions` holds the row's buttons. */
export function BookingRow({ booking: b, perspective, today, actions }: { booking: Booking; perspective: Perspective; today: Date; actions: React.ReactNode }) {
  return (
    <li className="flex flex-col gap-4 p-5 sm:flex-row sm:items-start sm:gap-5">
      <div className="flex min-w-0 flex-1 gap-4">
        <Monogram person={b.person} size={44} tone={perspective === "learner" ? "navy" : "sky"} />
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-x-3 gap-y-1.5">
            <h2 className="text-[16px] font-semibold text-navy">{personName(b.person)}</h2>
            <BookingStatusTag status={b.status} />
          </div>
          <p className="mt-1 text-[15px] text-navy">{b.service.title}</p>
          <p className="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13.5px] text-ink">
            <span className="inline-flex items-center gap-1.5">
              <Icon name="bookings" size={15} />
              {sessionDate(today, b.dayOffset)}, {b.time}
            </span>
            <span className="inline-flex items-center gap-1.5">
              <Icon name="clock" size={15} />
              {formatMinutes(b.service.minutes)} · {FORMAT_LABEL[b.format]}
            </span>
          </p>
          {perspective === "coach" && (
            <p className="mt-2.5 line-clamp-2 border-l-2 border-navy/12 pl-3 text-[14px] leading-snug text-ink">{b.goals}</p>
          )}
        </div>
      </div>
      <div className="flex shrink-0 flex-col gap-3 pl-[60px] sm:items-end sm:pl-0">
        <p className="text-[17px] font-semibold text-navy">
          {formatPeso(b.service.price)}
          <span className="sr-only"> sample price</span>
        </p>
        <div className="flex flex-wrap gap-2 sm:justify-end">{actions}</div>
      </div>
    </li>
  );
}

const STEPS = ["Request submitted", "Coach approval", "Payment", "Confirmed session"];

/** How far an illustrative booking has gone: steps before `reached` are done; `stopped` ends the journey there. */
function journey(status: BookingStatus): { reached: number; stopped?: string } {
  switch (status) {
    case "pending":
      return { reached: 1 };
    case "awaiting_payment":
      return { reached: 2 };
    case "confirmed":
    case "completed":
      return { reached: 4 };
    case "declined":
      return { reached: 1, stopped: "Declined" };
    case "cancelled":
      return { reached: 1, stopped: "Cancelled" };
  }
}

/** Request submitted → Coach approval → Payment → Confirmed session; done, current, stopped and future steps look different. */
export function BookingJourney({ status }: { status: BookingStatus }) {
  const { reached, stopped } = journey(status);
  return (
    <section aria-labelledby="journey-heading">
      <h3 id="journey-heading" className="text-[14px] font-semibold text-navy">
        Booking journey <span className="font-normal text-ink">(illustrative)</span>
      </h3>
      <ol className="mt-3 grid gap-3 sm:grid-cols-4 sm:gap-2">
        {STEPS.map((step, i) => {
          const state = i < reached ? "done" : i === reached ? (stopped ? "stopped" : "current") : "future";
          const note = state === "done" ? "Done" : state === "current" ? "Current step" : state === "stopped" ? stopped : "Not yet";
          return (
            <li key={step} className="flex items-center gap-3 sm:flex-col sm:items-start sm:gap-2">
              <span
                aria-hidden="true"
                className={`inline-flex size-8 shrink-0 items-center justify-center rounded-full text-[13px] font-semibold ${
                  state === "done"
                    ? "bg-navy text-white"
                    : state === "current"
                      ? "bg-sun-soft text-navy ring-2 ring-sun"
                      : state === "stopped"
                        ? "bg-error/10 text-error"
                        : "border border-dashed border-navy/30 text-navy/50"
                }`}
              >
                {state === "done" ? <Icon name="check" size={16} /> : state === "stopped" ? <Icon name="close" size={15} /> : i + 1}
              </span>
              <span className="min-w-0">
                <span className={`block text-[14px] font-medium ${state === "future" ? "text-ink" : "text-navy"}`}>{step}</span>
                <span className={`block text-[12.5px] ${state === "stopped" ? "font-semibold text-error" : "text-ink"}`}>{note}</span>
              </span>
            </li>
          );
        })}
      </ol>
      <p className="mt-3 text-[12.5px] text-ink">Payment and session joining are not part of this prototype.</p>
    </section>
  );
}

/** Booking details in the app's accessible modal (`Dialog`, wide: full screen on mobile). */
export function BookingDetailsDialog({
  booking: b,
  perspective,
  today,
  onClose,
  actions,
}: {
  booking: Booking | null;
  perspective: Perspective;
  today: Date;
  onClose: () => void;
  actions?: React.ReactNode;
}) {
  const closeRef = useRef<HTMLButtonElement>(null);
  return (
    <Dialog open={b !== null} onDismiss={onClose} titleId="booking-details-title" size="wide" initialFocus={closeRef}>
      {b && (
        <div>
          <div className="flex items-start justify-between gap-4">
            <div>
              <p className="text-[13px] font-medium text-ink">Sample reference {b.reference}</p>
              <h2 id="booking-details-title" className="mt-1 font-serif text-[26px] font-medium leading-tight tracking-[-0.02em] text-navy">
                Booking details
              </h2>
            </div>
            <button ref={closeRef} type="button" onClick={onClose} aria-label="Close booking details" className="inline-flex size-10 shrink-0 items-center justify-center rounded-lg text-navy hover:bg-navy/[0.045]">
              <Icon name="close" />
            </button>
          </div>

          <div className="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-navy/10 p-4">
            <div className="flex min-w-0 items-center gap-3">
              <Monogram person={b.person} size={44} tone={perspective === "learner" ? "navy" : "sky"} />
              <div className="min-w-0">
                <p className="text-[12.5px] font-medium text-ink">{perspective === "learner" ? "Coach" : "Learner"}</p>
                <p className="text-[16px] font-semibold text-navy">{personName(b.person)}</p>
              </div>
            </div>
            <BookingStatusTag status={b.status} />
          </div>

          <dl className="mt-5 grid gap-x-8 text-[14px] sm:grid-cols-2">
            <Detail label="Service" value={b.service.title} />
            <Detail label="Learning area" value={areaLabel(b.service.area)} />
            <Detail label="Date and time" value={`${sessionDate(today, b.dayOffset)}, ${b.time}`} />
            <Detail label="Format and duration" value={`${FORMAT_LABEL[b.format]}${b.location ? `, ${b.location}` : ""} · ${formatMinutes(b.service.minutes)}`} />
            <Detail label="Sample price" value={`${formatPeso(b.service.price)} per session`} />
            <Detail label="Status" value={statusLabel(b.status)} />
          </dl>

          <div className="mt-5">
            <h3 className="text-[14px] font-semibold text-navy">{perspective === "learner" ? "Your learning goals" : "Learner's learning goals"}</h3>
            <p className="mt-1.5 rounded-xl bg-canvas px-4 py-3 text-[14.5px] leading-[1.6] text-navy">{b.goals}</p>
          </div>

          <div className="mt-6 border-t border-navy/8 pt-5">
            <BookingJourney status={b.status} />
          </div>

          <div className="mt-6 flex flex-col-reverse gap-2.5 border-t border-navy/8 pt-5 sm:flex-row sm:justify-end">
            {perspective === "learner" && b.coachSlug && (
              <GuardedLink href={`/discover/coaches/${b.coachSlug}`} className="btn btn-ghost">
                View Coach profile
              </GuardedLink>
            )}
            {actions}
          </div>
        </div>
      )}
    </Dialog>
  );
}

function Detail({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex items-baseline justify-between gap-4 border-b border-navy/8 py-2.5">
      <dt className="shrink-0 text-ink">{label}</dt>
      <dd className="text-right font-medium text-navy">{value}</dd>
    </div>
  );
}

/** Simulated-action feedback: announced, and focused so keyboard users land on it after the dialog closes. */
export function ActionFeedback({ message }: { message: { id: number; title: string; detail: string } | null }) {
  const ref = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (!message) return;
    const frame = requestAnimationFrame(() => ref.current?.focus());
    return () => cancelAnimationFrame(frame);
  }, [message]);
  return (
    <div role="status" className="empty:hidden">
      {message && (
        <div ref={ref} tabIndex={-1} key={message.id} className="rise mt-6 flex items-start gap-3 rounded-xl border border-mint/50 bg-mint/12 px-4 py-3 text-navy outline-none">
          <Icon name="check" size={20} className="mt-px shrink-0 text-success" />
          <p className="text-[14.5px] leading-snug">
            <strong className="font-semibold">{message.title}</strong>
            <br />
            <span className="text-ink">{message.detail}</span>
          </p>
        </div>
      )}
    </div>
  );
}

/** Empty list for the chosen filter. */
export function NoBookings({ filter, onShowAll, perspective }: { filter: BookingStatus | "all"; onShowAll: () => void; perspective: Perspective }) {
  return (
    <div className="surface mt-5 flex flex-col items-center px-6 py-12 text-center">
      <span className="inline-flex size-12 items-center justify-center rounded-full bg-sky-pale text-navy">
        <Icon name="bookings" size={24} />
      </span>
      <h2 className="mt-4 font-serif text-[22px] font-medium tracking-[-0.02em] text-navy">
        {filter === "all" ? "No bookings yet" : `No ${statusLabel(filter).toLowerCase()} bookings`}
      </h2>
      <p className="mt-2 max-w-[420px] text-[15px] leading-[1.6] text-ink">
        {filter === "all"
          ? perspective === "learner"
            ? "Requests you send to Coaches will appear here."
            : "Requests from Learners will appear here."
          : "Try another status, or show every booking."}
      </p>
      {filter !== "all" && (
        <button type="button" onClick={onShowAll} className="btn btn-secondary mt-6">
          Show all bookings
        </button>
      )}
    </div>
  );
}
