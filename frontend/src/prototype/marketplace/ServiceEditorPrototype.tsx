"use client";

import { useEffect, useRef, useState } from "react";
import { FieldError } from "@/components/auth/AuthField";
import { CoachGate } from "@/components/coach/CoachGate";
import { ChoiceGroup, TagInput, TextField } from "@/components/coach/fields";
import { Icon } from "@/components/dashboard/icons";
import { GuardedLink, useNavigation, useUnsavedChanges } from "@/components/navigation/NavigationBlocker";
import { AREAS, areaLabel, formatMinutes, formatPeso } from "./fixtures";
import {
  DURATIONS,
  EMPTY_DRAFT,
  FIELD_ID,
  FORMAT_CHOICES,
  LEVELS,
  LIMITS,
  levelLabel,
  priceValue,
  validateDraft,
  validateService,
  type CoachService,
  type ServiceDraft,
  type ServiceField,
} from "./services";
import { BackToServices, ServicePreview, ServiceUnavailable, StatusTag } from "./ServicePreview";
import { useServicesPrototype } from "./ServicesStore";
import { ChoicePill, ServicesPrototypeNotice } from "./ui";

/**
 * PRESENTATION PROTOTYPE. `/coach/services/new` and `/coach/services/[id]/edit`: the service form, then a preview
 * step (Back to editing keeps every value), then simulated creation. Everything stays in React state; the fields and
 * limits are illustrative, not approved business rules.
 */
export function ServiceEditorPrototype({ serviceId }: { serviceId?: string }) {
  return <CoachGate page="dashboard">{() => <EditorEntry key={serviceId ?? "new"} serviceId={serviceId} />}</CoachGate>;
}

function EditorEntry({ serviceId }: { serviceId?: string }) {
  const { find } = useServicesPrototype();
  const existing = serviceId ? find(serviceId) : undefined;
  if (serviceId && !existing) return <ServiceUnavailable />;
  return <Editor existing={existing} />;
}

const toDraft = (s: CoachService): ServiceDraft =>
  Object.fromEntries(Object.entries(s).filter(([key]) => key !== "id" && key !== "status")) as ServiceDraft;

type Check = "none" | "draft" | "full";

function Editor({ existing }: { existing?: CoachService }) {
  const { save } = useServicesPrototype();
  const { forceNavigate } = useNavigation();
  const [initial] = useState<ServiceDraft>(() => (existing ? toDraft(existing) : EMPTY_DRAFT));
  const [draft, setDraft] = useState<ServiceDraft>(initial);
  const [stage, setStage] = useState<"edit" | "preview">("edit");
  const [check, setCheck] = useState<Check>("none");
  const [done, setDone] = useState(false);
  const summaryRef = useRef<HTMLDivElement>(null);
  const headingRef = useRef<HTMLHeadingElement>(null);
  const firstRender = useRef(true);

  const set = <K extends keyof ServiceDraft>(key: K, value: ServiceDraft[K]) => setDraft((d) => ({ ...d, [key]: value }));
  const errors = check === "full" ? validateService(draft) : check === "draft" ? validateDraft(draft) : {};
  const errorList = (Object.keys(FIELD_ID) as ServiceField[]).filter((f) => errors[f]);
  const dirty = !done && JSON.stringify(draft) !== JSON.stringify(initial);
  const isActive = existing?.status === "active";
  const faceToFace = draft.format === "in-person" || draft.format === "both";

  const saveDraft = () => {
    if (Object.keys(validateDraft(draft)).length > 0) {
      setCheck("draft");
      requestAnimationFrame(() => summaryRef.current?.focus());
      return false;
    }
    save(existing?.id ?? null, draft, "draft");
    return true;
  };
  useUnsavedChanges(dirty, { save: async () => saveDraft(), discard: () => setDraft(initial) });

  // Each step starts at the top with its heading focused (not on first arrival).
  useEffect(() => {
    if (firstRender.current) {
      firstRender.current = false;
      return;
    }
    window.scrollTo({ top: 0 });
    headingRef.current?.focus();
  }, [stage]);

  const finish = (status: "draft" | "active") => {
    if (status === "draft" && !saveDraft()) return;
    if (status === "active") save(existing?.id ?? null, draft, "active");
    setDone(true);
    forceNavigate("/coach/services");
  };

  const preview = () => {
    const problems = validateService(draft);
    setCheck("full");
    if (Object.keys(problems).length > 0) {
      requestAnimationFrame(() => summaryRef.current?.focus());
      return;
    }
    setStage("preview");
  };

  const title = existing ? "Edit service" : "Create a service";
  const primaryLabel = isActive ? "Save changes" : "Create service";

  if (stage === "preview") {
    return (
      <div className="w-full max-w-[880px] pb-16 pt-6 sm:pt-8">
        <ServicesPrototypeNotice />
        <div className="rise mt-6">
          <h1 ref={headingRef} tabIndex={-1} className="font-serif text-[34px] font-medium leading-[1.08] tracking-[-0.025em] text-navy outline-none sm:text-[40px]">
            Preview your service
          </h1>
          <p className="mt-2 max-w-[620px] text-pretty text-[15.5px] leading-[1.55] text-ink">
            This is how Learners would see it. Check the details, then {isActive ? "save your changes" : "create the service"}, or go back
            to make changes.
          </p>
        </div>
        <div className="rise mt-6" style={{ "--d": "60ms" } as React.CSSProperties}>
          <ServicePreview service={draft} />
        </div>
        <div className="mt-8 flex flex-col-reverse gap-3 border-t border-navy/8 pt-6 sm:flex-row sm:justify-between">
          <button type="button" onClick={() => setStage("edit")} className="btn btn-secondary">
            <Icon name="chevronLeft" size={18} />
            Back to editing
          </button>
          <button type="button" onClick={() => finish("active")} className="btn btn-primary">
            <Icon name="check" size={18} />
            {primaryLabel}
          </button>
        </div>
        <p className="mt-3 text-[13px] text-ink sm:text-right">Simulated: nothing is published or shown to Learners.</p>
      </div>
    );
  }

  const actions = (
    <div className="flex flex-col gap-2.5">
      <button type="submit" form="service-form" className="btn btn-primary w-full">
        Preview service
        <Icon name="arrowRight" size={18} className="arrow" />
      </button>
      {!isActive && (
        <button type="button" onClick={() => finish("draft")} className="btn btn-secondary w-full">
          Save as draft
        </button>
      )}
      <GuardedLink href="/coach/services" className="btn btn-ghost w-full">
        Cancel
      </GuardedLink>
    </div>
  );
  const price = priceValue(draft.price);

  return (
    <div className="w-full pb-16 pt-6 sm:pt-8">
      <BackToServices />
      <div className="mt-4">
        <ServicesPrototypeNotice />
      </div>
      <div className="rise mt-6 max-w-[680px]">
        <h1 ref={headingRef} tabIndex={-1} className="font-serif text-[34px] font-medium leading-[1.08] tracking-[-0.025em] text-navy outline-none sm:text-[40px]">
          {title}
        </h1>
        <p className="mt-2 text-pretty text-[15.5px] leading-[1.55] text-ink">
          Describe one learning service: what Learners will work on, how sessions run and your sample price. You can preview
          it before {isActive ? "saving" : "creating it"}.
        </p>
      </div>

      <div className="mt-7 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px] lg:gap-x-10">
        <form
          id="service-form"
          noValidate
          onSubmit={(e) => {
            e.preventDefault();
            preview();
          }}
          className="min-w-0 space-y-6"
        >
          {errorList.length > 0 && (
            <div ref={summaryRef} tabIndex={-1} role="alert" className="rounded-xl border border-error bg-white px-4 py-3 text-[14px] text-navy outline-none">
              <p className="font-semibold text-error">{check === "draft" ? "Add a title to save a draft:" : "A few details need attention:"}</p>
              <ul className="mt-1.5 list-disc space-y-0.5 pl-5">
                {errorList.map((f) => (
                  <li key={f}>
                    <a href={`#${FIELD_ID[f]}`} className="underline">
                      {errors[f]}
                    </a>
                  </li>
                ))}
              </ul>
            </div>
          )}

          <FormSection id="basics" title="Basic information" description="The essentials Learners see first.">
            <TextField
              id={FIELD_ID.title}
              label="Service title"
              value={draft.title}
              onChange={(v) => set("title", v)}
              placeholder="e.g. IELTS Speaking Mock Interview"
              count={LIMITS.title}
              error={errors.title}
            />
            <div>
              <label htmlFor={FIELD_ID.area} className="block text-[14px] font-semibold text-navy">
                Learning area
              </label>
              <select
                id={FIELD_ID.area}
                value={draft.area}
                onChange={(e) => set("area", e.target.value as ServiceDraft["area"])}
                aria-invalid={errors.area ? true : undefined}
                aria-describedby={errors.area ? `${FIELD_ID.area}-error` : undefined}
                className="field mt-2 h-11 px-3"
              >
                <option value="">Choose a learning area</option>
                {AREAS.map((a) => (
                  <option key={a.key} value={a.key}>
                    {a.label}
                  </option>
                ))}
              </select>
              <FieldError id={`${FIELD_ID.area}-error`} message={errors.area} />
            </div>
            <TextField
              id={FIELD_ID.description}
              label="Service description"
              value={draft.description}
              onChange={(v) => set("description", v)}
              hint="What happens in a session and who it is for."
              count={LIMITS.description}
              multiline
              rows={5}
              error={errors.description}
            />
            <div>
              <TagInput
                id={FIELD_ID.skills}
                label="Skills or topics covered"
                hint={`Press Enter or Add after each one, up to ${LIMITS.skills}.`}
                maxLength={LIMITS.skill}
                disabled={draft.skills.length >= LIMITS.skills}
                onAdd={(value) => {
                  if (draft.skills.some((s) => s.toLowerCase() === value.toLowerCase())) return "You already added that one.";
                  if (draft.skills.length >= LIMITS.skills) return `Add up to ${LIMITS.skills}.`;
                  set("skills", [...draft.skills, value]);
                  return null;
                }}
              />
              {draft.skills.length > 0 && (
                <ul aria-label="Added skills and topics" className="mt-3 flex flex-wrap gap-2">
                  {draft.skills.map((s) => (
                    <li key={s} className="tag pr-1">
                      {s}
                      <button
                        type="button"
                        onClick={() => set("skills", draft.skills.filter((x) => x !== s))}
                        aria-label={`Remove ${s}`}
                        className="inline-flex size-6 items-center justify-center rounded-full text-navy/70 hover:bg-navy/10 hover:text-navy"
                      >
                        <Icon name="close" size={14} />
                      </button>
                    </li>
                  ))}
                </ul>
              )}
              <FieldError id={`${FIELD_ID.skills}-required`} message={errors.skills} />
            </div>
          </FormSection>

          <FormSection id="experience" title="Learning experience" description="Who the service suits and what Learners take away.">
            <ChoiceGroup id={FIELD_ID.level} legend="Learner level" error={errors.level}>
              {LEVELS.map((l) => (
                <ChoicePill key={l.key} name="level" checked={draft.level === l.key} onChange={() => set("level", l.key)}>
                  {l.label}
                </ChoicePill>
              ))}
            </ChoiceGroup>
            <TextField
              id={FIELD_ID.outcomes}
              label="Learning outcomes"
              value={draft.outcomes}
              onChange={(v) => set("outcomes", v)}
              hint={`One outcome per line, up to ${LIMITS.outcomes}.`}
              placeholder={"e.g. Answer Part 2 cue cards with a clear structure"}
              multiline
              rows={4}
              error={errors.outcomes}
            />
            <TextField
              id="service-preparation"
              label="Preparation or requirements (optional)"
              value={draft.preparation}
              onChange={(v) => set("preparation", v)}
              hint="Anything Learners should bring or do beforehand."
              count={LIMITS.preparation}
              multiline
              rows={3}
            />
          </FormSection>

          <FormSection id="session" title="Session details" description="How and for how long each session runs.">
            <ChoiceGroup id={FIELD_ID.format} legend="Session format" error={errors.format}>
              {FORMAT_CHOICES.map((f) => (
                <ChoicePill key={f.key} name="format" checked={draft.format === f.key} onChange={() => set("format", f.key)}>
                  {f.label}
                </ChoicePill>
              ))}
            </ChoiceGroup>
            {faceToFace && (
              <div className="rise">
                <TextField
                  id={FIELD_ID.location}
                  label="Sample location"
                  value={draft.location}
                  onChange={(v) => set("location", v)}
                  hint="City or area for face-to-face sessions, e.g. Quezon City. A sample only."
                  maxLength={LIMITS.location}
                  error={errors.location}
                />
              </div>
            )}
            <ChoiceGroup id={FIELD_ID.minutes} legend="Session duration" error={errors.minutes}>
              {DURATIONS.map((m) => (
                <ChoicePill key={m} name="duration" checked={draft.minutes === m} onChange={() => set("minutes", m)}>
                  {formatMinutes(m)}
                </ChoicePill>
              ))}
            </ChoiceGroup>
          </FormSection>

          <FormSection id="pricing" title="Pricing" description="A sample price for the walkthrough. No payment is taken.">
            <div>
              <label htmlFor={FIELD_ID.price} className="block text-[14px] font-semibold text-navy">
                Sample price per session (PHP)
              </label>
              <div className="relative mt-2 max-w-[260px]">
                <span aria-hidden="true" className="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-[15px] font-medium text-ink">
                  ₱
                </span>
                <input
                  id={FIELD_ID.price}
                  type="text"
                  inputMode="numeric"
                  autoComplete="off"
                  value={draft.price}
                  onChange={(e) => set("price", e.target.value)}
                  placeholder="750"
                  aria-invalid={errors.price ? true : undefined}
                  aria-describedby={`${FIELD_ID.price}-hint${errors.price ? ` ${FIELD_ID.price}-error` : ""}`}
                  className="field h-11 pl-8 pr-3.5 tabular-nums"
                />
              </div>
              <p id={`${FIELD_ID.price}-hint`} className="mt-2 text-[13px] leading-snug text-ink">
                Philippine pesos per session, in whole pesos.
              </p>
              <FieldError id={`${FIELD_ID.price}-error`} message={errors.price} />
            </div>
          </FormSection>

          <div className="lg:hidden">{actions}</div>
        </form>

        <aside aria-labelledby="summary-heading" className="lg:sticky lg:top-24">
          <div className="surface p-6">
            <div className="flex items-center justify-between gap-3">
              <h2 id="summary-heading" className="text-[15px] font-semibold text-navy">
                Service summary
              </h2>
              {existing ? <StatusTag status={existing.status} /> : <span className="tag tag-muted">New</span>}
            </div>
            <p className="mt-3 line-clamp-3 font-serif text-[20px] font-medium leading-snug tracking-[-0.015em] text-navy wrap-anywhere">
              {draft.title.trim() || <span className="text-ink/70">Untitled service</span>}
            </p>
            <dl className="mt-4 divide-y divide-navy/10 text-[14px]">
              <SummaryRow label="Learning area" value={draft.area ? areaLabel(draft.area) : ""} />
              <SummaryRow label="Level" value={levelLabel(draft.level)} />
              <SummaryRow label="Format" value={FORMAT_CHOICES.find((f) => f.key === draft.format)?.label ?? ""} />
              <SummaryRow label="Duration" value={draft.minutes ? formatMinutes(draft.minutes) : ""} />
              <div className="flex items-baseline justify-between gap-4 pt-3">
                <dt className="text-ink">Sample price</dt>
                <dd className="text-right font-serif text-[22px] font-medium text-navy">{Number.isNaN(price) || price <= 0 ? "—" : formatPeso(price)}</dd>
              </div>
            </dl>
            <div className="mt-5 hidden lg:block">{actions}</div>
          </div>
        </aside>
      </div>
    </div>
  );
}

function FormSection({ id, title, description, children }: { id: string; title: string; description: string; children: React.ReactNode }) {
  return (
    <section aria-labelledby={`${id}-heading`} className="surface p-6 sm:p-7">
      <h2 id={`${id}-heading`} className="font-serif text-[22px] font-medium tracking-[-0.02em] text-navy">
        {title}
      </h2>
      <p className="mt-1 text-[14px] leading-snug text-ink">{description}</p>
      <div className="mt-5 space-y-6">{children}</div>
    </section>
  );
}

function SummaryRow({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex items-baseline justify-between gap-4 py-2.5">
      <dt className="text-ink">{label}</dt>
      <dd className={`text-right font-medium ${value ? "text-navy" : "text-ink/70"}`}>{value || "Not set"}</dd>
    </div>
  );
}
