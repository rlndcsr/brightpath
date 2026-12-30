"use client";

import { useState } from "react";
import { CoachGate, CoachSkeleton } from "@/components/coach/CoachGate";
import { useOneTimeNotice } from "@/components/coach/CoachStatusProvider";
import { useObjectUrls, useSavedPhotoUrl } from "@/components/coach/PhotoField";
import { Icon } from "@/components/dashboard/icons";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import type { CoachProfile, CoachService, CoachStatus } from "@/lib/api";
import { learningAreaLabel } from "@/lib/coach/catalog";
import { initials } from "@/lib/initials";
import { formatLabel, formatMinutes, levelLabel, needsLocation, NOT_DISCOVERABLE } from "@/lib/services/catalog";
import { outcomeList, toForm, type ServiceForm } from "@/lib/services/form";
import { checkPrice, formatPeso } from "@/lib/services/price";
import {
  ActionMessage,
  areaIcon,
  Availability,
  BackToServices,
  CoachLimitNotice,
  pageHeading,
  RestrictionNotice,
  ServiceLoadError,
  ServiceNotFound,
  StatusTag,
  type Message,
} from "./ServiceNotices";
import { useServiceActions } from "./useServiceActions";
import { useServiceData } from "./useServiceData";

/**
 * A service as Learners would see it, for its owner only (FR-053 to FR-055). The editor passes its unsaved input, the
 * saved preview passes the saved version. Missing details are marked as missing and nothing is invented. The Coach's
 * name, headline and photo come from the Coach profile; no other account information, rating, badge or booking action
 * is shown.
 */
export function ServicePreview({ form, profile }: { form: ServiceForm; profile: CoachProfile }) {
  const urls = useObjectUrls();
  const photoUrl = useSavedPhotoUrl(profile.profile.photo?.id ?? null, urls);
  const { first_name: firstName, last_name: lastName } = profile.account_name;
  const outcomes = outcomeList(form.outcomes);
  const price = checkPrice(form.price);
  const location = form.location ? [form.location.city?.name, form.location.area.name].filter(Boolean).join(", ") : "";
  const facts = [
    { label: "Session", value: form.duration_minutes ? `One-on-one, ${formatMinutes(form.duration_minutes)}` : "", missing: "Session duration not added yet", icon: "clock" as const },
    { label: "Format", value: formatLabel(form.delivery_format), missing: "Session format not added yet", icon: "discover" as const },
    { label: "Experience level", value: levelLabel(form.experience_level), missing: "Experience level not added yet", icon: "grow" as const },
    ...(needsLocation(form.delivery_format)
      ? [{ label: "Location", value: form.location?.city ? location : "", missing: "City or municipality not added yet", icon: "home" as const }]
      : []),
  ];

  return (
    <article aria-labelledby="preview-title" className="surface overflow-hidden">
      <div className="p-6 sm:p-8">
        <p className="flex items-center gap-2 text-[13.5px] font-medium text-ink">
          {form.learning_area ? (
            <>
              <Icon name={areaIcon(form.learning_area)} size={17} className="shrink-0 text-navy/60" />
              {learningAreaLabel(form.learning_area)}
            </>
          ) : (
            <Missing>Learning area not added yet</Missing>
          )}
        </p>
        <h2 id="preview-title" className="mt-2 text-balance font-serif text-[28px] font-medium leading-[1.12] tracking-[-0.02em] text-navy wrap-anywhere sm:text-[32px]">
          {form.title.trim() || <Missing>Title not added yet</Missing>}
        </h2>

        <div className="mt-4 flex items-center gap-3">
          <span className="inline-flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-full bg-sky-pale font-serif text-[17px] font-semibold text-navy">
            {photoUrl ? (
              // A local object URL from the owner-only endpoint; next/image adds nothing for an in-memory blob.
              // eslint-disable-next-line @next/next/no-img-element
              <img src={photoUrl} alt="" className="size-full object-cover" />
            ) : (
              <span aria-hidden="true">{initials(firstName, lastName) || "?"}</span>
            )}
          </span>
          <div className="min-w-0">
            <p className="text-[15px] font-semibold text-navy wrap-anywhere">{`${firstName} ${lastName}`.trim()}</p>
            <p className="text-[14px] leading-snug text-ink wrap-anywhere">
              {profile.profile.headline?.trim() || <Missing>No headline on your Coach profile yet</Missing>}
            </p>
          </div>
        </div>

        <ul className="mt-5 flex flex-wrap gap-x-5 gap-y-1.5 text-[14px] text-ink">
          {facts.map((f) => (
            <li key={f.label} className="inline-flex items-center gap-1.5">
              <Icon name={f.icon} size={16} className="shrink-0 text-navy/55" />
              <span className="sr-only">{f.label}: </span>
              {f.value ? <span className="wrap-anywhere">{f.value}</span> : <Missing>{f.missing}</Missing>}
            </li>
          ))}
        </ul>

        <p className="mt-5 max-w-[68ch] whitespace-pre-line text-pretty text-[15.5px] leading-[1.65] text-navy wrap-anywhere">
          {form.description.trim() || <Missing>Description not added yet</Missing>}
        </p>

        <h3 className="mt-7 text-[15px] font-semibold text-navy">What you&apos;ll work towards</h3>
        {outcomes.length > 0 ? (
          <>
            <p className="mt-1 text-[13.5px] text-ink">Learning objectives, not guaranteed results.</p>
            <ul className="mt-3 space-y-2.5">
              {outcomes.map((o, i) => (
                <li key={i} className="flex items-start gap-3 text-[15px] leading-snug text-navy">
                  <Icon name="check" size={18} className="mt-px shrink-0 text-success" />
                  <span className="min-w-0 wrap-anywhere">{o}</span>
                </li>
              ))}
            </ul>
          </>
        ) : (
          <p className="mt-2 text-[15px]">
            <Missing>Learning outcomes not added yet</Missing>
          </p>
        )}

        <h3 className="mt-7 text-[15px] font-semibold text-navy">Skills and topics</h3>
        {form.skills.length > 0 ? (
          <ul className="mt-3 flex flex-wrap gap-2">
            {form.skills.map((s) => (
              <li key={s} className="tag wrap-anywhere">
                {s}
              </li>
            ))}
          </ul>
        ) : (
          <p className="mt-2 text-[15px]">
            <Missing>Skills or topics not added yet</Missing>
          </p>
        )}

        {form.preparation.trim() && (
          <>
            <h3 className="mt-7 text-[15px] font-semibold text-navy">Before your session</h3>
            <p className="mt-2 max-w-[68ch] whitespace-pre-line text-[15px] leading-[1.6] text-ink wrap-anywhere">{form.preparation.trim()}</p>
          </>
        )}
      </div>
      <div className="flex flex-col gap-2 border-t border-navy/8 bg-canvas px-6 py-5 sm:flex-row sm:items-center sm:justify-between sm:px-8">
        <p className="text-[14px] text-ink">
          {price.ok ? (
            <>
              <span className="font-serif text-[26px] font-medium tracking-[-0.02em] text-navy">{formatPeso(price.value)}</span> per session
            </>
          ) : (
            <Missing>{form.price.trim() ? "Price needs correcting" : "Price not added yet"}</Missing>
          )}
        </p>
        <p className="text-[13.5px] text-ink">{NOT_DISCOVERABLE}</p>
      </div>
    </article>
  );
}

function Missing({ children }: { children: React.ReactNode }) {
  return <span className="font-sans text-[0.95em] font-normal italic tracking-normal text-warning">{children}</span>;
}

/** `/coach/services/[id]`: the saved preview, with the actions its status and the Coach's state allow. */
export function ServicePreviewPage({ serviceId }: { serviceId: string }) {
  return <CoachGate page="services">{(coach) => <SavedPreview key={serviceId} coach={coach} serviceId={serviceId} />}</CoachGate>;
}

function SavedPreview({ coach, serviceId }: { coach: CoachStatus; serviceId: string }) {
  const { data, retry, reload, setService } = useServiceData(serviceId, coach.state);
  const { message: arrival } = useOneTimeNotice("service");
  const [message, setMessage] = useState<Message | null>(arrival ? { text: arrival, tone: "success" } : null);
  const { ask, dialog } = useServiceActions({
    onDone: (text, service) => {
      setService(service);
      setMessage({ text, tone: "success" });
    },
    onProblem: (text, outdated) => {
      setMessage({ text, tone: "error" });
      if (outdated) reload();
    },
  });

  if (data.phase === "loading") return <CoachSkeleton />;
  if (data.phase === "error") return <ServiceLoadError onRetry={retry} />;
  if (data.phase === "missing" || !data.service) return <ServiceNotFound />;

  const { service, profile } = data;
  const { actions } = service;
  const publishable = actions.publish && service.issues.length === 0;

  return (
    <div className="w-full max-w-[880px] pb-16 pt-6 sm:pt-8">
      <BackToServices />
      <div className="mt-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h1 className={pageHeading}>Service preview</h1>
          <p className="mt-2 flex flex-wrap items-center gap-2 text-[15px] text-ink">
            <StatusTag status={service.status} />
            Saved version. Only you can see this page.
          </p>
        </div>
        {actions.edit && (
          <GuardedLink href={`/coach/services/${service.id}/edit`} className={`btn shrink-0 ${publishable ? "btn-secondary" : "btn-primary"}`}>
            <Icon name="edit" size={18} />
            Edit service
          </GuardedLink>
        )}
      </div>

      <ActionMessage message={message} className="mt-5" />
      <CoachLimitNotice coach={coach} className="mt-5" />
      <RestrictionNotice restriction={service.restriction} className="mt-5" />

      <section aria-label="Availability" className="surface mt-5 px-5 py-4">
        <Availability service={service} />
        <Issues service={service} />
      </section>

      <div className="mt-6">
        <ServicePreview form={toForm(service)} profile={profile} />
      </div>

      {(publishable || actions.unpublish || actions.archive) && (
        <div className="mt-6 flex flex-col gap-3 border-t border-navy/8 pt-6 sm:flex-row sm:flex-wrap sm:items-center">
          {publishable && (
            <button type="button" onClick={() => ask("publish", service)} className="btn btn-primary">
              {service.status === "unpublished" ? "Republish" : "Publish"}
            </button>
          )}
          {actions.unpublish && (
            <button type="button" onClick={() => ask("unpublish", service)} className="btn btn-secondary">
              Unpublish
            </button>
          )}
          {actions.archive && (
            <button type="button" onClick={() => ask("archive", service)} className="btn btn-danger">
              Archive
            </button>
          )}
          {actions.unpublish && <p className="text-[13.5px] text-ink">To archive this service, unpublish it first.</p>}
        </div>
      )}
      {dialog}
    </div>
  );
}

/** What a Draft, Published or Unpublished service still needs, with how to correct it (FR-033, FR-067). */
function Issues({ service }: { service: CoachService }) {
  if (service.issues.length === 0) return null;
  return (
    <div className="mt-3 border-t border-navy/8 pt-3 text-[13.5px] leading-snug">
      <p className="font-semibold text-navy">{service.status === "published" ? "To correct" : "Needed before you can publish"}</p>
      <ul className="mt-1 list-disc space-y-0.5 pl-5 text-ink">
        {service.issues.map((issue) => (
          <li key={`${issue.field}-${issue.kind}`}>{issue.message}</li>
        ))}
      </ul>
    </div>
  );
}
