"use client";

import { CoachGate } from "@/components/coach/CoachGate";
import { Icon } from "@/components/dashboard/icons";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import { areaLabel, formatMinutes, formatPeso } from "./fixtures";
import { FORMAT_CHOICES, levelLabel, outcomeList, priceValue, toSampleService, type CoachService, type ServiceDraft } from "./services";
import { useServicesPrototype } from "./ServicesStore";
import { ServiceRow, ServicesPrototypeNotice } from "./ui";

/**
 * PRESENTATION PROTOTYPE. A service as Learners would see it: the detail view, then the same row a Coach profile shows
 * (`ServiceRow`, shared with the public profile prototype). Used by the editor's preview step and the preview route.
 * Incomplete drafts show what they have.
 */
export function ServicePreview({ service }: { service: ServiceDraft & { id?: string } }) {
  const outcomes = outcomeList(service.outcomes);
  const price = priceValue(service.price);
  const format = FORMAT_CHOICES.find((f) => f.key === service.format)?.label;
  const faceToFace = service.format === "in-person" || service.format === "both";
  const row = toSampleService(service);
  const facts = [
    service.minutes ? { icon: "clock" as const, text: formatMinutes(service.minutes) } : null,
    format ? { icon: "discover" as const, text: service.format === "both" ? "Online or face-to-face" : format } : null,
    service.level ? { icon: "grow" as const, text: levelLabel(service.level) } : null,
    faceToFace && service.location.trim() ? { icon: "home" as const, text: service.location.trim() } : null,
  ].filter((f) => f !== null);

  return (
    <div>
      <article aria-labelledby="preview-title" className="surface overflow-hidden">
        <div className="p-6 sm:p-8">
          {service.area && (
            <p className="flex items-center gap-2 text-[13.5px] font-medium text-ink">
              <Icon name={service.area} size={17} className="text-navy/60" />
              {areaLabel(service.area)}
            </p>
          )}
          <h2 id="preview-title" className="mt-2 text-balance font-serif text-[28px] font-medium leading-[1.12] tracking-[-0.02em] text-navy wrap-anywhere sm:text-[32px]">
            {service.title.trim() || "Untitled service"}
          </h2>
          {facts.length > 0 && (
            <ul className="mt-3 flex flex-wrap gap-x-5 gap-y-1.5 text-[14px] text-ink">
              {facts.map((f) => (
                <li key={f.text} className="inline-flex items-center gap-1.5">
                  <Icon name={f.icon} size={16} className="text-navy/55" />
                  {f.text}
                </li>
              ))}
            </ul>
          )}
          {service.description.trim() && (
            <p className="mt-5 max-w-[68ch] whitespace-pre-line text-pretty text-[15.5px] leading-[1.65] text-navy wrap-anywhere">
              {service.description.trim()}
            </p>
          )}

          {outcomes.length > 0 && (
            <>
              <h3 className="mt-7 text-[15px] font-semibold text-navy">What you&apos;ll learn</h3>
              <ul className="mt-3 space-y-2.5">
                {outcomes.map((o) => (
                  <li key={o} className="flex items-start gap-3 text-[15px] leading-snug text-navy wrap-anywhere">
                    <Icon name="check" size={18} className="mt-px shrink-0 text-success" />
                    {o}
                  </li>
                ))}
              </ul>
            </>
          )}

          {service.skills.length > 0 && (
            <>
              <h3 className="mt-7 text-[15px] font-semibold text-navy">Skills and topics</h3>
              <ul className="mt-3 flex flex-wrap gap-2">
                {service.skills.map((s) => (
                  <li key={s} className="tag">
                    {s}
                  </li>
                ))}
              </ul>
            </>
          )}

          {service.preparation.trim() && (
            <>
              <h3 className="mt-7 text-[15px] font-semibold text-navy">Before your session</h3>
              <p className="mt-2 max-w-[68ch] text-[15px] leading-[1.6] text-ink wrap-anywhere">{service.preparation.trim()}</p>
            </>
          )}
        </div>
        <div className="flex flex-col gap-3 border-t border-navy/8 bg-canvas px-6 py-5 sm:flex-row sm:items-center sm:justify-between sm:px-8">
          <p className="text-[14px] text-ink">
            {Number.isNaN(price) || price <= 0 ? (
              "Sample price not set yet"
            ) : (
              <>
                <span className="font-serif text-[26px] font-medium tracking-[-0.02em] text-navy">{formatPeso(price)}</span> per session
                (sample)
              </>
            )}
          </p>
          <span className="text-[13.5px] text-ink">Learners would request a session from your profile.</span>
        </div>
      </article>

      {row && (
        <section aria-labelledby="row-preview-heading" className="mt-8">
          <h2 id="row-preview-heading" className="text-[15px] font-semibold text-navy">
            In your Coach profile
          </h2>
          <p className="mt-1 text-[13.5px] text-ink">How this service would be listed among your learning services.</p>
          <ul className="mt-3 rounded-2xl border border-navy/10 bg-white">
            <ServiceRow service={row} />
          </ul>
        </section>
      )}
    </div>
  );
}

/** `/coach/services/[id]`: preview of one sample service, for the Coach workspace (Active and Paused Coaches). */
export function ServicePreviewPrototype({ serviceId }: { serviceId: string }) {
  return <CoachGate page="dashboard">{() => <PreviewPage serviceId={serviceId} />}</CoachGate>;
}

function PreviewPage({ serviceId }: { serviceId: string }) {
  const { find } = useServicesPrototype();
  const service = find(serviceId);
  if (!service) return <ServiceUnavailable />;
  const incomplete = service.status === "draft" && !toSampleService(service);

  return (
    <div className="w-full max-w-[880px] pb-16 pt-6 sm:pt-8">
      <BackToServices />
      <div className="mt-4">
        <ServicesPrototypeNotice />
      </div>
      <div className="rise mt-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h1 className="font-serif text-[34px] font-medium leading-[1.08] tracking-[-0.025em] text-navy sm:text-[40px]">Service preview</h1>
          <p className="mt-2 flex flex-wrap items-center gap-2 text-[15px] text-ink">
            <StatusTag status={service.status} />
            How Learners would see this service.
          </p>
        </div>
        <GuardedLink href={`/coach/services/${service.id}/edit`} className="btn btn-primary shrink-0">
          <Icon name="edit" size={18} />
          Edit service
        </GuardedLink>
      </div>
      {incomplete && (
        <p className="mt-5 rounded-xl border border-navy/12 bg-white px-4 py-3 text-[14px] text-navy">
          This draft is incomplete. Edit it to add the missing details before creating the service.
        </p>
      )}
      <div className="mt-6">
        <ServicePreview service={service} />
      </div>
    </div>
  );
}

export function StatusTag({ status }: { status: CoachService["status"] }) {
  return status === "active" ? (
    <span className="tag bg-success/10 font-semibold text-success">
      <span aria-hidden="true" className="size-1.5 rounded-full bg-current" />
      Active
    </span>
  ) : (
    <span className="tag tag-muted font-semibold">Draft</span>
  );
}

export function BackToServices() {
  return (
    <GuardedLink href="/coach/services" className="inline-flex items-center gap-1.5 rounded-md text-[14px] font-semibold text-navy hover:underline">
      <Icon name="chevronLeft" size={18} />
      My Services
    </GuardedLink>
  );
}

/** A service id the in-memory sample list doesn't have (for example after a refresh reset it). */
export function ServiceUnavailable() {
  return (
    <div className="w-full max-w-[640px] pb-16 pt-6 sm:pt-8">
      <BackToServices />
      <div className="surface mt-6 p-8 text-center">
        <h1 className="font-serif text-[26px] font-medium text-navy">This sample service isn&apos;t available</h1>
        <p className="mt-2 text-[15px] leading-[1.6] text-ink">
          Prototype changes last only until the page is refreshed or you leave My Services, so it may have been reset.
        </p>
        <GuardedLink href="/coach/services" className="btn btn-primary mt-6">
          Back to My Services
        </GuardedLink>
      </div>
    </div>
  );
}
