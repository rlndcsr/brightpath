"use client";

import { Icon } from "@/components/dashboard/icons";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import { FORMAT_LABEL, areaLabel, coachName, formatMinutes, formatPeso, fromPrice, type SampleCoach } from "./fixtures";
import { CoachAvatar, PrototypeNotice, SampleRating, Star } from "./ui";

/** PRESENTATION PROTOTYPE (fictional data). A public Coach profile built from a local fixture. */
export function CoachProfilePrototype({ coach }: { coach: SampleCoach }) {
  const name = coachName(coach);
  const requestHref = `/discover/coaches/${coach.slug}/request`;
  const minutes = [...new Set(coach.services.map((s) => s.minutes))].sort((a, b) => a - b);

  return (
    <div className="w-full pb-16 pt-6 sm:pt-8">
      <PrototypeNotice />
      <GuardedLink
        href="/discover"
        className="mt-5 inline-flex items-center gap-1.5 rounded-md text-[14px] font-semibold text-navy hover:underline"
      >
        <Icon name="chevronLeft" size={18} />
        Discover Coaches
      </GuardedLink>

      <div className="mt-5 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px] lg:gap-x-10">
        <header className="rise flex flex-col gap-5 sm:flex-row sm:items-center" style={{ "--d": "0ms" } as React.CSSProperties}>
          <CoachAvatar coach={coach} size={96} />
          <div className="min-w-0">
            <h1 className="font-serif text-[34px] font-medium leading-[1.06] tracking-[-0.025em] text-navy sm:text-[42px]">{name}</h1>
            <p className="mt-2 max-w-[560px] text-pretty text-[16px] leading-[1.5] text-ink">{coach.headline}</p>
            <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
              <SampleRating coach={coach} />
              <span className="tag font-semibold">{areaLabel(coach.area)}</span>
              <span className="text-[14px] text-ink">
                {coach.formats.map((f) => FORMAT_LABEL[f]).join(" or ")}
                {coach.city && coach.formats.includes("in-person") ? ` · ${coach.city}` : ""}
              </span>
            </div>
            {/* Mobile: the primary action sits in the first view; on desktop it lives in the sticky summary. */}
            <GuardedLink href={requestHref} className="btn btn-primary mt-5 w-full min-[480px]:w-auto lg:hidden">
              Request a session
              <Icon name="arrowRight" size={18} className="arrow" />
            </GuardedLink>
          </div>
        </header>

        {/* Session summary: beside the profile on desktop (sticky), straight after the header on mobile. */}
        <aside
          aria-labelledby="summary-heading"
          className="surface rise p-6 lg:sticky lg:top-24 lg:col-start-2 lg:row-span-2 lg:row-start-1"
          style={{ "--d": "120ms" } as React.CSSProperties}
        >
          <h2 id="summary-heading" className="text-[15px] font-semibold text-navy">
            Sessions with {coach.firstName}
          </h2>
          <p className="mt-3 text-[14px] text-ink">
            From <span className="font-serif text-[30px] font-medium tracking-[-0.02em] text-navy">{formatPeso(fromPrice(coach))}</span>{" "}
            per session
          </p>
          <p className="text-[12.5px] text-ink">Sample rate for this prototype</p>
          <dl className="mt-5 divide-y divide-navy/10 border-y border-navy/10 text-[14px]">
            <div className="flex justify-between gap-4 py-2.5">
              <dt className="text-ink">Format</dt>
              <dd className="text-right font-medium text-navy">{coach.formats.map((f) => FORMAT_LABEL[f]).join(", ")}</dd>
            </div>
            <div className="flex justify-between gap-4 py-2.5">
              <dt className="text-ink">Duration</dt>
              <dd className="text-right font-medium text-navy">{minutes.map(formatMinutes).join(", ")}</dd>
            </div>
            <div className="flex justify-between gap-4 py-2.5">
              <dt className="text-ink">Languages</dt>
              <dd className="text-right font-medium text-navy">{coach.languages.join(", ")}</dd>
            </div>
          </dl>
          <GuardedLink href={requestHref} className="btn btn-primary mt-5 w-full max-lg:hidden">
            Request a session
            <Icon name="arrowRight" size={18} className="arrow" />
          </GuardedLink>
          <p className="mt-3 text-[13px] leading-snug text-ink">
            {coach.firstName} reviews each request and replies before a session is confirmed. No payment is taken when
            you send a request.
          </p>
        </aside>

        <div className="min-w-0 divide-y divide-navy/10 lg:col-start-1">
          <Section id="about" title={`About ${coach.firstName}`}>
            {coach.about.map((p) => (
              <p key={p} className="mt-3 max-w-[68ch] text-pretty text-[15.5px] leading-[1.65] text-navy/90">
                {p}
              </p>
            ))}
          </Section>

          <Section id="skills" title="Skills and expertise">
            <ul className="mt-4 flex flex-wrap gap-2">
              {coach.skills.map((s) => (
                <li key={s} className="tag">
                  {s}
                </li>
              ))}
            </ul>
          </Section>

          <Section id="experience" title="Experience and qualifications">
            <p className="mt-1.5 text-[13px] text-ink">Described by the Coach. Not verified by BrightPath.</p>
            <ul className="mt-4 space-y-2.5">
              {coach.experience.map((e) => (
                <li key={e} className="flex items-start gap-3 text-[15px] leading-snug text-navy">
                  <Icon name="check" size={18} className="mt-px shrink-0 text-navy/55" />
                  {e}
                </li>
              ))}
            </ul>
          </Section>

          <Section id="services" title="Learning services">
            <ul className="mt-4 divide-y divide-navy/10 rounded-2xl border border-navy/10 bg-white">
              {coach.services.map((s) => (
                <li key={s.id} className="flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
                  <div className="min-w-0">
                    <h3 className="text-[16px] font-semibold text-navy">{s.title}</h3>
                    <p className="mt-0.5 text-[14px] leading-snug text-ink">{s.summary}</p>
                    <p className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13.5px] text-ink">
                      <span className="inline-flex items-center gap-1">
                        <Icon name="clock" size={15} />
                        {formatMinutes(s.minutes)}
                      </span>
                      <span>{s.formats.map((f) => FORMAT_LABEL[f]).join(" or ")}</span>
                    </p>
                  </div>
                  <div className="flex shrink-0 items-center justify-between gap-4 sm:flex-col sm:items-end sm:gap-2">
                    <p className="text-[17px] font-semibold text-navy">
                      {formatPeso(s.price)}
                      <span className="sr-only"> sample rate</span>
                    </p>
                    <GuardedLink href={`${requestHref}?service=${s.id}`} className="btn btn-secondary btn-sm">
                      Request<span className="sr-only"> {s.title}</span>
                    </GuardedLink>
                  </div>
                </li>
              ))}
            </ul>
          </Section>

          <Section id="reviews" title="What learners say">
            <p className="mt-1.5 flex items-center gap-1.5 text-[13px] text-ink">
              <Star />
              {coach.rating.toFixed(1)} from {coach.reviewCount} reviews · Illustrative sample reviews, not real learners
            </p>
            <ul className="mt-4 grid gap-4 sm:grid-cols-2">
              {coach.reviews.map((r) => (
                <li key={r.author} className="surface p-5">
                  <p role="img" className="flex items-center gap-0.5" aria-label={`${r.rating} out of 5 (sample)`}>
                    {Array.from({ length: 5 }, (_, i) => (
                      <Star key={i} className={i < r.rating ? "text-[#c98a00]" : "text-navy/15"} />
                    ))}
                  </p>
                  <blockquote className="mt-3 text-pretty text-[15px] leading-[1.6] text-navy">“{r.text}”</blockquote>
                  <p className="mt-3 text-[13px] text-ink">
                    {r.author} · {r.when}
                  </p>
                </li>
              ))}
            </ul>
          </Section>
        </div>
      </div>
    </div>
  );
}

function Section({ id, title, children }: { id: string; title: string; children: React.ReactNode }) {
  return (
    <section aria-labelledby={`${id}-heading`} className="py-8 first:pt-2 lg:first:pt-8">
      <h2 id={`${id}-heading`} className="font-serif text-[24px] font-medium tracking-[-0.02em] text-navy">
        {title}
      </h2>
      {children}
    </section>
  );
}
