"use client";

import { Icon } from "@/components/dashboard/icons";
import { initials } from "@/lib/initials";
import type { Draft } from "./data";

/**
 * How a Coach profile could look to learners, built only from the prototype's in-memory draft and the signed-in
 * account's name. It is never published. No ratings, prices, availability or booking actions are shown: none of
 * those are approved.
 */
export function CoachPreviewCard({ draft, firstName, lastName, compact }: { draft: Draft; firstName: string; lastName: string; compact?: boolean }) {
  const name = `${firstName} ${lastName}`.trim() || "Your name";
  const skills = compact ? draft.skills.slice(0, 6) : draft.skills;
  const hiddenSkills = draft.skills.length - skills.length;

  return (
    <article
      aria-label="Coach profile preview"
      className="overflow-hidden rounded-[28px] bg-white ring-1 ring-navy/8 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)]"
    >
      <div className="relative h-24 overflow-hidden bg-navy">
        <svg aria-hidden="true" viewBox="0 0 400 96" preserveAspectRatio="xMaxYMid slice" className="absolute inset-0 h-full w-full">
          <circle cx="330" cy="48" r="80" fill="none" stroke="var(--color-sky)" strokeOpacity="0.25" strokeWidth="2" />
          <circle cx="330" cy="48" r="48" fill="none" stroke="var(--color-sky)" strokeOpacity="0.35" strokeWidth="2" />
          <circle cx="330" cy="48" r="18" fill="var(--color-sun)" fillOpacity="0.9" />
          <path d="M0 80 C 90 76, 170 40, 290 48" fill="none" stroke="var(--color-mint-soft)" strokeOpacity="0.6" strokeWidth="3" strokeLinecap="round" strokeDasharray="2 10" />
        </svg>
        <span className="absolute left-4 top-3 rounded-full bg-white/15 px-2.5 py-1 text-[11px] font-semibold uppercase tracking-[0.08em] text-white">
          Profile preview
        </span>
      </div>

      <div className="px-6 pb-6">
        <div className="-mt-10 flex items-end gap-4">
          <span className="relative inline-flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-full bg-sky-pale text-[24px] font-semibold text-navy ring-4 ring-white">
            {draft.photoUrl ? (
              // A local object URL for preview only; next/image adds nothing for an in-memory blob.
              // eslint-disable-next-line @next/next/no-img-element
              <img src={draft.photoUrl} alt="" className="size-full object-cover" />
            ) : (
              <span aria-hidden="true">{initials(firstName, lastName) || "?"}</span>
            )}
          </span>
        </div>

        <h3 className="mt-3 font-serif text-[24px] font-medium leading-tight tracking-[-0.015em] text-navy wrap-anywhere">{name}</h3>
        <p className={`mt-1 text-[15px] leading-snug wrap-anywhere ${draft.headline.trim() ? "font-medium text-navy" : "italic text-ink"}`}>
          {draft.headline.trim() || "Your professional headline"}
        </p>

        {draft.languages.length > 0 && (
          <p className="mt-3 flex items-start gap-2 text-[14px] text-ink">
            <Icon name="languages" size={18} className="mt-px shrink-0" />
            <span>
              <span className="sr-only">Languages: </span>
              {draft.languages.join(" · ")}
            </span>
          </p>
        )}

        {draft.categories.length > 0 && (
          <ul aria-label="Learning areas" className="mt-4 flex flex-wrap gap-1.5">
            {draft.categories.map((c) => (
              <li key={c} className="rounded-full bg-sky-pale px-3 py-1 text-[13px] font-semibold text-navy">
                {c}
              </li>
            ))}
          </ul>
        )}

        <div className="mt-5 border-t border-navy/8 pt-4">
          <h4 className="text-[12px] font-semibold uppercase tracking-[0.06em] text-ink">About</h4>
          <p className={`mt-1.5 whitespace-pre-line text-[14px] leading-[1.6] wrap-anywhere ${draft.bio.trim() ? "text-navy" : "italic text-ink"} ${compact ? "line-clamp-4" : ""}`}>
            {draft.bio.trim() || "Your introduction will appear here."}
          </p>
        </div>

        {skills.length > 0 && (
          <div className="mt-4">
            <h4 className="text-[12px] font-semibold uppercase tracking-[0.06em] text-ink">Subjects and skills</h4>
            <ul className="mt-2 flex flex-wrap gap-1.5">
              {skills.map((s) => (
                <li key={s} className="rounded-full px-3 py-1 text-[13px] font-medium text-navy ring-1 ring-navy/15">
                  {s}
                </li>
              ))}
              {hiddenSkills > 0 && <li className="px-1 py-1 text-[13px] font-medium text-ink">+{hiddenSkills} more</li>}
            </ul>
          </div>
        )}

        {!compact && (draft.experience.trim() || draft.education.trim() || draft.certifications.trim()) && (
          <dl className="mt-5 grid gap-3 border-t border-navy/8 pt-4 text-[14px] leading-[1.55]">
            {draft.experience.trim() && <PreviewRow term="Experience" value={draft.experience} />}
            {draft.education.trim() && <PreviewRow term="Education" value={draft.education} />}
            {draft.certifications.trim() && <PreviewRow term="Certifications" value={draft.certifications} />}
          </dl>
        )}

        {!compact && draft.links.some((l) => l.trim()) && (
          <ul aria-label="Professional links" className="mt-4 grid gap-1.5">
            {draft.links
              .filter((l) => l.trim())
              .map((l, i) => (
                <li key={i} className="flex items-center gap-2 text-[14px] font-medium text-navy wrap-anywhere">
                  <Icon name="link" size={16} className="shrink-0 text-ink" />
                  {l.trim().replace(/^https?:\/\//i, "")}
                </li>
              ))}
          </ul>
        )}
      </div>
    </article>
  );
}

function PreviewRow({ term, value }: { term: string; value: string }) {
  return (
    <div>
      <dt className="text-[12px] font-semibold uppercase tracking-[0.06em] text-ink">{term}</dt>
      <dd className="mt-0.5 whitespace-pre-line text-navy wrap-anywhere">{value.trim()}</dd>
    </div>
  );
}
