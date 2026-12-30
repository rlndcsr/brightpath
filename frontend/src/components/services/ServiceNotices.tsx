"use client";

import { useEffect, useRef } from "react";
import { Icon, type IconName } from "@/components/dashboard/icons";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import type { AvailabilityReason, CoachService, CoachStatus, ServiceStatus } from "@/lib/api";
import { NOT_DISCOVERABLE, REASON_TEXT, STATUS_LABEL } from "@/lib/services/catalog";

// Shared pieces of the service pages (Feature 004 FR-007, FR-047, FR-052, FR-057, FR-064).

export const pageHeading = "font-serif text-[34px] font-medium leading-[1.08] tracking-[-0.025em] text-navy outline-none sm:text-[40px]";

const AREA_ICON: Record<string, IconName> = {
  academics: "academics",
  technology: "technology",
  languages: "languages",
  creative_skills: "creative",
  career_business: "career",
  gaming_hobbies: "gaming",
};
export const areaIcon = (code: string): IconName => AREA_ICON[code] ?? "services";

export function StatusTag({ status }: { status: ServiceStatus }) {
  return (
    <span className={`tag shrink-0 font-semibold ${status === "published" ? "bg-success/10 text-success" : "tag-muted"}`}>
      {status === "published" && <span aria-hidden="true" className="size-1.5 rounded-full bg-current" />}
      <span className="sr-only">Status: </span>
      {STATUS_LABEL[status]}
    </span>
  );
}

export function BackToServices() {
  return (
    <GuardedLink href="/coach/services" className="inline-flex min-h-6 items-center gap-1.5 rounded-md text-[14px] font-semibold text-navy hover:underline">
      <Icon name="chevronLeft" size={18} />
      My Services
    </GuardedLink>
  );
}

export type Message = { text: string; tone: "success" | "error" };

/**
 * The result of the Coach's last action. Always mounted, so it is announced; it also takes focus when a new message
 * arrives, because the control that caused it may be far away or gone.
 */
export function ActionMessage({ message, className = "" }: { message: Message | null; className?: string }) {
  const ref = useRef<HTMLParagraphElement>(null);
  useEffect(() => {
    if (message) ref.current?.focus();
  }, [message]);
  return (
    <div role="status" className={message ? className : undefined}>
      {message && (
        <p
          ref={ref}
          id="action-message"
          tabIndex={-1}
          className={`flex scroll-mt-24 items-start gap-2.5 rounded-xl border px-4 py-3 text-[14px] font-medium leading-snug text-navy outline-none ${
            message.tone === "success" ? "border-mint/50 bg-mint/12" : "border-error/40 bg-white"
          }`}
        >
          <Icon name={message.tone === "success" ? "check" : "info"} size={18} className={`mt-px shrink-0 ${message.tone === "success" ? "text-success" : "text-error"}`} />
          {message.text}
        </p>
      )}
    </div>
  );
}

/** The generic notice, with the explanation only when one is authorized for the Coach. Nothing else is known here (FR-047, FR-068). */
export function RestrictionNotice({ restriction, className = "" }: { restriction: CoachService<unknown>["restriction"]; className?: string }) {
  if (!restriction) return null;
  return (
    <div className={`rounded-xl border border-error/40 bg-white px-4 py-3 text-[14px] leading-snug text-navy ${className}`}>
      <p className="flex items-start gap-2.5 font-semibold">
        <Icon name="lock" size={18} className="mt-px shrink-0 text-error" />
        {restriction.notice}
      </p>
      {restriction.explanation && <p className="mt-1.5 whitespace-pre-line pl-7 wrap-anywhere">{restriction.explanation}</p>}
    </div>
  );
}

/** Whether the service is available now and why not, separate from its status (FR-052). */
export function Availability({ service }: { service: CoachService<unknown> }) {
  if (service.status === "archived") return <p className="text-[13.5px] leading-snug text-ink">Archived and read-only.</p>;
  if (service.availability.ready) return <p className="text-[13.5px] leading-snug text-ink">Ready to offer. {NOT_DISCOVERABLE}</p>;
  // The restriction has its own notice beside this list.
  const reasons = service.availability.reasons.filter((r: AvailabilityReason) => r !== "restricted");
  return (
    <div className="text-[13.5px] leading-snug text-ink">
      <p className="font-semibold text-navy">Currently unavailable</p>
      {reasons.length > 0 && (
        <ul className="mt-1 space-y-0.5">
          {reasons.map((r) => (
            <li key={r}>{REASON_TEXT[r]}</li>
          ))}
        </ul>
      )}
    </div>
  );
}

/** What the Coach's own state prevents, in plain language. A Suspended Coach sees only the generic explanation (F002 FR-090). */
export function coachLimit(coach: CoachStatus): string | null {
  if (coach.capabilities.publish_services) return null;
  if (coach.capabilities.manage_services)
    return "Your Coach participation is paused. You can create, edit, unpublish and archive services, but you can't publish them while it is paused.";
  switch (coach.state) {
    case "suspended":
      return `${coach.status_explanation ? `${coach.status_explanation} ` : ""}You can view your services, but you can't create or change them.`;
    case "deactivated":
      return "Your Coach profile is deactivated. You can view your services, but you can't create or change them.";
    default:
      return "Coach features are currently unavailable. You can view your services, but you can't create or change them.";
  }
}

export function CoachLimitNotice({ coach, className = "" }: { coach: CoachStatus; className?: string }) {
  const text = coachLimit(coach);
  if (!text) return null;
  return (
    <p className={`flex flex-wrap items-start gap-x-2.5 gap-y-1 rounded-xl border border-sun bg-sun-soft/45 px-4 py-3 text-[14.5px] font-medium leading-snug text-navy ${className}`}>
      <span className="flex items-start gap-2.5">
        <Icon name="info" size={18} className="mt-px shrink-0 text-warning" />
        {text}
      </span>
      <GuardedLink href="/coach/profile" className="ml-7 rounded font-semibold underline decoration-navy/40 underline-offset-4 hover:decoration-navy">
        See your Coach status
      </GuardedLink>
    </p>
  );
}

function MessagePage({ title, children, action }: { title: string; children: React.ReactNode; action?: React.ReactNode }) {
  return (
    <div className="w-full max-w-[640px] pb-16 pt-6 sm:pt-8">
      <BackToServices />
      <div className="surface mt-6 p-8 text-center">
        <h1 className="font-serif text-[26px] font-medium text-navy">{title}</h1>
        <div className="mt-2 text-[15px] leading-[1.6] text-ink">{children}</div>
        <div className="mt-6 flex justify-center">{action}</div>
      </div>
    </div>
  );
}

const servicesLink = (
  <GuardedLink href="/coach/services" className="btn btn-primary">
    Go to My Services
  </GuardedLink>
);

/** The same page for a service that does not exist and one that belongs to another Coach (US6 scenario 5). */
export function ServiceNotFound() {
  useEffect(() => {
    const previous = document.title;
    document.title = "Service not found · BrightPath";
    return () => {
      document.title = previous;
    };
  }, []);
  return (
    <MessagePage title="Service not found" action={servicesLink}>
      <p>This service doesn&apos;t exist, or it isn&apos;t one of yours.</p>
    </MessagePage>
  );
}

export function ServiceNotEditable({ title, action, children }: { title: string; action?: React.ReactNode; children: React.ReactNode }) {
  return (
    <MessagePage title={title} action={action ?? servicesLink}>
      {children}
    </MessagePage>
  );
}

export function ServiceLoadError({ onRetry }: { onRetry: () => void }) {
  return (
    <div className="w-full max-w-[640px] pb-16 pt-6 sm:pt-8">
      <BackToServices />
      <div className="surface mt-6 p-8 text-center">
        <p role="alert" className="text-[16px] leading-[1.55] text-navy">
          We couldn&apos;t load this page. Check your connection and try again.
        </p>
        <button type="button" onClick={onRetry} className="btn btn-primary mt-6">
          Try again
        </button>
      </div>
    </div>
  );
}
