"use client";

import { useState } from "react";
import { Icon } from "@/components/dashboard/icons";
import { RevealList } from "@/components/motion/Motion";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import { ConfirmDialog } from "@/components/ui/Dialog";
import { DemoCaption } from "./ui";
import { ActionFeedback, BookingDetailsDialog, BookingRow, NoBookings, StatusFilter } from "./BookingUI";
import { LEARNER_BOOKINGS, countByStatus, personName, type Booking, type BookingStatus } from "./bookings";

/**
 * PRESENTATION PROTOTYPE. `/bookings`: the Learner's sample bookings with status filters, details and cancelling a
 * pending request. Local React state only; nothing is sent, charged or stored.
 */
export function LearnerBookingsPrototype() {
  const [today] = useState(() => new Date());
  const [bookings, setBookings] = useState<Booking[]>(LEARNER_BOOKINGS);
  const [filter, setFilter] = useState<BookingStatus | "all">("all");
  const [detailId, setDetailId] = useState<string | null>(null);
  const [cancelId, setCancelId] = useState<string | null>(null);
  const [feedback, setFeedback] = useState<{ id: number; title: string; detail: string } | null>(null);

  const counts = countByStatus(bookings);
  const shown = filter === "all" ? bookings : bookings.filter((b) => b.status === filter);
  const detail = bookings.find((b) => b.id === detailId) ?? null;
  const toCancel = bookings.find((b) => b.id === cancelId) ?? null;

  const askCancel = (id: string) => {
    setDetailId(null);
    setCancelId(id);
  };
  const confirmCancel = () => {
    if (!toCancel) return;
    setBookings((list) => list.map((b) => (b.id === toCancel.id ? { ...b, status: "cancelled" } : b)));
    setCancelId(null);
    setFeedback((prev) => ({
      id: (prev?.id ?? 0) + 1,
      title: `Request to ${personName(toCancel.person)} cancelled`,
      detail: `${toCancel.service.title} is now Cancelled. Simulated: no Coach was notified and nothing was charged.`,
    }));
  };

  return (
    <div className="w-full pb-16 pt-6 sm:pt-8">
      <div className="rise flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div className="max-w-[620px]">
          <h1 className="font-serif text-[34px] font-medium leading-[1.08] tracking-[-0.025em] text-navy sm:text-[40px]">My Bookings</h1>
          <p className="mt-2 text-pretty text-[15.5px] leading-[1.55] text-ink">
            Your session requests with Coaches, from request to confirmed session.
          </p>
        </div>
        <GuardedLink href="/discover" className="btn btn-secondary shrink-0">
          <Icon name="discover" size={18} />
          Discover Coaches
        </GuardedLink>
      </div>

      <ActionFeedback message={feedback} />

      <div className="mt-6">
        <StatusFilter value={filter} onChange={setFilter} counts={counts} total={bookings.length} />
      </div>
      <p className="sr-only" role="status">
        {shown.length} {shown.length === 1 ? "booking" : "bookings"} shown
      </p>

      {shown.length === 0 ? (
        <NoBookings filter={filter} onShowAll={() => setFilter("all")} perspective="learner" />
      ) : (
        <RevealList key={filter} playIfVisible className="surface mt-5 divide-y divide-navy/8">
          {shown.map((b) => (
            <BookingRow
              key={b.id}
              booking={b}
              perspective="learner"
              today={today}
              actions={
                <>
                  <button type="button" onClick={() => setDetailId(b.id)} className="btn btn-secondary btn-sm">
                    View details<span className="sr-only">: {b.service.title} with {personName(b.person)}</span>
                  </button>
                  {b.status === "pending" && (
                    <button type="button" onClick={() => askCancel(b.id)} className="btn btn-ghost btn-sm">
                      Cancel request<span className="sr-only">: {b.service.title}</span>
                    </button>
                  )}
                </>
              }
            />
          ))}
        </RevealList>
      )}

      {/* Details before the confirmation: when one replaces the other, the details dialog closes first. */}
      <BookingDetailsDialog
        booking={detail}
        perspective="learner"
        today={today}
        onClose={() => setDetailId(null)}
        actions={
          <>
            {detail?.status === "pending" && (
              <button type="button" onClick={() => askCancel(detail.id)} className="btn btn-secondary">
                Cancel request
              </button>
            )}
            {detail?.status === "awaiting_payment" && (
              <p className="self-center text-[13.5px] text-ink sm:mr-auto">Payment is not part of this prototype.</p>
            )}
            <button type="button" onClick={() => setDetailId(null)} className="btn btn-primary">
              Done
            </button>
          </>
        }
      />
      <ConfirmDialog
        open={toCancel !== null}
        title="Cancel this request?"
        description={
          toCancel
            ? `Your request for ${toCancel.service.title} with ${personName(toCancel.person)} will be cancelled. Simulated: nothing is sent.`
            : ""
        }
        confirmLabel="Cancel request"
        cancelLabel="Keep request"
        destructive
        onConfirm={confirmCancel}
        onCancel={() => setCancelId(null)}
      />
      <DemoCaption />
    </div>
  );
}
