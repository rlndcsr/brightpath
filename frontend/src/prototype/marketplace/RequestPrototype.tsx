"use client";

import { useEffect, useRef, useState } from "react";
import { Icon } from "@/components/dashboard/icons";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import { FORMAT_LABEL, coachName, formatMinutes, formatPeso, type SampleCoach, type SessionFormat } from "./fixtures";
import { CoachAvatar, PrototypeNotice } from "./ui";

/**
 * PRESENTATION PROTOTYPE (fictional data). A simulated session request: choose, review, "send". State lives in this
 * component only: nothing is sent to the backend, stored in the browser or shared with anyone.
 */

type Stage = "form" | "review" | "sent";
type Field = "service" | "format" | "date" | "time" | "message";

const TIMES = ["9:00 AM", "10:30 AM", "1:00 PM", "3:30 PM", "6:00 PM", "7:30 PM"];
const MESSAGE_MAX = 500;
const dayFormat = new Intl.DateTimeFormat("en-PH", { weekday: "short", day: "numeric", month: "short" });
const longDayFormat = new Intl.DateTimeFormat("en-PH", { weekday: "long", day: "numeric", month: "long" });

function nextDays(count: number) {
  const today = new Date();
  return Array.from({ length: count }, (_, i) => new Date(today.getFullYear(), today.getMonth(), today.getDate() + i + 1));
}

export function RequestPrototype({ coach, initialService }: { coach: SampleCoach; initialService?: string }) {
  const [days] = useState(() => nextDays(7));
  const [stage, setStage] = useState<Stage>("form");
  const [serviceId, setServiceId] = useState(coach.services.find((s) => s.id === initialService)?.id ?? (coach.services.length === 1 ? coach.services[0].id : ""));
  const service = coach.services.find((s) => s.id === serviceId);
  const [format, setFormat] = useState<SessionFormat | "">(coach.formats.length === 1 ? coach.formats[0] : "");
  const [dayIndex, setDayIndex] = useState<number | null>(null);
  const [time, setTime] = useState("");
  const [message, setMessage] = useState("");
  const [errors, setErrors] = useState<Field[]>([]);
  const headingRef = useRef<HTMLHeadingElement>(null);
  const errorRef = useRef<HTMLDivElement>(null);
  const first = coach.firstName;
  const profileHref = `/discover/coaches/${coach.slug}`;

  // A service limits the formats on offer; keep the format consistent with it.
  const formats = service ? service.formats : coach.formats;
  const chosenFormat = format && formats.includes(format) ? format : formats.length === 1 ? formats[0] : "";

  useEffect(() => {
    if (stage === "form") return;
    window.scrollTo({ top: 0 });
    headingRef.current?.focus();
  }, [stage]);

  const missing = (): Field[] => {
    const list: Field[] = [];
    if (!service) list.push("service");
    if (!chosenFormat) list.push("format");
    if (dayIndex === null) list.push("date");
    if (!time) list.push("time");
    if (message.trim().length === 0) list.push("message");
    return list;
  };

  const review = (e: React.FormEvent) => {
    e.preventDefault();
    const list = missing();
    setErrors(list);
    if (list.length > 0) {
      requestAnimationFrame(() => errorRef.current?.focus());
      return;
    }
    setStage("review");
  };

  const ERROR_TEXT: Record<Field, string> = {
    service: "Choose a learning service.",
    format: "Choose a session format.",
    date: "Choose a date.",
    time: "Choose a time.",
    message: `Tell ${first} what you would like to work on.`,
  };
  const has = (f: Field) => errors.includes(f) && missing().includes(f);

  const summary = (
    <dl className="divide-y divide-navy/10 text-[14px]">
      <Row label="Service" value={service ? service.title : "Not chosen yet"} muted={!service} />
      <Row label="Format" value={chosenFormat ? FORMAT_LABEL[chosenFormat] : "Not chosen yet"} muted={!chosenFormat} />
      <Row
        label="Date and time"
        value={dayIndex !== null && time ? `${longDayFormat.format(days[dayIndex])}, ${time}` : "Not chosen yet"}
        muted={dayIndex === null || !time}
      />
      <Row label="Duration" value={service ? formatMinutes(service.minutes) : "—"} muted={!service} />
      <div className="flex items-baseline justify-between gap-4 py-3">
        <dt className="text-ink">Sample price</dt>
        <dd className="text-right font-serif text-[24px] font-medium text-navy">{service ? formatPeso(service.price) : "—"}</dd>
      </div>
    </dl>
  );

  if (stage === "sent" && service && chosenFormat && dayIndex !== null) {
    return (
      <div className="w-full max-w-[760px] pb-16 pt-6 sm:pt-8">
        <PrototypeNotice />
        <section aria-labelledby="sent-heading" className="surface rise mt-6 p-6 sm:p-8" style={{ "--d": "0ms" } as React.CSSProperties}>
          <span className="inline-flex size-11 items-center justify-center rounded-full bg-mint/15 text-success">
            <Icon name="check" size={24} />
          </span>
          <h1 ref={headingRef} tabIndex={-1} id="sent-heading" className="mt-4 font-serif text-[30px] font-medium leading-tight tracking-[-0.02em] text-navy outline-none">
            Simulated request complete
          </h1>
          <p className="mt-2 text-pretty text-[15.5px] leading-[1.6] text-ink">
            In the finished BrightPath, {first} would now review your request and accept it or suggest another time. You
            would only be asked to pay after {first} confirms.
          </p>
          <p className="mt-4 rounded-xl border border-sun/70 bg-sun-soft/45 px-4 py-3 text-[14px] leading-snug text-navy">
            <strong className="font-semibold">This was a simulation.</strong> No booking, payment, notification or Coach
            request was created, and nothing was saved.
          </p>

          <h2 className="mt-7 text-[15px] font-semibold text-navy">What happens next in the real flow</h2>
          <ol className="mt-3 space-y-3">
            {[
              { title: "Request sent", text: `Your goal and preferred time go to ${first}.`, done: true },
              { title: "Coach reviews", text: `${first} accepts or proposes another time.`, done: false },
              { title: "Session confirmed", text: "You confirm and pay securely, then meet online or in person.", done: false },
            ].map((step, i) => (
              <li key={step.title} className="flex items-start gap-3">
                <span
                  className={`mt-0.5 inline-flex size-6 shrink-0 items-center justify-center rounded-full text-[12px] font-semibold ${
                    step.done ? "bg-navy text-white" : "border border-navy/25 text-navy"
                  }`}
                >
                  {step.done ? <Icon name="check" size={14} /> : i + 1}
                </span>
                <span className="text-[14.5px] leading-snug">
                  <span className="font-semibold text-navy">{step.title}</span>
                  {step.done && <span className="text-ink"> (simulated)</span>}
                  <span className="block text-ink">{step.text}</span>
                </span>
              </li>
            ))}
          </ol>

          <div className="mt-7 rounded-2xl border border-navy/10 px-5">
            <div className="flex items-center gap-3 border-b border-navy/10 py-4">
              <CoachAvatar coach={coach} size={40} />
              <p className="text-[15px] font-semibold text-navy">{coachName(coach)}</p>
            </div>
            {summary}
          </div>

          <div className="mt-7 flex flex-col gap-3 sm:flex-row">
            <GuardedLink href="/discover" className="btn btn-primary">
              Discover more Coaches
            </GuardedLink>
            <GuardedLink href={profileHref} className="btn btn-secondary">
              Back to {first}&apos;s profile
            </GuardedLink>
          </div>
        </section>
      </div>
    );
  }

  return (
    <div className="w-full pb-16 pt-6 sm:pt-8">
      <PrototypeNotice />
      <GuardedLink href={profileHref} className="mt-5 inline-flex items-center gap-1.5 rounded-md text-[14px] font-semibold text-navy hover:underline">
        <Icon name="chevronLeft" size={18} />
        {coachName(coach)}
      </GuardedLink>

      {stage === "review" ? (
        <section aria-labelledby="review-heading" className="mt-5 max-w-[760px]">
          <h1 ref={headingRef} tabIndex={-1} id="review-heading" className="font-serif text-[34px] font-medium leading-[1.08] tracking-[-0.025em] text-navy outline-none">
            Review your request
          </h1>
          <p className="mt-2 text-[15.5px] leading-[1.55] text-ink">
            Check the details before sending. {first} will review the request before anything is confirmed.
          </p>
          <div className="surface mt-6 p-6 sm:p-7">
            <div className="flex items-center gap-3 border-b border-navy/10 pb-4">
              <CoachAvatar coach={coach} size={44} />
              <div>
                <p className="text-[16px] font-semibold text-navy">{coachName(coach)}</p>
                <p className="text-[13.5px] text-ink">{coach.headline}</p>
              </div>
            </div>
            {summary}
            <div className="border-t border-navy/10 pt-4">
              <p className="text-[13px] font-semibold text-navy">Your message</p>
              <p className="mt-1 whitespace-pre-wrap break-words text-[14.5px] leading-[1.6] text-navy/90">{message.trim()}</p>
            </div>
          </div>
          <p className="mt-4 text-[13.5px] text-ink">Sending is simulated: no request, booking or payment is created.</p>
          <div className="mt-5 flex flex-col gap-3 sm:flex-row">
            <button type="button" onClick={() => setStage("sent")} className="btn btn-primary">
              Send request
              <Icon name="arrowRight" size={18} className="arrow" />
            </button>
            <button type="button" onClick={() => setStage("form")} className="btn btn-secondary">
              Edit details
            </button>
          </div>
        </section>
      ) : (
        <>
          <h1 className="rise mt-5 font-serif text-[34px] font-medium leading-[1.08] tracking-[-0.025em] text-navy sm:text-[40px]">
            Request a session with {first}
          </h1>
          <p className="mt-2 max-w-[620px] text-[15.5px] leading-[1.55] text-ink">
            Choose a service and a time that suits you. {first} reviews every request and replies before a session is
            confirmed.
          </p>

          <div className="mt-7 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px] lg:gap-x-10">
            <form noValidate onSubmit={review} className="min-w-0 space-y-6">
              {errors.length > 0 && missing().length > 0 && (
                <div
                  ref={errorRef}
                  tabIndex={-1}
                  role="alert"
                  className="rounded-xl border border-error bg-white px-4 py-3 text-[14px] text-navy outline-none"
                >
                  <p className="font-semibold text-error">A few details are missing:</p>
                  <ul className="mt-1.5 list-disc space-y-0.5 pl-5">
                    {missing().map((f) => (
                      <li key={f}>
                        <a href={`#field-${f}`} className="underline">
                          {ERROR_TEXT[f]}
                        </a>
                      </li>
                    ))}
                  </ul>
                </div>
              )}

              <Step id="service" n={1} legend="Learning service" error={has("service") ? ERROR_TEXT.service : undefined}>
                <div className="grid gap-3">
                  {coach.services.map((s) => (
                    <ChoiceCard key={s.id} name="service" checked={serviceId === s.id} onChange={() => setServiceId(s.id)}>
                      <span className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                        <span className="text-[15.5px] font-semibold text-navy">{s.title}</span>
                        <span className="text-[15px] font-semibold text-navy">
                          {formatPeso(s.price)}
                          <span className="sr-only"> sample price</span>
                        </span>
                      </span>
                      <span className="mt-1 block text-[14px] leading-snug text-ink">
                        {s.summary} · {formatMinutes(s.minutes)}
                      </span>
                    </ChoiceCard>
                  ))}
                </div>
              </Step>

              <Step id="format" n={2} legend="Session format" error={has("format") ? ERROR_TEXT.format : undefined}>
                <div className="flex flex-wrap gap-2">
                  {formats.map((f) => (
                    <ChoicePill key={f} name="format" checked={chosenFormat === f} onChange={() => setFormat(f)}>
                      {FORMAT_LABEL[f]}
                      {f === "in-person" && coach.city ? ` · ${coach.city}` : ""}
                    </ChoicePill>
                  ))}
                </div>
                {formats.length === 1 && <p className="mt-2 text-[13px] text-ink">This service is offered {FORMAT_LABEL[formats[0]].toLowerCase()} only.</p>}
              </Step>

              <Step id="date" n={3} legend="Preferred date" error={has("date") ? ERROR_TEXT.date : undefined} hint="Illustrative availability for the prototype.">
                <div className="flex flex-wrap gap-2">
                  {days.map((d, i) => (
                    <ChoicePill key={d.toISOString()} name="date" checked={dayIndex === i} onChange={() => setDayIndex(i)}>
                      {dayFormat.format(d)}
                    </ChoicePill>
                  ))}
                </div>
              </Step>

              <Step id="time" n={4} legend="Preferred time" error={has("time") ? ERROR_TEXT.time : undefined}>
                <div className="flex flex-wrap gap-2">
                  {TIMES.map((t) => (
                    <ChoicePill key={t} name="time" checked={time === t} onChange={() => setTime(t)}>
                      {t}
                    </ChoicePill>
                  ))}
                </div>
              </Step>

              <div id="field-message" className="surface p-5 sm:p-6">
                <label htmlFor="request-message" className="flex items-center gap-3 text-[16px] font-semibold text-navy">
                  <StepNumber n={5} />
                  Your learning goal
                </label>
                <p id="request-message-hint" className="mt-2 text-[13.5px] text-ink">
                  A sentence or two about what you want to work on helps {first} prepare.
                </p>
                <textarea
                  id="request-message"
                  value={message}
                  onChange={(e) => setMessage(e.target.value.slice(0, MESSAGE_MAX))}
                  rows={4}
                  maxLength={MESSAGE_MAX}
                  aria-invalid={has("message") || undefined}
                  aria-describedby={`request-message-hint${has("message") ? " request-message-error" : ""} request-message-count`}
                  placeholder="For example: I have an exam in three weeks and want to practise past questions."
                  className="field mt-3 px-3.5 py-3 leading-[1.55]"
                />
                <div className="mt-1.5 flex justify-between gap-4 text-[13px]">
                  <span id="request-message-error" className="text-error">
                    {has("message") ? ERROR_TEXT.message : ""}
                  </span>
                  <span id="request-message-count" className="shrink-0 text-ink">
                    {message.length}/{MESSAGE_MAX}
                  </span>
                </div>
              </div>

              <button type="submit" className="btn btn-primary w-full sm:w-auto">
                Review request
                <Icon name="arrowRight" size={18} className="arrow" />
              </button>
            </form>

            <aside aria-labelledby="request-summary-heading" className="surface p-6 lg:sticky lg:top-24">
              <div className="flex items-center gap-3 border-b border-navy/10 pb-4">
                <CoachAvatar coach={coach} size={44} />
                <div className="min-w-0">
                  <h2 id="request-summary-heading" className="text-[15px] font-semibold text-navy">
                    Your request
                  </h2>
                  <p className="text-[13.5px] text-ink">with {coachName(coach)}</p>
                </div>
              </div>
              {summary}
              <p className="border-t border-navy/10 pt-3 text-[12.5px] leading-snug text-ink">
                Sample price for the prototype. No payment is taken when you send a request.
              </p>
            </aside>
          </div>
        </>
      )}
    </div>
  );
}

function Row({ label, value, muted }: { label: string; value: string; muted?: boolean }) {
  return (
    <div className="flex justify-between gap-4 py-3">
      <dt className="shrink-0 text-ink">{label}</dt>
      <dd className={`text-right font-medium ${muted ? "text-ink/80" : "text-navy"}`}>{value}</dd>
    </div>
  );
}

function StepNumber({ n }: { n: number }) {
  return (
    <span aria-hidden="true" className="inline-flex size-7 shrink-0 items-center justify-center rounded-full bg-navy text-[13px] font-semibold text-white">
      {n}
    </span>
  );
}

function Step({
  id,
  n,
  legend,
  hint,
  error,
  children,
}: {
  id: Field;
  n: number;
  legend: string;
  hint?: string;
  error?: string;
  children: React.ReactNode;
}) {
  return (
    <fieldset
      id={`field-${id}`}
      aria-describedby={[hint && `${id}-hint`, error && `${id}-error`].filter(Boolean).join(" ") || undefined}
      className={`surface min-w-0 p-5 sm:p-6 ${error ? "border-error!" : ""}`}
    >
      <legend className="float-left flex w-full items-center gap-3 text-[16px] font-semibold text-navy">
        <StepNumber n={n} />
        {legend}
      </legend>
      <div className="clear-both pt-4">
        {hint && (
          <p id={`${id}-hint`} className="-mt-1 mb-3 text-[13.5px] text-ink">
            {hint}
          </p>
        )}
        {children}
        {error && (
          <p id={`${id}-error`} className="mt-2.5 text-[13.5px] text-error">
            {error}
          </p>
        )}
      </div>
    </fieldset>
  );
}

const choiceFocus = "has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-navy";

function ChoiceCard({ name, checked, onChange, children }: { name: string; checked: boolean; onChange: () => void; children: React.ReactNode }) {
  return (
    <label
      className={`flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition-colors duration-150 motion-reduce:transition-none ${choiceFocus} ${
        checked ? "border-navy bg-sky-pale/45 shadow-[inset_0_0_0_1px_var(--color-navy)]" : "border-navy/15 bg-white hover:border-navy/40"
      }`}
    >
      <input type="radio" name={name} checked={checked} onChange={onChange} className="mt-1 size-4 shrink-0 accent-navy" />
      <span className="min-w-0 flex-1">{children}</span>
    </label>
  );
}

function ChoicePill({ name, checked, onChange, children }: { name: string; checked: boolean; onChange: () => void; children: React.ReactNode }) {
  return (
    <label
      className={`inline-flex h-10 cursor-pointer items-center rounded-full border px-4 text-[14px] font-medium transition-colors duration-150 motion-reduce:transition-none ${choiceFocus} ${
        checked ? "border-navy bg-navy text-white" : "border-navy/20 bg-white text-navy hover:border-navy/45"
      }`}
    >
      <input type="radio" name={name} checked={checked} onChange={onChange} className="sr-only" />
      {checked && <Icon name="check" size={15} className="-ml-1 mr-1.5" />}
      {children}
    </label>
  );
}
