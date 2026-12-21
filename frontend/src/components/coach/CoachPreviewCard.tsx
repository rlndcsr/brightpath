"use client";

import { Icon } from "@/components/dashboard/icons";
import { languageLabel, learningAreaLabel } from "@/lib/coach/catalog";
import { initials } from "@/lib/initials";
import type { DraftForm } from "./data";

/**
 * How a Coach profile could look to learners, built from the onboarding values and the account name. It is never
 * published (FR-043). No ratings, prices, availability, badges or booking actions are shown: none are approved.
 * Experience, education, certifications and links are labelled self-reported (FR-023). User text is rendered as text.
 */
export function CoachPreviewCard({
  form,
  photoUrl,
  firstName,
  lastName,
  compact,
}: {
  form: DraftForm;
  photoUrl: string | null;
  firstName: string;
  lastName: string;
  compact?: boolean;
}) {
  const name = `${firstName} ${lastName}`.trim() || "Your name";
  const skills = compact ? form.skills.slice(0, 6) : form.skills;
  const hiddenSkills = form.skills.length - skills.length;
  const links = form.links.map((l) => l.trim()).filter(Boolean);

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
            {photoUrl ? (
              // A local object URL; next/image adds nothing for an in-memory blob.
              // eslint-disable-next-line @next/next/no-img-element
              <img src={photoUrl} alt="" className="size-full object-cover" />
            ) : (
              <span aria-hidden="true">{initials(firstName, lastName) || "?"}</span>
            )}
          </span>
        </div>

        <h3 className="mt-3 font-serif text-[24px] font-medium leading-tight tracking-[-0.015em] text-navy wrap-anywhere">{name}</h3>
        <p className={`mt-1 text-[15px] leading-snug wrap-anywhere ${form.headline.trim() ? "font-medium text-navy" : "italic text-ink"}`}>
          {form.headline.trim() || "Your professional headline"}
        </p>

        {form.languages.length > 0 && (
          <p className="mt-3 flex items-start gap-2 text-[14px] text-ink">
            <Icon name="languages" size={18} className="mt-px shrink-0" />
            <span>
              <span className="sr-only">Languages: </span>
              {form.languages.map(languageLabel).join(" · ")}
            </span>
          </p>
        )}

        {form.learningAreas.length > 0 && (
          <ul aria-label="Learning areas" className="mt-4 flex flex-wrap gap-1.5">
            {form.learningAreas.map((c) => (
              <li key={c} className="rounded-full bg-sky-pale px-3 py-1 text-[13px] font-semibold text-navy">
                {learningAreaLabel(c)}
              </li>
            ))}
          </ul>
        )}

        <div className="mt-5 border-t border-navy/8 pt-4">
          <h4 className="text-[12px] font-semibold uppercase tracking-[0.06em] text-ink">About</h4>
          <p className={`mt-1.5 whitespace-pre-line text-[14px] leading-[1.6] wrap-anywhere ${form.introduction.trim() ? "text-navy" : "italic text-ink"} ${compact ? "line-clamp-4" : ""}`}>
            {form.introduction.trim() || "Your introduction will appear here."}
          </p>
        </div>

        {skills.length > 0 && (
          <div className="mt-4">
            <h4 className="text-[12px] font-semibold uppercase tracking-[0.06em] text-ink">Subjects and skills</h4>
            <ul className="mt-2 flex flex-wrap gap-1.5">
              {skills.map((s) => (
                <li key={s} className="rounded-full px-3 py-1 text-[13px] font-medium text-navy ring-1 ring-navy/15 wrap-anywhere">
                  {s}
                </li>
              ))}
              {hiddenSkills > 0 && <li className="px-1 py-1 text-[13px] font-medium text-ink">+{hiddenSkills} more</li>}
            </ul>
          </div>
        )}

        {!compact && (form.experience.trim() || form.education.trim() || form.certifications.trim()) && (
          <dl className="mt-5 grid gap-3 border-t border-navy/8 pt-4 text-[14px] leading-[1.55]">
            {form.experience.trim() && <PreviewRow term="Experience (self-reported)" value={form.experience} />}
            {form.education.trim() && <PreviewRow term="Education (self-reported)" value={form.education} />}
            {form.certifications.trim() && <PreviewRow term="Certifications (self-reported)" value={form.certifications} />}
          </dl>
        )}

        {!compact && links.length > 0 && (
          <div className="mt-4">
            <h4 className="text-[12px] font-semibold uppercase tracking-[0.06em] text-ink">Links (self-reported)</h4>
            <ul aria-label="Professional links" className="mt-2 grid gap-1.5">
              {links.map((l, i) => (
                <li key={i} className="flex items-center gap-2 text-[14px] font-medium text-navy wrap-anywhere">
                  <Icon name="link" size={16} className="shrink-0 text-ink" />
                  {l.replace(/^https?:\/\//i, "")}
                </li>
              ))}
            </ul>
          </div>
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
