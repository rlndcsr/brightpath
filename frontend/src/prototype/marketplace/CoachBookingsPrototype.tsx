"use client";

import { useState } from "react";
import { CoachGate } from "@/components/coach/CoachGate";
import { Icon, type IconName } from "@/components/dashboard/icons";
import { RevealList } from "@/components/motion/Motion";
import { ConfirmDialog } from "@/components/ui/Dialog";
import { DemoCaption } from "./ui";
import { ActionFeedback, BookingDetailsDialog, BookingRow, NoBookings, StatusFilter } from "./BookingUI";
import { COACH_BOOKINGS, countByStatus, personName, type Booking, type BookingStatus } from "./bookings";

/**
 * PRESENTATION PROTOTYPE. `/coach/bookings`: sample booking requests from fictional Learners. Accept moves a pending
 * request to Awaiting payment (never to Confirmed: the Learner still has to pay); Decline moves it to Declined. Local
 * React state only. Same Coach workspace check as the dashboard (Active and Paused Coaches).
 */
export function CoachBookingsPrototype() {
  return <CoachGate page="dashboard">{() => <CoachBookings />}</CoachGate>;
}

type Decision = { id: string; kind: "accept" | "decline" };

function CoachBookings() {
  const [today] = useState(() => new Date());
  const [bookings, setBookings] = useState<Booking[]>(COACH_BOOKINGS);
  const [filter, setFilter] = useState<BookingStatus | "all">("all");
  const [detailId, setDetailId] = useState<string | null>(null);
  const [decision, setDecision] = useState<Decision | null>(null);
  const [feedback, setFeedback] = useState<{ id: number; title: string; detail: string } | null>(null);

  const counts = countByStatus(bookings);
  const shown = filter === "all" ? bookings : bookings.filter((b) => b.status === filter);
  const detail = bookings.find((b) => b.id === detailId) ?? null;
  const target = bookings.find((b) => b.id === decision?.id) ?? null;
  const upcoming = bookings.filter((b) => b.status === "confirmed" && b.dayOffset >= 0).length;

  const decide = (id: string, kind: Decision["kind"]) => {
    setDetailId(null);
    setDecision({ id, kind });
  };
  const confirm = () => {
    if (!target || !decision) return;
    const learner = target.person.firstName;
    const accepted = decision.kind === "accept";
    setBookings((list) => list.map((b) => (b.id === target.id ? { ...b, status: accepted ? "awaiting_payment" : "declined" } : b)));
    setDecision(null);
    setFeedback((prev) => ({
      id: (prev?.id ?? 0) + 1,
      title: accepted ? `${personName(target.person)}'s request accepted: awaiting payment` : `${personName(target.person)}'s request declined`,
      detail: accepted
        ? `The session is not confirmed yet: ${learner} would pay first. Simulated: no notification, payment or booking was created.`
        : `The request is now Declined. Simulated: ${learner} was not notified.`,
    }));
  };

  const summary: { label: string; value: number; icon: IconName }[] = [
    { label: "Pending requests", value: counts.pending, icon: "inbox" },
    { label: "Upcoming sessions", value: upcoming, icon: "bookings" },
    { label: "Completed sessions", value: counts.completed, icon: "check" },
  ];

  return (
    <div className="w-full pb-16 pt-6 sm:pt-8">
      <div className="rise max-w-[640px]">
        <h1 className="font-serif text-[34px] font-medium leading-[1.08] tracking-[-0.025em] text-navy sm:text-[40px]">Booking Requests</h1>
        <p className="mt-2 text-pretty text-[15.5px] leading-[1.55] text-ink">
          Review session requests from Learners. Accepting a request asks the Learner to pay; the session is confirmed after
          payment.
        </p>
      </div>

      <section aria-label="Booking summary (sample counts)" className="surface mt-6 grid grid-cols-3">
        {summary.map(({ label, value, icon }, i) => (
          <div key={label} className={`flex flex-col gap-1 px-4 py-4 sm:flex-row sm:items-center sm:gap-3 sm:px-5 ${i > 0 ? "border-l border-navy/8" : ""}`}>
            <Icon name={icon} size={20} className="hidden shrink-0 text-navy/50 sm:block" />
            <p className="flex flex-col">
              <span className="font-serif text-[26px] font-medium leading-none text-navy tabular-nums">{value}</span>
              <span className="mt-1 text-[13px] leading-tight text-ink">{label}</span>
            </p>
          </div>
        ))}
      </section>

      <ActionFeedback message={feedback} />

      <div className="mt-6">
        <StatusFilter value={filter} onChange={setFilter} counts={counts} total={bookings.length} />
      </div>
      <p className="sr-only" role="status">
        {shown.length} {shown.length === 1 ? "request" : "requests"} shown
      </p>

      {shown.length === 0 ? (
        <NoBookings filter={filter} onShowAll={() => setFilter("all")} perspective="coach" />
      ) : (
        <RevealList key={filter} playIfVisible className="surface mt-5 divide-y divide-navy/8">
          {shown.map((b) => (
            <BookingRow
              key={b.id}
              booking={b}
              perspective="coach"
              today={today}
              actions={
                <>
                  {b.status === "pending" && (
                    <>
                      <button type="button" onClick={() => decide(b.id, "accept")} className="btn btn-primary btn-sm">
                        Accept<span className="sr-only"> request from {personName(b.person)}</span>
                      </button>
                      <button type="button" onClick={() => decide(b.id, "decline")} className="btn btn-secondary btn-sm">
                        Decline<span className="sr-only"> request from {personName(b.person)}</span>
                      </button>
                    </>
                  )}
                  <button type="button" onClick={() => setDetailId(b.id)} className="btn btn-ghost btn-sm">
                    View details<span className="sr-only">: {personName(b.person)}</span>
                  </button>
                </>
              }
            />
          ))}
        </RevealList>
      )}

      <BookingDetailsDialog
        booking={detail}
        perspective="coach"
        today={today}
        onClose={() => setDetailId(null)}
        actions={
          detail?.status === "pending" ? (
            <>
              <button type="button" onClick={() => decide(detail.id, "decline")} className="btn btn-secondary">
                Decline
              </button>
              <button type="button" onClick={() => decide(detail.id, "accept")} className="btn btn-primary">
                Accept request
              </button>
            </>
          ) : (
            <button type="button" onClick={() => setDetailId(null)} className="btn btn-primary">
              Done
            </button>
          )
        }
      />
      <ConfirmDialog
        open={decision !== null && target !== null}
        title={decision?.kind === "decline" ? "Decline this request?" : "Accept this request?"}
        description={
          target
            ? decision?.kind === "decline"
              ? `${personName(target.person)}'s request for ${target.service.title} will be declined. Simulated: nothing is sent.`
              : `${personName(target.person)}'s request moves to Awaiting payment. The session is confirmed only after ${target.person.firstName} pays. Simulated: nothing is sent or charged.`
            : ""
        }
        confirmLabel={decision?.kind === "decline" ? "Decline request" : "Accept request"}
        cancelLabel="Not now"
        destructive={decision?.kind === "decline"}
        onConfirm={confirm}
        onCancel={() => setDecision(null)}
      />
      <DemoCaption />
    </div>
  );
}
