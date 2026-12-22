"use client";

import { useEffect, useRef, useState } from "react";
import { CoachGate } from "@/components/coach/CoachGate";
import { Icon } from "@/components/dashboard/icons";
import { RevealList } from "@/components/motion/Motion";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import { areaLabel, formatMinutes, formatPeso } from "./fixtures";
import { FORMAT_CHOICES, priceValue, type CoachService } from "./services";
import { StatusTag } from "./ServicePreview";
import { useServicesPrototype, type ServiceNotice } from "./ServicesStore";
import { ServicesPrototypeNotice } from "./ui";

/**
 * PRESENTATION PROTOTYPE. `/coach/services`: the Coach's sample services, with Create, Edit and Preview. `empty` shows
 * the first-time state (no services yet) for the walkthrough.
 */
export function MyServicesPrototype({ empty = false }: { empty?: boolean }) {
  return <CoachGate page="dashboard">{() => <MyServices empty={empty} />}</CoachGate>;
}

function MyServices({ empty }: { empty: boolean }) {
  const { services, notice, clearNotice } = useServicesPrototype();
  const list = empty ? [] : services;
  // The confirmation belongs to this visit only: it clears when the Coach moves on.
  const [shown] = useState(notice);
  useEffect(() => clearNotice, [clearNotice]);

  return (
    <div className="w-full pb-16 pt-6 sm:pt-8">
      <ServicesPrototypeNotice />

      <div className="rise mt-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div className="max-w-[620px]">
          <h1 className="font-serif text-[34px] font-medium leading-[1.08] tracking-[-0.025em] text-navy sm:text-[40px]">My Services</h1>
          <p className="mt-2 text-pretty text-[15.5px] leading-[1.55] text-ink">
            The learning services Learners can request from you: what you teach, how sessions run and your price.
          </p>
        </div>
        {list.length > 0 && <CreateLink className="shrink-0" />}
      </div>

      <div role="status" className="empty:hidden">
        {shown && <Confirmation notice={shown} />}
      </div>

      {list.length === 0 ? (
        <section aria-labelledby="no-services-heading" className="surface mt-6 flex flex-col items-center px-6 py-12 text-center">
          <span className="inline-flex size-12 items-center justify-center rounded-full bg-sky-pale text-navy">
            <Icon name="services" size={24} />
          </span>
          <h2 id="no-services-heading" className="mt-4 font-serif text-[24px] font-medium tracking-[-0.02em] text-navy">
            No services yet
          </h2>
          <p className="mt-2 max-w-[440px] text-pretty text-[15px] leading-[1.6] text-ink">
            Create your first learning service to describe what you teach, how sessions run and your sample price.
          </p>
          <CreateLink className="mt-6" label="Create your first service" />
        </section>
      ) : (
        <RevealList playIfVisible className="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {list.map((s) => (
            <ServiceCard key={s.id} service={s} highlighted={shown?.id === s.id} />
          ))}
        </RevealList>
      )}
    </div>
  );
}

function CreateLink({ className = "", label = "Create Service" }: { className?: string; label?: string }) {
  return (
    <GuardedLink href="/coach/services/new" className={`btn btn-primary ${className}`}>
      <Icon name="plus" size={18} />
      {label}
    </GuardedLink>
  );
}

function Confirmation({ notice }: { notice: ServiceNotice }) {
  const ref = useRef<HTMLDivElement>(null);
  useEffect(() => ref.current?.focus(), []);
  const heading =
    notice.kind === "created" ? "Service created" : notice.kind === "updated" ? "Changes saved" : "Draft saved";
  const detail =
    notice.kind === "draft"
      ? "It is listed below as a draft. Simulated: nothing was saved outside this prototype."
      : "It is listed below as Active. Simulated: nothing was published and no Learner can see it.";
  return (
    <div
      ref={ref}
      tabIndex={-1}
      className="rise mt-6 flex items-start gap-3 rounded-xl border border-mint/50 bg-mint/12 px-4 py-3 text-navy outline-none"
    >
      <Icon name="check" size={20} className="mt-px shrink-0 text-success" />
      <p className="text-[14.5px] leading-snug">
        <strong className="font-semibold">
          {heading}: <span className="wrap-anywhere">“{notice.title}”</span>
        </strong>
        <br />
        <span className="text-ink">{detail}</span>
      </p>
    </div>
  );
}

function ServiceCard({ service: s, highlighted }: { service: CoachService; highlighted: boolean }) {
  const price = priceValue(s.price);
  const format = FORMAT_CHOICES.find((f) => f.key === s.format);
  const facts = [s.minutes ? formatMinutes(s.minutes) : null, format ? (s.format === "both" ? "Online or face-to-face" : format.label) : null].filter(Boolean);

  return (
    <li className={`surface flex flex-col p-5 ${highlighted ? "ring-2 ring-sun" : ""}`}>
      <div className="flex items-center justify-between gap-3">
        <p className="flex min-w-0 items-center gap-2 text-[13.5px] font-medium text-ink">
          {s.area && <Icon name={s.area} size={17} className="shrink-0 text-navy/60" />}
          <span className="truncate">{s.area ? areaLabel(s.area) : "No learning area yet"}</span>
        </p>
        <StatusTag status={s.status} />
      </div>
      <h2 className="mt-3 line-clamp-2 text-[17px] font-semibold leading-snug text-navy wrap-anywhere">{s.title}</h2>
      <p className="mt-1.5 text-[14px] text-ink">{facts.length > 0 ? facts.join(" · ") : "Session details not set"}</p>
      <p className="mt-3 pb-5 text-[14px] text-ink">
        {Number.isNaN(price) || price <= 0 ? (
          "Price not set"
        ) : (
          <>
            <span className="font-serif text-[22px] font-medium tracking-[-0.02em] text-navy">{formatPeso(price)}</span> per session
            <span className="sr-only"> (sample)</span>
          </>
        )}
      </p>
      <div className="mt-auto flex gap-2 border-t border-navy/8 pt-4">
        <GuardedLink href={`/coach/services/${s.id}/edit`} className="btn btn-secondary btn-sm">
          <Icon name="edit" size={16} />
          Edit<span className="sr-only"> {s.title}</span>
        </GuardedLink>
        <GuardedLink href={`/coach/services/${s.id}`} className="btn btn-ghost btn-sm">
          Preview<span className="sr-only"> {s.title}</span>
        </GuardedLink>
      </div>
    </li>
  );
}
